<?php
/**
 * @var string $today
 * @var string $from
 * @var string $to
 * @var string $by
 * @var int $numDays
 * @var ?string $notice
 * @var ?int $staffId
 * @var list<array<string,mixed>> $staffList
 * @var array<string, array{0:string,1:string,2:array<string,int>}> $cards
 * @var array<string,mixed> $report
 * @var array<string,int> $total
 * @var list<array{from:string,to:string,sum:array<string,int>}> $series
 * @var array{0:string,1:string}|null $prev
 * @var int $prevBilled
 * @var string $mFrom
 * @var string $mTo
 * @var array<string,array<string,int>> $gridDays
 * @var string $gridFrom
 * @var string $gridTo
 */
use DoubleA\Accounting;
use DoubleA\Clock;

$day = static fn (string $iso) => Clock::localDayStart($iso);
$mon = static fn (string $iso, bool $short = true): string => $short ? mb_substr(PT_MONTHS[(int) substr($iso, 5, 2)], 0, 3) : PT_MONTHS[(int) substr($iso, 5, 2)];
$num = static fn (string $iso): int => (int) substr($iso, 8, 2);
/** "1 a 28 de dezembro de 2026", "dezembro de 2026", "2026", "segunda-feira, 28 de dezembro de 2026" */
$span = static function (string $a, string $b) use ($day, $mon, $num): string {
    if ($a === $b) {
        return pt_long_date($day($a));
    }
    if ([$a, $b] === Accounting::year($a)) {
        return 'ano de ' . substr($a, 0, 4);
    }
    if ([$a, $b] === Accounting::month($a)) {
        return $mon($a, false) . ' de ' . substr($a, 0, 4);
    }
    $sameYear = substr($a, 0, 4) === substr($b, 0, 4);
    $sameMonth = substr($a, 0, 7) === substr($b, 0, 7);
    return $num($a) . ($sameMonth ? '' : ' de ' . $mon($a, false) . ($sameYear ? '' : ' de ' . substr($a, 0, 4))) . ' a ' . $num($b) . ' de ' . $mon($b, false) . ' de ' . substr($b, 0, 4);
};
/** o espaço do valor não pode partir a linha */
$eur = static fn (int $cents): string => str_replace(' ', "\u{00A0}", money($cents));
$count = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
$clients = static fn (int $n): string => $count($n, 'cliente', 'clientes');
$link = static fn (string $a, string $b, array $extra = []): string => url('admin/contabilidade', array_filter(['de' => $a, 'ate' => $b, 'profissional' => (string) $staffId] + $extra, static fn ($v) => $v !== '')) . '#contas';
$month = static fn (string $iso): string => url('admin/contabilidade', array_filter(['de' => $from, 'ate' => $to, 'profissional' => (string) $staffId, 'por' => $by, 'mes' => substr($iso, 0, 7)], static fn ($v) => $v !== '')) . '#calendario';
$is = static fn (string $a, string $b): bool => $a === $from && $b === $to;

$lastMonth = Accounting::month(Accounting::shift(Accounting::month($today)[0], -1));
$lastYear = Accounting::year(Accounting::shift(Accounting::year($today)[0], -1));
$more = [
    'Ontem' => [Accounting::shift($today, -1), Accounting::shift($today, -1)],
    'Últimos 7 dias' => [Accounting::shift($today, -6), $today],
    'Últimos 30 dias' => [Accounting::shift($today, -29), $today],
    'Mês passado' => $lastMonth,
    'Ano passado' => $lastYear,
];
$hasNext = $total['next_clients'] > 0;
$oneYear = substr($from, 0, 4) === substr($to, 0, 4);
$bucket = static function (array $s) use ($oneYear, $by, $day, $mon, $num): string {
    return match ($by) {
        'mes' => ucfirst($mon($s['from'], false)) . ($oneYear ? '' : ' ' . substr($s['from'], 0, 4)),
        'semana' => $num($s['from']) . ' ' . $mon($s['from']) . ($s['from'] === $s['to'] ? '' : ' a ' . $num($s['to']) . ' ' . $mon($s['to'])),
        default => ucfirst(pt_short_date($day($s['from']))),
    };
};
?>
<div class="a-page-head">
  <h1>Contabilidade</h1>
  <?php if (count($staffList) > 1): ?>
  <p class="a-muted"><?= $staffId === null ? 'Toda a barbearia' : e((string) (array_column($staffList, 'name', 'id')[$staffId] ?? '')) ?></p>
  <?php endif; ?>
