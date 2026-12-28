<?php
/** @var \DoubleA\Settings $settings */
$pre = isset($_GET['servico']) && is_string($_GET['servico']) && ctype_digit($_GET['servico']) ? $_GET['servico'] : '';
$preDate = isset($_GET['data']) && is_string($_GET['data']) && \DoubleA\Clock::isValidDate($_GET['data']) ? $_GET['data'] : '';
$preTime = isset($_GET['hora']) && is_string($_GET['hora']) && \DoubleA\Validator::isTime($_GET['hora']) ? $_GET['hora'] : '';
?>
<section class="booking" data-booking data-api="<?= e(url('api/marcacao')) ?>" data-preselect="<?= e($pre) ?>" data-pre-date="<?= e($preDate) ?>" data-pre-time="<?= e($preTime) ?>" data-privacy-url="<?= e(url('privacidade')) ?>">
  <div class="wrap booking__wrap">
    <header class="booking__head">
      <h1 class="booking__title">Marcar</h1>
      <p class="booking__progress" data-progress-text aria-live="polite">A carregar…</p>
      <ol class="booking__frames" data-progress-frames aria-hidden="true"></ol>
    </header>

    <div class="booking__layout">
      <div class="booking__main">
        <noscript>
          <div class="alert alert--error">
            <p>Para marcar online é preciso ativar o JavaScript no navegador.
            <?php if ($settings->get('phone') !== ''): ?>Também podes ligar para <a href="tel:<?= e(preg_replace('/\s+/', '', $settings->get('phone'))) ?>"><?= e($settings->get('phone')) ?></a>.<?php endif; ?></p>
          </div>
        </noscript>

        <div class="alert alert--error" data-global-error hidden role="alert"></div>

        <!-- 1. Serviços -->
        <section class="panel" data-panel="services" aria-labelledby="p-services">
          <h2 id="p-services" class="panel__title" tabindex="-1">O que vais fazer?</h2>
          <p class="panel__hint">Escolhe um ou mais serviços.</p>
          <div class="choice-list" data-services role="group" aria-labelledby="p-services">
            <div class="skeleton" aria-hidden="true"></div><div class="skeleton" aria-hidden="true"></div><div class="skeleton" aria-hidden="true"></div>
          </div>
          <p class="field-error" data-error-for="services" hidden></p>
        </section>

        <!-- 2. Profissional -->
        <section class="panel" data-panel="staff" aria-labelledby="p-staff" hidden>
          <h2 id="p-staff" class="panel__title" tabindex="-1">Com quem?</h2>
          <p class="panel__hint">Só aparecem os profissionais que fazem todos os serviços escolhidos.</p>
          <div class="choice-list" data-staff role="radiogroup" aria-labelledby="p-staff"></div>
        </section>

        <!-- 3 e 4. Data e hora -->
        <section class="panel" data-panel="when" aria-labelledby="p-when" hidden>
          <h2 id="p-when" class="panel__title" tabindex="-1">Quando?</h2>
          <p class="panel__hint">Horas de Portugal continental. Só mostramos horas livres para a duração total (<span data-total-duration></span>).</p>
          <div class="dates">
            <button class="dates__nav" type="button" data-dates-prev aria-label="Dias anteriores">
              <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
            </button>
            <div class="dates__strip" data-dates role="radiogroup" aria-label="Dia"></div>
            <button class="dates__nav" type="button" data-dates-next aria-label="Dias seguintes">
              <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg>
            </button>
          </div>
          <div class="slots" data-slots aria-live="polite"></div>
        </section>

        <!-- 5. Dados -->
        <section class="panel" data-panel="details" aria-labelledby="p-details" hidden>
          <h2 id="p-details" class="panel__title" tabindex="-1">Os teus dados</h2>
          <p class="panel__hint">Usamos estes dados apenas para gerir a tua marcação. <a href="<?= e(url('privacidade')) ?>" target="_blank" rel="noopener">Política de privacidade<span class="visually-hidden"> (abre num novo separador)</span></a>.</p>
          <form class="form" data-details-form novalidate>
            <div class="field">
              <label for="f-name">Nome</label>
              <input id="f-name" name="name" type="text" autocomplete="name" required maxlength="80" aria-describedby="f-name-err">
              <p class="field-error" id="f-name-err" data-error-for="name" hidden></p>
            </div>
            <div class="field">
              <label for="f-phone">Telemóvel</label>
              <input id="f-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" aria-describedby="f-phone-help f-phone-err">
              <p class="field-help" id="f-phone-help">Telemóvel português com 9 dígitos (ex.: 912 345 678). Usamos este número para te contactar pelo WhatsApp sobre a marcação.</p>
              <p class="field-error" id="f-phone-err" data-error-for="phone" hidden></p>
            </div>
            <div class="field">
              <label for="f-email">Email <span class="optional">(opcional)</span></label>
              <input id="f-email" name="email" type="email" inputmode="email" autocomplete="email" maxlength="160" aria-describedby="f-email-err">
              <p class="field-error" id="f-email-err" data-error-for="email" hidden></p>
            </div>
            <div class="field">
              <label for="f-notes">Nota para a barbearia <span class="optional">(opcional)</span></label>
              <textarea id="f-notes" name="notes" rows="3" maxlength="500" aria-describedby="f-notes-help f-notes-err"></textarea>
              <p class="field-help" id="f-notes-help">Por exemplo, se vens com uma criança. Não indiques dados de saúde.</p>
              <p class="field-error" id="f-notes-err" data-error-for="notes" hidden></p>
            </div>
            <div class="hp" aria-hidden="true">
              <label for="f-website">Não preencher</label>
              <input id="f-website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>
          </form>
        </section>

        <!-- 6. Rever -->
        <section class="panel" data-panel="review" aria-labelledby="p-review" hidden>
          <h2 id="p-review" class="panel__title" tabindex="-1">Confirma a marcação</h2>
          <div class="review" data-review></div>
          <div class="policy" data-policy></div>
        </section>

        <!-- 7. Concluído -->
        <section class="panel panel--done" data-panel="done" aria-labelledby="p-done" hidden>
          <div data-done></div>
        </section>
      </div>

      <aside class="summary" data-summary aria-label="Resumo da marcação">
        <div class="summary__info">
          <p class="summary__line" data-summary-line>Nenhum serviço escolhido</p>
          <p class="summary__sub" data-summary-sub></p>
        </div>
        <div class="summary__actions">
          <button class="btn btn--quiet summary__back" type="button" data-back hidden>
            <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
            <span class="summary__back-label">Voltar</span>
          </button>
          <button class="btn btn--gold" type="button" data-next disabled>Continuar</button>
        </div>
      </aside>
    </div>
  </div>
</section>
<?php if (($pushKey ?? null) !== null): ?>
<template data-push-template><?= \DoubleA\View::partial('partials/push-card', ['key' => $pushKey]) ?></template>
<?php endif; ?>
