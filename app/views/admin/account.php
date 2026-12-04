<?php
/** @var array<string,mixed> $admin */
use DoubleA\Auth;
use DoubleA\Csrf;
?>
<h1>A minha conta</h1>
<p class="a-muted">Sessão iniciada como <strong><?= e($admin['email']) ?></strong>.</p>

<form class="a-card a-form" method="post" action="<?= e(url('admin/conta')) ?>">
  <?= Csrf::field() ?>
  <h2>Alterar palavra-passe</h2>
  <div class="a-field"><label for="cp">Palavra-passe atual</label><input id="cp" type="password" name="current_password" autocomplete="current-password" required></div>
  <div class="a-field"><label for="np">Nova palavra-passe</label><input id="np" type="password" name="new_password" autocomplete="new-password" minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>" required aria-describedby="np-help"><p class="a-help" id="np-help">Pelo menos <?= Auth::MIN_PASSWORD_LENGTH ?> caracteres. Uma frase com várias palavras é fácil de lembrar e difícil de adivinhar.</p></div>
  <div class="a-field"><label for="np2">Repetir nova palavra-passe</label><input id="np2" type="password" name="new_password_confirm" autocomplete="new-password" required></div>
  <button class="a-btn a-btn--primary" type="submit">Alterar palavra-passe</button>
</form>
