<?php
/**
 * @var array{ids:list<int>, phone:string, name:string}|null $lookup
 * @var list<array<string,mixed>> $bookings
 * @var \DoubleA\Settings $settings
 */
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;
use DoubleA\Session;

$flash = Session::takeFlash();
$shopPhone = $settings->get('phone');
?>
<section class="page-head page-head--compact">
  <div class="wrap">
    <h1>Consultar marcação</h1>
    <p class="page-head__lead">Não precisas da referência: basta o telemóvel e o primeiro nome que usaste ao marcar.</p>
  </div>
</section>

<section class="section section--light section--tight">
  <div class="wrap wrap--narrow">
    <?php foreach ($flash as $f): ?>
      <div class="alert alert--<?= e($f['type']) ?>" role="status"><p><?= e($f['message']) ?></p></div>
    <?php endforeach; ?>

    <?php if ($lookup === null): ?>
    <form class="lookup-form" method="post" action="<?= e(url('consultar')) ?>">
      <?= Csrf::field() ?>
      <div class="field">
        <label for="l-phone">Telemóvel</label>
        <input id="l-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" placeholder="912 345 678" aria-describedby="l-phone-help">
        <p class="field-help" id="l-phone-help">O mesmo número que indicaste na marcação.</p>
      </div>
      <div class="field">
        <label for="l-name">Primeiro nome</label>
        <input id="l-name" name="name" type="text" autocomplete="given-name" required maxlength="80" aria-describedby="l-name-help">
        <p class="field-help" id="l-name-help">Como o escreveste na marcação (maiúsculas e acentos não contam).</p>
      </div>
      <button class="btn btn--gold" type="submit">Procurar marcação</button>
    </form>
    <?php else: ?>
      <p class="lookup-who">Marcações futuras de <strong><?= e((string) ($bookings[0]['customer_name'] ?? $lookup['name'])) ?></strong> (<?= e(preg_replace('/^\+351(\d{3})(\d{3})(\d{3})$/', '$1 $2 $3', $lookup['phone'])) ?>):</p>

      <?php if ($bookings === []): ?>
        <p class="muted">Já não há marcações por mostrar.</p>
      <?php endif; ?>

      <?php foreach ($bookings as $b):
          $start = BookingService::startLocal($b);
          $end = Clock::toLocal((string) $b['ends_at']);
          $status = BookingService::customerStatus($b);
          $active = in_array($status, ['pending', 'confirmed'], true);
      ?>
      <div class="ticket">
        <p class="status status--<?= e($status) ?>"><?= e(BookingService::STATUSES[$status]) ?></p>
        <p class="ticket__date"><?= e(ucfirst(pt_long_date($start))) ?></p>
        <p class="ticket__time"><?= e($start->format('H:i')) ?>–<?= e($end->format('H:i')) ?></p>
        <dl class="ticket__list">
          <div><dt>Referência</dt><dd class="ref"><?= e($b['reference']) ?></dd></div>
          <div><dt>Serviços</dt><dd><?php foreach ($b['services'] as $sv): ?><span class="ticket__svc"><?= e($sv['service_name']) ?> <span class="muted">(<?= e(duration((int) $sv['duration_min'])) ?>, <?= e(money((int) $sv['price_cents'])) ?>)</span></span><?php endforeach; ?></dd></div>
          <div><dt>Profissional</dt><dd><?= e($b['staff_name']) ?></dd></div>
          <div><dt>Total</dt><dd><?= e(money((int) $b['total_price_cents'])) ?> <span class="muted">a pagar na barbearia</span></dd></div>
        </dl>
        <?php if ($b['can_cancel']): ?>
        <form class="cancel-form" method="post" action="<?= e(url('consultar/cancelar')) ?>" data-confirm="Cancelar a marcação de <?= e($start->format('d/m')) ?> às <?= e($start->format('H:i')) ?>? O horário fica livre para outra pessoa.">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
          <button class="btn btn--danger" type="submit">Cancelar esta marcação</button>
          <p class="field-help">Podes cancelar online até <?= (int) $settings->int('cancel_min_hours') ?> h antes.</p>
        </form>
        <?php elseif ($active): ?>
        <p class="muted">Para cancelar ou alterar, contacta a barbearia<?= $shopPhone !== '' ? ': <a href="tel:' . e(preg_replace('/\s+/', '', $shopPhone)) . '">' . e($shopPhone) . '</a>' : '.' ?></p>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>

      <?php if (($pushKey ?? null) !== null && $bookings !== []): ?>
        <?= \DoubleA\View::partial('partials/push-card', ['key' => $pushKey, 'csrf' => Csrf::token()]) ?>
      <?php endif; ?>

      <form method="post" action="<?= e(url('consultar/sair')) ?>">
        <?= Csrf::field() ?>
        <button class="btn btn--line-dark btn--sm" type="submit">Procurar outro número</button>
      </form>
    <?php endif; ?>

    <div class="policy">
      <h2>Regras</h2>
      <p><strong>Cancelamento:</strong> <?= value_or_placeholder($settings->get('cancellation_policy')) ?></p>
      <p><strong>Alterações:</strong> <?= value_or_placeholder($settings->get('change_policy')) ?></p>
    </div>
  </div>
</section>
