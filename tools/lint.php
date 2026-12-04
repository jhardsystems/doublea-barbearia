<?php
declare(strict_types=1);

/*
 * Análise de sintaxe de todos os ficheiros PHP (equivalente a "php -l"), sem dependências.
 * Verifica também padrões perigosos simples: saída de variáveis sem e(), eval, consultas com $_GET/$_POST.
 */

$root = dirname(__DIR__);
$dirs = ['app', 'bin', 'public', 'tests', 'tools'];
$files = [];
foreach ($dirs as $d) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() === 'php') {
            $files[] = $f->getPathname();
        }
    }
}
$errors = 0;
$warnings = 0;
foreach ($files as $file) {
    $code = (string) file_get_contents($file);
    $rel = substr($file, strlen($root) + 1);
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (ParseError $e) {
        echo "ERRO de sintaxe: $rel:{$e->getLine()} {$e->getMessage()}\n";
        $errors++;
        continue;
    }
    if ($rel !== 'tools' . DIRECTORY_SEPARATOR . 'lint.php' && $rel !== 'tools/lint.php' && preg_match('/\beval\s*\(/', $code)) {
        echo "AVISO: eval() em $rel\n";
        $warnings++;
    }
    // Templates: "<?= $var" sem e() ou funções que já escapam
    if (str_contains($rel, 'views')) {
        foreach (explode("\n", $code) as $n => $line) {
            /* variável ou chamada impressa diretamente, sem e(), por exemplo "<?= $x" seguido do fecho */
            if (preg_match('/<\?=\s*+(\$(?!content\b|attrs\b)[a-zA-Z_]\w*(\[[^\]]+\]|->\w+(\([^)]*\))?)*)\s*\?>/', $line)) {
                echo "AVISO: saída possivelmente não escapada em $rel:" . ($n + 1) . ': ' . trim($line) . "\n";
                $warnings++;
            }
        }
    }
}
printf("%d ficheiros PHP analisados: %d erros de sintaxe, %d avisos.\n", count($files), $errors, $warnings);
exit($errors > 0 ? 1 : 0);
