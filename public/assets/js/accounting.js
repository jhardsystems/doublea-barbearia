// Contabilidade: escolher vários dias no calendário e ver os valores do gráfico.
// Sem JavaScript, cada dia, semana e mês continua a ser uma ligação normal.
(function () {
  'use strict';
  var cal = document.querySelector('[data-ac-cal]');
  if (cal) {
    var KEY = 'inicio';
    var hint = cal.querySelector('[data-ac-hint]');
    var days = Array.prototype.slice.call(cal.querySelectorAll('[data-day]'));
    var first = new URLSearchParams(location.search).get(KEY);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(first || '')) first = null;
    var idle = 'Toca no primeiro dia e depois no último. Para um dia só, toca duas vezes nele.';
    var pt = function (iso) { var p = iso.split('-'); return +p[2] + '/' + p[1] + '/' + p[0]; };

    var draw = function (last) {
      var a = first && last && last < first ? last : first;
      var b = first && last && last > first ? last : first;
      days.forEach(function (d) {
        var iso = d.getAttribute('data-day');
        d.classList.toggle('is-pick', !!first && iso >= a && iso <= b);
      });
      cal.classList.toggle('is-picking', !!first);
      hint.textContent = first ? 'Começa a ' + pt(first) + '. Toca no último dia, ou outra vez no mesmo para ver só esse.' : idle;
      if (first) {
        var cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'ac-cancel';
        cancel.textContent = 'Desistir';
        cancel.addEventListener('click', function () { first = null; draw(); });
        hint.appendChild(document.createTextNode(' '));
        hint.appendChild(cancel);
      }
      // a escolha continua ao mudar de mês
      cal.querySelectorAll('[data-ac-month]').forEach(function (l) {
        var u = new URL(l.href);
        if (first) u.searchParams.set(KEY, first); else u.searchParams.delete(KEY);
        l.href = u.href;
      });
    };
    days.forEach(function (d) {
      var iso = d.getAttribute('data-day');
      d.addEventListener('click', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        if (!first) { first = iso; draw(); return; }
        var from = iso < first ? iso : first;
        var to = iso < first ? first : iso;
        location.href = cal.getAttribute('data-url').replace('INICIO', from).replace('FIM', to);
      });
      d.addEventListener('mouseenter', function () { if (first) draw(iso); });
    });
    draw();
  }

  var chart = document.querySelector('[data-ac-chart]');
  if (chart) {
    var tip = chart.querySelector('[data-ac-tip]');
    var show = function (hit) {
      tip.textContent = hit.getAttribute('data-tip');
      tip.hidden = false;
      var box = chart.getBoundingClientRect();
      var r = hit.getBoundingClientRect();
      var x = r.left + r.width / 2 - box.left - tip.offsetWidth / 2;
      tip.style.left = Math.max(0, Math.min(x, box.width - tip.offsetWidth)) + 'px';
    };
    chart.querySelectorAll('.ac-hit').forEach(function (hit) {
      ['pointerenter', 'click'].forEach(function (ev) { hit.addEventListener(ev, function () { show(hit); }); });
    });
    chart.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') tip.hidden = true; });
  }
})();
