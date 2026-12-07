import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { LLEVA_FOTO, NOMBRE_MAX, TRAMITES, leerClave, createClient, createPoller, tokenDeUrl, subirFoto, mensajeError, ApiError } from '../../src/registro/api.js'
import { crearVoz, elegirVoz, fraseLlamado, moduloDe } from '../../src/registro/voz.js'
import { crearLlamador, partesDeLlamado, huellaNombre } from '../../src/registro/llamador.js'
import { conResolucion } from '../../src/registro/carnet.js'
import { layoutCarnet, numeroDeJuego, nombreArchivo, LEGAL, PAIS, W, H, medidaAprox } from '../../src/registro/carnet.js'

const respuesta = (body, status = 200, headers = {}) => ({ ok: status < 400, status, headers: { get: (k) => headers[k] ?? null }, json: async () => body })

function fakeFetcher(body, status = 200) {
  const calls = []
  const fn = async (url, init) => { calls.push({ url, init }); return respuesta(body, status) }
  fn.calls = calls
  return fn
}

// ---------- Cliente del contrato ----------

const urlDe = (c) => new URL(c.url, 'https://x.test/')

test('GET: f en la URL, clave solo en la cabecera, sin pantalla', async () => {
  const fetcher = fakeFetcher({ ok: true, llamando: null, fila: [], en_espera: 0, emitidos: 0 })
  const c = createClient({ base: './', f: 'feria-x', k: 'SECRETO123', fetcher })
  await c.estado()
  const u = urlDe(fetcher.calls[0])
  assert.equal(u.pathname.endsWith('registro-api.php'), true)
  assert.equal(u.searchParams.get('f'), 'feria-x')
  assert.equal(u.searchParams.has('pantalla'), false)
  assert.equal(u.searchParams.has('k'), false)
  assert.equal(fetcher.calls[0].init.headers['X-Registro-Key'], 'SECRETO123')
  assert.equal(fetcher.calls[0].init.cache, 'no-store')
  assert.doesNotMatch(fetcher.calls[0].url, /SECRETO123/)
})

test('el tótem no pide pantalla ni menciona la cabina', () => {
  const src = readFileSync(new URL('../../src/registro/Totem.jsx', import.meta.url), 'utf8')
  assert.match(src, /client\.estado\(\)/)
  assert.doesNotMatch(src, /pantalla|cabina/i)
})

test('main.jsx lee la clave del fragmento y no de la query', () => {
  assert.equal(leerClave('#k=abc123'), 'abc123')
  assert.equal(leerClave('#x=1'), '')
  assert.equal(leerClave(''), '')
  const src = readFileSync(new URL('../../src/registro/main.jsx', import.meta.url), 'utf8')
  assert.match(src, /leerClave\(location\.hash\)/)
  assert.doesNotMatch(src, /q\.get\('k'\)/)
})

test('POST: acciones y campos del contrato; la clave solo en cabecera, nunca en URL ni cuerpo', async () => {
  const fetcher = fakeFetcher({ ok: true })
  const c = createClient({ f: 'f', k: 'SECRETO123', fetcher })
  await c.sacar('cedula', 'Sofía'); await c.llamar()
  await c.validar(7, 'Sofía', true); await c.validar(7, 'Sofía', 'si')
  await c.ausente(7); await c.emitir(7, 'tok')
  const cuerpos = fetcher.calls.map((x) => JSON.parse(x.init.body))
  assert.deepEqual(cuerpos.map((b) => b.accion), ['sacar', 'llamar', 'validar', 'validar', 'ausente', 'emitir'])
  assert.deepEqual([cuerpos[0].tramite, cuerpos[0].nombre], ['cedula', 'Sofía'])
  assert.equal(cuerpos[2].autoriza, true)
  assert.equal(cuerpos[3].autoriza, false)
  assert.equal(cuerpos[5].foto, 'tok')
  for (const call of fetcher.calls) {
    assert.equal(call.init.method, 'POST')
    assert.equal(call.init.headers['X-Registro-Key'], 'SECRETO123')
    assert.doesNotMatch(call.url, /SECRETO123/)
    assert.doesNotMatch(call.init.body, /SECRETO123|"k"/)
  }
})

