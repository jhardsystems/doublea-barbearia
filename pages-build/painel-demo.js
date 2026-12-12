/*
 * DoubleA (GitHub Pages) — ligação do calendário do painel à base de dados de
 * demonstração que corre neste navegador (demo-db.js). Nada sai do navegador.
 */
(function () {
  'use strict';
  var CFG = window.DOUBLEA_PAGES || {};
  var BASE = (CFG.base || '').replace(/\/$/, '');
  var engine = null;
  function rpc(fn, args) {
    if (!engine) engine = import(BASE + '/assets/demo/demo-db.js?v=' + CFG.demoVersion);
    return engine.then(function (m) { return m.rpc(CFG, fn, args); }, function (err) {
      engine = null;
      console.error(err);
      return { status: 503, data: { message: 'Não foi possível iniciar a demonstração neste navegador. Recarrega a página.' } };
    });
  }
  window.DoubleaCalendarApi = {
    load: function (date) { return rpc('admin_calendar', { p_date: date }); },
    move: function (id, f) { return rpc('admin_move_booking', { p_id: id, p_date: f.date, p_time: f.time, p_staff: +f.staff_id, p_force: f.force === '1' }); },
    status: function (id, to) { return rpc('admin_change_status', { p_id: id, p_to: to }); },
    walkIn: function (f) {
      return rpc('admin_walk_in', { p: { services: f.services.map(String), staff_id: String(f.staff_id), date: f.date, time: f.time, name: f.name, phone: f.phone || '', notes: f.notes || '', force: f.force } });
    },
  };
})();
