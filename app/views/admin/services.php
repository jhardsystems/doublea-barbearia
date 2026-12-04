<?php
/** @var list<array<string,mixed>> $services */
use DoubleA\Csrf;
?>
<div class="a-page-head">
  <h1>Serviços</h1>
  <a class="a-btn a-btn--primary" href="<?= e(url('admin/servicos/novo')) ?>">Novo serviço</a>
</div>
<p class="a-muted">A ordem define como aparecem no site e na marcação. Os serviços marcados como "provisório" mostram essa etiqueta ao público.</p>

<?php if ($services === []): ?>
  <div class="a-empty"><p><strong>Ainda não há serviços.</strong> Cria o primeiro para que os clientes possam marcar.</p></div>
<?php else: ?>
<div class="a-table-wrap">
<table class="a-table">
  <thead><tr><th scope="col">Serviço</th><th scope="col">Duração</th><th scope="col">Preço</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead>
  <tbody>
  <?php foreach ($services as $s): ?>
    <tr>
      <th scope="row">
        <a href="<?= e(url('admin/servicos/' . (int) $s['id'])) ?>"><?= e($s['name']) ?></a>
        <?php if ((int) $s['is_featured'] === 1): ?><span class="a-tag">Destaque</span><?php endif; ?>
        <?php if ((int) $s['is_placeholder'] === 1): ?><span class="a-tag a-tag--tbd">Provisório</span><?php endif; ?>
      </th>
      <td><?= e(duration((int) $s['duration_min'])) ?></td>
      <td><?= e(money((int) $s['price_cents'], (bool) $s['price_from'])) ?></td>
      <td><?= (int) $s['is_active'] === 1 ? 'Ativo' : '<span class="a-muted">Inativo</span>' ?></td>
      <td class="a-table__actions">
        <a class="a-btn a-btn--sm" href="<?= e(url('admin/servicos/' . (int) $s['id'])) ?>">Editar<span class="visually-hidden"> <?= e($s['name']) ?></span></a>
        <form method="post" action="<?= e(url('admin/servicos/' . (int) $s['id'] . '/apagar')) ?>" data-confirm="Apagar o serviço &quot;<?= e($s['name']) ?>&quot;? Esta ação não pode ser desfeita. Para o esconder temporariamente, desativa-o em vez de apagar.">
          <?= Csrf::field() ?>
          <button class="a-btn a-btn--sm a-btn--danger" type="submit">Apagar<span class="visually-hidden"> <?= e($s['name']) ?></span></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
