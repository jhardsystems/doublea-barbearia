<?php
declare(strict_types=1);

/*
 * Instalação da base de dados.
 *   php bin/install.php            -> cria as tabelas (não apaga nada)
 *   php bin/install.php --demo     -> cria as tabelas e insere dados DEMONSTRATIVOS (se estiverem vazias)
 *   php bin/install.php --reset --demo  -> APENAS SQLite local: apaga a base de dados e recria
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\Clock;
use DoubleA\Database;
use DoubleA\Env;

$args = array_slice($argv, 1);
$demo = in_array('--demo', $args, true);
$reset = in_array('--reset', $args, true);
$driver = Env::get('DB_DRIVER', 'mysql');

if ($reset) {
    if ($driver !== 'sqlite') {
        fwrite(STDERR, "--reset só é permitido com SQLite (desenvolvimento).\n");
        exit(1);
    }
    $path = APP_ROOT . '/' . Env::get('DB_SQLITE_PATH', 'storage/database.sqlite');
    foreach ([$path, "$path-wal", "$path-shm", "$path-journal"] as $f) {
        if (is_file($f)) {
            unlink($f);
        }
    }
}

$db = Database::fromEnv();
// Cria as tabelas e o horário base (tudo fechado, para nunca abrir marcações sem configuração)
\DoubleA\Schema::install($db);
echo "Tabelas criadas/verificadas ({$driver}).\n";

if (!$demo) {
    echo "Sem dados demonstrativos. Configura serviços, profissionais e horário no painel.\n";
    exit(0);
}

if ((int) $db->value('SELECT COUNT(*) FROM services') > 0) {
    echo "Já existem serviços — dados demonstrativos não inseridos.\n";
    exit(0);
}

$now = Clock::nowDb();
$db->transaction(function (Database $db) use ($now) {
    // DADOS DEMONSTRATIVOS — nomes, durações e preços PROVISÓRIOS, a substituir no painel.
    $services = [
        ['Corte de cabelo', 'Corte à tesoura e/ou máquina, lavagem e finalização.', 30, 1500, 0, 1],
        ['Barba', 'Aparar e desenhar a barba, toalha quente e acabamento à navalha.', 20, 1000, 0, 1],
        ['Corte e barba', 'Os dois serviços numa só marcação.', 50, 2300, 0, 1],
        ['Corte com máquina (um pente)', 'Corte rápido com máquina e acabamento do contorno.', 20, 1000, 0, 0],
        ['Corte júnior', 'Para clientes até aos 12 anos.', 30, 1200, 0, 1],
        ['Desenho de contorno', 'Acerto do contorno do cabelo e da nuca entre cortes.', 15, 500, 0, 0],
        ['Coloração de barba', 'Uniformização da cor da barba. Preço final depende do caso.', 30, 1500, 1, 0],
    ];
    $serviceIds = [];
    foreach ($services as $i => [$name, $desc, $dur, $price, $from, $featured]) {
        $serviceIds[] = $db->insert('services', [
            'name' => $name, 'description' => $desc, 'duration_min' => $dur, 'price_cents' => $price,
            'price_from' => $from, 'is_featured' => $featured, 'is_active' => 1, 'is_placeholder' => 1,
            'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    $staff = [
        ['Profissional 1', 'Barbeiro (exemplo)'],
        ['Profissional 2', 'Barbeiro (exemplo)'],
    ];
    foreach ($staff as $i => [$name, $role]) {
        $sid = $db->insert('staff', [
            'name' => $name, 'role_title' => $role, 'bio' => '', 'is_active' => 1, 'is_placeholder' => 1,
            'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($serviceIds as $j => $svc) {
            // o "Profissional 2" de exemplo não faz coloração, para demonstrar a filtragem
            if ($i === 1 && $j === 6) {
                continue;
            }
            $db->insert('staff_services', ['staff_id' => $sid, 'service_id' => $svc]);
        }
    }

    // Horário DEMONSTRATIVO: terça a sábado, com pausa de almoço
    $hours = [1 => [0, '09:30', '19:00'], 2 => [1, '09:30', '19:00'], 3 => [1, '09:30', '19:00'], 4 => [1, '09:30', '19:00'],
        5 => [1, '09:30', '20:00'], 6 => [1, '09:00', '17:00'], 7 => [0, '09:00', '13:00']];
    foreach ($hours as $wd => [$open, $o, $c]) {
        $db->update('business_hours', ['is_open' => $open, 'opens_at' => $o, 'closes_at' => $c], ['weekday' => $wd]);
        if ($open && $wd <= 5) {
            $db->insert('breaks', ['weekday' => $wd, 'starts_at' => '13:00', 'ends_at' => '14:00', 'label' => 'Almoço']);
        }
    }
});
echo "Dados demonstrativos inseridos (serviços, 2 profissionais de exemplo, horário provisório).\n";
