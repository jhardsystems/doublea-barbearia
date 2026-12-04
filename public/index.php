<?php
declare(strict_types=1);

/*
 * Ponto de entrada público. Em produção este ficheiro fica em public_html/.
 * A aplicação (app/, bin/, database/, storage/, .env) fica numa pasta FORA de public_html.
 * Se essa pasta não for a pasta-mãe desta, cria public_html/app-path.php com:
 *   <?php return '/home/UTILIZADOR/doublea';
 */

// Servidor embutido do PHP (php -S, só desenvolvimento): servir ficheiros estáticos diretamente
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

$appRoot = is_file(__DIR__ . '/app-path.php') ? (require __DIR__ . '/app-path.php') : dirname(__DIR__);

require $appRoot . '/app/bootstrap.php';

(new DoubleA\App())->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
