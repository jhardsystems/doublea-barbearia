<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Avisos no telemóvel (app instalada ou navegador) para o cliente e para o painel.
 *
 * Cada aparelho fica ligado a um "destinatário":
 *   - "a:ID"   administrador do painel;
 *   - "c:HMAC" cliente, identificado pelo telemóvel + primeiro nome (os mesmos dados da consulta), guardados só como HMAC.
 *
 * Um aviso nunca pode impedir uma marcação: qualquer falha fica no registo e o pedido continua.
 * O envio é feito em flush(), depois de a resposta seguir para o navegador.
 */
final class Notifier
{
    private const MAX_DEVICES = 10;

    /** @var list<array{rows: list<array<string,mixed>>, payload: array<string,string>, ttl: int}> */
    private array $queue = [];

    /** @var callable(array<int, array{endpoint:string, headers:list<string>, body:string}>): array<int,int> */
    private $transport;

    private ?bool $ready = null;

    public function __construct(private Database $db, ?callable $transport = null)
    {
        $this->transport = $transport ?? [WebPush::class, 'post'];
    }

    // ---------------- Preparação ----------------

    /** As tabelas existem (ou foram criadas agora) e o PHP tem o que é preciso? */
    public function ready(): bool
    {
        if ($this->ready !== null) {
            return $this->ready;
        }
        if (!pwa_enabled() || !function_exists('openssl_pkey_derive') || !function_exists('curl_multi_init')) {
            return $this->ready = false;
        }
        try {
            $this->db->value('SELECT 1 FROM push_keys LIMIT 1');
            $this->db->value('SELECT 1 FROM push_subscriptions LIMIT 1');
            return $this->ready = true;
        } catch (\PDOException) {
            // primeira utilização depois da atualização: cria as tabelas em falta
        }
        try {
            Schema::install($this->db);
            return $this->ready = true;
        } catch (\Throwable $e) {
            app_log('error', 'Avisos desligados: importa database/schema.mysql.sql. ' . $e->getMessage());
            return $this->ready = false;
        }
    }

    /** @return array{public:string, private:string} */
    private function keys(): array
    {
        $sql = 'SELECT public_key AS public, private_key AS private FROM push_keys WHERE id = 1';
        $k = $this->db->one($sql);
        if ($k === null) {
            $new = WebPush::newKeys();
            try {
                $this->db->insert('push_keys', ['id' => 1, 'public_key' => $new['public'], 'private_key' => $new['private'], 'created_at' => Clock::nowDb()]);
            } catch (\PDOException) {
                // outro pedido criou as chaves ao mesmo tempo: usa essas
            }
            $k = $this->db->one($sql) ?? throw new \RuntimeException('Sem chaves de notificação.');
        }
        return ['public' => (string) $k['public'], 'private' => (string) $k['private']];
    }

    /** Chave pública para o navegador, ou null se os avisos não estiverem disponíveis. */
    public function publicKey(): ?string
    {
        try {
            return $this->ready() ? $this->keys()['public'] : null;
        } catch (\Throwable $e) {
            app_log('error', 'Avisos: ' . $e->getMessage());
            return null;
        }
    }

    // ---------------- Aparelhos ----------------

    public static function adminAudience(int $adminId): string
    {
        return 'a:' . $adminId;
    }

    public static function customerAudience(string $phone, string $name): ?string
    {
        $digits = substr((string) preg_replace('/\D+/', '', $phone), -9);
        $key = BookingService::firstNameKey($name);
        return strlen($digits) === 9 && $key !== '' ? 'c:' . RateLimiter::key('aviso|' . $digits . '|' . $key) : null;
    }

