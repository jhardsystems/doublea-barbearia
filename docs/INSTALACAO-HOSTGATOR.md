# Instalação futura na HostGator

> **Não executar ainda.** Este guia é para quando os dados reais da DoubleA estiverem
> preenchidos e o projeto tiver sido revisto.

## 1. Compatibilidade verificada

Fontes oficiais consultadas (novembro de 2026):

- **Node.js não é suportado** em alojamento partilhado nem de revenda; só em VPS ou servidor dedicado.
  Fontes: [HostGator — node.js](https://help.hostgator.com/help/article/node-js),
  [Compatible Technologies](https://www.hostgator.com/help/article/hg-compatible-technologies).
- **PHP**: os servidores partilhados recentes usam **PHP 8.2 por omissão**, com seletor de versão no cPanel.
  Fonte: [What Version of PHP Are You Using?](https://www.hostgator.com/help/article/what-version-of-php-are-you-using).
- **MySQL**: **MySQL 8.0** em AlmaLinux 9 e 5.7 em CentOS 7, com phpMyAdmin.
  Fonte: [Software and Program Versions](https://www.hostgator.com/help/article/what-software-and-program-versions-does-hostgator-offer).
- **Tarefas cron**: incluídas nos planos partilhados. O comando usa o binário da versão de PHP, por exemplo
  `/opt/cpanel/ea-php82/root/usr/bin/php`.
  Fonte: [What Do I Put for the Cron Job Command?](https://www.hostgator.com/help/article/what-do-i-put-for-the-cron-job-command).

### O teu plano: **Plano M da HostGator Brasil** (alojamento partilhado com cPanel)

Verificado na documentação oficial da HostGator Brasil:

| Ponto | Plano M | Impacto no site DoubleA |
|---|---|---|
| Node.js | Não disponível no alojamento partilhado (só em VPS/dedicado) — [compatibilidades](https://suporte.hostgator.com.br/hc/pt-br/articles/30811116692115-Quais-s%C3%A3o-as-compatibilidades-da-HostGator) | Nenhum: o site é PHP. |
| PHP | Versões 7.4 a 8.3 disponíveis — [caminhos do cron](https://suporte.hostgator.com.br/hc/pt-br/articles/30812660878867-Quais-s%C3%A3o-os-caminhos-para-a-execu%C3%A7%C3%A3o-de-comandos-em-um-Cron-Job) | Escolher **8.3** (ou 8.2) no cPanel. O site exige ≥ 8.1. |
| MySQL | Bases ilimitadas, **25 ligações simultâneas**; versão 5.7 ou 8.0 conforme o servidor — [Plano M](https://suporte.hostgator.com.br/hc/pt-br/articles/30808550507027-Plano-M-Recursos-e-funcionalidades) | Compatível com ambas. 25 ligações chegam com folga (cada pedido usa 1 ligação durante milissegundos). |
| Cron | Incluído; intervalo mínimo de 15 minutos | A manutenção corre 1×/dia. |
| SSH | Incluído, mas **ativado a pedido ao suporte** — [como habilitar](https://suporte.hostgator.com.br/hc/pt-br/articles/30814927583379-Como-habilitar-o-acesso-SSH-no-plano-de-hospedagem) | Opcional: tudo se instala também pelo Gestor de Ficheiros + phpMyAdmin (passos 5 e 6). |
| Localização dos servidores | Brasil (Oracle Cloud, São Paulo), segundo as páginas mais recentes — [infraestrutura](https://www.hostgator.com.br/blog/hostgator-na-oracle-cloud-brasil/); confirmar com o suporte | Ver nota de privacidade abaixo. Latência maior para visitantes em Portugal (~200 ms por pedido); o site é leve (≈ 210 KB na página inicial), por isso o efeito é pequeno. |

**Nota de privacidade (RGPD):** com o servidor no Brasil, os dados das marcações são transferidos
para fora da UE. A Comissão Europeia adotou em **26/01/2026 uma decisão de adequação para o Brasil**
(Decisão de Execução (UE) 2026/179), pelo que a transferência é permitida sem garantias adicionais —
mas tem de ser **mencionada na política de privacidade** (já previsto no rascunho) e convém
confirmar com o suporte onde ficam os servidores da conta. Se preferires manter os dados na UE,
a alternativa é um alojamento PHP/MySQL com servidores europeus; o site funciona igual.

**Decisão:** por isso o site é **PHP 8.2+ e MySQL, sem processos persistentes, sem Node.js em produção
e sem dependências do Composer**. Funciona num plano **partilhado Linux com cPanel** (Hatchling, Baby
ou Business). O Node.js só é usado no computador de desenvolvimento, para testes e para otimizar
imagens. A pasta `node_modules/` nunca vai para o servidor.

> Confirmar no momento da compra: plano **Linux** (não Windows), cPanel, PHP ≥ 8.1 e MySQL ≥ 5.7 ou
> MariaDB ≥ 10.4. Acesso SSH/Terminal ajuda, mas não é obrigatório (ver passo 6).

## 2. Requisitos do alojamento

| Requisito | Mínimo | Recomendado |
|---|---|---|
| PHP | 8.1 | 8.2 ou 8.3 |
| Extensões PHP | `pdo_mysql`, `mbstring`, `openssl`, `session`, `json` (incluídas por omissão no cPanel) | — |
| Base de dados | MySQL 5.7 / MariaDB 10.4 | MySQL 8.0 |
| Servidor web | Apache com `mod_rewrite` (padrão na HostGator) | + `mod_headers`, `mod_deflate` |
| Cron | 1 tarefa diária | — |
| HTTPS | Obrigatório antes de abrir ao público | — |

## 3. Estrutura no servidor

```
/home/UTILIZADOR/
├── doublea/                ← aplicação (NÃO pública)
│   ├── app/
│   ├── bin/
│   ├── database/
│   ├── storage/            ← logs e sessões (permissões 750)
│   └── .env                ← segredos (permissões 600)
└── public_html/            ← conteúdo de public/ do projeto
    ├── index.php
    ├── .htaccess
    ├── app-path.php        ← criar: <?php return '/home/UTILIZADOR/doublea';
    ├── assets/  favicon.svg  robots.txt
```

Na HostGator Brasil a pasta pessoal pode ser `/home1/UTILIZADOR`, `/home2/UTILIZADOR`, etc. Confirmar o
caminho exato no cPanel (coluna lateral "Diretório inicial") e usá-lo no `app-path.php` e no cron.

**Não enviar:** `node_modules/`, `tools/`, `tests/`, `design-src/`, `storage/*.sqlite`,
`storage/DEV-ADMIN.txt`, `.env` local, `package*.json`, `.claude/`.

## 4. Variáveis de ambiente (`/home/UTILIZADOR/doublea/.env`)

Copiar `.env.example` e preencher:

| Variável | Valor em produção |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` (nunca `true`, porque mostraria detalhes internos) |
| `APP_URL` | `https://www.DOMINIO.pt` (sem barra final) |
| `APP_BASE_PATH` | vazio (ou `/subpasta` se o site não ficar na raiz) |
| `APP_KEY` | 64 caracteres aleatórios: `php -r "echo bin2hex(random_bytes(32));"` |
| `DB_DRIVER` | `mysql` |
| `DB_HOST` / `DB_PORT` | `localhost` / `3306` |
| `DB_NAME` / `DB_USER` / `DB_PASS` | criados no passo 5 (no cPanel levam o prefixo da conta, ex.: `conta_doublea`) |
| `SESSION_SECURE` | `true` (depois de ativar o HTTPS) |
| `SESSION_SAVE_PATH` | `storage/sessions` |
| `TRUST_PROXY` | `false` (só `true` se usar Cloudflare ou outro proxy) |
| `RATE_LIMIT_BOOKINGS_PER_IP_HOUR` | `8` |

Permissões: `chmod 600 .env`, `chmod 750 storage storage/logs storage/sessions`.

## 5. Base de dados (cPanel → MySQL® Databases)

1. Criar a base de dados (ex.: `conta_doublea`).
2. Criar **dois utilizadores** com palavras-passe fortes:
   - `conta_dbadmin`: **ALL PRIVILEGES**, usado **apenas** na instalação e em migrações futuras;
   - `conta_dbapp`: apenas **SELECT, INSERT, UPDATE, DELETE**. É este que vai para o `.env`
     (princípio do menor privilégio: a aplicação não consegue apagar nem alterar tabelas).
3. Criar as tabelas, por um dos caminhos:
   - **phpMyAdmin**: selecionar a base → *Importar* → `database/schema.mysql.sql`;
   - **Terminal/SSH**: pôr temporariamente as credenciais de `conta_dbadmin` no `.env`, correr
     `php bin/install.php`, e depois repor `conta_dbapp`.
4. Os dados demonstrativos (`--demo`) **não** devem ser usados em produção. Configurar serviços,
   profissionais e horário no painel.

## 6. Criar o primeiro administrador

- **Com Terminal/SSH** (no Plano M o SSH é ativado a pedido ao suporte):
  `cd ~/doublea && /opt/cpanel/ea-php83/root/usr/bin/php bin/create-admin.php email@dominio.pt "Nome"`
  (a palavra-passe é pedida e não fica no histórico).
- **Sem terminal:** gerar o hash localmente
  (`php -r "echo password_hash('FRASE-LONGA', PASSWORD_DEFAULT);"`) e inserir pelo phpMyAdmin:
  `INSERT INTO admins (email,name,password_hash,is_active,created_at,updated_at) VALUES ('email@dominio.pt','Nome','HASH',1,UTC_TIMESTAMP(),UTC_TIMESTAMP());`
  (email sempre em minúsculas). Se as tabelas foram criadas pelo phpMyAdmin, abrir logo
  **Painel → Horário** e guardar o horário de funcionamento.

Palavra-passe com pelo menos 12 caracteres. Uma frase de várias palavras é o mais prático.

## 7. HTTPS, domínio e PHP

1. cPanel → *SSL/TLS Status*: ativar o certificado para o domínio (confirmar a oferta do plano).
2. Em `public_html/.htaccess`, descomentar as duas linhas de "Forçar HTTPS".
3. cPanel → seletor de versão do PHP (*MultiPHP Manager*): escolher PHP 8.3 (ou 8.2) para o domínio.
4. Em `public/robots.txt`, substituir `DOMINIO` e descomentar a linha `Sitemap:`.

## 8. Tarefa cron diária (cPanel → Cron Jobs)

Uma vez por dia (ex.: 04:00):

```
/opt/cpanel/ea-php83/root/usr/bin/php /home/UTILIZADOR/doublea/bin/maintenance.php >/dev/null 2>&1
```

Anonimiza os dados pessoais de marcações antigas (prazo nas Definições → Privacidade) e limpa os
registos de tentativas. Ajustar `ea-php83` à versão escolhida (Plano M: 7.4 a 8.3; usar 8.2 ou 8.3).

De 15 em 15 minutos (`*/15 * * * *`, o mínimo permitido), para os lembretes ao cliente:

```
/opt/cpanel/ea-php83/root/usr/bin/php /home/UTILIZADOR/doublea/bin/reminders.php >/dev/null 2>&1
```

## 9. Verificação depois de instalar

- [ ] `https://DOMINIO/` abre sem avisos de certificado; `http://` redireciona para `https://`.
- [ ] `https://DOMINIO/.env`, `/app/`, `/storage/` e `/app-path.php` devolvem erro (403/404).
- [ ] `/admin` pede login; o login funciona; 5 tentativas erradas bloqueiam durante 15 minutos.
- [ ] Fazer uma marcação de teste no telemóvel, vê-la na agenda, cancelá-la e confirmar que o
      horário volta a ficar livre.
- [ ] `php bin/check-overlaps.php` devolve "nenhuma sobreposição".
- [ ] Rever `storage/logs/` (não deve haver erros).
- [ ] Desligar o aviso "versão de demonstração" (Definições → Dados do negócio).

## 10. Cópias de segurança e recuperação

- **Base de dados (o essencial):** cPanel → *Backup* → "Download a MySQL Database Backup",
  **diariamente ou semanalmente**, guardando as cópias fora do servidor (ex.: armazenamento da
  empresa com acesso restrito, porque contêm dados pessoais). Em alternativa, com cron:
  `mysqldump --single-transaction -u conta_dbadmin -p'...' conta_doublea | gzip > ~/backups/doublea-$(date +\%F).sql.gz`
  (guardar a palavra-passe num `~/.my.cnf` com permissões 600, e não no comando, e apagar cópias antigas).
- **Ficheiros:** `.env`, `public_html/assets/img/` (se forem trocadas as fotografias) e o código.
- **Recuperar:** phpMyAdmin → *Importar* o `.sql` numa base vazia → confirmar o `.env` → testar o login
  e uma marcação. Testar a recuperação pelo menos uma vez antes de abrir o site.
- O backup automático da HostGator (se incluído no plano) não substitui cópias próprias.

## 11. Atualizar o site no futuro

1. Fazer uma cópia de segurança (passo 10).
2. Enviar os ficheiros alterados (nunca apagar `.env` nem `storage/`).
3. Se houver alterações ao esquema, aplicá-las com o utilizador `conta_dbadmin`.
