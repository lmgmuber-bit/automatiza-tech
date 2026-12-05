// Logo del organizador en la franja de recuerdo y en el sello del diploma (AT-CUMPLECLICK-031, 5-dic-2026).
// Se dibuja en un Chrome real: el compositor usa canvas, fuentes e imágenes del navegador.
// - con `feria.logo`, la fila de abajo de la franja muestra el logo sobre una placa clara;
// - sin logo, o si el logo no carga, la foto sale igual que antes, sin esperar y sin errores;
// - el sello del diploma dibuja el logo dentro de un medallón y no hace nada sin logo.
// El logo de prueba es inventado: un rectángulo rojo puro sobre fondo transparente, con borde casi negro.
import test from 'node:test'
import assert from 'node:assert/strict'
import { existsSync } from 'node:fs'
import { resolve } from 'node:path'
import { createServer } from 'vite'
import puppeteer from 'puppeteer-core'

const chrome = process.env.CHROME_PATH || ['C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].find(existsSync)
const root = resolve(import.meta.dirname, '../..')
const LOGO = 'ferias-logos/7-0a1b2c3d.png'
const feria = { slug: 'feria-prueba', nombre: 'Encuentro de Primavera', organizador: 'Academia Inventada', organizador_ig: '@inventada', fecha_texto: '26 sep 2026' }

test('logo del organizador: franja de recuerdo y sello del diploma', { timeout: 120000 }, async (t) => {
  assert.ok(chrome, 'Instala Chrome/Chromium o indica CHROME_PATH para las pruebas de navegador.')
  const server = await createServer({ root, server: { host: '127.0.0.1', port: 0, strictPort: false }, logLevel: 'error' })
  await server.listen()
  const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox'] })
  t.after(async () => { await browser.close(); await server.close() })
  const page = await browser.newPage()
  const errors = []
  page.on('pageerror', (e) => errors.push(e.message))
  const origin = 'http://127.0.0.1:' + server.httpServer.address().port
  let logoPng = null
  let logoPedidos = 0
  await page.setRequestInterception(true)
  page.on('request', (request) => {
    const url = new URL(request.url())
    if (url.pathname === '/vacia.html') return request.respond({ status: 200, contentType: 'text/html', body: '<!doctype html><meta charset="utf-8"><title>prueba</title>' })
    if (url.pathname === '/' + LOGO) { logoPedidos++; return logoPng ? request.respond({ status: 200, contentType: 'image/png', body: logoPng }) : request.respond({ status: 404, body: '' }) }
    if (url.pathname.startsWith('/ferias-logos/')) return request.respond({ status: 404, body: '' })
    return request.continue()
  })
  await page.goto(origin + '/vacia.html')

  // Logo inventado, hecho en el mismo navegador: ancho 3:1, rojo puro con borde oscuro y fondo transparente.
  const logoDataUrl = await page.evaluate(() => {
    const c = document.createElement('canvas'); c.width = 600; c.height = 200
    const x = c.getContext('2d')
    x.fillStyle = '#111111'; x.fillRect(20, 20, 560, 160)
    x.fillStyle = '#ff0000'; x.fillRect(40, 40, 520, 120)
    return c.toDataURL('image/png')
  })
  logoPng = Buffer.from(logoDataUrl.split(',')[1], 'base64')

  // Compone la franja sobre una foto lisa de 1080 × 1920 y cuenta píxeles en la fila de abajo (debajo de los banderines).
  const componer = (logo, opciones) => page.evaluate(async (feria, logo, opciones) => {
    const { withRemembrance } = await import('/src/feria/media.js')
    const c = document.createElement('canvas'); c.width = 1080; c.height = 1920
    const x = c.getContext('2d'); x.fillStyle = '#3a7bd5'; x.fillRect(0, 0, 1080, 1920)
    const inicio = performance.now()
    const url = await withRemembrance(c.toDataURL('image/png'), logo === undefined ? feria : { ...feria, logo }, { etiqueta: 'F-027' }, undefined, opciones)
    const ms = performance.now() - inicio
    const img = new Image(); await new Promise((ok) => { img.onload = ok; img.src = url })
    const v = document.createElement('canvas'); v.width = img.width; v.height = img.height
    const vx = v.getContext('2d'); vx.drawImage(img, 0, 0)
    const footer = Math.round(1920 * 0.13), top = 1920 - footer
    const fila = vx.getImageData(0, Math.round(top + footer * 0.55), 1080, Math.round(footer * 0.43)).data
    let rojos = 0, claros = 0
    for (let i = 0; i < fila.length; i += 4) {
      const [r, g, b] = [fila[i], fila[i + 1], fila[i + 2]]
      if (r > 200 && g < 60 && b < 60) rojos++
      if (r > 235 && g > 235 && b > 235) claros++
    }
    return { url, ms, rojos, claros, w: img.width, h: img.height }
  }, feria, logo, opciones)

  await t.test('sin logo, la franja no cambia y no pide ningún archivo', async () => {
    const sinCampo = await componer(undefined)
    const vacio = await componer('')
    assert.equal(sinCampo.w, 1080); assert.equal(sinCampo.h, 1920)
    assert.equal(sinCampo.rojos, 0, 'sin logo no hay rojo puro en la fila de abajo')
    assert.equal(vacio.url, sinCampo.url, 'logo vacío = sin campo, idéntico píxel a píxel')
    assert.equal(logoPedidos, 0)
  })

  await t.test('con logo, la fila de abajo lo muestra sobre una placa clara', async () => {
    const sin = await componer('')
    const con = await componer(LOGO)
    assert.ok(logoPedidos >= 1, 'se pidió el logo')
    assert.ok(con.rojos > 1500, 'el rojo del logo aparece en la fila de abajo (' + con.rojos + ' px)')
    assert.ok(con.claros > sin.claros + 800, 'hay una placa clara detrás del logo (' + con.claros + ' vs ' + sin.claros + ')')
  })

  await t.test('franja del diploma: sin logo (el diploma ya lleva el sello), idéntica a la de una feria sin logo', async () => {
    const sin = await componer('')
    const diploma = await componer(LOGO, { conLogoOrganizador: false })
    assert.equal(diploma.rojos, 0, 'la franja del diploma no lleva el logo')
    assert.equal(diploma.url, sin.url, 'y queda igual que sin logo')
  })

  await t.test('si el logo no carga, la foto sale igual que sin logo y sin quedarse esperando', async () => {
    const sin = await componer('')
    const roto = await componer('ferias-logos/8-deadbeef.png')
    assert.equal(roto.url, sin.url, 'un logo que no existe no cambia nada')
    assert.ok(roto.ms < 5000, 'no espera el tope de carga (' + Math.round(roto.ms) + ' ms)')
  })

  await t.test('sello del diploma: medallón con el logo, y nada sin logo', async () => {
    const r = await page.evaluate(async (logo) => {
      const { cargarLogoOrganizador, dibujarSelloOrganizador } = await import('/src/feria/media.js')
      const img = await cargarLogoOrganizador({ logo })
      const nada = await cargarLogoOrganizador({ logo: '' })
      const c = document.createElement('canvas'); c.width = 400; c.height = 400
      const x = c.getContext('2d'); x.fillStyle = '#204060'; x.fillRect(0, 0, 400, 400)
      const antes = c.toDataURL()
      dibujarSelloOrganizador(x, null, 200, 200, 100)
      const igual = c.toDataURL() === antes
      dibujarSelloOrganizador(x, img, 200, 200, 100)
      const px = (px, py) => Array.from(x.getImageData(px, py, 1, 1).data)
      return { nada, igual, centro: px(200, 200), dentro: px(200, 140), fuera: px(20, 20) }
    }, LOGO)
    assert.equal(r.nada, null, 'sin logo no se carga nada')
    assert.equal(r.igual, true, 'sin logo el sello no dibuja')
    assert.ok(r.centro[0] > 200 && r.centro[1] < 60, 'el centro del medallón es el logo: ' + r.centro)
    assert.ok(r.dentro.slice(0, 3).every((v) => v > 230), 'alrededor del logo, el medallón es claro: ' + r.dentro)
    assert.deepEqual(r.fuera.slice(0, 3), [32, 64, 96], 'fuera del medallón no se toca nada')
  })

  assert.deepEqual(errors, [])
})
