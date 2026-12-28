// Gera os ícones da app (PNG) a partir do monograma AA: npm run icons
import path from 'node:path';
import sharp from 'sharp';
import { ROOT } from './php-runtime.mjs';

const OUT = path.join(ROOT, 'public', 'assets', 'icons');
const GOLD = '#C9A24A';
// O monograma ocupa 52×40 no quadrado de 64; scale < 1 dá a margem de segurança dos ícones "maskable"
const svg = (bg, fg, scale, stroke = 4.5) => Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">
  ${bg ? `<rect width="64" height="64" fill="${bg}"/>` : ''}
  <g transform="translate(32 32) scale(${scale}) translate(-32 -32)" fill="none" stroke="${fg}" stroke-width="${stroke}" stroke-linecap="square">
  <path d="M6 52 L22 12 L38 52"/><path d="M13 37 H31"/><path d="M26 52 L42 12 L58 52"/><path d="M33 37 H51"/></g></svg>`);
const save = (file, size, src) => sharp(src, { density: 72 * size / 64 }).resize(size, size).png().toFile(path.join(OUT, file));

for (const [name, bg, fg] of [['app', '#000000', GOLD], ['painel', GOLD, '#000000']]) {
  await save(`${name}-180.png`, 180, svg(bg, fg, 0.78));
  await save(`${name}-192.png`, 192, svg(bg, fg, 0.84));
  await save(`${name}-512.png`, 512, svg(bg, fg, 0.84));
  await save(`${name}-maskable-512.png`, 512, svg(bg, fg, 0.66));
}
await save('badge-96.png', 96, svg(null, '#ffffff', 0.95, 6));
console.log('Ícones em public/assets/icons');