</div>
<?php if ($notice !== null): ?><div class="a-alert a-alert--warning" role="status"><?= e($notice) ?></div><?php endif; ?>

<div class="ac-cards" role="group" aria-label="Resumo de hoje, da semana, do mês e do ano">
  <?php foreach ($cards as $label => [$cf, $ct, $s]): ?>
  <a class="ac-card<?= $is($cf, $ct) ? ' is-active' : '' ?>" href="<?= e($link($cf, $ct)) ?>"<?= $is($cf, $ct) ? ' aria-current="true"' : '' ?>>
    <span class="ac-card__label"><?= e($label) ?></span>
    <strong class="ac-card__value"><?= e($eur($s['billed'])) ?></strong>
    <span class="ac-card__note"><?= e($clients($s['clients'])) ?></span>
    <?php if ($s['next'] > 0): ?><span class="ac-card__note">+ <?= e($eur($s['next'])) ?> por atender</span><?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="ac-top">
<section class="a-card ac-cal" aria-labelledby="ac-cal-title" data-ac-cal data-url="<?= e($link('INICIO', 'FIM')) ?>">
  <div class="ac-cal__head">
    <a class="a-btn a-btn--sm" data-ac-month href="<?= e($month(Accounting::shift($mFrom, -1))) ?>" aria-label="Mês anterior">‹</a>
    <h2 id="ac-cal-title"><span id="calendario"></span><?= e(ucfirst($mon($mFrom, false)) . ' ' . substr($mFrom, 0, 4)) ?></h2>
    <a class="a-btn a-btn--sm" data-ac-month href="<?= e($month(Accounting::shift($mTo, 1))) ?>" aria-label="Mês seguinte">›</a>
  </div>
  <p class="a-small a-muted ac-cal__hint" data-ac-hint aria-live="polite">Toca num dia para ver as contas desse dia.</p>
  <div class="ac-grid">
    <?php foreach (PT_WEEKDAYS_SHORT as $wd): ?><span class="ac-wd" aria-hidden="true"><?= e($wd) ?></span><?php endforeach; ?>
    <?php for ($w = $gridFrom; $w <= $gridTo; $w = Accounting::shift($w, 7)):
        $we = Accounting::shift($w, 6);
        for ($d = $w; $d <= $we; $d = Accounting::shift($d, 1)):
            $s = $gridDays[$d] ?? Accounting::EMPTY;
            $value = $s['billed'] > 0 || $s['clients'] > 0 ? $s['billed'] : $s['next'];
            $people = $s['clients'] + $s['next_clients'];
            $cls = ($d < $mFrom || $d > $mTo ? ' is-out' : '') . ($d === $today ? ' is-today' : '') . ($d >= $from && $d <= $to ? ' is-in' : '') . ($s['clients'] === 0 && $people > 0 ? ' is-next' : '');
            $aria = pt_long_date($day($d)) . ': ' . ($people === 0 ? 'sem marcações' : ($s['clients'] > 0 ? $eur($s['billed']) . ' faturados, ' . $clients($s['clients']) : '') . ($s['clients'] > 0 && $s['next_clients'] > 0 ? '; ' : '') . ($s['next_clients'] > 0 ? $eur($s['next']) . ' por atender, ' . $clients($s['next_clients']) : ''));
    ?><a class="ac-day<?= e($cls) ?>" href="<?= e($link($d, $d)) ?>" data-day="<?= e($d) ?>" aria-label="<?= e($aria) ?>"<?= $d === $today ? ' aria-current="date"' : '' ?>>
      <span class="ac-day__n"><?= $num($d) ?></span>
      <?php if ($people > 0): ?><span class="ac-day__v"><?= e($eur($value)) ?></span><span class="ac-day__c"><?= (int) $people ?><span class="ac-day__w"> <?= $people === 1 ? 'cliente' : 'clientes' ?></span></span><?php endif; ?>
    </a><?php endfor;
        $ws = Accounting::sum($gridDays, $w, $we); ?>
    <a class="ac-week<?= $is($w, $we) ? ' is-active' : '' ?>" href="<?= e($link($w, $we)) ?>">
      <span>Semana <?= $num($w) ?> a <?= $num($we) ?></span>
      <span><strong><?= e($eur($ws['billed'])) ?></strong>, <?= e($clients($ws['clients'])) ?></span>
    </a>
    <?php endfor; ?>
  </div>
  <?php $ms = Accounting::sum($gridDays, $mFrom, $mTo); ?>
  <a class="ac-week ac-week--month<?= $is($mFrom, $mTo) ? ' is-active' : '' ?>" href="<?= e($link($mFrom, $mTo)) ?>">
    <span>Mês inteiro</span>
    <span><strong><?= e($eur($ms['billed'])) ?></strong>, <?= e($clients($ms['clients'])) ?></span>
  </a>
  <p class="a-small a-muted ac-cal__key">Valor a cheio: já faturado. <span class="ac-key-next">Valor sublinhado</span>: marcado, por atender.</p>
