<?php
declare(strict_types=1);

/*
 * Testes automáticos (sem dependências). Usam uma base SQLite temporária em storage/test.sqlite.
 *   npm test        (local, PHP em WebAssembly)
 *   php tests/run.php   (em qualquer PHP 8.1+ com pdo_sqlite)
 */

require __DIR__ . '/../app/bootstrap.php';

use DoubleA\Accounting;
use DoubleA\App;
use DoubleA\Auth;
use DoubleA\Availability;
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;
use DoubleA\Database;
use DoubleA\Env;
use DoubleA\Notifier;
use DoubleA\Schema;
use DoubleA\Settings;
use DoubleA\SlotUnavailableException;
use DoubleA\TimeOff;
use DoubleA\ValidationException;
use DoubleA\Validator;
use DoubleA\WebPush;

// A sessão tem de começar antes de qualquer saída (como num pedido HTTP real)
\DoubleA\Session::start();
ob_start(); // sem saída enviada, os testes do login podem renovar o identificador de sessão

set_exception_handler(static function (\Throwable $e): void {
    echo "\nERRO INESPERADO: " . get_class($e) . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine() . "\n";
    exit(2);
});

$GLOBALS['__pass'] = 0;
$GLOBALS['__fail'] = [];

function check(bool $cond, string $label): void
{
    if ($cond) {
        $GLOBALS['__pass']++;
    } else {
        $GLOBALS['__fail'][] = $label;
        echo "  FALHOU: $label\n";
    }
}

function eq(mixed $a, mixed $b, string $label): void
{
    check($a === $b, $label . ($a === $b ? '' : ' (obtido: ' . json_encode($a, JSON_UNESCAPED_UNICODE) . ', esperado: ' . json_encode($b, JSON_UNESCAPED_UNICODE) . ')'));
}

/** @return string|null classe da exceção lançada */
function throws(callable $fn): ?string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return get_class($e);
    }
    return null;
}

function section(string $name): void
{
    echo "- $name\n";
}

// ---------- preparação: base de dados limpa ----------
$dbPath = APP_ROOT . '/storage/test.sqlite';
foreach ([$dbPath, "$dbPath-journal", "$dbPath-wal", "$dbPath-shm"] as $f) {
    if (is_file($f)) {
        unlink($f);
    }
}
Env::set('DB_DRIVER', 'sqlite');
Env::set('DB_SQLITE_PATH', 'storage/test.sqlite');
$db = Database::fromEnv();
Schema::install($db);
$app = new App($db);

$now = Clock::nowDb();
$svc = static function (string $name, int $dur, int $price) use ($db, $now): int {
    return $db->insert('services', ['name' => $name, 'description' => '', 'duration_min' => $dur, 'price_cents' => $price,
        'price_from' => 0, 'is_featured' => 0, 'is_active' => 1, 'is_placeholder' => 0, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
};
$cut = $svc('Corte', 30, 1500);
$combo = $svc('Corte e barba', 50, 2300);
$color = $svc('Coloração', 30, 1500);
$inactive = $svc('Antigo', 30, 1000);
$db->update('services', ['is_active' => 0], ['id' => $inactive]);

$s1 = $db->insert('staff', ['name' => 'Ana', 'role_title' => '', 'bio' => '', 'is_active' => 1, 'is_placeholder' => 0, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
$s2 = $db->insert('staff', ['name' => 'Bruno', 'role_title' => '', 'bio' => '', 'is_active' => 1, 'is_placeholder' => 0, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now]);
foreach ([[$s1, $cut], [$s1, $combo], [$s1, $color], [$s2, $cut], [$s2, $combo]] as [$a, $b]) {
    $db->insert('staff_services', ['staff_id' => $a, 'service_id' => $b]);
}
// Terça a sábado 09:30–19:00 com almoço 13:00–14:00 às terças
foreach ([2, 3, 4, 5, 6] as $wd) {
    $db->update('business_hours', ['is_open' => 1, 'opens_at' => '09:30', 'closes_at' => '19:00'], ['weekday' => $wd]);
}
$db->insert('breaks', ['weekday' => 2, 'starts_at' => '13:00', 'ends_at' => '14:00', 'label' => 'Almoço']);
$app->settings->save(['slot_step_min' => '15', 'buffer_min' => '0', 'min_notice_min' => '60', 'max_advance_days' => '60', 'auto_confirm' => '1', 'staff_selection_enabled' => '1', 'allow_customer_cancel' => '1', 'cancel_min_hours' => '24']);

// "Agora" = segunda-feira, 30/11/2026, 10:00 em Lisboa (inverno: UTC+0)
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));
$av = $app->availability;
$bk = $app->bookings;
$times = static fn (array $slots) => array_map(static fn ($s) => $s['time'], $slots);
$TUE = '2026-12-01';

// ---------- disponibilidade ----------
section('Disponibilidade básica');
$slots = $av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE];
$t = $times($slots);
eq($t[0] ?? null, '09:30', 'primeiro horário = abertura');
eq(end($t), '18:30', 'último horário termina à hora de fecho (30 min)');
check(in_array('12:30', $t, true), '12:30 disponível (acaba às 13:00, início da pausa)');
check(!in_array('12:45', $t, true), '12:45 indisponível (sobrepõe a pausa)');
check(!in_array('13:00', $t, true) && !in_array('13:45', $t, true), 'sem horários dentro da pausa');
check(in_array('14:00', $t, true), '14:00 disponível (fim da pausa)');
eq($av->slotsForRange('2026-11-30', '2026-11-30', 30, [$s1])['2026-11-30'], [], 'segunda-feira fechada');
eq($av->slotsForRange('2026-11-29', '2026-11-29', 30, [$s1])['2026-11-29'], [], 'datas passadas sem horários');
$t50 = $times($av->slotsForRange($TUE, $TUE, 50, [$s1])[$TUE]);
eq(end($t50), '18:00', 'duração de 50 min: último início 18:00 (18:15 já passaria das 19:00)');
check(in_array('12:00', $t50, true), '50 min às 12:00 cabe antes da pausa (termina 12:50)');
check(!in_array('12:15', $t50, true), '50 min às 12:15 não cabe (termina 13:05)');

section('Antecedência mínima e limite futuro');
Clock::freeze(new DateTimeImmutable('2026-12-01 10:05', Clock::local()));
$t = $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]);
eq($t[0] ?? null, '11:15', 'com 60 min de antecedência, às 10:05 o primeiro horário é 11:15');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));
$far = '2027-02-02';
eq($av->slotsForRange($far, $far, 30, [$s1])[$far], [], 'além de max_advance_days (60) não há horários');

