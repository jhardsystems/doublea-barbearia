<?php
declare(strict_types=1);

namespace DoubleA\Controllers;

use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\HttpException;
use DoubleA\Notifier;
use DoubleA\WebPush;

/** Páginas públicas. */
final class SiteController extends Controller
{
    /** @return list<array<string,mixed>> */
    private function activeServices(bool $featuredOnly = false): array
    {
        return $this->app->db->all(
            'SELECT * FROM services WHERE is_active = 1' . ($featuredOnly ? ' AND is_featured = 1' : '') . ' ORDER BY sort_order, id'
        );
    }

    /** @return array<int, array{open:bool, opens:string, closes:string, breaks:list<array<string,mixed>>}> */
    private function weekHours(): array
    {
        $out = [];
        for ($d = 1; $d <= 7; $d++) {
            $out[$d] = ['open' => false, 'opens' => '', 'closes' => '', 'breaks' => []];
        }
        foreach ($this->app->db->all('SELECT * FROM business_hours') as $h) {
            $out[(int) $h['weekday']] = ['open' => (bool) $h['is_open'], 'opens' => $h['opens_at'], 'closes' => $h['closes_at'], 'breaks' => []];
        }
        foreach ($this->app->db->all('SELECT * FROM breaks ORDER BY starts_at') as $b) {
            $out[(int) $b['weekday']]['breaks'][] = $b;
        }
        return $out;
    }

    /**
     * Estado atual da barbearia segundo o horário configurado (hora de Portugal).
     *
     * @param array<int, array{open:bool, opens:string, closes:string, breaks:list<array<string,mixed>>}> $hours
     * @return array{open:bool, label:string}
     */
    private function openStatus(array $hours): array
    {
        $now = Clock::now()->setTimezone(Clock::local());
        $today = $now->format('Y-m-d');
        $time = $now->format('H:i');
        $wd = (int) $now->format('N');
        $shopOffNow = $this->app->db->value(
            'SELECT 1 FROM time_off WHERE staff_id IS NULL AND starts_at <= ? AND ends_at > ?',
            [Clock::nowDb(), Clock::nowDb()]
        ) !== null;
        $h = $hours[$wd];
        if (!$shopOffNow && $h['open'] && $time >= $h['opens'] && $time < $h['closes']) {
            foreach ($h['breaks'] as $b) {
                if ($time >= $b['starts_at'] && $time < $b['ends_at']) {
                    return ['open' => false, 'label' => 'Em pausa, reabre às ' . $b['ends_at']];
                }
            }
            return ['open' => true, 'label' => 'Aberto agora, até às ' . $h['closes']];
        }
        // Próxima abertura (hoje mais tarde ou nos próximos 7 dias)
        if (!$shopOffNow && $h['open'] && $time < $h['opens']) {
            return ['open' => false, 'label' => 'Fechado agora, abre hoje às ' . $h['opens']];
        }
        for ($i = 1; $i <= 7; $i++) {
            $d = Clock::localDayStart($today)->modify("+$i days");
            $n = (int) $d->format('N');
            if ($hours[$n]['open']) {
                $when = $i === 1 ? 'amanhã' : mb_strtolower(PT_WEEKDAYS[$n]);
                return ['open' => false, 'label' => 'Fechado agora, abre ' . $when . ' às ' . $hours[$n]['opens']];
            }
        }
        return ['open' => false, 'label' => 'Fechado'];
    }

    /**
     * Próximas horas livres para o primeiro serviço (sem preferência de profissional):
     * a primeira hora de cada um dos próximos dias com disponibilidade, até $max dias.
     *
     * @param list<array<string,mixed>> $services
     * @return list<array{date:string, time:string, label:string, service:string, url:string}>
     */
    private function nextSlots(array $services, int $max = 3): array
    {
        if ($services === []) {
            return [];
        }
        $svc = $services[0];
        $staff = array_map(static fn ($s) => (int) $s['id'], $this->app->availability->eligibleStaff([(int) $svc['id']]));
        if ($staff === []) {
            return [];
        }
        $from = Clock::todayLocal();
        $to = Clock::localDayStart($from)->modify('+13 days')->format('Y-m-d');
        $tomorrow = Clock::localDayStart($from)->modify('+1 day')->format('Y-m-d');
        $out = [];
        foreach ($this->app->availability->slotsForRange($from, $to, (int) $svc['duration_min'], $staff) as $date => $slots) {
            if ($slots === []) {
                continue;
            }
            $time = $slots[0]['time'];
            $day = Clock::localDayStart($date);
            $out[] = [
                'date' => $date,
                'time' => $time,
                'label' => $date === $from ? 'hoje' : ($date === $tomorrow ? 'amanhã' : pt_short_date($day)),
                'service' => (string) $svc['name'],
                'url' => url('marcar', ['servico' => (int) $svc['id'], 'data' => $date, 'hora' => $time]),
            ];
            if (count($out) >= $max) {
                break;
            }
        }
        return $out;
    }