</section>

<div class="ac-side">
  <form class="a-card ac-form" method="get" action="<?= e(url('admin/contabilidade')) ?>">
    <h2>Entre datas</h2>
    <div class="ac-form__dates">
      <div class="a-field"><label for="de">De</label><input id="de" type="date" name="de" value="<?= e($from) ?>" min="2000-01-01" max="2100-12-31" required></div>
      <div class="a-field"><label for="ate">Até</label><input id="ate" type="date" name="ate" value="<?= e($to) ?>" min="2000-01-01" max="2100-12-31" required></div>
    </div>
    <?php if (count($staffList) > 1): ?>
    <div class="a-field">
      <label for="profissional">Profissional</label>
      <select id="profissional" name="profissional">
        <option value="">Todos</option>
        <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $staffId === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <button class="a-btn a-btn--primary" type="submit">Ver contas</button>
    <div class="a-quick" role="group" aria-label="Outros períodos">
      <?php foreach ($more as $label => [$qf, $qt]): ?>
      <a class="a-chip<?= $is($qf, $qt) ? ' is-active' : '' ?>" href="<?= e($link($qf, $qt)) ?>"<?= $is($qf, $qt) ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </form>
  <section class="a-card ac-result" id="contas" aria-labelledby="ac-result-title">
  <h2 id="ac-result-title" class="ac-title"><?= e(ucfirst($span($from, $to))) ?></h2>
  <dl class="ac-kpis">
    <div class="ac-kpi ac-kpi--main">
      <dt>Faturado</dt>
      <dd><?= e($eur($total['billed'])) ?></dd>
      <?php if ($prev !== null && $prevBilled > 0): $diff = $total['billed'] - $prevBilled; $pct = (int) round(abs($diff) / $prevBilled * 100); ?>
      <dd class="ac-kpi__note"><?= $diff === 0 ? 'Igual a' : ($diff > 0 ? '▲ Mais ' : '▼ Menos ') . e($eur(abs($diff))) . ($pct <= 200 ? ' (' . $pct . '%)' : '') . ' do que em' ?> <?= e($span($prev[0], $prev[1])) ?></dd>
      <?php endif; ?>
    </div>
    <div class="ac-kpi"><dt>Clientes atendidos</dt><dd><?= (int) $total['clients'] ?></dd></div>
    <div class="ac-kpi"><dt>Serviços feitos</dt><dd><?= (int) $total['services'] ?></dd></div>
    <div class="ac-kpi"><dt>Média por cliente</dt><dd><?= $total['clients'] > 0 ? e($eur((int) round($total['billed'] / $total['clients']))) : '0 €' ?></dd></div>
    <?php if ($hasNext): ?>
    <div class="ac-kpi"><dt>Por atender</dt><dd><?= e($eur($total['next'])) ?></dd><dd class="ac-kpi__note"><?= e($clients($total['next_clients'])) ?>. No fim, se todos vierem: <?= e($eur($total['billed'] + $total['next'])) ?></dd></div>
    <?php endif; ?>
  </dl>
  <?php if ($total['unconfirmed'] > 0): ?>
  <div class="a-alert a-alert--warning"><?= e($count($total['unconfirmed'], 'marcação ficou', 'marcações ficaram')) ?> por confirmar e não <?= $total['unconfirmed'] === 1 ? 'conta' : 'contam' ?> nestes valores. <a href="<?= e(url('admin', ['de' => $from, 'ate' => $to, 'estado' => 'pending'])) ?>">Ver na agenda</a></div>
  <?php endif; ?>
  </section>
