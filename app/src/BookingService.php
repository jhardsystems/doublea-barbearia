<?php
declare(strict_types=1);

namespace DoubleA;

use DateTimeImmutable;

/** Criação e gestão de marcações. Todas as regras são revalidadas aqui, no servidor. */
final class BookingService
{
    public const STATUSES = [
        'pending' => 'Pendente',
        'confirmed' => 'Confirmada',
        'cancelled' => 'Cancelada',
        'completed' => 'Concluída',
    ];

    /**
     * Transições permitidas no painel. Concluída e cancelada não voltam a confirmada: para isso é preciso
     * uma marcação nova. A concluída ainda pode ser cancelada (cliente que faltou ou desistiu), o que liberta o horário.
     */
    public const TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled', 'completed'],
        'confirmed' => ['completed', 'cancelled', 'pending'],
        'completed' => ['cancelled'],
        'cancelled' => [],
    ];

    private const REF_ALPHABET = 'ACDEFHJKLMNPQRTUVWXY34679';

    public function __construct(
        private Database $db,
        private Settings $settings,
        private Availability $availability,
        private RateLimiter $limiter,
    ) {
    }

    /**
     * Valida os dados pessoais da marcação.
     *
     * @param array<string,mixed> $in
     * @return array{name:string, phone:string, email:?string, notes:?string}
     */
    public static function validateCustomer(array $in): array
    {
        $errors = [];
        $name = Validator::cleanText($in['name'] ?? '');
        $phone = Validator::cleanText($in['phone'] ?? '');
        $email = Validator::cleanText($in['email'] ?? '');
        $notes = Validator::cleanText($in['notes'] ?? '', true);

        if ($name === '') {
            $errors['name'] = 'Indica o teu nome.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $errors['name'] = 'O nome deve ter entre 2 e 80 caracteres.';
        } elseif (!preg_match("/^[\p{L}\p{M}' .\-]+$/u", $name)) {
            $errors['name'] = 'Usa apenas letras, espaços, hífenes ou apóstrofos.';
        }

        if ($phone === '') {
            $errors['phone'] = 'Indica o teu número de telemóvel.';
        } elseif (Validator::ptMobile($phone) === null) {
            $errors['phone'] = 'Indica um telemóvel português: 9 dígitos começados por 91, 92, 93 ou 96 (ex.: 912 345 678).';
        }

        if ($email !== '' && !Validator::isEmail($email)) {
            $errors['email'] = 'Este email não parece válido. Confirma o formato, por exemplo nome@email.pt.';
        }

        if (mb_strlen($notes) > 500) {
            $errors['notes'] = 'A nota pode ter até 500 caracteres.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'name' => preg_replace('/\s+/u', ' ', $name) ?? $name,
            'phone' => (string) Validator::ptMobile($phone),
            'email' => $email === '' ? null : mb_strtolower($email),
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * Cria uma marcação. Lança ValidationException (dados) ou SlotUnavailableException (horário ocupado).
     *
     * @param array<string,mixed> $in services[], staff_id|null, date, time, name, phone, email, notes
     * @return array{booking: array<string,mixed>, token: string}
     */
    public function create(array $in, string $clientIp): array
    {
        $services = $this->availability->resolveServices(is_array($in['services'] ?? null) ? $in['services'] : []);
        $customer = self::validateCustomer($in);

        $date = is_string($in['date'] ?? null) ? $in['date'] : '';
        $time = is_string($in['time'] ?? null) ? $in['time'] : '';
        $start = Clock::parseLocal($date, $time);
        if ($start === null) {
            throw new ValidationException(['slot' => 'Escolhe uma data e uma hora válidas.']);
        }

        $requestedStaff = null;
        if ($this->settings->bool('staff_selection_enabled')) {
            $raw = $in['staff_id'] ?? null;
            if ($raw !== null && $raw !== '' && $raw !== 'any') {
                if (!(is_int($raw) || (is_string($raw) && ctype_digit($raw)))) {
                    throw new ValidationException(['staff' => 'Escolhe um profissional válido.']);
                }
                $requestedStaff = (int) $raw;
            }
        }

        // Limites contra abuso (por IP e por telemóvel)
        $perIp = max(1, (int) Env::get('RATE_LIMIT_BOOKINGS_PER_IP_HOUR', '8'));
        if ($this->limiter->tooMany('booking_ip', $clientIp, $perIp, 3600)) {
            throw new ValidationException(['form' => 'Foram feitas demasiadas marcações a partir desta ligação. Tenta mais tarde ou contacta a barbearia.'], 'Demasiadas tentativas.', 'rate_limited');
        }
        if ($this->limiter->tooMany('booking_phone', $customer['phone'], 4, 86400)) {
            throw new ValidationException(['phone' => 'Este número já tem várias marcações recentes. Para marcar mais, contacta a barbearia.'], 'Demasiadas tentativas.', 'rate_limited');
        }

        $serviceIds = array_map(static fn ($s) => (int) $s['id'], $services);
        $duration = Availability::totalDuration($services);
        $price = Availability::totalPrice($services);

        $eligible = $this->availability->eligibleStaff($serviceIds, $requestedStaff);
        if ($eligible === []) {
            throw new SlotUnavailableException('O profissional escolhido não faz todos estes serviços. Escolhe outro profissional ou "Sem preferência".');
        }
        $eligibleIds = array_map(static fn ($s) => (int) $s['id'], $eligible);

        $result = $this->db->transaction(function (Database $db) use ($date, $start, $duration, $price, $eligibleIds, $services, $customer) {
            // Bloqueia os profissionais envolvidos até ao fim da transação (MySQL: FOR UPDATE;
            // SQLite: BEGIN IMMEDIATE). Uma segunda marcação simultânea espera e volta a verificar.
            $db->lockRows('staff', $eligibleIds);

            $slots = $this->availability->slotsForRange($date, $date, $duration, $eligibleIds)[$date] ?? [];
            $match = null;
            foreach ($slots as $slot) {
                if ($slot['ts'] === $start->getTimestamp()) {
                    $match = $slot;
                    break;
                }
            }
            if ($match === null) {
                throw new SlotUnavailableException('Este horário acabou de deixar de estar disponível. Escolhe outra hora.');
            }

            $staffId = $this->pickStaff($match['staff'], $date);
            $end = $start->modify("+{$duration} minutes");
            $token = bin2hex(random_bytes(24));
            $now = Clock::nowDb();
            $status = $this->settings->bool('auto_confirm') ? 'confirmed' : 'pending';

            $id = $db->insert('bookings', [
                'reference' => $this->newReference(),
                'staff_id' => $staffId,
                'customer_name' => $customer['name'],
                'customer_phone' => $customer['phone'],
                'customer_email' => $customer['email'],
                'customer_notes' => $customer['notes'],
                'starts_at' => Clock::toDb($start),
                'ends_at' => Clock::toDb($end),
                'total_duration_min' => $duration,
                'total_price_cents' => $price,
                'status' => $status,
                'manage_token_hash' => hash('sha256', $token),
                'source' => 'online',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($services as $i => $s) {
                $db->insert('booking_services', [
                    'booking_id' => $id,
                    'service_id' => (int) $s['id'],
                    'service_name' => (string) $s['name'],
                    'duration_min' => (int) $s['duration_min'],
                    'price_cents' => (int) $s['price_cents'],
                    'position' => $i,
                ]);
            }
            return ['id' => $id, 'token' => $token];
        }, true);

        $this->limiter->hit('booking_ip', $clientIp);
        $this->limiter->hit('booking_phone', $customer['phone']);

        return ['booking' => $this->find((int) $result['id']), 'token' => $result['token']];
    }

    /**
     * Entre os profissionais livres, escolhe o que tem menos marcações nesse dia
     * (distribui o trabalho quando o cliente escolhe "Sem preferência").
     *
     * @param list<int> $free
     */
    private function pickStaff(array $free, string $date): int
    {
        if (count($free) === 1) {
            return $free[0];
        }
        $from = Clock::toDb(Clock::localDayStart($date));
        $to = Clock::toDb(Clock::localDayStart($date)->modify('+1 day'));
        $counts = [];
        foreach ($this->db->all(
            'SELECT staff_id, COUNT(*) AS n FROM bookings WHERE status IN (\'pending\',\'confirmed\') AND starts_at >= ? AND starts_at < ? GROUP BY staff_id',
            [$from, $to]
        ) as $r) {
            $counts[(int) $r['staff_id']] = (int) $r['n'];
        }
        $best = $free[0];
        foreach ($free as $sid) {
            if (($counts[$sid] ?? 0) < ($counts[$best] ?? 0)) {
                $best = $sid;
            }
        }
        return $best;
    }

    public function newReference(): string
    {
        $alphabet = self::REF_ALPHABET;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $ref = '';
            for ($i = 0; $i < 6; $i++) {
                $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            if ($this->db->value('SELECT 1 FROM bookings WHERE reference = ?', [$ref]) === null) {
                return $ref;
            }
        }
        throw new \RuntimeException('Não foi possível gerar uma referência única.');
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $b = $this->db->one(
            'SELECT b.*, s.name AS staff_name FROM bookings b JOIN staff s ON s.id = b.staff_id WHERE b.id = ?',
            [$id]
        );
        if ($b === null) {
            return null;
        }
        $b['services'] = $this->db->all(
            'SELECT service_id, service_name, duration_min, price_cents FROM booking_services WHERE booking_id = ? ORDER BY position, id',
            [$id]
        );
        return $b;
    }

    /**
     * Procura uma marcação pela referência + token de gestão (comparação em tempo constante).
     *
     * @return array<string,mixed>|null
     */
    public function findByToken(string $reference, string $token): ?array
    {
        if (!preg_match('/^[A-Z0-9]{6}$/', $reference) || !preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $row = $this->db->one('SELECT id, manage_token_hash FROM bookings WHERE reference = ?', [$reference]);
        $link = self::linkToken($reference);
        if ($row === null || (!hash_equals((string) $row['manage_token_hash'], hash('sha256', $token)) && ($link === null || !hash_equals($link, $token)))) {
            return null;
        }
        return $this->find((int) $row['id']);
    }

    /**
     * Token de gestão usado nas ligações dos avisos. O token original só existe na ligação entregue ao cliente
     * (a base guarda o hash), por isso este é derivado da referência com o segredo do servidor.
     */
    public static function linkToken(string $reference): ?string
    {
        $secret = (string) Env::get('APP_KEY', '');
        return $secret === '' ? null : substr(hash_hmac('sha256', 'gestao|' . $reference, $secret), 0, 48);
    }

    /**
     * Marcações futuras (pendentes ou confirmadas) de um cliente, procuradas pelo telemóvel
     * e pelo primeiro nome usados na marcação. Pedir o nome além do número dificulta que um
     * estranho que saiba o telemóvel consulte ou cancele a marcação de outra pessoa.
     *
     * @return list<array<string,mixed>>|null null se o telemóvel ou o nome forem inválidos
     */
    public function findForCustomer(string $phone, string $firstName): ?array
    {
        $mobile = Validator::ptMobile($phone);
        $nameKey = self::firstNameKey($firstName);
        if ($mobile === null || $nameKey === '') {
            return null;
        }
        $last9 = substr($mobile, -9);
        $rows = $this->db->all(
            "SELECT id, customer_phone, customer_name FROM bookings
             WHERE status IN ('pending','confirmed','completed') AND ends_at > ? AND customer_phone LIKE ?
             ORDER BY starts_at",
            [Clock::nowDb(), '%' . $last9]
        );
        $found = [];
        foreach ($rows as $r) {
            $digits = preg_replace('/\D+/', '', (string) $r['customer_phone']);
            if (substr((string) $digits, -9) !== $last9 || self::firstNameKey((string) $r['customer_name']) !== $nameKey) {
                continue;
            }
            $b = $this->find((int) $r['id']);
            if ($b !== null) {
                $found[] = $b;
            }
        }
        return $found;
    }

    /**
     * Estado mostrado ao cliente. No painel, o barbeiro marca as marcações como "Concluída"
     * para as aceitar; antes da hora, para o cliente isso é uma marcação confirmada.
     *
     * @param array<string,mixed> $booking
     */
    public static function customerStatus(array $booking): string
    {
        $status = (string) $booking['status'];
        if ($status === 'completed' && Clock::now() < Clock::fromDb((string) $booking['starts_at'])) {
            return 'confirmed';
        }
        return $status;
    }

    /** Primeiro nome em minúsculas e sem acentos ("  João Silva" → "joao"). */
    public static function firstNameKey(string $name): string
    {
        $first = preg_split('/\s+/u', trim($name))[0] ?? '';
        $first = mb_strtolower($first, 'UTF-8');
        $map = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n'];
        return (string) preg_replace('/[^a-z0-9]/', '', strtr($first, $map));
    }

    /** @param array<string,mixed> $booking */
    public function customerCanCancel(array $booking): bool
    {
        if (!$this->settings->bool('allow_customer_cancel') || !in_array(self::customerStatus($booking), ['pending', 'confirmed'], true)) {
            return false;
        }
        $limit = Clock::fromDb((string) $booking['starts_at'])->modify('-' . $this->settings->int('cancel_min_hours') . ' hours');
        return Clock::now() < $limit;
    }

    /** @param array<string,mixed> $booking */
    public function cancelByCustomer(array $booking): bool
    {
        if (!$this->customerCanCancel($booking)) {
            return false;
        }
        $now = Clock::nowDb();
        return $this->db->run(
            "UPDATE bookings SET status = 'cancelled', cancelled_at = ?, cancelled_by = 'customer', updated_at = ? WHERE id = ? AND status IN ('pending','confirmed','completed')",
            [$now, $now, (int) $booking['id']]
        )->rowCount() === 1;
    }

    /** Muda o estado (painel). Devolve mensagem de erro ou null em caso de sucesso. */
    public function changeStatus(int $id, string $to): ?string
    {
        if (!array_key_exists($to, self::STATUSES)) {
            return 'Estado inválido.';
        }
        return $this->db->transaction(function (Database $db) use ($id, $to) {
            $b = $db->one('SELECT id, status FROM bookings WHERE id = ?', [$id]);
            if ($b === null) {
                return 'Marcação não encontrada.';
            }
            if (!in_array($to, self::TRANSITIONS[$b['status']] ?? [], true)) {
                return sprintf('Não é possível passar de "%s" para "%s".', self::STATUSES[$b['status']], self::STATUSES[$to]);
            }
            $now = Clock::nowDb();
            $data = ['status' => $to, 'updated_at' => $now];
            if ($to === 'cancelled') {
                $data['cancelled_at'] = $now;
                $data['cancelled_by'] = 'admin';
            }
            $db->update('bookings', $data, ['id' => $id]);
            return null;
        }, true);
    }

    /**
     * Anonimiza dados pessoais de marcações antigas (RGPD — limitação da conservação).
     */
    public function anonymizeOlderThan(int $months): int
    {
        $before = Clock::toDb(Clock::now()->modify("-{$months} months"));
        $now = Clock::nowDb();
        return $this->db->run(
            "UPDATE bookings SET customer_name = 'Cliente anonimizado', customer_phone = '-', customer_email = NULL,
             customer_notes = NULL, admin_notes = NULL, anonymized_at = ?, updated_at = ?
             WHERE anonymized_at IS NULL AND starts_at < ?",
            [$now, $now, $before]
        )->rowCount();
    }

    public static function formatPrice(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', ' ') . ' €';
    }

    public static function formatDuration(int $min): string
    {
        if ($min < 60) {
            return $min . ' min';
        }
        $h = intdiv($min, 60);
        $m = $min % 60;
        return $m === 0 ? "{$h} h" : "{$h} h {$m} min";
    }

    public static function startLocal(array $booking): DateTimeImmutable
    {
        return Clock::toLocal((string) $booking['starts_at']);
    }
}
