/* CumpleClick, sitio público: menú del celular, barra de acción y formulario de eventos. Sin librerías.
   Rediseño del 30-nov-2026 (AT-CUMPLECLICK-030). El movimiento es CSS; aquí no se anima nada. */
(function () {
  'use strict';

  /* La raíz del sitio se calcula desde este mismo archivo (js/sitio.js), así la página funciona igual en la raíz del
     dominio, en eventos/ o en una carpeta de vista previa. */
  var script = document.currentScript;
  var BASE = script ? new URL('..', script.src).href : '/';

  /* ---------- Menú del celular ---------- */
  var boton = document.getElementById('menu-boton');
  var menu = document.getElementById('menu-principal');
  function abrirMenu(si) {
    menu.classList.toggle('abierto', si);
    document.body.classList.toggle('menu-abierto', si);
    boton.setAttribute('aria-expanded', si ? 'true' : 'false');
    boton.setAttribute('aria-label', si ? 'Cerrar menú' : 'Abrir menú');
  }
  if (boton && menu) {
    boton.addEventListener('click', function () { abrirMenu(boton.getAttribute('aria-expanded') !== 'true'); });
    menu.addEventListener('click', function (e) { if (e.target.closest('a')) abrirMenu(false); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && boton.getAttribute('aria-expanded') === 'true') { abrirMenu(false); boton.focus(); }
    });
    /* Si la ventana crece hasta el menú de escritorio, el panel no puede quedar abierto. */
    var escritorio = window.matchMedia('(min-width: 1120px)');
    var alCambiar = function (e) { if (e.matches) abrirMenu(false); };
    if (escritorio.addEventListener) escritorio.addEventListener('change', alCambiar);
    else if (escritorio.addListener) escritorio.addListener(alCambiar);
  }

  /* ---------- Barra de acción: aparece cuando los botones de la portada ya no se ven ----------
     Aquí sí sirve IntersectionObserver: si avisa tarde, lo único que se atrasa es una barra de atajos; el
     contenido nunca depende de él (las revelaciones son CSS). */
  var accion = document.getElementById('accion');
  var botones = document.getElementById('botones-portada');
  if (accion) {
    accion.hidden = false;
    if (botones && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (entradas) {
        accion.classList.toggle('visible', !entradas[0].isIntersecting);
      }).observe(botones);
    } else {
      accion.classList.add('visible');
    }
  }

  /* ---------- Chat desde la barra de acción ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-abrir-chat]');
    if (!b) return;
    if (window.ccChat && typeof window.ccChat.abrir === 'function') {
      window.ccChat.abrir();
    } else {
      window.open('https://wa.me/' + (document.body.getAttribute('data-whatsapp') || ''), '_blank', 'noopener');
    }
  });

  /* ---------- Formulario de eventos ----------
     Guarda la solicitud en api/contacto.php (cc_leads) y el servidor avisa por correo. Los mensajes de error del
     servidor llegan por campo y se muestran junto al campo, además del resumen en el estado. */
  var MENSAJES = {
    nombre: 'Escribe tu nombre.',
    telefono: 'Escribe un teléfono para responderte.',
    tipo: 'Elige el tipo de evento.',
    consentimiento: 'Necesitamos tu autorización para responderte.'
  };

  function marcar(form, nombre, mensaje) {
    var campo = form.elements[nombre];
    if (!campo) return null;
    if (campo.length && !campo.tagName) campo = campo[0];
    var caja = campo.closest('.campo, .acepto');
    if (caja) {
      caja.classList.toggle('con-error', !!mensaje);
      var previo = caja.querySelector('.campo__error');
      if (previo) previo.remove();
      if (mensaje && caja.classList.contains('campo')) {
        var p = document.createElement('p');
        p.className = 'campo__error';
        p.id = (campo.id || nombre) + '-error';
        p.textContent = mensaje;
        caja.appendChild(p);
      }
    }
    campo.setAttribute('aria-invalid', mensaje ? 'true' : 'false');
    var describe = (campo.getAttribute('aria-describedby') || '').split(' ').filter(function (id) {
      return id && !/-error$/.test(id);
    });
    if (mensaje && caja && caja.classList.contains('campo')) describe.push((campo.id || nombre) + '-error');
    if (describe.length) campo.setAttribute('aria-describedby', describe.join(' '));
    else campo.removeAttribute('aria-describedby');
    return campo;
  }

  function iniciarFormulario(form) {
    var estado = form.querySelector('.cotizar__estado');
    var enviar = form.querySelector('button[type="submit"]');
    if (!estado || !enviar) return;

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var d = new FormData(form);
      var errores = {};
      if (String(d.get('nombre') || '').trim().length < 2) errores.nombre = MENSAJES.nombre;
      if (String(d.get('telefono') || '').trim() === '') errores.telefono = MENSAJES.telefono;
      if (!d.get('tipo')) errores.tipo = MENSAJES.tipo;
      if (d.get('consentimiento') !== 'on') errores.consentimiento = MENSAJES.consentimiento;

      ['nombre', 'telefono', 'tipo', 'fecha', 'mensaje', 'consentimiento'].forEach(function (n) { marcar(form, n, errores[n] || ''); });
      var faltan = Object.keys(errores);
      estado.className = 'cotizar__estado';
      if (faltan.length) {
        estado.classList.add('cotizar__estado--error');
        estado.textContent = errores[faltan[0]];
        var primero = form.elements[faltan[0]];
        if (primero && primero.focus) primero.focus();
        return;
      }

      var datos = {
        nombre: d.get('nombre'),
        telefono: d.get('telefono'),
        /* El país viaja aparte: el servidor arma el número final con este código y valida el largo contra ese país. */
        pais_telefono: d.get('pais_telefono') || 'cl',
        tipo: d.get('tipo'),
        fecha: d.get('fecha') || '',
        mensaje: d.get('mensaje') || '',
        consentimiento: true,
        website: d.get('website') || ''
      };

      estado.textContent = 'Enviando tu solicitud…';
      enviar.disabled = true;
      fetch(BASE + 'api/contacto.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(datos)
      })
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          if (!res.ok || !res.j.ok) {
            var campos = (res.j && res.j.fields) || {};
            Object.keys(campos).forEach(function (n) { marcar(form, n, campos[n]); });
            var primero = Object.keys(campos)[0];
            throw new Error(primero ? campos[primero] : (res.j && res.j.error) || 'No pudimos registrar tu solicitud.');
          }
          estado.classList.add('cotizar__estado--ok');
          estado.textContent = '¡Listo! Recibimos tu solicitud (referencia ' + res.j.reference + '). Te contactamos por WhatsApp con la disponibilidad.';
          form.reset();
          window.dispatchEvent(new CustomEvent('cumpleclick:lead-created', { detail: { reference: res.j.reference } }));
        })
        .catch(function (error) {
          estado.classList.add('cotizar__estado--error');
          estado.textContent = (error && error.message) || 'No pudimos registrar tu solicitud. Intenta de nuevo o escríbenos por WhatsApp.';
        })
        .then(function () { enviar.disabled = false; });
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('form.cotizar'), iniciarFormulario);
})();
