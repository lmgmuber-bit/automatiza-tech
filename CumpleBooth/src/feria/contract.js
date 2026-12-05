// Contrato público AT-CUMPLECLICK-020. Nunca se activa feria por parámetros de URL.
export function feriaFromResponse(data) {
  const feria = data?.feria
  return feria?.slug && ['infantil', 'adulto'].includes(feria.modo) ? feria : null
}

export function apiQuery(search) {
  const input = new URLSearchParams(search)
  const query = new URLSearchParams({ p: input.get('p') || '' })
  for (const key of ['tema', 'modo']) if (input.get(key)) query.set(key, input.get(key))
  return query.toString()
}

export function firstName(value) {
  const clean = String(value || '').replace(/[^\p{L}\p{M}\s'-]/gu, '').trim().split(/\s+/)[0] || ''
  return [...clean].slice(0, 20).join('')
}

export function returnUrl(candidate, slug, here = location.href) {
  const expected = new URL('feria.html', here)
  expected.search = new URLSearchParams({ f: slug }).toString()
  // Se devuelve siempre la forma canónica, sin parámetros adicionales ni origen externo.
  try {
    const url = new URL(candidate || expected.href, here)
    if (url.origin === expected.origin && url.pathname === expected.pathname && url.searchParams.get('f') === slug) return expected.href
  } catch { /* enlace inválido: selector de esta feria */ }
  return expected.href
}

export function kioskUrl(slug, theme, mode, selector) {
  const url = new URL('./', selector)
  url.search = new URLSearchParams({ p: slug, tema: theme, modo: mode, volver: selector }).toString()
  return url.href
}

export const enabledModes = (worlds) => ['infantil', 'adulto'].filter((mode) => Array.isArray(worlds?.[mode]) && worlds[mode].length)
export const initialPhotoStep = (characters) => characters?.length ? 'roulette' : 'camera'
// Con otra foto para elegir (Asómate o la foto de todos) se ofrece el menú; sin ellas, el recorrido de siempre (ruleta o
// cámara directa).
export const afterName = (characters, hayOtrasFotos) => hayOtrasFotos ? 'menu' : initialPhotoStep(characters)
export const filterFor = (filter) => filter === 'bn' ? 'grayscale(1) contrast(1.08)' : 'none'
export const footerLines = (feria, held) => [feria.recuerdo || feria.nombre || '', feria.organizador_ig || feria.organizador || '', held.etiqueta]
// Franja de recuerdo (26-09): la feria y su fecha arriba; abajo el organizador nombrado (sin su logo, pidió Luis) y el número.
export const souvenirLines = (feria, held) => ({
  titulo: [feria.nombre, feria.fecha_texto].filter(Boolean).join(' · '),
  organiza: feria.organizador ? `Organiza ${feria.organizador}${feria.organizador_ig ? ' · ' + feria.organizador_ig : ''}` : (feria.organizador_ig || ''),
  etiqueta: held?.etiqueta || '',
})

// Evento con un solo modo y un solo mundo (AT-CUMPLECLICK-031): elegir experiencia y mundo no decide nada, así que la
// portada entra directo al kiosco. Con dos modos o dos mundos, el selector de siempre.
// Un evento abierto con el enlace de su fiesta (`?p=<slug>` a secas, como el botón «Abrir» de la pestaña Fiestas) no trae
// mundo elegido: antes el servidor ponía el primero de la lista y el visitante no podía elegir (Luis, 5-dic). Va al selector.
export const faltaElegirMundo = (search) => !new URLSearchParams(search).get('tema')

export function entradaDirecta(mundos) {
  const modos = enabledModes(mundos)
  if (modos.length !== 1 || mundos[modos[0]].length !== 1) return null
  return { mode: modos[0], world: mundos[modos[0]][0] }
}

// Abandono a medio camino (031): 90 s sin tocar la pantalla y la tablet vuelve sola a «¿Cómo te llamas?» de la misma
// temática. No corre mientras se ven la intro o la despedida (terminan solas) ni en el QR y el diploma, que ya tienen
// su propia espera de 60 s. Las pruebas pueden acortarlo con `__ccFeriaAbandonoMs`, nunca por la URL y solo en un
// servidor local: en cumpleclick.com siempre son 90 s.
export const ABANDONO_MS = 90000
// En la cámara de la foto de todos no: ordenar a un grupo puede pasar los 90 s sin que nadie toque la pantalla.
export const abandonoVigila = (step) => !['welcome', 'despedida', 'qr', 'diploma', 'grupal-capturar'].includes(step)
const LOCAL = new Set(['localhost', '127.0.0.1', '[::1]', '::1'])
export function abandonoMs(override, host = '') {
  if (!LOCAL.has(String(host).toLowerCase())) return ABANDONO_MS
  const ms = Number(override)
  return Number.isFinite(ms) && ms >= 500 && ms <= ABANDONO_MS ? ms : ABANDONO_MS
}

// Tablet acostada (031): el kiosco es 9:16 y acostado queda en una columna angosta que corta títulos y botones.
// Solo se avisa en pantallas táctiles: en un computador una ventana ancha es lo normal.
export const pideGirar = (ancho, alto, tactil) => Boolean(tactil) && ancho > alto

export function armIdle(onIdle, milliseconds, clock = globalThis) {
  let timer
  const stop = () => clock.clearTimeout(timer)
  const touch = () => { stop(); timer = clock.setTimeout(onIdle, milliseconds) }
  touch()
  return { touch, stop }
}

async function post(url, body, fetcher) {
  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), 25000)
  try {
    const res = await fetcher(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal: controller.signal, cache: 'no-store' })
    const data = await res.json()
    if (!res.ok || !data.ok) throw new Error('No se pudo completar la solicitud. Inténtalo nuevamente.')
    return data
  } finally { clearTimeout(timer) }
}

export async function reservation(base, feria, theme, name, fetcher = fetch) {
  const data = await post(base + 'feria-api.php', { accion: 'numero', f: feria.slug, modo: feria.modo, tema: theme, nombre: firstName(name) }, fetcher)
  if (!Number.isSafeInteger(data.numero) || data.numero < 1 || !/^F-\d+$/.test(data.etiqueta || '') || !/^[a-f0-9]{32}$/.test(data.reserva || '')) throw new Error('No se recibió el número de la foto. Inténtalo nuevamente.')
  return data
}

export async function upload(base, slug, name, image, held, fetcher = fetch) {
  const data = await post(base + 'upload.php', { image, name: firstName(name) || 'foto', party: slug, feria_reserva: held.reserva }, fetcher)
  if (!/^https?:\/\//i.test(data.url || '')) throw new Error('No se recibió un enlace válido para la foto.')
  return data.url
}

const consentKey = (slug, theme) => `cc-feria-consent:${slug}:${theme}`
export function grantConsent(slug, theme) {
  try { sessionStorage.setItem(consentKey(slug, theme), String(Date.now())) } catch { /* se vuelve a pedir en cámara */ }
}
export function takeConsent(slug, theme) {
  try {
    const key = consentKey(slug, theme)
    const stamp = Number(sessionStorage.getItem(key))
    sessionStorage.removeItem(key)
    return stamp > 0 && Date.now() >= stamp && Date.now() - stamp < 120000
  } catch { return false }
}
