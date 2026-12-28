<?php
declare(strict_types=1);

/*
 * Gera as páginas públicas estáticas para o GitHub Pages a partir das MESMAS views PHP.
 * Corre só no build (php-wasm): node tools/php.mjs pages-build/render.php <dados.json> <pasta-saida> <base> <url>
 *
 * <dados.json> é a resposta da função site_info() do Supabase (serviços, equipa, horário, definições).
 * Os dados são copiados para uma base SQLite temporária e as páginas são renderizadas como no servidor.
 * O que muda com o tempo (próximas horas livres, "aberto agora") é atualizado no navegador por pages.js.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

[$_, $dataFile, $outDir, $base, $siteUrl] = $argv + [null, null, null, '', ''];
if (!$dataFile || !$outDir) {
    fwrite(STDERR, "Uso: render.php <dados.json> <saida> <base> <url>\n");
    exit(2);
}

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\App;
use DoubleA\Database;
use DoubleA\Env;
use DoubleA\Schema;
use DoubleA\View;

$dbRel = 'storage/pages-build.sqlite';
$dbPath = APP_ROOT . '/' . $dbRel;
foreach ([$dbPath, "$dbPath-wal", "$dbPath-shm", "$dbPath-journal"] as $f) {
    if (is_file($f)) {
        unlink($f);
    }
}
Env::set('APP_ENV', 'production');
Env::set('APP_DEBUG', in_array('--debug', $argv, true) ? 'true' : 'false');
Env::set('DB_DRIVER', 'sqlite');
Env::set('DB_SQLITE_PATH', $dbRel);
Env::set('APP_BASE_PATH', rtrim((string) $base, '/'));
Env::set('APP_URL', rtrim((string) $siteUrl, '/'));
Env::set('APP_KEY', 'pages-build-only');
Env::set('PWA_ENABLED', 'false'); // sem servidor não há avisos nem página da app

$data = json_decode((string) file_get_contents($dataFile), true, 32, JSON_THROW_ON_ERROR);
$db = Database::fromEnv();
Schema::install($db);
$now = gmdate('Y-m-d H:i:s');

$db->transaction(function (Database $db) use ($data, $now) {
    foreach ($data['settings'] ?? [] as $k => $v) {
        $db->run('DELETE FROM settings WHERE setting_key = ?', [$k]);
        $db->run('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)', [$k, (string) $v]);
    }
    foreach ($data['services'] ?? [] as $s) {
        $db->insert('services', [
            'id' => (int) $s['id'], 'name' => $s['name'], 'description' => $s['description'],
            'duration_min' => (int) $s['duration_min'], 'price_cents' => (int) $s['price_cents'],
            'price_from' => $s['price_from'] ? 1 : 0, 'is_featured' => $s['is_featured'] ? 1 : 0, 'is_active' => 1,
            'is_placeholder' => $s['is_placeholder'] ? 1 : 0, 'sort_order' => (int) $s['sort_order'],
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }
    foreach ($data['staff'] ?? [] as $p) {
        $db->insert('staff', [
            'id' => (int) $p['id'], 'name' => $p['name'], 'role_title' => $p['role_title'], 'bio' => $p['bio'],
            'is_active' => 1, 'is_placeholder' => $p['is_placeholder'] ? 1 : 0, 'sort_order' => (int) $p['sort_order'],
            'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($p['services'] as $sid) {
            $db->insert('staff_services', ['staff_id' => (int) $p['id'], 'service_id' => (int) $sid]);
        }
    }
    foreach ($data['hours'] ?? [] as $h) {
        $db->update('business_hours', ['is_open' => $h['open'] ? 1 : 0, 'opens_at' => $h['opens'], 'closes_at' => $h['closes']], ['weekday' => (int) $h['weekday']]);
        foreach ($h['breaks'] as $b) {
            $db->insert('breaks', ['weekday' => (int) $h['weekday'], 'starts_at' => $b['starts_at'], 'ends_at' => $b['ends_at'], 'label' => $b['label']]);
        }
    }
});

$app = new App($db);
$log = [];

/** Renderiza uma rota GET como o servidor faria. */
$render = static function (string $path) use ($app): string {
    ob_start();
    try {
        $app->handle('GET', rtrim(\base_path(), '/') . $path);
    } catch (\Throwable $e) {
        ob_end_clean();
        echo get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n";
        exit(1);
    }
    return (string) ob_get_clean();
};

$pages = [
    'index.html' => '/',
    'servicos.html' => '/servicos',
    'marcar.html' => '/marcar',
    'privacidade.html' => '/privacidade',
    '404.html' => '/pagina-que-nao-existe',
];
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}
foreach ($pages as $file => $path) {
    $html = $render($path);
    $expect404 = $file === '404.html';
    if (!str_contains($html, '</html>') || (!$expect404 && str_contains($html, 'class="error'))
        || (!$expect404 && preg_match('~<title>Erro \d{3}~', $html))) {
        preg_match('~<title>([^<]*)~', $html, $m);
        fwrite(STDERR, "Falhou a renderizar $path (" . ($m[1] ?? 'sem título') . ")\n");
        if (is_file(APP_ROOT . '/storage/logs/app.log')) {
            fwrite(STDERR, implode('', array_slice(file(APP_ROOT . '/storage/logs/app.log') ?: [], -3)));
        }
        exit(1);
    }
    file_put_contents("$outDir/$file", $html);
    $log[] = "  $file";
}

// Página "A tua marcação" (preenchida no navegador por pages.js com a referência e o token do link)
$settings = $app->settings;
$html = View::render('site/manage-static', [
    'settings' => $settings, 'app' => $app, 'page' => 'marcacao', 'title' => 'A tua marcação', 'noindex' => true,
]);
file_put_contents("$outDir/marcacao.html", $html);
$log[] = '  marcacao.html';

// Sitemap
$urls = ['/', '/servicos', '/marcar', '/privacidade'];
$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($urls as $u) {
    $xml .= '<url><loc>' . e(absolute_url($u)) . '</loc></url>';
}
file_put_contents("$outDir/sitemap.xml", $xml . '</urlset>');

$db = null;
$app = null;
@unlink($dbPath);
// Só no fim: escrever antes faria falhar os header() das páginas seguintes.
echo implode("\n", $log) . "\nPáginas geradas em $outDir\n";
