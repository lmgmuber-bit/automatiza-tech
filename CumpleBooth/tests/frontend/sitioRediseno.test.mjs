import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync, existsSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { execFileSync } from 'node:child_process'

/* Rediseño de cumpleclick.com (30-nov-2026, AT-CUMPLECLICK-030): portada y página de eventos.
 *
 * Se mide el HTML que sale (render con PHP), no el fuente: lo que importa es lo que recibe la visita. Cada prueba
 * cuida un defecto que no rompe nada visible: un ícono que no existe en el sprite (queda un hueco), un precio de los
 * datos estructurados distinto del publicado, un tipo de evento que el servidor rechaza, un emoji que vuelve. */

const RAIZ = new URL('../../sitio/', import.meta.url)
const CUMPLE = fileURLToPath(new URL('../../', import.meta.url))
const PHP = process.env.CC_PHP || 'C:/wamp64/bin/php/php8.2.29/php.exe'

function render(rel) {
  try {
    return execFileSync(PHP, [fileURLToPath(new URL(rel, RAIZ))], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 })
  } catch {
    return null
  }
}
function php(codigo) {
  return execFileSync(PHP, ['-r', codigo], { cwd: CUMPLE, encoding: 'utf8' })
}

const PAGINAS = { portada: render('index.php'), eventos: render('eventos/index.php') }
const SIN_PHP = PAGINAS.portada === null || PAGINAS.eventos === null
const SPRITE = readFileSync(new URL('inc/iconos.svg', RAIZ), 'utf8')

const jsonld = (html) => {
  const bloques = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map((m) => JSON.parse(m[1]))
  return bloques.flatMap((b) => b['@graph'] ?? [b])
}
const sinEtiquetas = (html) => html
  .replace(/<script[\s\S]*?<\/script>/g, '')
  .replace(/<svg[\s\S]*?<\/svg>/g, '')
  .replace(/<[^>]+>/g, ' ')

for (const [nombre, html] of Object.entries(PAGINAS)) {
  test(`${nombre}: renderiza sin avisos de PHP`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    assert.doesNotMatch(html, /(Warning|Notice|Deprecated|Fatal error):/, 'PHP dejó un aviso en la página')
    assert.match(html, /<\/html>\s*$/, 'la página no terminó de armarse')
  })

  test(`${nombre}: un solo número de WhatsApp, el de marca.json`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    const marca = JSON.parse(readFileSync(new URL('../public/data/marca.json', RAIZ), 'utf8'))
    const esperado = String(marca.whatsapp).replace(/\D/g, '')
    const enlaces = [...html.matchAll(/wa\.me\/(\d+)/g)].map((m) => m[1])
    assert.ok(enlaces.length >= 4, `pocos enlaces de WhatsApp: ${enlaces.length}`)
    assert.deepEqual([...new Set(enlaces)], [esperado])
  })

  test(`${nombre}: cada ícono usado existe en el sprite`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    const usados = new Set([...html.matchAll(/<use href="#(i-[a-z0-9-]+)"/g)].map((m) => m[1]))
    assert.ok(usados.size >= 20, `se esperaban muchos íconos, hay ${usados.size}`)
    for (const id of usados) {
      assert.ok(SPRITE.includes(`<symbol id="${id}"`), `el ícono ${id} no está en inc/iconos.svg (correr scripts/sitio-iconos.py)`)
    }
    // Decorativos siempre: el texto o el aria-label dice qué hace el botón.
    const svgs = [...html.matchAll(/<svg class="ico[^"]*"([^>]*)>/g)]
    for (const [, attrs] of svgs) assert.match(attrs, /aria-hidden="true"/, 'un ícono sin aria-hidden')
  })

  test(`${nombre}: menú, títulos y botones llevan ícono`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    const piezas = [
      ...html.matchAll(/<a class="nav__enlace"[\s\S]*?<\/a>/g),
      ...html.matchAll(/<h2 class="titulo">[\s\S]*?<\/h2>/g),
      ...html.matchAll(/<a class="btn[\s\S]*?<\/a>/g),
      ...html.matchAll(/<button[\s\S]*?<\/button>/g),
    ].map((m) => m[0])
    assert.ok(piezas.length >= 10)
    for (const pieza of piezas) assert.match(pieza, /<svg class="ico/, `sin ícono: ${pieza.slice(0, 90)}`)
    // Un botón que solo tiene ícono necesita nombre para el lector de pantalla.
    for (const b of html.matchAll(/<button[^>]*>([\s\S]*?)<\/button>/g)) {
      const texto = b[1].replace(/<svg[\s\S]*?<\/svg>/g, '').replace(/<[^>]+>/g, '').trim()
      if (texto === '') assert.match(b[0], /aria-label="[^"]+"/, `botón sin texto ni aria-label: ${b[0].slice(0, 90)}`)
    }
  })

  test(`${nombre}: sin emojis en el texto (la regla es íconos de una sola familia)`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    // ©, ® y ™ cuentan como pictográficos para Unicode, pero son texto legal, no emojis.
    const emojis = (sinEtiquetas(html).match(/\p{Extended_Pictographic}/gu) ?? []).filter((c) => !'©®™'.includes(c))
    assert.deepEqual(emojis, [])
  })

  test(`${nombre}: canonical, datos estructurados válidos y sin noindex fuera de la vista previa`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    assert.equal((html.match(/<link rel="canonical"/g) ?? []).length, 1, 'debe haber exactamente un canonical')
    assert.equal((html.match(/<title>/g) ?? []).length, 1)
    assert.doesNotMatch(html, /name="robots" content="noindex/, 'la página quedó con noindex')
    const tipos = jsonld(html).map((n) => n['@type'])
    assert.ok(tipos.includes('Organization') && tipos.includes('FAQPage') && tipos.includes('Service'), tipos.join(','))
    // Las preguntas del JSON-LD son las mismas que se ven: Google pide que coincidan.
    const faq = jsonld(html).find((n) => n['@type'] === 'FAQPage')
    const visibles = [...html.matchAll(/<summary>([^<]+)</g)].map((m) => m[1].replace(/&iquest;/g, '¿'))
    assert.deepEqual(faq.mainEntity.map((q) => q.name), visibles.filter((v) => faq.mainEntity.some((q) => q.name === v)))
    assert.equal(faq.mainEntity.length, visibles.length, 'hay preguntas visibles que no están en el JSON-LD o al revés')
  })

  test(`${nombre}: el formulario ofrece solo tipos de evento que el servidor acepta`, (t) => {
    if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
    const select = html.match(/<select id="f-tipo-[^"]+" name="tipo"[^>]*>([\s\S]*?)<\/select>/)
    assert.ok(select, 'falta el select de tipo de evento')
    const tipos = [...select[1].matchAll(/<option>([^<]+)<\/option>/g)].map((m) => m[1])
    assert.ok(tipos.length >= 3)
    const b64 = Buffer.from(JSON.stringify(tipos)).toString('base64')
    const aceptados = JSON.parse(php(`require "public/lib.leads.php"; $t = json_decode(base64_decode("${b64}"), true); echo json_encode(array_map(function ($x) { return cb_validate_lead_input(["nombre" => "Ana Perez", "telefono" => "912345678", "pais_telefono" => "cl", "tipo" => $x, "consentimiento" => true])["ok"]; }, $t));`))
    assert.deepEqual(aceptados, tipos.map(() => true), `algún tipo del formulario lo rechaza el servidor: ${tipos.join(' | ')}`)
    assert.match(html, /data-whatsapp="\d+"/, 'el formulario perdió data-whatsapp')
  })
}

