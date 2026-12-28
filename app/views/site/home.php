<?php
/**
 * @var \DoubleA\Settings $settings
 * @var list<array<string,mixed>> $featured
 * @var array<int,array<string,mixed>> $hours
 * @var bool $hasPlaceholderServices
 * @var array{open:bool,label:string} $openStatus
 * @var list<string> $marquee
 * @var list<array{date:string,time:string,label:string,service:string,url:string}> $nextSlots
 */
use DoubleA\Clock;
use DoubleA\View;

$s = $settings;
$now = Clock::now()->setTimezone(Clock::local());
$todayWd = (int) $now->format('N');
$mapsUrl = $s->get('maps_url');
$phone = $s->get('phone');
$city = $s->get('city') ?: 'Braga';
$showLocation = show_location($s);
$faq = [
    ['Preciso de criar conta para marcar?', 'Não. Basta indicares o nome e o telemóvel. O email é opcional.', null],
    ['Recebo alguma confirmação?', 'No fim da marcação sai a tua "tira": um resumo com a referência e uma ligação para consultares a marcação. Guarda essa ligação, é por ela que voltas à marcação.', null],
    ['Posso cancelar ou alterar?', $s->get('cancellation_policy') . ($s->get('change_policy') !== '' ? "\n" . $s->get('change_policy') : ''), 'Regras de cancelamento e alteração a definir.'],
    ['E se me atrasar?', $s->get('late_policy'), 'Regra para atrasos a definir.'],
    ['Como posso pagar?', $s->get('payment_note'), 'Formas de pagamento a definir. O pagamento é feito na barbearia; o site não pede dados de pagamento.'],
];
$mark = static fn (string $cls) => View::partial('partials/monogram', ['class' => $cls]);
$heroFrames = [
    ['corte-1', 'Cliente de perfil com franja texturizada e risco desenhado na lateral.'],
    ['corte-2', 'Cliente de perfil com desenho feito à máquina na lateral da cabeça.'],
    ['corte-3', 'Cliente de perfil com degradê baixo e cabelo curto ondulado.'],
    ['corte-4', 'Cliente de perfil com cabelo crespo volumoso e laterais curtas.'],
];
// Cortes reais filmados na DoubleA: clipes curtos, sem som, a preto e branco (public/assets/video)
$cuts = [
    [1, 'Franja texturizada com risco na lateral, a câmara roda à volta do cliente.'],
    [2, 'Desenho feito à máquina na lateral da cabeça, visto de perfil.'],
    [3, 'Degradê baixo com cabelo curto ondulado, visto de vários ângulos.'],
    [4, 'Cabelo crespo volumoso com laterais curtas, visto de perfil.'],
];
$contact = [
    ['tool-roll', 'Estojo de ferramentas aberto com tesouras, pentes e máquina.', '24'],
    ['combs-stand', 'Pentes e tesouras arrumados num suporte.', '25'],
    ['clipper-mat', 'Máquina dourada e escova sobre um tapete de trabalho.', '26'],
    ['scissors-table', 'Várias tesouras de corte numa mesa de madeira.', '27'],
    ['brushes', 'Pincéis de barbear e escovas de madeira.', '28'],
    ['cut-gloves', 'Mãos de barbeiro a cortar cabelo.', '29'],
];
?>
<section class="booth" aria-labelledby="hero-title">
  <div class="booth__inner wrap">
    <div class="booth__copy">
      <?= $mark('booth__mark is-drawing') ?>
      <h1 class="booth__title" id="hero-title" data-split="load">O teu próximo corte começa aqui.</h1>
      <p class="booth__lead">Barbearia <?= e($s->get('business_name')) ?><?= $showLocation ? ', em ' . e($city) : '' ?>. Escolhe a hora, posa quatro vezes e sais com a tua marcação. Sem criar conta.</p>
    </div>

    <figure class="strip strip--hero" data-strip>
      <?php foreach ($heroFrames as $i => [$img, $alt]): ?>
      <div class="strip__frame strip__frame--<?= e($img) ?>">
        <?= picture($img, $alt, '(min-width: 64rem) 16rem, 34vw', 'strip__photo', $i === 0) ?>
        <span class="strip__count" aria-hidden="true"></span>
      </div>
      <?php endforeach; ?>
      <figcaption class="strip__stamp"><?= e($s->get('business_name')) ?> <span><?= e($now->format('d.m.Y')) ?></span></figcaption>
    </figure>

    <button class="motion-toggle" type="button" data-motion-toggle aria-pressed="false">
      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path class="motion-toggle__pause" d="M8 5v14M16 5v14"/><path class="motion-toggle__play" d="M7 5l12 7-12 7z"/></svg>
      <span data-motion-label>Pausar animações</span>
    </button>

    <div class="booth__next">
      <h2 class="booth__next-title">Próximas horas livres<?php if ($nextSlots !== []): ?> <span>para <?= e(mb_strtolower($nextSlots[0]['service'])) ?></span><?php endif; ?></h2>
      <?php if ($nextSlots !== []): ?>
      <ol class="next-slots" role="list">
        <?php foreach ($nextSlots as $slot): ?>
        <li>
          <a class="next-slot" href="<?= e($slot['url']) ?>">
            <span class="next-slot__day"><?= e($slot['label']) ?></span>
            <span class="next-slot__time"><?= e($slot['time']) ?></span>
            <span class="visually-hidden">: marcar <?= e($slot['service']) ?> nesta hora</span>
          </a>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php else: ?>
      <p class="next-slots__empty">Sem horas livres nos próximos dias para marcação online. Vê outros dias ao marcar ou contacta a barbearia.</p>
      <?php endif; ?>
      <div class="booth__actions">
        <div class="booth__cta-group">
          <a class="btn-push booth__cta" href="<?= e(url('marcar')) ?>"><span class="btn-push__cap">Marcar agora</span></a>
          <?php if (pwa_enabled()): ?><a class="btn btn--line" href="<?= e(url('app')) ?>" data-install-link>Baixar a app</a><?php endif; ?>
        </div>
        <a class="link-strong" href="<?= e(url('servicos')) ?>">Ver serviços e preços</a>
      </div>
      <p class="booth__status">
        <span class="status-dot<?= $openStatus['open'] ? ' is-open' : '' ?>" aria-hidden="true"></span>
        <?= e($openStatus['label']) ?><?php if (!$s->bool('hours_confirmed')): ?> <span class="booth__status-note">(horário provisório)</span><?php endif; ?>
      </p>
    </div>
  </div>

