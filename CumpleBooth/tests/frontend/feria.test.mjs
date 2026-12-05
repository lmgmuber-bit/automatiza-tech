import test from 'node:test'
import assert from 'node:assert/strict'
import { afterName, souvenirLines, apiQuery, feriaFromResponse, firstName, returnUrl, kioskUrl, enabledModes, initialPhotoStep, filterFor, reservation, upload, armIdle, footerLines, entradaDirecta, abandonoVigila, abandonoMs, ABANDONO_MS, pideGirar, faltaElegirMundo } from '../../src/feria/contract.js'

test('una fiesta normal no activa feria aunque su URL tenga modo y tema', () => {
  assert.equal(feriaFromResponse({ ok: true, party: {}, theme: {} }), null)
  assert.equal(apiQuery('?p=fiesta'), 'p=fiesta')
  assert.equal(apiQuery('?p=fiesta&modo=adulto&tema=estudio'), 'p=fiesta&tema=estudio&modo=adulto')
})
test('solo el servidor activa feria y decide la modalidad', () => {
  assert.equal(feriaFromResponse({ feria: { slug: 'f', modo: 'inventado' } }), null)
  assert.equal(feriaFromResponse({ feria: { slug: 'f', modo: 'adulto' } }).modo, 'adulto')
})
test('nombre opcional, primer nombre Unicode, 20 caracteres, sin etiquetas ni números', () => {
  assert.equal(firstName('  María   José '), 'María')
  assert.equal(firstName('Ana-Élise'), 'Ana-Élise')
  assert.equal(firstName('123'), '')
  assert.equal([...firstName('á'.repeat(40))].length, 20)
})
test('volver se limita al selector local de la misma feria, también bajo /app/', () => {
  const here = 'https://ejemplo.test/app/?p=feria'
  const expected = 'https://ejemplo.test/app/feria.html?f=feria'
  for (const candidate of ['https://otro.test/', '//otro.test/feria.html', 'javascript:alert(1)', '/admin/', './feria.html?f=otra', './feria.html?f=feria&extra=1']) {
    assert.equal(returnUrl(candidate, 'feria', here), expected)
  }
  assert.equal(returnUrl('./feria.html?f=feria', 'feria', here), expected)
  const target = new URL(kioskUrl('feria', 'mundo', 'adulto', expected))
  assert.equal(target.searchParams.get('volver'), expected)
  assert.equal(target.searchParams.get('tema'), 'mundo')
})
test('mundos y recorridos: sin mundos no hay botón, sin personajes no hay ruleta', () => {
  assert.deepEqual(enabledModes({ infantil: [], adulto: [{ slug: 'estudio' }] }), ['adulto'])
  assert.equal(initialPhotoStep([]), 'camera')
  assert.equal(initialPhotoStep([{ name: 'Estrella' }]), 'roulette')
  // Con Asómate en la temática se elige primero; sin él, igual que antes.
  assert.equal(afterName([{ name: 'Estrella' }], true), 'menu')
  assert.equal(afterName([], true), 'menu')
  assert.equal(afterName([{ name: 'Estrella' }], false), 'roulette')
  assert.equal(afterName([], false), 'camera')
  assert.equal(filterFor('bn'), 'grayscale(1) contrast(1.08)')
  assert.equal(filterFor(undefined), 'none')
})
test('franja de recuerdo: feria y fecha, organizador nombrado y número', () => {
  assert.deepEqual(souvenirLines({ nombre: 'Mini Paseo Dieciochero', fecha_texto: '26 sep 2026', organizador: 'Royal Art Academy', organizador_ig: '@royalart.cl' }, { etiqueta: 'F-005' }),
    { titulo: 'Mini Paseo Dieciochero · 26 sep 2026', organiza: 'Organiza Royal Art Academy · @royalart.cl', etiqueta: 'F-005' })
  assert.deepEqual(souvenirLines({ nombre: 'Feria', organizador_ig: '@feria' }, { etiqueta: 'F-001' }), { titulo: 'Feria', organiza: '@feria', etiqueta: 'F-001' })
})
test('franja mantiene recuerdo, organizador y número del servidor', () => {
  assert.deepEqual(footerLines({ recuerdo: 'Un día especial', organizador_ig: '@feria' }, { etiqueta: 'F-027' }), ['Un día especial', '@feria', 'F-027'])
})
test('reserva y subida usan el contrato real, sin enviar el token en URLs', async () => {
  const calls = []
  const fetcher = async (url, init) => {
    calls.push([url, JSON.parse(init.body)])
    return { ok: true, json: async () => calls.length === 1 ? { ok: true, numero: 27, etiqueta: 'F-027', reserva: 'a'.repeat(32) } : { ok: true, url: 'https://ejemplo.test/foto' } }
  }
  const held = await reservation('./', { slug: 'feria', modo: 'adulto' }, 'estudio', 'Ana', fetcher)
  await upload('./', 'feria', 'Ana', 'data:image/jpeg;base64,foto', held, fetcher)
  assert.deepEqual(calls[0], ['./feria-api.php', { accion: 'numero', f: 'feria', modo: 'adulto', tema: 'estudio', nombre: 'Ana' }])
  assert.equal(calls[1][1].feria_reserva, 'a'.repeat(32))
  assert.equal(calls[1][1].party, 'feria')
  assert.equal(calls[1][0], './upload.php')
})
test('no acepta reserva incompleta, error HTTP ni URL de descarga ejecutable', async () => {
  const response = (data, ok = true) => async () => ({ ok, json: async () => data })
  await assert.rejects(reservation('./', {}, '', '', response({ ok: true, numero: 3 })))
  await assert.rejects(reservation('./', {}, '', '', response({ ok: false, error: 'rate_limit' }, false)))
  await assert.rejects(upload('./', '', '', '', {}, response({ ok: true, url: 'javascript:alert(1)' })))
})
test('inactividad: reinicia al tocar, dispara una vez y cancela al salir', () => {
  let id = 0; const tasks = new Map(); const calls = []
  const clock = { setTimeout(fn, ms) { tasks.set(++id, { fn, ms }); return id }, clearTimeout(key) { tasks.delete(key) } }
  const idle = armIdle(() => calls.push('idle'), 45000, clock)
  assert.equal(tasks.get(id).ms, 45000)
  idle.touch(); assert.equal(tasks.size, 1)
  tasks.get(id).fn(); assert.deepEqual(calls, ['idle'])
  idle.stop(); assert.equal(tasks.size, 0)
  const qr = armIdle(() => {}, 60000, clock)
  assert.equal(tasks.get(id).ms, 60000)
  qr.stop(); assert.equal(tasks.size, 0)
})
test('031: un solo modo y un solo mundo entran directo; con más, el selector de siempre', () => {
  const navidad = { slug: 'navidad', nombre: 'Navidad' }
  assert.deepEqual(entradaDirecta({ infantil: [navidad], adulto: [] }), { mode: 'infantil', world: navidad })
  assert.deepEqual(entradaDirecta({ adulto: [navidad] }), { mode: 'adulto', world: navidad })
  assert.equal(entradaDirecta({ infantil: [navidad, { slug: 'hielo' }], adulto: [] }), null)
  assert.equal(entradaDirecta({ infantil: [navidad], adulto: [navidad] }), null)
  assert.equal(entradaDirecta({ infantil: [], adulto: [] }), null)
  assert.equal(entradaDirecta(null), null)
})
test('031: el abandono vigila el recorrido, no la intro, la despedida ni la espera del QR', () => {
  for (const paso of ['name', 'menu', 'roulette', 'character', 'juego', 'camera', 'preview', 'asomate-elegir', 'asomate-capturar', 'asomate-preview']) assert.equal(abandonoVigila(paso), true, paso)
  for (const paso of ['welcome', 'despedida', 'qr', 'diploma']) assert.equal(abandonoVigila(paso), false, paso)
  // Foto de todos (5-dic): ordenar a un grupo frente a la cámara puede pasar los 90 s sin tocar la pantalla.
  for (const paso of ['grupal-autoriza', 'grupal-preview']) assert.equal(abandonoVigila(paso), true, paso)
  assert.equal(abandonoVigila('grupal-capturar'), false)
  assert.equal(ABANDONO_MS, 90000)
  assert.equal(abandonoMs(undefined, 'localhost'), 90000)
  assert.equal(abandonoMs(3000, 'localhost'), 3000)
  assert.equal(abandonoMs(3000, '127.0.0.1'), 3000)
  for (const malo of [0, 100, -5, 'x', 600000, Infinity]) assert.equal(abandonoMs(malo, 'localhost'), 90000, String(malo))
  // Fuera de un servidor local el tiempo de prueba no se acepta nunca.
  for (const host of ['cumpleclick.com', 'automatizatech.cl', 'localhost.evil.com', '']) assert.equal(abandonoMs(3000, host), 90000, host)
  assert.equal(abandonoMs(3000), 90000)
})
test('031: «gira la tablet» solo en pantallas táctiles acostadas', () => {
  assert.equal(pideGirar(1280, 800, true), true)
  assert.equal(pideGirar(800, 1280, true), false)
  assert.equal(pideGirar(1280, 800, false), false)
  assert.equal(pideGirar(800, 800, true), false)
})

test('un evento abierto sin mundo elegido va al selector; con mundo, entra', () => {
  assert.equal(faltaElegirMundo('?p=feria-demo'), true)
  assert.equal(faltaElegirMundo('?p=feria-demo&tema=&modo=infantil'), true)
  assert.equal(faltaElegirMundo('?p=feria-demo&tema=navidad&modo=infantil'), false)
})
