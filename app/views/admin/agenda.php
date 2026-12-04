<?php
/**
 * @var string $from
 * @var string $to
 * @var string $status
 * @var string $staffFilter
 * @var array<string, list<array<string,mixed>>> $byDay
 * @var int $total
 * @var list<array<string,mixed>> $staffList
 * @var string $today
 */
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;

$d = static fn (string $iso, string $mod) => Clock::localDayStart($iso)->modify($mod)->format('Y-m-d');
$weekStart = $d($today, '-' . ((int) Clock::localDayStart($today)->format('N') - 1) . ' days');
$quick = [
    'Hoje' => [$today, $today],
    'Amanhã' => [$d($today, '+1 day'), $d($today, '+1 day')],
    'Esta semana' => [$weekStart, $d($weekStart, '+6 days')],
    'Próximos 7 dias' => [$today, $d($today, '+6 days')],
];
$returnQs = 'admin?' . http_build_query(['de' => $from, 'ate' => $to, 'estado' => $status, 'profissional' => $staffFilter]);
$actions = [
    'confirmed' => ['Confirmar', 'a-btn--ok'],
    'completed' => ['Concluída', 'a-btn--ok'],
    'cancelled' => ['Cancelar', 'a-btn--danger'],
];
$labelFrom = Clock::localDayStart($from);
?>
<div class="a-page-head">
  <h1>Agenda</h1>
  <p class="a-muted"><?= $from === $to ? e(ucfirst(pt_long_date($labelFrom))) : e(pt_short_date($labelFrom) . ' a ' . pt_short_date(Clock::localDayStart($to))) ?>: <?= (int) $total ?> marcação(ões)</p>
</div>

<div class="a-quick" role="group" aria-label="Período rápido">
  <?php foreach ($quick as $label => [$qf, $qt]): ?>
  <a class="a-chip<?= $qf === $from && $qt === $to ? ' is-active' : '' ?>" href="<?= e(url('admin', ['de' => $qf, 'ate' => $qt, 'estado' => $status, 'profissional' => $staffFilter])) ?>"<?= $qf === $from && $qt === $to ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<form class="a-filters" method="get" action="<?= e(url('admin')) ?>">
  <div class="a-field"><label for="de">De</label><input id="de" type="date" name="de" value="<?= e($from) ?>"></div>
  <div class="a-field"><label for="ate">Até</label><input id="ate" type="date" name="ate" value="<?= e($to) ?>"></div>
  <div class="a-field">
    <label for="estado">Estado</label>
    <select id="estado" name="estado">
      <option value="">Todos</option>
      <?php foreach (BookingService::STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="a-field">
    <label for="profissional">Profissional</label>
    <select id="profissional" name="profissional">
      <option value="">Todos</option>
      <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $staffFilter === (string) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <button class="a-btn" type="submit">Ver</button>
</form>

<?php if ($byDay === []): ?>
  <div class="a-empty">
    <p><strong>Sem marcações neste período.</strong></p>
    <p class="a-muted">Experimenta outro período ou retira os filtros.</p>
  </div>
<?php endif; ?>

<?php foreach ($byDay as $day => $list): ?>
<section class="a-day" aria-labelledby="day-<?= e($day) ?>">
  <h2 id="day-<?= e($day) ?>"><?= e(ucfirst(pt_long_date(Clock::localDayStart($day), false))) ?> <span class="a-muted">(<?= count($list) ?>)</span></h2>
  <ul class="a-bookings" role="list">
    <?php foreach ($list as $b): ?>
    <li class="a-booking a-booking--<?= e($b['status']) ?>">
      <div class="a-booking__time">
        <strong><?= e(local_time((string) $b['starts_at'])) ?></strong>
        <span class="a-muted"><?= e(local_time((string) $b['ends_at'])) ?></span>
      </div>
      <div class="a-booking__main">
        <a class="a-booking__name" href="<?= e(url('admin/marcacoes/' . (int) $b['id'])) ?>"><?= e($b['customer_name']) ?></a>
        <p class="a-booking__svc"><?= e(implode(', ', $b['service_names'])) ?></p>
        <p class="a-muted a-small"><?= e($b['staff_name']) ?> | <a href="tel:<?= e($b['customer_phone']) ?>"><?= e($b['customer_phone']) ?></a> | <?= e(money((int) $b['total_price_cents'])) ?></p>
      </div>
      <div class="a-booking__side">
        <span class="a-status a-status--<?= e($b['status']) ?>"><?= e(BookingService::STATUSES[$b['status']]) ?></span>
        <div class="a-booking__actions">
          <?php foreach (BookingService::TRANSITIONS[$b['status']] as $to2): if (!isset($actions[$to2])) { continue; } ?>
          <form method="post" action="<?= e(url('admin/marcacoes/' . (int) $b['id'] . '/estado')) ?>"<?= $to2 === 'cancelled' ? ' data-confirm="Cancelar a marcação de ' . e($b['customer_name']) . '? O horário fica livre."' : '' ?>>
            <?= Csrf::field() ?>
            <input type="hidden" name="status" value="<?= e($to2) ?>">
            <input type="hidden" name="return" value="<?= e($returnQs) ?>">
            <button class="a-btn a-btn--sm <?= e($actions[$to2][1]) ?>" type="submit"><?= e($actions[$to2][0]) ?><span class="visually-hidden"> marcação de <?= e($b['customer_name']) ?></span></button>
          </form>
          <?php endforeach; ?>
        </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