</section>

<?php if ($marquee !== []): ?>
<div class="film" aria-hidden="true" data-loop>
  <div class="film__track">
    <?php for ($copy = 0; $copy < 2; $copy++): ?>
    <div class="film__group">
      <?php foreach ($marquee as $k => $name): ?>
        <span class="film__frame"><span class="film__no"><?= sprintf('%02d', $k + 1) ?>A</span><?= e($name) ?></span>
      <?php endforeach; ?>
    </div>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<section class="section cuts" aria-labelledby="cortes-title">
  <div class="wrap">
    <header class="section-head section-head--row">
      <h2 id="cortes-title" data-split>Saído da cadeira</h2>
      <p class="cuts__note">Cortes feitos na DoubleA, em clipes curtos sem som. Toca num para o parar ou retomar.</p>
    </header>
  </div>
  <ul class="cuts__strip" role="list" data-cuts>
    <?php foreach ($cuts as [$n, $desc]): ?>
    <li class="cuts__item">
      <button class="cuts__frame" type="button" aria-label="Parar ou retomar o vídeo: <?= e($desc) ?>">
        <video class="cuts__video" muted loop playsinline preload="none" width="360" height="646" poster="<?= e(url('assets/img/corte-' . $n . '-464.webp')) ?>" aria-hidden="true">
          <source src="<?= e(asset('video/corte-' . $n . '.mp4')) ?>" type="video/mp4">
        </video>
        <span class="cuts__no" aria-hidden="true"><?= sprintf('%02d', $n) ?></span>
      </button>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="section placard-section" id="servicos" aria-labelledby="servicos-title">
  <div class="wrap services-teaser">
    <header class="section-head">
      <h2 id="servicos-title" data-split>Serviços</h2>
      <p>A duração e o preço estão à vista antes de marcares. Junta vários na mesma marcação.</p>
      <?php if ($hasPlaceholderServices): ?>
      <p class="notice-tbd">Serviços e preços de demonstração, ainda por confirmar pela DoubleA.</p>
      <?php endif; ?>
      <p class="services-teaser__more"><a class="link-strong" href="<?= e(url('servicos')) ?>">Ver todos os serviços</a></p>
    </header>
    <div class="placard">
      <?= View::partial('partials/service-menu', ['services' => $featured]) ?>
    </div>
  </div>
