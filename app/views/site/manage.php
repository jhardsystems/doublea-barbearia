<?php
/**
 * @var array<string,mixed> $booking
 * @var string $token
 * @var bool $canCancel
 * @var \DoubleA\Settings $settings
 */
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;
use DoubleA\Session;

$start = BookingService::startLocal($booking);
$end = Clock::toLocal((string) $booking['ends_at']);
$status = BookingService::customerStatus($booking);
$flash = Session::takeFlash();
$isPast = Clock::now() > Clock::fromDb((string) $booking['starts_at']);
?>
<section class="page-head page-head--compact">
  <div class="wrap">
    <h1>A tua marcação</h1>
    <p class="page-head__lead">Referência <strong class="ref"><?= e($booking['reference']) ?></strong></p>
  </div>
</section>

<section class="section section--light section--tight">
  <div class="wrap wrap--narrow">
    <?php foreach ($flash as $f): ?>
      <div class="alert alert--<?= e($f['type']) ?>" role="status"><p><?= e($f['message']) ?></p></div>
    <?php endforeach; ?>

    <div class="ticket">
      <p class="status status--<?= e($status) ?>"><?= e(BookingService::STATUSES[$status]) ?></p>
      <p class="ticket__date"><?= e(ucfirst(pt_long_date($start))) ?></p>
      <p class="ticket__time"><?= e($start->format('H:i')) ?>–<?= e($end->format('H:i')) ?></p>
      <dl class="ticket__list">
        <div><dt>Serviços</dt><dd><?php foreach ($booking['services'] as $sv): ?><span class="ticket__svc"><?= e($sv['service_name']) ?> <span class="muted">(<?= e(duration((int) $sv['duration_min'])) ?>, <?= e(money((int) $sv['price_cents'])) ?>)</span></span><?php endforeach; ?></dd></div>
        <div><dt>Profissional</dt><dd><?= e($booking['staff_name']) ?></dd></div>
        <div><dt>Total</dt><dd><?= e(money((int) $booking['total_price_cents'])) ?> <span class="muted">a pagar na barbearia</span></dd></div>
        <div><dt>Nome</dt><dd><?= e($booking['customer_name']) ?></dd></div>
        <?php if (show_location($settings)): ?><div><dt>Onde</dt><dd><?= value_or_placeholder(business_address($settings), 'Morada a definir') ?></dd></div><?php endif; ?>
      </dl>
      <?php if ($status === 'pending'): ?>
        <p class="ticket__note">A barbearia ainda vai confirmar esta marcação. Volta a esta página para veres o estado atualizado.</p>
      <?php endif; ?>
      <?php if (in_array($status, ['pending', 'confirmed'], true) && !$isPast): ?>
        <a class="btn btn--line-dark" href="<?= e(url('marcacao/' . $booking['reference'] . '/calendario.ics', ['t' => $token])) ?>">Adicionar ao calendário</a>
      <?php endif; ?>
    </div>

    <?php if (($pushKey ?? null) !== null && in_array($status, ['pending', 'confirmed'], true) && !$isPast): ?>
      <?= \DoubleA\View::partial('partials/push-card', ['key' => $pushKey, 'csrf' => Csrf::token(), 'ref' => $booking['reference'], 'token' => $token]) ?>
    <?php endif; ?>

    <?php if ($canCancel): ?>
    <form class="cancel-form" method="post" action="<?= e(url('marcacao/' . $booking['reference'] . '/cancelar')) ?>" data-confirm="Cancelar esta marcação? O horário fica livre para outra pessoa.">
      <?= Csrf::field() ?>
      <input type="hidden" name="t" value="<?= e($token) ?>">
      <button class="btn btn--danger" type="submit">Cancelar marcação</button>
      <p class="field-help">Podes cancelar online até <?= (int) $settings->int('cancel_min_hours') ?> h antes.</p>
    </form>
    <?php elseif (in_array($status, ['pending', 'confirmed'], true) && !$isPast): ?>
    <p class="muted">Para cancelar ou alterar, contacta a barbearia<?= $settings->get('phone') !== '' ? ': <a href="tel:' . e(preg_replace('/\s+/', '', $settings->get('phone'))) . '">' . e($settings->get('phone')) . '</a>' : '.' ?></p>
    <?php endif; ?>

    <div class="policy">
      <h2>Regras</h2>
      <p><strong>Cancelamento:</strong> <?= value_or_placeholder($settings->get('cancellation_policy')) ?></p>
      <p><strong>Alterações:</strong> <?= value_or_placeholder($settings->get('change_policy')) ?></p>
    </div>
  </div>
</section>
