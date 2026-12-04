<?php
/**
 * @var list<array<string,mixed>> $services
 * @var bool $hasPlaceholderServices
 */
use DoubleA\View;
?>
<section class="page-head">
  <div class="wrap">
    <h1 data-split="load">Serviços e preços</h1>
    <p class="page-head__lead">Escolhe um serviço para marcar diretamente, ou junta vários na mesma marcação no passo seguinte. A duração indicada é a que reservamos na agenda.</p>
    <?php if ($hasPlaceholderServices): ?>
    <p class="notice-tbd">Lista de demonstração: nomes, durações e preços ainda por confirmar pela DoubleA.</p>
    <?php endif; ?>
  </div>
</section>

<section class="section section--tight">
  <div class="wrap">
    <?php if ($services === []): ?>
      <div class="empty-state">
        <h2>Ainda não há serviços publicados</h2>
        <p>Volta em breve ou contacta a barbearia.</p>
      </div>
    <?php else: ?>
      <div class="placard"><?= View::partial('partials/service-menu', ['services' => $services, 'withBooking' => true]) ?></div>
    <?php endif; ?>
  </div>
</section>

<?= View::partial('partials/cta-band', ['title' => 'Mais do que um serviço? Junta-os na mesma marcação.']) ?>