    /**
     * @param array{endpoint:string, p256dh:string, auth:string} $sub
     * @return bool  o aparelho ainda não recebia estes avisos
     */
    public function subscribe(string $audience, array $sub, string $userAgent = ''): bool
    {
        $hash = hash('sha256', $sub['endpoint']);
        $now = Clock::nowDb();
        $isNew = false;
        $this->db->transaction(function (Database $db) use ($audience, $sub, $hash, $now, $userAgent, &$isNew) {
            $created = $db->value('SELECT created_at FROM push_subscriptions WHERE audience = ? AND endpoint_hash = ?', [$audience, $hash]);
            $isNew = !$created;
            $db->run('DELETE FROM push_subscriptions WHERE audience = ? AND endpoint_hash = ?', [$audience, $hash]);
            $db->insert('push_subscriptions', [
                'audience' => $audience, 'endpoint_hash' => $hash, 'endpoint' => $sub['endpoint'],
                'p256dh' => $sub['p256dh'], 'auth' => $sub['auth'], 'device' => self::deviceName($userAgent),
                'created_at' => $created ?? $now, 'updated_at' => $now,
            ]);
            $old = array_slice($db->all('SELECT id FROM push_subscriptions WHERE audience = ? ORDER BY updated_at DESC, id DESC', [$audience]), self::MAX_DEVICES);
            foreach ($old as $r) {
                $db->run('DELETE FROM push_subscriptions WHERE id = ?', [(int) $r['id']]);
            }
        }, true);
        return $isNew;
    }

    /** Desliga um aparelho. $kind: "a" (painel) ou "c" (cliente). */
    public function unsubscribe(string $kind, string $endpointHash): void
    {
        $this->db->run('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND audience LIKE ?', [$endpointHash, $kind . ':%']);
    }

    /** O navegador trocou o endereço do aparelho: mantém os mesmos destinatários. @param array{endpoint:string, p256dh:string, auth:string} $sub */
    public function renew(string $oldEndpoint, array $sub, string $userAgent = ''): bool
    {
        $rows = $this->db->all('SELECT audience FROM push_subscriptions WHERE endpoint_hash = ?', [hash('sha256', $oldEndpoint)]);
        foreach ($rows as $r) {
            $this->subscribe((string) $r['audience'], $sub, $userAgent);
        }
        if ($rows !== [] && $oldEndpoint !== $sub['endpoint']) {
            $this->db->run('DELETE FROM push_subscriptions WHERE endpoint_hash = ?', [hash('sha256', $oldEndpoint)]);
        }
        return $rows !== [];
    }

    /** @return list<array<string,mixed>> */
    public function devices(string $audience): array
    {
        return $this->db->all('SELECT id, endpoint_hash, device, created_at FROM push_subscriptions WHERE audience = ? ORDER BY created_at', [$audience]);
    }

    public function removeDevice(string $audience, int $id): void
    {
        $this->db->run('DELETE FROM push_subscriptions WHERE id = ? AND audience = ?', [$id, $audience]);
    }

    public function purgeCustomers(int $months): int
    {
        if (!$this->ready()) {
            return 0;
        }
        return $this->db->run("DELETE FROM push_subscriptions WHERE audience LIKE 'c:%' AND updated_at < ?", [Clock::toDb(Clock::now()->modify("-{$months} months"))])->rowCount();
    }

