<?php
/** @var \DoubleA\Settings $settings */
?>
<section class="page-head page-head--compact">
  <div class="wrap wrap--narrow">
    <h1>A <?= e($settings->get('business_name')) ?> no teu telemóvel</h1>
    <p class="page-head__lead">Marca e consulta como no site e recebe uma notificação se a tua hora mudar. É grátis e não ocupa quase espaço.</p>
  </div>
</section>

<section class="section section--light section--tight">
  <div class="wrap wrap--narrow app-page">
    <div class="alert alert--success" data-installed hidden role="status"><p>A app já está instalada neste aparelho.</p></div>

    <button class="btn btn--gold btn--lg" type="button" data-install hidden>Instalar a app</button>

    <div class="app-steps" data-platform="android">
      <h2>No Android</h2>
      <ol>
        <li>Toca em <strong>Instalar a app</strong>. Se o botão não aparecer, abre o menu <strong>⋮</strong> do Chrome.</li>
        <li>Escolhe <strong>Instalar app</strong> ou <strong>Adicionar ao ecrã principal</strong>.</li>
        <li>Abre a app pelo ícone novo.</li>
      </ol>
    </div>
    <div class="app-steps" data-platform="ios">
      <h2>No iPhone</h2>
      <ol>
        <li>Abre esta página no <strong>Safari</strong> e toca em <strong>Partilhar</strong> (o quadrado com a seta para cima). Se não o vires, está no menu <strong>•••</strong>.</li>
        <li>Escolhe <strong>Adicionar ao ecrã principal</strong> e confirma em <strong>Adicionar</strong>.</li>
        <li>Abre a app pelo ícone novo. Os avisos no iPhone só funcionam dentro da app, a partir do iOS 16.4.</li>
      </ol>
    </div>
    <div class="app-steps" data-platform="computador">
      <h2>No computador</h2>
      <ol>
        <li>Para o telemóvel, abre esta mesma página no telemóvel.</li>
        <li>No Chrome ou no Edge, usa o ícone de instalar na barra de endereço.</li>
      </ol>
    </div>

    <div class="app-steps">
      <h2>Ligar os avisos</h2>
      <ol>
        <li>Ao terminar uma marcação, toca em <strong>Ligar avisos</strong>.</li>
        <li>Já tens marcação? Vai a <a href="<?= e(url('consultar')) ?>">Consultar marcação</a>, indica o telemóvel e o primeiro nome e toca em <strong>Ligar avisos</strong>.</li>
      </ol>
      <p>Podes desligá-los no mesmo sítio, quando quiseres.</p>
    </div>
  </div>
</section>
