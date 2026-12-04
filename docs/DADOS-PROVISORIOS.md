# Dados provisórios a substituir antes de publicar

Nada disto foi inventado como facto. Tudo está marcado no site como **"A definir"**,
**"Provisório"**, **"Exemplo"** ou **"Rascunho"**.

## No painel (sem mexer em código)

| O quê | Onde | Estado atual |
|---|---|---|
| Telefone, email, morada, código postal | Definições → Dados do negócio | vazios ("A definir") |
| Ligação para o mapa, como chegar | Definições → Dados do negócio | vazios |
| Instagram, Facebook, TikTok | Definições → Dados do negócio | vazios |
| Formas de pagamento | Definições → Dados do negócio | vazio |
| Aviso "versão de demonstração" | Definições → Dados do negócio | **ligado** (desligar ao publicar) |
| Horário confirmado | Definições → Dados do negócio | desligado (mostra "Provisório") |
| Serviços, descrições, durações e preços | Serviços | 7 serviços de exemplo marcados como "Provisório" |
| Profissionais | Profissionais | "Profissional 1" e "Profissional 2" (exemplos) |
| Horário e pausas | Horário | terça a sábado, com almoço (exemplo) |
| Regras de cancelamento, alteração e atrasos | Definições → Regras de marcação | vazias |
| Confirmação automática, antecedência, limite de dias, intervalo | Definições → Regras de marcação | valores iniciais razoáveis, por confirmar |
| Entidade responsável, NIF, email RGPD, prazo de conservação | Definições → Privacidade | vazios / 24 meses |

Para retirar a etiqueta "Provisório" de um serviço, editá-lo e desmarcar "Dados provisórios".
O mesmo para os profissionais ("Perfil de exemplo").

## No código (texto e imagens)

| O quê | Ficheiro |
|---|---|
| Texto "Sobre o espaço" (marcado como a fornecer) | `app/views/site/home.php` (procurar `placeholder-block`) |
| Fotografias ilustrativas (Unsplash) | `design-src/photos-original/` + `npm run images` (ver `docs/IMAGENS.md`) |
| Nota "Imagens ilustrativas" na galeria | `app/views/site/home.php` |
| Política de privacidade (**rascunho**, a rever por jurista; inclui parágrafo sobre servidores no Brasil a confirmar com a HostGator) | `app/views/site/privacy.php` |
| Domínio no `robots.txt` | `public/robots.txt` |
| `APP_URL` (canonical, sitemap, Open Graph) | `.env` |
