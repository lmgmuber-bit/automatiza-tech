import test from 'node:test'
import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { deflateSync } from 'node:zlib'
import { createServer } from 'vite'
import puppeteer from 'puppeteer-core'

const chrome = process.env.CHROME_PATH || ['C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].find(existsSync)
const root = resolve(import.meta.dirname, '../..')
// PNG 120 × 40 rojo puro, armado a mano con zlib para no depender de un archivo ni de un logo real.
const LOGO_PNG = (() => {
  const crc = (buf) => { let c = ~0; for (const b of buf) { c ^= b; for (let k = 0; k < 8; k++) c = (c >>> 1) ^ (0xedb88320 & -(c & 1)) } return ~c >>> 0 }
  const trozo = (tipo, datos) => { const t = Buffer.concat([Buffer.from(tipo), datos]); const largo = Buffer.alloc(4); largo.writeUInt32BE(datos.length); const c = Buffer.alloc(4); c.writeUInt32BE(crc(t)); return Buffer.concat([largo, t, c]) }
  const w = 120, h = 40, ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2
  const fila = Buffer.concat([Buffer.from([0]), Buffer.from(Array.from({ length: w }, () => [255, 0, 0]).flat())])
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), trozo('IHDR', ihdr), trozo('IDAT', deflateSync(Buffer.concat(Array(h).fill(fila)))), trozo('IEND', Buffer.alloc(0))])
})()
// `logo` (031, 5-dic): logo inventado del organizador, un rectángulo rojo puro que la página sirve más abajo.
const feria = { slug: 'feria-prueba', nombre: 'Encuentro de Primavera', recuerdo: 'Un recuerdo del Encuentro de Primavera', organizador: 'Equipo local', organizador_ig: '@encuentro', fecha: '2026-09-26', fecha_texto: '26 sep 2026', logo: 'ferias-logos/3-0a1b2c3d.png' }
// Cuenta píxeles rojo puro (el logo de prueba; el rojo de los textos y sellos del diploma, #e8000d, no entra) en un rectángulo de una imagen ya mostrada en la página.
const contarRojos = (img, x, y, w, h) => {
  const c = document.createElement('canvas'); c.width = img.naturalWidth; c.height = img.naturalHeight
  const ctx = c.getContext('2d'); ctx.drawImage(img, 0, 0)
  const d = ctx.getImageData(Math.round(x * c.width), Math.round(y * c.height), Math.round(w * c.width), Math.round(h * c.height)).data
  let n = 0
  for (let i = 0; i < d.length; i += 4) if (d[i] > 245 && d[i + 1] < 25 && d[i + 2] < 25) n++
  return n
}
const theme = { slug: 'estudio', nombre: 'Estudio', personajes: [], images: { sala: 'themes/baby-nube/fondo-sala.jpg', banner: 'themes/baby-nube/fondo-banner.jpg' }, colors: { accent: '#6d308b' }, videos: {}, diploma: 'Estrella del encuentro' }
const party = { nombre: 'Celebración', invitados: [{ name: 'Ana', g: 'f' }], musica: false, fecha: '2026-09-26', frameBox: { x: .12, y: .1, w: .76, h: .4275 } }

