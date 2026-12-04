// Servidor de desenvolvimento local: serve public/ e passa o resto ao PHP (WebAssembly).
// Equivalente local ao Apache + .htaccess da HostGator. NÃO usar em produção.
//   npm run dev            -> http://localhost:8080
//   PORT=8081 npm run dev  -> outra porta
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { createPhp, ROOT, VFS_ROOT } from './php-runtime.mjs';

const PORT = Number(process.env.PORT || 8080);
const PUBLIC = path.join(ROOT, 'public');
const MIME = {
  '.css': 'text/css; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.svg': 'image/svg+xml',
  '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.avif': 'image/avif',
  '.woff2': 'font/woff2', '.ico': 'image/x-icon', '.txt': 'text/plain; charset=utf-8', '.xml': 'application/xml',
  '.webmanifest': 'application/manifest+json',
};

const php = await createPhp(process.env.PHP_VERSION || '8.2');
let queue = Promise.resolve();

function readBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = [];
    let size = 0;
    req.on('data', (c) => { size += c.length; if (size > 2_000_000) { reject(new Error('too large')); req.destroy(); } chunks.push(c); });
    req.on('end', () => resolve(Buffer.concat(chunks)));
    req.on('error', reject);
  });
}

function tryStatic(urlPath, res) {
  if (urlPath.endsWith('.php') || urlPath.includes('..') || urlPath.split('/').some((p) => p.startsWith('.'))) return false;
  const file = path.join(PUBLIC, decodeURIComponent(urlPath));
  if (!file.startsWith(PUBLIC) || !fs.existsSync(file) || !fs.statSync(file).isFile()) return false;
  const ext = path.extname(file).toLowerCase();
  res.writeHead(200, {
    'Content-Type': MIME[ext] || 'application/octet-stream',
    'Cache-Control': 'no-cache',
    'X-Content-Type-Options': 'nosniff',
  });
  fs.createReadStream(file).pipe(res);
  return true;
}

const server = http.createServer(async (req, res) => {
  const started = Date.now();
  const u = new URL(req.url, `http://${req.headers.host || 'localhost'}`);
  if (req.method === 'GET' && tryStatic(u.pathname, res)) return;

  let body;
  try { body = await readBody(req); } catch { res.writeHead(413).end(); return; }

  const headers = {};
  for (const [k, v] of Object.entries(req.headers)) headers[k.toLowerCase()] = Array.isArray(v) ? v.join(', ') : v;

  const job = queue.then(async () => {
    const r = await php.run({
      scriptPath: `${VFS_ROOT}/public/index.php`,
      relativeUri: req.url,
      method: req.method,
      protocol: 'HTTP/1.1',
      headers,
      body: body.length ? new Uint8Array(body) : undefined,
      $_SERVER: {
        REMOTE_ADDR: req.socket.remoteAddress?.replace('::ffff:', '') || '127.0.0.1',
        SERVER_NAME: 'localhost',
        SERVER_PORT: String(PORT),
        HTTP_HOST: req.headers.host || `localhost:${PORT}`,
        REQUEST_URI: req.url,
        REQUEST_METHOD: req.method,
        QUERY_STRING: u.search.slice(1),
        SCRIPT_NAME: '/index.php',
        PHP_SELF: '/index.php',
        DOCUMENT_ROOT: `${VFS_ROOT}/public`,
        SCRIPT_FILENAME: `${VFS_ROOT}/public/index.php`,
        CONTENT_TYPE: req.headers['content-type'] || '',
        CONTENT_LENGTH: String(body.length),
      },
    });
    return r;
  });
  queue = job.catch(() => {});

  try {
    const r = await job;
    const out = {};
    for (const [k, v] of Object.entries(r.headers)) {
      if (k.toLowerCase() === 'x-powered-by') continue;
      out[k] = v.length === 1 ? v[0] : v;
    }
    res.writeHead(r.httpStatusCode, out);
    res.end(Buffer.from(r.bytes));
    if (r.errors) process.stderr.write(`[php stderr] ${r.errors}\n`);
    console.log(`${req.method} ${req.url} -> ${r.httpStatusCode} (${Date.now() - started}ms)`);
  } catch (err) {
    console.error(`${req.method} ${req.url} -> ERRO`, err?.message || err);
    if (!res.headersSent) res.writeHead(500, { 'Content-Type': 'text/plain; charset=utf-8' });
    res.end('Erro no servidor de desenvolvimento.');
  }
});

server.listen(PORT, '127.0.0.1', () => console.log(`DoubleA (dev) em http://localhost:${PORT}`));
