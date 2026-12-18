// Painel DoubleA — pequenos comportamentos (sem dependências).
(function () {
  'use strict';
  // Confirmação antes de ações irreversíveis
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
  // Indisponibilidades: mostrar as horas conforme o tipo escolhido
  var mode = document.querySelector('[data-timeoff-mode]');
  if (mode) {
    var untilClose = document.querySelector('[data-until-close]');
    var help = document.querySelector('[data-mode-help]');
    var helps = {
      full: 'Fecha a barbearia (ou o profissional) o dia todo, do primeiro ao último dia.',
      daily: 'Bloqueia as mesmas horas em cada dia. Ex.: de 31/12 a 02/01, a partir das 18:00, até ao fecho.',
      range: 'Bloqueia tudo desde o primeiro dia à hora de início até ao último dia à hora de fim.'
    };
    var sync = function () {
      var full = mode.value === 'full';
      document.querySelectorAll('[data-time-field]').forEach(function (f) { f.hidden = full; });
      document.querySelectorAll('[data-end-time-field]').forEach(function (f) { f.hidden = full || (untilClose && untilClose.checked); });
      if (help) help.textContent = helps[mode.value] || '';
    };
    mode.addEventListener('change', sync);
    if (untilClose) untilClose.addEventListener('change', sync);
    sync();
  }
  // Menu: aberto por omissão em ecrãs largos
  var menu = document.querySelector('.a-menu');
  if (menu) {
    var mq = window.matchMedia('(min-width: 60rem)');
    var apply = function () { menu.open = mq.matches; };
    mq.addEventListener('change', apply);
    apply();
  }
})();
