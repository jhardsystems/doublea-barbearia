/*
 * DoubleA — ligação da versão estática (GitHub Pages) ao Supabase.
 * Só é incluído pelo build do Pages (pages-build/build.mjs). Na HostGator não existe.
 *
 *  - window.DoubleaApi: substitui a API PHP usada por booking.js (mesmas respostas).
 *  - Página inicial: atualiza "próximas horas livres", "aberto agora" e o dia de hoje.
 *  - marcacao.html: mostra, cancela e exporta para o calendário a marcação do link.
 */
(function () {
  'use strict';
  var CFG = window.DOUBLEA_PAGES || {};
  var BASE = (CFG.base || '').replace(/\/$/, '');

  function rpc(fn, args) {
    return fetch(CFG.url + '/rest/v1/rpc/' + fn, {
      method: 'POST',
      headers: { 'apikey': CFG.key, 'Authorization': 'Bearer ' + CFG.key, 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(args || {}),
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        var status = res.ok ? ((data && data._status) || 200) : res.status;
        if (!res.ok && data && data.message && !data.error) data = { error: 'server_error', message: 'Ocorreu um erro inesperado. Tenta novamente dentro de instantes.' };
        return { status: status, ok: status < 400, data: data };
      });
    });
  }

  function manageUrl(ref, token) { return BASE + '/marcacao?ref=' + encodeURIComponent(ref) + '&t=' + encodeURIComponent(token); }

  // ---------- calendário (.ics), gerado no navegador ----------
  function icsBlobUrl(b) {
    var s = CFG.business || {};
    var z = function (iso) { return new Date(iso).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, ''); };
    var esc = function (v) { return String(v || '').replace(/\\/g, '\\\\').replace(/[,;]/g, '\\$&').replace(/\r?\n/g, '\\n'); };
    var names = (b.services || []).map(function (x) { return x.name; }).join(', ');
    var lines = [
      'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//DoubleA//Marcacoes//PT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
      'BEGIN:VEVENT', 'UID:' + b.reference + '@doublea', 'DTSTAMP:' + z(new Date().toISOString()),
      'DTSTART:' + z(b.startsAt), 'DTEND:' + z(b.endsAt),
      'SUMMARY:' + esc((s.name || 'DoubleA') + ' — ' + names),
      'LOCATION:' + esc(s.address || ''),
      'DESCRIPTION:' + esc('Referência ' + b.reference + '. Profissional: ' + b.staff),
      'STATUS:' + (b.status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
      'END:VEVENT', 'END:VCALENDAR',
    ];
    return URL.createObjectURL(new Blob([lines.join('\r\n') + '\r\n'], { type: 'text/calendar;charset=utf-8' }));
  }

  // ---------- adaptador para booking.js ----------
  window.DoubleaApi = function (path, opts) {
    opts = opts || {};
    var q = {};
    var qs = path.indexOf('?') >= 0 ? path.slice(path.indexOf('?') + 1) : '';
    qs.split('&').forEach(function (kv) { if (kv) { var p = kv.split('='); q[decodeURIComponent(p[0])] = decodeURIComponent(p[1] || ''); } });
    var route = path.split('?')[0];
    if (route === '/config') return rpc('booking_config');
    if (route === '/dias') return rpc('booking_days', { p_services: q.services, p_staff: q.staff || 'any', p_from: q.from || null, p_days: parseInt(q.days || '14', 10) });
    if (route === '/horarios') return rpc('booking_slots', { p_services: q.services, p_staff: q.staff || 'any', p_date: q.date || null });
    if (route === '' && opts.method === 'POST') {
      return rpc('create_booking', { p: opts.body }).then(function (r) {
        if (r.status === 201) {
          r.data.manageUrl = manageUrl(r.data.reference, r.data.token);
          r.data.icsUrl = icsBlobUrl(r.data);
        }
        return r;
      });
    }
    return Promise.resolve({ status: 404, ok: false, data: { error: 'not_found', message: 'Pedido inválido.' } });
  };

  // ---------- marcar.html: pré-seleção vinda da página inicial (?servico=&data=&hora=) ----------
  function preselect() {
    var root = document.querySelector('[data-booking]');
    if (!root) return;
    var p = new URL(window.location.href).searchParams;
    if (/^\d+$/.test(p.get('servico') || '')) root.setAttribute('data-preselect', p.get('servico'));
    if (/^\d{4}-\d{2}-\d{2}$/.test(p.get('data') || '')) root.setAttribute('data-pre-date', p.get('data'));
    if (/^([01]\d|2[0-3]):[0-5]\d$/.test(p.get('hora') || '')) root.setAttribute('data-pre-time', p.get('hora'));
  }

  // ---------- página inicial: dados que mudam com o tempo ----------
  var WD = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
  var WD_SHORT = ['', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];
  var MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
  function isoWd(iso) { var d = new Date(iso + 'T12:00:00Z'); return ((d.getUTCDay() + 6) % 7) + 1; }
  function addDays(iso, n) { var d = new Date(iso + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function shortDate(iso) { var d = new Date(iso + 'T12:00:00Z'); return WD_SHORT[isoWd(iso)] + ', ' + d.getUTCDate() + ' ' + MONTHS[d.getUTCMonth()]; }

  function openStatus(info) {
    var hours = {}; info.hours.forEach(function (h) { hours[h.weekday] = h; });
    var wd = info.weekday, h = hours[wd], t = info.now;
    if (!info.shopClosedNow && h.open && t >= h.opens && t < h.closes) {
      for (var i = 0; i < h.breaks.length; i++) {
        var b = h.breaks[i];
        if (t >= b.starts_at && t < b.ends_at) return { open: false, label: 'Em pausa, reabre às ' + b.ends_at };
      }
      return { open: true, label: 'Aberto agora, até às ' + h.closes };
    }
    if (!info.shopClosedNow && h.open && t < h.opens) return { open: false, label: 'Fechado agora, abre hoje às ' + h.opens };
    for (var k = 1; k <= 7; k++) {
      var n = ((wd - 1 + k) % 7) + 1;
      if (hours[n].open) return { open: false, label: 'Fechado agora, abre ' + (k === 1 ? 'amanhã' : WD[n].toLowerCase()) + ' às ' + hours[n].opens };
    }
    return { open: false, label: 'Fechado' };
  }

  function setStatus(el, st) {
    if (!el) return;
    var dot = el.querySelector('.status-dot');
    var note = el.querySelector('.booth__status-note');
    el.textContent = '';
    if (dot) { dot.classList.toggle('is-open', st.open); el.appendChild(dot); }
    el.appendChild(document.createTextNode((dot ? '' : '') + st.label));
    if (note) { el.appendChild(document.createTextNode(' ')); el.appendChild(note); }
  }

  function home() {
    if (document.body.getAttribute('data-page') !== 'home') return;
    rpc('site_info').then(function (r) {
      if (!r.ok) return;
      var info = r.data;
      var st = openStatus(info);
      setStatus(document.querySelector('.booth__status'), st);
      setStatus(document.querySelector('.location__now'), st);
      // Dia de hoje na tabela do horário
      document.querySelectorAll('table.hours tbody tr').forEach(function (tr, i) {
        var on = i + 1 === info.weekday;
        tr.classList.toggle('is-today', on);
        var th = tr.querySelector('th');
        var tag = th && th.querySelector('.hours__today');
        if (tag && !on) tag.remove();
        if (!tag && on && th) { th.appendChild(document.createTextNode(' ')); var s = document.createElement('span'); s.className = 'hours__today'; s.textContent = 'hoje'; th.appendChild(s); }
      });
      var stamp = document.querySelector('.strip__stamp span');
      if (stamp) { var p = info.today.split('-'); stamp.textContent = p[2] + '.' + p[1] + '.' + p[0]; }

      // Próximas horas livres (primeiro serviço em destaque)
      var featured = info.services.filter(function (s) { return s.is_featured; });
      var svc = (featured[0] || info.services[0]);
      var box = document.querySelector('.booth__next');
      if (!svc || !box) return;
      rpc('next_slots', { p_service: svc.id, p_max: 3 }).then(function (r2) {
        if (!r2.ok || !Array.isArray(r2.data)) return;
        var title = box.querySelector('.booth__next-title');
        var list = box.querySelector('.next-slots');
        var empty = box.querySelector('.next-slots__empty');
        if (r2.data.length === 0) {
          if (list) list.remove();
          if (!empty) { empty = document.createElement('p'); empty.className = 'next-slots__empty'; empty.textContent = 'Sem horas livres nos próximos dias para marcação online. Vê outros dias ao marcar ou contacta a barbearia.'; title.after(empty); }
          var sp = title.querySelector('span'); if (sp) sp.remove();
          return;
        }
        if (empty) empty.remove();
        if (!list) { list = document.createElement('ol'); list.className = 'next-slots'; list.setAttribute('role', 'list'); title.after(list); }
        list.textContent = '';
        var tomorrow = addDays(info.today, 1);
        r2.data.forEach(function (s) {
          var li = document.createElement('li');
          var a = document.createElement('a');
          a.className = 'next-slot';
          a.href = BASE + '/marcar?servico=' + s.serviceId + '&data=' + s.date + '&hora=' + encodeURIComponent(s.time);
          a.innerHTML = '<span class="next-slot__day"></span><span class="next-slot__time"></span><span class="visually-hidden"></span>';
          a.children[0].textContent = s.date === info.today ? 'hoje' : (s.date === tomorrow ? 'amanhã' : shortDate(s.date));
          a.children[1].textContent = s.time;
          a.children[2].textContent = ': marcar ' + s.service + ' nesta hora';
          li.appendChild(a);
          list.appendChild(li);
        });
        var span = title.querySelector('span');
        if (!span) { span = document.createElement('span'); title.appendChild(document.createTextNode(' ')); title.appendChild(span); }
        span.textContent = 'para ' + r2.data[0].service.toLowerCase();
      });
    }).catch(function () {});
  }

  // ---------- marcacao.html ----------
  function manage() {
    var box = document.querySelector('[data-manage]');
    if (!box) return;
    var $ = function (s) { return document.querySelector(s); };
    var p = new URL(window.location.href).searchParams;
    var ref = (p.get('ref') || '').toUpperCase(), token = p.get('t') || '';

    function flash(type, msg) {
      var f = $('[data-m-flash]');
      f.textContent = '';
      var d = document.createElement('div');
      d.className = 'alert alert--' + type;
      d.setAttribute('role', 'status');
      var pp = document.createElement('p'); pp.textContent = msg; d.appendChild(pp);
      f.appendChild(d);
    }

    function show(b) {
      $('[data-m-loading]').hidden = true;
      $('[data-m-ref-line]').hidden = false;
      $('[data-m-ref]').textContent = b.reference;
      var st = $('[data-m-status]');
      st.className = 'status status--' + b.status;
      st.textContent = b.statusLabel;
      $('[data-m-date]').textContent = b.dateLabel.charAt(0).toUpperCase() + b.dateLabel.slice(1);
      $('[data-m-time]').textContent = b.time + '–' + b.endTime;
      var svc = $('[data-m-services]');
      svc.textContent = '';
      b.services.forEach(function (s) {
        var span = document.createElement('span'); span.className = 'ticket__svc'; span.textContent = s.name + ' ';
        var m = document.createElement('span'); m.className = 'muted'; m.textContent = '(' + s.durationLabel + ', ' + s.priceLabel + ')';
        span.appendChild(m); svc.appendChild(span);
      });
      $('[data-m-staff]').textContent = b.staff;
      $('[data-m-total]').textContent = b.totalLabel;
      $('[data-m-name]').textContent = b.customerName;
      $('[data-m-pending]').hidden = b.status !== 'pending';
      var active = (b.status === 'pending' || b.status === 'confirmed') && !b.isPast;
      var ics = $('[data-m-ics]');
      ics.hidden = !active;
      ics.onclick = function () {
        var a = document.createElement('a');
        a.href = icsBlobUrl(b); a.download = 'doublea-' + b.reference + '.ics';
        document.body.appendChild(a); a.click(); a.remove();
      };
      $('[data-m-cancel-box]').hidden = !b.canCancel;
      $('[data-m-contact]').hidden = b.canCancel || !active;
      $('[data-m-ticket]').hidden = false;
    }

    function notFound() {
      $('[data-m-loading]').hidden = true;
      $('[data-m-notfound]').hidden = false;
    }

    if (!/^[A-Z0-9]{6}$/.test(ref) || !/^[a-f0-9]{48}$/.test(token)) { notFound(); return; }
    rpc('get_booking', { p_ref: ref, p_token: token }).then(function (r) {
      if (!r.ok) { notFound(); return; }
      show(r.data);
    }).catch(function () {
      $('[data-m-loading]').textContent = 'Não foi possível carregar a marcação. Verifica a ligação à internet e recarrega a página.';
    });

    $('[data-m-cancel]').addEventListener('click', function () {
      if (!window.confirm('Cancelar esta marcação? O horário fica livre para outra pessoa.')) return;
      var btn = this;
      btn.disabled = true;
      rpc('cancel_booking', { p_ref: ref, p_token: token }).then(function (r) {
        btn.disabled = false;
        if (r.ok) { show(r.data); flash('success', r.data.message); }
        else flash('error', (r.data && r.data.message) || 'Já não é possível cancelar esta marcação online. Contacta a barbearia.');
      }).catch(function () {
        btn.disabled = false;
        flash('error', 'Não foi possível cancelar. Verifica a ligação à internet e tenta novamente.');
      });
    });
  }

  preselect();
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { home(); manage(); });
  } else { home(); manage(); }
})();
