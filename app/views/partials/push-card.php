<?php
/**
 * Cartão "Recebe avisos" do cliente (comportamento em assets/js/pwa.js).
 *
 * @var string $key  chave pública de avisos
 * @var string|null $csrf
 * @var string|null $ref
 * @var string|null $token
 */
?>
<section class="push-card" data-push data-key="<?= e($key) ?>" data-csrf="<?= e($csrf ?? '') ?>"<?php if (!empty($ref)): ?> data-ref="<?= e($ref) ?>" data-token="<?= e($token ?? '') ?>"<?php endif; ?> data-text="Recebes neste aparelho um lembrete antes da hora e um aviso se a barbearia mudar ou cancelar.">
  <h2 class="push-card__title">Avisos da marcação</h2>
  <p data-push-status role="status">Recebes neste aparelho um lembrete antes da hora e um aviso se a barbearia mudar ou cancelar.</p>
  <p data-push-ios hidden><a href="<?= e(url('app')) ?>">Ver como instalar a app</a></p>
  <button class="btn btn--gold btn--sm" type="button" data-push-on hidden>Ligar avisos</button>
  <button class="btn btn--line btn--sm" type="button" data-push-off hidden>Desligar avisos</button>
</section>
