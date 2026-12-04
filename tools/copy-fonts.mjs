// Copia as fontes (licença SIL Open Font License) para public/assets/fonts (alojamento próprio, sem Google Fonts).
import fs from 'node:fs';
import path from 'node:path';
import { ROOT } from './php-runtime.mjs';

const out = path.join(ROOT, 'public/assets/fonts');
fs.mkdirSync(out, { recursive: true });
const files = [
  ['@fontsource-variable/big-shoulders/files/big-shoulders-latin-wght-normal.woff2', 'big-shoulders-latin-wght.woff2'],
  ['@fontsource-variable/atkinson-hyperlegible-next/files/atkinson-hyperlegible-next-latin-wght-normal.woff2', 'atkinson-next-latin-wght.woff2'],
  ['@fontsource-variable/big-shoulders/LICENSE', 'LICENSE-big-shoulders.txt'],
  ['@fontsource-variable/atkinson-hyperlegible-next/LICENSE', 'LICENSE-atkinson-hyperlegible-next.txt'],
];
for (const [src, dest] of files) {
  fs.copyFileSync(path.join(ROOT, 'node_modules', src), path.join(out, dest));
  console.log('copiado', dest);
}
