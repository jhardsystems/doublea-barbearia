/*
 * Painel DoubleA — agenda em calendário (dia em grelha: horas x profissionais).
 *  - Clicar num espaço livre: encaixe (marcação feita pelo barbeiro).
 *  - Clicar numa marcação: ver, confirmar, concluir, mudar horário ou desmarcar.
 *  - Arrastar uma marcação (no telemóvel: tocar e manter) para outra hora ou profissional.
 *    Anda de 5 em 5 minutos e encosta sozinha às marcações vizinhas, para aproveitar as folgas.
 * Os dados vêm de window.DoubleaCalendarApi (versão GitHub Pages) ou da API do painel PHP.
 * Sem dependências. Os estilos dinâmicos usam element.style (compatível com a CSP do painel).
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-cal]');
  if (!root) return;

  var WD = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
  var MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  var ROW = 28; // altura (px) de cada intervalo da grelha (ajustada em draw)
  var SNAP = 5; // o arrasto anda de 5 em 5 minutos

  // ---------- API ----------
  function phpApi(base) {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrf = meta ? meta.getAttribute('content') : '';
    function send(method, path, fields) {
      var opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf } };
      if (fields) {
        var fd = new FormData();
        Object.keys(fields).forEach(function (k) {
          var v = fields[k];
          if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); });
          else if (v !== undefined && v !== null) fd.append(k, v);
        });
        opts.body = fd;
      }
      return fetch(base + path, opts).then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (data) { return { status: res.status, data: data }; });
      });
    }
    return {
      load: function (date) { return send('GET', '/calendario?dia=' + encodeURIComponent(date)); },
      move: function (id, f) { return send('POST', '/marcacoes/' + id + '/mover', f); },
      status: function (id, to) { return send('POST', '/marcacoes/' + id + '/estado', { status: to }); },
      walkIn: function (f) { return send('POST', '/encaixe', f); },
    };
  }
  var api = window.DoubleaCalendarApi || phpApi(root.getAttribute('data-api'));
  var bookingUrl = root.getAttribute('data-booking-url') || '';

  // ---------- utilidades ----------
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function toMin(t) { var p = String(t).split(':'); return (+p[0]) * 60 + (+p[1] || 0); }
  function toTime(m) { m = Math.max(0, Math.min(24 * 60 - 1, m)); return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); }
  function addDays(iso, n) { var d = new Date(iso + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function isoWd(iso) { return ((new Date(iso + 'T12:00:00Z').getUTCDay() + 6) % 7) + 1; }
  function longDate(iso) { var d = new Date(iso + 'T12:00:00Z'); var w = isoWd(iso); return WD[w] + (w <= 5 ? '-feira' : '') + ', ' + d.getUTCDate() + ' de ' + MONTHS[d.getUTCMonth()]; }
  function localToday() {
    var o = {};
    new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Lisbon', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date()).forEach(function (p) { o[p.type] = p.value; });
    return o.year + '-' + o.month + '-' + o.day;
  }
  function errMsg(r, fallback) { return (r && r.data && r.data.message) || fallback || 'Não foi possível concluir. Tenta novamente.'; }

  // ---------- estado ----------
  var state = { date: root.getAttribute('data-date') || localToday(), data: null, showCancelled: false };
  var live = el('p', 'visually-hidden'); live.setAttribute('aria-live', 'polite'); root.appendChild(live);
  var toast = el('div', 'cal-toast'); toast.setAttribute('role', 'status'); toast.hidden = true; document.body.appendChild(toast);
  var toastTimer;
  function notify(msg, type) {
    toast.textContent = msg; toast.className = 'cal-toast cal-toast--' + (type || 'ok'); toast.hidden = false;
    live.textContent = msg;
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { toast.hidden = true; }, 6000);
  }

  // ---------- estrutura ----------
  var head = el('div', 'cal-head');
  var nav = el('div', 'cal-nav');
  var prev = el('button', 'a-btn a-btn--sm', '‹'); prev.type = 'button'; prev.setAttribute('aria-label', 'Dia anterior');
  var todayBtn = el('button', 'a-btn a-btn--sm', 'Hoje'); todayBtn.type = 'button';
  var next = el('button', 'a-btn a-btn--sm', '›'); next.type = 'button'; next.setAttribute('aria-label', 'Dia seguinte');
  var dateInput = el('input', 'cal-date'); dateInput.type = 'date'; dateInput.setAttribute('aria-label', 'Escolher dia');
  nav.append(prev, todayBtn, next, dateInput);
  var title = el('h2', 'cal-title');
  var tools = el('div', 'cal-tools');
  var cancelToggle = el('label', 'a-check cal-toggle');
  var cancelBox = el('input'); cancelBox.type = 'checkbox';
  cancelToggle.append(cancelBox, document.createTextNode(' Mostrar desmarcadas'));
  var newBtn = el('button', 'a-btn a-btn--primary a-btn--sm', '+ Encaixe'); newBtn.type = 'button';
  tools.append(cancelToggle, newBtn);
  head.append(nav, title, tools);
  var week = el('div', 'cal-week'); week.setAttribute('role', 'group'); week.setAttribute('aria-label', 'Dias da semana');
  var notice = el('p', 'cal-notice'); notice.hidden = true;
  var scroller = el('div', 'cal-scroll');
  var grid = el('div', 'cal-grid');
  scroller.appendChild(grid);
  var help = el('p', 'a-muted a-small cal-help', 'Toca num espaço livre para fazer um encaixe. Toca numa marcação para a ver, mudar de hora ou desmarcar. Para mudar a hora, arrasta a marcação para cima ou para baixo (no telemóvel: mantém o dedo na marcação e depois arrasta). Ela encosta sozinha às marcações vizinhas para tapar as folgas.');
  root.append(head, week, notice, scroller, help);

  prev.addEventListener('click', function () { go(addDays(state.date, -1)); });
  next.addEventListener('click', function () { go(addDays(state.date, 1)); });
  todayBtn.addEventListener('click', function () { go(localToday()); });
  dateInput.addEventListener('change', function () { if (/^\d{4}-\d{2}-\d{2}$/.test(dateInput.value)) go(dateInput.value); });
  cancelBox.addEventListener('change', function () { state.showCancelled = cancelBox.checked; draw(); });
  newBtn.addEventListener('click', function () {
    var d = state.data; if (!d) return;
    var start = d.date === d.today ? Math.ceil(toMin(d.now) / d.step) * d.step : toMin(d.opens);
    openWalkIn(d.staff.length ? d.staff[0].id : null, toTime(start));
  });
  document.addEventListener('keydown', function (e) {
    if (document.querySelector('dialog[open]') || /INPUT|SELECT|TEXTAREA/.test((e.target || {}).tagName || '')) return;
    if (e.key === 'ArrowLeft' && e.altKey) go(addDays(state.date, -1));
    if (e.key === 'ArrowRight' && e.altKey) go(addDays(state.date, 1));
  });

  function go(date) {
    state.date = date;
    try { var u = new URL(location.href); u.searchParams.set('dia', date); history.replaceState(null, '', u); } catch (e) { /* sem URL */ }
    load();
  }

  function load() {
    root.setAttribute('aria-busy', 'true');
    return api.load(state.date).then(function (r) {
      root.removeAttribute('aria-busy');
      if (r.status !== 200) { notice.hidden = false; notice.className = 'cal-notice cal-notice--error'; notice.textContent = errMsg(r, 'Não foi possível carregar o dia.'); return; }
      state.data = r.data;
      draw();
    }, function () {
      root.removeAttribute('aria-busy');
      notice.hidden = false; notice.className = 'cal-notice cal-notice--error'; notice.textContent = 'Sem ligação. Verifica a internet e recarrega a página.';
    });
  }

  // ---------- desenho ----------
  var geo = null; // { start, end, step, cols: [{id, el}] }
  var drawnDate = null;
  function draw() {
    var d = state.data;
    dateInput.value = d.date;
    title.textContent = longDate(d.date) + (d.date === d.today ? ' (hoje)' : '');
    // semana (segunda a domingo)
    week.textContent = '';
    var monday = addDays(d.date, -(isoWd(d.date) - 1));
    for (var i = 0; i < 7; i++) {
      var day = addDays(monday, i);
      var b = el('button', 'cal-day' + (day === d.date ? ' is-active' : '') + (day === d.today ? ' is-today' : ''));
      b.type = 'button';
      b.append(el('span', 'cal-day__wd', WD[i + 1].slice(0, 3)), el('span', 'cal-day__n', String(+day.slice(8))));
      b.setAttribute('aria-label', longDate(day));
      if (day === d.date) b.setAttribute('aria-current', 'date');
      (function (x) { b.addEventListener('click', function () { go(x); }); })(day);
      week.appendChild(b);
    }

    var visible = d.bookings.filter(function (b) { return state.showCancelled || b.status !== 'cancelled'; });
    var active = d.bookings.filter(function (b) { return b.status !== 'cancelled'; });
    notice.hidden = false;
    notice.className = 'cal-notice' + (d.open ? '' : ' cal-notice--closed');
    notice.textContent = (d.open ? 'Aberto das ' + d.opens + ' às ' + d.closes : 'Fechado neste dia (podes fazer encaixes na mesma)') +
      ' · ' + active.length + (active.length === 1 ? ' marcação' : ' marcações');

    // intervalo visível: horário do dia, alargado se houver marcações fora dele
    var start = toMin(d.opens), end = toMin(d.closes);
    visible.forEach(function (b) { start = Math.min(start, toMin(b.start)); end = Math.max(end, toMin(b.end)); });
    start = Math.max(0, Math.floor(start / 60) * 60 - 60);
    end = Math.min(24 * 60, Math.ceil(end / 60) * 60 + 60);
    var step = d.step;
    ROW = Math.max(28, Math.round(step * 1.9)); // grelhas largas ficam mais altas: mais fácil acertar com o dedo
    var keepScroll = drawnDate === d.date ? scroller.scrollTop : null;
    drawnDate = d.date;
    var rows = (end - start) / step;
    geo = { start: start, end: end, step: step, cols: [] };

    grid.textContent = '';
    grid.style.setProperty('--cal-cols', String(Math.max(1, d.staff.length)));
    grid.style.setProperty('--cal-row', ROW + 'px');
    grid.style.setProperty('--cal-rows-per-hour', String(60 / step));

    // cabeçalho
    var corner = el('div', 'cal-corner', 'Hora');
    grid.appendChild(corner);
    d.staff.forEach(function (s) {
      var count = active.filter(function (b) { return b.staffId === s.id; }).length;
      var h = el('div', 'cal-staff');
      h.append(el('strong', '', s.name), el('span', 'a-muted a-small', count + (count === 1 ? ' marcação' : ' marcações') + (s.active ? '' : ' · inativo')));
      grid.appendChild(h);
    });
    if (!d.staff.length) {
      var none = el('div', 'cal-staff', 'Sem profissionais ativos');
      grid.appendChild(none);
    }

    // coluna das horas
    var times = el('div', 'cal-times');
    times.style.setProperty('height', rows * ROW + 'px');
    for (var m = start; m < end; m += step) {
      if (m % 30 !== 0) continue;
      var t = el('span', 'cal-time' + (m % 60 === 0 ? ' cal-time--hour' : ''), toTime(m));
      t.style.setProperty('top', ((m - start) / step) * ROW + 'px');
      times.appendChild(t);
    }
    grid.appendChild(times);

    var y = function (min) { return ((min - start) / step) * ROW; };
    var shade = function (parent, from, to, cls, label) {
      from = Math.max(start, from); to = Math.min(end, to);
      if (to <= from) return;
      var s = el('div', 'cal-shade ' + cls);
      s.style.setProperty('top', y(from) + 'px');
      s.style.setProperty('height', (y(to) - y(from)) + 'px');
      if (label) s.appendChild(el('span', 'cal-shade__label', label));
      parent.appendChild(s);
    };

    (d.staff.length ? d.staff : [{ id: null }]).forEach(function (s) {
      var col = el('div', 'cal-col');
      col.style.setProperty('height', rows * ROW + 'px');
      col.setAttribute('data-staff', s.id == null ? '' : String(s.id));
      // fechado / fora de horas
      if (!d.open) shade(col, start, end, 'cal-shade--closed');
      else { shade(col, start, toMin(d.opens), 'cal-shade--closed'); shade(col, toMin(d.closes), end, 'cal-shade--closed'); }
      d.breaks.forEach(function (b) { shade(col, toMin(b.start), toMin(b.end), 'cal-shade--break', b.label || 'Pausa'); });
      d.timeOff.forEach(function (o) { if (o.staffId === null || o.staffId === s.id) shade(col, toMin(o.start), toMin(o.end), 'cal-shade--off', o.reason || 'Indisponível'); });
      if (d.date === d.today && toMin(d.now) >= start && toMin(d.now) <= end) {
        var now = el('div', 'cal-now'); now.style.setProperty('top', y(toMin(d.now)) + 'px'); col.appendChild(now);
      }
      visible.filter(function (b) { return b.staffId === s.id; }).forEach(function (b) { col.appendChild(block(b, y)); });
      var ghost = el('div', 'cal-ghost'); ghost.hidden = true; col.appendChild(ghost);
      bindColumn(col, s.id, ghost);
      grid.appendChild(col);
      geo.cols.push({ id: s.id, el: col });
    });

    // no mesmo dia mantém a vista onde estava; num dia novo centra na hora atual (hoje) ou na abertura
    if (keepScroll !== null) { scroller.scrollTop = keepScroll; return; }
    var focus = d.date === d.today ? toMin(d.now) - 60 : toMin(d.opens);
    scroller.scrollTop = Math.max(0, y(focus) - 10);
  }

  function block(b, y) {
    var e = el('button', 'cal-bk cal-bk--' + b.status);
    e.type = 'button';
    var top = y(toMin(b.start)), h = Math.max(ROW - 2, y(toMin(b.end)) - top - 2);
    e.style.setProperty('top', top + 'px');
    e.style.setProperty('height', h + 'px');
    if (h < ROW * 1.6) e.classList.add('cal-bk--short');
    e.setAttribute('data-id', String(b.id));
    var time = el('span', 'cal-bk__time', b.start + '–' + b.end);
    var name = el('span', 'cal-bk__name', b.customerName);
    var svc = el('span', 'cal-bk__svc', b.services.join(', '));
    e.append(time, name, svc);
    if (b.source === 'encaixe') e.appendChild(el('span', 'cal-bk__tag', 'Encaixe'));
    if (b.status === 'pending') e.appendChild(el('span', 'cal-bk__tag cal-bk__tag--pending', 'Por confirmar'));
    e.setAttribute('aria-label', b.start + ' a ' + b.end + ', ' + b.customerName + ', ' + b.services.join(', ') + ', ' + b.statusLabel);
    bindBlock(e, b);
    return e;
  }

  // ---------- interação: colunas (encaixe) ----------
  function minuteAt(col, clientY) {
    var r = col.getBoundingClientRect();
    var exact = geo.start + (clientY - r.top) / ROW * geo.step;
    var m = geo.start + Math.floor((clientY - r.top) / ROW) * geo.step;
    // folga entre marcações: começa logo no fim da marcação anterior
    busyOf(+col.getAttribute('data-staff'), null).forEach(function (i) { if (i[1] <= exact && i[1] > m) m = i[1]; });
    return Math.max(geo.start, Math.min(geo.end - SNAP, m));
  }
  /** Intervalos ocupados [início, fim] de um profissional, sem contar a marcação `skipId`. */
  function busyOf(staffId, skipId) {
    return state.data.bookings.filter(function (b) { return b.status !== 'cancelled' && b.staffId === staffId && b.id !== skipId; })
      .map(function (b) { return [toMin(b.start), toMin(b.end)]; });
  }
  /** Melhor hora para largar uma marcação: encosta às vizinhas, pausas e abertura/fecho. */
  function fit(b, staffId, raw, dur) {
    if (staffId === b.staffId && Math.abs(raw - toMin(b.start)) < 3) return { m: toMin(b.start), ok: true };
    var d = state.data, busy = busyOf(staffId, b.id), lo = geo.start, hi = geo.end - dur;
    var free = function (m) { return m >= lo && m <= hi && !busy.some(function (i) { return m < i[1] && i[0] < m + dur; }); };
    var edges = [toMin(d.opens), toMin(d.closes) - dur];
    busy.concat(d.breaks.map(function (x) { return [toMin(x.start), toMin(x.end)]; })).forEach(function (i) { edges.push(i[1], i[0] - dur); });
    edges = edges.filter(free).sort(function (x, y) { return Math.abs(x - raw) - Math.abs(y - raw); });
    if (edges.length && Math.abs(edges[0] - raw) <= 4) return { m: edges[0], ok: true };
    var m = Math.max(lo, Math.min(hi, Math.round(raw / SNAP) * SNAP));
    if (free(m)) return { m: m, ok: true };
    if (edges.length && Math.abs(edges[0] - raw) <= 30) return { m: edges[0], ok: true };
    return { m: m, ok: false };
  }
  function bindColumn(col, staffId, ghost) {
    col.addEventListener('pointermove', function (e) {
      if (drag || e.pointerType === 'touch' || e.target !== col && !e.target.classList.contains('cal-shade') && !e.target.classList.contains('cal-shade__label')) { ghost.hidden = true; return; }
      var m = minuteAt(col, e.clientY);
      ghost.hidden = false;
      ghost.style.setProperty('top', ((m - geo.start) / geo.step) * ROW + 'px');
      ghost.textContent = '+ Encaixe ' + toTime(m);
    });
    col.addEventListener('pointerleave', function () { ghost.hidden = true; });
    col.addEventListener('click', function (e) {
      if (justDragged || staffId == null || e.target.closest('.cal-bk')) return;
      openWalkIn(staffId, toTime(minuteAt(col, e.clientY)));
    });
  }

  // ---------- interação: marcações (abrir / arrastar) ----------
  var drag = null, justDragged = false;
  // o barbeiro usa "Concluída" para aceitar: enquanto não terminar, a marcação ainda pode mudar de hora
  function canMove(b) {
    if (b.status === 'pending' || b.status === 'confirmed') return true;
    var d = state.data;
    return b.status === 'completed' && (d.date > d.today || (d.date === d.today && toMin(b.end) > toMin(d.now)));
  }
  function bindBlock(e, b) {
    var movable = canMove(b);
    if (movable) e.classList.add('is-movable');
    var startX, startY, pressTimer = null, pending = null;
    e.addEventListener('click', function (ev) { if (justDragged) { ev.preventDefault(); return; } openDetails(b); });
    if (!movable) return;
    e.addEventListener('pointerdown', function (ev) {
      if (ev.button !== 0) return;
      startX = ev.clientX; startY = ev.clientY;
      pending = ev;
      // rato/caneta: capturar já, para um arrasto rápido não "fugir" do bloco antes de começar
      if (ev.pointerType !== 'touch') { try { e.setPointerCapture(ev.pointerId); } catch (x) { /* ignora */ } }
      if (ev.pointerType === 'touch') {
        pressTimer = setTimeout(function () { beginDrag(e, b, pending, startY); if (navigator.vibrate) navigator.vibrate(15); }, 380);
      }
    });
    e.addEventListener('pointermove', function (ev) {
      if (drag) return;
      if (!pending) return;
      var dist = Math.abs(ev.clientX - startX) + Math.abs(ev.clientY - startY);
      if (ev.pointerType === 'touch') { if (dist > 10) { clearTimeout(pressTimer); pending = null; } return; }
      if (dist > 6) beginDrag(e, b, ev, startY);
    });
    var cancelPress = function () { clearTimeout(pressTimer); pending = null; };
    e.addEventListener('pointerup', cancelPress);
    e.addEventListener('pointercancel', cancelPress);
    e.addEventListener('contextmenu', function (ev) { if (drag || pressTimer) ev.preventDefault(); });
  }

  // telemóvel: durante o arrasto, o dedo move a marcação e não a página
  document.addEventListener('touchmove', function (ev) { if (drag) ev.preventDefault(); }, { passive: false });

  function beginDrag(e, b, ev, pressY) { // pressY: onde a marcação foi agarrada
    var r = e.getBoundingClientRect();
    drag = { el: e, b: b, offset: pressY - r.top, dur: toMin(b.end) - toMin(b.start), target: null, pid: ev.pointerId, x: ev.clientX, y: ev.clientY, tag: el('span', 'cal-dragtime') };
    grid.querySelector('.cal-times').appendChild(drag.tag);
    try { e.setPointerCapture(ev.pointerId); } catch (x) { /* ignora */ }
    e.classList.add('is-dragging');
    document.body.classList.add('cal-dragging');
    // ouvir na janela: mudar o bloco de coluna (appendChild) anula a captura do ponteiro
    window.addEventListener('pointermove', onDragMove);
    window.addEventListener('pointerup', onDragEnd);
    window.addEventListener('pointercancel', onDragCancel);
    onDragMove(ev);
    requestAnimationFrame(autoScroll);
  }
  function colAt(x) {
    for (var i = 0; i < geo.cols.length; i++) {
      var r = geo.cols[i].el.getBoundingClientRect();
      if (x >= r.left && x < r.right) return geo.cols[i];
    }
    return null;
  }
  function onDragMove(ev) {
    if (!drag || ev.pointerId !== drag.pid) return;
    ev.preventDefault();
    drag.x = ev.clientX; drag.y = ev.clientY;
    placeDrag();
  }
  function placeDrag() {
    var col = colAt(drag.x) || geo.cols.filter(function (c) { return c.id === drag.b.staffId; })[0];
    var r = col.el.getBoundingClientRect();
    var p = fit(drag.b, col.id, geo.start + (drag.y - drag.offset - r.top) / ROW * geo.step, drag.dur);
    var m = p.m, top = ((m - geo.start) / geo.step) * ROW + 'px';
    if (col.el !== drag.el.parentNode) col.el.appendChild(drag.el);
    drag.el.style.setProperty('top', top);
    drag.el.classList.toggle('is-blocked', !p.ok);
    drag.tag.style.setProperty('top', top);
    drag.tag.classList.toggle('is-blocked', !p.ok);
    drag.tag.textContent = toTime(m);
    drag.el.querySelector('.cal-bk__time').textContent = toTime(m) + '–' + toTime(m + drag.dur);
    drag.target = { staffId: col.id, time: toTime(m), ok: p.ok };
  }
  // desliza a grelha enquanto o dedo (ou o rato) estiver parado perto das margens
  function autoScroll() {
    if (!drag) return;
    var sr = scroller.getBoundingClientRect(), top = Math.max(sr.top, 0) + 60, bottom = Math.min(sr.bottom, window.innerHeight) - 40;
    var st = scroller.scrollTop, sl = scroller.scrollLeft;
    if (drag.y < top) scroller.scrollTop -= 6; else if (drag.y > bottom) scroller.scrollTop += 6;
    if (geo.cols.length > 1) { if (drag.x < sr.left + 30) scroller.scrollLeft -= 6; else if (drag.x > sr.right - 30) scroller.scrollLeft += 6; }
    if (scroller.scrollTop !== st || scroller.scrollLeft !== sl) placeDrag();
    requestAnimationFrame(autoScroll);
  }
  function endDragCommon() {
    var d = drag; drag = null;
    d.el.classList.remove('is-dragging', 'is-blocked');
    d.tag.remove();
    document.body.classList.remove('cal-dragging');
    window.removeEventListener('pointermove', onDragMove);
    window.removeEventListener('pointerup', onDragEnd);
    window.removeEventListener('pointercancel', onDragCancel);
    justDragged = true; setTimeout(function () { justDragged = false; }, 50);
    return d;
  }
  function onDragCancel() { if (drag) { endDragCommon(); draw(); } }
  function onDragEnd(ev) {
    if (!drag || (ev && ev.pointerId !== drag.pid)) return;
    if (ev && ev.clientX != null) onDragMove(ev); // posição exata onde se largou
    var d = endDragCommon();
    var t = d.target;
    if (!t || (t.staffId === d.b.staffId && t.time === d.b.start)) { draw(); return; }
    if (!t.ok) { notify('Não cabe às ' + t.time + ': esse espaço está ocupado.', 'error'); draw(); return; }
    var staff = staffName(t.staffId);
    confirmBox('Mudar a marcação?', d.b.customerName + ': ' + d.b.start + ' → ' + t.time + (t.staffId !== d.b.staffId ? ', com ' + staff : '') + '.', 'Mudar', function (ok) {
      if (!ok) { draw(); return; }
      doMove(d.b, state.date, t.time, t.staffId, false);
    });
  }
  // Diz ao barbeiro se o cliente recebe o aviso na app ou se é preciso contactá-lo
  function notifiedText(r) {
    if (!r.data || typeof r.data.notified !== 'boolean') return '';
    return r.data.notified ? ' O cliente vai receber um aviso.' : ' O cliente não tem avisos ligados: fala com ele.';
  }
  function staffName(id) { var s = state.data.staff.filter(function (x) { return x.id === id; })[0]; return s ? s.name : ''; }

  function doMove(b, date, time, staffId, force, after) {
    return api.move(b.id, { date: date, time: time, staff_id: staffId, force: force ? '1' : '0' }).then(function (r) {
      if (r.status === 202 && r.data && r.data.warnings && r.data.warnings.length) {
        confirmBox('Confirmar mesmo assim?', r.data.warnings.join(' '), 'Mudar mesmo assim', function (ok) {
          if (ok) doMove(b, date, time, staffId, true, after); else draw();
        });
        return;
      }
      if (r.status !== 200) { notify(errMsg(r), 'error'); draw(); return; }
      notify('Marcação de ' + b.customerName + ' mudada para ' + (date !== state.date ? date.split('-').reverse().join('/') + ' ' : '') + time + '.' + notifiedText(r));
      if (after) after();
      load();
    }, function () { notify('Sem ligação. A marcação não foi mudada.', 'error'); draw(); });
  }

  // ---------- diálogos ----------
  function dialog(titleText) {
    var dlg = el('dialog', 'cal-dialog');
    var box = el('div', 'cal-dialog__box');
    var h = el('h2', 'cal-dialog__title', titleText);
    var close = el('button', 'cal-dialog__close', '×'); close.type = 'button'; close.setAttribute('aria-label', 'Fechar');
    close.addEventListener('click', function () { dlg.close(); });
    box.append(close, h);
    dlg.appendChild(box);
    dlg.addEventListener('close', function () { dlg.remove(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    document.body.appendChild(dlg);
    return { dlg: dlg, box: box };
  }
  function confirmBox(titleText, text, okLabel, cb) {
    var d = dialog(titleText);
    var done = false;
    d.box.appendChild(el('p', '', text));
    var actions = el('div', 'a-actions');
    var ok = el('button', 'a-btn a-btn--primary', okLabel); ok.type = 'button';
    var no = el('button', 'a-btn', 'Voltar'); no.type = 'button';
    ok.addEventListener('click', function () { done = true; d.dlg.close(); cb(true); });
    no.addEventListener('click', function () { d.dlg.close(); });
    d.dlg.addEventListener('close', function () { if (!done) cb(false); });
    actions.append(ok, no);
    d.box.appendChild(actions);
    d.dlg.showModal();
    ok.focus();
  }

  function row(dl, label, value) {
    dl.append(el('dt', '', label));
    var dd = el('dd');
    if (value instanceof Node) dd.appendChild(value); else dd.textContent = value;
    dl.appendChild(dd);
  }

  function openDetails(b) {
    var d = dialog(b.customerName);
    var pill = el('span', 'a-status a-status--' + b.status, b.statusLabel);
    d.box.appendChild(pill);
    var dl = el('dl', 'a-dl cal-dl');
    row(dl, 'Quando', longDate(state.date) + ', ' + b.start + '–' + b.end + ' (' + b.durationLabel + ')');
    row(dl, 'Profissional', staffName(b.staffId));
    row(dl, 'Serviços', b.services.join(', ') || '—');
    row(dl, 'Total', b.priceLabel);
    if (b.customerPhone && b.customerPhone !== '-') {
      var tel = el('a', '', b.customerPhone); tel.href = 'tel:' + b.customerPhone.replace(/\s/g, '');
      row(dl, 'Telemóvel', tel);
    }
    if (b.customerNotes) row(dl, 'Nota do cliente', b.customerNotes);
    if (b.adminNotes) row(dl, 'Notas internas', b.adminNotes);
    row(dl, 'Origem', b.source === 'encaixe' ? 'Encaixe (painel)' : 'Marcação online · ' + b.reference);
    d.box.appendChild(dl);

    var actions = el('div', 'a-actions cal-actions');
    var active = b.status === 'pending' || b.status === 'confirmed';
    var statusBtn = function (to, label, cls, confirmText) {
      var btn = el('button', 'a-btn a-btn--sm ' + (cls || ''), label); btn.type = 'button';
      btn.addEventListener('click', function () {
        var run = function () {
          btn.disabled = true;
          api.status(b.id, to).then(function (r) {
            if (r.status !== 200) { btn.disabled = false; notify(errMsg(r), 'error'); return; }
            d.dlg.close();
            notify(to === 'cancelled' ? 'Marcação de ' + b.customerName + ' desmarcada. O horário ficou livre.' + notifiedText(r) : 'Estado atualizado.' + (r.data.notified ? notifiedText(r) : ''));
            load();
          }, function () { btn.disabled = false; notify('Sem ligação. Nada foi alterado.', 'error'); });
        };
        if (confirmText) { if (window.confirm(confirmText)) run(); } else run();
      });
      actions.appendChild(btn);
    };
    if (b.status === 'pending') statusBtn('confirmed', 'Confirmar', 'a-btn--ok');
    if (active) {
      statusBtn('completed', 'Concluída', 'a-btn--ok');
    }
    if (canMove(b)) {
      var mv = el('button', 'a-btn a-btn--sm', 'Mudar horário'); mv.type = 'button';
      mv.addEventListener('click', function () { moveForm(d, b); mv.disabled = true; });
      actions.appendChild(mv);
    }
    if (active) {
      statusBtn('cancelled', 'Desmarcar', 'a-btn--danger', 'Desmarcar a marcação de ' + b.customerName + ' (' + b.start + ')? O horário fica livre. O cliente não é avisado automaticamente.');
    }
    if (b.status === 'completed') statusBtn('confirmed', 'Voltar a confirmada', '');
    if (bookingUrl) { var link = el('a', 'a-btn a-btn--sm a-btn--quiet', 'Abrir ficha'); link.href = bookingUrl.replace('{id}', b.id); actions.appendChild(link); }
    d.box.appendChild(actions);
    d.dlg.showModal();
  }

  function moveForm(d, b) {
    var f = el('form', 'a-form cal-form');
    f.noValidate = true;
    f.appendChild(el('h3', '', 'Mudar para'));
    var r = el('div', 'a-row');
    var date = field('Dia', 'date', state.date);
    var time = field('Hora', 'time', b.start); time.input.step = String(SNAP * 60);
    var sel = select('Profissional', state.data.staff.filter(function (s) { return s.active; }).map(function (s) { return [s.id, s.name]; }), b.staffId);
    r.append(date.wrap, time.wrap, sel.wrap);
    f.appendChild(r);
    var err = el('p', 'a-error'); err.hidden = true; f.appendChild(err);
    var go = el('button', 'a-btn a-btn--primary', 'Guardar novo horário'); go.type = 'submit';
    f.appendChild(go);
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!date.input.value || !time.input.value) { err.hidden = false; err.textContent = 'Indica o dia e a hora.'; return; }
      d.dlg.close();
      doMove(b, date.input.value, time.input.value.slice(0, 5), +sel.input.value, false, function () {
        if (date.input.value !== state.date) go_(date.input.value);
      });
    });
    d.box.appendChild(f);
    time.input.focus();
  }
  function go_(date) { go(date); }

  function field(label, type, value) {
    var wrap = el('div', 'a-field');
    var id = 'cal-' + Math.random().toString(36).slice(2);
    var l = el('label', '', label); l.htmlFor = id;
    var input = el(type === 'textarea' ? 'textarea' : 'input'); input.id = id;
    if (type !== 'textarea') input.type = type;
    if (value != null) input.value = value;
    wrap.append(l, input);
    return { wrap: wrap, input: input };
  }
  function select(label, options, value) {
    var wrap = el('div', 'a-field');
    var id = 'cal-' + Math.random().toString(36).slice(2);
    var l = el('label', '', label); l.htmlFor = id;
    var s = el('select'); s.id = id;
    options.forEach(function (o) { var op = el('option', '', o[1]); op.value = String(o[0]); if (o[0] === value) op.selected = true; s.appendChild(op); });
    wrap.append(l, s);
    return { wrap: wrap, input: s };
  }

  function openWalkIn(staffId, time) {
    var data = state.data;
    var activeStaff = data.staff.filter(function (s) { return s.active; });
    if (!activeStaff.length) { notify('Não há profissionais ativos para fazer o encaixe.', 'error'); return; }
    if (!activeStaff.some(function (s) { return s.id === staffId; })) staffId = activeStaff[0].id;
    var d = dialog('Encaixe');
    d.box.appendChild(el('p', 'a-muted a-small', 'Marcação feita por ti (cliente ao balcão, por telefone…). Fica logo confirmada.'));
    var f = el('form', 'a-form cal-form'); f.noValidate = true;
    var r = el('div', 'a-row');
    var date = field('Dia', 'date', data.date);
    var tm = field('Hora', 'time', time); tm.input.step = String(SNAP * 60);
    var sel = select('Profissional', activeStaff.map(function (s) { return [s.id, s.name]; }), staffId);
    r.append(date.wrap, tm.wrap, sel.wrap);
    f.appendChild(r);

    var fs = el('fieldset', 'a-fieldset cal-svcs'); fs.appendChild(el('legend', '', 'Serviços'));
    var boxes = [];
    data.services.forEach(function (s) {
      var lab = el('label', 'a-check');
      var cb = el('input'); cb.type = 'checkbox'; cb.value = String(s.id);
      lab.append(cb, document.createTextNode(' ' + s.name + ' '), el('span', 'a-muted a-small', '(' + s.duration + ' min, ' + s.priceLabel + ')'));
      fs.appendChild(lab);
      boxes.push({ s: s, cb: cb, lab: lab });
    });
    var total = el('p', 'a-muted a-small cal-total');
    fs.appendChild(total);
    f.appendChild(fs);
    var syncSvc = function () {
      var sid = +sel.input.value, mins = 0;
      boxes.forEach(function (x) {
        var can = x.s.staffIds.indexOf(sid) !== -1;
        x.cb.disabled = !can; if (!can) x.cb.checked = false;
        x.lab.classList.toggle('is-disabled', !can);
        if (x.cb.checked) mins += x.s.duration;
      });
      total.textContent = mins ? 'Duração: ' + mins + ' min (até às ' + toTime(toMin(tm.input.value || '00:00') + mins) + ')' : 'Escolhe pelo menos um serviço.';
    };
    sel.input.addEventListener('change', syncSvc);
    tm.input.addEventListener('change', syncSvc);
    fs.addEventListener('change', syncSvc);
    syncSvc();

    var name = field('Nome do cliente', 'text', ''); name.input.maxLength = 80; name.input.autocomplete = 'off';
    var phone = field('Telemóvel', 'tel', ''); phone.input.autocomplete = 'off'; phone.input.inputMode = 'tel'; phone.input.maxLength = 20; phone.input.placeholder = '912 345 678';
    var notes = field('Nota interna (opcional)', 'textarea', ''); notes.input.maxLength = 500; notes.input.rows = 2;
    f.append(name.wrap, phone.wrap, notes.wrap);
    var err = el('p', 'a-error'); err.hidden = true; err.setAttribute('role', 'alert'); f.appendChild(err);
    var submit = el('button', 'a-btn a-btn--primary', 'Fazer encaixe'); submit.type = 'submit';
    f.appendChild(submit);
    d.box.appendChild(f);

    var send = function (force) {
      var svcs = boxes.filter(function (x) { return x.cb.checked; }).map(function (x) { return x.s.id; });
      if (!svcs.length) { err.hidden = false; err.textContent = 'Escolhe pelo menos um serviço.'; return; }
      if (name.input.value.trim().length < 2) { err.hidden = false; err.textContent = 'Indica o nome do cliente.'; name.input.focus(); return; }
      if (!/^(\+?351)?9[1236]\d{7}$/.test(phone.input.value.replace(/[\s\-.()]/g, '').replace(/^00/, '+'))) { err.hidden = false; err.textContent = 'Indica um telemóvel português: 9 dígitos começados por 91, 92, 93 ou 96 (ex.: 912 345 678).'; phone.input.focus(); return; }
      if (!date.input.value || !tm.input.value) { err.hidden = false; err.textContent = 'Indica o dia e a hora.'; return; }
      err.hidden = true; submit.disabled = true;
      api.walkIn({ services: svcs, staff_id: sel.input.value, date: date.input.value, time: tm.input.value.slice(0, 5), name: name.input.value, phone: phone.input.value, notes: notes.input.value, force: force ? '1' : '0' }).then(function (r) {
        submit.disabled = false;
        if (r.status === 202 && r.data && r.data.warnings && r.data.warnings.length) {
          err.hidden = false; err.className = 'a-alert a-alert--warning';
          err.textContent = r.data.warnings.join(' ');
          submit.textContent = 'Fazer encaixe mesmo assim';
          submit.onclick = function (e) { e.preventDefault(); send(true); };
          return;
        }
        if (r.status !== 201) { err.hidden = false; err.className = 'a-error'; err.textContent = errMsg(r); return; }
        d.dlg.close();
        notify('Encaixe de ' + name.input.value.trim() + ' às ' + tm.input.value.slice(0, 5) + ' feito.' + (r.data.notified ? notifiedText(r) : ''));
        if (date.input.value !== state.date) go(date.input.value); else load();
      }, function () { submit.disabled = false; err.hidden = false; err.textContent = 'Sem ligação. O encaixe não foi feito.'; });
    };
    f.addEventListener('submit', function (e) { e.preventDefault(); send(false); });
    d.dlg.showModal();
    name.input.focus();
  }

  load();
})();
