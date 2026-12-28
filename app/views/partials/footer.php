<?php
/** @var \DoubleA\Settings $settings */
$s = $settings;
$socials = array_filter([
    'Instagram' => $s->get('instagram_url'),
    'Facebook' => $s->get('facebook_url'),
    'TikTok' => $s->get('tiktok_url'),
]);
$phone = $s->get('phone');
$email = $s->get('email');
?>
<footer class="site-footer">
  <div class="wrap site-footer__grid">
    <div class="site-footer__brand">
      <?= \DoubleA\View::partial('partials/monogram', ['class' => 'site-footer__mark']) ?>
      <p class="site-footer__name"><?= e($s->get('business_name')) ?></p>
      <?php if (show_location($s)): ?><p>Barbearia em <?= e($s->get('city') ?: 'Braga') ?></p><?php else: ?><p>Barbearia</p><?php endif; ?>
    </div>

    <div>
      <h2 class="site-footer__title">Contactos</h2>
      <dl class="contact-list">
        <div><dt>Telefone</dt><dd><?= $phone !== '' ? '<a href="tel:' . e(preg_replace('/\s+/', '', $phone)) . '">' . e($phone) . '</a>' : value_or_placeholder('') ?></dd></div>
        <div><dt>Email</dt><dd><?= $email !== '' ? '<a href="mailto:' . e($email) . '">' . e($email) . '</a>' : value_or_placeholder('') ?></dd></div>
        <?php if (show_location($s)): ?><div><dt>Morada</dt><dd><?= value_or_placeholder(business_address($s)) ?></dd></div><?php endif; ?>
      </dl>
    </div>

    <div>
      <h2 class="site-footer__title">Redes sociais</h2>
      <?php if ($socials): ?>
      <ul class="plain-list">
        <?php foreach ($socials as $label => $href): ?>
        <li><a href="<?= e($href) ?>" rel="noopener noreferrer" target="_blank"><?= e($label) ?><span class="visually-hidden"> (abre num novo separador)</span></a></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
      <p><?= value_or_placeholder('') ?></p>
      <?php endif; ?>
    </div>

    <div>
      <h2 class="site-footer__title">Site</h2>
      <ul class="plain-list">
        <li><a href="<?= e(url('servicos')) ?>">Serviços e preços</a></li>
        <li><a href="<?= e(url('marcar')) ?>">Marcar</a></li>
        <li><a href="<?= e(url('consultar')) ?>">Consultar ou cancelar marcação</a></li>
        <?php if (pwa_enabled()): ?><li><a href="<?= e(url('app')) ?>">Instalar a app</a></li><?php endif; ?>
        <li><a href="<?= e(url('privacidade')) ?>">Política de privacidade</a></li>
      </ul>
    </div>
  </div>
  <p class="site-footer__giant" aria-hidden="true" data-reveal><?= e($s->get('business_name')) ?></p>
  <div class="wrap site-footer__legal">
    <p>© <?= date('Y') ?> <?= e($s->get('business_name')) ?>. Este site não usa cookies de publicidade nem de estatística.</p>
  </div>
</footer>
