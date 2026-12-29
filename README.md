# DoubleA — site e marcações online

Site da barbearia DoubleA (Braga) com marcação online sem conta de cliente e painel de gestão.
**Estado: pronto para revisão, ainda não publicado.** Os dados do negócio são provisórios
(ver [docs/DADOS-PROVISORIOS.md](docs/DADOS-PROVISORIOS.md)).

## Tecnologias e porquê

| Camada | Escolha | Motivo |
|---|---|---|
| Servidor | **PHP 8.2** (compatível com 8.1–8.4), sem framework nem Composer | A HostGator partilhada não suporta Node.js e oferece PHP 8.2 por omissão. Copiar ficheiros e configurar o `.env` chega para instalar. |
| Base de dados | **MySQL 8 / MariaDB** em produção (PDO, consultas parametrizadas); SQLite só local | Incluída nos planos partilhados. |
| Interface | HTML gerado no servidor + **CSS e JavaScript sem bibliotecas** | Rápido no telemóvel; o assistente de marcação tem cerca de 30 KB de JS. |
| Fontes | Big Shoulders + Atkinson Hyperlegible Next (OFL), alojadas no próprio site | Sem pedidos a terceiros (RGPD) e sem aviso de cookies. |
| Imagens | AVIF/WebP/JPEG em 4 tamanhos (gerados com `sharp`) | Peso baixo com boa qualidade. |
| Dev | Node.js 20+ apenas para: PHP em WebAssembly (`@php-wasm/node`), testes e imagens | Permite correr e testar sem instalar PHP nem MySQL. |

Direção artística: [docs/DIRECAO-ARTISTICA.md](docs/DIRECAO-ARTISTICA.md).

## Estrutura

```
app/            código PHP (fora da pasta pública)
  src/          Availability, BookingService, Auth, Csrf, Session, Settings, Database, Controllers
  views/        páginas públicas, painel e partes comuns
bin/            install.php, create-admin.php, maintenance.php e reminders.php (cron), check-overlaps.php
database/       schema.mysql.sql (produção), schema.sqlite.sql (local)
public/         index.php, .htaccess, assets/ — é o conteúdo de public_html
storage/        logs, sessões, base SQLite local (não versionado)
tests/          run.php (unitários/integração), http.mjs (ponta a ponta)
tools/          servidor local, PHP-wasm, lint, otimização de imagens
docs/           instalação, direção artística, dados provisórios, imagens
```

## Executar localmente

Requisito: **Node.js 20+** (testado com Node 26). Não é preciso ter PHP nem MySQL instalados.

```powershell
npm install
npm run reset-db          # cria storage/database.sqlite com dados DEMONSTRATIVOS (apaga a base local)
npm run dev-admin         # cria admin@doublea.test; palavra-passe aleatória em storage/DEV-ADMIN.txt
npm run dev               # http://localhost:8080  (painel em /admin)
```

Com PHP 8.1+ instalado, também funciona `php -S localhost:8080 -t public public/index.php`
(com `DB_DRIVER=sqlite` no `.env`).

## Contabilidade no painel
`/admin/contabilidade` só lê as marcações (`app/src/Accounting.php`), sem tabelas novas. Conta como faturada a marcação
concluída já começada, ou confirmada cuja hora já passou; canceladas nunca contam e pendentes passadas ficam à parte.
O valor é o gravado na marcação. Dias e semanas (segunda a domingo) na hora de Lisboa; período máximo de 3 anos.

## Verificações

```powershell
npm run lint              # sintaxe de todos os PHP + saídas não escapadas + sintaxe do JS
npm test                  # disponibilidade, mudança de hora, sobreposições, validação, login, CSRF, RGPD
npm run test:http         # ponta a ponta (servidor a correr; usa storage/DEV-ADMIN.txt para o login)
node tools/php.mjs bin/check-overlaps.php   # garante que não há marcações sobrepostas
```

Para testar marcações **simultâneas** entre dois processos: arrancar uma segunda instância com
`$env:PORT='8081'; npm run dev` e correr `node tests/http.mjs http://localhost:8080 http://localhost:8081`.

## Regras de marcação (servidor)

- Horas livres calculadas em `app/src/Availability.php` com: horário do dia, pausas semanais,
  indisponibilidades (da barbearia ou de um profissional), marcações pendentes/confirmadas,
  duração total dos serviços, intervalo de preparação, antecedência mínima e limite de dias.
- Só são propostos profissionais que fazem **todos** os serviços escolhidos.
- Ao confirmar, o servidor **volta a calcular** a disponibilidade dentro de uma transação que
  bloqueia os profissionais envolvidos (`SELECT … FOR UPDATE` em MySQL; `BEGIN IMMEDIATE` em SQLite).
  Dois pedidos simultâneos para o mesmo horário resultam numa marcação e numa recusa (HTTP 409).
- Datas guardadas em **UTC**; mostradas e introduzidas em **Europe/Lisbon**, incluindo as mudanças
  de hora.
- Estados: pendente, confirmada, cancelada, concluída. As transições permitidas estão em
  `BookingService::TRANSITIONS`. Concluída e cancelada não voltam a confirmada; cancelar liberta o horário.
- Cancelamento pelo cliente através da ligação privada da marcação (configurável: ligado/desligado
  e antecedência mínima). Alterações: texto configurável. O cliente contacta a barbearia.

## Segurança e privacidade

- Palavras-passe com `password_hash` (bcrypt/argon2, com rehash automático); mínimo de 12 caracteres.
- "Manter conectado" no login do painel: cookie próprio assinado (`Auth::REMEMBER_DAYS` = 10 dias, sem renovação).
  Sair apaga-o neste aparelho; mudar a palavra-passe anula-o em todos os outros.
- Sessão com cookies `HttpOnly`, `SameSite=Lax`, `Secure` em HTTPS, ID renovado no login, expiração
  ao fim de 2 h de inatividade e 12 h no máximo.
- CSRF em todos os POST (formulários e API). Validação de todos os dados no servidor.
- Limites contra abuso (login: 5 falhas por email ou 10 por IP em 15 min; marcações por IP/hora e
  por telemóvel/dia), com HMAC dos identificadores e sem guardar IPs em claro.
- Cabeçalhos: CSP restritiva, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, HSTS em HTTPS.
- Erros genéricos para o utilizador; detalhes só em `storage/logs/` (fora da pasta pública).
- Token de gestão da marcação guardado apenas como hash SHA-256.
- Dados mínimos: nome, telemóvel e email opcional. Anonimização automática (cron) após N meses.
- Sem cookies não essenciais, por isso **não há aviso de cookies**.

## Ainda não configurado (de propósito)

- **Notificações (email/SMS/WhatsApp): não existem.** O site não envia nada e diz isso ao cliente:
  a confirmação mostra a referência e a ligação privada para guardar. Para as acrescentar no futuro:
  escolher um fornecedor (ex.: SMTP autenticado do domínio, ou API de SMS), guardar as credenciais no
  `.env`, chamar o envio depois de `BookingService::create()` e `changeStatus()`, atualizar a política
  de privacidade (novo subcontratante) e, para lembretes, acrescentar uma tarefa cron.
- **Pagamentos:** não recolhidos nem integrados.
- **Mapa incorporado:** não foi usado (o Google Maps incorporado coloca cookies de terceiros). Há um
  botão "Abrir no mapa" com a ligação configurável.
- **Marcação pelo painel** (ex.: marcações por telefone): não pedida. Por agora, a equipa pode usar o
  próprio formulário público.

Instalação: [docs/INSTALACAO-HOSTGATOR.md](docs/INSTALACAO-HOSTGATOR.md).
