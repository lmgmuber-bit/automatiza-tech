// Carnets del Registro Civil (AT-CUMPLECLICK-027). Sin build ni librerías.
// Contrato: POST registro-carnets-api.php, cabecera X-Registro-Key, cuerpo {f, pin}.
// La clave viaja en el fragmento (#k=...): se guarda en sessionStorage y se borra de la barra.
(() => {
  'use strict'
  const ENDPOINT = 'registro-carnets-api.php'
  const $ = (id) => document.getElementById(id)
  const params = new URLSearchParams(location.search)
  const f = (params.get('f') || '').trim()

  // Íconos Phosphor 2.1.1 (bold), en línea y decorativos. 'compartir' es «export» de la familia.
  const ICONOS = {
    descargar: 'M228,144v64a12,12,0,0,1-12,12H40a12,12,0,0,1-12-12V144a12,12,0,0,1,24,0v52H204V144a12,12,0,0,1,24,0Zm-108.49,8.49a12,12,0,0,0,17,0l40-40a12,12,0,0,0-17-17L140,115V32a12,12,0,0,0-24,0v83L96.49,95.51a12,12,0,0,0-17,17Z',
    compartir: 'M220,112v96a20,20,0,0,1-20,20H56a20,20,0,0,1-20-20V112A20,20,0,0,1,56,92H76a12,12,0,0,1,0,24H60v88H196V116H180a12,12,0,0,1,0-24h20A20,20,0,0,1,220,112ZM96.49,72.49,116,53v83a12,12,0,0,0,24,0V53l19.51,19.52a12,12,0,1,0,17-17l-40-40a12,12,0,0,0-17,0l-40,40a12,12,0,1,0,17,17Z',
    aviso: 'M240.26,186.1,152.81,34.23h0a28.74,28.74,0,0,0-49.62,0L15.74,186.1a27.45,27.45,0,0,0,0,27.71A28.31,28.31,0,0,0,40.55,228h174.9a28.31,28.31,0,0,0,24.79-14.19A27.45,27.45,0,0,0,240.26,186.1Zm-20.8,15.7a4.46,4.46,0,0,1-4,2.2H40.55a4.46,4.46,0,0,1-4-2.2,3.56,3.56,0,0,1,0-3.73L124,46.2a4.77,4.77,0,0,1,8,0l87.44,151.87A3.56,3.56,0,0,1,219.46,201.8ZM116,136V104a12,12,0,0,1,24,0v32a12,12,0,0,1-24,0Zm28,40a16,16,0,1,1-16-16A16,16,0,0,1,144,176Z',
  }
  const NS = 'http://www.w3.org/2000/svg'
  function icono(nombre, px = 22) {
    const s = document.createElementNS(NS, 'svg')
    s.setAttribute('viewBox', '0 0 256 256'); s.setAttribute('width', px); s.setAttribute('height', px)
    s.setAttribute('fill', 'currentColor'); s.setAttribute('aria-hidden', 'true'); s.setAttribute('focusable', 'false')
    const p = document.createElementNS(NS, 'path'); p.setAttribute('d', ICONOS[nombre]); s.appendChild(p)
    return s
  }
  const conTexto = (clase, nombreIcono, texto, tag) => {
    const el = document.createElement(tag); el.className = clase
    const sp = document.createElement('span'); sp.textContent = texto
    el.append(icono(nombreIcono), sp)
    return el
  }

  // Clave: del fragmento a sessionStorage y fuera de la barra. Nunca a la consola ni a la query.
  const LLAVE = 'rc-carnets-k:' + f
  let clave = ''
  try {
    const m = /(?:^|[#&])k=([^&]+)/.exec(location.hash)
    if (m) {
      clave = decodeURIComponent(m[1])
      try { sessionStorage.setItem(LLAVE, clave) } catch { /* sin almacenamiento: sirve mientras no se recargue */ }
      history.replaceState(null, '', location.pathname + location.search)
    } else {
      try { clave = sessionStorage.getItem(LLAVE) || '' } catch { clave = '' }
    }
  } catch { clave = '' }

  let pin = '' // solo en memoria, para «Actualizar»
  let ocupado = false

  function aviso(texto) {
    const el = $('estado')
    el.replaceChildren()
    if (!texto) { el.hidden = true; return }
    el.className = 'aviso error'
    el.append(icono('aviso'), document.createTextNode(texto))
    el.hidden = false
  }
  const mostrar = (entrada) => { $('entrada').hidden = !entrada; $('lista').hidden = entrada }
  const ENLACE_VENCIDO = 'Este enlace venció o ya no está disponible. Pide uno nuevo al equipo de CumpleClick.'

  function urlSegura(u) {
    try {
      const x = new URL(String(u), location.href)
      return x.origin === location.origin && /^https?:$/.test(x.protocol) ? x.href : ''
    } catch { return '' }
  }
  const nombreArchivo = (nombre, tipo) => {
    const base = String(nombre || 'carnet').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'carnet'
    const ext = /jpe?g/.test(tipo) ? 'jpg' : /webp/.test(tipo) ? 'webp' : /pdf/.test(tipo) ? 'pdf' : 'png'
    return `carnet-${base}.${ext}`
  }

  function puedeCompartirArchivos() {
    try {
      return typeof navigator.share === 'function' && typeof navigator.canShare === 'function' &&
        navigator.canShare({ files: [new File([''], 'x.png', { type: 'image/png' })] })
    } catch { return false }
  }

  async function compartir(c, href, boton) {
    boton.disabled = true
    try {
      const r = await fetch(href, { credentials: 'omit' })
      if (!r.ok) throw new Error('descarga')
      const blob = await r.blob()
      const tipo = blob.type || 'image/png'
      const archivo = new File([blob], nombreArchivo(c.nombre, tipo), { type: tipo })
      if (!navigator.canShare({ files: [archivo] })) { aviso('Este teléfono no puede compartir ese archivo. Usa «Descargar».'); return }
      await navigator.share({ files: [archivo], title: 'Carnet de ' + c.nombre })
    } catch (e) {
      if (e && e.name === 'AbortError') return // la persona cerró el menú de compartir
      aviso('No pudimos compartir el carnet. Prueba con «Descargar».')
    } finally { boton.disabled = false }
  }

  function tarjeta(c, compartible) {
    const li = document.createElement('li'); li.className = 'carnet'
    const href = urlSegura(c.url)
    if (href) {
      const img = document.createElement('img')
      img.src = href; img.alt = 'Carnet de ' + (c.nombre || ''); img.loading = 'lazy'; img.decoding = 'async'
      li.appendChild(img)
    }
    const n = document.createElement('p'); n.className = 'carnet-nombre'; n.textContent = c.nombre || ''
    const e = document.createElement('p'); e.className = 'carnet-etiqueta'; e.textContent = c.etiqueta || ''
    li.append(n, e)
    if (href) {
      const ac = document.createElement('div'); ac.className = 'acciones'
      const d = conTexto('btn btn-azul', 'descargar', 'Descargar', 'a'); d.href = href
      d.setAttribute('download', nombreArchivo(c.nombre, ''))
      d.setAttribute('aria-label', 'Descargar el carnet de ' + (c.nombre || ''))
      ac.appendChild(d)
      if (compartible) {
        const b = conTexto('btn btn-claro', 'compartir', 'Compartir', 'button'); b.type = 'button'
        b.setAttribute('aria-label', 'Compartir el carnet de ' + (c.nombre || ''))
        b.addEventListener('click', () => compartir(c, href, b))
        ac.appendChild(b)
      }
      li.appendChild(ac)
    }
    return li
  }

  function pintar(d) {
    const carnets = Array.isArray(d.carnets) ? d.carnets : []
    $('institucion').textContent = d.institucion || d.feria || ''
    $('cuenta').textContent = carnets.length === 1 ? '1 carnet' : carnets.length + ' carnets'
    $('vacio').hidden = carnets.length > 0
    const compartible = puedeCompartirArchivos()
    $('grilla').replaceChildren(...carnets.map((c) => tarjeta(c, compartible)))
    mostrar(false)
  }

  async function pedir() {
    if (ocupado) return
    ocupado = true
    const botones = [$('btn-entrar'), $('btn-actualizar')]
    botones.forEach((b) => { b.disabled = true })
    aviso('')
    try {
      const r = await fetch(ENDPOINT, {
        method: 'POST', credentials: 'omit', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-Registro-Key': clave },
        body: JSON.stringify({ f, pin }),
      })
      let d = {}
      try { d = await r.json() } catch { /* cuerpo vacío */ }
      if (r.ok && d && d.ok) { pintar(d); return }
      if (r.status === 403 && d.error === 'pin_incorrecto') {
        pin = ''; mostrar(true); $('pin').value = ''; $('pin').focus()
        aviso('PIN incorrecto. Revísalo e inténtalo otra vez.')
      } else if (r.status === 429) {
        const s = Math.max(1, Math.ceil(Number(d.retry_after) || 0))
        aviso(s > 1 ? 'Demasiados intentos. Espera ' + s + ' segundos y prueba de nuevo.' : 'Demasiados intentos. Espera un momento y prueba de nuevo.')
      } else if (r.status === 403 || r.status === 404) {
        mostrar(true); $('form-pin').hidden = true
        aviso(ENLACE_VENCIDO)
      } else {
        aviso('Algo salió mal de nuestro lado. Inténtalo otra vez en un rato.')
      }
    } catch {
      aviso('Sin conexión. Revisa el internet e inténtalo otra vez.')
    } finally {
      ocupado = false
      botones.forEach((b) => { b.disabled = false })
    }
  }

  $('form-pin').addEventListener('submit', (ev) => {
    ev.preventDefault()
    const v = $('pin').value.trim()
    if (!/^\d{6}$/.test(v)) { aviso('El PIN tiene 6 números.'); $('pin').focus(); return }
    pin = v
    pedir()
  })
  $('pin').addEventListener('input', (ev) => { ev.target.value = ev.target.value.replace(/\D/g, '').slice(0, 6) })
  $('btn-actualizar').addEventListener('click', pedir)

  if (!f || !clave) {
    mostrar(true); $('form-pin').hidden = true
    aviso(ENLACE_VENCIDO)
  } else {
    mostrar(true)
    $('pin').focus()
  }
})()
