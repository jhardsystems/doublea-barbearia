<?php
/**
 * Lista de serviços ao estilo da tabela de preços de uma barbearia.
 * @var list<array<string,mixed>> $services
 * @var bool $withBooking mostrar botão "Marcar" por serviço
 */
$withBooking = $withBooking ?? false;
?>
<ul class="menu<?= $withBooking ? ' menu--full' : '' ?>" role="list">
  <?php foreach ($services as $svc): ?>
  <li class="menu__item" data-reveal-row>
    <div class="menu__head">
      <h3 class="menu__name"><?= e($svc['name']) ?></h3>
      <span class="menu__leader" aria-hidden="true"></span>
      <p class="menu__price">
        <span class="visually-hidden">Preço: </span><?= e(money((int) $svc['price_cents'], (bool) $svc['price_from'])) ?>
      </p>
    </div>
    <div class="menu__body">
      <?php if ($svc['description'] !== ''): ?><p class="menu__desc"><?= e($svc['description']) ?></p><?php endif; ?>
      <p class="menu__meta">
        <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <span class="visually-hidden">Duração: </span><?= e(duration((int) $svc['duration_min'])) ?>
        <?php if ((int) $svc['is_placeholder'] === 1): ?><span class="tag-tbd">Provisório</span><?php endif; ?>
      </p>
      <?php if ($withBooking): ?>
      <a class="btn btn--ghost btn--sm menu__book" href="<?= e(url('marcar', ['servico' => (int) $svc['id']])) ?>">Marcar<span class="visually-hidden"> <?= e($svc['name']) ?></span></a>
      <?php endif; ?>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