</div>
</div>

<section class="ac-detail" aria-label="Contas em detalhe">
  <?php if ($total['clients'] + $total['next_clients'] === 0): ?>
  <div class="a-empty"><p><strong>Sem clientes neste período.</strong></p><p class="a-muted">Escolhe outros dias no calendário.</p></div>
  <?php else: ?>

  <?php if ($numDays > 1): ?>
  <div class="a-card">
    <div class="ac-chart__head">
      <h3>Evolução</h3>
      <div class="a-quick" role="group" aria-label="Agrupar por">
        <?php foreach (['dia' => 'Por dia', 'semana' => 'Por semana', 'mes' => 'Por mês'] as $k => $label): if ($k === 'dia' && $numDays > Accounting::MAX_DAILY) { continue; } ?>
        <a class="a-chip<?= $by === $k ? ' is-active' : '' ?>" href="<?= e($link($from, $to, ['por' => $k])) ?>"<?= $by === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if (count($series) > 1):
        $max = max(array_map(static fn ($s) => $s['sum']['billed'] + $s['sum']['next'], $series));
        // topo redondo, logo acima do maior valor
        $pow = 100;
        while ($pow * 10 < $max) { $pow *= 10; }
        $topValue = $pow * 10;
        foreach ([1, 1.5, 2, 3, 4, 5, 6, 8] as $m) { if ($pow * $m >= $max) { $topValue = $pow * $m; break; } }
        $n = count($series);
        $slot = 100 / $n;
        $bar = min($slot * 0.72, 6);
        $every = max(1, (int) ceil($n / 7));
        $pc = static fn (float $v): string => number_format($v, 3, '.', '') . '%';
    ?>
    <?php if ($hasNext): ?><p class="ac-legend a-small"><span><svg width="12" height="12" aria-hidden="true"><rect class="ac-bar" width="12" height="12" rx="2"/></svg> Faturado</span> <span><svg width="12" height="12" aria-hidden="true"><rect class="ac-bar ac-bar--next" x="1" y="1" width="10" height="10" rx="2"/></svg> Por atender</span></p><?php endif; ?>
    <div class="ac-chart" data-ac-chart>
      <svg class="ac-chart__y" aria-hidden="true"><?php foreach ([0, 0.5, 1] as $g): ?><text x="100%" dx="-8" y="<?= $pc(90 - $g * 82) ?>" dy="4" text-anchor="end"><?= e($eur((int) ($topValue * $g))) ?></text><?php endforeach; ?></svg>
      <svg class="ac-chart__plot" role="img" aria-label="Gráfico do faturado, com os mesmos valores da tabela abaixo">
        <?php foreach ([0, 0.5, 1] as $g): ?><line class="ac-line" x1="0" x2="100%" y1="<?= $pc(90 - $g * 82) ?>" y2="<?= $pc(90 - $g * 82) ?>"/><?php endforeach; ?>
        <?php foreach ($series as $i => $s):
            $hb = $s['sum']['billed'] / $topValue * 82;
            $hn = $s['sum']['next'] / $topValue * 82;
            $x = $slot * $i + ($slot - $bar) / 2;
            $tip = $bucket($s) . ': ' . $eur($s['sum']['billed']) . ' faturados, ' . $clients($s['sum']['clients']) . ($s['sum']['next_clients'] > 0 ? '. Por atender: ' . $eur($s['sum']['next']) . ', ' . $clients($s['sum']['next_clients']) : '');
        ?>
        <g class="ac-slot">
          <rect class="ac-hit" x="<?= $pc($slot * $i) ?>" y="0" width="<?= $pc($slot) ?>" height="100%" data-tip="<?= e($tip) ?>"/>
          <?php if ($hb > 0): ?><rect class="ac-bar" x="<?= $pc($x) ?>" y="<?= $pc(90 - $hb) ?>" width="<?= $pc($bar) ?>" height="<?= $pc($hb) ?>" rx="2"/><?php endif; ?>
          <?php if ($hn > 0): ?><rect class="ac-bar ac-bar--next" x="<?= $pc($x) ?>" y="<?= $pc(90 - $hb - $hn) ?>" width="<?= $pc($bar) ?>" height="<?= $pc(max(0.5, $hn - ($hb > 0 ? 1 : 0))) ?>" rx="2"/><?php endif; ?>
          <?php if ($i % $every === 0): ?><text x="<?= $pc($slot * ($i + 0.5)) ?>" y="98%" text-anchor="middle"><?= e(match ($by) { 'mes' => $mon($s['from']), 'semana' => $num($s['from']) . '/' . (int) substr($s['from'], 5, 2), default => (string) $num($s['from']) }) ?></text><?php endif; ?>
        </g>
        <?php endforeach; ?>
      </svg>
      <div class="ac-tip" data-ac-tip hidden></div>
    </div>
    <?php endif; ?>
    <div class="a-table-wrap">
      <table class="a-table ac-table ac-table--time">
        <caption class="visually-hidden">Contas <?= ['dia' => 'por dia', 'semana' => 'por semana', 'mes' => 'por mês'][$by] ?></caption>
        <thead><tr><th scope="col"><?= ['dia' => 'Dia', 'semana' => 'Semana', 'mes' => 'Mês'][$by] ?></th><th scope="col">Clientes</th><th scope="col">Serviços</th><th scope="col">Faturado</th><?php if ($hasNext): ?><th scope="col">Por atender</th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($series as $s): if ($s['sum']['clients'] + $s['sum']['next_clients'] === 0) { continue; } ?>
          <tr><th scope="row"><a href="<?= e($link($s['from'], $s['to'])) ?>"><?= e($bucket($s)) ?></a></th><td><?= (int) $s['sum']['clients'] ?></td><td><?= (int) $s['sum']['services'] ?></td><td><strong><?= e($eur($s['sum']['billed'])) ?></strong></td><?php if ($hasNext): ?><td><?= $s['sum']['next'] > 0 ? e($eur($s['sum']['next'])) : '' ?></td><?php endif; ?></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row">Total</th><td><?= (int) $total['clients'] ?></td><td><?= (int) $total['services'] ?></td><td><?= e($eur($total['billed'])) ?></td><?php if ($hasNext): ?><td><?= e($eur($total['next'])) ?></td><?php endif; ?></tr></tfoot>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php
  $lists = [['Por serviço', 'Serviço', 'Vezes', $report['services']]];
  if (count($staffList) > 1 && $staffId === null) {
      $lists[] = ['Por profissional', 'Profissional', 'Clientes', $report['staff']];
  }
  ?>
  <div class="<?= count($lists) > 1 ? 'a-grid-2' : '' ?>">
    <?php foreach ($lists as [$h, $c1, $c2, $rows]): if ($rows === []) { continue; } ?>
    <div class="a-card">
      <h3><?= e($h) ?></h3>
      <table class="a-table ac-table">
        <thead><tr><th scope="col"><?= e($c1) ?></th><th scope="col"><?= e($c2) ?></th><th scope="col">Faturado</th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?><tr><th scope="row"><?= e($r['name']) ?></th><td><?= (int) $r['count'] ?></td><td><strong><?= e($eur((int) $r['billed'])) ?></strong></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<div class="a-card">
  <h2>Como são feitas as contas</h2>
  <ul class="ac-notes">
    <li>Uma marcação conta como faturada quando a marcas como concluída ou quando a hora dela já passou.</li>
    <li>Se o cliente faltar, cancela a marcação para o valor sair das contas.</li>
    <li>Cada marcação conta como um cliente. Quem vem duas vezes conta duas.</li>
    <li>O valor é o preço dos serviços no momento da marcação. Atendimentos sem marcação só contam se os juntares no calendário.</li>
  </ul>
</div>
<script src="<?= e(asset('js/accounting.js')) ?>" defer></script>