section('Profissionais elegíveis');
eq(array_map(static fn ($s) => (int) $s['id'], $av->eligibleStaff([$cut])), [$s1, $s2], 'corte: os dois profissionais');
eq(array_map(static fn ($s) => (int) $s['id'], $av->eligibleStaff([$cut, $color])), [$s1], 'corte + coloração: só quem faz ambos');
eq($av->eligibleStaff([$color], $s2), [], 'profissional que não faz o serviço não é elegível');
eq(throws(fn () => $av->resolveServices([$inactive])), ValidationException::class, 'serviço inativo é recusado');
eq(throws(fn () => $av->resolveServices([])), ValidationException::class, 'sem serviços é recusado');
eq(throws(fn () => $av->resolveServices(['1 OR 1=1'])), ValidationException::class, 'id de serviço malformado é recusado');
eq(count($av->resolveServices([(string) $cut, $cut])), 1, 'serviços repetidos contam uma vez');

// ---------- marcações ----------
section('Criar marcações e impedir sobreposições');
$base = ['name' => 'Cliente Teste', 'phone' => '912 345 678', 'email' => '', 'notes' => '', 'date' => $TUE];
$r1 = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => (string) $s1, 'time' => '10:00']), '10.0.0.1');
eq($r1['booking']['status'], 'confirmed', 'marcação criada e confirmada automaticamente');
eq($r1['booking']['customer_phone'], '+351912345678', 'telemóvel normalizado para +351');
eq(strlen($r1['token']), 48, 'token de gestão com 48 caracteres hex');
check(hash('sha256', $r1['token']) === $r1['booking']['manage_token_hash'], 'só o hash do token é guardado');
eq(Clock::toLocal($r1['booking']['starts_at'])->format('Y-m-d H:i'), '2026-12-01 10:00', 'início guardado em UTC e lido em hora de Lisboa');

$ana = $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]);
check(!in_array('10:00', $ana, true), 'Ana deixa de ter 10:00');
check(!in_array('09:45', $ana, true), 'Ana: 09:45 (30 min) sobrepõe a marcação das 10:00');
check(in_array('09:30', $ana, true) && in_array('10:30', $ana, true), 'Ana: 09:30 e 10:30 continuam livres');
$any = $times($av->slotsForRange($TUE, $TUE, 30, [$s1, $s2])[$TUE]);
check(in_array('10:00', $any, true), 'com "sem preferência", 10:00 continua livre (Bruno)');

eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => (string) $s1, 'time' => '10:00', 'phone' => '913 000 001']), '10.0.0.2')), SlotUnavailableException::class, 'mesmo horário e profissional: recusado no servidor');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$combo], 'staff_id' => (string) $s1, 'time' => '09:30', 'phone' => '913 000 002']), '10.0.0.2')), SlotUnavailableException::class, 'serviço de 50 min às 09:30 colide com as 10:00');
$r2 = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'time' => '10:00', 'phone' => '913 000 003']), '10.0.0.3');
eq((int) $r2['booking']['staff_id'], $s2, '"sem preferência" atribui o profissional livre (Bruno)');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'time' => '10:00', 'phone' => '913 000 004']), '10.0.0.4')), SlotUnavailableException::class, 'todos ocupados às 10:00: recusado');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'time' => '10:10', 'phone' => '913 000 005']), '10.0.0.5')), SlotUnavailableException::class, 'hora fora da grelha (10:10) recusada');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'time' => '13:15', 'phone' => '913 000 006']), '10.0.0.6')), SlotUnavailableException::class, 'hora dentro da pausa recusada');
eq(throws(fn () => $bk->create(array_merge($base, ['date' => '2026-11-30', 'services' => [$cut], 'staff_id' => 'any', 'time' => '11:00', 'phone' => '913 000 007']), '10.0.0.7')), SlotUnavailableException::class, 'dia fechado recusado');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$color], 'staff_id' => (string) $s2, 'time' => '15:00', 'phone' => '913 000 008']), '10.0.0.8')), SlotUnavailableException::class, 'profissional que não faz o serviço recusado');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'time' => '25:00', 'phone' => '913 000 009']), '10.0.0.9')), ValidationException::class, 'hora inválida recusada');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'date' => '2026-02-30', 'time' => '10:00', 'phone' => '913 000 010']), '10.0.0.10')), ValidationException::class, 'data inexistente recusada');

section('Marcar logo a seguir ao fim da marcação anterior');
$app->settings->save(['slot_step_min' => '30']);
$rGap = $bk->create(array_merge($base, ['services' => [$combo], 'staff_id' => (string) $s1, 'time' => '14:00', 'phone' => '913 000 012']), '10.0.0.12');
$ana = $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]);
check(in_array('14:50', $ana, true), 'serviço de 50 min às 14:00: 14:50 aparece mesmo com grelha de 30 min');
check(!in_array('14:30', $ana, true), '14:30 continua ocupado');
check(in_array('15:00', $ana, true), 'a grelha normal (15:00) continua disponível');
$rNext = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => (string) $s1, 'time' => '14:50', 'phone' => '913 000 013']), '10.0.0.13');
eq(Clock::toLocal($rNext['booking']['starts_at'])->format('H:i'), '14:50', 'marcação às 14:50 aceite no servidor');
check(in_array('15:20', $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]), true), 'a seguir à das 14:50 (30 min) aparece 15:20');
$bk->changeStatus((int) $rGap['booking']['id'], 'cancelled');
$bk->changeStatus((int) $rNext['booking']['id'], 'cancelled');
$app->settings->save(['slot_step_min' => '15']);

section('Intervalo de preparação entre marcações');
$app->settings->save(['buffer_min' => '10']);
$ana = $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]);
check(!in_array('10:30', $ana, true), 'com 10 min de preparação, 10:30 deixa de estar livre');
check(in_array('10:45', $ana, true), '10:45 continua livre');
check(!in_array('09:30', $ana, true), '09:30 (termina 10:00) já não deixa 10 min antes da marcação seguinte');
$app->settings->save(['buffer_min' => '0']);

section('Cancelar liberta o horário');
eq($bk->changeStatus((int) $r1['booking']['id'], 'cancelled'), null, 'cancelar pelo painel');
check(in_array('10:00', $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]), true), 'horário volta a estar livre');
check(is_string($bk->changeStatus((int) $r1['booking']['id'], 'confirmed')), 'marcação cancelada não pode ser reativada');
eq($bk->changeStatus((int) $r2['booking']['id'], 'completed'), null, 'confirmada -> concluída');
check(!in_array('10:00', $times($av->slotsForRange($TUE, $TUE, 30, [$s2])[$TUE]), true), 'marcação concluída continua a ocupar o horário');
check(!in_array('10:15', $times($av->slotsForRange($TUE, $TUE, 30, [$s2])[$TUE]), true), 'concluída: 10:15 sobrepõe-se e fica ocupada');
eq(throws(fn () => $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => (string) $s2, 'time' => '10:00', 'phone' => '913 000 011']), '10.0.0.11')), SlotUnavailableException::class, 'não se marca por cima de uma marcação concluída');
check(is_string($bk->changeStatus((int) $r2['booking']['id'], 'inexistente')), 'estado desconhecido recusado');
check(is_string($bk->changeStatus((int) $r2['booking']['id'], 'confirmed')), 'concluída não volta a confirmada');
eq(BookingService::TRANSITIONS['cancelled'], [], 'cancelada não tem mais ações');
$rDone = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => (string) $s2, 'time' => '15:00', 'phone' => '913 000 012']), '10.0.0.12');
$bk->changeStatus((int) $rDone['booking']['id'], 'completed');
check(!in_array('15:00', $times($av->slotsForRange($TUE, $TUE, 30, [$s2])[$TUE]), true), 'concluída ocupa as 15:00');
eq($bk->changeStatus((int) $rDone['booking']['id'], 'cancelled'), null, 'concluída pode ser cancelada');
check(in_array('15:00', $times($av->slotsForRange($TUE, $TUE, 30, [$s2])[$TUE]), true), 'cancelar a concluída liberta as 15:00');

