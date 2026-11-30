/* Marco del panel: abre y cierra el menú del celular y las hojas «Más».
   [data-abre="<id>"] abre ese elemento (<nav>: clase "abierto"; <dialog>: showModal);
   [data-cierra] lo cierra; Escape y el clic en el fondo también; el foco vuelve al botón. */
(function () {
  'use strict';
  var origen = null;

  function marcar(id, abierto) {
    document.querySelectorAll('[data-abre="' + id + '"]').forEach(function (b) {
      b.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    });
  }
  function abrir(el, boton) {
    origen = boton || null;
    if (el.tagName === 'DIALOG') {
      if (typeof el.showModal === 'function') { el.showModal(); } else { el.setAttribute('open', ''); }
    } else {
      el.classList.add('abierto');
      var cerrarBtn = el.querySelector('[data-cierra]');
      if (cerrarBtn) { cerrarBtn.focus(); }
    }
    marcar(el.id, true);
  }
  function cerrar(el) {
    if (el.tagName === 'DIALOG') {
      if (typeof el.close === 'function') { el.close(); } else { el.removeAttribute('open'); }
    } else {
      el.classList.remove('abierto');
    }
    marcar(el.id, false);
    if (origen) { origen.focus(); origen = null; }
  }
  function abiertoAhora() {
    return document.querySelector('nav.abierto, dialog[open]');
  }

  document.addEventListener('click', function (e) {
    var abre = e.target.closest('[data-abre]');
    if (abre) {
      var el = document.getElementById(abre.getAttribute('data-abre'));
      if (el) { abrir(el, abre); }
      return;
    }
    var cierra = e.target.closest('[data-cierra]');
    if (cierra) {
      var cont = cierra.closest('nav.abierto, dialog');
      if (cont) { cerrar(cont); }
      return;
    }
    var hoja = abiertoAhora();
    if (!hoja) { return; }
    // Fondo de un <dialog>: el clic cae sobre el propio elemento. Menú: cualquier toque fuera de él.
    if (hoja.tagName === 'DIALOG' ? e.target === hoja : !hoja.contains(e.target)) { cerrar(hoja); }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    var menu = document.querySelector('nav.abierto');
    if (menu) { e.preventDefault(); cerrar(menu); }
  });

  // <dialog> se cierra solo con Escape: mantener aria-expanded y el foco al día.
  document.addEventListener('close', function (e) {
    if (e.target.tagName === 'DIALOG') {
      marcar(e.target.id, false);
      if (origen) { origen.focus(); origen = null; }
    }
  }, true);
})();
