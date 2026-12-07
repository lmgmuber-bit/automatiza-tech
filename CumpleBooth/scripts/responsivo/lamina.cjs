// Mide la lámina (.inv-plate) de cada invitación sembrada: tamaño de letra de cada línea y si algo se sale del marco.
// Uso: node lamina.cjs <siembra.txt> <carpeta-salida> [anchos]
// puppeteer-core del propio CumpleBooth (devDependency) y el Chrome del sistema (CHROME_PATH para cambiarlo).
const puppeteer = require(require('path').join(__dirname, '..', '..', 'node_modules', 'puppeteer-core'))
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe'
const fs = require('fs')
const path = require('path')
const [, , siembra, salida, anchosTxt] = process.argv
const anchos = (anchosTxt || '360,390').split(',').map(Number)
const txt = fs.readFileSync(siembra, 'utf8')
const casos = []
for (const b of txt.split('-'.repeat(74))) {
  const m = b.match(/Invitacion\s+(\S+)/)
  if (!m) continue
  const etiqueta = b.trim().split(/\r?\n/)[0].trim()
  casos.push({ etiqueta, url: m[1] })
}
;(async () => {
  fs.mkdirSync(salida, { recursive: true })
  const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, args: ['--no-sandbox', '--autoplay-policy=no-user-gesture-required'] })
  const filas = []
  for (const c of casos) {
    for (const ancho of anchos) {
      const page = await browser.newPage()
      await page.setViewport({ width: ancho, height: 800, isMobile: true, hasTouch: true })
      await page.goto(c.url, { waitUntil: 'networkidle2', timeout: 30000 }).catch(() => {})
      await page.click('[data-inv-entry-open]').catch(() => {})
      await new Promise((r) => setTimeout(r, 2200))
      const r = await page.evaluate(async () => {
        const plate = document.querySelector('.inv-plate')
        if (!plate) return { sinLamina: true }
        plate.scrollIntoView({ block: 'center' })
        await new Promise((res) => setTimeout(res, 600))
        const pr = plate.getBoundingClientRect()
        const lineas = [...plate.querySelectorAll('*')].filter((e) => e.children.length === 0 && e.textContent.trim() && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden').map((e) => {
          const rr = e.getBoundingClientRect()
          return { cls: e.className || e.tagName, fs: Math.round(parseFloat(getComputedStyle(e).fontSize) * 10) / 10, sale: rr.top < pr.top - 1 || rr.bottom > pr.bottom + 1 || rr.left < pr.left - 1 || rr.right > pr.right + 1, alto: Math.round(rr.height) }
        })
        return { anchoLamina: Math.round(pr.width), altoLamina: Math.round(pr.height), lineas }
      })
      const nombre = c.etiqueta.replace(/[^A-Za-z0-9]+/g, '-').slice(0, 50)
      const marco = await page.$('.inv-art-frame--template'); if (marco) await marco.screenshot({ path: path.join(salida, `${nombre}-${ancho}.png`) }).catch(() => {})
      filas.push({ caso: c.etiqueta, ancho, ...r })
      const min = r.lineas ? Math.min(...r.lineas.map((l) => l.fs)) : null
      const salen = r.lineas ? r.lineas.filter((l) => l.sale).length : null
      console.log(`${c.etiqueta.slice(0, 44).padEnd(44)} @${ancho}: lámina ${r.anchoLamina}x${r.altoLamina} letra mín ${min} px, se salen ${salen} | ${(r.lineas || []).map((l) => String(l.cls).split(' ')[0].replace('inv-plate-', '') + ' ' + l.fs).join(', ')}`)
      await page.close()
    }
  }
  fs.writeFileSync(path.join(salida, 'lamina.json'), JSON.stringify(filas, null, 1))
  await browser.close()
})().catch((e) => { console.error(e); process.exit(1) })