test('navegador: selector, autorización, niños/adultos, QR, fallos y fiesta normal', { timeout: 120000 }, async (t) => {
  assert.ok(chrome, 'Instala Chrome/Chromium o indica CHROME_PATH para las pruebas de navegador.')
  const server = await createServer({ root, server: { host: '127.0.0.1', port: 0, strictPort: false, proxy: {} }, logLevel: 'error' })
  await server.listen()
  const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--autoplay-policy=no-user-gesture-required'] })
  t.after(async () => { await browser.close(); await server.close() })
  const page = await browser.newPage()
  await page.setViewport({ width: 1200, height: 2000, deviceScaleFactor: 1 })
  // Fuente reproducible: no compite por un dispositivo de cámara con la integración PHP.
  await page.evaluateOnNewDocument(() => {
    navigator.mediaDevices.getUserMedia = async () => {
      const canvas = document.createElement('canvas'); canvas.width = 640; canvas.height = 480
      const ctx = canvas.getContext('2d')
      const paint = () => { ctx.fillStyle = '#d53181'; ctx.fillRect(0, 0, 640, 480); ctx.fillStyle = '#f5cb50'; ctx.fillRect(180, 70, 280, 340) }
      paint()
      const stream = canvas.captureStream(30), timer = setInterval(paint, 33)
      const track = stream.getVideoTracks()[0], stop = track.stop.bind(track)
      track.stop = () => { clearInterval(timer); stop() }
      return stream
    }
  })
  await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }])
  const origin = 'http://127.0.0.1:' + server.httpServer.address().port
  let uploads = 0, reserves = 0, failReserve = false, failUpload = false, unSoloMundo = false, conDespedida = false, conGrupal = false, subidaRetenida = null
  const errors = []
  page.on('pageerror', (error) => errors.push(error.message))
  await page.setRequestInterception(true)
  page.on('request', (request) => {
    const url = new URL(request.url())
    const json = (body, status = 200) => request.respond({ status, contentType: 'application/json', body: JSON.stringify(body) })
    if (url.pathname === '/feria-api.php') {
      if (request.method() === 'POST') {
        reserves++
        return failReserve ? json({ ok: false }, 503) : json({ ok: true, numero: 27, etiqueta: 'F-027', reserva: 'a'.repeat(32) })
      }
      return json({ ok: true, feria, video_espera: '', mundos: {
        infantil: [{ slug: 'estudio', nombre: 'Mundo de estrellas', imagen: theme.images.banner, personajes: true }],
        adulto: unSoloMundo ? [] : [{ slug: 'estudio', nombre: 'Estudio', imagen: theme.images.banner, personajes: false }],
      } })
    }
    if (url.pathname === '/api.php') {
      if (url.searchParams.get('p') === 'normal') return json({ ok: true, party, theme: { ...theme, personajes: [{ name: 'Estrella', emoji: '✦', img: theme.images.banner }] } })
      const child = url.searchParams.get('modo') === 'infantil'
      return json({ ok: true, party, theme: { ...theme, ...(conGrupal ? { grupal: { fondo: theme.images.sala, frameBox: { x: .12, y: .2, w: .76, h: .3 }, titulo: 'La foto de todos' } } : {}), videos: conDespedida ? { despedida: 'themes/estudio/despedida.mp4' } : theme.videos, filtro: child ? undefined : 'bn', personajes: child ? [{ name: 'Estrella', emoji: '✦', img: theme.images.banner, game: {} }] : [] }, feria: { ...feria, modo: child ? 'infantil' : 'adulto' } })
    }
    if (url.pathname === '/upload.php') {
      uploads++
      const body = JSON.parse(request.postData())
      assert.equal(body.feria_reserva, 'a'.repeat(32))
      assert.ok(body.image.startsWith('data:image/jpeg;'))
      const responder = () => failUpload ? json({ ok: false }, 503) : json({ ok: true, url: origin + '/ver.php?t=ejemplo-local' })
      if (subidaRetenida) { subidaRetenida.push(responder); return }
      return responder()
    }
    if (url.pathname === '/' + feria.logo) return request.respond({ status: 200, contentType: 'image/png', body: LOGO_PNG })
    if (/\.(mp4|mp3)(\?|$)/.test(url.href)) return request.respond({ status: 404, body: '' })
    return request.continue()
  })
  const open = async (path) => { await page.goto(origin + path, { waitUntil: 'networkidle0' }) }
  const button = async (label) => {
    const handle = await page.waitForFunction((text) => [...document.querySelectorAll('button')].find((b) => b.textContent.includes(text) && !b.disabled), {}, label)
    await handle.asElement().click()
  }
  const step = (name) => page.waitForSelector('[data-step="' + name + '"]')
  await t.test('fiesta normal: no activa feria por URL, conserva bienvenida y lista de invitados', async () => {
    await open('/?p=normal&modo=adulto&tema=estudio')
    assert.equal(await page.$('.feria-kiosco'), null)
    await page.waitForSelector('.intro')
    const before = await page.$eval('.intro', (node) => node.textContent)
    await open('/?p=normal')
    assert.equal(await page.$eval('.intro', (node) => node.textContent), before)
    await page.click('.intro .cta')
    await page.waitForSelector('.invitados-list')
    assert.match(await page.$eval('.invitados-list', (node) => node.textContent), /Ana/)
    assert.equal(await page.$('.feria-name'), null)
  })
  await t.test('selector exige autorización y reinicia a los 45 s', async () => {
    await page.evaluateOnNewDocument(() => {
      const original = window.setTimeout.bind(window)
      window.setTimeout = (fn, delay, ...args) => original(fn, delay === 45000 ? 600 : delay === 60000 ? 900 : delay, ...args)
    })
    await open('/feria.html?f=feria-prueba')
    await button('Toca para empezar')
    await page.waitForSelector('.feria-modes')
    const boxes = await page.$eval('.feria-selector', (root) => ({ headerY: root.querySelector('header').getBoundingClientRect().y, buttonWidth: root.querySelector('.feria-mode').getBoundingClientRect().width }))
    assert.ok(boxes.headerY < 200 && boxes.buttonWidth > 400, 'cabecera arriba y botones amplios en 1200 × 2000')
    await page.waitForSelector('.feria-idle', { timeout: 3000 })
    await button('Toca para empezar')
    await button('Niños')
    await button('Mundo de estrellas')
    assert.equal(await page.$eval('.feria-primary', (node) => node.disabled), true)
    await page.click('input[type=checkbox]')
    await button('Continuar a mi foto')
    await step('name')
    assert.equal(new URL(page.url()).searchParams.get('modo'), 'infantil')
    assert.equal(await page.$('input[type=checkbox]'), null)
  })
  await t.test('niños: ruleta, personaje, foto, QR y diploma; no entra a minijuegos', async () => {
    await button('Saltar')
    await step('roulette')
    await page.waitForSelector('.spinner-winner', { timeout: 500 })
    await button('¡Me gusta!')
    await step('character')
    await button('Continuar')
    await step('camera')
    await button('Tomar mi foto')
    await page.waitForSelector('.feria-result')
    assert.equal(reserves, 1)
    // 031: el logo del organizador sale en la fila de abajo de la franja (último 6 % del alto), no arriba.
    assert.ok(await page.$eval('.feria-result', contarRojos, 0.3, 0.94, 0.5, 0.06) > 300, 'la franja de la foto lleva el logo del organizador')
    assert.equal(await page.$eval('.feria-result', contarRojos, 0, 0, 1, 0.85), 0, 'y el logo no aparece sobre la foto')
    await button('Ver el QR para descargar')
    await step('qr')
    await button('Ver mi diploma')
    await page.waitForSelector('.feria-diploma img')
    assert.match(await page.$eval('.feria-diploma img', (img) => img.alt), /Encuentro de Primavera · 26 sep 2026/)
    // 031: sello del organizador donde iba la estrella de abajo (0,8 del alto del diploma, que la franja achica a 0,87).
    const rojosSello = await page.$eval('.feria-diploma img', contarRojos, 0.42, 0.68, 0.16, 0.06)
    assert.ok(rojosSello > 500, 'el diploma lleva el sello con el logo (' + rojosSello + ' px rojos)')
    // Revisión B (5-dic): en el diploma basta el sello; la franja del diploma va sin el logo (la de la foto sí lo lleva).
    assert.equal(await page.$eval('.feria-diploma img', contarRojos, 0.3, 0.94, 0.5, 0.06), 0, 'la franja del diploma no repite el logo')
    // 031: la espera del final ya no vuelve a la portada: el niño siguiente parte en el nombre de la misma temática,
    // en blanco y con la autorización del adulto pedida otra vez.
    const antes = page.url()
    await page.waitForSelector('[data-step="name"] .feria-consent input', { timeout: 5000 })
    assert.equal(page.url(), antes)
    assert.equal(await page.$eval('.feria-consent input', (node) => node.checked), false)
    assert.equal(await page.$eval('input[maxlength]', (node) => node.value), '')
    assert.equal(await page.$eval('.feria-name .feria-primary', (node) => node.disabled), true)
  })
  await t.test('adultos: cámara directa, filtro BN, retry sin perder foto ni repetir número', async () => {
    await open('/?p=feria-prueba&modo=adulto&tema=estudio')
    await step('name')
    assert.doesNotMatch(await page.$eval('main', (node) => node.textContent), /responsable|diploma|niño/i)
    await button('Saltar')
    await step('camera')
    assert.equal(await page.$eval('video', (node) => node.style.filter), 'grayscale(1) contrast(1.08)')
    failReserve = true
    await button('Tomar mi foto')
    await page.waitForSelector('[role=alert]')
    assert.equal(await page.$('.feria-qr'), null)
    failReserve = false
    await button('Reintentar')
    await page.waitForSelector('.feria-result')
    const count = reserves
    const gray = await page.$eval('.feria-result', (image) => {
      const canvas = document.createElement('canvas'); canvas.width = 60; canvas.height = 100
      const ctx = canvas.getContext('2d'); ctx.drawImage(image, 0, 0, 60, 100)
      const px = ctx.getImageData(0, 0, 60, 100).data
      return Array.from({length:px.length/4}, (_,i)=>Math.max(px[i*4],px[i*4+1],px[i*4+2])-Math.min(px[i*4],px[i*4+1],px[i*4+2])).every((delta)=>delta<=3)
    })
    assert.equal(gray, true, 'la foto completa y su franja son blanco y negro')
    failUpload = true
    await button('Ver el QR para descargar')
    await page.waitForSelector('[role=alert]')
    assert.ok(await page.$('.feria-result'))
    failUpload = false
    await button('Ver el QR para descargar')
    await step('qr')
    assert.equal(reserves, count)
    assert.equal(await page.$('.feria-diploma'), null)
    assert.doesNotMatch(await page.$eval('main', (node) => node.textContent), /diploma/i)
    await page.waitForSelector('[data-step="name"]', { timeout: 5000 })
    assert.equal(await page.$('.feria-consent'), null, 'adultos no piden autorización')
  })
  await t.test('cámara denegada: informa y permite reintentar sin fingir una captura', async () => {
    await page.evaluateOnNewDocument(() => { navigator.mediaDevices.getUserMedia = async () => { throw new DOMException('Prueba', 'NotAllowedError') } })
    await open('/?p=feria-prueba&modo=adulto&tema=estudio')
    await button('Saltar')
    await page.waitForSelector('[role=alert]')
    assert.equal(await page.$eval('.feria-camera .feria-primary', (node) => node.disabled), true)
    assert.match(await page.$eval('.feria-camera', (node) => node.textContent), /Reintentar cámara/)
  })
  await t.test('031: «Inicio del evento» vuelve a la portada; con un solo mundo la portada entra directo', async () => {
    await open('/?p=feria-prueba&modo=infantil&tema=estudio&volver=' + encodeURIComponent(origin + '/feria.html?f=feria-prueba'))
    await step('name')
    unSoloMundo = true
    await button('Inicio del evento')
    await page.waitForSelector('.feria-idle')
    assert.match(page.url(), /\/feria\.html\?f=feria-prueba$/)
    await button('Toca para empezar')
    await step('name')
    const url = new URL(page.url())
    assert.equal(url.searchParams.get('modo'), 'infantil')
    assert.equal(url.searchParams.get('tema'), 'estudio')
    assert.equal(await page.$eval('.feria-consent input', (node) => node.checked), false, 'la autorización se pide en el kiosco')
    unSoloMundo = false
  })
  // 031, revisión B de Codex: «Empezar de nuevo» o la espera de 60 s mientras se prepara el diploma (o la subida) entraban a la
  // despedida y, al llegar el diploma tarde, la pantalla volvía al diploma del niño anterior sin reiniciar. Regla: después
  // de una despedida lo único que puede venir es el nombre del niño siguiente.
  await t.test('031: un diploma o una subida que llegan tarde no deshacen la salida (botón «Empezar de nuevo», espera de 60 s y subida)', async () => {
    conDespedida = true
    await page.evaluateOnNewDocument(() => {
      // La prueba anterior deja la cámara denegada en esta página: aquí vuelve la cámara falsa.
      navigator.mediaDevices.getUserMedia = async () => {
        const canvas = document.createElement('canvas'); canvas.width = 640; canvas.height = 480
        const ctx = canvas.getContext('2d'); ctx.fillStyle = '#d53181'; ctx.fillRect(0, 0, 640, 480)
        setInterval(() => ctx.fillRect(0, 0, 640, 480), 33)
        return canvas.captureStream(30)
      }
      window.__pasosFeria = []
      new MutationObserver(() => { const p = document.querySelector('main[data-step]')?.dataset.step; const l = window.__pasosFeria; if (p && l[l.length - 1] !== p) l.push(p) })
        .observe(document, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-step'] })
      // Retiene las imágenes que se cargan por código (loadImage): así el diploma «llega tarde» a voluntad.
      const src = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'src')
      window.__retenidas = []
      Object.defineProperty(HTMLImageElement.prototype, 'src', { configurable: true, get() { return src.get.call(this) },
        set(valor) { if (window.__retener) window.__retenidas.push(() => src.set.call(this, valor)); else src.set.call(this, valor) } })
      window.__soltar = () => { window.__retener = false; for (const f of window.__retenidas.splice(0)) f() }
    })
    const hastaQr = async () => {
      await step('name')
      await page.click('.feria-consent input')
      await button('Saltar')
      await step('roulette'); await button('¡Me gusta!')
      await step('character'); await button('Continuar')
      await step('camera'); await button('Tomar mi foto')
      await page.waitForSelector('.feria-result'); await button('Ver el QR para descargar')
      await step('qr')
    }
    const trasDespedida = (pasos) => pasos.filter((p, i) => i > 0 && pasos[i - 1] === 'despedida' && p !== 'name')
    await open('/?p=feria-prueba&modo=infantil&tema=estudio')
    await hastaQr()
    // Vía 1: el botón, en el mismo instante en que empieza a prepararse el diploma.
    await page.evaluate(() => {
      window.__pasosFeria.length = 0; window.__retener = true
      const boton = (texto) => [...document.querySelectorAll('main button')].find((b) => b.textContent.includes(texto))
      boton('Ver mi diploma').click(); boton('Empezar de nuevo').click()
    })
    await new Promise((r) => setTimeout(r, 700))
    await page.evaluate(() => window.__soltar())
    await page.waitForFunction(() => window.__pasosFeria.includes('name'), { timeout: 20000 })
    let pasos = await page.evaluate(() => window.__pasosFeria.slice())
    assert.deepEqual(trasDespedida(pasos), [], 'botón: después de la despedida solo puede venir el nombre: ' + pasos.join(' → '))
    assert.equal(await page.$eval('input[maxlength]', (node) => node.value), '')
    // Vía 2: la espera de 60 s (acortada a 900 ms en esta página) vence mientras el diploma se prepara.
    await hastaQr()
    await page.evaluate(() => {
      window.__pasosFeria.length = 0; window.__retener = true
      ;[...document.querySelectorAll('main button')].find((b) => b.textContent.includes('Ver mi diploma')).click()
    })
    await new Promise((r) => setTimeout(r, 2000))
    await page.evaluate(() => window.__soltar())
    await page.waitForFunction(() => window.__pasosFeria.includes('name'), { timeout: 20000 })
    pasos = await page.evaluate(() => window.__pasosFeria.slice())
    assert.deepEqual(trasDespedida(pasos), [], 'espera de 60 s: después de la despedida solo puede venir el nombre: ' + pasos.join(' → '))
    // Vía 3: «Empezar de nuevo» de la cabecera mientras la foto se sube y la respuesta llega tarde.
    await step('name')
    await page.click('.feria-consent input')
    await button('Saltar')
    await step('roulette'); await button('¡Me gusta!')
    await step('character'); await button('Continuar')
    await step('camera'); await button('Tomar mi foto')
    await page.waitForSelector('.feria-result')
    subidaRetenida = []
    await page.evaluate(() => {
      window.__pasosFeria.length = 0
      const boton = (texto) => [...document.querySelectorAll('main button')].find((b) => b.textContent.includes(texto))
      boton('Ver el QR para descargar').click(); boton('Empezar de nuevo').click()
    })
    await new Promise((r) => setTimeout(r, 1500))
    const pendientes = subidaRetenida; subidaRetenida = null
    for (const responder of pendientes) await responder()
    await page.waitForFunction(() => window.__pasosFeria.includes('name') || window.__pasosFeria.includes('qr'), { timeout: 20000 })
    await new Promise((r) => setTimeout(r, 1500))
    pasos = await page.evaluate(() => window.__pasosFeria.slice())
    assert.deepEqual(trasDespedida(pasos), [], 'subida: después de la despedida solo puede venir el nombre: ' + pasos.join(' → '))
    conDespedida = false
  })
  // 5-dic (Luis): en la feria de Navidad no aparecía la foto de todos, que sí tienen las fiestas con la misma temática.
  await t.test('031: foto de todos en la feria: tercera opción, autorización de los adultos, número y QR, sin diploma', async () => {
    conGrupal = true
    await page.evaluateOnNewDocument(() => {
      window.__descargas = []
      const click = HTMLAnchorElement.prototype.click
      HTMLAnchorElement.prototype.click = function () { if (this.download) window.__descargas.push(this.download); return click.call(this) }
    })
    await open('/?p=feria-prueba&modo=infantil&tema=estudio')
    await step('name')
    await page.click('.feria-consent input')
    await button('Saltar')
    await step('menu')
    await button('Foto de todos')
    await step('grupal-autoriza')
    assert.equal(await page.$eval('.feria-grupal-autoriza .feria-primary', (b) => b.disabled), true, 'sin la autorización no hay cámara')
    await page.click('.feria-grupal-autoriza input[type=checkbox]')
    await button('A la foto')
    await step('grupal-capturar')
    assert.equal(await page.$('.feria-girar'), null, 'en la foto de todos no se pide parar la tablet')
    await page.waitForSelector('.shutter:not([disabled])')
    await page.click('.shutter')
    await step('grupal-preview')
    // Un solo toque (Luis, 6-dic): de la vista de la foto de todos directo al QR, con UNA copia en la tablet y con su
    // número. Antes eran «Guardar» y después «Guardar y ver mi QR», y bajaban dos copias.
    await button('Ver el QR para descargar')
    await step('qr')
    const etiqueta = (await page.$eval('[data-step="qr"] h1', (h) => h.textContent)).match(/F-\d+/)?.[0]
    assert.ok(etiqueta, 'la foto de todos lleva su número')
    assert.deepEqual(await page.evaluate(() => window.__descargas), ['cumpleclick-' + etiqueta + '.jpg'], 'una sola copia en la tablet')
    assert.equal(await page.$$eval('main button', (bs) => bs.some((b) => b.textContent.includes('Ver mi diploma'))), false, 'la foto de todos no lleva diploma')
    conGrupal = false
  })
  assert.ok(uploads >= 3)
  assert.deepEqual(errors, [])
})