</section>

<section class="section poses" aria-labelledby="poses-title">
  <div class="wrap">
    <header class="section-head">
      <h2 id="poses-title" data-split>Quatro poses e estás marcado</h2>
      <p>Marcar na DoubleA funciona como uma cabine de fotos: cada passo é uma pose, e no fim sai a tua tira.</p>
    </header>
    <ol class="poses__strip" role="list" data-loop>
      <li class="pose" data-reveal>
        <svg class="pose__art pose__art--scissors" viewBox="0 0 64 64" aria-hidden="true"><g class="blade blade--a"><circle cx="20" cy="46" r="7"/><path d="M25 41L50 14"/></g><g class="blade blade--b"><circle cx="44" cy="46" r="7"/><path d="M39 41L14 14"/></g><circle class="pivot" cx="32" cy="29" r="1.8"/></svg>
        <h3>Escolhe o serviço</h3>
        <p>Um ou vários. Vês logo a duração e o preço.</p>
      </li>
      <li class="pose" data-reveal>
        <svg class="pose__art pose__art--chair" viewBox="0 0 64 64" aria-hidden="true"><circle class="head head--a" cx="24" cy="20" r="7"/><path class="body body--a" d="M12 52c0-9 5-16 12-16s12 7 12 16"/><circle class="head head--b" cx="42" cy="22" r="6"/><path class="body body--b" d="M32 52c0-8 4-14 10-14s10 6 10 14"/></svg>
        <h3>Escolhe quem te atende</h3>
        <p>Ou "sem preferência", e fica o primeiro livre.</p>
      </li>
      <li class="pose" data-reveal>
        <svg class="pose__art pose__art--clock" viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="22"/><path class="hand hand--h" d="M32 32V20"/><path class="hand hand--m" d="M32 32h13"/><circle cx="32" cy="32" r="1.8"/></svg>
        <h3>Escolhe a hora</h3>
        <p>Só aparecem horas livres para o que escolheste.</p>
      </li>
      <li class="pose" data-reveal>
        <svg class="pose__art pose__art--phone" viewBox="0 0 64 64" aria-hidden="true"><rect x="19" y="8" width="26" height="48" rx="4"/><path d="M28 50h8"/><circle class="dot dot--1" cx="25" cy="30" r="2.2"/><circle class="dot dot--2" cx="32" cy="30" r="2.2"/><circle class="dot dot--3" cx="39" cy="30" r="2.2"/></svg>
        <h3>Deixa o nome e o telemóvel</h3>
        <p>Sem conta nem palavra-passe. O email é opcional.</p>
      </li>
    </ol>
    <p class="poses__print" data-reveal data-loop>
      <svg class="pose__art pose__art--print" viewBox="0 0 64 64" aria-hidden="true"><path d="M10 22h44v14H10z"/><g class="paper"><rect x="20" y="30" width="24" height="26"/><path d="M24 37h16M24 43h10"/></g></svg>
      <span><strong>Flash: sai a tua tira.</strong> Confirmas tudo num resumo e ficas com a referência e a ligação da marcação.</span>
    </p>
  </div>
</section>

