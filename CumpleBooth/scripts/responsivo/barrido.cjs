// Barrido responsivo de las superficies públicas de CumpleClick en local.
// Uso: node barrido.cjs <archivo-urls.json> <carpeta-salida> [anchos separados por coma]
// urls.json: [{ "nombre": "inv-navidad", "url": "http://localhost:5240/...", "tipo": "invitacion" }, ...]
// Por cada página y ancho: desborde horizontal, elementos que se salen, botones chicos, letra < 12 px, errores de página,
// y una captura de la pantalla visible (y de la página entera a 390 px).
// puppeteer-core del propio CumpleBooth (devDependency) y el Chrome del sistema (CHROME_PATH para cambiarlo).
const puppeteer = require(require('path').join(__dirname, '..', '..', 'node_modules', 'puppeteer-core'))
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe'
const fs = require('fs')
const path = require('path')

const [, , archivoUrls, salida, anchosTxt] = process.argv
const anchos = (anchosTxt || '360,390,430,768').split(',').map(Number)
const altos = { 360: 740, 390: 844, 430: 932, 768: 1024 }
const paginas = JSON.parse(fs.readFileSync(archivoUrls, 'utf8'))

;(async () => {
  const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: true,
    args: ['--no-sandbox', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--autoplay-policy=no-user-gesture-required', '--enable-unsafe-swiftshader'],
  })
  const informe = []
  for (const p of paginas) {
    for (const ancho of anchos) {
      const page = await browser.newPage()
      const errores = []
      page.on('pageerror', (e) => errores.push(String(e.message).slice(0, 160)))
      await page.setViewport({ width: ancho, height: altos[ancho] || 900, deviceScaleFactor: 1, isMobile: ancho < 768, hasTouch: ancho < 768 })
      if (ancho < 768) await page.setUserAgent('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36')
      let estado = 0
      try {
        const r = await page.goto(p.url, { waitUntil: 'networkidle2', timeout: 30000 })
        estado = r ? r.status() : 0
      } catch (e) { errores.push('carga: ' + e.message.slice(0, 120)) }
      await new Promise((r) => setTimeout(r, p.espera || 1500))
      if (p.clic) { try { await page.click(p.clic); await new Promise((r) => setTimeout(r, 2500)); await page.evaluate(() => window.scrollTo(0, 0)) } catch (e) { errores.push('clic: ' + e.message.slice(0, 80)) } }
      // Recorre la página entera para que se disparen las secciones que aparecen al hacer scroll, y vuelve arriba.
      if (p.recorrer) { await page.evaluate(async () => { const paso = innerHeight * 0.6; for (let y = 0; y < document.documentElement.scrollHeight; y += paso) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 350)) } scrollTo(0, 0) }); await new Promise((r) => setTimeout(r, 800)) }
      const m = await page.evaluate(() => {
        const vw = window.innerWidth
        const doc = document.documentElement
        const visible = (el) => { const s = getComputedStyle(el); return s.display !== 'none' && s.visibility !== 'hidden' && Number(s.opacity) > 0.05 }
        const nombre = (el) => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : '')
        // Un elemento recortado por un ancestro con overflow hidden/clip no desborda la página: se descarta.
        const recortado = (el) => { for (let a = el.parentElement; a && a !== document.body; a = a.parentElement) { const o = getComputedStyle(a); if (/(hidden|clip)/.test(o.overflowX) || /(hidden|clip)/.test(o.overflow)) { const r = a.getBoundingClientRect(); if (r.right <= vw + 1 && r.left >= -1) return true } } return false }
        const salen = []
        for (const el of document.body.querySelectorAll('*')) {
          const r = el.getBoundingClientRect()
          if (r.width < 4 || r.height < 4 || !visible(el)) continue
          if (getComputedStyle(el).position === 'fixed' && (r.right < 0 || r.left > vw)) continue
          if ((r.right > vw + 2 || r.left < -2) && !recortado(el)) salen.push({ el: nombre(el), izq: Math.round(r.left), der: Math.round(r.right), ancho: Math.round(r.width) })
        }
        // Solo los más externos: si el padre ya se sale, el hijo no aporta.
        const externos = salen.filter((s, i) => !salen.slice(0, i).some((o) => o.der >= s.der && o.izq <= s.izq)).slice(0, 8)
        const chicos = []
        for (const el of document.querySelectorAll('button, a[href], input, select, [role=button]')) {
          const r = el.getBoundingClientRect()
          if (!visible(el) || r.width === 0 || r.height === 0) continue
          if (r.height < 36 || r.width < 36) chicos.push({ el: nombre(el), texto: (el.getAttribute('aria-label') || el.textContent || '').trim().slice(0, 30), w: Math.round(r.width), h: Math.round(r.height) })
        }
        let letraChica = 0; const ejemplos = []
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
        for (let n = walker.nextNode(); n; n = walker.nextNode()) {
          if (!n.textContent.trim() || !n.parentElement || !visible(n.parentElement)) continue
          const fs = parseFloat(getComputedStyle(n.parentElement).fontSize)
          const r = n.parentElement.getBoundingClientRect()
          if (fs < 12 && r.width > 0) { letraChica++; if (ejemplos.length < 4) ejemplos.push(nombre(n.parentElement) + ' ' + fs + 'px «' + n.textContent.trim().slice(0, 24) + '»') }
        }
        return { vw, scrollW: doc.scrollWidth, desborde: doc.scrollWidth - vw, altoPagina: doc.scrollHeight, salen: externos, chicos: chicos.slice(0, 10), nChicos: chicos.length, letraChica, ejemplosLetra: ejemplos }
      }).catch((e) => ({ error: e.message }))
      const dir = path.join(salida, p.nombre)
      fs.mkdirSync(dir, { recursive: true })
      await page.screenshot({ path: path.join(dir, ancho + '.png') }).catch(() => {})
      if (ancho === 390) await page.screenshot({ path: path.join(dir, ancho + '-entera.png'), fullPage: true }).catch(() => {})
      informe.push({ nombre: p.nombre, tipo: p.tipo, ancho, estado, errores, ...m })
      console.log(`${p.nombre} @${ancho}: estado ${estado} desborde ${m.desborde ?? '?'} salen ${(m.salen || []).length} chicos ${m.nChicos ?? '?'} letra<12 ${m.letraChica ?? '?'} errores ${errores.length}`)
      await page.close()
    }
  }
  fs.writeFileSync(path.join(salida, 'informe.json'), JSON.stringify(informe, null, 1))
  await browser.close()
})().catch((e) => { console.error(e); process.exit(1) })