section('Pausa nas mesmas horas em vários dias');
$pp = TimeOff::periods('daily', '2026-12-31', '2027-01-02', '18:00', '', true);
eq(count($pp ?? []), 3, '31/12 a 02/01: três pausas, uma por dia');
eq(array_map(static fn ($p) => $p[0]->format('Y-m-d H:i') . '>' . $p[1]->format('Y-m-d H:i'), $pp ?? []), ['2026-12-31 18:00>2027-01-01 00:00', '2027-01-01 18:00>2027-01-02 00:00', '2027-01-02 18:00>2027-01-03 00:00'], 'cada pausa vai das 18:00 até ao fim desse dia');
eq(count(TimeOff::periods('daily', '2026-12-01', '2026-12-02', '13:00', '14:30', false) ?? []), 2, 'pausa das 13:00 às 14:30 em dois dias');
eq(TimeOff::periods('daily', '2026-12-01', '2026-12-02', '15:00', '14:00', false), null, 'fim antes do início recusado');
eq(TimeOff::periods('daily', '2026-12-05', '2026-12-01', '18:00', '', true), null, 'último dia antes do primeiro recusado');
eq(count(TimeOff::periods('full', '2026-12-01', '2026-12-03', '', '', false) ?? []), 1, 'dias completos: um só período');
eq(count(TimeOff::periods('range', '2026-12-01', '2026-12-03', '18:00', '10:00', false) ?? []), 1, 'período seguido: um só período');
$FRI = '2026-12-04';
foreach (TimeOff::periods('daily', $FRI, $FRI, '17:00', '', true) as [$ps, $pe]) {
    $db->insert('time_off', ['staff_id' => null, 'starts_at' => Clock::toDb($ps), 'ends_at' => Clock::toDb($pe), 'reason' => 'Fecha mais cedo', 'created_at' => $now]);
}
$fri = $times($av->slotsForRange($FRI, $FRI, 30, [$s1, $s2])[$FRI]);
check(in_array('16:30', $fri, true) && !in_array('16:45', $fri, true) && !in_array('17:00', $fri, true) && !in_array('18:00', $fri, true), 'a partir das 17:00 não há horários; 16:30 (termina às 17:00) continua');

section('Indisponibilidades');
$db->insert('time_off', ['staff_id' => $s1, 'starts_at' => Clock::toDb(Clock::parseLocal($TUE, '15:00')), 'ends_at' => Clock::toDb(Clock::parseLocal($TUE, '17:00')), 'reason' => 'Formação', 'created_at' => $now]);
$ana = $times($av->slotsForRange($TUE, $TUE, 30, [$s1])[$TUE]);
check(!in_array('15:00', $ana, true) && !in_array('16:45', $ana, true) && !in_array('14:45', $ana, true), 'indisponibilidade de um profissional bloqueia o período');
check(in_array('17:00', $ana, true), 'termina às 17:00');
check(in_array('15:00', $times($av->slotsForRange($TUE, $TUE, 30, [$s2])[$TUE]), true), 'não afeta os outros profissionais');
$WED = '2026-12-02';
$db->insert('time_off', ['staff_id' => null, 'starts_at' => Clock::toDb(Clock::localDayStart($WED)), 'ends_at' => Clock::toDb(Clock::localDayStart($WED)->modify('+1 day')), 'reason' => 'Feriado', 'created_at' => $now]);
eq($av->slotsForRange($WED, $WED, 30, [$s1, $s2])[$WED], [], 'indisponibilidade da barbearia fecha o dia');

section('Mudança de hora (Europe/Lisbon)');
// 29/03/2026: às 01:00 os relógios avançam para 02:00. Abrimos domingo 00:00–04:00 só neste teste.
$db->update('business_hours', ['is_open' => 1, 'opens_at' => '00:00', 'closes_at' => '04:00'], ['weekday' => 7]);
Clock::freeze(new DateTimeImmutable('2026-03-20 10:00', Clock::local()));
$dst = $times($av->slotsForRange('2026-03-29', '2026-03-29', 30, [$s1])['2026-03-29']);
check(!array_filter($dst, static fn ($x) => str_starts_with($x, '01:')), 'nenhum horário na hora que não existe (01:00–01:59)');
eq($dst[0] ?? null, '00:00', 'primeiro horário 00:00');
check(in_array('02:00', $dst, true), 'continua às 02:00 (hora de verão)');
eq(count($dst), 11, 'número correto de horários num dia com 23 h (3 h reais entre 00:00 e 04:00)');
check(Clock::parseLocal('2026-03-29', '01:30') === null, 'hora inexistente é recusada na marcação');
$db->update('business_hours', ['is_open' => 0], ['weekday' => 7]);
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));

section('Validação de dados pessoais');
$err = static function (array $in): array {
    try {
        BookingService::validateCustomer($in);
        return [];
    } catch (ValidationException $e) {
        return $e->errors;
    }
};
check(isset($err(['name' => '', 'phone' => '912345678'])['name']), 'nome em falta');
check(isset($err(['name' => 'A', 'phone' => '912345678'])['name']), 'nome demasiado curto');
check(isset($err(['name' => '<script>', 'phone' => '912345678'])['name']), 'nome com caracteres inválidos');
check(isset($err(['name' => 'João', 'phone' => '12345'])['phone']), 'telemóvel inválido');
check(isset($err(['name' => 'João', 'phone' => ''])['phone']), 'telemóvel em falta');
foreach (['-', '.', '---', '+44 7700 900123', '253 123 456', '912 345 67', '951 234 567', 'abc912345678'] as $bad) {
    check(isset($err(['name' => 'João', 'phone' => $bad])['phone']), "telemóvel recusado: $bad");
}
foreach (['912345678', '+351 912 345 678', '00351 962-345-678', '(93) 123 4567', '351926151242'] as $good) {
    eq($err(['name' => 'João', 'phone' => $good]), [], "telemóvel português aceite: $good");
}
eq(Validator::ptMobile('00351 962-345-678'), '+351962345678', 'telemóvel guardado como +351XXXXXXXXX');
check(isset($err(['name' => 'João', 'phone' => '912345678', 'email' => 'nao-e-email'])['email']), 'email inválido');
check(isset($err(['name' => 'João', 'phone' => '912345678', 'notes' => str_repeat('a', 501)])['notes']), 'nota demasiado longa');
eq($err(['name' => "Maria d'Almeida-Sá", 'phone' => '+351 912 345 678', 'email' => 'Maria@Exemplo.PT']), [], 'dados válidos aceites (nome com acentos, apóstrofo e hífen)');
check(Validator::isPhone('+44 7700 900123'), 'número internacional aceite');
check(Validator::isPhone('253 000 000'), 'fixo de Braga aceite');
check(!Validator::isPhone('812345678'), 'número português que não começa por 2/3/9 recusado');
eq(Validator::parsePriceToCents('12,50'), 1250, 'preço com vírgula');
eq(Validator::parsePriceToCents('abc'), null, 'preço inválido');

