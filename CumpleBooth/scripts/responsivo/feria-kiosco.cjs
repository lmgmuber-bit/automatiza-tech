// Recorrido y medición del kiosco de feria en local (AT-CUMPLECLICK-031). Hermano de barrido.cjs.
// Uso: node feria-kiosco.cjs <ancho> <alto> <carpeta-salida> [dpr]
// Variables: FERIA_BASE (servidor local con /probar, por omisión http://localhost:5290), FERIA_CARA (foto para la
// cámara falsa; sin ella se pinta una figura), FERIA_ESPERA_ABANDONO_MS (tiempo corto para probar el abandono, 3000),
// CHROME_PATH. Un evento con dos mundos o dos modos pasa por «experiencia» y «mundo»; uno de un solo mundo debe entrar
// directo. Nunca apuntar a PROD: el recorrido reserva números y sube fotos.
// Por pantalla: controles fuera de la pantalla, controles bajo 44 px, tapados, letra mínima, imágenes estiradas
// (natural vs pintado × densidad). Al final, comprobaciones del recorrido: reinicio tras la despedida con la
// autorización sin marcar, «Inicio del evento» a la portada, entrada directa y abandono.
const path = require('node:path')
const fs = require('node:fs')
const puppeteer = require(path.join(__dirname, '..', '..', 'node_modules', 'puppeteer-core'))

const W = Number(process.argv[2] || 390)
const H = Number(process.argv[3] || 844)
const OUT = path.resolve(process.argv[4] || 'feria-kiosco-' + W)
const DPR = Number(process.argv[5] || 1.5)
const BASE = (process.env.FERIA_BASE || 'http://localhost:5290').replace(/\/$/, '')
const CARA = process.env.FERIA_CARA || ''
const ABANDONO = Number(process.env.FERIA_ESPERA_ABANDONO_MS || 3000)
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe'
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(BASE)) { console.error('FERIA_BASE debe ser local'); process.exit(2) }
const esperar = (ms) => new Promise((r) => setTimeout(r, ms))

