<?php
/** Faixa final: poste de barbeiro (CSS) + botão redondo de latão. @var string $title */
?>
<section class="cta-band" aria-labelledby="cta-title">
  <div class="wrap cta-band__inner">
    <div class="pole" aria-hidden="true" data-loop>
      <span class="pole__cap"></span>
      <span class="pole__glass"><span class="pole__stripes"></span></span>
      <span class="pole__cap pole__cap--bottom"></span>
    </div>
    <h2 id="cta-title" class="cta-band__title" data-split><?= e($title) ?></h2>
    <a class="btn-push btn-push--lg" href="<?= e(url('marcar')) ?>"><span class="btn-push__cap">Marcar agora</span></a>
  </div>
</section>
