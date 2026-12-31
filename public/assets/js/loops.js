/* Loops: solo abrir y cerrar hojas; lo demás son formularios normales. */
(function () {
  var raiz = document.getElementById('loops');
  var abre = function (d) { if (d && !d.open) d.showModal(); };

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-abre]');
    if (b) return abre(document.getElementById(b.dataset.abre));
    var d = e.target.closest('dialog.ta-hoja');
    if (d && (e.target === d || e.target.closest('[data-cerrar]'))) d.close();
  });

  // La unidad y lo que queda solo se preguntan si no los sabe ya el módulo.
  var ajusta = function (s) {
    var f = s.form;
    f.querySelectorAll('[data-si]').forEach(function (x) {
      x.hidden = x.dataset.si === 'mano' ? s.value !== '' : s.value !== '' && s.value.indexOf('journal:') !== 0;
    });
  };
  document.querySelectorAll('[data-fuente]').forEach(function (s) {
    ajusta(s);
    s.addEventListener('change', function () { ajusta(s); });
  });

  // Un doble toque no apunta dos tiradas.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.dataset.enviado || (f.dataset.seguro && !confirm(f.dataset.seguro))) return e.preventDefault();
    f.dataset.enviado = '1';
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-enviado]').forEach(function (f) { delete f.dataset.enviado; });
  });

  abre(document.getElementById(raiz.dataset.abrir || '-'));
  // Al recargar no tiene que volver a salir la misma hoja.
  if (location.search) history.replaceState(null, '', location.pathname);
})();
