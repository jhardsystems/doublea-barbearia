<?php
/**
 * @var list<array<string,mixed>> $rows
 * @var list<array<string,mixed>> $staffList
 * @var string $today
 */
use DoubleA\Clock;
use DoubleA\Csrf;
?>
<h1>Indisponibilidades</h1>
<p class="a-muted">Feriados, férias, folgas ou formações. Durante estes períodos não aparecem horas livres no site.</p>

<form class="a-card a-form" method="post" action="<?= e(url('admin/indisponibilidades')) ?>">
  <?= Csrf::field() ?>
  <h2>Registar indisponibilidade</h2>
  <div class="a-field">
    <label for="t-staff">Quem</label>
    <select id="t-staff" name="staff_id">
      <option value="">Toda a barbearia</option>
      <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <label class="a-check"><input type="checkbox" name="all_day" checked data-toggle-times> Dias completos</label>
  <div class="a-row">
    <div class="a-field"><label for="t-sd">Data de início</label><input id="t-sd" type="date" name="start_date" value="<?= e($today) ?>" required></div>
    <div class="a-field" data-time-field><label for="t-st">Hora de início</label><input id="t-st" type="time" name="start_time" value="09:00" step="300"></div>
    <div class="a-field"><label for="t-ed">Data de fim</label><input id="t-ed" type="date" name="end_date" value="<?= e($today) ?>" required></div>
    <div class="a-field" data-time-field><label for="t-et">Hora de fim</label><input id="t-et" type="time" name="end_time" value="13:00" step="300"></div>
  </div>
  <div class="a-field"><label for="t-r">Motivo (opcional, só visível no painel)</label><input id="t-r" type="text" name="reason" maxlength="160"></div>
  <button class="a-btn a-btn--primary" type="submit">Registar</button>
</form>

<h2>Próximas e em curso</h2>
<?php if ($rows === []): ?>
  <p class="a-empty">Nenhuma indisponibilidade registada.</p>
<?php else: ?>
<ul class="a-list" role="list">
  <?php foreach ($rows as $r):
      $s = Clock::toLocal((string) $r['starts_at']);
      $e = Clock::toLocal((string) $r['ends_at']);
      $fullDays = $s->format('H:i') === '00:00' && $e->format('H:i') === '00:00';
  ?>
  <li>
    <span>
      <strong><?= e($r['staff_name'] ?? 'Toda a barbearia') ?></strong>
      <?php if ($fullDays): ?>
        <?= e($s->format('d/m/Y')) ?><?= $e->modify('-1 day')->format('Y-m-d') !== $s->format('Y-m-d') ? ' a ' . e($e->modify('-1 day')->format('d/m/Y')) : '' ?> (dia inteiro)
      <?php else: ?>
        <?= e($s->format('d/m/Y H:i')) ?> a <?= e($e->format('d/m/Y H:i')) ?>
      <?php endif; ?>
      <?= $r['reason'] !== '' ? '<span class="a-muted">' . e($r['reason']) . '</span>' : '' ?>
    </span>
    <form method="post" action="<?= e(url('admin/indisponibilidades/' . (int) $r['id'] . '/apagar')) ?>" data-confirm="Remover esta indisponibilidade? Esse período volta a ficar disponível para marcação.">
      <?= Csrf::field() ?>
      <button class="a-btn a-btn--sm a-btn--danger" type="submit">Remover</button>
    </form>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
