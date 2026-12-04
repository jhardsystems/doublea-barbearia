<?php
/** @var int $status */
$messages = [
    404 => ['Página não encontrada', 'O endereço pode estar errado ou a página já não existe. Se vieste de uma ligação de marcação, confirma que a copiaste completa.'],
    405 => ['Pedido não permitido', 'Volta à página anterior e tenta outra vez.'],
    419 => ['A sessão expirou', 'Por segurança, o formulário deixou de ser válido. Volta atrás, atualiza a página e tenta novamente.'],
];
[$h, $p] = $messages[$status] ?? ['Algo correu mal', 'Ocorreu um erro inesperado do nosso lado. Tenta novamente dentro de instantes.'];
?>
<section class="page-head error-page">
  <div class="wrap wrap--narrow">
    <p class="error-page__code" aria-hidden="true"><?= (int) $status ?></p>
    <h1><?= e($h) ?></h1>
    <p class="page-head__lead"><?= e($p) ?></p>
    <p class="error-page__actions">
      <a class="btn btn--gold" href="<?= e(url('/')) ?>">Ir para a página inicial</a>
      <a class="btn btn--line-dark" href="<?= e(url('marcar')) ?>">Marcar</a>
    </p>
  </div>
</section>
