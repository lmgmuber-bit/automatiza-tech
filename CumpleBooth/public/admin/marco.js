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
    if (el.tagName === 'DIALOG') {
      // Un <dialog> y el menú del celular no conviven abiertos: el menú se cierra primero.
      var menuAbierto = document.querySelector('nav.abierto');
      if (menuAbierto) { menuAbierto.classList.remove('abierto'); marcar(menuAbierto.id, false); }
    }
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
    // Con un <dialog> abierto manda el diálogo: su manejo nativo de Tab y Escape no se toca.
    if (document.querySelector('dialog[open]')) { return; }
    var menu = document.querySelector('nav.abierto');
    if (!menu) { return; }
    if (e.key === 'Escape') { e.preventDefault(); cerrar(menu); return; }
    // Menú del celular abierto (cubre la página): Tab y Mayús+Tab dan la vuelta dentro del menú.
    if (e.key !== 'Tab' || getComputedStyle(menu).position !== 'fixed') { return; }
    var foco = Array.prototype.filter.call(
      menu.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]), select, textarea'),
      function (x) { return x.offsetParent !== null; });
    if (!foco.length) { return; }
    var primero = foco[0], ultimo = foco[foco.length - 1];
    if (!menu.contains(document.activeElement)) { e.preventDefault(); primero.focus(); }
    else if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
    else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
  });

  // <dialog> se cierra solo con Escape: mantener aria-expanded y el foco al día.
  document.addEventListener('close', function (e) {
    if (e.target.tagName === 'DIALOG') {
      marcar(e.target.id, false);
      if (origen) { origen.focus(); origen = null; }
    }
  }, true);
})();