section('Limite de marcações por telemóvel');
$ok = 0;
for ($i = 0; $i < 5; $i++) {
    try {
        $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-03', 'time' => sprintf('%02d:00', 10 + $i), 'phone' => '961 111 111']), '10.1.0.' . $i);
        $ok++;
    } catch (ValidationException $e) {
        eq($e->kind, 'rate_limited', 'a 5.ª marcação do mesmo número no mesmo dia é limitada');
    }
}
eq($ok, 4, 'até 4 marcações por telemóvel em 24 h');

section('Cancelamento pelo cliente');
$r3 = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-04', 'time' => '11:00', 'phone' => '962 222 222']), '10.2.0.1');
$wrong = ($r3['token'][0] === 'a' ? 'b' : 'a') . substr($r3['token'], 1);
check($bk->findByToken($r3['booking']['reference'], $wrong) === null, 'token errado não dá acesso');
check($bk->findByToken($r3['booking']['reference'], $r3['token']) !== null, 'token certo dá acesso');
check($bk->findByToken("' OR 1=1 --", $r3['token']) === null, 'referência malformada recusada');
check($bk->customerCanCancel($r3['booking']), 'pode cancelar com mais de 24 h de antecedência');
Clock::freeze(new DateTimeImmutable('2026-12-03 12:00', Clock::local()));
check(!$bk->customerCanCancel($bk->find((int) $r3['booking']['id'])), 'não pode cancelar a menos de 24 h');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));
check($bk->cancelByCustomer($bk->find((int) $r3['booking']['id'])), 'cancelamento pelo cliente');
eq($bk->find((int) $r3['booking']['id'])['cancelled_by'], 'customer', 'registado como cancelado pelo cliente');

section('Consultar marcação pelo telemóvel e primeiro nome');
$r4 = $bk->create(array_merge($base, ['name' => 'João Silva', 'services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-08', 'time' => '11:00', 'phone' => '963 333 333']), '10.3.0.1');
$r5 = $bk->create(array_merge($base, ['name' => 'João Silva', 'services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-08', 'time' => '15:00', 'phone' => '963 333 333']), '10.3.0.2');
$ids = static fn (?array $l) => $l === null ? null : array_map(static fn ($b) => (int) $b['id'], $l);
eq($ids($bk->findForCustomer('963333333', 'joao')), [(int) $r4['booking']['id'], (int) $r5['booking']['id']], 'encontra as marcações futuras (nome sem acento e minúsculas)');
eq($ids($bk->findForCustomer('+351 963 333 333', '  JOÃO ')), [(int) $r4['booking']['id'], (int) $r5['booking']['id']], 'aceita +351, espaços e maiúsculas');
eq($bk->findForCustomer('963333333', 'Maria'), [], 'nome errado não mostra nada');
eq($bk->findForCustomer('963333334', 'João'), [], 'telemóvel errado não mostra nada');
eq($bk->findForCustomer('-', 'João'), null, 'telemóvel inválido recusado');
eq($bk->findForCustomer('963333333', ''), null, 'nome vazio recusado');
$db->run('UPDATE bookings SET customer_phone = ? WHERE id = ?', ['963333333', (int) $r5['booking']['id']]);
eq(count($bk->findForCustomer('963333333', 'João')), 2, 'encontra marcações antigas guardadas sem +351');
$bk->cancelByCustomer($bk->find((int) $r4['booking']['id']));
eq($ids($bk->findForCustomer('963333333', 'João')), [(int) $r5['booking']['id']], 'marcações canceladas deixam de aparecer');
Clock::freeze(new DateTimeImmutable('2026-12-09 10:00', Clock::local()));
eq($bk->findForCustomer('963333333', 'João'), [], 'marcações passadas não aparecem');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));
eq(BookingService::firstNameKey('Ângela Maria'), 'angela', 'primeiro nome sem acentos');
$r6 = $bk->create(array_merge($base, ['name' => 'Rui', 'services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-08', 'time' => '16:00', 'phone' => '964 444 444']), '10.3.0.3');
$db->run("UPDATE bookings SET status = 'completed' WHERE id = ?", [(int) $r6['booking']['id']]);
$found = $bk->findForCustomer('964444444', 'rui');
eq(count($found), 1, 'marcação futura marcada como concluída no painel aparece na consulta');
eq(BookingService::customerStatus($found[0]), 'confirmed', 'ao cliente aparece como confirmada');
check($bk->customerCanCancel($found[0]), 'o cliente pode cancelar a marcação concluída antes da hora');
check($bk->cancelByCustomer($found[0]), 'cancelamento da marcação concluída futura');
eq($bk->findForCustomer('964444444', 'rui'), [], 'depois de cancelada já não aparece');

section('Confirmação manual');
$app->settings->save(['auto_confirm' => '0']);
$r4 = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-04', 'time' => '15:00', 'phone' => '963 333 333']), '10.3.0.1');
eq($r4['booking']['status'], 'pending', 'sem confirmação automática fica pendente');
$both = $av->slotsForRange('2026-12-04', '2026-12-04', 30, [(int) $r4['booking']['staff_id']])['2026-12-04'];
check(!in_array('15:00', $times($both), true), 'uma marcação pendente também ocupa o horário');
$app->settings->save(['auto_confirm' => '1']);

section('Anonimização (RGPD)');
Clock::freeze(new DateTimeImmutable('2029-01-10 10:00', Clock::local()));
check($bk->anonymizeOlderThan(24) >= 1, 'marcações com mais de 24 meses anonimizadas');
$a = $bk->find((int) $r4['booking']['id']);
eq([$a['customer_name'], $a['customer_phone'], $a['customer_email']], ['Cliente anonimizado', '-', null], 'dados pessoais removidos');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));

