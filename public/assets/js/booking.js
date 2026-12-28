// DoubleA — assistente de marcação.
// A disponibilidade vem sempre do servidor; esta camada só guia o cliente e repete validações
// para dar mensagens imediatas. O servidor volta a validar tudo antes de guardar.
(function () {
  'use strict';

  var root = document.querySelector('[data-booking]');
  if (!root) return;

  var API = root.getAttribute('data-api');
  var STORE_KEY = 'doublea-marcacao-v1';
  var TZ = 'Europe/Lisbon';
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var STEP_TITLES = { services: 'O que vais fazer?', staff: 'Com quem?', when: 'Quando?', details: 'Os teus dados', review: 'Confirmar' };

  var cfg = null;
  var state = load() || { services: [], staff: 'any', date: null, time: null, details: { name: '', phone: '', email: '', notes: '' }, step: 'services' };
  var view = { daysFrom: null, days: [], slots: [], loadingDays: false, loadingSlots: false, submitting: false, result: null };

  // ---------- utilitários ----------
  function $(sel, ctx) { return (ctx || root).querySelector(sel); }
  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
  function h(tag, attrs, children) {
    var el = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === 'class') el.className = v;
      else if (k === 'text') el.textContent = v;
      else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
      else el.setAttribute(k, v === true ? '' : v);
    });
    (children || []).forEach(function (c) {
      if (c === null || c === undefined || c === false) return;
      el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return el;
  }
  function svgCheck() {
    var ns = 'http://www.w3.org/2000/svg';
    var s = document.createElementNS(ns, 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true');
    var p = document.createElementNS(ns, 'path'); p.setAttribute('d', 'M5 12.5l4.5 4.5L19 7.5'); s.appendChild(p);
    return s;
  }
  function save() { try { sessionStorage.setItem(STORE_KEY, JSON.stringify(state)); } catch (e) { /* modo privado */ } }
  function load() {
    try {
      var s = JSON.parse(sessionStorage.getItem(STORE_KEY));
      return s && s.step !== 'done' ? s : null;
    } catch (e) { return null; }
  }
  function clearStore() { try { sessionStorage.removeItem(STORE_KEY); } catch (e) { /* */ } }

  function money(cents) {
    var v = cents / 100;
    return v.toLocaleString('pt-PT', { minimumFractionDigits: cents % 100 ? 2 : 0, maximumFractionDigits: 2 }) + ' €';
  }
  function dur(min) {
    if (min < 60) return min + ' min';
    var hh = Math.floor(min / 60), m = min % 60;
    return m ? hh + ' h ' + m + ' min' : hh + ' h';
  }
  function dateObj(iso) { var p = iso.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2], 12)); }
  function addDays(iso, n) { var d = dateObj(iso); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function fmt(iso, opts) { return new Intl.DateTimeFormat('pt-PT', Object.assign({ timeZone: 'UTC' }, opts)).format(dateObj(iso)); }
  function longDate(iso) { return fmt(iso, { weekday: 'long', day: 'numeric', month: 'long' }); }
  function shortDate(iso) { return fmt(iso, { weekday: 'short', day: 'numeric', month: 'short' }).replace(/\./g, ''); }

  function api(path, opts) {
    opts = opts || {};
    // Versão GitHub Pages: os pedidos vão para o Supabase (assets/js/pages.js). Na HostGator não existe.
    if (window.DoubleaApi) return window.DoubleaApi(path, opts);
    var headers = { 'Accept': 'application/json' };
    if (opts.body) { headers['Content-Type'] = 'application/json'; headers['X-CSRF-Token'] = cfg ? cfg.csrf : ''; }
    return fetch(API + path, { method: opts.method || 'GET', headers: headers, body: opts.body ? JSON.stringify(opts.body) : undefined, credentials: 'same-origin' })
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (data) { return { status: res.status, ok: res.ok, data: data }; });
      });
  }

  // ---------- dados derivados ----------
  function selectedServices() {
    if (!cfg) return [];
    return state.services.map(function (id) { return cfg.services.find(function (s) { return s.id === id; }); }).filter(Boolean);
  }
  function totals() {
    var list = selectedServices();
    return {
      duration: list.reduce(function (a, s) { return a + s.duration; }, 0),
      price: list.reduce(function (a, s) { return a + s.price; }, 0),
      priceFrom: list.some(function (s) { return s.priceFrom; }),
      count: list.length,
    };
  }
  function eligibleStaff() {
    if (!cfg || !cfg.staffSelection) return [];
    return cfg.staff.filter(function (p) { return state.services.every(function (id) { return p.services.indexOf(id) !== -1; }); });
  }
  function steps() {
    var s = ['services'];
    if (cfg && cfg.staffSelection && eligibleStaff().length > 1) s.push('staff');
    s.push('when', 'details', 'review');
    return s;
  }
  function staffLabel() {
    if (state.staff === 'any') return 'Sem preferência';
    var p = cfg && cfg.staff.find(function (x) { return String(x.id) === String(state.staff); });
    return p ? p.name : 'Sem preferência';
  }

  // ---------- navegação ----------
  function goTo(step, opts) {
    opts = opts || {};
    var list = steps();
    if (step !== 'done' && list.indexOf(step) === -1) step = list[0];
    // não deixar saltar passos sem os anteriores completos
    if (step !== 'done') {
      for (var i = 0; i < list.indexOf(step); i++) {
        if (!stepComplete(list[i])) { step = list[i]; break; }
      }
    }
    state.step = step;
    // depois de concluir não se guarda nada: a próxima marcação começa do início
    if (step !== 'done') save();
    $all('[data-panel]').forEach(function (p) {
      var on = p.getAttribute('data-panel') === step;
      p.hidden = !on;
      p.classList.toggle('is-entering', on && !reduceMotion);
    });
    if (step === 'services') renderServices();
    if (step === 'staff') renderStaff();
    if (step === 'when') enterWhen();
    if (step === 'details') fillDetails();
    if (step === 'review') renderReview();
    renderChrome();
    if (opts.push !== false) {
      var url = new URL(window.location.href);
      url.searchParams.set('passo', step);
      url.searchParams.delete('servico');
      url.searchParams.delete('data');
      url.searchParams.delete('hora');
      history[opts.replace ? 'replaceState' : 'pushState']({ step: step }, '', url);
    }
    if (opts.focus !== false) {
      var title = $('[data-panel="' + step + '"] .panel__title') || $('[data-panel="done"] h2');
      if (title) title.focus({ preventScroll: true });
      var top = root.getBoundingClientRect().top + window.scrollY - 80;
      if (window.scrollY > top) window.scrollTo({ top: top, behavior: reduceMotion ? 'auto' : 'smooth' });
    }
  }
  function stepComplete(step) {
    if (step === 'services') return state.services.length > 0;
    if (step === 'staff') return true;
    if (step === 'when') return !!(state.date && state.time);
    if (step === 'details') return Object.keys(validateDetails(state.details)).length === 0;
    return true;
  }

  window.addEventListener('popstate', function (e) {
    if (view.result) return; // depois de confirmar, não voltar ao formulário
    var step = (e.state && e.state.step) || new URL(window.location.href).searchParams.get('passo') || 'services';
    goTo(step, { push: false });
  });

  // ---------- barra de resumo e progresso ----------
  function renderChrome() {
    var list = steps();
    var idx = list.indexOf(state.step);
    var done = state.step === 'done';
    $('[data-progress-text]').textContent = done ? 'Marcação concluída' : 'Passo ' + (idx + 1) + ' de ' + list.length + ': ' + STEP_TITLES[state.step];
    // progresso como tira de fotogramas: um por passo (o número de passos varia)
    var framesEl = $('[data-progress-frames]');
    if (framesEl) {
      if (framesEl.children.length !== list.length) {
        framesEl.textContent = '';
        list.forEach(function () { framesEl.appendChild(document.createElement('li')); });
      }
      Array.prototype.forEach.call(framesEl.children, function (li, i) {
        var isDone = done || i < idx;
        if (isDone && !li.classList.contains('is-done')) li.classList.add('is-done');
        if (!isDone) li.classList.remove('is-done');
        li.classList.toggle('is-current', !done && i === idx);
      });
    }

    var t = totals();
    var summary = $('[data-summary]');
    summary.classList.toggle('is-hidden', done);
    var line = t.count === 0 ? 'Nenhum serviço escolhido' : (t.count === 1 ? selectedServices()[0].name : t.count + ' serviços') + ', ' + dur(t.duration);
    var sub = t.count === 0 ? 'Escolhe pelo menos um serviço' : 'Total ' + (t.priceFrom ? 'desde ' : '') + money(t.price);
    if (state.date && state.time && list.indexOf(state.step) >= list.indexOf('when')) sub += ' | ' + shortDate(state.date) + ', ' + state.time;
    var lineEl = $('[data-summary-line]');
    if (lineEl.textContent !== line && !reduceMotion) {
      lineEl.classList.remove('bump');
      void lineEl.offsetWidth; // reinicia a animação
      lineEl.classList.add('bump');
    }
    lineEl.textContent = line;
    $('[data-summary-sub]').textContent = sub;

    var back = $('[data-back]');
    back.hidden = idx <= 0 || done;
    var next = $('[data-next]');
    next.textContent = state.step === 'review' ? (view.submitting ? 'A confirmar…' : 'Confirmar marcação') : 'Continuar';
    next.disabled = view.submitting || (state.step === 'services' && t.count === 0) || (state.step === 'when' && !(state.date && state.time));
    next.setAttribute('aria-busy', view.submitting ? 'true' : 'false');
  }

  $('[data-back]').addEventListener('click', function () {
    var list = steps();
    var idx = list.indexOf(state.step);
    if (idx > 0) goTo(list[idx - 1]);
  });
  $('[data-next]').addEventListener('click', function () {
    hideGlobalError();
    var list = steps();
    var idx = list.indexOf(state.step);
    if (state.step === 'services' && state.services.length === 0) {
      showFieldError('services', 'Escolhe pelo menos um serviço.');
      return;
    }
    if (state.step === 'details') {
      readDetails();
      var errs = validateDetails(state.details);
      showDetailErrors(errs);
      if (Object.keys(errs).length) {
        var first = $('[aria-invalid="true"]');
        if (first) first.focus();
        return;
      }
    }
    if (state.step === 'review') { submit(); return; }
    if (idx < list.length - 1) goTo(list[idx + 1]);
  });

  function showGlobalError(msg, retry) {
    var box = $('[data-global-error]');
    box.textContent = '';
    box.appendChild(h('p', { text: msg }));
    if (retry) box.appendChild(h('button', { class: 'btn btn--line-dark btn--sm', type: 'button', onclick: retry, text: 'Tentar novamente' }));
    box.hidden = false;
  }
  function hideGlobalError() { $('[data-global-error]').hidden = true; }
  function showFieldError(field, msg) {
    var el = $('[data-error-for="' + field + '"]');
    if (!el) return;
    el.textContent = msg || '';
    el.hidden = !msg;
  }

  // ---------- passo 1: serviços ----------
  function renderServices() {
    var box = $('[data-services]');
    box.textContent = '';
    if (!cfg.services.length) {
      box.appendChild(h('div', { class: 'slots__empty' }, [h('strong', { text: 'Ainda não há serviços disponíveis para marcação online.' }), 'Contacta a barbearia para marcar.']));
      return;
    }
    cfg.services.forEach(function (s) {
      var on = state.services.indexOf(s.id) !== -1;
      var btn = h('button', {
        type: 'button', class: 'choice', 'aria-pressed': on ? 'true' : 'false',
        onclick: function () { toggleService(s.id); },
      }, [
        h('span', { class: 'choice__check', 'aria-hidden': 'true' }, [svgCheck()]),
        h('span', { class: 'choice__name', text: s.name }),
        h('span', { class: 'choice__price', text: s.priceLabel }),
        s.description ? h('span', { class: 'choice__desc', text: s.description }) : null,
        h('span', { class: 'choice__meta' }, [h('span', { text: s.durationLabel }), s.placeholder ? h('span', { class: 'tag-tbd', text: 'Provisório' }) : null]),
      ]);
      box.appendChild(btn);
    });
  }
  function toggleService(id) {
    var i = state.services.indexOf(id);
    if (i === -1) {
      if (state.services.length >= cfg.maxServices) {
        showFieldError('services', 'Podes escolher até ' + cfg.maxServices + ' serviços numa marcação.');
        return;
      }
      state.services.push(id);
    } else {
      state.services.splice(i, 1);
    }
    showFieldError('services', '');
    // a duração mudou: a hora escolhida pode já não servir
    state.time = null;
    if (state.staff !== 'any' && eligibleStaff().every(function (p) { return String(p.id) !== String(state.staff); })) state.staff = 'any';
    save();
    var btn = $all('[data-services] .choice')[cfg.services.findIndex(function (s) { return s.id === id; })];
    if (btn) btn.setAttribute('aria-pressed', i === -1 ? 'true' : 'false');
    renderChrome();
  }

  // ---------- passo 2: profissional ----------
  function renderStaff() {
    var box = $('[data-staff]');
    box.textContent = '';
    var options = [{ id: 'any', name: 'Sem preferência', role: 'Atribuímos o primeiro profissional livre na hora que escolheres.' }].concat(eligibleStaff());
    options.forEach(function (p, i) {
      var on = String(state.staff) === String(p.id);
      var initials = p.id === 'any' ? '?' : p.name.split(/\s+/).map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase();
      box.appendChild(h('button', {
        type: 'button', role: 'radio', class: 'choice choice--radio', 'aria-checked': on ? 'true' : 'false', tabindex: on || (i === 0 && !options.some(function (o) { return String(o.id) === String(state.staff); })) ? '0' : '-1',
        'data-value': String(p.id),
        onclick: function () { selectStaff(p.id); },
        onkeydown: radioKeys,
      }, [
        h('span', { class: 'choice__avatar', 'aria-hidden': 'true', text: initials }),
        h('span', { class: 'choice__name', text: p.name }),
        h('span', { class: 'choice__check', 'aria-hidden': 'true' }, [svgCheck()]),
        p.role ? h('span', { class: 'choice__desc', text: p.role }) : null,
        p.placeholder ? h('span', { class: 'choice__meta' }, [h('span', { class: 'tag-tbd', text: 'Exemplo provisório' })]) : null,
      ]));
    });
  }
  function selectStaff(id) {
    if (String(state.staff) !== String(id)) { state.staff = id; state.time = null; }
    save();
    $all('[data-staff] .choice').forEach(function (b) {
      var on = b.getAttribute('data-value') === String(id);
      b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
    });
    renderChrome();
  }
  // setas do teclado num grupo de opções (padrão WAI-ARIA radiogroup)
  function radioKeys(e) {
    var keys = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 };
    if (!(e.key in keys)) return;
    e.preventDefault();
    var group = $all('[role="radio"]:not([disabled])', e.currentTarget.parentNode);
    var i = group.indexOf(e.currentTarget);
    var next = group[(i + keys[e.key] + group.length) % group.length];
    next.focus();
    next.click();
  }

  // ---------- passos 3 e 4: data e hora ----------
  function query(extra) {
    var q = 'services=' + encodeURIComponent(state.services.join(',')) + '&staff=' + encodeURIComponent(cfg.staffSelection ? String(state.staff) : 'any');
    return q + (extra || '');
  }
  function enterWhen() {
    $('[data-total-duration]').textContent = dur(totals().duration);
    if (!view.daysFrom) view.daysFrom = state.date && state.date >= cfg.today ? weekStartFor(state.date) : cfg.today;
    loadDays();
  }
  function weekStartFor(iso) {
    // janela que começa em hoje e avança de 7 em 7 dias
    var diff = Math.round((dateObj(iso) - dateObj(cfg.today)) / 86400000);
    return addDays(cfg.today, Math.floor(diff / 7) * 7);
  }
  var daysReq = 0;
  function loadDays() {
    var my = ++daysReq;
    var strip = $('[data-dates]');
    view.loadingDays = true;
    strip.setAttribute('aria-busy', 'true');
    strip.textContent = '';
    for (var i = 0; i < 7; i++) strip.appendChild(h('div', { class: 'day skeleton', 'aria-hidden': 'true' }));
    $('[data-slots]').textContent = '';
    $('[data-slots]').appendChild(h('div', { class: 'skeleton skeleton--slots', 'aria-hidden': 'true' }));
    api('/dias?' + query('&from=' + view.daysFrom + '&days=14')).then(function (r) {
      if (my !== daysReq) return;
      view.loadingDays = false;
      strip.removeAttribute('aria-busy');
      if (!r.ok) { daysError(r); return; }
      view.days = r.data.days;
      renderDays();
      var current = state.date && view.days.find(function (d) { return d.date === state.date && d.slots > 0; });
      if (!current) {
        var firstFree = view.days.find(function (d) { return d.slots > 0; });
        if (firstFree) { state.date = firstFree.date; state.time = null; save(); renderDays(); }
        else { state.date = null; state.time = null; save(); }
      }
      if (state.date) loadSlots(); else renderNoDays();
      renderChrome();
    }).catch(function () { if (my === daysReq) daysError({}); });
  }
  function daysError(r) {
    $('[data-dates]').textContent = '';
    $('[data-slots]').textContent = '';
    showGlobalError((r.data && r.data.message) || 'Não foi possível carregar os dias disponíveis. Verifica a ligação à internet.', function () { hideGlobalError(); loadDays(); });
  }
  function renderDays() {
    var strip = $('[data-dates]');
    strip.textContent = '';
    var maxDate = addDays(cfg.today, cfg.maxAdvanceDays);
    view.days.forEach(function (d) {
      var on = d.date === state.date;
      var disabled = d.slots === 0;
      var label = longDate(d.date) + (disabled ? (d.open ? ', sem horas livres' : ', fechado') : ', ' + d.slots + (d.slots === 1 ? ' hora livre' : ' horas livres'));
      strip.appendChild(h('button', {
        type: 'button', role: 'radio', class: 'day', 'aria-checked': on ? 'true' : 'false', 'aria-label': label,
        disabled: disabled, tabindex: on ? '0' : '-1', 'data-value': d.date,
        onclick: function () { selectDate(d.date); }, onkeydown: radioKeys,
      }, [
        h('span', { class: 'day__wd', text: fmt(d.date, { weekday: 'short' }).replace('.', '') }),
        h('span', { class: 'day__num', text: String(+d.date.slice(8)) }),
        h('span', { class: 'day__mon', text: fmt(d.date, { month: 'short' }).replace('.', '') }),
      ]));
    });
    if (!strip.querySelector('[tabindex="0"]')) { var f = strip.querySelector('.day:not([disabled])'); if (f) f.tabIndex = 0; }
    $('[data-dates-prev]').disabled = view.daysFrom <= cfg.today;
    $('[data-dates-next]').disabled = addDays(view.daysFrom, 14) > maxDate;
    var sel = strip.querySelector('[aria-checked="true"]');
    if (sel && sel.scrollIntoView) sel.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
  $('[data-dates-prev]').addEventListener('click', function () {
    var from = addDays(view.daysFrom, -7);
    view.daysFrom = from < cfg.today ? cfg.today : from;
    loadDays();
  });
  $('[data-dates-next]').addEventListener('click', function () { view.daysFrom = addDays(view.daysFrom, 7); loadDays(); });

  function renderNoDays() {
    var box = $('[data-slots]');
    box.textContent = '';
    box.appendChild(h('div', { class: 'slots__empty' }, [
      h('strong', { text: 'Sem horas livres nestes dias.' }),
      'Experimenta os dias seguintes' + (cfg.staffSelection && state.staff !== 'any' ? ', ou escolhe "Sem preferência" no profissional.' : '.'),
    ]));
  }
  function selectDate(iso) {
    if (state.date !== iso) { state.date = iso; state.time = null; save(); }
    $all('[data-dates] .day').forEach(function (b) {
      var on = b.getAttribute('data-value') === iso;
      b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
    });
    loadSlots();
    renderChrome();
  }
  var slotsReq = 0;
  function loadSlots() {
    var my = ++slotsReq;
    var box = $('[data-slots]');
    box.setAttribute('aria-busy', 'true');
    box.textContent = '';
    box.appendChild(h('div', { class: 'skeleton skeleton--slots', 'aria-hidden': 'true' }));
    api('/horarios?' + query('&date=' + state.date)).then(function (r) {
      if (my !== slotsReq) return;
      box.removeAttribute('aria-busy');
      if (!r.ok) {
        box.textContent = '';
        showGlobalError((r.data && r.data.message) || 'Não foi possível carregar as horas.', function () { hideGlobalError(); loadSlots(); });
        return;
      }
      view.slots = r.data.slots.map(function (s) { return s.time; });
      if (state.time && view.slots.indexOf(state.time) === -1) { state.time = null; save(); }
      renderSlots();
      renderChrome();
    }).catch(function () {
      if (my !== slotsReq) return;
      box.textContent = '';
      showGlobalError('Não foi possível carregar as horas. Verifica a ligação à internet.', function () { hideGlobalError(); loadSlots(); });
    });
  }
  function renderSlots() {
    var box = $('[data-slots]');
    box.textContent = '';
    if (!view.slots.length) {
      box.appendChild(h('div', { class: 'slots__empty' }, [h('strong', { text: 'Já não há horas livres neste dia.' }), 'Escolhe outro dia.']));
      return;
    }
    box.appendChild(h('p', { class: 'visually-hidden', text: 'Horas livres em ' + longDate(state.date) }));
    var groups = [['Manhã', function (t) { return t < '12:00'; }], ['Tarde', function (t) { return t >= '12:00' && t < '17:00'; }], ['Fim do dia', function (t) { return t >= '17:00'; }]];
    var hasFocus = view.slots.indexOf(state.time) !== -1;
    groups.forEach(function (g, gi) {
      var times = view.slots.filter(g[1]);
      if (!times.length) return;
      var id = 'slots-g' + gi;
      var grid = h('div', { class: 'slots__grid', role: 'radiogroup', 'aria-labelledby': id });
      times.forEach(function (t) {
        var on = t === state.time;
        var focusable = on || (!hasFocus && t === view.slots[0]);
        grid.appendChild(h('button', {
          type: 'button', role: 'radio', class: 'slot', 'aria-checked': on ? 'true' : 'false', tabindex: focusable ? '0' : '-1',
          'data-value': t, 'aria-label': t + ', ' + longDate(state.date),
          onclick: function () { selectTime(t); }, onkeydown: radioKeys, text: t,
        }));
      });
      box.appendChild(h('div', { class: 'slots__group' }, [h('p', { class: 'slots__label', id: id, text: g[0] }), grid]));
    });
  }
  function selectTime(t) {
    state.time = t;
    save();
    $all('[data-slots] .slot').forEach(function (b) {
      var on = b.getAttribute('data-value') === t;
      b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
    });
    renderChrome();
  }

  // ---------- passo 5: dados ----------
  var form = $('[data-details-form]');
  function fillDetails() {
    ['name', 'phone', 'email', 'notes'].forEach(function (k) { form.elements[k].value = state.details[k] || ''; });
  }
  function readDetails() {
    ['name', 'phone', 'email', 'notes'].forEach(function (k) { state.details[k] = form.elements[k].value; });
    save();
  }
  function normPhone(p) { p = p.replace(/[\s\-.()]/g, ''); if (p.indexOf('00') === 0) p = '+' + p.slice(2); return p; }
  function validateDetails(d) {
    var e = {};
    var name = (d.name || '').trim();
    if (!name) e.name = 'Indica o teu nome.';
    else if (name.length < 2 || name.length > 80) e.name = 'O nome deve ter entre 2 e 80 caracteres.';
    else if (!/^[\p{L}\p{M}' .-]+$/u.test(name)) e.name = 'Usa apenas letras, espaços, hífenes ou apóstrofos.';
    var phone = normPhone((d.phone || '').trim());
    if (!phone) e.phone = 'Indica o teu número de telemóvel.';
    else if (!/^(\+?351)?9[1236]\d{7}$/.test(phone)) e.phone = 'Indica um telemóvel português: 9 dígitos começados por 91, 92, 93 ou 96 (ex.: 912 345 678).';
    var email = (d.email || '').trim();
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) e.email = 'Este email não parece válido. Confirma o formato, por exemplo nome@email.pt.';
    if ((d.notes || '').length > 500) e.notes = 'A nota pode ter até 500 caracteres.';
    return e;
  }
  function showDetailErrors(errs) {
    ['name', 'phone', 'email', 'notes'].forEach(function (k) {
      var input = form.elements[k];
      if (errs[k]) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
      showFieldError(k, errs[k] || '');
    });
  }
  form.addEventListener('input', function (e) {
    var k = e.target.name;
    if (!k || k === 'website') return;
    state.details[k] = e.target.value;
    save();
    if (e.target.getAttribute('aria-invalid') === 'true') {
      var err = validateDetails(state.details)[k];
      if (!err) { e.target.removeAttribute('aria-invalid'); showFieldError(k, ''); }
    }
  });
  form.addEventListener('focusout', function (e) {
    var k = e.target.name;
    if (!k || k === 'website' || !e.target.value) return;
    var err = validateDetails(state.details)[k];
    if (err) { e.target.setAttribute('aria-invalid', 'true'); showFieldError(k, err); }
  });
  form.addEventListener('submit', function (e) { e.preventDefault(); $('[data-next]').click(); });

  // ---------- passo 6: rever ----------
  function reviewRow(label, value, editStep) {
    return h('div', { class: 'review__row' }, [
      h('span', { class: 'review__label', text: label }),
      typeof value === 'string' ? h('span', { class: 'review__value', text: value }) : value,
      editStep ? h('button', { type: 'button', class: 'review__edit', onclick: function () { goTo(editStep); }, 'aria-label': 'Alterar ' + label.toLowerCase(), text: 'Alterar' }) : null,
    ]);
  }
  function renderReview() {
    var box = $('[data-review]');
    box.textContent = '';
    var t = totals();
    var svcList = h('div', { class: 'review__value' }, selectedServices().map(function (s) {
      return h('div', { class: 'review__svc' }, [h('span', { text: s.name + ' (' + s.durationLabel + ')' }), h('span', { text: s.priceLabel })]);
    }));
    box.appendChild(reviewRow('Serviços', svcList, 'services'));
    if (steps().indexOf('staff') !== -1) box.appendChild(reviewRow('Profissional', staffLabel(), 'staff'));
    box.appendChild(reviewRow('Data e hora', longDate(state.date) + ', às ' + state.time + ' (duração ' + dur(t.duration) + ')', 'when'));
    var d = state.details;
    box.appendChild(reviewRow('Os teus dados', [d.name.trim(), d.phone.trim(), d.email.trim()].filter(Boolean).join(', '), 'details'));
    if (d.notes.trim()) box.appendChild(reviewRow('Nota', d.notes.trim(), 'details'));
    box.appendChild(h('div', { class: 'review__total' }, [h('span', { text: 'Total a pagar na barbearia' }), h('strong', { text: (t.priceFrom ? 'desde ' : '') + money(t.price) })]));

    var pol = $('[data-policy]');
    pol.textContent = '';
    pol.appendChild(h('h2', { text: 'Antes de confirmar' }));
    pol.appendChild(h('p', { text: 'Cancelamento: ' + (cfg.policies.cancellation || 'regras a definir pela barbearia.') }));
    if (cfg.policies.late) pol.appendChild(h('p', { text: 'Atrasos: ' + cfg.policies.late }));
    pol.appendChild(h('p', { text: 'Não pedimos dados de pagamento. O pagamento é feito na barbearia.' }));
    if (hasPush() && window.DoubleaPush.canAsk()) pol.appendChild(h('p', { text: 'Ao confirmares, permite as notificações: recebes aqui a confirmação, um lembrete antes da hora e um aviso se ela mudar.' }));
  }
  function hasPush() { return Boolean(window.DoubleaPush && document.querySelector('[data-push-template]')); }

  function submit() {
    if (view.submitting) return;
    view.submitting = true;
    if (hasPush()) window.DoubleaPush.ask();
    renderChrome();
    hideGlobalError();
    var body = {
      services: state.services,
      staff_id: cfg.staffSelection ? state.staff : 'any',
      date: state.date,
      time: state.time,
      name: state.details.name,
      phone: state.details.phone,
      email: state.details.email,
      notes: state.details.notes,
      website: form.elements.website.value,
    };
    api('', { method: 'POST', body: body }).then(function (r) {
      view.submitting = false;
      if (r.status === 201) { done(r.data); return; }
      handleSubmitError(r);
      renderChrome();
    }).catch(function () {
      view.submitting = false;
      renderChrome();
      showGlobalError('Não foi possível enviar a marcação. Verifica a ligação à internet e tenta novamente. A marcação não ficou registada.');
    });
  }
  function handleSubmitError(r) {
    var data = r.data || {};
    if (r.status === 409) {
      state.time = null;
      save();
      goTo('when');
      showGlobalError(data.message || 'Este horário deixou de estar disponível. Escolhe outra hora.');
      return;
    }
    if (r.status === 419) {
      // sessão expirada: renovar o token e pedir nova confirmação
      refreshConfig().then(function () { showGlobalError('A sessão expirou. Confirma novamente a marcação.'); });
      return;
    }
    if (r.status === 422 && data.errors) {
      var e = data.errors;
      if (e.services) { goTo('services'); showFieldError('services', e.services); return; }
      if (e.staff) { goTo('staff'); showGlobalError(e.staff); return; }
      if (e.slot) { goTo('when'); showGlobalError(e.slot); return; }
      if (e.name || e.phone || e.email || e.notes) { goTo('details'); showDetailErrors(e); return; }
    }
    if (r.status === 429) {
      var msgs = data.errors ? Object.keys(data.errors).map(function (k) { return data.errors[k]; }) : [];
      showGlobalError(msgs[0] || data.message || 'Demasiadas tentativas. Tenta mais tarde.');
      return;
    }
    showGlobalError(data.message || 'Ocorreu um erro inesperado. A marcação não ficou registada; tenta novamente.');
  }

  // ---------- confirmação ----------
  function done(res) {
    view.result = res;
    clearStore();
    var box = $('[data-done]');
    box.textContent = '';
    var pending = res.status === 'pending';
    var manageAbs = new URL(res.manageUrl, window.location.origin).href;
    var copyBtn = h('button', { type: 'button', class: 'btn btn--line-dark btn--sm', text: 'Copiar ligação' });
    var input = h('input', { type: 'text', readonly: true, value: manageAbs, 'aria-label': 'Ligação da tua marcação' });
    copyBtn.addEventListener('click', function () {
      input.select();
      var ok = function () { copyBtn.textContent = 'Ligação copiada'; };
      if (navigator.clipboard) navigator.clipboard.writeText(manageAbs).then(ok, function () { document.execCommand('copy'); ok(); });
      else { document.execCommand('copy'); ok(); }
    });

    var mark = document.querySelector('.brand__mark');
    box.appendChild(h('div', {}, [
      mark ? (function () { var m = mark.cloneNode(true); m.setAttribute('class', 'monogram done__mark' + (reduceMotion ? '' : ' is-drawing')); return m; })() : null,
      h('h2', { class: 'panel__title', tabindex: '-1', text: pending ? 'Pedido de marcação enviado' : 'Marcação feita' }),
      h('p', { class: 'panel__hint', text: pending ? 'A barbearia vai confirmar o teu pedido. Consulta o estado na ligação abaixo.' : 'Está tudo marcado. Até breve.' }),
      h('div', { class: 'ticket' }, [
        h('p', { class: 'status status--' + res.status, text: res.statusLabel }),
        h('p', { class: 'ticket__date', text: res.dateLabel.charAt(0).toUpperCase() + res.dateLabel.slice(1) }),
        h('p', { class: 'ticket__time', text: res.time + '–' + res.endTime }),
        h('dl', { class: 'ticket__list' }, [
          h('div', {}, [h('dt', { text: 'Referência' }), h('dd', { class: 'ref', text: res.reference })]),
          h('div', {}, [h('dt', { text: 'Serviços' }), h('dd', {}, res.services.map(function (s) { return h('span', { class: 'ticket__svc', text: s.name + ' (' + s.durationLabel + ', ' + s.priceLabel + ')' }); }))]),
          h('div', {}, [h('dt', { text: 'Profissional' }), h('dd', { text: res.staff })]),
          h('div', {}, [h('dt', { text: 'Total' }), h('dd', { text: res.totalLabel + ', a pagar na barbearia' })]),
        ]),
      ]),
      h('div', { class: 'next-steps' }, [
        h('h3', { text: 'O que fazer agora' }),
        h('ol', {}, [
          h('li', {}, ['Não precisas de guardar a referência: para consultar' + (res.canCancelOnline ? ' ou cancelar' : '') + ' a marcação, vai a ', h('a', { href: res.lookupUrl, text: 'Consultar marcação' }), ' e indica o teu telemóvel e o teu primeiro nome.']),
          pending ? h('li', { text: 'A marcação fica pendente até a barbearia a confirmar. O estado aparece na mesma ligação.' }) : null,
          res.canCancelOnline ? h('li', { text: 'Se não puderes vir, cancela pela ligação até ' + res.cancelMinHours + ' h antes, para o horário ficar livre.' }) : null,
          h('li', { text: 'O pagamento é feito na barbearia.' }),
        ]),
        h('div', { class: 'manage-link' }, [input, copyBtn]),
      ]),
      pushCard(res),
      h('div', { class: 'done__actions' }, [
        h('a', { class: 'btn btn--gold', href: res.manageUrl, text: 'Ver a minha marcação' }),
        h('a', { class: 'btn btn--line-dark', href: res.icsUrl, text: 'Adicionar ao calendário' }),
        h('a', { class: 'btn btn--line-dark', href: res.lookupUrl, text: 'Consultar marcação' }),
      ]),
    ]));
    goTo('done', { replace: true });
    var url = new URL(window.location.href);
    url.searchParams.delete('passo');
    history.replaceState({ step: 'done' }, '', url);
  }

  // Cartão "Recebe avisos" (pwa.js); não existe na demonstração estática.
  function pushCard(res) {
    var tpl = document.querySelector('[data-push-template]');
    if (!hasPush()) return null;
    var card = tpl.content.firstElementChild.cloneNode(true);
    card.setAttribute('data-csrf', cfg.csrf);
    card.setAttribute('data-ref', res.reference);
    card.setAttribute('data-token', new URL(res.manageUrl, window.location.origin).searchParams.get('t') || '');
    window.DoubleaPush.mount(card);
    return card;
  }

  // ---------- arranque ----------
  function refreshConfig() {
    return api('/config').then(function (r) {
      if (!r.ok) throw new Error('config');
      cfg = r.data;
      return cfg;
    });
  }
  function start() {
    refreshConfig().then(function () {
      // limpar escolhas que já não existem (serviço desativado, profissional removido...)
      var valid = cfg.services.map(function (s) { return s.id; });
      state.services = (state.services || []).filter(function (id) { return valid.indexOf(id) !== -1; });
      if (!cfg.staffSelection || (state.staff !== 'any' && !cfg.staff.some(function (p) { return String(p.id) === String(state.staff); }))) state.staff = 'any';
      if (state.date && state.date < cfg.today) { state.date = null; state.time = null; }
      var pre = parseInt(root.getAttribute('data-preselect'), 10);
      var params = new URL(window.location.href).searchParams;
      var preDate = root.getAttribute('data-pre-date');
      var preTime = root.getAttribute('data-pre-time');
      if (pre && valid.indexOf(pre) !== -1 && preDate && preTime && preDate >= cfg.today) {
        // hora escolhida na página inicial: salta para os dados (o servidor volta a validar a hora)
        state.services = [pre]; state.staff = 'any'; state.date = preDate; state.time = preTime;
        view.daysFrom = null;
        goTo('details', { replace: true, focus: false });
        return;
      }
      if (pre && valid.indexOf(pre) !== -1) {
        if (state.services.indexOf(pre) === -1) { state.services = [pre]; state.time = null; }
        goTo('services', { replace: true, focus: false });
        return;
      }
      goTo(params.get('passo') || state.step || 'services', { replace: true, focus: false });
    }).catch(function () {
      $('[data-progress-text]').textContent = '';
      showGlobalError('Não foi possível carregar a marcação online. Verifica a ligação à internet.', function () { hideGlobalError(); start(); });
    });
  }
  start();
})();
