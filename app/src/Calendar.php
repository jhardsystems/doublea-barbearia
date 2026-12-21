<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Agenda em calendário do painel: dados de um dia (grelha hora x profissional),
 * mudar o horário/profissional de uma marcação e fazer encaixes.
 *
 * Regras: nunca sobrepõe duas marcações ativas do mesmo profissional; o profissional
 * tem de fazer todos os serviços. Fora do horário, em pausas, indisponibilidades ou no
 * passado é permitido (é o painel), mas só depois de o barbeiro confirmar o aviso.
 */
final class Calendar
{
    private const ACTIVE = "('pending','confirmed','completed')";

    public function __construct(
        private Database $db,
        private Settings $settings,
        private Availability $availability,
        private BookingService $bookings,
    ) {
    }

    /** @return array<string,mixed> */
    public function day(string $date): array
    {
        $start = Clock::localDayStart($date);
        $from = Clock::toDb($start);
        $to = Clock::toDb($start->modify('+1 day'));
        $wd = (int) $start->format('N');
        $hm = static fn (string $db) => Clock::toLocal($db)->format('H:i');
        $hhmm = static fn (string $t) => substr($t, 0, 5);

        $h = $this->db->one('SELECT is_open, opens_at, closes_at FROM business_hours WHERE weekday = ?', [$wd]);
        $breaks = array_map(static fn ($b) => ['start' => $hhmm((string) $b['starts_at']), 'end' => $hhmm((string) $b['ends_at']), 'label' => (string) $b['label']],
            $this->db->all('SELECT starts_at, ends_at, label FROM breaks WHERE weekday = ? ORDER BY starts_at', [$wd]));

        // Indisponibilidades cortadas ao dia (00:00–24:00)
        $off = [];
        foreach ($this->db->all('SELECT staff_id, starts_at, ends_at, reason FROM time_off WHERE starts_at < ? AND ends_at > ? ORDER BY starts_at', [$to, $from]) as $t) {
            $s = max($from, (string) $t['starts_at']);
            $e = min($to, (string) $t['ends_at']);
            $off[] = [
                'staffId' => $t['staff_id'] === null ? null : (int) $t['staff_id'],
                'start' => $hm($s),
                'end' => $e === $to ? '24:00' : $hm($e),
                'reason' => (string) $t['reason'],
            ];
        }

        $rows = $this->db->all(
            'SELECT b.id, b.reference, b.staff_id, b.starts_at, b.ends_at, b.status, b.customer_name, b.customer_phone,
                    b.customer_notes, b.admin_notes, b.total_duration_min, b.total_price_cents, b.source
             FROM bookings b WHERE b.starts_at < ? AND b.ends_at > ? ORDER BY b.starts_at, b.id',
            [$to, $from]
        );
        $names = [];
        if ($rows !== []) {
            $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
            foreach ($this->db->all('SELECT booking_id, service_name FROM booking_services WHERE booking_id IN (' . $this->db->inClause($ids) . ') ORDER BY position, id', $ids) as $s) {
                $names[(int) $s['booking_id']][] = (string) $s['service_name'];
            }
        }
        $bookings = [];
        $staffWithBookings = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $staffWithBookings[(int) $r['staff_id']] = true;
            $bookings[] = [
                'id' => $id,
                'reference' => (string) $r['reference'],
                'staffId' => (int) $r['staff_id'],
                'start' => (string) $r['starts_at'] < $from ? '00:00' : $hm((string) $r['starts_at']),
                'end' => (string) $r['ends_at'] > $to ? '24:00' : $hm((string) $r['ends_at']),
                'status' => (string) $r['status'],
                'statusLabel' => BookingService::STATUSES[$r['status']] ?? (string) $r['status'],
                'customerName' => (string) $r['customer_name'],
                'customerPhone' => (string) $r['customer_phone'],
                'customerNotes' => (string) ($r['customer_notes'] ?? ''),
                'adminNotes' => (string) ($r['admin_notes'] ?? ''),
                'duration' => (int) $r['total_duration_min'],
                'durationLabel' => BookingService::formatDuration((int) $r['total_duration_min']),
                'priceLabel' => BookingService::formatPrice((int) $r['total_price_cents']),
                'services' => $names[$id] ?? [],
                'source' => (string) $r['source'],
            ];
        }

