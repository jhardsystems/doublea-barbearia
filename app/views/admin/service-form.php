<?php
/**
 * @var array<string,mixed> $svc
 * @var list<array<string,mixed>> $staffList
 * @var array<string,string> $errors
 */
use DoubleA\Csrf;
use DoubleA\View;

$f = static fn (array $a) => View::partial('partials/admin-field', $a + ['errors' => $errors]);
$price = $svc['price_raw'] ?? number_format(((int) $svc['price_cents']) / 100, 2, ',', '');
?>
<p><a href="<?= e(url('admin/servicos')) ?>">Voltar aos serviços</a></p>
<h1><?= e($title) ?></h1>
<?php if ($errors): ?><div class="a-alert a-alert--error" role="alert">Revê os campos assinalados.</div><?php endif; ?>

<form class="a-form a-card" method="post" action="<?= e(url('admin/servicos/guardar')) ?>" novalidate>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= e((string) ($svc['id'] ?? '')) ?>">
  <?= $f(['name' => 'name', 'label' => 'Nome', 'value' => (string) $svc['name'], 'required' => true, 'max' => 120]) ?>
  <?= $f(['name' => 'description', 'label' => 'Descrição curta', 'value' => (string) $svc['description'], 'type' => 'textarea', 'max' => 400, 'help' => 'Uma ou duas frases sobre o que inclui.']) ?>
  <div class="a-row">
    <?= $f(['name' => 'duration_min', 'label' => 'Duração (minutos)', 'value' => (string) $svc['duration_min'], 'type' => 'number', 'required' => true, 'extra' => ' min="5" max="480" step="5" inputmode="numeric"', 'help' => 'Tempo que fica reservado na agenda.']) ?>
    <?= $f(['name' => 'price', 'label' => 'Preço (€)', 'value' => $price, 'required' => true, 'extra' => ' inputmode="decimal"', 'help' => 'Por exemplo 15 ou 12,50.']) ?>
    <?= $f(['name' => 'sort_order', 'label' => 'Ordem', 'value' => (string) $svc['sort_order'], 'type' => 'number', 'extra' => ' step="1"', 'help' => 'Números menores aparecem primeiro.']) ?>
  </div>

  <fieldset class="a-fieldset">
    <legend>Opções</legend>
    <label class="a-check"><input type="checkbox" name="is_active" <?= (int) $svc['is_active'] ? 'checked' : '' ?>> Ativo (aparece no site e na marcação)</label>
    <label class="a-check"><input type="checkbox" name="is_featured" <?= (int) $svc['is_featured'] ? 'checked' : '' ?>> Destacar na página inicial</label>
    <label class="a-check"><input type="checkbox" name="price_from" <?= (int) $svc['price_from'] ? 'checked' : '' ?>> Mostrar o preço como "desde"</label>
    <label class="a-check"><input type="checkbox" name="is_placeholder" <?= (int) $svc['is_placeholder'] ? 'checked' : '' ?>> Dados provisórios (mostra a etiqueta "Provisório")</label>
  </fieldset>

  <fieldset class="a-fieldset">
    <legend>Quem faz este serviço</legend>
    <?php if ($staffList === []): ?><p class="a-muted">Ainda não há profissionais. Cria-os em Profissionais.</p><?php endif; ?>
    <?php foreach ($staffList as $st): ?>
      <label class="a-check"><input type="checkbox" name="staff_ids[]" value="<?= (int) $st['id'] ?>" <?= in_array((int) $st['id'], $svc['staff_ids'] ?? [], true) ? 'checked' : '' ?>> <?= e($st['name']) ?><?= (int) $st['is_active'] ? '' : ' <span class="a-muted">(inativo)</span>' ?></label>
    <?php endforeach; ?>
  </fieldset>

  <div class="a-actions">
    <button class="a-btn a-btn--primary" type="submit">Guardar serviço</button>
    <a class="a-btn a-btn--quiet" href="<?= e(url('admin/servicos')) ?>">Cancelar</a>
  </div>
</form>
