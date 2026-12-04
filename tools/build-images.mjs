// Gera versões otimizadas (AVIF + WebP + JPEG de recurso) em vários tamanhos.
//   node tools/build-images.mjs <pasta-origem>   (por omissão design-src/photos-original)
// Para substituir por fotografias próprias da DoubleA: colocar os JPG na pasta de origem
// com os mesmos nomes e voltar a correr o comando.
import sharp from 'sharp';
import fs from 'node:fs';
import path from 'node:path';
import { ROOT } from './php-runtime.mjs';

const src = path.resolve(process.argv[2] || path.join(ROOT, 'design-src/photos-original'));
const out = path.join(ROOT, 'public/assets/img');
fs.mkdirSync(out, { recursive: true });
const widths = [480, 800, 1200, 1600];
const manifest = {};

for (const file of fs.readdirSync(src).filter((f) => /\.(jpe?g|png)$/i.test(f))) {
  const name = path.parse(file).name;
  const input = sharp(path.join(src, file)).rotate();
  const meta = await input.metadata();
  manifest[name] = { width: meta.width, height: meta.height, sizes: [] };
  // imagens mais estreitas do que o menor tamanho ficam com o seu tamanho real
  const fit = widths.filter((w) => w <= meta.width);
  const list = fit.length ? fit : [meta.width];
  const fallback = list.includes(800) ? 800 : list[list.length - 1];
  manifest[name].fallback = fallback;
  for (const w of list) {
    const base = path.join(out, `${name}-${w}`);
    const img = sharp(path.join(src, file)).rotate().resize({ width: w, withoutEnlargement: true });
    await img.clone().avif({ quality: 52, effort: 6 }).toFile(`${base}.avif`);
    await img.clone().webp({ quality: 72 }).toFile(`${base}.webp`);
    if (w === fallback) await img.clone().jpeg({ quality: 78, mozjpeg: true }).toFile(`${base}.jpg`);
    manifest[name].sizes.push(w);
  }
  console.log(name, meta.width + 'x' + meta.height, manifest[name].sizes.join(','));
}
fs.writeFileSync(path.join(ROOT, 'app/images.php'), '<?php\n// Gerado por tools/build-images.mjs — não editar à mão.\nreturn ' + toPhp(manifest) + ';\n');

function toPhp(v, ind = '') {
  if (Array.isArray(v)) return '[' + v.join(', ') + ']';
  if (typeof v === 'object') {
    const i2 = ind + '    ';
    return '[\n' + Object.entries(v).map(([k, x]) => `${i2}'${k}' => ${toPhp(x, i2)}`).join(',\n') + `,\n${ind}]`;
  }
  return typeof v === 'number' ? String(v) : `'${String(v).replace(/'/g, "\\'")}'`;
}