    public function home(): void
    {
        $featured = $this->activeServices(true);
        if ($featured === []) {
            $featured = array_slice($this->activeServices(), 0, 4);
        }
        $hours = $this->weekHours();
        $this->view('site/home', [
            'nextSlots' => $this->nextSlots($featured),
            'openStatus' => $this->openStatus($hours),
            'marquee' => array_slice(array_map(static fn ($s) => (string) $s['name'], $this->activeServices()), 0, 8),
            'page' => 'home',
            'title' => null,
            'description' => 'DoubleA, barbearia em Braga. Corte, barba e acabamentos com marcação online: escolhe o serviço, o profissional e a hora, sem criar conta.',
            'featured' => $featured,
            'hours' => $hours,
            'hasPlaceholderServices' => (bool) $this->app->db->value('SELECT 1 FROM services WHERE is_active = 1 AND is_placeholder = 1'),
        ]);
    }

    public function services(): void
    {
        $services = $this->activeServices();
        $this->view('site/services', [
            'page' => 'servicos',
            'title' => 'Serviços e preços',
            'description' => 'Serviços da barbearia DoubleA em Braga: cortes, barba e acabamentos, com duração e preço. Marca online.',
            'services' => $services,
            'hasPlaceholderServices' => in_array(1, array_map(static fn ($s) => (int) $s['is_placeholder'], $services), true),
        ]);
    }

    public function booking(): void
    {
        $this->view('site/booking', [
            'page' => 'marcar',
            'title' => 'Marcar',
            'description' => 'Marca online na barbearia DoubleA, em Braga. Escolhe o serviço, a data e a hora — sem criar conta.',
            'bodyClass' => 'is-booking',
            'pushKey' => $this->app->notifier->publicKey(),
        ]);
    }

