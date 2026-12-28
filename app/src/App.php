<?php
declare(strict_types=1);

namespace DoubleA;

use DoubleA\Controllers\AdminController;
use DoubleA\Controllers\ApiController;
use DoubleA\Controllers\PwaController;
use DoubleA\Controllers\SiteController;

/** Contentor simples de serviços + encaminhamento de pedidos. */
final class App
{
    public readonly Database $db;
    public readonly Settings $settings;
    public readonly Availability $availability;
    public readonly RateLimiter $limiter;
    public readonly BookingService $bookings;
    public readonly Auth $auth;
    public readonly Calendar $calendar;
    public readonly Notifier $notifier;
    public readonly Accounting $accounting;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::fromEnv();
        $this->settings = new Settings($this->db);
        $this->availability = new Availability($this->db, $this->settings);
        $this->limiter = new RateLimiter($this->db);
        $this->bookings = new BookingService($this->db, $this->settings, $this->availability, $this->limiter);
        $this->auth = new Auth($this->db, $this->limiter);
        $this->calendar = new Calendar($this->db, $this->settings, $this->availability, $this->bookings);
        $this->notifier = new Notifier($this->db);
        $this->accounting = new Accounting($this->db);
    }

    /** @return list<array{0:string,1:string,2:array{0:class-string,1:string}}> */
    private function routes(): array
    {
        $s = SiteController::class;
        $api = ApiController::class;
        $a = AdminController::class;
        $pwa = PwaController::class;
        return [
            ['GET', '/', [$s, 'home']],
            ['GET', '/servicos', [$s, 'services']],
            ['GET', '/marcar', [$s, 'booking']],
            ['GET', '/privacidade', [$s, 'privacy']],
            ['GET', '/sitemap.xml', [$s, 'sitemap']],
            ['GET', '/consultar', [$s, 'lookup']],
            ['POST', '/consultar', [$s, 'lookupSubmit']],
            ['POST', '/consultar/cancelar', [$s, 'lookupCancel']],
            ['POST', '/consultar/sair', [$s, 'lookupEnd']],
            ['GET', '/marcacao/(?<ref>[A-Z0-9]{6})', [$s, 'manage']],
            ['POST', '/marcacao/(?<ref>[A-Z0-9]{6})/cancelar', [$s, 'cancel']],
            ['GET', '/marcacao/(?<ref>[A-Z0-9]{6})/calendario\.ics', [$s, 'ics']],

            ['GET', '/api/marcacao/config', [$api, 'config']],
            ['GET', '/api/marcacao/dias', [$api, 'days']],
            ['GET', '/api/marcacao/horarios', [$api, 'slots']],
            ['POST', '/api/marcacao', [$api, 'create']],

            ['GET', '/app', [$pwa, 'install']],
            ['GET', '/offline', [$pwa, 'offline']],
            ['GET', '/sw\.js', [$pwa, 'serviceWorker']],
            ['GET', '/app\.webmanifest', [$pwa, 'siteManifest']],
            ['GET', '/painel\.webmanifest', [$pwa, 'adminManifest']],
            ['POST', '/api/avisos', [$s, 'pushSubscribe']],
            ['POST', '/api/avisos/desligar', [$s, 'pushUnsubscribe']],
            ['POST', '/api/avisos/renovar', [$pwa, 'renew']],

            ['GET', '/admin/app', [$a, 'app']],
            ['POST', '/admin/app/lembrete', [$a, 'reminderSave']],
            ['POST', '/admin/app/aparelhos/(?<id>\d+)/apagar', [$a, 'deviceDelete']],
            ['POST', '/admin/api/avisos', [$a, 'pushSubscribe']],
            ['POST', '/admin/api/avisos/desligar', [$a, 'pushUnsubscribe']],
            ['POST', '/admin/api/avisos/teste', [$a, 'pushTest']],

            ['GET', '/admin/entrar', [$a, 'loginForm']],
            ['POST', '/admin/entrar', [$a, 'login']],
            ['POST', '/admin/sair', [$a, 'logout']],
            ['GET', '/admin', [$a, 'agenda']],
            ['GET', '/admin/calendario', [$a, 'calendar']],
            ['GET', '/admin/contabilidade', [$a, 'accounting']],
            ['GET', '/admin/api/calendario', [$a, 'calendarDay']],
            ['POST', '/admin/api/marcacoes/(?<id>\d+)/mover', [$a, 'calendarMove']],
            ['POST', '/admin/api/marcacoes/(?<id>\d+)/estado', [$a, 'calendarStatus']],
            ['POST', '/admin/api/encaixe', [$a, 'calendarWalkIn']],
            ['GET', '/admin/marcacoes/(?<id>\d+)', [$a, 'bookingShow']],
            ['POST', '/admin/marcacoes/(?<id>\d+)/estado', [$a, 'bookingStatus']],
            ['POST', '/admin/marcacoes/(?<id>\d+)/notas', [$a, 'bookingNotes']],
            ['GET', '/admin/servicos', [$a, 'services']],
            ['GET', '/admin/servicos/novo', [$a, 'serviceForm']],
            ['GET', '/admin/servicos/(?<id>\d+)', [$a, 'serviceForm']],
            ['POST', '/admin/servicos/guardar', [$a, 'serviceSave']],
            ['POST', '/admin/servicos/(?<id>\d+)/apagar', [$a, 'serviceDelete']],
            ['GET', '/admin/profissionais', [$a, 'staff']],
            ['GET', '/admin/profissionais/novo', [$a, 'staffForm']],
            ['GET', '/admin/profissionais/(?<id>\d+)', [$a, 'staffForm']],
            ['POST', '/admin/profissionais/guardar', [$a, 'staffSave']],
            ['POST', '/admin/profissionais/(?<id>\d+)/apagar', [$a, 'staffDelete']],
            ['GET', '/admin/horario', [$a, 'hours']],
            ['POST', '/admin/horario', [$a, 'hoursSave']],
            ['POST', '/admin/horario/pausas', [$a, 'breakAdd']],
            ['POST', '/admin/horario/pausas/(?<id>\d+)/apagar', [$a, 'breakDelete']],
            ['GET', '/admin/indisponibilidades', [$a, 'timeOff']],
            ['POST', '/admin/indisponibilidades', [$a, 'timeOffAdd']],
            ['POST', '/admin/indisponibilidades/(?<id>\d+)/apagar', [$a, 'timeOffDelete']],
            ['GET', '/admin/definicoes', [$a, 'settings']],
            ['POST', '/admin/definicoes/(?<group>negocio|marcacoes|privacidade)', [$a, 'settingsSave']],
            ['GET', '/admin/conta', [$a, 'account']],
            ['POST', '/admin/conta', [$a, 'accountSave']],
        ];
    }

    public function handle(string $method, string $uri): void
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $base = base_path();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . trim($path, '/');
        $method = strtoupper($method);
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        self::sendSecurityHeaders(str_starts_with($path, '/admin'));

        try {
            $allowed = [];
            foreach ($this->routes() as [$m, $pattern, $handler]) {
                if (!preg_match('~^' . $pattern . '$~', $path, $match)) {
                    continue;
                }
                if ($m !== $method) {
                    $allowed[] = $m;
                    continue;
                }
                $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
                [$class, $action] = $handler;
                (new $class($this))->$action($params);
                return;
            }
            if ($allowed !== []) {
                header('Allow: ' . implode(', ', array_unique($allowed)));
                throw new HttpException(405);
            }
            throw new HttpException(404);
        } catch (HttpException $e) {
            $this->renderError($e->status, $path);
        } catch (\Throwable $e) {
            app_log('error', get_class($e) . ': ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(), 'path' => $path]);
            if (Env::bool('APP_DEBUG')) {
                throw $e;
            }
            $this->renderError(500, $path);
        } finally {
            $this->notifier->flush();
        }
    }

    private function renderError(int $status, string $path): void
    {
        if (!headers_sent()) {
            http_response_code($status);
        }
        if (str_starts_with($path, '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $status === 404 ? 'not_found' : ($status === 405 ? 'method_not_allowed' : 'server_error'),
                'message' => $status >= 500 ? 'Ocorreu um erro inesperado. Tenta novamente dentro de instantes.' : 'Pedido inválido.']);
            return;
        }
        try {
            echo View::render('site/error', ['app' => $this, 'settings' => $this->settings, 'status' => $status, 'title' => 'Erro ' . $status, 'page' => 'erro']);
        } catch (\Throwable) {
            echo '<!doctype html><meta charset="utf-8"><title>Erro</title><p>Ocorreu um erro. Tenta novamente mais tarde.</p>';
        }
    }

    public static function sendSecurityHeaders(bool $private): void
    {
        if (headers_sent()) {
            return;
        }
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), interest-cohort=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        if (Session::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
        if ($private) {
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }
}