test('portada: los precios de los datos estructurados son los publicados (planes.json)', (t) => {
  if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
  const planes = JSON.parse(php('require "public/lib.planes.php"; echo json_encode(array_map(fn($p) => [$p["nombre"], (string) (int) $p["precio"]], cb_planes()["planes"]));'))
  const servicio = jsonld(PAGINAS.portada).find((n) => n['@type'] === 'Service')
  assert.deepEqual(servicio.offers.map((o) => [o.name, o.price]), planes)
  for (const [, precio] of planes) {
    const legible = '$' + Number(precio).toLocaleString('es-CL')
    assert.ok(PAGINAS.portada.includes(legible), `el precio ${legible} no se ve en la portada`)
  }
})

test('eventos: el menú vuelve a secciones que existen en la portada', (t) => {
  if (SIN_PHP) return t.skip('no se pudo ejecutar PHP en esta máquina')
  const destinos = [...PAGINAS.eventos.matchAll(/<a class="nav__enlace" href="\.\.\/#([^"]+)"/g)].map((m) => m[1])
  assert.ok(destinos.length >= 4)
  for (const id of destinos) assert.match(PAGINAS.portada, new RegExp(`id="${id}"`), `#${id} no existe en la portada`)
  assert.match(PAGINAS.eventos, /aria-current="page"[^>]*>[\s\S]{0,200}Eventos|Eventos<\/span>/, 'el menú no marca la página actual')
})

test('robots.txt y sitemap.xml: búsqueda con IA sí, entrenamiento no, y las dos páginas listadas', () => {
  const robots = readFileSync(new URL('robots.txt', RAIZ), 'utf8')
  assert.match(robots, /^Sitemap: https:\/\/cumpleclick\.com\/sitemap\.xml$/m)
  for (const bot of ['GPTBot', 'ClaudeBot', 'Google-Extended']) {
    const grupo = robots.split(/\n\s*\n/).find((g) => g.includes(`User-agent: ${bot}`))
    assert.ok(grupo && /Disallow: \/\s*$/m.test(grupo), `${bot} debe llevar Disallow: /`)
  }
  for (const bot of ['OAI-SearchBot', 'Claude-SearchBot']) {
    const grupo = robots.split(/\n\s*\n/).find((g) => g.includes(`User-agent: ${bot}`))
    assert.ok(grupo && /Allow: \/\s*$/m.test(grupo), `${bot} debe poder entrar`)
  }
  // /app/ no se bloquea: cortaría la vista previa de las invitaciones que se comparten por WhatsApp.
  assert.doesNotMatch(robots, /Disallow: \/app\//)
  const sitemap = readFileSync(new URL('sitemap.xml', RAIZ), 'utf8')
  for (const url of ['https://cumpleclick.com/', 'https://cumpleclick.com/eventos/']) {
    assert.ok(sitemap.includes(`<loc>${url}</loc>`), `falta ${url} en el sitemap`)
  }
})

test('inc/ no se sirve: tiene su propio .htaccess que lo niega todo', () => {
  assert.ok(existsSync(new URL('inc/.htaccess', RAIZ)), 'falta sitio/inc/.htaccess')
  assert.match(readFileSync(new URL('inc/.htaccess', RAIZ), 'utf8'), /Require all denied/)
})
