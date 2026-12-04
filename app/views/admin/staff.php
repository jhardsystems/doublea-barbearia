<?php
/**
 * @var list<array<string,mixed>> $staff
 * @var bool $selectionEnabled
 */
use DoubleA\Csrf;
?>
<div class="a-page-head">
  <h1>Profissionais</h1>
  <a class="a-btn a-btn--primary" href="<?= e(url('admin/profissionais/novo')) ?>">Novo profissional</a>
</div>
<p class="a-muted">
  A escolha do profissional pelo cliente está <strong><?= $selectionEnabled ? 'ativa' : 'desativada' ?></strong>
  (<a href="<?= e(url('admin/definicoes')) ?>#marcacoes">alterar em Definições</a>).
  Mesmo desativada, cada marcação fica atribuída a um profissional livre, para evitar sobreposições.
</p>

<?php if ($staff === []): ?>
  <div class="a-empty"><p><strong>Ainda não há profissionais.</strong> É preciso pelo menos um para haver horas livres.</p></div>
<?php else: ?>
<div class="a-table-wrap">
<table class="a-table">
  <thead><tr><th scope="col">Nome</th><th scope="col">Serviços</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead>
  <tbody>
  <?php foreach ($staff as $s): ?>
    <tr>
      <th scope="row">
        <a href="<?= e(url('admin/profissionais/' . (int) $s['id'])) ?>"><?= e($s['name']) ?></a>
        <?php if ($s['role_title'] !== ''): ?><span class="a-muted a-small"><?= e($s['role_title']) ?></span><?php endif; ?>
        <?php if ((int) $s['is_placeholder'] === 1): ?><span class="a-tag a-tag--tbd">Exemplo</span><?php endif; ?>
      </th>
      <td><?= (int) $s['n_services'] ?></td>
      <td><?= (int) $s['is_active'] === 1 ? 'Ativo' : '<span class="a-muted">Inativo</span>' ?></td>
      <td class="a-table__actions">
        <a class="a-btn a-btn--sm" href="<?= e(url('admin/profissionais/' . (int) $s['id'])) ?>">Editar<span class="visually-hidden"> <?= e($s['name']) ?></span></a>
        <form method="post" action="<?= e(url('admin/profissionais/' . (int) $s['id'] . '/apagar')) ?>" data-confirm="Apagar &quot;<?= e($s['name']) ?>&quot;? Só é possível se não tiver marcações.">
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
