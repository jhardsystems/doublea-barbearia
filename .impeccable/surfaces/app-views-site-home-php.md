---
version: 1
slug: "app-views-site-home-php"
primary_target: "app/views/site/home.php"
related_targets: ["app/views/site/booking.php","app/views/site/services.php"]
---

## Scope
Página inicial pública da DoubleA (Persuade), e o mesmo mundo estendido a serviços, marcação, gestão da marcação, privacidade e erro. Mobile-first. Temas dia e noite.

## Audience, job, action
Clientes de Braga (urbano + moderno e acessível, várias idades) no telemóvel; querem ver serviços/preços e marcar em segundos. Ação: escolher uma hora livre e marcar. Prova: horas livres reais calculadas no servidor. Conteúdo do negócio provisório (marcado). Restrições: preto e dourado são as cores da marca (confirmado); sem pagamentos; CSP sem inline; PHP + CSS/JS sem bibliotecas.

## Direction contract
THESIS: Marcar um corte é entrar numa cabine de fotos: cada passo é uma pose da tira, e sais com a tua tira impressa. Recusa o hero escuro-com-foto-e-botão e a lista de cartões iguais das barbearias.
OWN-WORLD: Preto de cabine, latão dourado e papel fotográfico prata. Noite = interior da cabine às escuras (fundo preto, papel a brilhar, latão); dia = a tira já impressa em papel (fundo papel, tinta preta, latão escurecido para texto). Fotos a preto e branco com grão; molduras brancas de tira; numerais condensados como placas da cabine; botão redondo de latão "de iniciar"; contagem 3-2-1 e flash local por fotograma.
STORY: O visitante percebe que é uma barbearia em Braga, vê logo as próximas horas livres como fotogramas da tira e toca numa para marcar; percorre serviços (placa de preços), como funciona (as poses), ofício (folha de contactos que se revela ao toque), onde e quando; marca.
FIRST VIEWPORT: Telemóvel: cabeçalho (marca, alternância dia/noite, menu); à esquerda título grande condensado "O teu próximo corte começa aqui." e lead curta; à direita uma tira vertical inclinada que dispara 3-2-1-flash em loop sobre fotos B/W; abaixo, a tira das próximas horas livres reais (3 fotogramas, cada um um link para marcar essa hora) e o botão de latão "Marcar agora". Botão de pausa das animações junto da tira.
FORM: Cabine de Fotos, posição 3 da minha lista ordenada (1 parede de lambe-lambe, 2 senha de atendimento, 3 cabine de fotos, 4 drop de streetwear, 5 letreiro acrílico de comércio, 6 tabela de pentes da máquina, 7 azulejo); seed:bbf12c686db722b7. Raises: tinta restrita (quiosque), noite legível com uma fonte de luz (painel noturno), resposta física ao toque (tinta suminagashi).
FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Signature interaction and motion grammar
Foco: a tira da cabine — contagem 3-2-1, flash local (≤1 por segundo, nunca ecrã inteiro), fotograma revela. Marcação: os passos aparecem como fotogramas que se preenchem; confirmação = tira impressa a sair da ranhura. Galeria: tocar revela a foto como químico. Loops pausáveis (botão), parados fora do ecrã e com reduced-motion.
