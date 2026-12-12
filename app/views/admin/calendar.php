<?php
/**
 * Agenda em calendário: grelha do dia (horas x profissionais). O conteúdo é desenhado por
 * assets/js/calendar.js a partir de /admin/api/calendario.
 *
 * @var string $date
 */
?>
<div class="a-page-head">
  <h1>Calendário</h1>
  <a class="a-btn a-btn--sm a-btn--quiet" href="<?= e(url('admin')) ?>">Ver em lista</a>
</div>
<section class="cal" data-cal data-date="<?= e($date) ?>" data-api="<?= e(url('admin/api')) ?>" data-booking-url="<?= e(url('admin/marcacoes/{id}')) ?>" aria-label="Agenda do dia">
  <noscript><p class="a-alert a-alert--warning">O calendário precisa de JavaScript. Usa a <a href="<?= e(url('admin')) ?>">agenda em lista</a>.</p></noscript>
</section>
<script src="<?= e(asset('js/calendar.js')) ?>" defer></script>
