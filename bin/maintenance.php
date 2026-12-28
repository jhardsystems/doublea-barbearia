<?php
declare(strict_types=1);

/*
 * Manutenção diária (tarefa cron no cPanel), por exemplo às 04:00:
 *   /opt/cpanel/ea-php82/root/usr/bin/php /home/UTILIZADOR/doublea/bin/maintenance.php
 *
 * - Anonimiza dados pessoais de marcações antigas (prazo nas Definições > Privacidade).
 * - Limpa registos antigos de limitação de tentativas.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\App;

$app = new App();
$months = max(1, $app->settings->int('data_retention_months'));
$anon = $app->bookings->anonymizeOlderThan($months);
$purged = $app->limiter->purgeOlderThan(2 * 86400);
$app->notifier->purgeCustomers($months);
$msg = sprintf('Manutenção: %d marcações anonimizadas (> %d meses), %d registos de tentativas removidos.', $anon, $months, $purged);
app_log('info', $msg);
echo $msg . "\n";