test('validar devuelve el nombre guardado y la cabina compone el carnet con él', async () => {
  const c = createClient({ f: 'f', k: 'k', fetcher: fakeFetcher({ ok: true, nombre: 'Sofía' }) })
  assert.equal((await c.validar(1, '  Sofía!!  ', true)).nombre, 'Sofía')
  const src = readFileSync(new URL('../../src/registro/Cabina.jsx', import.meta.url), 'utf8')
  assert.match(src, /guardado\.current = String\(r\?\.nombre/)
  assert.match(src, /nombre: guardado\.current/)
})

test('ninguna pantalla dice "cédula de identidad" a secas', () => {
  assert.equal(TRAMITES.cedula.nombre, 'Cédula de identidad de juego')
  for (const f of ['Totem.jsx', 'Cabina.jsx', 'api.js', 'carnet.js']) {
    const src = readFileSync(new URL('../../src/registro/' + f, import.meta.url), 'utf8')
    assert.doesNotMatch(src, /c[eé]dula de identidad(?! de juego)/i, f)
  }
})

test('errores: JSON con ok:false, 429 con Retry-After y caída de red', async () => {
  const c1 = createClient({ f: 'f', k: 'k', fetcher: fakeFetcher({ ok: false, error: 'estado_invalido' }, 409) })
  await assert.rejects(() => c1.llamar(), (e) => e instanceof ApiError && e.error === 'estado_invalido' && e.status === 409)
  const c2 = createClient({ f: 'f', k: 'k', fetcher: async () => respuesta({ ok: false, error: 'rate_limited' }, 429, { 'Retry-After': '9' }) })
  await assert.rejects(() => c2.llamar(), (e) => e.retryAfter === 9)
  const c3 = createClient({ f: 'f', k: 'k', fetcher: async () => { throw new TypeError('fetch failed') } })
  await assert.rejects(() => c3.estado(), (e) => e.red === true && /conexión/.test(mensajeError(e)))
})

test('tokenDeUrl y subirFoto: usa upload.php sin feria_reserva y devuelve el token de t=', async () => {
  assert.equal(tokenDeUrl('https://cumpleclick.com/app/ver.php?t=AbC123'), 'AbC123')
  assert.equal(tokenDeUrl('basura'), '')
  const fetcher = fakeFetcher({ ok: true, url: 'https://x.test/ver.php?t=TOK9' })
  const token = await subirFoto({ base: './', image: 'data:image/jpeg;base64,AAA', name: 'Sofía', party: 'feria-x', key: 'SECRETO123', fetcher })
  assert.equal(token, 'TOK9')
  assert.equal(fetcher.calls[0].url, './upload.php')
  const body = JSON.parse(fetcher.calls[0].init.body)
  assert.deepEqual(Object.keys(body).sort(), ['image', 'name', 'party'])
  assert.equal(fetcher.calls[0].init.headers['X-Registro-Key'], 'SECRETO123')
  assert.doesNotMatch(fetcher.calls[0].url + fetcher.calls[0].init.body, /SECRETO123/)
})

test('sondeo cada 2 s, en pausa con la pestaña oculta y retoma al volver', async () => {
  const timers = []
  const setT = (fn, ms) => { timers.push({ fn, ms }); return timers.length }
  const clearT = () => {}
  const listeners = {}
  const doc = { hidden: false, addEventListener: (n, f) => { listeners[n] = f }, removeEventListener: () => {} }
  let pedidos = 0
  const flush = () => new Promise((r) => setImmediate(r))
  const p = createPoller({ fetchEstado: async () => { pedidos++; return {} }, onData: () => {}, doc, setT, clearT })
  await flush()
  assert.equal(pedidos, 1)
  assert.equal(timers.at(-1).ms, 2000)
  doc.hidden = true
  await timers.at(-1).fn(); await flush()
  assert.equal(pedidos, 1, 'oculta: no consulta')
  const antes = timers.length
  doc.hidden = false
  listeners.visibilitychange(); await flush()
  assert.equal(pedidos, 2, 'al volver consulta de inmediato')
  assert.ok(timers.length > antes)
  p.stop()
})

// ---------- Carnet ----------

const base = { tipo: 'cedula', nombre: 'Sofía', etiqueta: 'A-012', institucion: 'Jardín Los Soles', fecha: '12 de noviembre de 2026' }
const dentro = (r) => r.x >= 0 && r.y >= 0 && r.x + r.w <= W && r.y + r.h <= H

test('numeroDeJuego: Nº 012, nunca con forma de RUN', () => {
  assert.equal(numeroDeJuego('A-012'), 'Nº 012')
  assert.equal(numeroDeJuego('C-7'), 'Nº 007')
  assert.equal(numeroDeJuego('raro'), '')
  assert.equal(nombreArchivo('A-012'), 'carnet-A-012.jpg')
})

for (const tipo of ['cedula', 'nacimiento', 'amistad']) {
  test(`layoutCarnet ${tipo}: todo dentro del lienzo y franja legal legible`, () => {
    const l = layoutCarnet({ ...base, tipo })
    assert.equal(l.W, 1800); assert.equal(l.H, 1200)
    for (const b of l.bandas) assert.ok(dentro(b), `banda ${b.id}`)
    if (l.foto) { assert.ok(dentro(l.foto)); assert.equal(l.foto.w / l.foto.h, 0.75); assert.equal(tipo, 'cedula') } else assert.notEqual(tipo, 'cedula')
    assert.ok(dentro(l.logo))
    for (const t of l.textos) {
      const x0 = t.align === 'center' ? t.x - t.width / 2 : t.x
      assert.ok(x0 >= 0 && x0 + t.width <= W, `texto ${t.id} fuera: ${x0}..${x0 + t.width}`)
      assert.ok(t.y - t.size / 2 >= 0 && t.y + t.size / 2 <= H, `texto ${t.id} fuera en vertical`)
    }
    const legal = l.textos.find((t) => t.id === 'legal')
    assert.ok(legal, 'existe la franja legal')
    assert.equal(legal.text, LEGAL)
    assert.match(legal.text, /SIN VALIDEZ LEGAL/)
    assert.ok(legal.size >= 56, 'legible: >= 56 px a 300 ppp (~4,7 mm)')
    const inf = l.bandas.find((b) => b.id === 'inferior')
    assert.ok(legal.y - legal.size / 2 >= inf.y && legal.y + legal.size / 2 <= inf.y + inf.h, 'el texto va sobre la banda roja')
    assert.equal(inf.color, '#D52B1E'); assert.equal(l.bandas.find((b) => b.id === 'superior').color, '#0039A6')
  })

  test(`layoutCarnet ${tipo}: ningún texto con formato de RUN`, () => {
    const l = layoutCarnet({ ...base, tipo })
    const run = /\b\d{1,2}[.\s]?\d{3}[.\s]?\d{3}\s*-\s*[\dkK]\b/
    for (const t of l.textos) assert.doesNotMatch(t.text, run, t.id)
  })

  test(`layoutCarnet ${tipo}: un nombre muy largo se achica sin salirse`, () => {
    const largo = 'María de los Ángeles Fernanda'
    const normal = layoutCarnet({ ...base, tipo, nombre: 'Ana' }).textos.find((t) => t.id === 'nombre')
    const l = layoutCarnet({ ...base, tipo, nombre: largo })
    const t = l.textos.find((x) => x.id === 'nombre')
    assert.ok(t.size < normal.size, 'se achicó')
    assert.equal(t.text, largo, 'no se corta')
    const x0 = t.align === 'center' ? t.x - t.width / 2 : t.x
    assert.ok(x0 >= 0 && x0 + t.width <= W)
    assert.ok(t.width <= t.max)
    assert.equal(t.width, medidaAprox(largo, t.size))
  })
}

test('los certificados llevan la frase del trámite', () => {
  const nac = layoutCarnet({ ...base, tipo: 'nacimiento' }).textos.map((t) => t.text).join(' | ')
  assert.match(nac, /nació para jugar, aprender y soñar/)
  const ami = layoutCarnet({ ...base, tipo: 'amistad' }).textos.map((t) => t.text).join(' | ')
  assert.match(ami, /es una gran amistad en este jardín/)
})

test('el carnet es de juego: sin leyenda oficial y con la marca colaboradora', () => {
  for (const tipo of ['cedula', 'nacimiento', 'amistad']) {
    const textos = layoutCarnet({ ...base, tipo }).textos.map((t) => t.text).join(' | ')
    // «República de Chile» lo pidió Luis (9-nov-2026). El resto de lo oficial sigue fuera.
    assert.doesNotMatch(textos.replace(PAIS, ''), /gobierno|rep[uú]blica|servicio de registro|mrz/i)
    assert.match(textos, /Colabora CumpleClick/)
  }
})

test('el nombre no se puede escribir más largo de lo que guarda el servidor', () => {
  const php = readFileSync(new URL('../../public/lib.ferias.php', import.meta.url), 'utf8')
  const tope = Number(/CB_FERIA_NOMBRE_MAX = (\d+)/.exec(php)[1])
  assert.equal(NOMBRE_MAX, tope)
  for (const f of ['Totem.jsx', 'Cabina.jsx']) {
    assert.match(readFileSync(new URL(`../../src/registro/${f}`, import.meta.url), 'utf8'), /maxLength=\{NOMBRE_MAX\}/)
  }
})

test('la cabina no pierde el carnet ni repite la subida si falla', () => {
  const src = readFileSync(new URL('../../src/registro/Cabina.jsx', import.meta.url), 'utf8')
  assert.match(src, /if \(!p\.token\) p\.token = await subirFoto/)
  assert.match(src, /disabled=\{subida === 'subiendo' \|\| subida === 'error'\}/)
})

test('el marco de la cámara tiene ancho propio en la cabina', () => {
  const css = readFileSync(new URL('../../src/registro/registro.css', import.meta.url), 'utf8')
  assert.doesNotMatch(/\.rc-camara \.feria-camera-frame\{[^}]*\}/.exec(css)[0], /width:auto/)
})

