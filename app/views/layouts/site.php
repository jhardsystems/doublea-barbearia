<?php
/** @var \DoubleA\Settings $settings */
$biz = $settings->get('business_name');
$cityPart = show_location($settings) ? ' em ' . ($settings->get('city') ?: 'Braga') : '';
$fullTitle = !empty($title) ? $title . ' | ' . $biz . ', barbearia' . $cityPart : $biz . ' | Barbearia' . $cityPart;
$desc = $description ?? '';
if (!show_location($settings)) {
    $desc = str_replace([', em Braga', ' em Braga'], '', $desc);
}
$page = $page ?? '';
$canonical = absolute_url($page === 'home' ? '/' : ($page === 'servicos' ? '/servicos' : ($page === 'marcar' ? '/marcar' : ($page === 'privacidade' ? '/privacidade' : ($page === 'consultar' ? '/consultar' : ($page === 'app' ? '/app' : '/'))))));
?><!doctype html>
<html lang="pt-PT" class="no-js">
<head>
  <meta charset="utf-8">
  <script src="<?= e(asset('js/head.js')) ?>"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e($fullTitle) ?></title>
  <?php if ($desc !== ''): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
  <?php if (!empty($noindex) || !empty($status)): ?>
  <meta name="robots" content="noindex, nofollow">
  <?php else: ?>
  <link rel="canonical" href="<?= e($canonical) ?>">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="pt_PT">
  <meta property="og:site_name" content="<?= e($biz) ?>">
  <meta property="og:title" content="<?= e($fullTitle) ?>">
  <meta property="og:description" content="<?= e($desc) ?>">
  <meta property="og:url" content="<?= e($canonical) ?>">
  <meta property="og:image" content="<?= e(absolute_url('assets/img/clippers-gold-1200.jpg')) ?>">
  <?php endif; ?>
  <meta name="color-scheme" content="light dark">
  <meta name="theme-color" content="#f1ece1" media="(prefers-color-scheme: light)" data-theme-color="dia">
  <meta name="theme-color" content="#0a0907" media="(prefers-color-scheme: dark)" data-theme-color="noite">
  <link rel="icon" href="<?= e(url('favicon.svg')) ?>" type="image/svg+xml">
  <?php if (pwa_enabled()): ?>
  <link rel="manifest" href="<?= e(url('app.webmanifest')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('icons/app-180.png')) ?>">
  <meta name="apple-mobile-web-app-title" content="<?= e($biz) ?>">
  <script src="<?= e(asset('js/pwa.js')) ?>" data-base="<?= e(url('/')) ?>" defer></script>
  <?php endif; ?>
  <link rel="preload" href="<?= e(url('assets/fonts/big-shoulders-latin-wght.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="<?= e(url('assets/fonts/atkinson-next-latin-wght.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
  <script src="<?= e(asset('js/site.js')) ?>" defer></script>
  <?php if ($page === 'marcar'): ?><script src="<?= e(asset('js/booking.js')) ?>" defer></script><?php endif; ?>
  <?php if ($page === 'home'): ?>
  <script type="application/ld+json"><?= json_encode(array_filter([
      '@context' => 'https://schema.org',
      '@type' => 'HairSalon',
      'name' => $biz,
      'url' => absolute_url('/'),
      'image' => absolute_url('assets/img/clippers-gold-1200.jpg'),
      'telephone' => $settings->get('phone') ?: null,
      'email' => $settings->get('email') ?: null,
      'address' => !show_location($settings) ? null : array_filter([
          '@type' => 'PostalAddress',
          'streetAddress' => $settings->get('address_line') ?: null,
          'postalCode' => $settings->get('postal_code') ?: null,
          'addressLocality' => $settings->get('city') ?: 'Braga',
          'addressCountry' => 'PT',
      ]),
      'sameAs' => array_values(array_filter([$settings->get('instagram_url'), $settings->get('facebook_url'), $settings->get('tiktok_url')])) ?: null,
  ], static fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
  <?php endif; ?>
</head>
<body class="<?= e($bodyClass ?? '') ?>" data-page="<?= e($page) ?>">
  <a class="skip-link" href="#conteudo">Saltar para o conteúdo</a>
  <?php if ($settings->bool('demo_mode')): ?>
  <p class="demo-banner" role="note">Demonstração: dados da barbearia provisórios.</p>
  <?php endif; ?>
  <?= \DoubleA\View::partial('partials/header', ['settings' => $settings, 'page' => $page]) ?>
  <?php if (pwa_enabled() && in_array($page, ['home', 'servicos', 'consultar'], true)): ?><?= \DoubleA\View::partial('partials/install-card') ?><?php endif; ?>
  <main id="conteudo" tabindex="-1">
    <?= $content ?>
  </main>
  <?= \DoubleA\View::partial('partials/footer', ['settings' => $settings, 'page' => $page]) ?>
</body>
</html>
