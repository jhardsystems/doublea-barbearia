<?php
/** @var \DoubleA\Settings $settings */
$s = $settings;
$controller = $s->get('controller_name');
$contact = $s->get('privacy_email') ?: $s->get('email');
?>
<section class="page-head page-head--compact">
  <div class="wrap wrap--narrow">
    <h1>Política de privacidade</h1>
    <p class="notice-draft" role="note"><strong>Rascunho.</strong> Este texto é provisório e tem de ser revisto (idealmente por um jurista) e completado com os dados reais da DoubleA antes da publicação do site.</p>
  </div>
</section>

<section class="section section--light section--tight">
  <div class="wrap wrap--narrow prose">
    <h2>Quem é responsável pelos teus dados</h2>
    <p>
      <?= value_or_placeholder($controller, 'Nome legal da entidade a definir') ?>,
      NIF <?= value_or_placeholder($s->get('controller_nif'), 'a definir') ?><?php if (show_location($s)): ?>,
      com morada em <?= value_or_placeholder(str_replace("\n", ', ', business_address($s)), 'morada a definir') ?><?php endif; ?>.
      Contacto para questões de privacidade: <?= $contact !== '' ? '<a href="mailto:' . e($contact) . '">' . e($contact) . '</a>' : value_or_placeholder('') ?>.
    </p>

    <h2>Que dados recolhemos</h2>
    <p>Quando marcas online pedimos apenas:</p>
    <ul>
      <li>nome e número de telemóvel (obrigatórios);</li>
      <li>email (opcional);</li>
      <li>uma nota para a barbearia (opcional);</li>
      <li>os serviços, o profissional, a data e a hora escolhidos.</li>
    </ul>
    <p>Não pedimos nem guardamos dados de pagamento. Para proteger o site contra abusos, registamos de forma cifrada (não reversível) o endereço IP de quem faz marcações ou tenta entrar no painel, durante no máximo 2 dias.</p>

    <h2>Para que usamos os dados e com que fundamento</h2>
    <ul>
      <li><strong>Gerir a tua marcação</strong> — preparar o serviço, contactar-te se for preciso alterar ou cancelar. Fundamento: execução do serviço que pediste (art. 6.º, n.º 1, alínea b) do RGPD).</li>
      <li><strong>Segurança do site</strong> — limitar tentativas abusivas. Fundamento: interesse legítimo (art. 6.º, n.º 1, alínea f) do RGPD).</li>
    </ul>
    <p>Não usamos os teus dados para publicidade nem os vendemos. O site não envia SMS nem emails automáticos.</p>
    <?php if (pwa_enabled()): ?>
    <p><strong>Avisos no telemóvel (opcionais).</strong> Se os ligares, guardamos o endereço técnico que o teu navegador cria para receber notificações, associado de forma cifrada (não reversível) ao telemóvel e ao primeiro nome da marcação. Servem só para confirmar as tuas marcações, lembrar-te da hora e avisar de mudanças. Fundamento: o teu consentimento (art. 6.º, n.º 1, alínea a) do RGPD), que podes retirar em "Desligar avisos" ou nas definições do aparelho. A mensagem segue cifrada pelo serviço de notificações do teu navegador (Google, Apple, Mozilla ou Microsoft).</p>
    <?php endif; ?>

    <h2>Durante quanto tempo</h2>
    <p>Os dados pessoais de cada marcação são anonimizados automaticamente <?= (int) $s->int('data_retention_months') ?> meses depois da data da marcação. <span class="tbd">Confirmar prazo e eventuais obrigações legais (ex.: faturação) antes de publicar</span></p>

    <h2>Quem tem acesso</h2>
    <p>Apenas a equipa da DoubleA com acesso ao painel de gestão. Os dados ficam guardados no servidor de alojamento do site, fornecido pela HostGator Brasil, que atua como subcontratante. <span class="tbd">Confirmar com o fornecedor a localização dos servidores e o contrato de tratamento de dados</span></p>
    <h2>Transferência para fora da União Europeia</h2>
    <p>Os servidores de alojamento poderão estar situados no Brasil. A Comissão Europeia reconheceu que o Brasil assegura um nível de proteção de dados adequado (Decisão de Execução (UE) 2026/179, de 26 de janeiro de 2026), pelo que esta transferência não exige garantias adicionais. <span class="tbd">Confirmar a localização e rever este parágrafo antes de publicar</span></p>

    <h2>Cookies</h2>
    <p>Usamos apenas um cookie de sessão, estritamente necessário para o funcionamento do formulário de marcação e do painel de gestão (proteção contra pedidos forjados). Quem gere a barbearia pode ainda escolher "Manter conectado" ao entrar no painel, o que cria um segundo cookie durante 10 dias; os clientes nunca o recebem. Não usamos cookies de estatística, publicidade ou redes sociais, por isso não precisamos do teu consentimento para cookies. As fontes e imagens são servidas pelo próprio site, sem serviços de terceiros.</p>
    <p>O teu navegador guarda também, só no teu aparelho (armazenamento local), as preferências que escolhes: o tema dia/noite, se pausaste as animações, se ligaste os avisos e se fechaste o convite para instalar a app. A app guarda ainda os ficheiros do site (aspeto e letras) para abrir mais depressa; as tuas marcações não ficam guardadas no aparelho.</p>

    <h2>Os teus direitos</h2>
    <p>Podes pedir acesso, retificação, apagamento ou limitação do tratamento dos teus dados, e opor-te ao tratamento baseado em interesse legítimo, através do contacto acima. Tens também o direito de apresentar reclamação à Comissão Nacional de Proteção de Dados (CNPD), em <a href="https://www.cnpd.pt" rel="noopener noreferrer">www.cnpd.pt</a>.</p>

    <p class="muted">Última atualização: <span class="tbd">data a definir na publicação</span></p>
  </div>
</section>
