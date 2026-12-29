# App instalável e avisos no telemóvel

Duas apps no mesmo domínio, sem loja de aplicações e sem serviços pagos:

| | Cliente | Barbeiro |
|---|---|---|
| Instala em | `/app` | `/admin/app` |
| Abre | o site | o painel (`/admin`) |
| Recebe aviso quando | marca (confirmação); a hora está a chegar (lembrete); a barbearia muda a hora ou o profissional, confirma, cancela ou faz um encaixe | um cliente marca ou cancela |

## Regras
- Ao abrir o site (Início, Serviços e Consultar) aparece o convite para instalar. O navegador não deixa instalar sem um toque da pessoa. Fechado, volta passados 3 dias; não aparece dentro da app. No painel, o convite aparece sempre na página "App e avisos", até estar instalado.
- Ao confirmar a primeira marcação, o telemóvel pede autorização para as notificações e a confirmação chega logo a seguir. No iPhone, só dentro da app instalada.
- Lembrete: o tempo escolhe-se em "App e avisos" (30 min a 1 dia antes, ou desligado; por omissão 1 hora). `bin/reminders.php` corre por cron de 15 em 15 minutos, por isso, com horários fora dos quartos de hora, pode variar até 8 minutos. Sai uma vez por marcação; se a hora mudar, volta a sair. Pendentes e canceladas não recebem, nem quem marca já dentro do prazo. O painel avisa se o envio automático parar.
- O cliente liga também os avisos no fim da marcação, na página da marcação ou em "Consultar marcação". Ficam ligados ao telemóvel + primeiro nome, por isso valem também para as marcações seguintes.
- No calendário do painel, depois de mudar uma marcação, aparece se o cliente vai receber o aviso ou se é preciso falar com ele.
- "Concluída" antes da hora continua a ser "Confirmada" para o cliente: não gera aviso repetido.
- "Sair" no painel desliga os avisos desse aparelho e o "Manter conectado" (10 dias). A sessão expirar não desliga os avisos.
- iPhone: instala-se pelo Safari. No Chrome e no Instagram, "Baixar a app" abre o site no Safari com os passos à vista (`x-safari-https://`, iOS 17 ou superior).
- iPhone: só funciona na app adicionada ao ecrã principal, iOS 16.4 ou superior.
- O barbeiro deve instalar só o painel no telemóvel dele. Se instalar também a app do cliente, o Chrome pode não oferecer a instalação da segunda.

## Instalar no servidor
1. PHP com `openssl` e `curl` (normais no cPanel) e HTTPS ativo.
2. `APP_URL` com `https://` e `APP_KEY` preenchida no `.env`. Mudar a `APP_KEY` desliga os avisos dos clientes.
3. As tabelas `push_subscriptions`, `push_keys` e `booking_reminders` são criadas sozinhas na primeira utilização. Se o utilizador da base não puder criar tabelas, importar `database/schema.mysql.sql` no phpMyAdmin (não apaga nada).
4. `app/` vai para a pasta da aplicação (inclui `app/pwa/`); `assets/js`, `assets/css` e `assets/icons` vão para a pasta pública. O `.htaccess` não muda.
5. Entrar em `/admin/app`, ligar os avisos e usar "Enviar aviso de teste".

Não apagar a tabela `push_keys`: com chaves novas, todos os aparelhos têm de voltar a ligar os avisos.

## Desligar tudo
`PWA_ENABLED=false` no `.env`. A demonstração do GitHub Pages usa esta opção.

## Código
`app/src/WebPush.php` (cifra e assinatura), `app/src/Notifier.php` (quem recebe e o texto), `app/pwa/sw.js`, `public/assets/js/pwa.js`, `tools/build-icons.mjs` (`npm run icons`).
