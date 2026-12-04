// Painel DoubleA — pequenos comportamentos (sem dependências).
(function () {
  'use strict';
  // Confirmação antes de ações irreversíveis
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
  // Indisponibilidades: mostrar horas só quando não é "dias completos"
  var toggle = document.querySelector('[data-toggle-times]');
  if (toggle) {
    var sync = function () {
      document.querySelectorAll('[data-time-field]').forEach(function (f) { f.hidden = toggle.checked; });
    };
    toggle.addEventListener('change', sync);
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
