# DoubleA — Direção artística

## Ideia central
Uma barbearia contemporânea em Braga com a confiança de um letreiro pintado à mão: letras altas e
estreitas, dourado usado como folha de ouro (fino, pontual) e muito espaço claro à volta.
O elemento memorável é **o monograma "AA"**: duas letras A desenhadas em traço, que se cruzam como
as lâminas de uma tesoura. É o único momento de animação orquestrada (desenha-se ao carregar a
página inicial). O resto do site é calmo e disciplinado.

## Paleta (tokens em `public/assets/css/site.css`)
| Token        | Hex       | Uso |
|--------------|-----------|-----|
| `--ink`      | `#000000` | Preto puro: hero, localização, rodapé. Blocos escuros alternam com claros. |
| `--marfim`   | `#F7F2E8` | Fundo principal claro e quente. |
| `--areia`    | `#E8DCC6` | Secções de apoio (experiência, informações). |
| `--pedra`    | `#D8D4CC` | Linhas, bordas, campos desativados (cinza suave). |
| `--ouro`     | `#C9A24A` | Dourado: linhas, ícones, indicadores, botão principal sobre preto. Nunca como texto pequeno sobre claro. |
| `--bronze`   | `#7A5A16` | Versão escura do dourado para texto/links sobre fundos claros (contraste ≥ 4.5:1). |
| `--carvao`   | `#24201C` | Texto corrido sobre claro. |

Estados: erro `#9B2C2C`, sucesso `#2F6B47`, aviso/provisório `#8A5A00` sobre `#F6E7C1`.

## Tipografia
- **Títulos:** *Big Shoulders* (variável, 700–900). Condensada, alta, herdeira dos letreiros
  urbanos — dá personalidade sem cair no estilo "western" das barbearias clássicas.
- **Texto:** *Atkinson Hyperlegible Next* (variável). Muito legível em ecrãs pequenos, desenhada
  para leitores com baixa visão.
- Fontes alojadas localmente (`public/assets/fonts`) — sem pedidos a terceiros (RGPD + rapidez).
- Escala (mobile → desktop, `clamp`): display 3.2→6.5rem, h2 2.2→3.6rem, h3 1.35→1.6rem,
  corpo 1.0625rem, pequeno 0.9rem. Medida do texto ≤ 68 caracteres.
- Títulos em maiúsculas/minúsculas normais (sentence case). Sem rótulos em maiúsculas espaçadas.

## Composição
- Mobile-first, uma coluna, alvos de toque ≥ 44px.
- Página inicial alterna: preto (hero) → marfim (serviços como "tabela de preços" de barbearia,
  com linhas pontilhadas entre nome e preço, não cartões) → areia (experiência, imagem + texto
  desalinhados) → faixa de galeria horizontal → preto (localização e horário) → marfim (dúvidas).
- Raio de canto pequeno (4px) em botões e campos; imagens sem raio. Sem sombras pesadas, sem
  gradientes, sem vidro.

## Imagens
Fotografia editorial de objetos e gestos: tesouras, navalha, pentes, pincel, mãos a trabalhar —
nunca rostos identificáveis nem interiores que possam ser confundidos com o espaço real da DoubleA.
Todas marcadas como *imagens ilustrativas* até serem substituídas por fotografias próprias.

## Movimento
1. Monograma desenha-se uma vez ao carregar (1.4s).
2. Imagens entram com um "corte" (clip-path de baixo para cima) quando aparecem no ecrã.
3. Respostas a ações: botões, seleção de serviços e horários, transição curta entre passos da
   marcação (opacidade + 8px, 200ms).
Tudo desligado com `prefers-reduced-motion: reduce`. Sem 3D: um elemento 3D pesaria mais do que
acrescenta numa página cujo objetivo é marcar rapidamente no telemóvel.
