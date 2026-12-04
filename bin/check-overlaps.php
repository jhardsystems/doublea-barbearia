<?php
declare(strict_types=1);

/*
 * Verificação de integridade: lista marcações ativas sobrepostas para o mesmo profissional.
 *   php bin/check-overlaps.php     (código de saída 1 se encontrar sobreposições)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\Database;

$db = Database::fromEnv();
$rows = $db->all(
    "SELECT a.reference AS a_ref, b.reference AS b_ref, a.staff_id, a.starts_at AS a_start, a.ends_at AS a_end, b.starts_at AS b_start, b.ends_at AS b_end
     FROM bookings a JOIN bookings b ON a.staff_id = b.staff_id AND a.id < b.id
     WHERE a.status IN ('pending','confirmed') AND b.status IN ('pending','confirmed')
       AND a.starts_at < b.ends_at AND b.starts_at < a.ends_at"
);
$total = (int) $db->value("SELECT COUNT(*) FROM bookings WHERE status IN ('pending','confirmed')");
if ($rows === []) {
    echo "OK: {$total} marcações ativas, nenhuma sobreposição.\n";
    exit(0);
}
foreach ($rows as $r) {
    echo "SOBREPOSIÇÃO: {$r['a_ref']} ({$r['a_start']}–{$r['a_end']}) e {$r['b_ref']} ({$r['b_start']}–{$r['b_end']}), profissional #{$r['staff_id']} (UTC)\n";
}
exit(1);
