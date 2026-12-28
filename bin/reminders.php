<?php
declare(strict_types=1);

/*
 * Lembretes ao cliente antes da hora marcada (tarefa cron no cPanel, de 15 em 15 minutos):
 *   /opt/cpanel/ea-php83/root/usr/bin/php /home/UTILIZADOR/doublea/bin/reminders.php >/dev/null 2>&1
 *
 * O tempo de antecedência escolhe-se no painel, em App e avisos.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\App;
use DoubleA\Notifier;

try {
    $app = new App();
    $sent = $app->notifier->remindDue($app->settings->int('reminder_min'));
    $app->notifier->flush();
    Notifier::markReminderRun();
    echo "Lembretes enviados: {$sent}\n";
} catch (\Throwable $e) {
    app_log('error', 'Lembretes: ' . $e->getMessage());
    fwrite(STDERR, "Lembretes: falhou, ver storage/logs/app.log\n");
    exit(1);
}