test('la cédula y los certificados llevan el paisaje dentro de su zona; la credencial no', () => {
  const c = layoutCarnet({ tipo: 'cedula', nombre: 'Sofía', etiqueta: 'A-001' })
  const puntos = [...c.fondo.atras, ...c.fondo.frente]
  assert.ok(puntos.every(([x, y]) => x >= 0 && x <= W && y > 170 && y < c.fondo.piso))
  assert.ok(c.fondo.copihue.cx + c.fondo.copihue.r < W && c.fondo.copihue.cy - c.fondo.copihue.r > 170)
  assert.equal(c.fondo.piso, H - 190)
  for (const tipo of ['nacimiento', 'amistad']) {
    const f = layoutCarnet({ tipo, nombre: 'Sofía', etiqueta: 'B-001' }).fondo
    assert.ok(f && f.copihue.cx + f.copihue.r < W && f.copihue.cy - f.copihue.r > 170, tipo)
  }
  assert.equal(layoutCarnet({ tipo: 'funcionaria', nombre: 'Ana', etiqueta: 'F-001' }).fondo, null)
})

test('el título lleva el nombre del jardín cuando la institución es un jardín', () => {
  const t = (inst) => layoutCarnet({ tipo: 'cedula', nombre: 'Sofía', etiqueta: 'A-001', institucion: inst }).textos.find((x) => x.id === 'titulo').text
  assert.equal(t('Jardín Los Aromos'), 'REGISTRO CIVIL DEL JARDÍN LOS AROMOS')
  assert.equal(t('Jardín Los Aromos · Sala Cuna'), 'REGISTRO CIVIL DEL JARDÍN LOS AROMOS')
  assert.equal(t('Colegio Ejemplo'), 'REGISTRO CIVIL DEL JARDÍN')
})