const MEDIR = () => {
  const vw = innerWidth, vh = innerHeight
  const visible = (el) => {
    const s = getComputedStyle(el), r = el.getBoundingClientRect()
    return s.visibility !== 'hidden' && s.display !== 'none' && Number(s.opacity) > 0.05 && r.width > 1 && r.height > 1
  }
  const nombre = (el) => (el.getAttribute('aria-label') || el.textContent || el.placeholder || el.className || el.tagName).trim().replace(/\s+/g, ' ').slice(0, 34)
  const inter = [...document.querySelectorAll('button, a[href], input, select, textarea, [role=button]')].filter(visible)
  const fuera = [], chicos = [], tapados = []
  for (const el of inter) {
    const r = el.getBoundingClientRect()
    if (r.right > vw + 1 || r.left < -1 || r.bottom > vh + 1 || r.top < -1) fuera.push(`${nombre(el)} [${Math.round(r.left)},${Math.round(r.top)} ${Math.round(r.width)}x${Math.round(r.height)}]`)
    const caja = el.type === 'checkbox' || el.type === 'radio' ? (el.closest('label') || el).getBoundingClientRect() : r
    if (Math.min(caja.width, caja.height) < 44) chicos.push(`${nombre(el)} ${Math.round(caja.width)}x${Math.round(caja.height)}`)
    const cx = Math.min(vw - 1, Math.max(0, r.left + r.width / 2)), cy = Math.min(vh - 1, Math.max(0, r.top + r.height / 2))
    if (r.top >= 0 && r.bottom <= vh && r.left >= 0 && r.right <= vw) {
      const arriba = document.elementFromPoint(cx, cy)
      if (arriba && arriba !== el && !el.contains(arriba) && !arriba.contains(el) && !(arriba.closest('label') && arriba.closest('label').contains(el))) tapados.push(`${nombre(el)} ← ${nombre(arriba)}`)
    }
  }
  const textos = [], vistos = new Set()
  const tw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  while (tw.nextNode()) {
    const n = tw.currentNode, t = n.nodeValue.trim()
    if (t.length < 3) continue
    const el = n.parentElement
    if (!el || vistos.has(el) || !visible(el)) continue
    const r = el.getBoundingClientRect()
    if (r.bottom < 0 || r.top > vh) continue
    vistos.add(el)
    if (r.width > 4 && (r.right > vw + 2 || r.left < -2)) textos.push(`CORTADO «${t.slice(0, 30)}» [${Math.round(r.left)}..${Math.round(r.right)}]`)
  }
  const letras = [...vistos].map((el) => ({ px: parseFloat(getComputedStyle(el).fontSize), t: el.textContent.trim().slice(0, 24) })).sort((a, b) => a.px - b.px)
  const blandos = []
  for (const el of document.querySelectorAll('img, video, canvas')) {
    if (!visible(el)) continue
    const r = el.getBoundingClientRect()
    const nat = el.tagName === 'VIDEO' ? el.videoWidth : el.tagName === 'CANVAS' ? el.width : el.naturalWidth
    if (!nat || r.width < 60) continue
    const factor = r.width * devicePixelRatio / nat
    if (factor > 1.15) blandos.push(`${el.tagName.toLowerCase()} ${(el.currentSrc || el.src || '').split('/').pop().split('?')[0].slice(0, 30) || el.className} natural ${nat}px, se pinta a ${Math.round(r.width * devicePixelRatio)}px (x${factor.toFixed(2)})`)
  }
  const qr = document.querySelector('.feria-qr')
  const qrInfo = qr && qr.naturalWidth ? { natural: qr.naturalWidth, pintado: Math.round(qr.getBoundingClientRect().width * devicePixelRatio) } : null
  const titulo = document.querySelector('h1, h2')
  const app = document.querySelector('.app, .feria-selector')
  const ar = app ? app.getBoundingClientRect() : null
  const d = document.documentElement
  return {
    escenario: ar ? `${Math.round(ar.width)}x${Math.round(ar.height)} en ${vw}x${vh}` : '',
    letraMin: letras[0]?.px || 0, letraMinTexto: letras[0]?.t || '',
    titulo: titulo ? Math.round(parseFloat(getComputedStyle(titulo).fontSize)) : 0,
    cabecera: (() => { const c = document.querySelector('.feria-kiosk-header, .feria-selector header'); return c ? Math.round(parseFloat(getComputedStyle(c).fontSize)) : 0 })(),
    botonesAlto: [...document.querySelectorAll('.feria-panel button, .feria-kiosk-header button, .feria-selector button')].filter(visible).map((b) => Math.round(b.getBoundingClientRect().height)),
    qr: qrInfo, blandos, paso: document.querySelector('[data-step]')?.dataset.step || '', desbordeX: d.scrollWidth - vw,
    fuera, chicos, tapados, textos: textos.slice(0, 8),
  }
}

