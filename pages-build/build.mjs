// Build da versão GitHub Pages: site estático de DEMONSTRAÇÃO, sem servidor.
//   node pages-build/build.mjs
// Resultado em _site/ (publicado pelo workflow .github/workflows/pages.yml).
//
// As páginas públicas são geradas com as views PHP (php-wasm) a partir de
// supabase/schema.sql + seed.sql. A marcação online corre no navegador do
// visitante (PGlite, Postgres em WebAssembly): as marcações ficam só nesse
// navegador e não chegam à barbearia. O painel (painel.html) também só usa esses dados locais.
// A versão HostGator (PHP + MySQL) não usa nada desta pasta.
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { PGlite } from '@electric-sql/pglite';
import { pgcrypto } from '@electric-sql/pglite/contrib/pgcrypto';
import { btree_gist } from '@electric-sql/pglite/contrib/btree_gist';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const OUT = path.join(ROOT, '_site');
const BASE = (process.env.PAGES_BASE ?? '/doublea-barbearia').replace(/\/$/, '');
const SITE_URL = process.env.PAGES_URL ?? 'https://jhardsystems.github.io';

// 0) SQL da demonstração: stubs do Supabase + schema (sem pg_cron) + dados de exemplo
const STUBS = `create schema if not exists extensions; create schema if not exists auth;
create table if not exists auth.users (id uuid primary key);
create or replace function auth.uid() returns uuid language sql stable as $$ select null::uuid $$;
do $$ begin create role anon; exception when duplicate_object then null; end $$;
do $$ begin create role authenticated; exception when duplicate_object then null; end $$;
`;
const schema = fs.readFileSync(path.join(ROOT, 'supabase', 'schema.sql'), 'utf8').split('-- Tarefas diárias (pg_cron)')[0];
// Na demonstração, quem abre o painel neste navegador é "administrador" dos seus próprios dados locais.
const DEMO_ADMIN = `\ncreate or replace function public.is_admin() returns boolean language sql stable as $$ select true $$;\n`;
const demoSql = STUBS + schema + DEMO_ADMIN + '\n' + fs.readFileSync(path.join(ROOT, 'supabase', 'seed.sql'), 'utf8');
const demoVersion = createHash('sha256').update(demoSql).digest('hex').slice(0, 12);

const db = new PGlite({ extensions: { pgcrypto, btree_gist } });
await db.exec(demoSql);
const data = (await db.query('select public.site_info() r')).rows[0].r;
await db.close();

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
fs.writeFileSync(path.join(OUT, 'robots.txt'), `User-agent: *\nDisallow: ${BASE}/marcacao\nDisallow: ${BASE}/painel\n\nSitemap: ${SITE_URL}${BASE}/sitemap.xml\n`);
fs.writeFileSync(path.join(OUT, '.nojekyll'), '');

// 3) Motor da demonstração: PGlite (Apache-2.0) + SQL + adaptador
const DEMO = path.join(OUT, 'assets', 'demo');
const PGDIST = path.join(ROOT, 'node_modules', '@electric-sql', 'pglite', 'dist');
const keep = (rel) => {
  rel = rel.split(path.sep).join('/');
  if (/\.(map|cjs|d\.ts|d\.cts)$/.test(rel)) return false;
  if (rel.endsWith('.tar.gz')) return ['pgcrypto.tar.gz', 'btree_gist.tar.gz'].includes(rel);
  if (rel.startsWith('contrib/')) return /^contrib\/(pgcrypto|btree_gist)\.js$/.test(rel);
  return true;
};
fs.cpSync(PGDIST, path.join(DEMO, 'pglite'), { recursive: true, filter: (src) => {
  const rel = path.relative(PGDIST, src);
  if (rel === '') return true;
  if (fs.statSync(src).isDirectory()) return rel === 'contrib' || rel === 'fs';
  return keep(rel);
} });
fs.copyFileSync(path.join(ROOT, 'node_modules', '@electric-sql', 'pglite', 'LICENSE'), path.join(DEMO, 'pglite', 'LICENSE'));
fs.writeFileSync(path.join(DEMO, 'demo.sql'), demoSql);
fs.copyFileSync(path.join(ROOT, 'pages-build', 'demo-db.js'), path.join(DEMO, 'demo-db.js'));

// 4) Configuração pública
const s = data.settings || {};
const address = s.address_line ? `${s.address_line}, ${(s.postal_code || '')} ${s.city || ''}`.replace(/\s+/g, ' ').trim() : '';
const config = { demo: true, demoVersion, base: BASE, business: { name: s.business_name || 'DoubleA', address }, info: { hours: data.hours } };
fs.writeFileSync(path.join(OUT, 'assets', 'js', 'pages-config.js'), `window.DOUBLEA_PAGES = ${JSON.stringify(config)};\n`);
fs.copyFileSync(path.join(ROOT, 'pages-build', 'pages.js'), path.join(OUT, 'assets', 'js', 'pages.js'));

// 5) Injeta os scripts antes de site.js em todas as páginas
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

// 6) Painel de demonstração: calendário (horas x profissionais) sobre a base de dados do navegador
fs.copyFileSync(path.join(ROOT, 'pages-build', 'painel-demo.js'), path.join(OUT, 'assets', 'js', 'painel-demo.js'));
fs.writeFileSync(path.join(OUT, 'painel.html'), fs.readFileSync(path.join(ROOT, 'pages-build', 'painel.html'), 'utf8').replaceAll('{{BASE}}', BASE).replaceAll('{{V}}', v));

console.log(`Pronto: ${OUT} (base ${BASE}, demo ${demoVersion})`);