test('la credencial de funcionaria lleva foto y no se ofrece en el tótem', () => {
  const c = layoutCarnet({ tipo: 'funcionaria', nombre: 'Ana', etiqueta: 'F-040' })
  assert.ok(c.foto)
  assert.equal(c.fondo, null) // lleva la foto de una adulta: sin los motivos de la cédula
  assert.ok(c.textos.some((t) => t.text === 'CREDENCIAL DE FUNCIONARIA DE JUEGO'))
  assert.ok(c.textos.some((t) => t.text === LEGAL))
  assert.ok(c.textos.some((t) => t.text === 'Nº 040'))
  assert.equal(Object.keys(TRAMITES).includes('funcionaria'), false)
  assert.equal(LLEVA_FOTO('funcionaria'), true)
  assert.equal(LLEVA_FOTO('nacimiento'), false)
})

test('la subida identifica el turno autorizado', async () => {
  const calls = []
  const fetcher = async (url, init) => { calls.push(init); return { ok: true, status: 200, json: async () => ({ ok: true, url: 'http://x/ver.php?t=' + 'a'.repeat(32) }) } }
  await subirFoto({ base: './', image: 'data:image/jpeg;base64,AAA', name: 'A-001', party: 'feria-x', key: 'K', turno: 7, fetcher })
  assert.equal(JSON.parse(calls[0].body).registro_turno, 7)
  assert.match(readFileSync(new URL('../../src/registro/Cabina.jsx', import.meta.url), 'utf8'), /turno: p\.turno/)
})

test('la voz dice el número dígito por dígito, el nombre y el módulo', () => {
  assert.equal(fraseLlamado({ etiqueta: 'A-001', nombre: 'Sofía', tramite: 'cedula' }), 'Atención. Número A, cero, cero, uno. Sofía. Pasar al módulo uno.')
  assert.equal(fraseLlamado({ etiqueta: 'F-040', nombre: 'Tía Rosa', tramite: 'funcionaria' }), 'Atención. Número F, cero, cuatro, cero. Tía Rosa. Pasar al módulo dos.')
  assert.equal(fraseLlamado({ etiqueta: 'B-120', tramite: 'nacimiento' }), 'Atención. Número B, uno, dos, cero. Pasar al módulo uno.')
  assert.equal(moduloDe('cedula'), 1)
  assert.equal(moduloDe('funcionaria'), 2)
})

