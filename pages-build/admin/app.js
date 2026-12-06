/*
 * Painel DoubleA — versão GitHub Pages (Supabase Auth + base de dados Supabase).
 * Equivale a app/src/Controllers/AdminController.php. Todas as permissões são
 * garantidas no Supabase (RLS + função is_admin); este ficheiro é só a interface.
 */
(function () {
  'use strict';
  var CFG = window.DOUBLEA_PAGES || {};
  var sb = window.supabase.createClient(CFG.url, CFG.key, { auth: { persistSession: true, autoRefreshToken: true } });
  var TZ = 'Europe/Lisbon';
  var STATUSES = { pending: 'Pendente', confirmed: 'Confirmada', cancelled: 'Cancelada', completed: 'Concluída' };
  var TRANSITIONS = { pending: ['confirmed', 'cancelled', 'completed'], confirmed: ['completed', 'cancelled', 'pending'], completed: ['confirmed'], cancelled: [] };
  var WD = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
  var MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

  // Definições (iguais a app/src/Settings.php)
  var FIELDS = [
    ['business_name', 'text', 'Nome da barbearia', 'negocio', 80],
    ['phone', 'tel', 'Telefone / telemóvel', 'negocio', 20],
    ['email', 'email', 'Email de contacto', 'negocio', 160],
    ['address_line', 'text', 'Morada (rua e número)', 'negocio', 160],
    ['postal_code', 'text', 'Código postal', 'negocio', 12],
    ['city', 'text', 'Localidade', 'negocio', 80],
    ['maps_url', 'url', 'Ligação para o mapa (Google Maps, Apple Maps...)', 'negocio', 500],
    ['directions_note', 'textarea', 'Como chegar / estacionamento', 'negocio', 400],
    ['instagram_url', 'url', 'Instagram (URL)', 'negocio', 300],
    ['facebook_url', 'url', 'Facebook (URL)', 'negocio', 300],
    ['tiktok_url', 'url', 'TikTok (URL)', 'negocio', 300],
    ['payment_note', 'textarea', 'Formas de pagamento aceites no local', 'negocio', 300],
    ['hours_confirmed', 'bool', 'O horário de funcionamento já é o definitivo (retira a etiqueta "provisório")', 'negocio'],
    ['demo_mode', 'bool', 'Mostrar aviso "versão de demonstração com dados provisórios"', 'negocio'],
    ['staff_selection_enabled', 'bool', 'Permitir que o cliente escolha o profissional', 'marcacoes'],
    ['auto_confirm', 'bool', 'Confirmar marcações automaticamente (desligado: ficam pendentes até confirmar no painel)', 'marcacoes'],
    ['slot_step_min', 'int', 'Intervalo entre horários propostos (minutos)', 'marcacoes', 0, 5, 120],
    ['buffer_min', 'int', 'Intervalo de preparação entre marcações (minutos)', 'marcacoes', 0, 0, 60],
    ['min_notice_min', 'int', 'Antecedência mínima para marcar (minutos)', 'marcacoes', 0, 0, 10080],
    ['max_advance_days', 'int', 'Marcações até quantos dias no futuro', 'marcacoes', 0, 1, 365],
    ['allow_customer_cancel', 'bool', 'O cliente pode cancelar online através da ligação da marcação', 'marcacoes'],
    ['cancel_min_hours', 'int', 'Cancelamento online até quantas horas antes', 'marcacoes', 0, 0, 720],
    ['cancellation_policy', 'textarea', 'Regras de cancelamento (texto mostrado ao cliente)', 'marcacoes', 800],
    ['change_policy', 'textarea', 'Regras para alterar uma marcação (texto mostrado ao cliente)', 'marcacoes', 800],
    ['late_policy', 'textarea', 'O que acontece em caso de atraso', 'marcacoes', 600],
    ['controller_name', 'text', 'Entidade responsável pelos dados (nome legal)', 'privacidade', 160],
    ['controller_nif', 'text', 'NIF da entidade responsável', 'privacidade', 20],
    ['privacy_email', 'email', 'Email para pedidos de privacidade (RGPD)', 'privacidade', 160],
    ['data_retention_months', 'int', 'Anonimizar dados de clientes de marcações com mais de (meses)', 'privacidade', 0, 1, 120],
  ];
  var GROUPS = { negocio: 'Dados do negócio', marcacoes: 'Regras de marcação', privacidade: 'Privacidade' };
  var SITE_NOTE = 'As páginas públicas (início e serviços) atualizam automaticamente em até 1 hora. A marcação online usa logo os dados novos.';

  // ---------- utilidades ----------
  var view = document.querySelector('[data-view]');
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function money(c, from) { return (from ? 'desde ' : '') + (c % 100 === 0 ? String(c / 100) : (c / 100).toFixed(2).replace('.', ',')) + ' €'; }
  function dur(m) { if (m < 60) return m + ' min'; var h = Math.floor(m / 60), r = m % 60; return r ? h + ' h ' + r + ' min' : h + ' h'; }
  function parts(date) {
    var o = {};
    new Intl.DateTimeFormat('en-GB', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
      .formatToParts(date).forEach(function (p) { o[p.type] = p.value; });
    return o;
  }
  function localDate(iso) { var p = parts(new Date(iso)); return p.year + '-' + p.month + '-' + p.day; }
  function localTime(iso) { var p = parts(new Date(iso)); return p.hour + ':' + p.minute; }
  function today() { return localDate(new Date().toISOString()); }
  // "Y-m-d" + "HH:MM" em Lisboa -> instante ISO (UTC)
  function lisbonToIso(d, t) {
    var guess = new Date(d + 'T' + (t || '00:00') + ':00Z');
    for (var i = 0; i < 2; i++) {
      var p = parts(guess);
      var asUtc = Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour, +p.minute);
      var want = Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10), +(t || '00:00').slice(0, 2), +(t || '00:00').slice(3, 5));
      guess = new Date(guess.getTime() + (want - asUtc));
    }
    return guess.toISOString();
  }
  function addDays(iso, n) { var d = new Date(iso + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function isoWd(iso) { return ((new Date(iso + 'T12:00:00Z').getUTCDay() + 6) % 7) + 1; }
  function longDate(iso, year) { var d = new Date(iso + 'T12:00:00Z'); var w = isoWd(iso); return WD[w].toLowerCase() + (w <= 5 ? '-feira' : '') + ', ' + d.getUTCDate() + ' de ' + MONTHS[d.getUTCMonth()] + (year === false ? '' : ' de ' + d.getUTCFullYear()); }
  function shortDate(iso) { var d = new Date(iso + 'T12:00:00Z'); return WD[isoWd(iso)].slice(0, 3).toLowerCase() + ', ' + d.getUTCDate() + ' ' + MONTHS[d.getUTCMonth()].slice(0, 3); }
  function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
  function dmyhm(iso) { var p = parts(new Date(iso)); return p.day + '/' + p.month + '/' + p.year + ' ' + p.hour + ':' + p.minute; }
  function parsePrice(v) { v = String(v).replace(/[\s€]/g, '').replace(',', '.'); return /^\d{1,5}(\.\d{1,2})?$/.test(v) ? Math.round(parseFloat(v) * 100) : null; }
  function isPhone(p) { p = String(p).replace(/[\s\-.()]/g, ''); if (p.indexOf('00') === 0) p = '+' + p.slice(2); return /^(\+351)?[239]\d{8}$/.test(p) || /^\+[1-9]\d{7,14}$/.test(p); }
  function qs() { var q = {}; var h = location.hash.split('?')[1] || ''; h.split('&').forEach(function (kv) { if (kv) { var p = kv.split('='); q[decodeURIComponent(p[0])] = decodeURIComponent(p[1] || ''); } }); return q; }
  function qstr(o) { return Object.keys(o).filter(function (k) { return o[k] !== '' && o[k] != null; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o[k]); }).join('&'); }

  var flashBox = document.querySelector('[data-flash]');
  var pendingFlash = null;
  function flash(type, msg, now) {
    var html = '<div class="a-alert a-alert--' + type + '" role="' + (type === 'error' ? 'alert' : 'status') + '">' + esc(msg) + '</div>';
    if (now) flashBox.innerHTML = html; else pendingFlash = html;
  }
  function go(hash, msgType, msg) { if (msg) flash(msgType, msg); if (location.hash === hash) route(); else location.hash = hash; }
  function fail(err) { flash('error', friendly(err), true); window.scrollTo(0, 0); }
  function friendly(err) {
    var m = (err && (err.message || err.error_description)) || String(err || '');
    if (/foreign key/i.test(m)) return 'Não é possível apagar: há marcações associadas. Desativa em vez de apagar.';
    if (/JWT|session|not authenticated/i.test(m)) return 'A sessão terminou. Entra novamente.';
    return 'Não foi possível guardar: ' + m;
  }
  function field(name, label, value, type, opts) {
    opts = opts || {};
    var id = 'f-' + name;
    var attrs = (opts.required ? ' required' : '') + (opts.max ? ' maxlength="' + opts.max + '"' : '') + (opts.extra || '');
    var help = opts.help ? '<p class="a-help" id="' + id + '-help">' + esc(opts.help) + '</p>' : '';
    var desc = opts.help ? ' aria-describedby="' + id + '-help"' : '';
    var input = type === 'textarea'
      ? '<textarea id="' + id + '" name="' + name + '" rows="3"' + attrs + desc + '>' + esc(value) + '</textarea>'
      : '<input id="' + id + '" name="' + name + '" type="' + (type || 'text') + '" value="' + esc(value) + '"' + attrs + desc + '>';
    return '<div class="a-field"><label for="' + id + '">' + esc(label) + '</label>' + input + help + '<p class="a-error" data-err="' + name + '" hidden></p></div>';
  }
  function check(name, label, on) { return '<label class="a-check"><input type="checkbox" name="' + name + '"' + (on ? ' checked' : '') + '> ' + esc(label) + '</label>'; }
  function showErrors(form, errs) {
    form.querySelectorAll('[data-err]').forEach(function (p) { p.hidden = true; p.textContent = ''; });
    var first = null;
    Object.keys(errs).forEach(function (k) {
      var p = form.querySelector('[data-err="' + k + '"]');
      var input = form.elements[k];
      if (p) { p.textContent = errs[k]; p.hidden = false; }
      if (input && input.setAttribute) { input.setAttribute('aria-invalid', 'true'); first = first || input; }
    });
    if (first) first.focus();
    return Object.keys(errs).length === 0;
  }
  function busy(form, on) { form.querySelectorAll('button').forEach(function (b) { b.disabled = on; }); }
  function setNav(key) { document.querySelectorAll('[data-nav-key]').forEach(function (a) { if (a.getAttribute('data-nav-key') === key) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); }); var m = document.querySelector('.a-menu'); if (m) m.open = false; }
  function render(html, title, nav) {
    flashBox.innerHTML = pendingFlash || '';
    pendingFlash = null;
    view.innerHTML = html;
    document.title = (title || 'Painel') + ' | Painel DoubleA';
    setNav(nav);
    var main = document.getElementById('conteudo');
    if (main) main.focus({ preventScroll: true });
  }
  async function q(promise) { var r = await promise; if (r.error) throw r.error; return r.data; }

  // ---------- autenticação ----------
  var me = null;
  function loginView(msg) {
    document.body.classList.add('admin--guest');
    document.querySelector('[data-header]').hidden = true;
    render('<div class="a-login"><h1>Painel ' + esc((CFG.business && CFG.business.name) || 'DoubleA') + '</h1><p class="a-muted">Área reservada à equipa.</p>' +
      (msg ? '<div class="a-alert a-alert--error" role="alert">' + esc(msg) + '</div>' : '') +
      '<form class="a-form" data-login><div class="a-field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" required autofocus></div>' +
      '<div class="a-field"><label for="password">Palavra-passe</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>' +
      '<button class="a-btn a-btn--primary a-btn--block" type="submit">Entrar</button></form>' +
      '<p class="a-muted a-small">Esqueceste a palavra-passe? Pede a quem gere o Supabase para a repor em Authentication &gt; Users.</p></div>', 'Entrar', '');
    var f = view.querySelector('[data-login]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault();
      busy(f, true);
      var r = await sb.auth.signInWithPassword({ email: f.email.value.trim(), password: f.password.value });
      busy(f, false);
      if (r.error) { loginView('Email ou palavra-passe incorretos.'); return; }
      boot();
    });
  }
  async function boot() {
    var s = (await sb.auth.getSession()).data.session;
    if (!s) { loginView(); return; }
    var ok = await sb.rpc('is_admin');
    if (ok.error || ok.data !== true) {
      await sb.auth.signOut();
      loginView('Esta conta não tem acesso ao painel.');
      return;
    }
    me = s.user;
    document.body.classList.remove('admin--guest');
    document.querySelector('[data-header]').hidden = false;
    route();
  }
  document.querySelector('[data-logout]').addEventListener('click', async function () { await sb.auth.signOut(); me = null; location.hash = ''; loginView(); });

  // ---------- agenda ----------
  async function agenda() {
    var p = qs(); var t = today();
    var from = /^\d{4}-\d{2}-\d{2}$/.test(p.de || '') ? p.de : t;
    var to = /^\d{4}-\d{2}-\d{2}$/.test(p.ate || '') && p.ate >= from ? p.ate : from;
    if (to > addDays(from, 61)) to = addDays(from, 61);
    var status = STATUSES[p.estado] ? p.estado : '';
    var staffF = /^\d+$/.test(p.profissional || '') ? p.profissional : '';
    var req = sb.from('bookings').select('id,reference,status,starts_at,ends_at,customer_name,customer_phone,total_price_cents,staff:staff_id(name),booking_services(service_name,position)')
      .gte('starts_at', lisbonToIso(from)).lt('starts_at', lisbonToIso(addDays(to, 1))).order('starts_at').order('id');
    if (status) req = req.eq('status', status);
    if (staffF) req = req.eq('staff_id', +staffF);
    var rows = await q(req);
    var staffList = await q(sb.from('staff').select('id,name').order('sort_order').order('id'));
    var ws = addDays(t, -(isoWd(t) - 1));
    var quick = [['Hoje', t, t], ['Amanhã', addDays(t, 1), addDays(t, 1)], ['Esta semana', ws, addDays(ws, 6)], ['Próximos 7 dias', t, addDays(t, 6)]];
    var byDay = {};
    rows.forEach(function (b) { var d = localDate(b.starts_at); (byDay[d] = byDay[d] || []).push(b); });
    var actions = { confirmed: ['Confirmar', 'a-btn--ok'], completed: ['Concluída', 'a-btn--ok'], cancelled: ['Cancelar', 'a-btn--danger'] };
    var html = '<div class="a-page-head"><h1>Agenda</h1><p class="a-muted">' + esc(from === to ? cap(longDate(from)) : shortDate(from) + ' a ' + shortDate(to)) + ': ' + rows.length + ' marcação(ões)</p></div>';
    html += '<div class="a-quick" role="group" aria-label="Período rápido">' + quick.map(function (x) {
      var on = x[1] === from && x[2] === to;
      return '<a class="a-chip' + (on ? ' is-active' : '') + '" href="#/agenda?' + qstr({ de: x[1], ate: x[2], estado: status, profissional: staffF }) + '"' + (on ? ' aria-current="true"' : '') + '>' + x[0] + '</a>';
    }).join('') + '</div>';
    html += '<form class="a-filters" data-filters><div class="a-field"><label for="de">De</label><input id="de" type="date" name="de" value="' + from + '"></div>' +
      '<div class="a-field"><label for="ate">Até</label><input id="ate" type="date" name="ate" value="' + to + '"></div>' +
      '<div class="a-field"><label for="estado">Estado</label><select id="estado" name="estado"><option value="">Todos</option>' + Object.keys(STATUSES).map(function (k) { return '<option value="' + k + '"' + (k === status ? ' selected' : '') + '>' + STATUSES[k] + '</option>'; }).join('') + '</select></div>' +
      '<div class="a-field"><label for="profissional">Profissional</label><select id="profissional" name="profissional"><option value="">Todos</option>' + staffList.map(function (s) { return '<option value="' + s.id + '"' + (String(s.id) === staffF ? ' selected' : '') + '>' + esc(s.name) + '</option>'; }).join('') + '</select></div>' +
      '<button class="a-btn" type="submit">Ver</button></form>';
    if (!rows.length) html += '<div class="a-empty"><p><strong>Sem marcações neste período.</strong></p><p class="a-muted">Experimenta outro período ou retira os filtros.</p></div>';
    Object.keys(byDay).forEach(function (d) {
      var list = byDay[d];
      html += '<section class="a-day" aria-labelledby="day-' + d + '"><h2 id="day-' + d + '">' + esc(cap(longDate(d, false))) + ' <span class="a-muted">(' + list.length + ')</span></h2><ul class="a-bookings" role="list">';
      list.forEach(function (b) {
        var svc = (b.booking_services || []).sort(function (a, c) { return a.position - c.position; }).map(function (s) { return s.service_name; }).join(', ');
        html += '<li class="a-booking a-booking--' + b.status + '"><div class="a-booking__time"><strong>' + localTime(b.starts_at) + '</strong><span class="a-muted">' + localTime(b.ends_at) + '</span></div>' +
          '<div class="a-booking__main"><a class="a-booking__name" href="#/marcacao/' + b.id + '">' + esc(b.customer_name) + '</a><p class="a-booking__svc">' + esc(svc) + '</p>' +
          '<p class="a-muted a-small">' + esc(b.staff ? b.staff.name : '') + ' | <a href="tel:' + esc(b.customer_phone) + '">' + esc(b.customer_phone) + '</a> | ' + money(b.total_price_cents) + '</p></div>' +
          '<div class="a-booking__side"><span class="a-status a-status--' + b.status + '">' + STATUSES[b.status] + '</span><div class="a-booking__actions">' +
          TRANSITIONS[b.status].filter(function (x) { return actions[x]; }).map(function (x) {
            return '<button class="a-btn a-btn--sm ' + actions[x][1] + '" type="button" data-status="' + x + '" data-id="' + b.id + '" data-name="' + esc(b.customer_name) + '">' + actions[x][0] + '<span class="visually-hidden"> marcação de ' + esc(b.customer_name) + '</span></button>';
          }).join('') + '</div></div></li>';
      });
      html += '</ul></section>';
    });
    render(html, 'Agenda', 'agenda');
    view.querySelector('[data-filters]').addEventListener('submit', function (e) {
      e.preventDefault();
      var f = e.target;
      go('#/agenda?' + qstr({ de: f.de.value, ate: f.ate.value, estado: f.estado.value, profissional: f.profissional.value }));
    });
    bindStatusButtons();
  }
  function bindStatusButtons() {
    view.querySelectorAll('[data-status]').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        var to = btn.getAttribute('data-status');
        if (to === 'cancelled' && !confirm('Cancelar a marcação de ' + btn.getAttribute('data-name') + '? O horário fica livre.')) return;
        btn.disabled = true;
        var r = await sb.rpc('admin_change_status', { p_id: +btn.getAttribute('data-id'), p_to: to });
        if (r.error || (r.data && r.data._status)) { btn.disabled = false; fail(r.error || r.data); return; }
        flash('success', 'Estado atualizado.');
        route();
      });
    });
  }

  // ---------- marcação ----------
  async function booking(id) {
    var b = await q(sb.from('bookings').select('*,staff:staff_id(name),booking_services(service_name,duration_min,price_cents,position)').eq('id', id).maybeSingle());
    if (!b) { render('<div class="a-empty"><p><strong>Marcação não encontrada.</strong></p><p><a href="#/agenda">Voltar à agenda</a></p></div>', 'Marcação', 'agenda'); return; }
    var labels = { confirmed: 'Confirmar', completed: 'Marcar como concluída', cancelled: 'Cancelar marcação', pending: 'Voltar a pendente' };
    var d = localDate(b.starts_at);
    var svcs = (b.booking_services || []).sort(function (a, c) { return a.position - c.position; });
    var html = '<p><a href="#/agenda?' + qstr({ de: d, ate: d }) + '">Voltar à agenda do dia</a></p>' +
      '<div class="a-page-head"><h1>' + esc(b.customer_name) + '</h1><span class="a-status a-status--' + b.status + '">' + STATUSES[b.status] + '</span></div>' +
      '<div class="a-grid-2"><section class="a-card"><h2>Marcação ' + esc(b.reference) + '</h2><dl class="a-dl">' +
      '<dt>Dia</dt><dd>' + esc(cap(longDate(d))) + '</dd><dt>Hora</dt><dd>' + localTime(b.starts_at) + '–' + localTime(b.ends_at) + ' (' + dur(b.total_duration_min) + ')</dd>' +
      '<dt>Profissional</dt><dd>' + esc(b.staff ? b.staff.name : '') + '</dd><dt>Serviços</dt><dd><ul class="a-plain">' +
      svcs.map(function (s) { return '<li>' + esc(s.service_name) + ' <span class="a-muted">(' + dur(s.duration_min) + ', ' + money(s.price_cents) + ')</span></li>'; }).join('') + '</ul></dd>' +
      '<dt>Total</dt><dd>' + money(b.total_price_cents) + '</dd><dt>Criada</dt><dd>' + dmyhm(b.created_at) + ' (' + esc(b.source) + ')</dd>' +
      (b.cancelled_at ? '<dt>Cancelada</dt><dd>' + dmyhm(b.cancelled_at) + ' por ' + (b.cancelled_by === 'customer' ? 'cliente' : 'barbearia') + '</dd>' : '') + '</dl></section>' +
      '<section class="a-card"><h2>Cliente</h2><dl class="a-dl"><dt>Nome</dt><dd>' + esc(b.customer_name) + '</dd>' +
      '<dt>Telemóvel</dt><dd><a href="tel:' + esc(b.customer_phone) + '">' + esc(b.customer_phone) + '</a></dd>' +
      '<dt>Email</dt><dd>' + (b.customer_email ? '<a href="mailto:' + esc(b.customer_email) + '">' + esc(b.customer_email) + '</a>' : '<span class="a-muted">não indicado</span>') + '</dd>' +
      '<dt>Nota do cliente</dt><dd>' + (b.customer_notes ? esc(b.customer_notes).replace(/\n/g, '<br>') : '<span class="a-muted">sem nota</span>') + '</dd></dl></section></div>' +
      '<section class="a-card"><h2>Estado</h2>' + (TRANSITIONS[b.status].length === 0
        ? '<p class="a-muted">Uma marcação cancelada não pode ser reativada. Se o cliente quiser vir, cria uma nova marcação no site.</p>'
        : '<div class="a-actions">' + TRANSITIONS[b.status].map(function (x) {
          return '<button class="a-btn ' + (x === 'cancelled' ? 'a-btn--danger' : (x === 'pending' ? '' : 'a-btn--ok')) + '" type="button" data-status="' + x + '" data-id="' + b.id + '" data-name="' + esc(b.customer_name) + '">' + labels[x] + '</button>';
        }).join('') + '</div><p class="a-muted a-small">O cliente vê o estado atualizado na ligação da marcação. Não é enviada nenhuma mensagem automática.</p>') + '</section>' +
      '<section class="a-card"><h2><label for="admin_notes">Notas internas</label></h2><form class="a-form" data-notes><div class="a-field">' +
      '<textarea id="admin_notes" name="admin_notes" rows="3" maxlength="500" aria-describedby="notes-help">' + esc(b.admin_notes || '') + '</textarea>' +
      '<p class="a-help" id="notes-help">Só a equipa vê estas notas. Não registes dados de saúde ou outros dados sensíveis.</p></div>' +
      '<button class="a-btn" type="submit">Guardar notas</button></form></section>';
    render(html, b.customer_name, 'agenda');
    bindStatusButtons();
    var f = view.querySelector('[data-notes]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault(); busy(f, true);
      try { await q(sb.from('bookings').update({ admin_notes: f.admin_notes.value.trim() || null, updated_at: new Date().toISOString() }).eq('id', b.id)); flash('success', 'Notas guardadas.'); route(); }
      catch (err) { busy(f, false); fail(err); }
    });
  }

  // ---------- serviços ----------
  async function services() {
    var rows = await q(sb.from('services').select('*').order('sort_order').order('id'));
    var html = '<div class="a-page-head"><h1>Serviços</h1><a class="a-btn a-btn--primary" href="#/servicos/novo">Novo serviço</a></div>' +
      '<p class="a-muted">A ordem define como aparecem no site e na marcação. Os serviços marcados como "provisório" mostram essa etiqueta ao público.</p>';
    if (!rows.length) html += '<div class="a-empty"><p><strong>Ainda não há serviços.</strong> Cria o primeiro para que os clientes possam marcar.</p></div>';
    else html += '<div class="a-table-wrap"><table class="a-table"><thead><tr><th scope="col">Serviço</th><th scope="col">Duração</th><th scope="col">Preço</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead><tbody>' +
      rows.map(function (s) {
        return '<tr><th scope="row"><a href="#/servicos/' + s.id + '">' + esc(s.name) + '</a>' + (s.is_featured ? ' <span class="a-tag">Destaque</span>' : '') + (s.is_placeholder ? ' <span class="a-tag a-tag--tbd">Provisório</span>' : '') + '</th>' +
          '<td>' + dur(s.duration_min) + '</td><td>' + money(s.price_cents, s.price_from) + '</td><td>' + (s.is_active ? 'Ativo' : '<span class="a-muted">Inativo</span>') + '</td>' +
          '<td class="a-table__actions"><a class="a-btn a-btn--sm" href="#/servicos/' + s.id + '">Editar<span class="visually-hidden"> ' + esc(s.name) + '</span></a> ' +
          '<button class="a-btn a-btn--sm a-btn--danger" type="button" data-del="' + s.id + '" data-name="' + esc(s.name) + '">Apagar<span class="visually-hidden"> ' + esc(s.name) + '</span></button></td></tr>';
      }).join('') + '</tbody></table></div>';
    render(html, 'Serviços', 'servicos');
    view.querySelectorAll('[data-del]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm('Apagar o serviço "' + b.getAttribute('data-name') + '"? Esta ação não pode ser desfeita. Para o esconder temporariamente, desativa-o em vez de apagar.')) return;
        try { await q(sb.from('services').delete().eq('id', +b.getAttribute('data-del'))); flash('success', 'Serviço apagado. ' + SITE_NOTE); route(); } catch (err) { fail(err); }
      });
    });
  }
  async function serviceForm(id) {
    var s = id === 'novo' ? { name: '', description: '', duration_min: 30, price_cents: 0, price_from: false, is_featured: false, is_active: true, is_placeholder: false, sort_order: 0 }
      : await q(sb.from('services').select('*').eq('id', +id).maybeSingle());
    if (!s) { go('#/servicos', 'error', 'Serviço não encontrado.'); return; }
    var price = s.price_cents % 100 === 0 ? String(s.price_cents / 100) : (s.price_cents / 100).toFixed(2).replace('.', ',');
    render('<p><a href="#/servicos">Voltar aos serviços</a></p><h1>' + (id === 'novo' ? 'Novo serviço' : 'Editar serviço') + '</h1><form class="a-form a-card" data-form novalidate>' +
      field('name', 'Nome', s.name, 'text', { required: true, max: 120 }) +
      field('description', 'Descrição', s.description, 'textarea', { max: 400 }) +
      field('duration_min', 'Duração (minutos)', s.duration_min, 'number', { required: true, extra: ' min="5" max="480" inputmode="numeric"' }) +
      field('price', 'Preço (€)', price, 'text', { required: true, extra: ' inputmode="decimal"', help: 'Exemplo: 15 ou 12,50' }) +
      check('price_from', 'Mostrar como "desde" (preço final depende do caso)', s.price_from) +
      check('is_featured', 'Destacar na página inicial', s.is_featured) +
      check('is_active', 'Ativo (aparece no site e na marcação)', s.is_active) +
      check('is_placeholder', 'Provisório (mostra a etiqueta "provisório")', s.is_placeholder) +
      field('sort_order', 'Ordem', s.sort_order, 'number', { extra: ' inputmode="numeric"', help: 'Números mais baixos aparecem primeiro.' }) +
      '<div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Guardar</button></div></form>', 'Serviço', 'servicos');
    var f = view.querySelector('[data-form]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault();
      var errs = {}; var name = f.name.value.trim(); var d = parseInt(f.duration_min.value, 10); var pc = parsePrice(f.price.value);
      if (!name) errs.name = 'Indica o nome do serviço.';
      if (!(d >= 5 && d <= 480)) errs.duration_min = 'Indica uma duração entre 5 e 480 minutos.';
      if (pc === null) errs.price = 'Indica um preço válido, por exemplo 15 ou 12,50.';
      if (!showErrors(f, errs)) return;
      var row = { name: name, description: f.description.value.trim(), duration_min: d, price_cents: pc, price_from: f.price_from.checked, is_featured: f.is_featured.checked,
        is_active: f.is_active.checked, is_placeholder: f.is_placeholder.checked, sort_order: parseInt(f.sort_order.value, 10) || 0, updated_at: new Date().toISOString() };
      busy(f, true);
      try {
        if (id === 'novo') {
          var created = await q(sb.from('services').insert(row).select('id').single());
          // novo serviço: todos os profissionais ativos passam a fazê-lo (pode ser ajustado em Profissionais)
          var st = await q(sb.from('staff').select('id').eq('is_active', true));
          if (st.length) await q(sb.from('staff_services').insert(st.map(function (x) { return { staff_id: x.id, service_id: created.id }; })));
        } else await q(sb.from('services').update(row).eq('id', +id));
        go('#/servicos', 'success', 'Serviço guardado. ' + SITE_NOTE);
      } catch (err) { busy(f, false); fail(err); }
    });
  }

  // ---------- profissionais ----------
  async function staff() {
    var rows = await q(sb.from('staff').select('*,staff_services(service_id)').order('sort_order').order('id'));
    var html = '<div class="a-page-head"><h1>Profissionais</h1><a class="a-btn a-btn--primary" href="#/profissionais/novo">Novo profissional</a></div>';
    if (!rows.length) html += '<div class="a-empty"><p><strong>Ainda não há profissionais.</strong> Sem profissionais ativos não é possível marcar.</p></div>';
    else html += '<div class="a-table-wrap"><table class="a-table"><thead><tr><th scope="col">Nome</th><th scope="col">Função</th><th scope="col">Serviços</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead><tbody>' +
      rows.map(function (p) {
        return '<tr><th scope="row"><a href="#/profissionais/' + p.id + '">' + esc(p.name) + '</a>' + (p.is_placeholder ? ' <span class="a-tag a-tag--tbd">Provisório</span>' : '') + '</th><td>' + esc(p.role_title) + '</td><td>' + (p.staff_services || []).length + '</td>' +
          '<td>' + (p.is_active ? 'Ativo' : '<span class="a-muted">Inativo</span>') + '</td><td class="a-table__actions"><a class="a-btn a-btn--sm" href="#/profissionais/' + p.id + '">Editar<span class="visually-hidden"> ' + esc(p.name) + '</span></a> ' +
          '<button class="a-btn a-btn--sm a-btn--danger" type="button" data-del="' + p.id + '" data-name="' + esc(p.name) + '">Apagar<span class="visually-hidden"> ' + esc(p.name) + '</span></button></td></tr>';
      }).join('') + '</tbody></table></div>';
    render(html, 'Profissionais', 'profissionais');
    view.querySelectorAll('[data-del]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm('Apagar "' + b.getAttribute('data-name') + '"? Se tiver marcações, não será possível: desativa em vez de apagar.')) return;
        try { await q(sb.from('staff').delete().eq('id', +b.getAttribute('data-del'))); flash('success', 'Profissional apagado.'); route(); } catch (err) { fail(err); }
      });
    });
  }
  async function staffForm(id) {
    var p = id === 'novo' ? { name: '', role_title: '', bio: '', is_active: true, is_placeholder: false, sort_order: 0, staff_services: [] }
      : await q(sb.from('staff').select('*,staff_services(service_id)').eq('id', +id).maybeSingle());
    if (!p) { go('#/profissionais', 'error', 'Profissional não encontrado.'); return; }
    var svcs = await q(sb.from('services').select('id,name,is_active').order('sort_order').order('id'));
    var has = (p.staff_services || []).map(function (x) { return x.service_id; });
    render('<p><a href="#/profissionais">Voltar aos profissionais</a></p><h1>' + (id === 'novo' ? 'Novo profissional' : 'Editar profissional') + '</h1><form class="a-form a-card" data-form novalidate>' +
      field('name', 'Nome', p.name, 'text', { required: true, max: 80 }) +
      field('role_title', 'Função', p.role_title, 'text', { max: 80, help: 'Exemplo: Barbeiro' }) +
      field('bio', 'Apresentação curta', p.bio, 'textarea', { max: 400 }) +
      '<fieldset class="a-fieldset"><legend>Serviços que faz</legend>' + svcs.map(function (s) { return check('svc_' + s.id, s.name + (s.is_active ? '' : ' (inativo)'), has.indexOf(s.id) !== -1); }).join('') + '</fieldset>' +
      check('is_active', 'Ativo (aparece na marcação)', p.is_active) + check('is_placeholder', 'Provisório', p.is_placeholder) +
      field('sort_order', 'Ordem', p.sort_order, 'number', { extra: ' inputmode="numeric"' }) +
      '<div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Guardar</button></div></form>', 'Profissional', 'profissionais');
    var f = view.querySelector('[data-form]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault();
      var name = f.name.value.trim();
      if (!showErrors(f, name ? {} : { name: 'Indica o nome.' })) return;
      var row = { name: name, role_title: f.role_title.value.trim(), bio: f.bio.value.trim(), is_active: f.is_active.checked, is_placeholder: f.is_placeholder.checked, sort_order: parseInt(f.sort_order.value, 10) || 0, updated_at: new Date().toISOString() };
      var chosen = svcs.filter(function (s) { return f['svc_' + s.id].checked; }).map(function (s) { return s.id; });
      busy(f, true);
      try {
        var sid = +id;
        if (id === 'novo') sid = (await q(sb.from('staff').insert(row).select('id').single())).id;
        else await q(sb.from('staff').update(row).eq('id', sid));
        await q(sb.from('staff_services').delete().eq('staff_id', sid));
        if (chosen.length) await q(sb.from('staff_services').insert(chosen.map(function (x) { return { staff_id: sid, service_id: x }; })));
        go('#/profissionais', 'success', 'Profissional guardado.');
      } catch (err) { busy(f, false); fail(err); }
    });
  }

  // ---------- horário ----------
  async function hours() {
    var hs = await q(sb.from('business_hours').select('*').order('weekday'));
    var br = await q(sb.from('breaks').select('*').order('weekday').order('starts_at'));
    var t5 = function (v) { return String(v || '').slice(0, 5); };
    var html = '<div class="a-page-head"><h1>Horário</h1></div><p class="a-muted">Horas de Portugal. Só são propostas marcações dentro do horário e fora das pausas.</p>' +
      '<form class="a-form a-card" data-hours><div class="a-table-wrap"><table class="a-table a-hours"><thead><tr><th scope="col">Dia</th><th scope="col">Aberto</th><th scope="col">Abre</th><th scope="col">Fecha</th></tr></thead><tbody>' +
      hs.map(function (h) {
        return '<tr><th scope="row">' + WD[h.weekday] + '</th><td><input type="checkbox" name="open_' + h.weekday + '" aria-label="' + WD[h.weekday] + ' aberto"' + (h.is_open ? ' checked' : '') + '></td>' +
          '<td><input type="time" name="opens_' + h.weekday + '" value="' + t5(h.opens_at) + '" aria-label="' + WD[h.weekday] + ' abre"></td><td><input type="time" name="closes_' + h.weekday + '" value="' + t5(h.closes_at) + '" aria-label="' + WD[h.weekday] + ' fecha"></td></tr>';
      }).join('') + '</tbody></table></div><p class="a-error" data-err="hours" hidden></p><div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Guardar horário</button></div></form>' +
      '<section class="a-card"><h2>Pausas</h2>' + (br.length ? '<ul class="a-list">' + br.map(function (b) {
        return '<li>' + WD[b.weekday] + ', ' + t5(b.starts_at) + '–' + t5(b.ends_at) + (b.label ? ' <span class="a-muted">(' + esc(b.label) + ')</span>' : '') + ' <button class="a-btn a-btn--sm a-btn--danger" type="button" data-del-break="' + b.id + '">Apagar<span class="visually-hidden"> pausa</span></button></li>';
      }).join('') + '</ul>' : '<p class="a-muted">Sem pausas.</p>') +
      '<form class="a-form a-fieldset--inline" data-break novalidate><div class="a-field"><label for="b-wd">Dia</label><select id="b-wd" name="weekday">' + [1, 2, 3, 4, 5, 6, 7].map(function (d) { return '<option value="' + d + '">' + WD[d] + '</option>'; }).join('') + '</select></div>' +
      field('starts_at', 'Início', '13:00', 'time') + field('ends_at', 'Fim', '14:00', 'time') + field('label', 'Nome (opcional)', 'Almoço', 'text', { max: 80 }) +
      '<button class="a-btn" type="submit">Adicionar pausa</button></form></section>';
    render(html, 'Horário', 'horario');
    var f = view.querySelector('[data-hours]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault();
      for (var d = 1; d <= 7; d++) {
        if (f['open_' + d].checked && !(f['opens_' + d].value && f['closes_' + d].value && f['opens_' + d].value < f['closes_' + d].value)) {
          showErrors(f, { hours: WD[d] + ': a hora de fecho tem de ser depois da abertura.' }); return;
        }
      }
      busy(f, true);
      try {
        for (var w = 1; w <= 7; w++) await q(sb.from('business_hours').update({ is_open: f['open_' + w].checked, opens_at: f['opens_' + w].value || '09:00', closes_at: f['closes_' + w].value || '19:00' }).eq('weekday', w));
        go('#/horario', 'success', 'Horário guardado. ' + SITE_NOTE);
      } catch (err) { busy(f, false); fail(err); }
    });
    var bf = view.querySelector('[data-break]');
    bf.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!showErrors(bf, bf.starts_at.value && bf.ends_at.value && bf.starts_at.value < bf.ends_at.value ? {} : { ends_at: 'O fim tem de ser depois do início.' })) return;
      busy(bf, true);
      try { await q(sb.from('breaks').insert({ weekday: +bf.weekday.value, starts_at: bf.starts_at.value, ends_at: bf.ends_at.value, label: bf.label.value.trim() })); go('#/horario', 'success', 'Pausa adicionada.'); }
      catch (err) { busy(bf, false); fail(err); }
    });
    view.querySelectorAll('[data-del-break]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm('Apagar esta pausa?')) return;
        try { await q(sb.from('breaks').delete().eq('id', +b.getAttribute('data-del-break'))); flash('success', 'Pausa apagada.'); route(); } catch (err) { fail(err); }
      });
    });
  }

  // ---------- indisponibilidades ----------
  async function timeOff() {
    var rows = await q(sb.from('time_off').select('*,staff:staff_id(name)').gte('ends_at', new Date().toISOString()).order('starts_at'));
    var st = await q(sb.from('staff').select('id,name').order('sort_order').order('id'));
    var t = today();
    var html = '<div class="a-page-head"><h1>Indisponibilidades</h1></div><p class="a-muted">Feriados, férias ou ausências. Nesses períodos não são propostas horas para marcação. As marcações já feitas não são canceladas automaticamente.</p>' +
      '<section class="a-card"><h2>Próximas</h2>' + (rows.length ? '<ul class="a-list">' + rows.map(function (o) {
        return '<li><strong>' + esc(o.staff ? o.staff.name : 'Toda a barbearia') + '</strong>: ' + dmyhm(o.starts_at) + ' a ' + dmyhm(o.ends_at) + (o.reason ? ' <span class="a-muted">(' + esc(o.reason) + ')</span>' : '') +
          ' <button class="a-btn a-btn--sm a-btn--danger" type="button" data-del="' + o.id + '">Apagar<span class="visually-hidden"> indisponibilidade</span></button></li>';
      }).join('') + '</ul>' : '<p class="a-muted">Nenhuma indisponibilidade futura.</p>') + '</section>' +
      '<form class="a-form a-card" data-form novalidate><h2>Adicionar</h2><div class="a-field"><label for="who">Quem</label><select id="who" name="staff_id"><option value="">Toda a barbearia</option>' +
      st.map(function (s) { return '<option value="' + s.id + '">' + esc(s.name) + '</option>'; }).join('') + '</select></div>' +
      '<div class="a-row">' + field('from_date', 'Desde (dia)', t, 'date', { required: true }) + field('from_time', 'Hora', '00:00', 'time') + '</div>' +
      '<div class="a-row">' + field('to_date', 'Até (dia)', t, 'date', { required: true }) + field('to_time', 'Hora', '23:59', 'time') + '</div>' +
      field('reason', 'Motivo (opcional)', '', 'text', { max: 160 }) + '<div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Adicionar</button></div></form>';
    render(html, 'Indisponibilidades', 'indisponibilidades');
    var f = view.querySelector('[data-form]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault();
      var a = lisbonToIso(f.from_date.value, f.from_time.value || '00:00'), b = lisbonToIso(f.to_date.value, f.to_time.value || '23:59');
      if (!showErrors(f, f.from_date.value && f.to_date.value && b > a ? {} : { to_date: 'O fim tem de ser depois do início.' })) return;
      busy(f, true);
      try { await q(sb.from('time_off').insert({ staff_id: f.staff_id.value ? +f.staff_id.value : null, starts_at: a, ends_at: b, reason: f.reason.value.trim() })); go('#/indisponibilidades', 'success', 'Indisponibilidade adicionada.'); }
      catch (err) { busy(f, false); fail(err); }
    });
    view.querySelectorAll('[data-del]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm('Apagar esta indisponibilidade?')) return;
        try { await q(sb.from('time_off').delete().eq('id', +b.getAttribute('data-del'))); flash('success', 'Indisponibilidade apagada.'); route(); } catch (err) { fail(err); }
      });
    });
  }

  // ---------- definições ----------
  async function settings() {
    var rows = await q(sb.from('settings').select('*'));
    var v = {}; rows.forEach(function (r) { v[r.setting_key] = r.setting_value; });
    var html = '<div class="a-page-head"><h1>Definições</h1></div>';
    Object.keys(GROUPS).forEach(function (g) {
      html += '<form class="a-form a-card" data-group="' + g + '" novalidate><h2>' + GROUPS[g] + '</h2>' + FIELDS.filter(function (x) { return x[3] === g; }).map(function (x) {
        if (x[1] === 'bool') return check(x[0], x[2], v[x[0]] === '1');
        if (x[1] === 'int') return field(x[0], x[2], v[x[0]] || '', 'number', { extra: ' inputmode="numeric" min="' + x[5] + '" max="' + x[6] + '"' });
        return field(x[0], x[2], v[x[0]] || '', x[1], { max: x[4] });
      }).join('') + '<div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Guardar</button></div></form>';
    });
    render(html, 'Definições', 'definicoes');
    view.querySelectorAll('[data-group]').forEach(function (f) {
      f.addEventListener('submit', async function (e) {
        e.preventDefault();
        var g = f.getAttribute('data-group'); var errs = {}; var out = [];
        FIELDS.filter(function (x) { return x[3] === g; }).forEach(function (x) {
          var el = f.elements[x[0]]; var val;
          if (x[1] === 'bool') val = el.checked ? '1' : '0';
          else {
            val = el.value.trim();
            if (x[1] === 'int' && (!/^\d+$/.test(val) || +val < x[5] || +val > x[6])) errs[x[0]] = 'Indica um número entre ' + x[5] + ' e ' + x[6] + '.';
            else if (x[4] && val.length > x[4]) errs[x[0]] = 'Máximo de ' + x[4] + ' caracteres.';
            else if (val && x[1] === 'email' && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(val)) errs[x[0]] = 'Indica um email válido, por exemplo nome@dominio.pt.';
            else if (val && x[1] === 'url' && !/^https?:\/\/\S+$/i.test(val)) errs[x[0]] = 'Indica um endereço completo, a começar por https://';
            else if (val && x[1] === 'tel' && !isPhone(val)) errs[x[0]] = 'Indica um número de telefone válido.';
          }
          out.push({ setting_key: x[0], setting_value: val });
        });
        if (g === 'negocio' && !f.elements.business_name.value.trim()) errs.business_name = 'O nome da barbearia é obrigatório.';
        if (!showErrors(f, errs)) return;
        busy(f, true);
        try { await q(sb.from('settings').upsert(out)); go('#/definicoes', 'success', 'Definições guardadas. ' + SITE_NOTE); }
        catch (err) { busy(f, false); fail(err); }
      });
    });
  }

  // ---------- conta ----------
  function account() {
    render('<div class="a-page-head"><h1>Conta</h1></div><section class="a-card"><dl class="a-dl"><dt>Email</dt><dd>' + esc(me.email) + '</dd></dl></section>' +
      '<form class="a-form a-card" data-form novalidate><h2>Mudar palavra-passe</h2>' +
      field('password', 'Nova palavra-passe', '', 'password', { required: true, extra: ' autocomplete="new-password" minlength="12"', help: 'Pelo menos 12 caracteres.' }) +
      field('password2', 'Repetir a nova palavra-passe', '', 'password', { required: true, extra: ' autocomplete="new-password"' }) +
      '<div class="a-actions"><button class="a-btn a-btn--primary" type="submit">Guardar</button></div></form>', 'Conta', 'conta');
    var f = view.querySelector('[data-form]');
    f.addEventListener('submit', async function (e) {
      e.preventDefault();
      var errs = {};
      if (f.password.value.length < 12) errs.password = 'Usa pelo menos 12 caracteres.';
      else if (f.password.value !== f.password2.value) errs.password2 = 'As duas palavras-passe não coincidem.';
      if (!showErrors(f, errs)) return;
      busy(f, true);
      var r = await sb.auth.updateUser({ password: f.password.value });
      busy(f, false);
      if (r.error) { fail(r.error); return; }
      f.reset();
      flash('success', 'Palavra-passe alterada.', true);
    });
  }

  // ---------- encaminhamento ----------
  async function route() {
    if (!me) return;
    var path = (location.hash.replace(/^#/, '').split('?')[0] || '/agenda').split('/').filter(Boolean);
    try {
      if (path[0] === 'marcacao' && /^\d+$/.test(path[1] || '')) await booking(+path[1]);
      else if (path[0] === 'servicos' && path[1]) await serviceForm(path[1]);
      else if (path[0] === 'servicos') await services();
      else if (path[0] === 'profissionais' && path[1]) await staffForm(path[1]);
      else if (path[0] === 'profissionais') await staff();
      else if (path[0] === 'horario') await hours();
      else if (path[0] === 'indisponibilidades') await timeOff();
      else if (path[0] === 'definicoes') await settings();
      else if (path[0] === 'conta') account();
      else await agenda();
    } catch (err) {
      if (/JWT|session/i.test((err && err.message) || '')) { me = null; loginView('A sessão terminou. Entra novamente.'); return; }
      render('<div class="a-alert a-alert--error" role="alert">Não foi possível carregar: ' + esc((err && err.message) || err) + '</div>', 'Erro', '');
    }
  }
  window.addEventListener('hashchange', route);
  sb.auth.onAuthStateChange(function (ev) { if (ev === 'SIGNED_OUT' && me) { me = null; loginView(); } });
  boot();
})();
