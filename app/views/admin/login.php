<?php
/** @var ?string $error */
use DoubleA\Auth;
use DoubleA\Csrf;
use DoubleA\View;
?>
<div class="a-login">
  <?= View::partial('partials/monogram', ['class' => 'a-login__mark']) ?>
  <h1>Painel <?= e($settings->get('business_name')) ?></h1>
  <p class="a-muted">Área reservada à equipa.</p>
  <?php if ($error): ?><div class="a-alert a-alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form class="a-form" method="post" action="<?= e(url('admin/entrar')) ?>">
    <?= Csrf::field() ?>
    <div class="a-field">
      <label for="email">Email</label>
      <input id="email" name="email" type="email" autocomplete="username" required value="<?= e($email ?? '') ?>" autofocus>
    </div>
    <div class="a-field">
      <label for="password">Palavra-passe</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <div class="a-field">
      <label class="a-check"><input type="checkbox" name="remember" value="1" aria-describedby="remember-help"<?= !empty($remember) ? ' checked' : '' ?>> Manter conectado</label>
      <p class="a-help" id="remember-help">Só voltas a pôr a palavra-passe daqui a <?= Auth::REMEMBER_DAYS ?> dias. Usa apenas no teu aparelho.</p>
    </div>
    <button class="a-btn a-btn--primary a-btn--block" type="submit">Entrar</button>
  </form>
  <p class="a-muted a-small">Esqueceste a palavra-passe? Pede a quem gere o alojamento para a repor com <code>bin/create-admin.php</code>.</p>
</div>