test('la voz elige la más cercana a Chile y acepta es_CL', () => {
  const v = (lang) => ({ lang })
  assert.equal(elegirVoz([v('en-US'), v('es-ES'), v('es-MX'), v('es_CL')]).lang, 'es_CL')
  assert.equal(elegirVoz([v('en-US'), v('es-ES'), v('es-MX')]).lang, 'es-MX')
  assert.equal(elegirVoz([v('en-US'), v('es-ES')]).lang, 'es-ES')
  assert.equal(elegirVoz([v('en-US')]), null)
  assert.equal(elegirVoz([]), null)
})

test('anunciar corta lo anterior, habla en español y no falla sin voz', () => {
  const dichos = []
  let cancelados = 0
  class Utter { constructor(t) { this.text = t } }
  const synth = { getVoices: () => [{ lang: 'es_CL' }], cancel: () => { cancelados++ }, speak: (u) => dichos.push(u) }
  assert.equal(crearVoz({ synth, Utter }).anunciar('Hola'), true)
  assert.equal(cancelados, 1)
  assert.equal(dichos[0].text, 'Hola')
  assert.equal(dichos[0].lang, 'es-CL')
  const sinVoces = crearVoz({ synth: { ...synth, getVoices: () => [] }, Utter })
  sinVoces.anunciar('Otra')
  assert.equal(dichos[1].lang, 'es-CL')
  const nada = crearVoz({ synth: null, Utter: null })
  assert.equal(nada.disponible, false)
  assert.equal(nada.anunciar('x'), false)
})

test('el cliente pide la lista por la URL y manda la clave solo en la cabecera', async () => {
  const llamadas = []
  const fetcher = async (url, init) => { llamadas.push({ url, init }); return { ok: true, status: 200, json: async () => ({ ok: true, personas: [] }), headers: { get: () => null } } }
  const c = createClient({ f: 'f', k: 'SECRETO123', fetcher })
  await c.lista('cedula')
  assert.ok(llamadas[0].url.endsWith('?f=f&lista=cedula'))
  assert.equal(llamadas[0].url.includes('SECRETO123'), false)
  await c.sacar('cedula', 'Julieta', 7)
  assert.deepEqual(JSON.parse(llamadas[1].init.body), { f: 'f', accion: 'sacar', tramite: 'cedula', persona: 7 })
  await c.sacar('cedula', 'Escrito a mano')
  assert.deepEqual(JSON.parse(llamadas[2].init.body), { f: 'f', accion: 'sacar', tramite: 'cedula', nombre: 'Escrito a mano' })
  await c.funcionaria('Tía Rosa', 3)
  assert.deepEqual(JSON.parse(llamadas[3].init.body), { f: 'f', accion: 'funcionaria', persona: 3 })
})

test('los documentos de los niños dicen República de Chile; la credencial de funcionaria no', () => {
  for (const tipo of ['cedula', 'nacimiento', 'amistad']) {
    assert.ok(layoutCarnet({ tipo, nombre: 'Sofía', etiqueta: 'A-001' }).textos.some((t) => t.text === PAIS), tipo)
  }
  const f = layoutCarnet({ tipo: 'funcionaria', nombre: 'Ana', etiqueta: 'F-040' })
  assert.equal(f.textos.some((t) => t.text === PAIS), false)
  assert.equal(f.fondo, null)
  assert.ok(f.textos.some((t) => t.text === LEGAL))
})

test('la voz descarta las voces que el navegador declara remotas', () => {
  assert.equal(elegirVoz([{ lang: 'es-CL', localService: false }, { lang: 'es-MX', localService: true }]).lang, 'es-MX')
  assert.equal(elegirVoz([{ lang: 'es-CL', localService: false }]), null)
})

test('el enlace con las claves y la lista de nombres solo se dibuja para el superadministrador', () => {
  const admin = readFileSync(new URL('../../public/admin/ferias.php', import.meta.url), 'utf8')
  assert.match(admin, /if \(\$registroListo && \$f\['es_evento'\] && admin_es_super\(\)\):/)
})

test('el llamado se arma con las grabaciones y deja un lugar para el nombre', () => {
  assert.deepEqual(partesDeLlamado({ etiqueta: 'A-012', nombre: 'Sofía', tramite: 'cedula' }), ['atencion', 'numero', 'letra-a', 'd0', 'd1', 'd2', { nombre: 'Sofía' }, 'modulo-1'])
  assert.deepEqual(partesDeLlamado({ etiqueta: 'F-040', tramite: 'funcionaria' }), ['atencion', 'numero', 'letra-f', 'd0', 'd4', 'd0', 'modulo-2'])
  assert.equal(partesDeLlamado({ etiqueta: 'raro' }), null)
})

