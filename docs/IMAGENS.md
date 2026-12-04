# Imagens ilustrativas (provisórias)

Todas as fotografias atuais são **ilustrativas** e vêm do Unsplash, com a
[Licença Unsplash](https://unsplash.com/license) (uso comercial gratuito, sem obrigação de
atribuição — mantemos o crédito por boa prática). Foram escolhidas imagens de objetos e mãos,
sem rostos nem interiores reconhecíveis, para não serem confundidas com a equipa ou o espaço da DoubleA.
O site mostra a nota "Imagens ilustrativas" junto da galeria.

| Ficheiro (nome-base) | Autor | Página original |
|---|---|---|
| `clippers-gold` | Agustin Fernandez | https://unsplash.com/photos/Znyjl9pbaUs |
| `tool-roll` | YearOne | https://unsplash.com/photos/2y4qGxu-4Do |
| `cut-gloves` | Peter Vimalis | https://unsplash.com/photos/CMt1rgM5Y0I |
| `clipper-mat` | Federico Tonini | https://unsplash.com/photos/5WttPbwX73c |
| `brushes` | Lina Verovaya | https://unsplash.com/photos/N4njM45mXFM |
| `scissors-table` | František Čaník | https://unsplash.com/photos/Xb_6OTCCnXo |
| `combs-stand` | Josh Marty | https://unsplash.com/photos/ciMmm8_xKYo |

## Substituir por fotografias próprias
1. Colocar os JPG originais (de preferência ≥ 1600 px de largura) em `design-src/photos-original/`
   com os mesmos nomes-base (ou alterar os nomes usados em `app/views/site/home.php`).
2. Executar `npm run images` — gera AVIF/WebP/JPEG em 480/800/1200/1600 px em `public/assets/img/`
   e atualiza `app/images.php`.
3. Retirar a nota "Imagens ilustrativas" em `app/views/site/home.php` quando já forem fotografias reais.
4. Antes de publicar fotografias de clientes ou da equipa, obter autorização escrita (direito à imagem).

## Vídeos e fotogramas de cortes reais (fornecidos pela DoubleA)

Origem: 4 vídeos de WhatsApp enviados pelo cliente a 2026-12-01 (originais em `design-src/videos-original/`, fora da pasta pública).

| Ficheiro | Conteúdo | Peso |
|---|---|---|
| `public/assets/video/corte-1.mp4` … `corte-4.mp4` | Clipes de 4,5 s, sem som, a preto e branco, 360 px de largura, H.264 | 100–190 KB cada |
| `public/assets/img/corte-1-464.*` … `corte-4-464.*` | Fotogramas parados (tira do topo e capa dos vídeos) | AVIF/WebP/JPEG |

- Os vídeos só são descarregados e reproduzidos quando aparecem no ecrã (`preload="none"`), param fora do ecrã, com o botão "Pausar animações" e com "reduzir movimento" do sistema (aí mostra-se apenas a imagem parada).
- Escolhemos vídeo curto em vez de GIF: um GIF equivalente pesaria 2–4 MB por clipe; estes pesam ~10× menos.
- Regenerar (ex.: com outro excerto): ver o comando `ffmpeg` em `docs/IMAGENS.md` abaixo.

```
ffmpeg -ss INICIO -t 4.5 -i video.mp4 -an -vf "fps=24,scale=360:-2:flags=lanczos,hue=s=0,eq=contrast=1.12:brightness=0.02" -c:v libx264 -profile:v main -pix_fmt yuv420p -crf 25 -preset slow -movflags +faststart corte-N.mp4
```

> **Importante — direito à imagem (RGPD):** os vídeos mostram clientes identificáveis. Antes de publicar
> o site, obter **autorização escrita** de cada pessoa para uso da sua imagem no site da DoubleA
> (e guardar essa autorização). Sem autorização, substituir por vídeos em que o rosto não se reconheça.