<section class="section contact-sheet" aria-labelledby="galeria-title">
  <div class="wrap">
    <header class="section-head section-head--row">
      <h2 id="galeria-title" data-split>Ofício</h2>
      <p class="contact-sheet__note">Toca numa fotografia para a revelar. Imagens ilustrativas, a substituir por fotografias da DoubleA.</p>
    </header>
    <ul class="contact" role="list" data-contact>
      <?php foreach ($contact as $i => [$img, $alt, $no]): ?>
      <li class="contact__cell">
        <button class="contact__frame" type="button" aria-label="Revelar de novo: <?= e($alt) ?>">
          <?= picture($img, $alt, '(min-width: 64rem) 22rem, 46vw', 'contact__photo') ?>
          <?php if ($i === 2): ?>
          <svg class="contact__circle" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M50 6C24 5 6 22 7 48s20 45 45 45 42-20 41-45S77 9 47 9" pathLength="1"/></svg>
          <?php endif; ?>
        </button>
        <span class="contact__no" aria-hidden="true"><span><?= e($no) ?></span><span><?= e($no) ?>A</span></span>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<section class="section location" id="localizacao" aria-labelledby="local-title">
  <div class="wrap location__grid">
    <div>
      <?php if ($showLocation): ?>
      <h2 id="local-title" data-split>Em <?= e($city) ?></h2>
      <address class="location__address">
        <?= value_or_placeholder(business_address($s), 'Morada a definir') ?>
      </address>
      <?php if ($s->get('directions_note') !== ''): ?><p><?= nl2br(e($s->get('directions_note'))) ?></p><?php endif; ?>
      <?php else: ?>
      <h2 id="local-title" data-split>Quando estamos abertos</h2>
      <?php endif; ?>
      <div class="location__actions">
        <?php if ($showLocation && $mapsUrl !== ''): ?>
        <a class="btn btn--gold" href="<?= e($mapsUrl) ?>" target="_blank" rel="noopener noreferrer">Abrir no mapa<span class="visually-hidden"> (abre num novo separador)</span></a>
        <?php elseif ($showLocation): ?>
        <p class="tbd-text">Ligação para o mapa a definir.</p>
        <?php else: ?>
        <a class="btn btn--gold" href="<?= e(url('marcar')) ?>">Marcar agora</a>
        <?php endif; ?>
        <?php if ($phone !== ''): ?>
        <a class="btn btn--line" href="tel:<?= e(preg_replace('/\s+/', '', $phone)) ?>">Ligar <?= e($phone) ?></a>
        <?php endif; ?>
      </div>
    </div>
    <div class="plate">
      <h3 class="plate__title">Horário
        <?php if (!$s->bool('hours_confirmed')): ?><span class="tag-tbd">Provisório</span><?php endif; ?>
      </h3>
      <p class="location__now"><span class="status-dot<?= $openStatus['open'] ? ' is-open' : '' ?>" aria-hidden="true"></span><?= e($openStatus['label']) ?></p>
      <table class="hours">
        <caption class="visually-hidden">Horário de funcionamento</caption>
        <tbody>
        <?php foreach ($hours as $wd => $h): ?>
          <tr<?= $wd === $todayWd ? ' class="is-today"' : '' ?>>
            <th scope="row"><?= e(PT_WEEKDAYS[$wd]) ?><?= $wd === $todayWd ? ' <span class="hours__today">hoje</span>' : '' ?></th>
            <td>
              <?php if (!$h['open']): ?>Fechado<?php else: ?>
                <?= e($h['opens']) ?>–<?= e($h['closes']) ?>
                <?php foreach ($h['breaks'] as $b): ?><span class="hours__break">pausa <?= e($b['starts_at']) ?>–<?= e($b['ends_at']) ?></span><?php endforeach; ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<section class="section faq-section" id="duvidas" aria-labelledby="duvidas-title">
  <div class="wrap faq">
    <h2 id="duvidas-title" data-split>Antes de vires</h2>
    <div class="faq__list">
      <?php foreach ($faq as [$q, $a, $placeholder]): ?>
      <details class="faq__item">
        <summary><?= e($q) ?></summary>
        <div class="faq__answer">
          <?php if (trim((string) $a) !== ''): ?><p><?= nl2br(e($a)) ?></p>
          <?php else: ?><p class="tbd-text"><?= e($placeholder) ?></p><?php endif; ?>
        </div>
      </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?= View::partial('partials/cta-band', ['title' => 'Entra na cabine. A tua hora está à espera.']) ?>
