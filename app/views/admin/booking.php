<?php
/** @var array<string,mixed> $b */
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;

$start = Clock::toLocal((string) $b['starts_at']);
$labels = ['confirmed' => 'Confirmar', 'completed' => 'Marcar como concluída', 'cancelled' => 'Cancelar marcação', 'pending' => 'Voltar a pendente'];
?>
<p><a href="<?= e(url('admin', ['de' => $start->format('Y-m-d'), 'ate' => $start->format('Y-m-d')])) ?>">Voltar à agenda do dia</a></p>
<div class="a-page-head">
  <h1><?= e($b['customer_name']) ?></h1>
  <span class="a-status a-status--<?= e($b['status']) ?>"><?= e(BookingService::STATUSES[$b['status']]) ?></span>
</div>

<div class="a-grid-2">
  <section class="a-card">
    <h2>Marcação <?= e($b['reference']) ?></h2>
    <dl class="a-dl">
      <dt>Dia</dt><dd><?= e(ucfirst(pt_long_date($start))) ?></dd>
      <dt>Hora</dt><dd><?= e($start->format('H:i')) ?>–<?= e(local_time((string) $b['ends_at'])) ?> (<?= e(duration((int) $b['total_duration_min'])) ?>)</dd>
      <dt>Profissional</dt><dd><?= e($b['staff_name']) ?></dd>
      <dt>Serviços</dt>
      <dd><ul class="a-plain"><?php foreach ($b['services'] as $s): ?><li><?= e($s['service_name']) ?> <span class="a-muted">(<?= e(duration((int) $s['duration_min'])) ?>, <?= e(money((int) $s['price_cents'])) ?>)</span></li><?php endforeach; ?></ul></dd>
      <dt>Total</dt><dd><?= e(money((int) $b['total_price_cents'])) ?></dd>
      <dt>Criada</dt><dd><?= e(Clock::toLocal((string) $b['created_at'])->format('d/m/Y H:i')) ?> (<?= e($b['source']) ?>)</dd>
      <?php if ($b['cancelled_at']): ?><dt>Cancelada</dt><dd><?= e(Clock::toLocal((string) $b['cancelled_at'])->format('d/m/Y H:i')) ?> por <?= $b['cancelled_by'] === 'customer' ? 'cliente' : 'barbearia' ?></dd><?php endif; ?>
    </dl>
  </section>

  <section class="a-card">
    <h2>Cliente</h2>
    <dl class="a-dl">
      <dt>Nome</dt><dd><?= e($b['customer_name']) ?></dd>
      <dt>Telemóvel</dt><dd><a href="tel:<?= e($b['customer_phone']) ?>"><?= e($b['customer_phone']) ?></a></dd>
      <dt>Email</dt><dd><?= $b['customer_email'] ? '<a href="mailto:' . e($b['customer_email']) . '">' . e($b['customer_email']) . '</a>' : '<span class="a-muted">não indicado</span>' ?></dd>
      <dt>Nota do cliente</dt><dd><?= $b['customer_notes'] ? nl2br(e($b['customer_notes'])) : '<span class="a-muted">sem nota</span>' ?></dd>
    </dl>
  </section>
</div>

<section class="a-card">
  <h2>Estado</h2>
  <?php if (BookingService::TRANSITIONS[$b['status']] === []): ?>
    <p class="a-muted">Uma marcação cancelada não pode ser reativada. Se o cliente quiser vir, cria uma nova marcação no site.</p>
  <?php else: ?>
  <div class="a-actions">
    <?php foreach (BookingService::TRANSITIONS[$b['status']] as $to): ?>
    <form method="post" action="<?= e(url('admin/marcacoes/' . (int) $b['id'] . '/estado')) ?>"<?= $to === 'cancelled' ? ' data-confirm="Cancelar esta marcação? O horário fica livre para outros clientes."' : '' ?>>
      <?= Csrf::field() ?>
      <input type="hidden" name="status" value="<?= e($to) ?>">
      <button class="a-btn <?= $to === 'cancelled' ? 'a-btn--danger' : ($to === 'pending' ? '' : 'a-btn--ok') ?>" type="submit"><?= e($labels[$to]) ?></button>
    </form>
    <?php endforeach; ?>
  </div>
  <?php if ($b['status'] === 'completed'): ?><p class="a-muted a-small">Serviço encerrado. Se o cliente faltou ou desistiu, cancela: o horário fica livre e o valor sai das contas.</p><?php endif; ?>
  <p class="a-muted a-small">O cliente vê o estado atualizado na ligação da marcação. Se tiver os avisos ligados na app, recebe também uma notificação.</p>
  <?php endif; ?>
</section>

<section class="a-card">
  <h2><label for="admin_notes">Notas internas</label></h2>
  <form class="a-form" method="post" action="<?= e(url('admin/marcacoes/' . (int) $b['id'] . '/notas')) ?>">
    <?= Csrf::field() ?>
    <div class="a-field">
      <textarea id="admin_notes" name="admin_notes" rows="3" maxlength="500" aria-describedby="notes-help"><?= e($b['admin_notes'] ?? '') ?></textarea>
      <p class="a-help" id="notes-help">Só a equipa vê estas notas. Não registes dados de saúde ou outros dados sensíveis.</p>
    </div>
    <button class="a-btn" type="submit">Guardar notas</button>
  </form>
</section>
