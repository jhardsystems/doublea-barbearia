<?php
/** @var \DoubleA\Settings $settings */
$links = [
    'servicos' => ['Serviços', url('servicos')],
    'localizacao' => [show_location($settings) ? 'Onde estamos' : 'Horário', url('/') . '#localizacao'],
    'duvidas' => ['Dúvidas', url('/') . '#duvidas'],
    'consultar' => ['Consultar marcação', url('consultar')],
];
if (pwa_enabled()) {
    $links['app'] = ['App', url('app')];
}
?>
<header class="site-header" data-header>
  <div class="site-header__inner">
    <a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e($settings->get('business_name')) ?>, página inicial">
      <?= \DoubleA\View::partial('partials/monogram', ['class' => 'brand__mark']) ?>
      <span class="brand__word"><?= e($settings->get('business_name')) ?></span>
    </a>

    <div class="site-header__tools">
      <button class="theme-toggle" type="button" data-theme-toggle aria-label="Mudar para o modo noite">
        <svg class="theme-toggle__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <mask id="tema-lua"><rect width="24" height="24" fill="#fff"/><circle class="theme-toggle__bite" cx="24" cy="6" r="7" fill="#000"/></mask>
          <circle class="theme-toggle__core" cx="12" cy="12" r="5" mask="url(#tema-lua)"/>
          <g class="theme-toggle__rays">
            <path d="M12 1.5v2.2M12 20.3v2.2M1.5 12h2.2M20.3 12h2.2M4.6 4.6l1.6 1.6M17.8 17.8l1.6 1.6M4.6 19.4l1.6-1.6M17.8 6.2l1.6-1.6"/>
          </g>
        </svg>
        <span class="theme-toggle__label" aria-hidden="true">Noite</span>
      </button>

      <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav" data-nav-toggle>
        <span class="nav-toggle__bars" aria-hidden="true"></span>
        <span class="visually-hidden">Menu</span>
      </button>
    </div>

    <nav class="site-nav" id="site-nav" aria-label="Principal" data-nav>
      <ul>
        <?php foreach ($links as $key => [$label, $href]): ?>
        <li><a href="<?= e($href) ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($page !== 'marcar'): ?>
      <a class="btn btn--gold site-nav__cta" href="<?= e(url('marcar')) ?>">Marcar agora</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
