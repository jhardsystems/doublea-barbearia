<?php
/**
 * @var array<int,array<string,mixed>> $hours
 * @var list<array<string,mixed>> $breaks
 */
use DoubleA\Csrf;
?>
<h1>Horário de funcionamento</h1>
<p class="a-muted">Horas de Portugal continental. Alterar o horário não mexe nas marcações já feitas.</p>

<form class="a-card a-form" method="post" action="<?= e(url('admin/horario')) ?>">
  <?= Csrf::field() ?>
  <div class="a-table-wrap">
  <table class="a-table a-hours">
    <thead><tr><th scope="col">Dia</th><th scope="col">Aberto</th><th scope="col">Abre</th><th scope="col">Fecha</th></tr></thead>
    <tbody>
    <?php for ($d = 1; $d <= 7; $d++): $h = $hours[$d] ?? ['is_open' => 0, 'opens_at' => '09:00', 'closes_at' => '19:00']; ?>
      <tr>
        <th scope="row"><?= e(PT_WEEKDAYS[$d]) ?></th>
        <td><label class="a-check"><input type="checkbox" name="open[<?= (int) $d ?>]" <?= (int) $h['is_open'] ? 'checked' : '' ?>><span class="visually-hidden"><?= e(PT_WEEKDAYS[$d]) ?>: </span>Aberto</label></td>
        <td><label class="visually-hidden" for="o<?= (int) $d ?>">Abre à <?= e(PT_WEEKDAYS[$d]) ?></label><input id="o<?= (int) $d ?>" type="time" name="opens[<?= (int) $d ?>]" value="<?= e($h['opens_at']) ?>" step="300"></td>
        <td><label class="visually-hidden" for="c<?= (int) $d ?>">Fecha à <?= e(PT_WEEKDAYS[$d]) ?></label><input id="c<?= (int) $d ?>" type="time" name="closes[<?= (int) $d ?>]" value="<?= e($h['closes_at']) ?>" step="300"></td>
      </tr>
    <?php endfor; ?>
    </tbody>
  </table>
  </div>
  <button class="a-btn a-btn--primary" type="submit">Guardar horário</button>
</form>

<h2>Pausas</h2>
<p class="a-muted">Pausas que se repetem todas as semanas (por exemplo, almoço). Para uma ausência pontual usa <a href="<?= e(url('admin/indisponibilidades')) ?>">Indisponibilidades</a>.</p>

<?php if ($breaks === []): ?>
  <p class="a-empty">Sem pausas configuradas.</p>
<?php else: ?>
<ul class="a-list" role="list">
  <?php foreach ($breaks as $b): ?>
  <li>
    <span><strong><?= e(PT_WEEKDAYS[(int) $b['weekday']]) ?></strong> <?= e($b['starts_at']) ?>–<?= e($b['ends_at']) ?> <?= $b['label'] !== '' ? '<span class="a-muted">' . e($b['label']) . '</span>' : '' ?></span>
    <form method="post" action="<?= e(url('admin/horario/pausas/' . (int) $b['id'] . '/apagar')) ?>">
      <?= Csrf::field() ?>
      <button class="a-btn a-btn--sm a-btn--danger" type="submit">Remover<span class="visually-hidden"> pausa de <?= e(PT_WEEKDAYS[(int) $b['weekday']]) ?> <?= e($b['starts_at']) ?></span></button>
    </form>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

<form class="a-card a-form" method="post" action="<?= e(url('admin/horario/pausas')) ?>">
  <?= Csrf::field() ?>
  <h3>Adicionar pausa</h3>
  <fieldset class="a-fieldset a-fieldset--inline">
    <legend>Dias</legend>
    <?php for ($d = 1; $d <= 7; $d++): ?>
      <label class="a-check"><input type="checkbox" name="weekdays[]" value="<?= (int) $d ?>"> <?= e(PT_WEEKDAYS[$d]) ?></label>
    <?php endfor; ?>
  </fieldset>
  <div class="a-row">
    <div class="a-field"><label for="b-s">Início</label><input id="b-s" type="time" name="starts_at" value="13:00" step="300" required></div>
    <div class="a-field"><label for="b-e">Fim</label><input id="b-e" type="time" name="ends_at" value="14:00" step="300" required></div>
    <div class="a-field"><label for="b-l">Descrição (opcional)</label><input id="b-l" type="text" name="label" maxlength="80" placeholder="Almoço"></div>
  </div>
  <button class="a-btn" type="submit">Adicionar pausa</button>
</form>