;(async () => {
  fs.mkdirSync(OUT, { recursive: true })
  const browser = await puppeteer.launch({ executablePath: CHROME, headless: true,
    args: ['--use-fake-ui-for-media-stream', '--autoplay-policy=no-user-gesture-required', '--mute-audio'] })
  const page = await browser.newPage()
  await page.setViewport({ width: W, height: H, deviceScaleFactor: DPR, isMobile: W < 768, hasTouch: true })
  const cara = CARA && fs.existsSync(CARA) ? 'data:image/jpeg;base64,' + fs.readFileSync(CARA).toString('base64') : ''
  await page.evaluateOnNewDocument((c) => {
    const lienzo = document.createElement('canvas'); lienzo.width = 720; lienzo.height = 1280
    const ctx = lienzo.getContext('2d'); const img = new Image(); if (c) img.src = c
    setInterval(() => {
      if (img.complete && img.naturalWidth) { ctx.drawImage(img, 0, 0, 720, 1280); return }
      ctx.fillStyle = '#c9b6a2'; ctx.fillRect(0, 0, 720, 1280); ctx.fillStyle = '#e8c39e'; ctx.beginPath(); ctx.ellipse(360, 520, 170, 220, 0, 0, Math.PI * 2); ctx.fill()
    }, 100)
    navigator.mediaDevices.getUserMedia = async () => lienzo.captureStream(10)
  }, cara)
  const errores = []
  page.on('pageerror', (e) => errores.push(String(e).slice(0, 140)))
  const informe = [], comprobaciones = []
  const comprobar = (nombre, ok, detalle = '') => { comprobaciones.push({ nombre, ok: Boolean(ok), detalle }); console.log(ok ? 'OK ' : 'FALLA', nombre, detalle) }
  let n = 0
  const foto = async (etiqueta) => {
    n += 1
    const f = String(n).padStart(2, '0') + '-' + etiqueta
    await page.screenshot({ path: path.join(OUT, f + '.png') })
    const m = await page.evaluate(MEDIR)
    informe.push({ pantalla: f, url: page.url().replace(/[?].*/, ''), ...m })
    const marca = (m.desbordeX > 1 || m.fuera.length) ? '!!' : (m.chicos.length || m.textos.length ? ' !' : 'ok')
    console.log(marca, f, `paso=${m.paso} fuera=${m.fuera.length} chicos=${m.chicos.length} tapados=${m.tapados.length} letraMin=${m.letraMin} titulo=${m.titulo} cab=${m.cabecera}${m.qr ? ' qr=' + m.qr.natural + '/' + m.qr.pintado : ''}`)
  }
  const tocar = async (re, ms = 1800) => {
    const ok = await page.evaluate((src) => {
      const r = new RegExp(src, 'i')
      const b = [...document.querySelectorAll('button, [role=button]')].find((x) => x.offsetParent !== null && !x.disabled && r.test(x.textContent))
      if (!b) return false
      b.click(); return true
    }, re.source)
    if (ok) await esperar(ms)
    return ok
  }
  const aparece = async (re, tope = 30000) => {
    const fin = Date.now() + tope
    while (Date.now() < fin) {
      if (await page.evaluate((src) => [...document.querySelectorAll('button')].some((x) => x.offsetParent !== null && !x.disabled && new RegExp(src, 'i').test(x.textContent)), re.source)) return true
      await esperar(400)
    }
    return false
  }
  const paso = () => page.evaluate(() => document.querySelector('[data-step]')?.dataset.step || (document.querySelector('.feria-idle') ? 'portada' : ''))
  const esperarPaso = async (nombre, tope = 30000) => {
    const fin = Date.now() + tope
    while (Date.now() < fin) { if ((await paso()) === nombre) return true; await esperar(300) }
    return false
  }
  const nombreEnBlanco = () => page.evaluate(() => {
    const input = document.querySelector('input[maxlength]'), caja = document.querySelector('.feria-consent input')
    return { nombre: input ? input.value : null, autorizacion: caja ? (caja.checked ? 'marcada' : 'sin marcar') : 'no se pide' }
  })
  const darNombre = async (medir) => {
    if (medir) await foto('nombre')
    await page.type('input[maxlength]', 'Maximiliano')
    await page.evaluate(() => { const c = document.querySelector('.feria-consent input'); if (c && !c.checked) c.click() })
    if (medir) await foto('nombre-largo')
    await tocar(/^Continuar/, 2200)
  }
  // Portada → (experiencia → mundo) → nombre. Con un solo mundo, la portada tiene que entrar directo.
  const entrar = async (medir) => {
    await page.goto(BASE + '/probar', { waitUntil: 'networkidle2' })
    if (medir) await foto('selector-portada')
    await tocar(/empezar/, 3000)
    const conSelector = await page.$('.feria-modes')
    if (conSelector) {
      if (medir) await foto('selector-experiencia')
      await tocar(/Niños/)
      if (medir) await foto('selector-mundos')
      await page.evaluate(() => document.querySelector('.feria-world')?.click()); await esperar(900)
      if (medir) await foto('selector-mundo-elegido')
      await page.evaluate(() => { const c = document.querySelector('input[type=checkbox]'); if (c && !c.checked) c.click() })
      await esperar(300)
      if (medir) await foto('selector-autorizado')
      await tocar(/Continuar/, 3500)
    }
    await page.waitForSelector('input[maxlength]', { timeout: 15000 })
    return !conSelector
  }

  // Ruta 1: foto con personaje, hasta la despedida y el niño siguiente.
  const directo = await entrar(true)
  comprobar('entrada', true, directo ? 'la portada entró directo al kiosco (un solo mundo)' : 'pasó por experiencia y mundo')
  await darNombre(true)
  await foto('bienvenida')
  await aparece(/Foto con tu personaje|Gira|Tomar mi foto/, 35000)
  if (await page.$('.feria-menu')) { await foto('menu'); await tocar(/Foto con tu personaje/, 2200) }
  await foto('ruleta')
  await esperar(3500)
  await foto('ruleta-resultado')
  await tocar(/Girar de nuevo/, 4200); await tocar(/Girar de nuevo/, 4200)
  await foto('ruleta-tercer-giro')
  if (await tocar(/Elegir mi personaje/, 1200)) {
    await foto('elegir-personaje')
    await page.evaluate(() => document.querySelector('.spinner-elegir__btn')?.click()); await esperar(3000)
  } else await tocar(/Me gusta/, 3000)
  await foto('personaje-saludo')
  await tocar(/^Continuar/, 3000)
  if ((await paso()) === 'juego') { await foto('juego'); await tocar(/Saltar/, 2500); await foto('tras-juego'); await tocar(/Ir a mi foto/, 3500) }
  await foto('camara')
  await tocar(/Tomar mi foto/, 7000)
  await foto('vista-previa')
  await tocar(/Guardar y ver mi QR/, 5000)
  await foto('qr')
  await tocar(/Ver mi diploma/, 5000)
  await foto('diploma')
  await tocar(/Empezar de nuevo/, 2500)
  await foto('despedida')
  const tras = await esperarPaso('name', 40000)
  await esperar(800)
  await foto('tras-despedida')
  const blanco = await nombreEnBlanco()
  comprobar('Empezar de nuevo → despedida → nombre de la misma temática', tras && page.url().includes('tema='), page.url().replace(/^.*\?/, '?'))
  comprobar('el niño siguiente parte en blanco', blanco.nombre === '' && blanco.autorizacion !== 'marcada', JSON.stringify(blanco))

  // Ruta 2: Asómate en la misma página (sin recargar) y salida a la portada a medio camino.
  await darNombre(false)
  await aparece(/Asómate|Foto con tu personaje/, 35000)
  if (await tocar(/Asómate/, 3000)) {
    await foto('asomate-elegir')
    await tocar(/Los tres/, 700)
    await foto('asomate-tres')
    await tocar(/Yo solo/, 600)
    await page.evaluate(() => document.querySelector('.asomate-card')?.click()); await esperar(800)
    await tocar(/A la foto/, 6500)
    await foto('asomate-camara')
    await page.evaluate(() => [...document.querySelectorAll('button')].find((b) => /📸/.test(b.textContent) && b.offsetParent)?.click()); await esperar(7000)
    await foto('asomate-ajuste')
    await tocar(/Guardar/, 7000)
    await foto('asomate-vista-previa')
  }
  await tocar(/Inicio del evento/, 2500)
  await foto('inicio-del-evento')
  comprobar('«Inicio del evento» vuelve a la portada', page.url().includes('feria.html') && Boolean(await page.$('.feria-idle')), page.url().replace(/^.*\//, ''))

  // Ruta 3: abandono a medio camino con un tiempo corto (el real es 90 s).
  await entrar(false)
  await page.evaluate((ms) => { window.__ccFeriaAbandonoMs = ms }, ABANDONO)
  await darNombre(false)
  await aparece(/Asómate|Foto con tu personaje|Girar|Tomar mi foto/, 35000)
  const antes = await paso()
  const t0 = Date.now()
  const volvio = await esperarPaso('name', ABANDONO + 15000)
  const blanco2 = await nombreEnBlanco()
  comprobar('abandono → vuelve al nombre sin que nadie toque', volvio && antes !== 'name', `desde «${antes}» en ${Date.now() - t0} ms; ${JSON.stringify(blanco2)}`)

  fs.writeFileSync(path.join(OUT, 'informe.json'), JSON.stringify({ ancho: W, alto: H, dpr: DPR, base: BASE, errores, comprobaciones, informe }, null, 1))
  const tot = informe.reduce((a, p) => ({ fuera: a.fuera + p.fuera.length, chicos: a.chicos + p.chicos.length, letraMin: Math.min(a.letraMin, p.letraMin || 99) }), { fuera: 0, chicos: 0, letraMin: 99 })
  console.log(`resumen ${W}x${H}: fuera=${tot.fuera} chicos=${tot.chicos} letraMin=${tot.letraMin} comprobaciones=${comprobaciones.filter((c) => c.ok).length}/${comprobaciones.length} errores=${errores.length}`)
  await browser.close()
  process.exit(comprobaciones.every((c) => c.ok) ? 0 : 1)
})().catch((e) => { console.error('FALLA', e.message); process.exit(1) })