    private static function deviceName(string $ua): string
    {
        foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux'] as $needle => $label) {
            if (str_contains($ua, $needle)) {
                return $label;
            }
        }
        return 'Aparelho';
    }

    // ---------------- Avisos ao cliente ----------------

    /**
     * O barbeiro mudou o dia, a hora ou o profissional.
     *
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     */
    public function bookingMoved(array $before, array $after): bool
    {
        $timeChanged = $before['starts_at'] !== $after['starts_at'];
        if (!$timeChanged && (int) $before['staff_id'] === (int) $after['staff_id']) {
            return false;
        }
        $body = $timeChanged
            ? sprintf('Era %s. Agora é %s, com %s.', self::when($before), self::when($after), $after['staff_name'])
            : sprintf('%s: passas a ser atendido por %s.', ucfirst(self::when($after)), $after['staff_name']);
        return $this->toCustomer($after, $timeChanged ? 'O horário da tua marcação mudou' : 'A tua marcação mudou', $body);
    }

    /**
     * O barbeiro mudou o estado. Só avisa quando muda o que o cliente vê.
     *
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     */
    public function bookingStatusChanged(array $before, array $after): bool
    {
        // depois da hora (ex.: cliente que faltou) é só arrumação das contas: não incomoda o cliente
        if (Clock::fromDb((string) $after['ends_at']) <= Clock::now()) {
            return false;
        }
        $to = BookingService::customerStatus($after);
        if ($to === BookingService::customerStatus($before)) {
            return false;
        }
        return match ($to) {
            'cancelled' => $this->toCustomer($after, 'A tua marcação foi cancelada', sprintf('A barbearia cancelou a marcação de %s.', self::when($after))),
            'confirmed' => $this->toCustomer($after, 'Marcação confirmada', sprintf('Ficou confirmada para %s, com %s.', self::when($after), $after['staff_name'])),
            default => false,
        };
    }

    /**
     * O cliente acabou de marcar: confirma-lhe a marcação.
     *
     * @param array<string,mixed> $b
     * @param string|null $endpointHash  só este aparelho (acabou de ligar os avisos); null = todos os que já estavam ligados
     */
    public function bookingConfirmation(array $b, ?string $endpointHash = null): bool
    {
        $what = sprintf('%s: %s, com %s.', ucfirst(self::when($b)), self::services($b), $b['staff_name']);
        return $b['status'] === 'pending'
            ? $this->toCustomer($b, 'Pedido de marcação enviado', $what . ' Avisamos-te quando a barbearia confirmar.', $endpointHash)
            : $this->toCustomer($b, 'Marcação confirmada', $what, $endpointHash);
    }

    /**
     * Lembra os clientes cuja hora está a chegar. Chamado por bin/reminders.php de 15 em 15 minutos.
     *
     * Cada marcação é lembrada uma vez por horário: se a hora mudar, volta a ser lembrada.
     * Quem marcou já dentro do prazo não recebe (acabou de receber a confirmação).
     *
     * @return int número de clientes avisados
     */
    public function remindDue(int $leadMin): int
    {
        if ($leadMin <= 0 || !$this->ready()) {
            return 0;
        }
        try {
            $this->db->value('SELECT 1 FROM booking_reminders LIMIT 1');
        } catch (\PDOException) {
            Schema::install($this->db);
        }
        $now = Clock::now();
        $this->db->run('DELETE FROM booking_reminders WHERE starts_at < ?', [Clock::toDb($now->modify('-2 days'))]);
        // metade do intervalo entre envios: o lembrete sai no envio mais próximo da hora pedida
        $until = $now->modify(sprintf('+%d minutes', $leadMin + 7));
        $rows = $this->db->all(
            "SELECT b.*, s.name AS staff_name FROM bookings b JOIN staff s ON s.id = b.staff_id
             LEFT JOIN booking_reminders r ON r.booking_id = b.id AND r.starts_at = b.starts_at
             WHERE b.status IN ('confirmed', 'completed') AND b.starts_at > ? AND b.starts_at <= ? AND r.booking_id IS NULL
             ORDER BY b.starts_at",
            [Clock::toDb($now), Clock::toDb($until)]
        );
        $sent = 0;
        foreach ($rows as $b) {
            $start = Clock::fromDb((string) $b['starts_at']);
            // 15 minutos de margem: um lembrete logo a seguir à confirmação só incomoda
            if (Clock::fromDb((string) $b['created_at']) > $start->modify(sprintf('-%d minutes', $leadMin + 15))) {
                continue;
            }
            $b['services'] = $this->db->all('SELECT service_name FROM booking_services WHERE booking_id = ? ORDER BY position, id', [(int) $b['id']]);
            $left = (int) ceil(($start->getTimestamp() - $now->getTimestamp()) / 60);
            $local = Clock::toLocal($start);
            $day = $local->format('Y-m-d') === Clock::todayLocal() ? 'Hoje' : 'Amanhã';
            $ok = $this->toCustomer(
                $b,
                self::leftTitle(abs($left - $leadMin) <= 7 ? $leadMin : $left),
                sprintf('%s às %s: %s, com %s.', $day, $local->format('H:i'), self::services($b), $b['staff_name']),
                null,
                $start
            );
            if ($ok) {
                $this->db->run('DELETE FROM booking_reminders WHERE booking_id = ?', [(int) $b['id']]);
                $this->db->insert('booking_reminders', ['booking_id' => (int) $b['id'], 'starts_at' => $b['starts_at'], 'sent_at' => Clock::nowDb()]);
                $sent++;
            }
        }
        return $sent;
    }

    /** Marca que o envio automático correu (o painel avisa se ele parar). */
    public static function markReminderRun(): void
    {
        @touch(APP_ROOT . '/storage/lembretes.txt');
    }

    /** Hora do último envio automático, ou null se nunca correu. */
    public static function lastReminderRun(): ?int
    {
        $file = APP_ROOT . '/storage/lembretes.txt';
        clearstatcache(true, $file);
        return is_file($file) ? (int) filemtime($file) : null;
    }

    private static function leftTitle(int $min): string
    {
        if ($min >= 1440) {
            return 'A tua marcação é amanhã';
        }
        $h = intdiv($min, 60);
        $m = $min % 60;
        $parts = array_filter([$h > 0 ? $h . ($h === 1 ? ' hora' : ' horas') : '', $m > 0 ? $m . ($m === 1 ? ' minuto' : ' minutos') : '']);
        return ($h === 1 && $m === 0 || $min === 1 ? 'Falta ' : 'Faltam ') . implode(' e ', $parts) . ' para a tua marcação';
    }

    /** O barbeiro fez um encaixe para este cliente. @param array<string,mixed> $b */
    public function bookingAdded(array $b): bool
    {
        return $this->toCustomer($b, 'Tens uma nova marcação', sprintf('A barbearia marcou %s para %s, com %s.', self::services($b), self::when($b), $b['staff_name']));
    }

    // ---------------- Avisos ao barbeiro ----------------

    /** @param array<string,mixed> $b */
    public function bookingCreated(array $b): void
    {
        $title = $b['status'] === 'pending' ? 'Novo pedido de marcação' : 'Nova marcação';
        $this->toAdmins($b, $title, sprintf('%s, %s: %s, com %s.', $b['customer_name'], self::when($b), self::services($b), $b['staff_name']));
    }

    /** @param array<string,mixed> $b */
    public function bookingCancelledByCustomer(array $b): void
    {
        $this->toAdmins($b, 'O cliente cancelou', sprintf('%s cancelou a marcação de %s. O horário ficou livre.', $b['customer_name'], self::when($b)));
    }

    public function test(string $audience, string $endpointHash): bool
    {
        $rows = $this->db->all('SELECT * FROM push_subscriptions WHERE audience = ? AND endpoint_hash = ?', [$audience, $endpointHash]);
        return $this->enqueue($rows, ['title' => 'Avisos ligados', 'body' => 'É assim que vais receber as novas marcações e os cancelamentos.', 'url' => url('admin/app'), 'tag' => 'teste'], 300);
    }

    // ---------------- Envio ----------------

    /** @param array<string,mixed> $b */
    private function toCustomer(array $b, string $title, string $body, ?string $endpointHash = null, ?\DateTimeImmutable $expires = null): bool
    {
        return $this->safely(function () use ($b, $title, $body, $endpointHash, $expires): bool {
            $ttl = ($expires ?? Clock::fromDb((string) $b['ends_at']))->getTimestamp() - Clock::now()->getTimestamp();
            $audience = self::customerAudience((string) $b['customer_phone'], (string) $b['customer_name']);
            if ($ttl <= 0 || $audience === null) {
                return false;
            }
            $token = BookingService::linkToken((string) $b['reference']);
            $rows = $endpointHash === null
                ? $this->db->all('SELECT * FROM push_subscriptions WHERE audience = ?', [$audience])
                : $this->db->all('SELECT * FROM push_subscriptions WHERE audience = ? AND endpoint_hash = ?', [$audience, $endpointHash]);
            return $this->enqueue($rows, [
                'title' => $title,
                'body' => $body,
                'url' => $token === null ? url('consultar') : url('marcacao/' . $b['reference'], ['t' => $token]),
                'tag' => 'marcacao-' . $b['reference'],
            ], $ttl);
        });
    }

    /** @param array<string,mixed> $b */
    private function toAdmins(array $b, string $title, string $body): void
    {
        $this->safely(function () use ($b, $title, $body): bool {
            $rows = $this->db->all("SELECT p.* FROM push_subscriptions p JOIN admins a ON p.audience = " . ($this->db->driver() === 'sqlite' ? "'a:' || a.id" : "CONCAT('a:', a.id)") . ' WHERE a.is_active = 1');
            return $this->enqueue($rows, [
                'title' => $title,
                'body' => $body,
                'url' => url('admin/marcacoes/' . (int) $b['id']),
                'tag' => 'painel-' . $b['reference'],
            ], 86400);
        });
    }

    /** @param callable():bool $fn */
    private function safely(callable $fn): bool
    {
        try {
            return $this->ready() && $fn();
        } catch (\Throwable $e) {
            app_log('error', 'Aviso não preparado: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,string> $payload
     */
    private function enqueue(array $rows, array $payload, int $ttl): bool
    {
        if ($rows === []) {
            return false;
        }
        $this->queue[] = ['rows' => $rows, 'payload' => $payload, 'ttl' => max(60, min($ttl, 2419200))];
        return true;
    }

    /** Envia os avisos em fila. Chamado no fim do pedido. */
    public function flush(): void
    {
        if ($this->queue === []) {
            return;
        }
        $jobs = $this->queue;
        $this->queue = [];
        // O cliente não espera pelo envio: fecha a sessão e, se o servidor permitir, a resposta
        if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_write_close();
        }
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
            if (function_exists($finish)) {
                $finish();
                break;
            }
        }
        try {
            $keys = $this->keys();
            $app = (string) Env::get('APP_URL', '');
            $subject = str_starts_with($app, 'https://') ? $app : 'mailto:avisos@example.com';
            $requests = [];
            $ids = [];
            foreach ($jobs as $job) {
                $json = (string) json_encode($job['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                foreach ($job['rows'] as $r) {
                    $body = WebPush::encrypt($json, (string) $r['p256dh'], (string) $r['auth']);
                    $requests[] = [
                        'endpoint' => (string) $r['endpoint'],
                        'headers' => [
                            'Content-Type: application/octet-stream',
                            'Content-Encoding: aes128gcm',
                            'TTL: ' . $job['ttl'],
                            'Urgency: high',
                            'Authorization: ' . WebPush::vapid((string) $r['endpoint'], $keys, $subject, time()),
                        ],
                        'body' => $body,
                    ];
                    $ids[] = (int) $r['id'];
                }
            }
            foreach (($this->transport)($requests) as $i => $code) {
                if ($code === 404 || $code === 410) {
                    // o aparelho desinstalou a app ou retirou a autorização
                    $this->db->run('DELETE FROM push_subscriptions WHERE id = ?', [$ids[$i]]);
                } elseif ($code < 200 || $code >= 300) {
                    app_log('warning', 'Aviso não entregue', ['servidor' => parse_url($requests[$i]['endpoint'], PHP_URL_HOST), 'http' => $code]);
                }
            }
        } catch (\Throwable $e) {
            app_log('error', 'Avisos não enviados: ' . $e->getMessage());
        }
    }

    // ---------------- Texto ----------------

    /** "ter, 15 dez às 10:00" @param array<string,mixed> $b */
    private static function when(array $b): string
    {
        $d = BookingService::startLocal($b);
        return pt_short_date($d) . ' às ' . $d->format('H:i');
    }

    /** @param array<string,mixed> $b */
    private static function services(array $b): string
    {
        return mb_strimwidth(implode(' + ', array_map(static fn ($s) => (string) $s['service_name'], $b['services'] ?? [])), 0, 120, '…');
    }
}
