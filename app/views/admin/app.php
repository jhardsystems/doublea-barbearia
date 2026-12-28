<?php
/**
 * @var string|null $pushKey
 * @var list<array<string,mixed>> $devices
 * @var string $reminder
 * @var int|null $reminderRun
 */
use DoubleA\Clock;
use DoubleA\Csrf;
use DoubleA\Settings;
?>
<h1>App e avisos</h1>

<section class="a-card a-app" id="instalar">
  <h2>Instalar o painel</h2>
  <p>O painel fica no ecrã principal, com ícone próprio, e abre sem a barra do navegador.</p>
  <div class="a-alert a-alert--success" data-installed hidden role="status">O painel já está instalado neste aparelho.</div>
  <button class="a-btn a-btn--primary" type="button" data-install hidden>Instalar o painel</button>
  <p data-platform="android">Se o botão não aparecer, abre o menu <strong>⋮</strong> do Chrome e escolhe <strong>Instalar app</strong> ou <strong>Adicionar ao ecrã principal</strong>.</p>
  <div data-platform="ios">
    <?= \DoubleA\View::partial('partials/ios-steps', ['painel' => true]) ?>
    <p>Depois abre o painel pelo ícone novo e liga lá os avisos (a partir do iOS 16.4).</p>
  </div>
  <p data-platform="computador">No Chrome ou no Edge, usa o ícone de instalar na barra de endereço. No telemóvel, abre esta mesma página.</p>
</section>

<?php if ($pushKey === null): ?>
<div class="a-alert a-alert--warning">Os avisos ainda não estão disponíveis neste servidor. Falta criar as tabelas novas da base de dados (ver docs/APP-E-AVISOS.md).</div>
<?php else: ?>
<section class="a-card a-app" data-push data-admin data-key="<?= e($pushKey) ?>" data-csrf="<?= e(Csrf::token()) ?>" data-text="Recebe uma notificação neste aparelho quando um cliente marca ou cancela.">
  <h2>Avisos neste aparelho</h2>
  <p data-push-status role="status">Recebe uma notificação neste aparelho quando um cliente marca ou cancela.</p>
  <div class="a-actions">
    <button class="a-btn a-btn--primary" type="button" data-push-on hidden>Ligar avisos</button>
    <button class="a-btn" type="button" data-push-test hidden>Enviar aviso de teste</button>
    <button class="a-btn a-btn--danger" type="button" data-push-off hidden>Desligar</button>
  </div>
  <p class="a-help">Os avisos mostram o nome do cliente, o serviço e a hora. Ao carregar em Sair, este aparelho deixa de os receber até voltares a entrar.</p>
</section>

<form class="a-card a-form" id="lembrete" method="post" action="<?= e(url('admin/app/lembrete')) ?>">
  <?= Csrf::field() ?>
  <h2>Lembrete ao cliente</h2>
  <p>O cliente recebe uma notificação antes da hora marcada, para não se esquecer.</p>
  <?php if ($reminder !== '0' && ($reminderRun === null || time() - $reminderRun > 2700)): ?>
  <div class="a-alert a-alert--warning">O envio automático está parado<?= $reminderRun === null ? '' : ' desde ' . e(Clock::toLocal(gmdate('Y-m-d H:i:s', $reminderRun))->format('d/m/Y H:i')) ?>: os lembretes não estão a sair. Verifica a tarefa cron na HostGator.</div>
  <?php endif; ?>
  <div class="a-field">
    <label for="reminder_min"><?= e(Settings::FIELDS['reminder_min']['label']) ?></label>
    <select id="reminder_min" name="reminder_min">
      <?php foreach (Settings::FIELDS['reminder_min']['options'] as $v => $label): ?><option value="<?= e($v) ?>"<?= $reminder === (string) $v ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <p class="a-help">Só recebe quem tem os avisos ligados no telemóvel. Quem marca já dentro deste tempo não recebe lembrete.</p>
  </div>
  <div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Guardar lembrete</button></div>
</form>

<?php if ($devices !== []): ?>
<section class="a-card">
  <h2>Aparelhos com avisos</h2>
  <ul class="a-plain a-devices">
    <?php foreach ($devices as $d): ?>
    <li>
      <span><?= e($d['device']) ?> <span class="a-muted a-small">desde <?= e(Clock::toLocal((string) $d['created_at'])->format('d/m/Y')) ?></span></span>
      <form method="post" action="<?= e(url('admin/app/aparelhos/' . (int) $d['id'] . '/apagar')) ?>">
        <?= Csrf::field() ?>
        <button class="a-btn a-btn--sm" type="submit">Remover</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php endif; ?>
