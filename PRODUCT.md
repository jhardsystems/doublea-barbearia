# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users
- Clientes (sobretudo homens, várias idades, com forte presença de público jovem) que querem cortar cabelo/barba em Braga e marcam quase sempre pelo telemóvel, muitas vezes na rua ou no sofá, em poucos segundos.
- A equipa da barbearia, que gere marcações, serviços, horário e indisponibilidades num painel (uso diário, também no telemóvel).

## Product Purpose
Site da barbearia DoubleA (Braga, Portugal): apresentar a casa e permitir marcar online sem criar conta. Sucesso = um visitante no telemóvel percebe o que é, vê serviços/preços e conclui uma marcação em poucos passos, sem fricção.

## Positioning
Confirmado pelo cliente: **mistura de barbearia urbana/de tendência com moderna e acessível** — cultura atual e energia de rua, mas para todas as idades e com preço justo. Não é luxo distante nem barbearia "clássica vintage".

## Operating Context
Visitantes em telemóvel (mobile-first), muitos à noite; equipa no balcão entre clientes. Português de Portugal, tom direto e próximo ("tu").

## Capabilities and Constraints
- PHP 8.2 + MySQL, alojamento partilhado HostGator Brasil Plano M (sem Node.js em produção); HTML no servidor, CSS e JS sem bibliotecas.
- Marcação: serviços → profissional → data/hora → dados → confirmar; disponibilidade calculada no servidor; sem pagamentos (decisão do cliente, por agora).
- Temas claro ("dia") e escuro ("noite") obrigatórios, com alternância; por omissão segue o sistema (inferido — o cliente não respondeu).
- Animações: o cliente pediu um site "artístico, atual, animado, com interações gif": loops animados, reações ao toque e animação ao scroll (interpretação inferida). Sempre respeitar `prefers-reduced-motion`.
- Sem cookies não essenciais; fontes e imagens alojadas no próprio site; CSP restritiva (sem scripts inline nem CDNs).

## Brand Commitments
- Nome: DoubleA. Monograma "AA" em traço (duas letras A cruzadas como lâminas de tesoura) — existente, pode evoluir.
- **Cores da marca (confirmado pelo cliente, 2026-12-01): preto e dourado.** Nenhuma outra cor de marca; fundos claros e quentes só como "papel" no modo dia.
- Cópia em PT-PT; não inventar testemunhos, prémios, anos de experiência, equipa, contactos ou preços definitivos.

## Evidence on Hand
- Sem fotografias próprias, logótipo final, morada, horário, equipa ou preços reais: tudo provisório e marcado como tal (`docs/DADOS-PROVISORIOS.md`).
- 7 fotografias ilustrativas Unsplash (objetos e mãos, sem rostos) em `public/assets/img/` (`docs/IMAGENS.md`).
- Nenhum testemunho, avaliação ou métrica — não fabricar.

## Product Principles
1. Marcar primeiro: cada ecrã aproxima o visitante de "Marcar agora".
2. Honestidade visível: o que é provisório diz que é provisório.
3. Telemóvel é o produto; o computador é a adaptação.
4. Movimento com personalidade, nunca à custa da rapidez ou da acessibilidade.

## Accessibility & Inclusion
WCAG 2.1 AA em ambos os temas; navegação por teclado; alvos de toque ≥ 44 px; `prefers-reduced-motion` desliga loops e transições.