section('Autenticação do painel');
$auth = new Auth($db, $app->limiter);
$adminId = $auth->createAdmin('Gestor@Exemplo.pt', 'Gestor', 'uma frase longa e segura');
check(str_starts_with((string) $db->value('SELECT password_hash FROM admins WHERE id = ?', [$adminId]), '$2y$') || str_starts_with((string) $db->value('SELECT password_hash FROM admins WHERE id = ?', [$adminId]), '$argon'), 'palavra-passe guardada com hash (bcrypt/argon2)');
eq($auth->attempt('gestor@exemplo.pt', 'uma frase longa e segura', '1.1.1.1'), $adminId, 'login correto (email sem distinção de maiúsculas)');
check(is_string($auth->attempt('gestor@exemplo.pt', 'errada', '1.1.1.1')), 'palavra-passe errada recusada');
check(is_string($auth->attempt('ninguem@exemplo.pt', 'x', '1.1.1.1')), 'email inexistente recusado com a mesma mensagem');
eq($auth->attempt('ninguem@exemplo.pt', 'x', '1.1.1.9'), 'Email ou palavra-passe incorretos.', 'mensagem genérica');
for ($i = 0; $i < 5; $i++) {
    $auth->attempt('gestor@exemplo.pt', 'errada' . $i, '2.2.2.' . $i);
}
check(str_contains((string) $auth->attempt('gestor@exemplo.pt', 'uma frase longa e segura', '3.3.3.3'), 'Demasiadas'), 'conta bloqueada 15 min após 5 falhas (mesmo com a palavra-passe certa)');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:20', Clock::local()));
eq($auth->attempt('gestor@exemplo.pt', 'uma frase longa e segura', '3.3.3.3'), $adminId, 'desbloqueia depois de 15 minutos');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));
eq(throws(fn () => $auth->createAdmin('x@y.pt', 'X', 'curta')), ValidationException::class, 'palavra-passe curta recusada');
check($auth->changePassword($adminId, 'errada', 'outra frase longa e segura') !== null, 'mudar palavra-passe exige a atual');
eq($auth->changePassword($adminId, 'uma frase longa e segura', 'outra frase longa e segura'), null, 'mudar palavra-passe');

section('Manter conectado (10 dias)');
$fresh = static function (): void { $_SESSION = []; }; // como fechar a app: a sessão perde-se, o cookie fica
$pwAdmin = 'outra frase longa e segura';
$fresh();
$auth->login($adminId, false);
eq(\DoubleA\Session::rememberCookie(), null, 'sem a opção não cria cookie');
$fresh();
eq($auth->current(), null, 'sem a opção, fechar a app pede login');
$auth->login($adminId, true);
$remTok = (string) \DoubleA\Session::rememberCookie();
$csrf1 = Csrf::token();
$fresh();
eq((int) ($auth->current()['id'] ?? 0), $adminId, 'com a opção, abre direto no painel');
eq(Csrf::token(), $csrf1, 'páginas já abertas continuam válidas');
Clock::freeze(new DateTimeImmutable('2026-12-10 09:55', Clock::local()));
$fresh();
check($auth->current() !== null, 'quase 10 dias depois continua conectado');
Clock::freeze(new DateTimeImmutable('2026-12-10 10:01', Clock::local()));
$fresh();
eq($auth->current(), null, 'depois de 10 dias pede a palavra-passe');
eq(\DoubleA\Session::rememberCookie(), null, 'cookie fora do prazo é apagado');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));
$cn = \DoubleA\Session::isHttps() ? '__Host-doublea_adm' : 'doublea_adm';
$parts = explode('.', $remTok);
$forged = [
    'prazo aumentado' => $parts[0] . '.' . ((int) $parts[1] + 86400) . '.' . $parts[2] . '.' . $parts[3],
    'outra conta' => ($adminId + 1) . '.' . $parts[1] . '.' . $parts[2] . '.' . $parts[3],
    'assinatura errada' => $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.' . str_repeat('0', 64),
    'lixo' => 'abc',
];
foreach ($forged as $what => $bad) {
    $fresh();
    $_COOKIE[$cn] = $bad;
    eq($auth->current(), null, "cookie falsificado recusado: $what");
}
$_COOKIE[$cn] = $remTok;
$db->update('admins', ['is_active' => 0], ['id' => $adminId]);
$fresh();
eq($auth->current(), null, 'conta desativada não entra');
$db->update('admins', ['is_active' => 1], ['id' => $adminId]);
$_COOKIE[$cn] = $remTok;
$fresh();
$auth->current();
eq($auth->changePassword($adminId, $pwAdmin, 'terceira frase longa e segura'), null, 'mudar a palavra-passe com sessão mantida');
$auth->renewAfterPasswordChange($adminId);
$newTok = (string) \DoubleA\Session::rememberCookie();
eq(explode('.', $newTok)[1] ?? '', $parts[1], 'este aparelho continua, com o mesmo prazo');
$fresh();
check($auth->current() !== null, 'este aparelho continua conectado');
$fresh();
$_COOKIE[$cn] = $remTok;
eq($auth->current(), null, 'os outros aparelhos têm de entrar de novo');
unset($_COOKIE[$cn]);

section('CSRF');
$_SESSION = [];
$tok = Csrf::token();
check(Csrf::check($tok), 'token válido aceite');
check(!Csrf::check('x' . substr($tok, 1)), 'token alterado recusado');
check(!Csrf::check(null) && !Csrf::check(''), 'sem token recusado');

section('Definições');
[$v, $e] = Settings::validate(['business_name' => 'DoubleA', 'email' => 'mau', 'maps_url' => 'javascript:alert(1)', 'phone' => 'abc'], 'negocio');
check(isset($e['email'], $e['maps_url'], $e['phone']), 'email, URL (javascript:) e telefone inválidos recusados');
[$v, $e] = Settings::validate(['slot_step_min' => '0', 'max_advance_days' => '30'], 'marcacoes');
check(isset($e['slot_step_min']) && !isset($e['max_advance_days']), 'limites numéricos validados');

section('Calendário: encaixar uma marcação concluída numa folga');
$mk = static fn (string $t, string $ph) => (int) $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => 'any', 'date' => '2026-12-15', 'time' => $t, 'phone' => $ph]), '10.4.0.1')['booking']['id'];
$m1 = $mk('10:00', '965 555 551');
$m1b = $bk->find($m1);
$m2 = $mk('16:00', '965 555 552');
$db->run("UPDATE bookings SET status = 'completed', staff_id = ? WHERE id = ?", [(int) $m1b['staff_id'], $m2]);
$gap = Clock::toLocal((string) $m1b['ends_at'])->format('H:i');
$res = $app->calendar->move($m2, '2026-12-15', $gap, (int) $m1b['staff_id'], true);
eq($res['warnings'], [], 'concluída futura muda de hora');
eq((string) $bk->find($m2)['starts_at'], (string) $m1b['ends_at'], 'fica encostada ao fim da anterior');
eq((string) $bk->find($m2)['status'], 'completed', 'mantém o estado');
eq(throws(fn () => $app->calendar->move($m2, '2026-12-15', '10:05', (int) $m1b['staff_id'], true)), SlotUnavailableException::class, 'não sobrepõe outra marcação');
Clock::freeze(new DateTimeImmutable('2026-12-16 10:00', Clock::local()));
eq(throws(fn () => $app->calendar->move($m2, '2026-12-17', '10:00', (int) $m1b['staff_id'], true)), ValidationException::class, 'concluída já terminada não muda');
Clock::freeze(new DateTimeImmutable('2026-11-30 10:00', Clock::local()));

