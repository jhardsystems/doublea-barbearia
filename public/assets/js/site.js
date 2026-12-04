// DoubleA — "Cabine de Fotos": tema dia/noite, sequência da cabine, loops, galeria e navegação.
// Sem dependências. Movimento desligado com prefers-reduced-motion ou com o botão de pausa.
(function () {
  'use strict';

  var root = document.documentElement;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
  function store(key, value) { try { localStorage.setItem(key, value); } catch (e) { /* sem armazenamento */ } }
  function paused() { return reduceMotion || root.classList.contains('motion-paused'); }

  // ---------- Tema dia / noite ----------
  var themeBtn = document.querySelector('[data-theme-toggle]');
  function currentTheme() {
    var t = root.getAttribute('data-tema');
    return t === 'dia' || t === 'noite' ? t : (darkQuery.matches ? 'noite' : 'dia');
  }
  function syncThemeUi() {
    var t = currentTheme();
    var next = t === 'noite' ? 'dia' : 'noite';
    if (themeBtn) {
      themeBtn.setAttribute('aria-label', 'Mudar para o modo ' + next);
      var label = themeBtn.querySelector('.theme-toggle__label');
      if (label) label.textContent = next === 'noite' ? 'Noite' : 'Dia';
    }
    document.querySelectorAll('meta[name="theme-color"]').forEach(function (m) {
      m.setAttribute('content', t === 'noite' ? '#0a0907' : '#f1ece1');
      m.removeAttribute('media');
    });
  }
  function applyTheme(next, x, y) {
    var swap = function () { root.setAttribute('data-tema', next); store('doublea-tema', next); syncThemeUi(); };
    if (!document.startViewTransition || reduceMotion) { swap(); return; }
    // revelação circular a partir do botão (como o flash da cabine a acender)
    root.classList.add('theme-vt');
    var vt = document.startViewTransition(swap);
    vt.ready.then(function () {
      var r = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
      root.animate(
        { clipPath: ['circle(0px at ' + x + 'px ' + y + 'px)', 'circle(' + r + 'px at ' + x + 'px ' + y + 'px)'] },
        { duration: 650, easing: 'cubic-bezier(0.16, 1, 0.3, 1)', pseudoElement: '::view-transition-new(root)' }
      );
    }).catch(function () {});
    vt.finished.finally(function () { root.classList.remove('theme-vt'); });
  }
  if (themeBtn) {
    themeBtn.addEventListener('click', function (e) {
      var rect = themeBtn.getBoundingClientRect();
      var x = e.clientX || rect.left + rect.width / 2;
      var y = e.clientY || rect.top + rect.height / 2;
      applyTheme(currentTheme() === 'noite' ? 'dia' : 'noite', x, y);
    });
    darkQuery.addEventListener('change', syncThemeUi);
    syncThemeUi();
  }

  // ---------- Menu móvel ----------
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.querySelector('[data-nav]');
  var header = document.querySelector('[data-header]');
  var navOpen = false;
  if (toggle && nav) {
    var setOpen = function (open) {
      navOpen = open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      nav.classList.toggle('is-open', open);
      if (open && header) header.classList.remove('is-hidden');
    };
    toggle.addEventListener('click', function () { setOpen(toggle.getAttribute('aria-expanded') !== 'true'); });
    nav.addEventListener('click', function (e) { if (e.target.closest('a')) setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && navOpen) { setOpen(false); toggle.focus(); } });
    window.matchMedia('(min-width: 60rem)').addEventListener('change', function () { setOpen(false); });
  }
  if (header) header.addEventListener('focusin', function () { header.classList.remove('is-hidden'); });

  // ---------- Títulos palavra a palavra e entradas ----------
  function split(el) {
    if (el.classList.contains('split')) return;
    var text = el.textContent.trim();
    var words = text.split(/\s+/);
    el.setAttribute('aria-label', text);
    el.textContent = '';
    words.forEach(function (word, i) {
      var outer = document.createElement('span');
      outer.className = 'w';
      outer.setAttribute('aria-hidden', 'true');
      var inner = document.createElement('span');
      inner.textContent = word;
      inner.style.setProperty('--i', i);
      outer.appendChild(inner);
      el.appendChild(outer);
      if (i < words.length - 1) el.appendChild(document.createTextNode(' '));
    });
    el.classList.add('split');
  }
  var hasIO = 'IntersectionObserver' in window;
  var splitEls = Array.prototype.slice.call(document.querySelectorAll('[data-split]'));
  var revealEls = Array.prototype.slice.call(document.querySelectorAll('[data-reveal], [data-reveal-row]'));
  if (reduceMotion || !hasIO) {
    revealEls.forEach(function (el) { el.classList.add('is-in'); });
  } else {
    splitEls.forEach(split);
    revealEls.forEach(function (el) {
      var sibs = Array.prototype.filter.call(el.parentElement.children, function (c) { return c.hasAttribute('data-reveal') || c.hasAttribute('data-reveal-row'); });
      var idx = sibs.indexOf(el);
      if (idx > 0) el.style.setProperty('--d', Math.min(idx * 80, 400) + 'ms');
    });
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) { entry.target.classList.add('is-in'); io.unobserve(entry.target); }
      });
    }, { rootMargin: '0px 0px -10% 0px', threshold: 0.08 });
    revealEls.forEach(function (el) { io.observe(el); });
    splitEls.forEach(function (el) {
      if (el.getAttribute('data-split') === 'load') {
        el.style.setProperty('--d', '120ms');
        requestAnimationFrame(function () { requestAnimationFrame(function () { el.classList.add('is-in'); }); });
      } else { io.observe(el); }
    });
  }

  // ---------- Loops "tipo GIF": só correm quando visíveis, com a página ativa e sem pausa ----------
  var loops = Array.prototype.slice.call(document.querySelectorAll('[data-loop]'));
  var visibleLoops = new Set();
  function syncLoops() {
    loops.forEach(function (el) { el.classList.toggle('is-playing', !paused() && !document.hidden && visibleLoops.has(el)); });
  }
  if (hasIO && loops.length) {
    var lio = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) visibleLoops.add(e.target); else visibleLoops.delete(e.target); });
      syncLoops();
    }, { threshold: 0.05 });
    loops.forEach(function (el) { lio.observe(el); });
  }

  // ---------- Cabine: contagem 3-2-1, flash local e revelação, fotograma a fotograma ----------
  var strip = document.querySelector('[data-strip]');
  var frames = strip ? Array.prototype.slice.call(strip.querySelectorAll('.strip__frame')) : [];
  var timers = [];
  var stripVisible = true;
  var running = false;
  function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
  function stopStrip() {
    timers.forEach(clearTimeout); timers = []; running = false;
    frames.forEach(function (f) { f.removeAttribute('data-state'); });
  }
  function shoot(i) {
    if (i >= frames.length) { later(cycle, 2600); return; }
    var f = frames[i];
    var count = f.querySelector('.strip__count');
    f.setAttribute('data-state', 'blank');
    [3, 2, 1].forEach(function (n, k) {
      later(function () { count.setAttribute('data-n', String(n)); f.setAttribute('data-state', 'count'); }, 250 + k * 330);
    });
    later(function () { f.setAttribute('data-state', 'flash'); }, 1250);
    later(function () { f.setAttribute('data-state', 'dev'); }, 1500);
    later(function () { shoot(i + 1); }, 1900);
  }
  function cycle() {
    if (paused() || document.hidden || !stripVisible) { stopStrip(); return; }
    running = true;
    // refotografa um fotograma de cada vez: os outros continuam revelados
    later(function () { shoot(0); }, 600);
  }
  function syncStrip() {
    if (!frames.length) return;
    if (paused() || document.hidden || !stripVisible) stopStrip();
    else if (!running) cycle();
  }
  if (strip && hasIO) {
    new IntersectionObserver(function (entries) {
      stripVisible = entries[0].isIntersecting;
      syncStrip();
    }, { threshold: 0.2 }).observe(strip);
  }

  // ---------- Botão de pausa das animações ----------
  var motionBtn = document.querySelector('[data-motion-toggle]');
  function syncMotionUi() {
    if (!motionBtn) return;
    var p = root.classList.contains('motion-paused');
    motionBtn.setAttribute('aria-pressed', p ? 'true' : 'false');
    var label = motionBtn.querySelector('[data-motion-label]');
    if (label) label.textContent = p ? 'Retomar animações' : 'Pausar animações';
  }
  if (motionBtn) {
    motionBtn.addEventListener('click', function () {
      var p = !root.classList.contains('motion-paused');
      root.classList.toggle('motion-paused', p);
      store('doublea-movimento', p ? 'pausa' : 'normal');
      syncMotionUi(); syncLoops(); syncStrip(); syncCuts();
    });
    syncMotionUi();
  }
  document.addEventListener('visibilitychange', function () { syncLoops(); syncStrip(); syncCuts(); });

  // ---------- Saído da cadeira: vídeos que só carregam e tocam quando visíveis ----------
  var cutsEl = document.querySelector('[data-cuts]');
  var cutFrames = cutsEl ? Array.prototype.slice.call(cutsEl.querySelectorAll('.cuts__frame')) : [];
  var cutVisible = new Set();
  function syncCuts() {
    cutFrames.forEach(function (btn) {
      var v = btn.querySelector('video');
      var want = !paused() && !document.hidden && cutVisible.has(btn) && !btn.classList.contains('is-user-stopped');
      if (want && v.paused) { var p = v.play(); if (p && p.catch) p.catch(function () {}); }
      else if (!want && !v.paused) v.pause();
      btn.classList.toggle('is-stopped', !want);
    });
  }
  if (cutFrames.length && hasIO) {
    var cio = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) cutVisible.add(e.target); else cutVisible.delete(e.target); });
      syncCuts();
    }, { threshold: 0.35 });
    cutFrames.forEach(function (btn) {
      cio.observe(btn);
      btn.addEventListener('click', function () { btn.classList.toggle('is-user-stopped'); syncCuts(); });
    });
  }

  // ---------- Folha de contactos: negativos que se revelam ----------
  var sheet = document.querySelector('[data-contact]');
  if (sheet && hasIO && !reduceMotion) {
    var cells = Array.prototype.slice.call(sheet.querySelectorAll('.contact__frame'));
    // passa a negativo pouco antes de entrar no ecrã (a página nunca esconde as fotos por omissão)
    new IntersectionObserver(function (entries, obs) {
      if (!entries[0].isIntersecting || sheet.classList.contains('is-in')) return;
      obs.disconnect();
      cells.forEach(function (c) { c.classList.add('is-negative'); });
    }, { rootMargin: '0px 0px 35% 0px' }).observe(sheet);
    new IntersectionObserver(function (entries, obs) {
      if (!entries[0].isIntersecting) return;
      obs.disconnect();
      sheet.classList.add('is-in');
      cells.forEach(function (c, i) { setTimeout(function () { c.classList.remove('is-negative'); }, 300 + i * 260); });
    }, { threshold: 0.25 }).observe(sheet);
    cells.forEach(function (c) {
      c.addEventListener('click', function () {
        c.classList.add('is-negative');
        setTimeout(function () { c.classList.remove('is-negative'); }, 260);
      });
    });
  }

  // ---------- Cabeçalho que se recolhe ao descer ----------
  var lastY = window.scrollY, ticking = false;
  function onScroll() {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(function () {
      ticking = false;
      var y = window.scrollY;
      if (header && !reduceMotion && !navOpen && !header.contains(document.activeElement)) {
        if (y > lastY && y > 180) header.classList.add('is-hidden');
        else if (y < lastY) header.classList.remove('is-hidden');
      }
      lastY = y;
    });
  }
  window.addEventListener('scroll', onScroll, { passive: true });

  // ---------- Confirmação antes de ações irreversíveis ----------
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
})();
