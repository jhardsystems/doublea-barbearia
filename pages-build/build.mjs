// Build da versão GitHub Pages (site estático + Supabase).
//   SUPABASE_URL=... SUPABASE_ANON_KEY=... node pages-build/build.mjs
//   node pages-build/build.mjs --data dados.json   (teste local, sem Supabase)
// Resultado em _site/ (publicado pelo workflow .github/workflows/pages.yml).
// A versão HostGator (PHP + MySQL) não usa nada desta pasta.
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const OUT = path.join(ROOT, '_site');
const BASE = (process.env.PAGES_BASE ?? '/doublea-barbearia').replace(/\/$/, '');
const SITE_URL = process.env.PAGES_URL ?? 'https://jhardsystems.github.io';
const SUPABASE_URL = (process.env.SUPABASE_URL || '').replace(/\/$/, '');
const SUPABASE_KEY = process.env.SUPABASE_ANON_KEY || '';

const argData = process.argv.indexOf('--data');
let data;
if (argData > -1) {
  data = JSON.parse(fs.readFileSync(process.argv[argData + 1], 'utf8'));
} else {
  if (!SUPABASE_URL || !SUPABASE_KEY) {
    console.error('Faltam SUPABASE_URL e SUPABASE_ANON_KEY (ou --data ficheiro.json).');
    process.exit(1);
  }
  const res = await fetch(`${SUPABASE_URL}/rest/v1/rpc/site_info`, {
    method: 'POST',
    headers: { apikey: SUPABASE_KEY, Authorization: `Bearer ${SUPABASE_KEY}`, 'Content-Type': 'application/json' },
    body: '{}',
  });
  if (!res.ok) {
    console.error('site_info falhou:', res.status, await res.text());
    process.exit(1);
  }
  data = await res.json();
}

fs.rmSync(OUT, { recursive: true, force: true });
fs.mkdirSync(OUT, { recursive: true });
fs.mkdirSync(path.join(ROOT, 'storage'), { recursive: true });
const dataFile = path.join(ROOT, 'storage', 'pages-data.json');
fs.writeFileSync(dataFile, JSON.stringify(data));

// 1) Páginas públicas com as views PHP (php-wasm)
const r = spawnSync(process.execPath, ['tools/php.mjs', 'pages-build/render.php', 'storage/pages-data.json', '_site', BASE, SITE_URL], {
  cwd: ROOT, stdio: 'inherit', env: { ...process.env, MSYS_NO_PATHCONV: '1' },
});
fs.rmSync(dataFile, { force: true });
if (r.status !== 0) process.exit(r.status || 1);

// 2) Ficheiros estáticos
fs.cpSync(path.join(ROOT, 'public', 'assets'), path.join(OUT, 'assets'), { recursive: true });
fs.copyFileSync(path.join(ROOT, 'public', 'favicon.svg'), path.join(OUT, 'favicon.svg'));
fs.writeFileSync(path.join(OUT, 'robots.txt'), `User-agent: *\nDisallow: ${BASE}/admin\nDisallow: ${BASE}/marcacao\n\nSitemap: ${SITE_URL}${BASE}/sitemap.xml\n`);
fs.writeFileSync(path.join(OUT, '.nojekyll'), '');

// 3) Configuração pública (a chave anon é pública por natureza; a segurança está no RLS)
const s = data.settings || {};
const address = s.address_line ? `${s.address_line}, ${(s.postal_code || '')} ${s.city || ''}`.replace(/\s+/g, ' ').trim() : '';
const config = { url: SUPABASE_URL, key: SUPABASE_KEY, base: BASE, business: { name: s.business_name || 'DoubleA', address } };
fs.writeFileSync(path.join(OUT, 'assets', 'js', 'pages-config.js'), `window.DOUBLEA_PAGES = ${JSON.stringify(config)};\n`);
fs.copyFileSync(path.join(ROOT, 'pages-build', 'pages.js'), path.join(OUT, 'assets', 'js', 'pages.js'));

// 4) Injeta os scripts antes de site.js em todas as páginas
const v = Date.now().toString(36);
const tags = `<script src="${BASE}/assets/js/pages-config.js?v=${v}"></script>\n  <script src="${BASE}/assets/js/pages.js?v=${v}" defer></script>\n  `;
for (const f of fs.readdirSync(OUT).filter((x) => x.endsWith('.html'))) {
  const file = path.join(OUT, f);
  let html = fs.readFileSync(file, 'utf8');
  const i = html.indexOf(`<script src="${BASE}/assets/js/site.js`);
  if (i < 0) { console.error(`site.js não encontrado em ${f}`); process.exit(1); }
  html = html.slice(0, i) + tags + html.slice(i);
  fs.writeFileSync(file, html);
}

// 5) Painel (aplicação estática com Supabase Auth)
const adminSrc = path.join(ROOT, 'pages-build', 'admin');
if (fs.existsSync(adminSrc)) {
  fs.cpSync(adminSrc, path.join(OUT, 'admin'), { recursive: true });
  const idx = path.join(OUT, 'admin', 'index.html');
  fs.writeFileSync(idx, fs.readFileSync(idx, 'utf8').replaceAll('{{BASE}}', BASE).replaceAll('{{V}}', v));
}

console.log(`Pronto: ${OUT} (base ${BASE})`);
