// Arreglos del barrido responsivo en celular (30-11-2026). Ver docs/AUDITORIA-RESPONSIVA-PUBLICA-2026-11-30.md.
// Son reglas de CSS que se pierden fácil al tocar los estilos: estas pruebas fallan si alguien las borra o las afloja.
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const leer = (rel) => readFileSync(new URL(rel, import.meta.url), 'utf8')
const css = leer('../../public/assets/invitation.css')

/** El bloque de una regla @container, desde su encabezado hasta la llave que lo cierra. */
function bloqueContainer(texto, encabezado) {
  const ini = texto.indexOf(encabezado)
  assert.ok(ini >= 0, 'falta ' + encabezado)
  let prof = 0
  for (let i = texto.indexOf('{', ini); i < texto.length; i++) {
    if (texto[i] === '{') prof++
    if (texto[i] === '}' && --prof === 0) return texto.slice(ini, i + 1)
  }
  throw new Error('bloque sin cerrar: ' + encabezado)
}

test('invitación: en una lámina angosta la frase se lee y la fecha y el lugar no se aprietan dentro del marco', () => {
  const b = bloqueContainer(css, '@container (max-width: 179.98px)')
  assert.match(b, /\.inv-plate-kicker\s*\{[^}]*font-size:\s*max\((1[0-9](\.\d+)?)px/, 'la frase tiene un piso de 10 px o más')
  for (const sel of ['.inv-plate-when', '.inv-plate-where', '.inv-plate-details']) assert.ok(b.includes(sel), sel + ' se oculta en el marco angosto')
  assert.match(b, /display:\s*none/)
})

test('invitación: en una lámina de 180 a 300 px la letra no baja de 10 px', () => {
  const b = bloqueContainer(css, '@container (min-width: 180px) and (max-width: 300px)')
  const pisos = [...b.matchAll(/font-size:\s*max\((\d+(?:\.\d+)?)px/g)].map((m) => Number(m[1]))
  assert.ok(pisos.length >= 2 && pisos.every((p) => p >= 10), `pisos ${pisos}`)
  assert.ok(b.includes(':not([data-theme="casa-munecas"])'), 'Casa de Muñecas conserva sus tamaños (12,8 px)')
})

test('invitación: el botón «Yo lo regalo» mide 44 px de alto y el contador no baja de .72rem', () => {
  assert.match(css, /\.inv-gift-btn \{[^}]*min-height:\s*44px/)
  const m = css.match(/\.inv-hero-count-label \{[^}]*font-size:\s*clamp\(([\d.]+)rem/)
  assert.ok(m && Number(m[1]) >= 0.72, 'piso del contador: ' + (m && m[1]))
})

test('pantallas de los papás: botones y pestañas de 40 px o más', () => {
  for (const archivo of ['../../public/regalos-papas.php', '../../public/predicciones.php']) {
    const t = leer(archivo)
    assert.match(t, /\.otra-pantalla a, \.otra-pantalla span \{[^}]*min-height:\s*40px/, archivo + ': pestañas')
  }
  assert.match(leer('../../public/regalos-papas.php'), /\.mini \{[^}]*min-height:\s*40px/, 'botones chicos de regalos')
})

test('manual: la tabla de datos no se sale por la derecha en un celular', () => {
  const t = leer('../../public/lib.manual.php')
  assert.match(t, /table\.datos td\{overflow-wrap:anywhere\}/, 'un correo largo se corta y no estira la tabla')
  const base = t.indexOf('.bloque{padding:10px 34px 4px}')
  const movil = t.indexOf('@media (max-width:560px){.bloque{padding:10px 20px 4px}}')
  assert.ok(base >= 0 && movil > base, 'el margen de celular va DESPUÉS de la regla base; antes, la base lo pisaba')
})
