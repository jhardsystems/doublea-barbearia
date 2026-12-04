<?php
declare(strict_types=1);

/*
 * Cria (ou repõe a palavra-passe de) um administrador.
 *   php bin/create-admin.php email@dominio.pt "Nome"
 * A palavra-passe é pedida no terminal (ou lida de ADMIN_PASSWORD, útil em scripts locais).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\App;
use DoubleA\ValidationException;

$email = $argv[1] ?? '';
$name = $argv[2] ?? 'Administrador';
if ($email === '') {
    fwrite(STDERR, "Uso: php bin/create-admin.php email@dominio.pt \"Nome\"\n");
    exit(2);
}

$password = getenv('ADMIN_PASSWORD') ?: '';
foreach (array_slice($argv, 3) as $arg) {
    // --password-file=caminho : lê a palavra-passe da 1.ª linha de um ficheiro (útil em scripts)
    if (str_starts_with($arg, '--password-file=')) {
        $lines = @file(substr($arg, 16), FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $l) {
            if (preg_match('/^Palavra-passe:\s*(\S+)/u', $l, $m)) {
                $password = $m[1];
            }
        }
    }
}
if ($password === '') {
    echo 'Palavra-passe (mín. 12 caracteres, não aparece no ecrã): ';
    $canHide = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec');
    if ($canHide) {
        @shell_exec('stty -echo');
    }
    $password = trim((string) fgets(STDIN));
    if ($canHide) {
        @shell_exec('stty echo');
    }
    echo "\n";
}

try {
    $id = (new App())->auth->createAdmin($email, $name, $password);
    echo "Administrador #{$id} pronto: {$email}\n";
} catch (ValidationException $e) {
    fwrite(STDERR, implode("\n", $e->errors) . "\n");
    exit(1);
}
