<?php
/** @var \DoubleA\Settings $settings */
use DoubleA\Csrf;
use DoubleA\View;

$nav = $nav ?? '';
$items = [
    'agenda' => ['Agenda', 'admin'],
    'calendario' => ['Calendário', 'admin/calendario'],
    'contabilidade' => ['Contabilidade', 'admin/contabilidade'],
    'servicos' => ['Serviços', 'admin/servicos'],
    'profissionais' => ['Profissionais', 'admin/profissionais'],
    'horario' => ['Horário', 'admin/horario'],
    'indisponibilidades' => ['Indisponibilidades', 'admin/indisponibilidades'],
    'definicoes' => ['Definições', 'admin/definicoes'],
    'conta' => ['Conta', 'admin/conta'],
];
if (pwa_enabled()) {
    $items['app'] = ['App e avisos', 'admin/app'];
}
?><!doctype html>
<html lang="pt-PT" class="no-js">
<head>
  <meta charset="utf-8">
  <script src="<?= e(asset('js/head.js')) ?>"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <?php if (!empty($admin)): ?><meta name="csrf-token" content="<?= e(Csrf::token()) ?>"><?php endif; ?>
  <title><?= e(($title ?? 'Entrar') . ' | Painel ' . $settings->get('business_name')) ?></title>
  <link rel="icon" href="<?= e(url('favicon.svg')) ?>" type="image/svg+xml">
  <?php if (pwa_enabled()): ?>
  <link rel="manifest" href="<?= e(url('painel.webmanifest')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('icons/painel-180.png')) ?>">
  <meta name="apple-mobile-web-app-title" content="Painel">
  <meta name="theme-color" content="#000000">
  <script src="<?= e(asset('js/pwa.js')) ?>" data-base="<?= e(url('/')) ?>"<?php if (!empty($admin) && isset($app)): ?> data-admin-key="<?= e($app->notifier->publicKey() ?? '') ?>"<?php endif; ?> defer></script>
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
  <script src="<?= e(asset('js/admin.js')) ?>" defer></script>
</head>
<body class="admin<?= empty($admin) ? ' admin--guest' : '' ?>">
  <a class="skip-link" href="#conteudo">Saltar para o conteúdo</a>
  <?php if (!empty($admin)): ?>
  <header class="a-header">
    <a class="a-brand" href="<?= e(url('admin')) ?>">
      <?= View::partial('partials/monogram', ['class' => 'a-brand__mark']) ?>
      <span>Painel <?= e($settings->get('business_name')) ?></span>
    </a>
    <details class="a-menu">
      <summary>Menu</summary>
      <nav aria-label="Painel">
        <ul>
          <?php foreach ($items as $key => [$label, $href]): ?>
          <li><a href="<?= e(url($href)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
          <?php endforeach; ?>
          <li><a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">Ver o site<span class="visually-hidden"> (abre num novo separador)</span></a></li>
        </ul>
        <form method="post" action="<?= e(url('admin/sair')) ?>">
          <?= Csrf::field() ?>
          <button class="a-btn a-btn--quiet" type="submit">Sair (<?= e($admin['name']) ?>)</button>
        </form>
      </nav>
    </details>
  </header>
  <?php endif; ?>
  <?php if (!empty($admin) && $nav === 'app' && pwa_enabled()): ?><?= View::partial('partials/install-card', ['painel' => true]) ?><?php endif; ?>
  <main id="conteudo" class="a-main" tabindex="-1">
    <?php foreach (($flash ?? []) as $f): ?>
      <div class="a-alert a-alert--<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
  </main>
</body>
</html>
