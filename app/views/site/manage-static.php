<?php
/**
 * Versão estática de "A tua marcação" (só para o GitHub Pages, gerada por pages-build/render.php).
 * O conteúdo é preenchido no navegador por assets/js/pages.js, a partir de ?ref=...&t=...
 * Mesma estrutura e classes que site/manage.php.
 *
 * @var \DoubleA\Settings $settings
 */
$phone = $settings->get('phone');
?>
<section class="page-head page-head--compact">
  <div class="wrap">
    <h1>A tua marcação</h1>
    <p class="page-head__lead" data-m-ref-line hidden>Referência <strong class="ref" data-m-ref></strong></p>
  </div>
</section>

<section class="section section--light section--tight" data-manage>
  <div class="wrap wrap--narrow">
    <div data-m-flash></div>
    <p class="muted" data-m-loading>A carregar a marcação…</p>
    <div class="alert alert--error" data-m-notfound hidden role="alert">
      <p>Não encontrámos esta marcação. Confirma que abriste a ligação completa que recebeste ao marcar.</p>
    </div>

    <div class="ticket" data-m-ticket hidden>
      <p class="status" data-m-status></p>
      <p class="ticket__date" data-m-date></p>
      <p class="ticket__time" data-m-time></p>
      <dl class="ticket__list">
        <div><dt>Serviços</dt><dd data-m-services></dd></div>
        <div><dt>Profissional</dt><dd data-m-staff></dd></div>
        <div><dt>Total</dt><dd><span data-m-total></span> <span class="muted">a pagar na barbearia</span></dd></div>
        <div><dt>Nome</dt><dd data-m-name></dd></div>
        <?php if (show_location($settings)): ?><div><dt>Onde</dt><dd><?= value_or_placeholder(business_address($settings), 'Morada a definir') ?></dd></div><?php endif; ?>
      </dl>
      <p class="ticket__note" data-m-pending hidden>A barbearia ainda vai confirmar esta marcação. Volta a esta página para veres o estado atualizado.</p>
      <button class="btn btn--line-dark" type="button" data-m-ics hidden>Adicionar ao calendário</button>
    </div>

    <div class="cancel-form" data-m-cancel-box hidden>
      <button class="btn btn--danger" type="button" data-m-cancel>Cancelar marcação</button>
      <p class="field-help">Podes cancelar online até <?= (int) $settings->int('cancel_min_hours') ?> h antes.</p>
    </div>
    <p class="muted" data-m-contact hidden>Para cancelar ou alterar, contacta a barbearia<?= $phone !== '' ? ': <a href="tel:' . e(preg_replace('/\s+/', '', $phone)) . '">' . e($phone) . '</a>' : '.' ?></p>

    <div class="policy">
      <h2>Regras</h2>
      <p><strong>Cancelamento:</strong> <?= value_or_placeholder($settings->get('cancellation_policy')) ?></p>
      <p><strong>Alterações:</strong> <?= value_or_placeholder($settings->get('change_policy')) ?></p>
    </div>
  </div>
</section>