    public function privacy(): void
    {
        $this->view('site/privacy', [
            'page' => 'privacidade',
            'title' => 'Política de privacidade',
            'description' => 'Como a barbearia DoubleA trata os dados pessoais recolhidos nas marcações online.',
        ]);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $urls = ['/', '/servicos', '/marcar', '/consultar', '/privacidade'];
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            echo '<url><loc>' . e(absolute_url($u)) . '</loc></url>';
        }
        echo '</urlset>';
    }

    /** @param array<string,string> $p */
    private function bookingFromRequest(array $p): array
    {
        $token = $this->query('t', $this->post('t'));
        $booking = $this->app->bookings->findByToken($p['ref'], $token);
        if ($booking === null) {
            throw new HttpException(404);
        }
        return [$booking, $token];
    }

    /** @param array<string,string> $p */
    public function manage(array $p): void
    {
        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex, nofollow');
        $token = $this->query('t');
        if ($this->app->bookings->findByToken($p['ref'], $token) === null) {
            // Ligação incompleta ou antiga: em vez de "página não encontrada", leva à consulta pelo telemóvel.
            \DoubleA\Session::flash('info', 'Não conseguimos abrir essa ligação. Indica o teu telemóvel e o teu primeiro nome para veres a marcação.');
            header('Location: ' . url('consultar'), true, 303);
            return;
        }
        [$booking, $token] = $this->bookingFromRequest($p);
        $this->view('site/manage', [
            'page' => 'marcacao',
            'title' => 'A tua marcação',
            'noindex' => true,
            'booking' => $booking,
            'token' => $token,
            'canCancel' => $this->app->bookings->customerCanCancel($booking),
            'pushKey' => $this->app->notifier->publicKey(),
        ]);
    }

    /** @param array<string,string> $p */
    public function cancel(array $p): void
    {
        $this->requireCsrf();
        [$booking, $token] = $this->bookingFromRequest($p);
        if ($this->app->bookings->cancelByCustomer($booking)) {
            $this->app->notifier->bookingCancelledByCustomer($booking);
            \DoubleA\Session::flash('success', 'A tua marcação foi cancelada. O horário ficou livre para outra pessoa.');
        } else {
            \DoubleA\Session::flash('error', 'Já não é possível cancelar esta marcação online. Contacta a barbearia.');
        }
        header('Location: ' . url('marcacao/' . $booking['reference'], ['t' => $token]), true, 303);
    }

    // ---------------- Consultar marcação pelo telemóvel ----------------

    private const LOOKUP_TTL = 1800;        // a consulta fica aberta 30 min nesta sessão
    private const LOOKUP_MAX_PER_IP = 15;   // tentativas por hora e por IP

    /** @return array{ids:list<int>, phone:string, name:string}|null */
    private function lookupSession(): ?array
    {
        $l = \DoubleA\Session::get('lookup');
        if (!is_array($l) || (int) ($l['at'] ?? 0) < time() - self::LOOKUP_TTL) {
            \DoubleA\Session::forget('lookup');
            return null;
        }
        return ['ids' => array_map('intval', (array) $l['ids']), 'phone' => (string) $l['phone'], 'name' => (string) $l['name']];
    }

    public function lookup(): void
    {
        header('Cache-Control: no-store, private');
        $l = $this->lookupSession();
        $bookings = [];
        if ($l !== null) {
            foreach ($l['ids'] as $id) {
                $b = $this->app->bookings->find($id);
                if ($b !== null) {
                    $bookings[] = $b + ['can_cancel' => $this->app->bookings->customerCanCancel($b)];
                }
            }
        }
        $this->view('site/lookup', [
            'page' => 'consultar',
            'title' => 'Consultar marcação',
            'description' => 'Consulta ou cancela a tua marcação na barbearia DoubleA com o teu telemóvel e o teu primeiro nome.',
            'lookup' => $l,
            'bookings' => $bookings,
            'pushKey' => $l === null ? null : $this->app->notifier->publicKey(),
        ]);
    }

    public function lookupSubmit(): void
    {
        $this->requireCsrf();
        $phone = $this->post('phone');
        $name = $this->post('name');
        $ip = client_ip();
        $limiter = $this->app->limiter;
        if ($limiter->tooMany('lookup_ip', $ip, self::LOOKUP_MAX_PER_IP, 3600)) {
            \DoubleA\Session::flash('error', 'Demasiadas tentativas. Espera um pouco e tenta de novo, ou contacta a barbearia.');
        } else {
            $limiter->hit('lookup_ip', $ip);
            $found = $this->app->bookings->findForCustomer($phone, $name);
            if ($found === null) {
                \DoubleA\Session::flash('error', 'Indica o telemóvel português com 9 dígitos (ex.: 912 345 678) e o primeiro nome que usaste na marcação.');
            } elseif ($found === []) {
                \DoubleA\Session::forget('lookup');
                \DoubleA\Session::flash('error', 'Não encontrámos marcações futuras com esse telemóvel e esse nome. Confirma os dados ou contacta a barbearia.');
            } else {
                session_regenerate_id(true);
                \DoubleA\Session::set('lookup', [
                    'ids' => array_map(static fn ($b) => (int) $b['id'], $found),
                    'phone' => (string) \DoubleA\Validator::ptMobile($phone),
                    'name' => trim($name),
                    'at' => time(),
                ]);
            }
        }
        header('Location: ' . url('consultar'), true, 303);
    }

    public function lookupCancel(): void
    {
        $this->requireCsrf();
        $l = $this->lookupSession();
        $id = (int) $this->post('id');
        if ($l === null || !in_array($id, $l['ids'], true) || ($b = $this->app->bookings->find($id)) === null) {
            \DoubleA\Session::flash('error', 'A consulta expirou. Volta a indicar o telemóvel e o nome.');
        } elseif ($this->app->bookings->cancelByCustomer($b)) {
            $this->app->notifier->bookingCancelledByCustomer($b);
            \DoubleA\Session::flash('success', 'A marcação ' . $b['reference'] . ' foi cancelada. O horário ficou livre para outra pessoa.');
        } else {
            \DoubleA\Session::flash('error', 'Já não é possível cancelar esta marcação online. Contacta a barbearia.');
        }
        header('Location: ' . url('consultar'), true, 303);
    }

    public function lookupEnd(): void
    {
        $this->requireCsrf();
        \DoubleA\Session::forget('lookup');
        header('Location: ' . url('consultar'), true, 303);
    }

    // ---------------- Avisos no telemóvel ----------------

    /** Liga este aparelho aos avisos do cliente: com a ligação da marcação ou com uma consulta aberta. */
    public function pushSubscribe(): void
    {
        $this->requireCsrf();
        $in = $this->jsonBody() ?? [];
        $sub = WebPush::parseSubscription($in['subscription'] ?? null);
        $audience = null;
        $b = null;
        if (is_string($in['ref'] ?? null) && is_string($in['token'] ?? null)) {
            $b = $this->app->bookings->findByToken($in['ref'], $in['token']);
            $audience = $b === null ? null : Notifier::customerAudience((string) $b['customer_phone'], (string) $b['customer_name']);
        } elseif (($l = $this->lookupSession()) !== null) {
            $audience = Notifier::customerAudience($l['phone'], $l['name']);
        }
        if ($sub === null || $audience === null || !$this->app->notifier->ready()) {
            $this->json(['error' => 'validation', 'message' => $audience === null
                ? 'Procura primeiro a tua marcação para ligar os avisos.'
                : 'Este navegador não permitiu ligar os avisos.'], 422);
            return;
        }
        $isNew = $this->app->notifier->subscribe($audience, $sub, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        // Ligou os avisos logo depois de marcar: a confirmação ainda não chegou a este aparelho
        if ($isNew && $b !== null && in_array($b['status'], ['pending', 'confirmed'], true)
            && Clock::now()->getTimestamp() - Clock::fromDb((string) $b['created_at'])->getTimestamp() < 900) {
            $this->app->notifier->bookingConfirmation($b, hash('sha256', $sub['endpoint']));
        }
        $this->json(['ok' => true]);
    }

    /** Desliga os avisos de cliente deste aparelho. */
    public function pushUnsubscribe(): void
    {
        $this->requireCsrf();
        $endpoint = $this->jsonBody()['endpoint'] ?? null;
        if (is_string($endpoint) && $this->app->notifier->ready()) {
            $this->app->notifier->unsubscribe('c', hash('sha256', $endpoint));
        }
        $this->json(['ok' => true]);
    }

    /** @param array<string,string> $p */
    public function ics(array $p): void
    {
        [$b] = $this->bookingFromRequest($p);
        $s = $this->app->settings;
        $fmt = static fn (string $db) => Clock::fromDb($db)->format('Ymd\THis\Z');
        $esc = static fn (string $v) => addcslashes(str_replace(["\r", "\n"], ['', '\\n'], $v), ',;\\');
        $names = implode(', ', array_map(static fn ($x) => $x['service_name'], $b['services']));
        $location = show_location($s) ? trim($s->get('address_line') . ', ' . $s->get('postal_code') . ' ' . $s->get('city'), ', ') : '';
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//DoubleA//Marcacoes//PT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . $b['reference'] . '@doublea',
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $fmt((string) $b['starts_at']),
            'DTEND:' . $fmt((string) $b['ends_at']),
            'SUMMARY:' . $esc($s->get('business_name') . ' — ' . $names),
            'DESCRIPTION:' . $esc('Referência ' . $b['reference'] . '. Profissional: ' . $b['staff_name']),
            'STATUS:' . ($b['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT', 'END:VCALENDAR',
        ];
        if ($location !== '') {
            array_splice($lines, array_search('END:VEVENT', $lines, true), 0, ['LOCATION:' . $esc($location)]);
        }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="doublea-' . $b['reference'] . '.ics"');
        header('Cache-Control: no-store, private');
        echo implode("\r\n", $lines) . "\r\n";
    }
}
