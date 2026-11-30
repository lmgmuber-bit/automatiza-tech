// Cliente del contrato public/registro-api.php (ticket AT-CUMPLECLICK-027).
// Sin dependencias del navegador: recibe el fetcher y el documento, así se prueba con node:test.

export const ENDPOINT = 'registro-api.php'
// Igual a CB_FERIA_NOMBRE_MAX de lib.ferias.php: un input más largo deja que el servidor corte el nombre sin avisar.
export const NOMBRE_MAX = 20

export const TRAMITES = {
  cedula: { codigo: 'cedula', nombre: 'Cédula de identidad de juego', letra: 'A' },
  nacimiento: { codigo: 'nacimiento', nombre: 'Partida de nacimiento', letra: 'B' },
  amistad: { codigo: 'amistad', nombre: 'Certificado de amistad', letra: 'C' },
}

// Solo la cabina: la credencial de las funcionarias no se ofrece en el tótem.
// El afiche de cine (Luis, 13-nov-2026) también es solo de la cabina: entra directo, sin número del tótem.
export const TODOS_LOS_TRAMITES = {
  ...TRAMITES,
  funcionaria: { codigo: 'funcionaria', nombre: 'Credencial de funcionaria', letra: 'F' },
  cine: { codigo: 'cine', nombre: 'Afiche de cine', letra: 'D' },
}
export const LLEVA_FOTO = (tramite) => tramite === 'cedula' || tramite === 'funcionaria' || tramite === 'cine'

export class ApiError extends Error {
  constructor(error, status = 0, retryAfter = 0) {
    super(error)
    this.name = 'ApiError'
    this.error = error
    this.status = status
    this.retryAfter = retryAfter
    this.red = status === 0
  }
}

/** Texto en español de Chile para un código de error del contrato. */
export function mensajeError(e) {
  const code = e?.error || ''
  if (e?.red) return 'Sin conexión. Revisa el internet e inténtalo otra vez.'
  const mapa = {
    no_disponible: 'Este registro no está disponible. Pide el enlace al equipo de CumpleClick.',
    estado_invalido: 'Ese turno ya cambió. Actualizamos la fila.',
    falta_autorizacion: 'Falta marcar que el apoderado autorizó la foto.',
    ya_tiene_numero: 'Ese nombre ya tiene número para este trámite.',
    persona_invalida: 'Ese nombre ya no está en la lista. Elige otro.',
    rate_limited: 'Demasiados intentos seguidos. Espera unos segundos.',
  }
  if (mapa[code]) return mapa[code]
  if (e?.status === 429) return mapa.rate_limited
  if (e?.status === 404) return mapa.no_disponible
  if (e?.status === 409) return mapa.estado_invalido
  if (e?.status === 422) return 'Revisa los datos e inténtalo otra vez.'
  return 'Algo no salió bien. Inténtalo otra vez.'
}