function llamadorDePrueba({ ok = (u) => !u.includes('/n-'), tocarFalla = false, fetcher: f, extra = {} } = {}) {
  const sonados = []
  class A { play() { sonados.push(this.src); if (tocarFalla) return Promise.reject(new Error('x')); setTimeout(() => this.onended?.(), 0); return Promise.resolve() } }
  const dichos = []
  const voz = { anunciar: (t) => dichos.push('entero:' + t), hablar: async (t) => { dichos.push(t); sonados.push('nombre:' + t); return true } }
  const fetcher = f || (async (u) => ({ ok: ok(u), blob: async () => u }))
  const url = { createObjectURL: (b) => b.replace(/^.*voz-registro\//, '') }
  return { sonados, dichos, l: crearLlamador({ base: './', slug: 'mi-feria', voz, Elemento: A, fetcher, url, ...extra }) }
}

test('el tótem toca las piezas en orden y el nombre va entre medio', async () => {
  const { sonados, l } = llamadorDePrueba({ ok: () => true })
  await l.precargar()
  assert.equal(await l.llamar({ etiqueta: 'A-001', nombre: 'Sofía', tramite: 'cedula' }), 'grabado')
  assert.deepEqual(sonados, ['atencion.mp3', 'numero.mp3', 'letra2-a.mp3', 'd0.mp3', 'd0.mp3', 'd1.mp3', `n-mi-feria-${await huellaNombre('Sofía')}.mp3`])
})

test('si falta una grabación o el audio falla, lo dice entero la voz de la tablet', async () => {
  const a = llamadorDePrueba({ ok: (u) => !u.includes('d0') })
  await a.l.precargar()
  assert.equal(await a.l.llamar({ etiqueta: 'A-001', nombre: 'Sofía', tramite: 'cedula' }), 'voz')
  assert.deepEqual(a.dichos, ['entero:Atención. Número A, cero, cero, uno. Sofía. Pasar al módulo uno.'])
  const b = llamadorDePrueba({ tocarFalla: true })
  await b.l.precargar()
  assert.equal(await b.l.llamar({ etiqueta: 'A-001', tramite: 'cedula' }), 'voz')
  assert.equal(b.dichos.length, 1)
})

test('la bienvenida usa la del evento si existe y si no la genérica', async () => {
  const conEvento = llamadorDePrueba()
  await conEvento.l.precargar(); await conEvento.l.bienvenida()
  assert.deepEqual(conEvento.sonados, ['bienvenida-mi-feria.mp3'])
  const generica = llamadorDePrueba({ ok: (u) => !u.includes('bienvenida-mi-feria') })
  await generica.l.precargar(); await generica.l.bienvenida()
  assert.deepEqual(generica.sonados, ['bienvenida.mp3'])
})

test('hablar avisa al terminar y no se cuelga si el motor no responde', async () => {
  class Utter { constructor(t) { this.text = t } }
  const responde = crearVoz({ synth: { getVoices: () => [], speak: (u) => setTimeout(() => u.onend(), 0) }, Utter })
  assert.equal(await responde.hablar('Sofía'), true)
  const mudo = crearVoz({ synth: { getVoices: () => [], speak: () => {} }, Utter, setT: (f) => setTimeout(f, 0), clearT: clearTimeout })
  assert.equal(await mudo.hablar('Sofía'), false)
})

test('la credencial de funcionaria tiene fondo propio sin motivos de la cédula', () => {
  const f = layoutCarnet({ tipo: 'funcionaria', nombre: 'Ana', etiqueta: 'F-040' })
  assert.equal(f.jardin, true)
  assert.equal(f.fondo, null)
  assert.equal(layoutCarnet({ tipo: 'cedula', nombre: 'Ana', etiqueta: 'A-001' }).jardin, false)
})

const turnoNombre = { etiqueta: 'A-001', nombre: 'Sofía Ejemplo', tramite: 'cedula' }

test('el nombre usa el audio pregrabado cuando existe y no recurre a la voz de la tablet', async () => {
  const h = await huellaNombre('Sofía Ejemplo')
  assert.match(h, /^[0-9a-f]{16}$/)
  const { sonados, dichos, l } = llamadorDePrueba({ ok: () => true })
  await l.precargar()
  assert.equal(await l.llamar(turnoNombre), 'grabado')
  assert.deepEqual(sonados.slice(5), ['d1.mp3', `n-mi-feria-${h}.mp3`], 'el audio del nombre ya trae el módulo')
  assert.deepEqual(dichos, [])
})

test('si el audio del nombre da 404 no entra la voz de la tablet y el resto sigue grabado', async () => {
  const { sonados, dichos, l } = llamadorDePrueba()
  await l.precargar()
  assert.equal(await l.llamar(turnoNombre), 'grabado')
  assert.deepEqual(dichos, [])
  assert.equal(sonados.at(-1), 'modulo-1.mp3')
})

test('si la bajada del nombre demora más del tope el llamado sigue sin el nombre', async () => {
  const fetcher = async (u) => (u.includes('/n-') ? new Promise(() => {}) : { ok: true, blob: async () => u })
  const { dichos, l } = llamadorDePrueba({ fetcher, extra: { esperaNombreMs: 20 } })
  await l.precargar()
  assert.equal(await l.llamar(turnoNombre), 'grabado')
  assert.deepEqual(dichos, [])
})

test('sin crypto.subtle no se intenta el audio del nombre', async () => {
  const pedidos = []
  const fetcher = async (u) => { pedidos.push(u); return { ok: !u.includes('/n-'), blob: async () => u } }
  const a = llamadorDePrueba({ fetcher, extra: { subtle: null } })
  await a.l.precargar(); await a.l.llamar(turnoNombre)
  assert.deepEqual(a.dichos, [])
  assert.equal(pedidos.filter((u) => u.includes('/n-')).length, 0)
})

test('la huella es la misma con espacios a los lados o con el nombre en forma NFD', async () => {
  const nfc = await huellaNombre('Sofía')
  assert.equal(await huellaNombre('  Sofía  '), nfc)
  assert.equal(await huellaNombre('Sofía'), nfc)
  assert.notEqual(await huellaNombre('Sofia'), nfc)
  assert.equal(await huellaNombre('   '), null)
  assert.equal(await huellaNombre('Sofía', null), null)
})

test('el pie de todos los documentos trae Instagram y la página web con su ícono, sobre la franja roja', () => {
  for (const tipo of ['cedula', 'nacimiento', 'amistad', 'funcionaria']) {
    const l = layoutCarnet({ ...base, tipo })
    const ig = l.textos.find((t) => t.id === 'instagram')
    const web = l.textos.find((t) => t.id === 'web')
    assert.equal(ig?.text, '@Cumple_Click', tipo)
    assert.equal(web?.text, 'cumpleclick.com', tipo)
    assert.deepEqual(l.iconos.map((i) => i.tipo), ['instagram', 'web'], tipo)
    for (const i of l.iconos) assert.ok(i.x >= 0 && i.x + i.s <= W && i.y + i.s <= H - 190, `${tipo}: ícono ${i.tipo} dentro y sobre la franja`)
    assert.ok(web.x + web.width <= W - 30, `${tipo}: la web no se sale`)
  }
})

test('el número del carnet lleva el día delante cuando viene', () => {
  const n = (dia) => layoutCarnet({ tipo: 'cedula', nombre: 'Sofía', etiqueta: 'A-001', dia }).textos.find((t) => t.id === 'numero').text
  assert.equal(n('12-11'), 'Nº 12-11-001')
  assert.equal(n(''), 'Nº 001')
  assert.equal(n('raro'), 'Nº 001')
  const l = layoutCarnet({ tipo: 'nacimiento', nombre: 'Sofía', etiqueta: 'B-001', dia: '13-11' })
  assert.equal(l.textos.find((t) => t.id === 'numero').text, 'Nº 13-11-001')
})

test('la descarga del carnet queda a 300 ppp para que Word la pegue a 15 x 10 cm', () => {
  const cab = [0xff, 0xd8, 0xff, 0xe0, 0x00, 0x10, 0x4a, 0x46, 0x49, 0x46, 0x00, 0x01, 0x01, 0x00, 0x00, 0x01, 0x00, 0x01, 0x00, 0x00, 0xff, 0xd9]
  const url = 'data:image/jpeg;base64,' + Buffer.from(cab).toString('base64')
  const b = Buffer.from(conResolucion(url).split(',')[1], 'base64')
  assert.equal(b[13], 1, 'unidades en ppp')
  assert.equal(b.readUInt16BE(14), 300)
  assert.equal(b.readUInt16BE(16), 300)
  assert.equal(b.length, cab.length, 'no cambia el largo')
  assert.equal(conResolucion('data:image/png;base64,iVBORw0KGgo='), 'data:image/png;base64,iVBORw0KGgo=', 'otra imagen sale igual')
})

// ---------- Afiche de cine retro (Luis, 13-nov-2026) ----------

test('el afiche de cine es solo de la cabina, lleva foto y letra D', async () => {
  const { TODOS_LOS_TRAMITES } = await import('../../src/registro/api.js')
  assert.equal(Object.keys(TRAMITES).includes('cine'), false, 'el tótem no lo ofrece')
  assert.equal(TODOS_LOS_TRAMITES.cine.letra, 'D')
  assert.equal(LLEVA_FOTO('cine'), true)
})

test('layoutAfiche: todo dentro del lienzo, foto vertical y título con el jardín', async () => {
  const { layoutAfiche, tituloCine } = await import('../../src/registro/afiche.js')
  const l = layoutAfiche({ nombre: 'Tomás', etiqueta: 'D-003', dia: '16-11', institucion: 'Jardín Las Flores', fecha: '16 nov 2026' })
  assert.equal(l.W, 1800); assert.equal(l.H, 1200)
  const dentroDe = (r) => r.x >= 0 && r.y >= 0 && r.x + r.w <= l.W && r.y + r.h <= l.H
  assert.ok(dentroDe(l.foto) && dentroDe(l.marco) && dentroDe(l.logo) && dentroDe(l.cinta))
  assert.equal(l.foto.w / l.foto.h, 0.75)
  for (const p of l.focos) assert.ok(p.x >= 0 && p.x <= l.W && p.y >= 0 && p.y <= l.H, 'foco fuera')
  for (const t of l.textos) {
    const x0 = t.align === 'center' ? t.x - t.width / 2 : t.x
    assert.ok(x0 >= 0 && x0 + t.width <= l.W, `texto ${t.id} fuera: ${x0}..${x0 + t.width}`)
    assert.ok(t.y - t.size / 2 >= 0 && t.y + t.size / 2 <= l.H, `texto ${t.id} fuera en vertical`)
    assert.ok(t.x - (t.align === 'center' ? t.width / 2 : 0) >= l.marco.x + l.marco.w || t.id === 'nada', `texto ${t.id} encima de la foto`)
  }
  assert.ok(l.textos.some((t) => t.text === 'CINE RETRO DEL JARDÍN LAS FLORES'))
  assert.ok(l.textos.some((t) => t.text === 'FUNCIÓN Nº 16-11-003'))
  assert.ok(l.textos.some((t) => t.text === 'Colabora CumpleClick'))
  assert.equal(tituloCine(''), 'CINE RETRO')
})

test('layoutAfiche: un nombre muy largo se achica sin salirse ni cortarse', async () => {
  const { layoutAfiche } = await import('../../src/registro/afiche.js')
  const largo = 'María de los Ángeles Fernanda'
  const corto = layoutAfiche({ nombre: 'Ana', etiqueta: 'D-001' }).textos.find((t) => t.id === 'nombre')
  const t = layoutAfiche({ nombre: largo, etiqueta: 'D-001' }).textos.find((x) => x.id === 'nombre')
  assert.ok(t.size < corto.size)
  assert.equal(t.text, largo)
  assert.ok(t.width <= t.max)
})

test('la cabina reconoce la feria de cine por su nombre y el registro sigue igual', () => {
  const src = readFileSync(new URL('../../src/registro/Cabina.jsx', import.meta.url), 'utf8')
  assert.match(src, /client\.lista\('cine'\)/)
  assert.match(src, /client\.cine\(/)
  assert.match(src, /Cabina · Registro Civil del Jardín/)
  assert.doesNotMatch(src, /\x08/, 'sin caracteres de control pegados en el código')
  // En cine van solo niños: la sección de cine no ofrece carnet de funcionaria; la del registro sí.
  const cine = src.slice(src.indexOf("paso === 'fila' && esCine"), src.indexOf("paso === 'fila' && !esCine"))
  const registro = src.slice(src.indexOf("paso === 'fila' && !esCine"))
  assert.ok(cine.length > 0 && !cine.includes('abrirFuncionaria'), 'la cabina de cine no muestra el carnet de funcionaria')
  assert.ok(registro.includes('abrirFuncionaria'), 'el registro civil sigue con su carnet de funcionaria')

  // La cabina de cine se viste de cine y trae la película intro con un botón de cerrar que no queda tapado.
  assert.match(src, /esCine \? 'rc rc-cabina rc-cine'/)
  assert.match(cine, /Ver la película/)
  assert.match(src, /cine\/intro-que-es-el-cine\.mp4/)
  assert.match(src, /capa\.current\.requestFullscreen/, 'la pantalla completa es de la capa, no del video')
  assert.doesNotMatch(src, /video\.current\.requestFullscreen/)
  const css = readFileSync(new URL('../../src/registro/registro.css', import.meta.url), 'utf8')
  assert.match(css, /\.rc-cine\{/)
  assert.match(css, /\.rc-cine h1\{font-family:'Limelight'/)

  // El afiche se imprime solo, a hoja completa de 10 x 15, con su propia página; el carnet sigue de a dos.
  assert.match(src, /imprimirAfiche/)
  assert.match(src, /'rc-print rc-print-uno'/)
  assert.match(css, /@page afiche\{size:148mm 100mm;margin:0\}/)
  assert.match(css, /@page\{size:100mm 148mm;margin:0\}/)
})
