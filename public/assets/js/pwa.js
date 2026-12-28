// DoubleA — app instalável e avisos no telemóvel (site e painel). Sem dependências.
//  [data-install]            botão "Instalar"; só aparece quando o navegador deixa instalar
//  [data-platform="..."]     instruções por aparelho: ios, android, computador
//  [data-push]               cartão para ligar/desligar avisos neste aparelho
(function () {
  'use strict';
  var script = document.currentScript;
  var BASE = script.getAttribute('data-base'); // termina em "/"
  var ENDPOINT_KEY = 'doublea-avisos-endereco';
  var CLIENT_KEY = 'doublea-avisos-cliente';
  var ADMIN_KEY = 'doublea-avisos-painel';

  var ua = navigator.userAgent;
  var isIos = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  var platform = isIos ? 'ios' : (/Android/.test(ua) ? 'android' : 'computador');
  // No iPhone, a instalação faz-se no Safari; dos outros navegadores abre-se lá a mesma página.
  var inApp = /Instagram|FBAN|FBAV|TikTok|musical_ly|Bytedance|; wv\)/i.test(ua);
  var iosBrowser = inApp || /CriOS|FxiOS|EdgiOS|OPiOS|OPT\/|GSA\//.test(ua) ? 'outro' : 'safari';
  var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

  function read(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }
  function write(key, value) {
    try { if (value === null) localStorage.removeItem(key); else localStorage.setItem(key, value); } catch (e) { /* sem armazenamento */ }
  }
  function post(url, body, csrf) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf || '' },
      credentials: 'same-origin',
      body: JSON.stringify(body),
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok) throw new Error(data.message || 'Não foi possível concluir. Recarrega a página e tenta novamente.');
        return data;
      });
    });
  }

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(BASE + 'sw.js', { scope: BASE }).catch(function (e) { console.warn('App:', e); });
  }
  function currentSub() {
    if (!supported) return Promise.resolve(null);
    return navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); });
  }

  // O navegador pode trocar o endereço do aparelho: informa o servidor para os avisos não se perderem.
  if (supported && Notification.permission === 'granted' && read(ENDPOINT_KEY)) {
    currentSub().then(function (sub) {
      var old = read(ENDPOINT_KEY);
      if (!sub || sub.endpoint === old) return;
      return post(BASE + 'api/avisos/renovar', { old: old, subscription: sub.toJSON() }).then(function () { write(ENDPOINT_KEY, sub.endpoint); });
    }).catch(function () { /* volta a tentar na próxima visita */ });
  }

  var reload = document.querySelector('[data-reload]');
  if (reload) reload.addEventListener('click', function () { location.reload(); });

  // ---------- instalar ----------
  var isPanel = script.hasAttribute('data-admin-key');
  var INSTALLED_KEY = isPanel ? 'doublea-painel-instalado' : 'doublea-app-instalada';
  var CLOSED_KEY = 'doublea-app-convite-fechado';
  document.documentElement.classList.toggle('is-app', standalone);
  document.querySelectorAll('[data-platform]').forEach(function (el) { el.hidden = standalone || el.getAttribute('data-platform') !== platform; });
  document.querySelectorAll('[data-installed]').forEach(function (el) { el.hidden = !standalone; });
  if (isIos) document.querySelectorAll('[data-ios-steps]').forEach(function (el) { el.hidden = el.getAttribute('data-ios-steps') !== iosBrowser; });
  if (isIos && iosBrowser === 'outro') {
    // Endereço que o iPhone abre sempre no Safari (iOS 17 ou superior; não documentado pela Apple).
    var safariUrl = 'x-safari-' + location.origin + location.pathname + '#instalar';
    document.querySelectorAll('[data-open-safari], [data-install-link]').forEach(function (a) {
      a.href = safariUrl;
      a.addEventListener('click', function () {
        setTimeout(function () { // continua aqui: o Safari não abriu
          if (!document.hidden) document.querySelectorAll('[data-safari-help]').forEach(function (h) { h.hidden = false; });
        }, 2000);
      });
    });
    document.querySelectorAll('[data-site-host]').forEach(function (el) { el.textContent = location.host + (location.pathname === '/' ? '' : location.pathname); });
  }
  if (/^pt-BR/i.test(navigator.language)) document.querySelectorAll('[data-br]').forEach(function (el) { el.textContent = el.getAttribute('data-br'); });
  var installEvent = null;
  function toggleInstall(on) { document.querySelectorAll('[data-install]').forEach(function (b) { b.hidden = !on; }); }
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); installEvent = e; toggleInstall(true);
    write(INSTALLED_KEY, null); // o navegador só faz este pedido quando a app não está instalada
    showCard();
  });
  window.addEventListener('appinstalled', function () {
    installEvent = null; toggleInstall(false); write(INSTALLED_KEY, '1'); hideCard();
    document.querySelectorAll('[data-installed]').forEach(function (el) { el.hidden = false; });
  });
  document.addEventListener('click', function (e) {
    // [data-install-link] é uma ligação para a página da app: sem pedido do navegador, segue para lá.
    var btn = e.target.closest && e.target.closest('[data-install], [data-install-link]');
    if (btn && isIos && card && !standalone) { // iPhone: os passos aparecem aqui, sem mudar de página
      if (iosBrowser === 'safari') e.preventDefault(); // nos outros, a ligação abre o Safari
      callCard();
      return;
    }
    if (!btn || !installEvent) return;
    e.preventDefault();
    hideCard();
    installEvent.prompt();
    installEvent = null; toggleInstall(false); // o navegador só deixa usar cada pedido uma vez
  });

  // ---------- convite para instalar, ao abrir o site ----------
  // No telemóvel aparece logo. O Chrome pode demorar a permitir a instalação com um toque
  // (primeira visita): até lá, "Instalar" explica o caminho pelo menu. No computador só aparece
  // quando o navegador permite instalar. No site, depois de fechado,
  // volta passados 3 dias; na página "App e avisos" do painel aparece sempre.
  var card = document.querySelector('[data-install-card]');
  var cardText = card && card.querySelector('[data-install-text]');
  var cardNow = card && card.querySelector('[data-install-now]');
  var cardHow = card && card.querySelector('[data-install-how]');
  function explain(text) { cardText.textContent = text; cardNow.hidden = true; cardHow.hidden = false; }
  function showCard() {
    if (!card || standalone) return;
    if (!isPanel && Date.now() - Number(read(CLOSED_KEY) || 0) < 3 * 864e5) return;
    if (installEvent) { cardNow.hidden = false; cardHow.hidden = true; }
    card.hidden = false;
  }
  function iosSteps() { cardText.hidden = true; card.querySelector('[data-install-ios]').hidden = false; cardNow.parentNode.hidden = true; }
  function callCard() {
    iosSteps(); card.hidden = false;
    card.classList.remove('is-called'); void card.offsetWidth; card.classList.add('is-called');
    card.querySelector('[data-install-close]').focus({ preventScroll: true });
  }
  function rememberClosed() { if (!isPanel) write(CLOSED_KEY, String(Date.now())); }
  function hideCard() { if (card) card.hidden = true; }
  if (card) {
    if (isIos && !standalone && location.hash === '#instalar') callCard(); // veio de outro navegador
    card.querySelector('[data-install-close]').addEventListener('click', function () { rememberClosed(); hideCard(); });
    cardNow.addEventListener('click', function () {
      if (!installEvent) { explain('Abre o menu ⋮ do Chrome e toca em "Instalar app" ou "Adicionar ao ecrã principal".'); return; }
      var ev = installEvent;
      installEvent = null; toggleInstall(false); hideCard();
      ev.prompt();
      ev.userChoice.then(function (c) { if (c.outcome !== 'accepted') rememberClosed(); });
    });
    if (platform !== 'computador' && !read(INSTALLED_KEY)) {
      if (isIos) iosSteps();
      else if (inApp) explain('Para instalares, abre este site no Chrome.');
      else if (!('onbeforeinstallprompt' in window)) explain(cardText.textContent);
      var check = navigator.getInstalledRelatedApps ? navigator.getInstalledRelatedApps() : Promise.resolve([]);
      check.catch(function () { return []; }).then(function (apps) { if (apps.length === 0) showCard(); });
    }
  }

  // ---------- avisos ----------
  function keyBytes(b64) {
    var raw = atob(b64.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
  }
  function sameKey(sub, bytes) {
    var k = sub.options && sub.options.applicationServerKey;
    if (!k) return true;
    k = new Uint8Array(k);
    return k.length === bytes.length && k.every(function (v, i) { return v === bytes[i]; });
  }
  function subscribe(key) {
    var bytes = keyBytes(key);
    return navigator.serviceWorker.ready.then(function (reg) {
      return reg.pushManager.getSubscription().then(function (sub) {
        if (sub && sameKey(sub, bytes)) return sub;
        return (sub ? sub.unsubscribe() : Promise.resolve()).then(function () {
          return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes });
        });
      });
    });
  }

  function mount(card) {
    var admin = card.hasAttribute('data-admin');
    var api = BASE + (admin ? 'admin/api/avisos' : 'api/avisos');
    var csrf = card.getAttribute('data-csrf');
    var status = card.querySelector('[data-push-status]');
    var on = card.querySelector('[data-push-on]');
    var off = card.querySelector('[data-push-off]');
    var test = card.querySelector('[data-push-test]');
    var helpIos = card.querySelector('[data-push-ios]');

    function show(state, message) {
      card.setAttribute('data-state', state);
      status.textContent = message;
      on.hidden = state !== 'off';
      off.hidden = state !== 'on';
      if (test) test.hidden = state !== 'on';
      if (helpIos) helpIos.hidden = state !== 'ios';
    }
    function showOn() { show('on', 'Avisos ligados neste aparelho.'); }
    function showOff() { show('off', card.getAttribute('data-text')); }
    function showBlocked() { show('blocked', 'As notificações deste site estão bloqueadas. Autoriza-as nas definições do navegador ou do telemóvel e volta aqui.'); }
    function busy(btn, promise) {
      btn.disabled = true;
      return promise.catch(function (e) {
        if (Notification.permission === 'denied') showBlocked();
        else status.textContent = e && e.message && e.name === 'Error' ? e.message : 'Não foi possível ligar os avisos neste aparelho. Verifica a ligação e tenta novamente.';
      }).then(function () { btn.disabled = false; });
    }
    function send(sub) {
      var body = { subscription: sub.toJSON() };
      if (card.getAttribute('data-ref')) { body.ref = card.getAttribute('data-ref'); body.token = card.getAttribute('data-token'); }
      return post(api, body, csrf).then(function () {
        write(ENDPOINT_KEY, sub.endpoint);
        write(admin ? ADMIN_KEY : CLIENT_KEY, '1');
        showOn();
      });
    }

    if (!supported) {
      if (isIos && !standalone) show('ios', 'No iPhone, os avisos funcionam depois de instalares a app.');
      else show('unsupported', 'Este navegador não permite avisos. Experimenta o Chrome no Android ou a app instalada no iPhone.');
      return;
    }
    on.addEventListener('click', function () {
      busy(on, Notification.requestPermission().then(function (p) {
        if (p === 'denied') { showBlocked(); return; }
        if (p !== 'granted') { showOff(); return; }
        return subscribe(card.getAttribute('data-key')).then(send);
      }));
    });
    off.addEventListener('click', function () {
      busy(off, currentSub().then(function (sub) {
        return (sub ? post(api + '/desligar', { endpoint: sub.endpoint }, csrf) : Promise.resolve()).then(function () {
          write(admin ? ADMIN_KEY : CLIENT_KEY, '0'); // desligou de propósito: não volta a ligar sozinho
          showOff();
        });
      }));
    });
    if (test) test.addEventListener('click', function () {
      busy(test, currentSub().then(function (sub) {
        return post(api + '/teste', { endpoint: sub ? sub.endpoint : '' }, csrf);
      }).then(function () { status.textContent = 'Aviso de teste enviado. Deve aparecer dentro de segundos.'; }));
    });

    function connect() { busy(on, subscribe(card.getAttribute('data-key')).then(send)); }
    if (Notification.permission === 'denied') { showBlocked(); return; }
    showOff();
    // Já autorizou antes: liga também esta marcação sem voltar a perguntar
    if (Notification.permission === 'granted' && read(admin ? ADMIN_KEY : CLIENT_KEY) === '1') {
      connect();
    } else if (asking) { // autorização pedida ao confirmar a marcação
      asking.then(function (p) { if (p === 'granted') connect(); else if (p === 'denied') showBlocked(); });
    }
  }

  // Ao confirmar a marcação pede logo a autorização (tem de ser dentro do toque), para a confirmação
  // chegar como notificação. Só pergunta quando ainda não houve resposta.
  var asking = null;
  function canAsk() { return supported && Notification.permission === 'default'; }
  function ask() {
    if (canAsk()) asking = Notification.requestPermission().catch(function () { return 'default'; });
    else if (supported && Notification.permission === 'granted' && read(CLIENT_KEY) !== '0') asking = Promise.resolve('granted');
  }

  window.DoubleaPush = { mount: mount, ask: ask, canAsk: canAsk };
  document.querySelectorAll('[data-push]').forEach(mount);

  // Painel: em cada sessão nova confirma que este aparelho continua ligado à conta
  var adminKey = script.getAttribute('data-admin-key');
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  if (adminKey && csrfMeta && supported && Notification.permission === 'granted' && read(ADMIN_KEY) === '1' && !document.querySelector('[data-push]')) {
    var done = null;
    try { done = sessionStorage.getItem(ADMIN_KEY); } catch (e) { /* sem armazenamento */ }
    if (done !== csrfMeta.content) {
      subscribe(adminKey).then(function (sub) {
        return post(BASE + 'admin/api/avisos', { subscription: sub.toJSON() }, csrfMeta.content).then(function () {
          write(ENDPOINT_KEY, sub.endpoint);
          try { sessionStorage.setItem(ADMIN_KEY, csrfMeta.content); } catch (e) { /* sem armazenamento */ }
        });
      }).catch(function () { /* tenta na próxima página */ });
    }
  }
})();
