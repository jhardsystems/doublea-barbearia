<?php
declare(strict_types=1);

namespace DoubleA\Controllers;

use DoubleA\HttpException;
use DoubleA\WebPush;

/** App instalável (PWA): manifestos, service worker, página de instalação e renovação de avisos. */
final class PwaController extends Controller
{
    private function requireEnabled(): void
    {
        if (!pwa_enabled()) {
            throw new HttpException(404);
        }
    }

    public function install(): void
    {
        $this->requireEnabled();
        $this->view('site/app', [
            'page' => 'app',
            'title' => 'Instalar a app',
            'description' => 'Instala a app da barbearia DoubleA no telemóvel: marca, consulta e recebe um aviso se o horário mudar.',
        ]);
    }

    public function offline(): void
    {
        $this->requireEnabled();
        $this->view('site/offline', ['page' => 'offline', 'title' => 'Sem ligação', 'noindex' => true]);
    }

    public function siteManifest(): void
    {
        $name = $this->app->settings->get('business_name');
        $this->manifest('app', [
            'id' => url('/'),
            'name' => $name . ' Barbearia',
            'short_name' => $name,
            'description' => 'Marca, consulta e recebe avisos das tuas marcações.',
            'start_url' => url('/', ['origem' => 'app']),
            'scope' => url('/'),
            'background_color' => '#0a0907',
            'theme_color' => '#0a0907',
            // Permite ao site saber que já está instalado neste aparelho (não volta a sugerir a app).
            'related_applications' => [['platform' => 'webapp', 'url' => absolute_url('app.webmanifest'), 'id' => url('/')]],
            'shortcuts' => [
                ['name' => 'Marcar', 'url' => url('marcar')],
                ['name' => 'Consultar marcação', 'url' => url('consultar')],
            ],
        ]);
    }

    public function adminManifest(): void
    {
        $this->manifest('painel', [
            'id' => url('admin'),
            'name' => 'Painel ' . $this->app->settings->get('business_name'),
            'short_name' => 'Painel',
            'start_url' => url('admin'),
            'scope' => url('admin'),
            'background_color' => '#000000',
            'theme_color' => '#000000',
            'shortcuts' => [
                ['name' => 'Calendário', 'url' => url('admin/calendario')],
            ],
        ]);
    }

    /** @param array<string,mixed> $data */
    private function manifest(string $icon, array $data): void
    {
        $this->requireEnabled();
        $icons = [];
        foreach ([192, 512] as $size) {
            $icons[] = ['src' => asset("icons/{$icon}-{$size}.png"), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => 'any'];
        }
        $icons[] = ['src' => asset("icons/{$icon}-maskable-512.png"), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'];
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache');
        echo json_encode(['lang' => 'pt-PT', 'dir' => 'ltr', 'display' => 'standalone'] + $data + ['icons' => $icons], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Servido pelo PHP para nunca ficar preso na cache longa dos ficheiros estáticos. */
    public function serviceWorker(): void
    {
        $this->requireEnabled();
        $precache = array_map('asset', ['css/site.css', 'js/head.js', 'js/site.js', 'js/pwa.js']);
        array_push($precache, url('offline'), url('assets/fonts/big-shoulders-latin-wght.woff2'), url('assets/fonts/atkinson-next-latin-wght.woff2'));
        $code = (string) file_get_contents(APP_ROOT . '/app/pwa/sw.js');
        $config = [
            'version' => substr(sha1($code . implode('|', $precache)), 0, 12),
            'base' => url('/'),
            'offline' => url('offline'),
            'precache' => $precache,
            'icon' => asset('icons/app-192.png'),
            'adminIcon' => asset('icons/painel-192.png'),
            'badge' => asset('icons/badge-96.png'),
        ];
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        header('Service-Worker-Allowed: ' . url('/'));
        echo 'const CONFIG = ' . json_encode($config, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ";\n" . $code;
    }

    /**
     * O navegador trocou o endereço de avisos deste aparelho. Pode vir do service worker, sem sessão:
     * a prova é conhecer o endereço antigo, que só o próprio aparelho e o servidor têm.
     */
    public function renew(): void
    {
        $in = $this->jsonBody();
        $sub = WebPush::parseSubscription($in['subscription'] ?? null);
        $old = $in['old'] ?? null;
        $ip = client_ip();
        if ($this->app->limiter->tooMany('push_renew', $ip, 30, 3600)) {
            $this->json(['error' => 'rate_limited'], 429);
            return;
        }
        $this->app->limiter->hit('push_renew', $ip);
        if ($sub === null || !is_string($old) || !$this->app->notifier->ready()) {
            $this->json(['error' => 'bad_request'], 400);
            return;
        }
        $this->json(['ok' => $this->app->notifier->renew($old, $sub, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))]);
    }
}
