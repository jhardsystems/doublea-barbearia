<?php
/**
 * @var array<string,mixed> $st
 * @var list<array<string,mixed>> $services
 * @var array<string,string> $errors
 */
use DoubleA\Csrf;
use DoubleA\View;

$f = static fn (array $a) => View::partial('partials/admin-field', $a + ['errors' => $errors]);
?>
<p><a href="<?= e(url('admin/profissionais')) ?>">Voltar aos profissionais</a></p>
<h1><?= e($title) ?></h1>
<?php if ($errors): ?><div class="a-alert a-alert--error" role="alert">Revê os campos assinalados.</div><?php endif; ?>

<form class="a-form a-card" method="post" action="<?= e(url('admin/profissionais/guardar')) ?>" novalidate>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= e((string) ($st['id'] ?? '')) ?>">
  <?= $f(['name' => 'name', 'label' => 'Nome (como aparece ao cliente)', 'value' => (string) $st['name'], 'required' => true, 'max' => 80]) ?>
  <?= $f(['name' => 'role_title', 'label' => 'Função', 'value' => (string) $st['role_title'], 'max' => 80, 'help' => 'Por exemplo: Barbeiro.']) ?>
  <?= $f(['name' => 'bio', 'label' => 'Apresentação curta (opcional)', 'value' => (string) $st['bio'], 'type' => 'textarea', 'max' => 400]) ?>
  <?= $f(['name' => 'sort_order', 'label' => 'Ordem', 'value' => (string) $st['sort_order'], 'type' => 'number']) ?>

  <fieldset class="a-fieldset">
    <legend>Opções</legend>
    <label class="a-check"><input type="checkbox" name="is_active" <?= (int) $st['is_active'] ? 'checked' : '' ?>> Ativo (recebe marcações)</label>
    <label class="a-check"><input type="checkbox" name="is_placeholder" <?= (int) $st['is_placeholder'] ? 'checked' : '' ?>> Perfil de exemplo (mostra a etiqueta "Exemplo provisório")</label>
  </fieldset>

  <fieldset class="a-fieldset">
    <legend>Serviços que faz</legend>
    <?php foreach ($services as $s): ?>
      <label class="a-check"><input type="checkbox" name="service_ids[]" value="<?= (int) $s['id'] ?>" <?= in_array((int) $s['id'], $st['service_ids'] ?? [], true) ? 'checked' : '' ?>> <?= e($s['name']) ?><?= (int) $s['is_active'] ? '' : ' <span class="a-muted">(inativo)</span>' ?></label>
    <?php endforeach; ?>
  </fieldset>
  <p class="a-help">Para férias, folgas ou formação usa <a href="<?= e(url('admin/indisponibilidades')) ?>">Indisponibilidades</a>.</p>

  <div class="a-actions">
    <button class="a-btn a-btn--primary" type="submit">Guardar profissional</button>
    <a class="a-btn a-btn--quiet" href="<?= e(url('admin/profissionais')) ?>">Cancelar</a>
  </div>
</form>