section('Mostrar ou esconder a localização');
check(!show_location($app->settings), 'localização escondida por omissão');
$app->settings->save(['show_location' => '1']);
check(show_location($app->settings), 'localização ligada no painel');
$app->settings->save(['show_location' => '0']);
check(!show_location($app->settings), 'localização desligada no painel');

section('Avisos: cifra e assinatura');
// Vetor oficial da RFC 8291, apêndice A
$rfcKeys = ['public' => 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8', 'private' => 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'];
$uaKey = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
$uaAuth = 'BTBZMqHH6r4Tts7J_aSIgg';
eq(
    WebPush::b64(WebPush::encrypt('When I grow up, I want to be a watermelon', $uaKey, $uaAuth, WebPush::unb64('DGv6ra1nlYgDCS1FRnbzlw'), $rfcKeys)),
    'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
    'cifra igual ao exemplo da RFC 8291'
);
$vk = WebPush::newKeys();
eq([strlen((string) WebPush::unb64($vk['public'])), strlen((string) WebPush::unb64($vk['private']))], [65, 32], 'chaves do site com o tamanho certo');
$okSig = true;
for ($i = 0; $i < 20; $i++) { // o r ou o s podem ter zeros à esquerda: repete para apanhar esses casos
    preg_match('~^vapid t=([^.]+\.([^.]+))\.([^,]+), k=(.+)$~', WebPush::vapid('https://fcm.googleapis.com/fcm/send/abc', $vk, 'https://doublea.space', 1000 + $i), $m);
    $raw = (string) WebPush::unb64($m[3]);
    $int = static function (string $v): string {
        $v = ltrim($v, "\0");
        $v = $v === '' || ord($v[0]) > 127 ? "\0" . $v : $v;
        return "\x02" . chr(strlen($v)) . $v;
    };
    $seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
    $pem = "-----BEGIN PUBLIC KEY-----\n" . base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . WebPush::unb64($vk['public'])) . "\n-----END PUBLIC KEY-----";
    $okSig = $okSig && strlen($raw) === 64 && openssl_verify($m[1], "\x30" . chr(strlen($seq)) . $seq, $pem, OPENSSL_ALGO_SHA256) === 1;
}
check($okSig, 'assinatura do site verificada com a chave pública');
$claims = json_decode((string) WebPush::unb64($m[2]), true);
eq($claims['aud'] ?? null, 'https://fcm.googleapis.com', 'assinatura limitada ao servidor de destino');

section('Avisos: só servidores de notificações conhecidos');
$subFor = static fn (string $ep) => ['endpoint' => $ep, 'keys' => ['p256dh' => $uaKey, 'auth' => $uaAuth]];
foreach (['https://fcm.googleapis.com/fcm/send/x', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/x', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $ep) {
    check(WebPush::parseSubscription($subFor($ep)) !== null, 'aceite: ' . parse_url($ep, PHP_URL_HOST));
}
foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://localhost/x', 'https://fcm.googleapis.com.mau.pt/x', 'https://mau.pt/fcm.googleapis.com', 'https://fcm.googleapis.com@mau.pt/x', 'https://fcm.googleapis.com:8080/x', 'https://evilpush.apple.com/x', "https://web.push.apple.com/x\r\nHost: a"] as $ep) {
    check(WebPush::parseSubscription($subFor($ep)) === null, 'recusado: ' . trim($ep));
}
check(WebPush::parseSubscription(['endpoint' => 'https://fcm.googleapis.com/x', 'keys' => ['p256dh' => WebPush::b64("\x04" . str_repeat('a', 64)), 'auth' => $uaAuth]]) === null, 'chave inválida do aparelho recusada');
check(WebPush::parseSubscription('texto') === null && WebPush::parseSubscription(['endpoint' => 'https://fcm.googleapis.com/x']) === null, 'pedido incompleto recusado');

section('Avisos: quem recebe e quando');
$sent = [];
$replyCode = 201;
$nt = new Notifier($db, function (array $reqs) use (&$sent, &$replyCode): array {
    array_push($sent, ...$reqs);
    return array_fill(0, count($reqs), $replyCode);
});
$count = function () use ($nt, &$sent): int { $sent = []; $nt->flush(); return count($sent); };
$device = static fn (string $n) => WebPush::parseSubscription($subFor('https://fcm.googleapis.com/fcm/send/' . $n));
$rows = static fn () => (int) $db->value('SELECT COUNT(*) FROM push_subscriptions');
$admA = $app->auth->createAdmin('avisos@doublea.test', 'Avisos', 'uma frase longa de teste');
$nt->subscribe(Notifier::adminAudience($admA), $device('painel'), 'Mozilla/5.0 (Linux; Android 15)');
eq($nt->devices(Notifier::adminAudience($admA))[0]['device'], 'Android', 'aparelho identificado');

$pb = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => $s1, 'date' => '2026-12-17', 'time' => '10:00', 'name' => 'João Avisado', 'phone' => '966 777 001']), '10.5.0.1')['booking'];
$nt->bookingCreated($pb);
eq($count(), 1, 'marcação nova avisa o painel');
check(!str_contains($sent[0]['body'], 'Avisado'), 'o conteúdo segue cifrado');
eq($nt->bookingMoved($pb, array_merge($pb, ['starts_at' => '2026-12-17 11:00:00'])), false, 'cliente sem avisos ligados: o painel fica a saber');

$aud = Notifier::customerAudience('+351 966777001', '  joao silva');
eq($aud, Notifier::customerAudience('966777001', 'João Avisado'), 'mesmo cliente, escrito de outra forma');
check($aud !== Notifier::customerAudience('966777001', 'Maria') && !str_contains((string) $aud, '966777001'), 'outro nome é outro cliente e o número não fica visível');
$nt->subscribe($aud, $device('cliente'));
$nt->subscribe($aud, $device('cliente'));
eq(count($nt->devices($aud)), 1, 'ligar duas vezes não duplica');
$app->calendar->move((int) $pb['id'], '2026-12-17', '11:30', $s1, true);
$moved = $bk->find((int) $pb['id']);
check($nt->bookingMoved($pb, $moved), 'mudança de hora avisa o cliente');
eq($count(), 1, 'um aviso por aparelho');
eq($nt->bookingMoved($moved, $moved), false, 'sem mudança não há aviso');
$bk->changeStatus((int) $pb['id'], 'completed');
$done = $bk->find((int) $pb['id']);
eq($nt->bookingStatusChanged($moved, $done), false, '"Concluída" antes da hora não incomoda o cliente');
$pend = array_merge($moved, ['status' => 'pending']);
check($nt->bookingStatusChanged($pend, $done), 'pedido aceite avisa o cliente');
check($nt->bookingStatusChanged($done, array_merge($done, ['status' => 'cancelled'])), 'cancelamento da barbearia avisa o cliente');
eq($count(), 2, 'os dois avisos saem');
$nt->bookingCancelledByCustomer($done);
eq($count(), 1, 'cancelamento do cliente avisa só o painel');
eq($nt->bookingAdded(array_merge($done, ['starts_at' => '2026-11-29 10:00:00', 'ends_at' => '2026-11-29 10:30:00'])), false, 'marcações passadas não avisam');
$db->update('admins', ['is_active' => 0], ['id' => $admA]);
$nt->bookingCreated($pb);
eq($count(), 0, 'administrador desativado não recebe');
$db->update('admins', ['is_active' => 1], ['id' => $admA]);

