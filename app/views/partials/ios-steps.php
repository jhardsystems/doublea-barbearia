<?php
/**
 * Passos para instalar no iPhone, no Safari. Nos outros navegadores (Chrome, Instagram...) a opção
 * é fácil de confundir ou não existe, por isso o botão abre a página no Safari. assets/js/pwa.js mostra só o bloco certo e troca os nomes dos botões num iPhone em português do Brasil (data-br). A Apple não permite que um site faça a instalação por um botão.
 *
 * @var bool $painel  true no painel do barbeiro
 */
$share = '<svg class="ios-share" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3m0 0L8 7m4-4 4 4M7 11H5v10h14V11h-2"/></svg>';
?>
<ol class="ios-steps" data-ios-steps="safari">
  <li>Toca em <?= $share /* SVG fixo */ ?> <strong data-br="Compartilhar">Partilhar</strong>. Se não o vires, toca primeiro em <strong>•••</strong> ou <strong>☰</strong>, ao lado do endereço.</li>
  <li>Desce a lista e escolhe <strong data-br="Adicionar à Tela de Início">Adicionar ao ecrã principal</strong>. Se não estiver lá, toca em <strong>Editar <span data-br="Ações">ações</span></strong>.</li>
  <li>Toca em <strong>Adicionar</strong>.</li>
</ol>
<div class="ios-steps ios-steps--other" data-ios-steps="outro" hidden>
  <p>No iPhone, a app instala-se pelo <strong>Safari</strong>. Toca no botão e segue os passos que aparecem lá.</p>
  <p><a class="<?= e(!empty($painel) ? 'a-btn a-btn--gold' : 'btn btn--gold btn--sm') ?>" href="<?= e(url(!empty($painel) ? 'admin/app' : 'app')) ?>" data-open-safari>Abrir no Safari</a></p>
  <p data-safari-help hidden>O Safari não abriu? Abre-o tu e escreve <strong data-site-host></strong>.</p>
</div>
