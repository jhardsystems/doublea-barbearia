<?php
/**
 * Campo de formulário do painel com rótulo, ajuda e erro associados.
 * @var string $name
 * @var string $label
 * @var string $value
 * @var string $type text|email|url|tel|number|textarea|time|date
 * @var array<string,string> $errors
 */
$type = $type ?? 'text';
$id = 'f-' . preg_replace('/[^a-z0-9_-]/i', '-', $name);
$err = $errors[$name] ?? null;
$help = $help ?? null;
$describedBy = trim(($help ? $id . '-help ' : '') . ($err ? $id . '-err' : ''));
$attrs = ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '') . ($err ? ' aria-invalid="true"' : '') . (!empty($required) ? ' required' : '') . (!empty($max) ? ' maxlength="' . (int) $max . '"' : '') . ($extra ?? '');
?>
<div class="a-field">
  <label for="<?= e($id) ?>"><?= e($label) ?></label>
  <?php if ($type === 'textarea'): ?>
    <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="3"<?= $attrs ?>><?= e($value) ?></textarea>
  <?php else: ?>
    <input id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>"<?= $attrs ?>>
  <?php endif; ?>
  <?php if ($help): ?><p class="a-help" id="<?= e($id) ?>-help"><?= e($help) ?></p><?php endif; ?>
  <?php if ($err): ?><p class="a-error" id="<?= e($id) ?>-err"><?= e($err) ?></p><?php endif; ?>
</div>