section('Avisos: confirmação ao cliente que marca');
$bk1 = $bk->create(array_merge($base, ['services' => [$cut], 'staff_id' => $s1, 'date' => '2026-12-18', 'time' => '10:00', 'name' => 'Rita Confirmada', 'phone' => '966 777 002']), '10.5.0.2')['booking'];
eq($nt->bookingConfirmation($bk1), false, 'sem avisos ligados não envia');
$audR = (string) Notifier::customerAudience('966777002', 'Rita');
eq($nt->subscribe($audR, $device('rita1')), true, 'primeiro telemóvel é novo');
eq($nt->subscribe($audR, $device('rita1')), false, 'ligar outra vez já não é novo');
$nt->subscribe($audR, $device('rita2'));
check($nt->bookingConfirmation($bk1), 'quem já tinha avisos recebe a confirmação');
eq($count(), 2, 'confirmação em todos os telemóveis do cliente');
check($nt->bookingConfirmation($bk1, hash('sha256', 'https://fcm.googleapis.com/fcm/send/rita2')), 'aparelho acabado de ligar recebe a confirmação');
eq($count(), 1, 'só nesse aparelho');
$nt->bookingCreated($bk1);
$nt->bookingConfirmation($bk1);
eq($count(), 3, 'uma marcação avisa o barbeiro e o cliente');
$nt->unsubscribe('c', hash('sha256', 'https://fcm.googleapis.com/fcm/send/rita1'));
$nt->unsubscribe('c', hash('sha256', 'https://fcm.googleapis.com/fcm/send/rita2'));

section('Avisos: aparelhos');
Env::set('APP_KEY', 'segredo-de-teste');
$link = (string) BookingService::linkToken((string) $pb['reference']);
eq((int) ($bk->findByToken((string) $pb['reference'], $link)['id'] ?? 0), (int) $pb['id'], 'a ligação do aviso abre a marcação');
check($bk->findByToken((string) $pb['reference'], (string) BookingService::linkToken('AAAAAA')) === null, 'a ligação de outra marcação não serve');
$old = $rows();
check($nt->renew('https://fcm.googleapis.com/fcm/send/cliente', $device('cliente-novo')), 'endereço renovado');
eq($rows(), $old, 'renovar não duplica');
check(!$nt->renew('https://fcm.googleapis.com/fcm/send/desconhecido', $device('intruso')) && $rows() === $old, 'endereço desconhecido não liga nada');
$replyCode = 410;
$nt->bookingCreated($pb);
$count();
eq(count($nt->devices(Notifier::adminAudience($admA))), 0, 'aparelho que desinstalou é esquecido');
for ($i = 0; $i < 14; $i++) {
    $nt->subscribe($aud, $device('muitos' . $i));
}
eq(count($nt->devices($aud)), 10, 'no máximo 10 aparelhos por cliente');
$nt->unsubscribe('a', hash('sha256', 'https://fcm.googleapis.com/fcm/send/muitos13'));
eq(count($nt->devices($aud)), 10, 'desligar o painel não mexe nos avisos de cliente');
$nt->unsubscribe('c', hash('sha256', 'https://fcm.googleapis.com/fcm/send/muitos13'));
eq(count($nt->devices($aud)), 9, 'o cliente desliga este aparelho');
$broken = new Notifier($db, function (): array { throw new RuntimeException('sem rede'); });
$broken->subscribe(Notifier::adminAudience($admA), $device('painel'));
$broken->bookingCreated($pb);
eq(throws(fn () => $broken->flush()), null, 'falha no envio não estraga a marcação');
$db->pdo()->exec('DROP TABLE push_subscriptions');
check((new Notifier($db))->ready() && $rows() === 0, 'tabelas criadas na primeira utilização');

section('Escape de HTML');
eq(e('<img src=x onerror=alert(1)>'), '&lt;img src=x onerror=alert(1)&gt;', 'e() escapa HTML');

section('Avisos: lembrete antes da hora');
$replyCode = 201;
Clock::freeze(new DateTimeImmutable('2026-12-16 09:00', Clock::local()));
$sent = [];
$db->run('DELETE FROM bookings');
$db->run("DELETE FROM push_subscriptions WHERE audience LIKE 'c:%'");
$rm = static function (string $time, string $status = 'confirmed', string $created = '2026-12-10 10:00:00', string $date = '2026-12-16') use ($db, $s1): int {
    static $n = 0;
    $st = Clock::parseLocal($date, $time);
    $id = $db->insert('bookings', ['reference' => sprintf('L%05d', ++$n), 'staff_id' => $s1, 'customer_name' => 'Rui Lembrete', 'customer_phone' => '912000111',
        'starts_at' => Clock::toDb($st), 'ends_at' => Clock::toDb($st->modify('+30 minutes')), 'total_duration_min' => 30, 'total_price_cents' => 1500,
        'status' => $status, 'manage_token_hash' => str_repeat('0', 64), 'source' => 'online', 'created_at' => $created, 'updated_at' => $created]);
    $db->insert('booking_services', ['booking_id' => $id, 'service_id' => null, 'service_name' => 'Corte', 'duration_min' => 30, 'price_cents' => 1500, 'position' => 0]);
    return $id;
};
$r1 = $rm('10:00');
eq($nt->remindDue(60), 0, 'sem avisos ligados não conta como enviado');
$nt->subscribe((string) Notifier::customerAudience('912000111', 'Rui'), $device('rui'));
eq($nt->remindDue(0), 0, 'desligado no painel não envia');
eq($nt->remindDue(30), 0, 'ainda falta mais do que o tempo escolhido');
eq($nt->remindDue(60), 1, 'lembra 1 hora antes');
eq($count(), 1, 'uma notificação para o telemóvel');
eq($nt->remindDue(60), 0, 'não repete');
eq($nt->remindDue(120), 0, 'mudar o tempo no painel não repete');
$db->update('bookings', ['starts_at' => '2026-12-16 11:00:00', 'ends_at' => '2026-12-16 11:30:00'], ['id' => $r1]);
eq($nt->remindDue(60), 0, 'mudou para mais tarde: espera');
eq($nt->remindDue(120), 1, 'com a hora nova volta a lembrar');
$db->run('DELETE FROM bookings');
$rm('10:00', 'cancelled');
$rm('10:00', 'pending');
$rm('08:30');
$rm('10:00', 'confirmed', '2026-12-16 08:50:00');
eq($nt->remindDue(60), 0, 'canceladas, pendentes, passadas e marcadas em cima da hora não recebem');
$rm('10:05');
$rm('10:10');
eq($nt->remindDue(60), 1, 'fora do quarto de hora: sai no envio mais próximo');
$db->run('DELETE FROM bookings');
$rm('09:00', 'confirmed', '2026-12-10 10:00:00', '2026-12-17');
eq($nt->remindDue(1440), 1, 'lembra 1 dia antes');
$title = new ReflectionMethod(Notifier::class, 'leftTitle');
eq(array_map(static fn ($m) => $title->invoke(null, $m), [30, 60, 120, 75, 1440]), ['Faltam 30 minutos para a tua marcação', 'Falta 1 hora para a tua marcação', 'Faltam 2 horas para a tua marcação', 'Faltam 1 hora e 15 minutos para a tua marcação', 'A tua marcação é amanhã'], 'texto do tempo que falta');
eq(Settings::validate(['reminder_min' => '30'], 'avisos'), [['reminder_min' => '30'], []], 'tempo válido');
check(Settings::validate(['reminder_min' => '7'], 'avisos')[1] !== [], 'tempo fora da lista recusado');
$db->pdo()->exec('DROP TABLE booking_reminders');
eq($nt->remindDue(60), 0, 'tabela criada se faltar');
$nt->flush();

