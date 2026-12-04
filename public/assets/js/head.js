// Carregado no <head> sem defer: marca o JavaScript ativo e aplica as preferências antes da
// primeira pintura (evita o "clarão" ao abrir no modo noite). Preferências guardadas apenas
// no navegador (localStorage), nunca enviadas ao servidor.
(function () {
  var root = document.documentElement;
  root.classList.replace('no-js', 'js');
  try {
    // ?tema=dia|noite força o tema só nesta visita (útil para partilhar ou para capturas), sem o guardar
    var forced = /[?&]tema=(dia|noite)\b/.exec(location.search);
    var tema = forced ? forced[1] : localStorage.getItem('doublea-tema');
    if (tema === 'dia' || tema === 'noite') root.setAttribute('data-tema', tema);
    if (localStorage.getItem('doublea-movimento') === 'pausa') root.classList.add('motion-paused');
  } catch (e) { /* armazenamento indisponível */ }
})();
