// DoubleA — service worker da app. CONFIG é acrescentado no início pelo PwaController.
// Só guarda ficheiros públicos (CSS, JS, fontes, ícones) e a página "sem ligação".
// Páginas com marcações nunca ficam guardadas no aparelho.
const CACHE = 'doublea-' + CONFIG.version;

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((c) => c.addAll(CONFIG.precache)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('doublea-') && k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(CONFIG.offline)));
    return;
  }
  // Ficheiros com versão no endereço (?v=) e fontes não mudam: primeiro a cache
  const isStatic = url.pathname.startsWith(CONFIG.base + 'assets/') && /\.(css|js|woff2|png|svg)$/.test(url.pathname);
  if (!isStatic || req.headers.has('range')) return;
  event.respondWith(
    caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) {
        const copy = res.clone();
        event.waitUntil(caches.open(CACHE).then((c) => c.put(req, copy)));
      }
      return res;
    }))
  );
});

function isAdmin(path) {
  const admin = CONFIG.base + 'admin';
  return path === admin || path.startsWith(admin + '/');
}

self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { /* mensagem inválida: mostra o texto base */ }
  const target = new URL(data.url || CONFIG.base, self.location.origin);
  event.waitUntil(self.registration.showNotification(data.title || 'DoubleA', {
    body: data.body || 'Abre a app para veres as novidades.',
    icon: isAdmin(target.pathname) ? CONFIG.adminIcon : CONFIG.icon,
    badge: CONFIG.badge,
    tag: data.tag,
    renotify: Boolean(data.tag),
    lang: 'pt-PT',
    data: { url: target.pathname + target.search },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = new URL((event.notification.data && event.notification.data.url) || CONFIG.base, self.location.origin);
  event.waitUntil((async () => {
    const windows = await self.clients.matchAll({ type: 'window' });
    // painel e site são apps separadas: reutiliza só uma janela do mesmo lado
    const win = windows.find((w) => isAdmin(new URL(w.url).pathname) === isAdmin(target.pathname));
    if (win) {
      try {
        await win.focus();
        await win.navigate(target.href);
        return;
      } catch (e) { /* janela que não se deixa controlar: abre outra */ }
    }
    await self.clients.openWindow(target.href);
  })());
});

self.addEventListener('pushsubscriptionchange', (event) => {
  const old = event.oldSubscription;
  if (!old) return; // sem o endereço antigo, a página volta a ligar na próxima visita (pwa.js)
  event.waitUntil((async () => {
    const sub = event.newSubscription || await self.registration.pushManager.subscribe(old.options);
    await fetch(CONFIG.base + 'api/avisos/renovar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ old: old.endpoint, subscription: sub.toJSON() }),
    });
  })());
});
