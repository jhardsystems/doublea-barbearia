<?php
/**
 * Aviso "Instala a app", mostrado ao abrir a página (comportamento em assets/js/pwa.js).
 * Nunca aparece dentro da app nem num aparelho onde já se sabe que está instalada.
 *
 * @var bool $painel  true no painel do barbeiro
 */
$painel = $painel ?? false;
$btn = $painel ? 'a-btn a-btn--gold' : 'btn btn--gold btn--sm';
?>
<div class="install-slot">
  <aside class="install-card" data-install-card="<?= $painel ? 'painel' : 'app' ?>" hidden aria-label="Instalar a app">
    <img class="install-card__icon" src="<?= e(asset($painel ? 'icons/painel-192.png' : 'icons/app-192.png')) ?>" width="48" height="48" alt="">
    <div class="install-card__text">
      <p class="install-card__title"><?= $painel ? 'Instala o painel' : 'Instala a app da DoubleA' ?></p>
      <p data-install-text><?= $painel ? 'Abre a agenda pelo ícone e recebe um aviso quando um cliente marca ou cancela.' : 'Marca mais depressa e recebe um aviso se a tua hora mudar.' ?></p>
      <div data-install-ios hidden><?= \DoubleA\View::partial('partials/ios-steps', ['painel' => $painel]) ?></div>
    </div>
    <button class="install-card__close" type="button" data-install-close aria-label="Fechar">×</button>
    <div class="install-card__actions">
      <button class="<?= e($btn) ?>" type="button" data-install-now>Instalar</button>
      <a class="<?= e($btn) ?>" href="<?= e($painel ? '#instalar' : url('app')) ?>" data-install-how hidden>Ver como instalar</a>
    </div>
  </aside>
</div>
