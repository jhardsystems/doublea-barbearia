<?php
/**
 * @var array<string,string> $values
 * @var array<string,string> $errors
 * @var ?string $group
 */
use DoubleA\Csrf;
use DoubleA\Settings;
use DoubleA\View;

$intro = [
    'negocio' => 'Contactos, morada e redes sociais. Campos vazios aparecem no site como "A definir".',
    'marcacoes' => 'Regras usadas no cálculo das horas livres e no que o cliente vê antes de confirmar.',
    'privacidade' => 'Dados usados na política de privacidade e na limpeza automática de dados antigos.',
];
?>
<h1>Definições</h1>
<nav class="a-quick" aria-label="Secções das definições">
  <?php foreach (Settings::GROUPS as $g => $label): ?><a class="a-chip" href="#<?= e($g) ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>

<?php foreach (Settings::GROUPS as $g => $label): ?>
<form class="a-card a-form" id="<?= e($g) ?>" method="post" action="<?= e(url('admin/definicoes/' . $g)) ?>" novalidate>
  <?= Csrf::field() ?>
  <h2><?= e($label) ?></h2>
  <p class="a-muted"><?= e($intro[$g]) ?></p>
  <?php if ($group === $g && $errors): ?><div class="a-alert a-alert--error" role="alert">Revê os campos assinalados. Nada foi guardado.</div><?php endif; ?>
  <?php foreach (Settings::FIELDS as $key => $def): if ($def['group'] !== $g) { continue; } ?>
    <?php if ($def['type'] === 'bool'): ?>
      <label class="a-check"><input type="checkbox" name="<?= e($key) ?>" <?= ($values[$key] ?? '') === '1' ? 'checked' : '' ?>> <?= e($def['label']) ?></label>
    <?php else: ?>
      <?= View::partial('partials/admin-field', [
          'name' => $key,
          'label' => $def['label'],
          'value' => $values[$key] ?? '',
          'type' => match ($def['type']) { 'int' => 'number', 'textarea' => 'textarea', default => $def['type'] },
          'errors' => $group === $g ? $errors : [],
          'max' => $def['max'] ?? null,
          'extra' => $def['type'] === 'int' ? ' min="' . (int) $def['min'] . '" max="' . (int) $def['max'] . '" inputmode="numeric"' : '',
      ]) ?>
    <?php endif; ?>
  <?php endforeach; ?>
  <button class="a-btn a-btn--primary" type="submit">Guardar <?= e(mb_strtolower($label)) ?></button>
</form>
<?php endforeach; ?>
