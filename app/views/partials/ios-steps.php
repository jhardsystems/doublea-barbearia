<?php
/**
 * Passos para instalar no iPhone. O caminho muda com o navegador: assets/js/pwa.js mostra só a
 * lista certa (data-ios-steps) e troca os nomes dos botões num iPhone em português do Brasil (data-br). A Apple não permite que um site faça a instalação por um botão.
 */
$share = '<svg class="ios-share" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3m0 0L8 7m4-4 4 4M7 11H5v10h14V11h-2"/></svg>';
?>
<ol class="ios-steps" data-ios-steps="safari">
  <li>Toca em <?= $share /* SVG fixo */ ?> <strong data-br="Compartilhar">Partilhar</strong>. Se não o vires, toca primeiro em <strong>•••</strong> ou <strong>☰</strong>, ao lado do endereço.</li>
  <li>Desce a lista e escolhe <strong data-br="Adicionar à Tela de Início">Adicionar ao ecrã principal</strong>. Se não estiver lá, toca em <strong>Editar <span data-br="Ações">ações</span></strong>.</li>
  <li>Toca em <strong>Adicionar</strong>.</li>
</ol>
<ol class="ios-steps" data-ios-steps="chrome" hidden>
  <li>Toca em <?= $share /* SVG fixo */ ?> <strong data-br="Compartilhar">Partilhar</strong>, à direita, dentro da barra do endereço. No topo tem de aparecer DoubleA, não Chrome.</li>
  <li>Desce a lista e escolhe <strong data-br="Adicionar à Tela de Início">Adicionar ao ecrã principal</strong>. Se não estiver lá, toca em <strong>Editar <span data-br="Ações">ações</span></strong>.</li>
  <li>Toca em <strong>Adicionar</strong>.</li>
</ol>
<p class="ios-steps" data-ios-steps="outro" hidden>Abre este site no <strong>Safari</strong> ou no <strong>Chrome</strong> para instalares.</p>