/** Clave del fragmento de la URL: `#k=<clave>`. */
export function leerClave(hash) { return (new URLSearchParams(String(hash || '').replace(/^#/, '')).get('k') || '').trim() }

export const KEY_HEADER = 'X-Registro-Key'

/**
 * f = slug de la feria (va en la URL). k = clave: SOLO en la cabecera X-Registro-Key, nunca en URL ni cuerpo.
 * El servidor decide el rol (tótem o cabina) por la clave.
 */
export function createClient({ base = './', f, k, fetcher = (...a) => globalThis.fetch(...a) } = {}) {
  const url = (extra = {}) => base + ENDPOINT + '?' + new URLSearchParams({ f, ...extra }).toString()

  async function call(init, extra) {
    let res
    try {
      res = await fetcher(url(extra), { cache: 'no-store', ...init, headers: { ...(init?.headers || {}), [KEY_HEADER]: k } })
    } catch {
      throw new ApiError('red', 0)
    }
    let data = null
    try { data = await res.json() } catch { /* cuerpo no JSON */ }
    if (!res.ok || !data || data.ok !== true) {
      const retry = Number(data?.retry_after ?? res.headers?.get?.('Retry-After') ?? 0) || 0
      throw new ApiError(String(data?.error || 'error'), res.status || 500, retry)
    }
    return data
  }

  const post = (accion, datos = {}) => call({
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ f, accion, ...datos }),
  })

  return {
    key: k,
    estado: () => call({ method: 'GET' }),
    /** Los nombres disponibles de la lista cerrada. El servidor decide cuál según la clave. */
    lista: (tramite) => call({ method: 'GET' }, { lista: tramite }),
    /** Con `persona`, el nombre sale de la lista: el servidor no acepta otro texto en su lugar. */
    sacar: (tramite, nombre, persona) => post('sacar', persona ? { tramite, persona } : { tramite, nombre }),
    funcionaria: (nombre, persona) => post('funcionaria', persona ? { persona } : { nombre }),
    /** Afiche de cine: un niño de la lista (o un nombre escrito) entra directo a atención desde la cabina. */
    cine: (nombre, persona) => post('cine', persona ? { persona } : { nombre }),
    llamar: () => post('llamar'),
    /** Pide que el tótem repita la bienvenida. Solo la cabina. */
    bienvenida: () => post('bienvenida'),
    /** Devuelve {ok, nombre}: el nombre ya limpio y guardado, que es el que va en el carnet. */
    validar: (turno, nombre, autoriza) => post('validar', { turno, nombre, autoriza: autoriza === true }),
    ausente: (turno) => post('ausente', { turno }),
    emitir: (turno, foto) => post('emitir', { turno, foto }),
  }
}

/** Token de ver.php?t=... a partir de la url que devuelve upload.php. */
export function tokenDeUrl(url) {
  try { return new URL(url, 'https://x.invalid/').searchParams.get('t') || '' } catch { return '' }
}

/** Sube la foto con upload.php (sin feria_reserva). Devuelve el token. */
export async function subirFoto({ base = './', image, name, party, key, turno, fetcher = (...a) => globalThis.fetch(...a) }) {
  let res
  try {
    res = await fetcher(base + 'upload.php', {
      method: 'POST', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', [KEY_HEADER]: key },
      body: JSON.stringify({ image, name, party, registro_turno: turno }),
    })
  } catch { throw new ApiError('red', 0) }
  let data = null
  try { data = await res.json() } catch { /* idem */ }
  if (!res.ok || !data?.ok) throw new ApiError(String(data?.error || 'error'), res.status || 500)
  const token = tokenDeUrl(data.url)
  if (!token) throw new ApiError('sin_token', 500)
  return token
}

/**
 * Sondeo cada `ms` ms; en pausa con la pestaña oculta y retoma (con una consulta inmediata) al volver.
 * Nunca solapa dos consultas. Devuelve { stop, refresh }.
 */
export function createPoller({ fetchEstado, onData, onError = () => {}, ms = 2000, doc = globalThis.document, setT = setTimeout, clearT = clearTimeout }) {
  let timer = null
  let activo = true
  let enVuelo = false
  const oculta = () => Boolean(doc?.hidden)

  async function tick() {
    timer = null
    if (!activo) return
    if (oculta()) return // visibilitychange lo retoma
    if (!enVuelo) {
      enVuelo = true
      try { onData(await fetchEstado()) } catch (e) { onError(e) } finally { enVuelo = false }
    }
    if (activo && !oculta()) timer = setT(tick, ms)
  }
  const alVolver = () => {
    if (!activo || oculta()) return
    if (timer) clearT(timer)
    timer = null
    tick()
  }
  doc?.addEventListener?.('visibilitychange', alVolver)
  tick()
  return {
    refresh: alVolver,
    stop() {
      activo = false
      if (timer) clearT(timer)
      timer = null
      doc?.removeEventListener?.('visibilitychange', alVolver)
    },
  }
}