section('Contabilidade');
// Base própria: marcações em estados e horas diferentes, à volta de 16/12/2026 (quarta) às 12:00
Clock::freeze(new DateTimeImmutable('2026-12-16 12:00', Clock::local()));
$acc = $app->accounting;
$db->run('DELETE FROM bookings');
$mk = static function (string $date, string $time, string $status, array $svcs, int $staff = 0) use ($db, $s1, $now): int {
    static $n = 0;
    $st = Clock::parseLocal($date, $time);
    $id = $db->insert('bookings', ['reference' => sprintf('Z%05d', ++$n), 'staff_id' => $staff ?: $s1, 'customer_name' => 'Teste', 'customer_phone' => '912345678',
        'starts_at' => Clock::toDb($st), 'ends_at' => Clock::toDb($st->modify('+30 minutes')), 'total_duration_min' => 30, 'total_price_cents' => array_sum(array_column($svcs, 2)),
        'status' => $status, 'manage_token_hash' => str_repeat('0', 64), 'source' => 'online', 'created_at' => $now, 'updated_at' => $now]);
    foreach ($svcs as $i => [$sid, $name, $price]) {
        $db->insert('booking_services', ['booking_id' => $id, 'service_id' => $sid, 'service_name' => $name, 'duration_min' => 15, 'price_cents' => $price, 'position' => $i]);
    }
    return $id;
};
$sc = [$cut, 'Corte', 1500];
$sb = [$combo, 'Corte e barba', 2350];
$mk('2026-12-16', '09:00', 'completed', [$sc]);
$mk('2026-12-16', '10:00', 'confirmed', [$sc, $sb], $s2);   // já passou: conta
$mk('2026-12-16', '11:45', 'confirmed', [$sc]);             // a decorrer: ainda não conta
$mk('2026-12-16', '15:00', 'completed', [$sc]);             // concluída antes da hora: ainda não conta
$mk('2026-12-16', '09:30', 'cancelled', [$sb]);             // nunca conta
$mk('2026-12-15', '10:00', 'pending', [$sb]);               // por confirmar
$mk('2026-12-14', '00:00', 'completed', [$sc]);             // primeira hora de segunda
$mk('2026-12-13', '23:30', 'completed', [$sc]);             // domingo, semana anterior
$mk('2026-07-01', '00:15', 'completed', [$sb]);             // hora de verão: em UTC ainda é 30/06
$mk('2026-11-10', '10:00', 'completed', [$sc]);
$mk('2026-11-20', '10:00', 'completed', [$sc]);
$mk('2025-12-31', '23:45', 'completed', [$sc]);
$mk('2027-01-01', '10:00', 'confirmed', [$sc]);
$y = $acc->read('2026-01-01', '2026-12-31');
$T = static fn (string $a, string $b): array => Accounting::sum($y['days'], $a, $b);
eq($T('2026-12-16', '2026-12-16'), ['clients' => 2, 'services' => 3, 'billed' => 5350, 'next_clients' => 2, 'next_services' => 2, 'next' => 3000, 'unconfirmed' => 0], 'dia: faturado e por atender');
eq($T(...Accounting::week('2026-12-16'))['billed'], 6850, 'semana de segunda a domingo');
eq($T('2026-12-15', '2026-12-15')['unconfirmed'], 1, 'pendente passada fica por confirmar');
eq($T('2026-12-15', '2026-12-15')['billed'] + $T('2026-12-15', '2026-12-15')['next'], 0, 'pendente passada não entra nos valores');
eq($T(...Accounting::month('2026-12-16'))['billed'], 8350, 'mês');
eq($T(...Accounting::year('2026-12-16'))['billed'], 13700, 'ano, sem o anterior nem o seguinte');
eq($T('2026-07-01', '2026-07-01')['billed'], 2350, 'dia certo na hora de verão');
eq(array_sum(array_column($y['services'], 'billed')), 13700, 'serviços somam o mesmo que o faturado');
eq(array_sum(array_column($y['staff'], 'billed')), 13700, 'profissionais somam o mesmo que o faturado');
eq($acc->read('2026-12-01', '2026-12-31', $s2)['days']['2026-12-16']['billed'], 3850, 'filtro por profissional');
foreach (['dia', 'semana', 'mes'] as $g) {
    $parts = Accounting::split($y['days'], '2026-01-01', '2026-12-31', $g);
    eq([array_sum(array_map(static fn ($p) => $p['sum']['billed'], $parts)), end($parts)['to']], [13700, '2026-12-31'], "agrupar por $g não perde dias");
}
eq(count(Accounting::split([], '2026-01-01', '2026-12-31', 'dia')), 365, 'um grupo por dia, também na mudança da hora');
eq(Accounting::previous('2026-12-01', '2026-12-31', '2026-12-16'), ['2026-11-01', '2026-11-16'], 'mês a decorrer compara com a mesma parte do anterior');
eq(Accounting::previous('2026-03-01', '2026-03-31', '2026-03-31'), ['2026-02-01', '2026-02-28'], 'mês anterior mais curto');
eq(Accounting::previous('2026-01-01', '2026-12-31', '2027-02-01'), ['2025-01-01', '2025-12-31'], 'ano completo');
eq(Accounting::previous('2026-12-07', '2026-12-13', '2026-12-16'), ['2026-11-30', '2026-12-06'], 'semana anterior');
eq(Accounting::previous('2026-12-16', '2026-12-16', '2026-12-16'), null, 'hoje não compara');

// ---------- resultado ----------
$fails = count($GLOBALS['__fail']);
echo "\n" . $GLOBALS['__pass'] . " verificações passaram, {$fails} falharam.\n";
@unlink($dbPath);
exit($fails === 0 ? 0 : 1);