        // Colunas: profissionais ativos + inativos que ainda tenham marcações neste dia
        $staff = [];
        foreach ($this->db->all('SELECT id, name, is_active FROM staff ORDER BY sort_order, id') as $s) {
            if ((int) $s['is_active'] === 1 || isset($staffWithBookings[(int) $s['id']])) {
                $staff[] = ['id' => (int) $s['id'], 'name' => (string) $s['name'], 'active' => (int) $s['is_active'] === 1];
            }
        }

        $services = [];
        $map = [];
        foreach ($this->db->all('SELECT staff_id, service_id FROM staff_services') as $m) {
            $map[(int) $m['service_id']][] = (int) $m['staff_id'];
        }
        foreach ($this->db->all('SELECT id, name, duration_min, price_cents, price_from FROM services WHERE is_active = 1 ORDER BY sort_order, id') as $s) {
            $services[] = [
                'id' => (int) $s['id'],
                'name' => (string) $s['name'],
                'duration' => (int) $s['duration_min'],
                'priceLabel' => ((int) $s['price_from'] === 1 ? 'desde ' : '') . BookingService::formatPrice((int) $s['price_cents']),
                'staffIds' => $map[(int) $s['id']] ?? [],
            ];
        }

        $nowLocal = Clock::toLocal(Clock::now());
        return [
            'date' => $date,
            'today' => Clock::todayLocal(),
            'now' => $nowLocal->format('H:i'),
            'weekday' => $wd,
            'open' => $h !== null && (int) $h['is_open'] === 1,
            'opens' => $h !== null ? $hhmm((string) $h['opens_at']) : '09:00',
            'closes' => $h !== null ? $hhmm((string) $h['closes_at']) : '19:00',
            'step' => max(5, min(60, $this->settings->int('slot_step_min') ?: 15)),
            'breaks' => $breaks,
            'timeOff' => $off,
            'staff' => $staff,
            'bookings' => $bookings,
            'services' => $services,
        ];
    }

    /**
     * Muda o dia, a hora e/ou o profissional de uma marcação ativa.
     *
     * @return array{warnings: list<string>, booking?: array<string,mixed>}
     */
    public function move(int $id, string $date, string $time, int $staffId, bool $force): array
    {
        $start = Clock::parseLocal($date, $time);
        if ($start === null) {
            throw new ValidationException(['slot' => 'Indica um dia e uma hora válidos.']);
        }
        return $this->db->transaction(function (Database $db) use ($id, $date, $start, $staffId, $force) {
            $b = $db->one('SELECT id, staff_id, status, ends_at, total_duration_min FROM bookings WHERE id = ?', [$id]);
            if ($b === null) {
                throw new ValidationException(['form' => 'Marcação não encontrada.']);
            }
            // "Concluída" é usada no painel para aceitar: até à hora de fim, a marcação ainda pode mudar
            $movable = in_array($b['status'], ['pending', 'confirmed'], true)
                || ($b['status'] === 'completed' && Clock::fromDb((string) $b['ends_at']) > Clock::now());
            if (!$movable) {
                throw new ValidationException(['form' => 'Só é possível mudar marcações ativas que ainda não terminaram.']);
            }
            $db->lockRows('staff', array_values(array_unique([(int) $b['staff_id'], $staffId])));
            $serviceIds = array_values(array_filter(array_map(
                static fn ($r) => $r['service_id'] === null ? 0 : (int) $r['service_id'],
                $db->all('SELECT service_id FROM booking_services WHERE booking_id = ?', [$id])
            )));
            $this->assertStaff($staffId, $serviceIds);
            $end = $start->modify('+' . (int) $b['total_duration_min'] . ' minutes');
            $this->assertFree($staffId, $start, $end, $id);
            $warnings = $this->warnings($date, $start, $end, $staffId);
            if ($warnings !== [] && !$force) {
                return ['warnings' => $warnings];
            }
            $db->update('bookings', [
                'staff_id' => $staffId,
                'starts_at' => Clock::toDb($start),
                'ends_at' => Clock::toDb($end),
                'updated_at' => Clock::nowDb(),
            ], ['id' => $id]);
            return ['warnings' => [], 'booking' => ['id' => $id]];
        }, true);
    }

    /**
     * Encaixe feito pelo barbeiro (cliente ao balcão, por telefone, etc.). Fica confirmado.
     *
     * @param array<string,mixed> $in services[], staff_id, date, time, name, phone, notes
     * @return array{warnings: list<string>, booking?: array<string,mixed>}
     */
    public function walkIn(array $in, bool $force): array
    {
        $services = $this->availability->resolveServices(is_array($in['services'] ?? null) ? $in['services'] : []);
        $errors = [];
        $name = preg_replace('/\s+/u', ' ', Validator::cleanText((string) ($in['name'] ?? ''))) ?? '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $errors['name'] = 'Indica o nome do cliente (2 a 80 caracteres).';
        }
        $phone = Validator::cleanText((string) ($in['phone'] ?? ''));
        if ($phone === '') {
            $errors['phone'] = 'Indica o telemóvel do cliente.';
        } elseif (Validator::ptMobile($phone) === null) {
            $errors['phone'] = 'Indica um telemóvel português: 9 dígitos começados por 91, 92, 93 ou 96 (ex.: 912 345 678).';
        }
        $notes = Validator::cleanText((string) ($in['notes'] ?? ''), true);
        if (mb_strlen($notes) > 500) {
            $errors['notes'] = 'A nota pode ter até 500 caracteres.';
        }
        $staffRaw = (string) ($in['staff_id'] ?? '');
        if (!ctype_digit($staffRaw)) {
            $errors['staff_id'] = 'Escolhe o profissional.';
        }
        $date = (string) ($in['date'] ?? '');
        $start = Clock::parseLocal($date, (string) ($in['time'] ?? ''));
        if ($start === null) {
            $errors['time'] = 'Indica um dia e uma hora válidos.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $staffId = (int) $staffRaw;
        $serviceIds = array_map(static fn ($s) => (int) $s['id'], $services);
        $duration = Availability::totalDuration($services);
        $price = Availability::totalPrice($services);

        return $this->db->transaction(function (Database $db) use ($staffId, $serviceIds, $services, $duration, $price, $date, $start, $name, $phone, $notes, $force) {
            $db->lockRows('staff', [$staffId]);
            $this->assertStaff($staffId, $serviceIds);
            $end = $start->modify("+{$duration} minutes");
            $this->assertFree($staffId, $start, $end, null);
            $warnings = $this->warnings($date, $start, $end, $staffId);
            if ($warnings !== [] && !$force) {
                return ['warnings' => $warnings];
            }
            $now = Clock::nowDb();
            $id = $db->insert('bookings', [
                'reference' => $this->bookings->newReference(),
                'staff_id' => $staffId,
                'customer_name' => $name,
                'customer_phone' => (string) Validator::ptMobile($phone),
                'customer_email' => null,
                'customer_notes' => null,
                'admin_notes' => $notes === '' ? null : $notes,
                'starts_at' => Clock::toDb($start),
                'ends_at' => Clock::toDb($end),
                'total_duration_min' => $duration,
                'total_price_cents' => $price,
                'status' => 'confirmed',
                // sem ligação de gestão para o cliente: o token não é guardado em lado nenhum
                'manage_token_hash' => hash('sha256', bin2hex(random_bytes(24))),
                'source' => 'encaixe',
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
            return ['warnings' => [], 'booking' => ['id' => $id]];
        }, true);
    }

    /** @param list<int> $serviceIds */
    private function assertStaff(int $staffId, array $serviceIds): void
    {
        $exists = $this->db->value('SELECT is_active FROM staff WHERE id = ?', [$staffId]);
        if ($exists === null || (int) $exists !== 1) {
            throw new ValidationException(['staff_id' => 'Escolhe um profissional ativo.']);
        }
        if ($serviceIds !== [] && $this->availability->eligibleStaff($serviceIds, $staffId) === []) {
            throw new ValidationException(['staff_id' => 'Este profissional não faz todos os serviços desta marcação.']);
        }
    }

    private function assertFree(int $staffId, \DateTimeImmutable $start, \DateTimeImmutable $end, ?int $ignoreId): void
    {
        $sql = 'SELECT customer_name, starts_at, ends_at FROM bookings WHERE staff_id = ? AND status IN ' . self::ACTIVE . ' AND starts_at < ? AND ends_at > ?';
        $params = [$staffId, Clock::toDb($end), Clock::toDb($start)];
        if ($ignoreId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $ignoreId;
        }
        $c = $this->db->one($sql . ' ORDER BY starts_at LIMIT 1', $params);
        if ($c !== null) {
            throw new SlotUnavailableException(sprintf(
                'Sobrepõe-se à marcação de %s (%s–%s). Escolhe outra hora ou outro profissional.',
                $c['customer_name'],
                Clock::toLocal((string) $c['starts_at'])->format('H:i'),
                Clock::toLocal((string) $c['ends_at'])->format('H:i')
            ));
        }
    }

    /** Avisos que o barbeiro pode ultrapassar (fora do horário, pausa, folga, passado). @return list<string> */
    private function warnings(string $date, \DateTimeImmutable $start, \DateTimeImmutable $end, int $staffId): array
    {
        $w = [];
        $wd = (int) Clock::localDayStart($date)->format('N');
        $h = $this->db->one('SELECT is_open, opens_at, closes_at FROM business_hours WHERE weekday = ?', [$wd]);
        $s = $start->getTimestamp();
        $e = $end->getTimestamp();
        $at = static fn (string $t) => (Clock::parseLocal($date, substr($t, 0, 5)) ?? $start)->getTimestamp();
        if ($h === null || (int) $h['is_open'] !== 1) {
            $w[] = 'A barbearia está fechada neste dia.';
        } elseif ($s < $at((string) $h['opens_at']) || $e > $at((string) $h['closes_at'])) {
            $w[] = sprintf('Fica fora do horário de funcionamento (%s–%s).', substr((string) $h['opens_at'], 0, 5), substr((string) $h['closes_at'], 0, 5));
        }
        foreach ($this->db->all('SELECT starts_at, ends_at, label FROM breaks WHERE weekday = ?', [$wd]) as $b) {
            if ($s < $at((string) $b['ends_at']) && $at((string) $b['starts_at']) < $e) {
                $w[] = sprintf('Coincide com a pausa %s(%s–%s).', $b['label'] !== '' ? '"' . $b['label'] . '" ' : '', substr((string) $b['starts_at'], 0, 5), substr((string) $b['ends_at'], 0, 5));
            }
        }
        $off = $this->db->one(
            'SELECT reason FROM time_off WHERE starts_at < ? AND ends_at > ? AND (staff_id IS NULL OR staff_id = ?) LIMIT 1',
            [Clock::toDb($end), Clock::toDb($start), $staffId]
        );
        if ($off !== null) {
            $w[] = 'Coincide com uma indisponibilidade' . ((string) $off['reason'] !== '' ? ' (' . $off['reason'] . ')' : '') . '.';
        }
        if ($e <= Clock::now()->getTimestamp()) {
            $w[] = 'Este horário já passou.';
        }
        return $w;
    }
}
