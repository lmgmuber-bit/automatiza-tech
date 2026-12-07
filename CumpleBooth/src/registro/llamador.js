// Llamado del tótem: las partes fijas son grabaciones de Matilda. El nombre puede venir pregrabado con Matilda
// (voz-registro/n-<slug>-<huella>.mp3, huella = 16 primeros hex del SHA-256 del nombre en NFC sin espacios a los lados);
// se pide en paralelo al empezar el llamado y se espera como máximo ESPERA_NOMBRE_MS. Si no hay archivo (404, red, sin
// crypto.subtle o demora) el llamado sigue sin decir el nombre: la pantalla lo muestra. No se mezcla con la voz de la tablet,
// porque el cambio de voz se nota (Luis, 10-nov-2026). El audio del nombre trae además «pasar al módulo …» en la misma frase
// (dicho solo, el nombre sonaba gringo): si suena, no se toca la pieza del módulo.
// Las grabaciones fijas se bajan una vez al abrir y quedan en memoria.
import { fraseLlamado, moduloDe } from './voz.js'

export const CARPETA = 'voz-registro/'
// Las letras se regrabaron en español (10-nov): nombre de archivo nuevo porque el CDN entrega 30 días el audio anterior con el nombre viejo.
const archivoFijo = (n) => n.replace(/^letra-/, 'letra2-')
const FIJAS = ['atencion', 'numero', 'letra-a', 'letra-b', 'letra-c', 'letra-f', 'd0', 'd1', 'd2', 'd3', 'd4', 'd5', 'd6', 'd7', 'd8', 'd9', 'modulo-1', 'modulo-2', 'bienvenida']
const ESPERA_PIEZA_MS = 6000
export const ESPERA_NOMBRE_MS = 1500

/** Nombre canónico para la huella: NFC y sin espacios a los lados. */
export const normalizarNombre = (n) => String(n ?? '').normalize('NFC').trim()

/** 16 primeros hex del SHA-256 del nombre normalizado; null si no hay crypto.subtle o el nombre está vacío. */
export async function huellaNombre(nombre, subtle = globalThis.crypto?.subtle) {
  const n = normalizarNombre(nombre)
  if (!n || !subtle?.digest) return null
  try {
    const d = new Uint8Array(await subtle.digest('SHA-256', new TextEncoder().encode(n)))
    return [...d.slice(0, 8)].map((b) => b.toString(16).padStart(2, '0')).join('')
  } catch { return null }
}

/** "A-001" → ['atencion','numero','letra-a','d0','d0','d1',{nombre},'modulo-1']. null si la etiqueta no calza. */
export function partesDeLlamado({ etiqueta, nombre, tramite }) {
  const m = /^([ABCF])-(\d{1,4})$/.exec(String(etiqueta || '').trim())
  if (!m) return null
  const quien = String(nombre || '').trim()
  return ['atencion', 'numero', `letra-${m[1].toLowerCase()}`, ...[...m[2]].map((d) => `d${d}`),
    ...(quien ? [{ nombre: quien }] : []), `modulo-${moduloDe(tramite)}`]
}

export function crearLlamador({ base = './', slug = '', voz, Elemento = globalThis.Audio, fetcher = (...a) => globalThis.fetch(...a), url = globalThis.URL, setT = setTimeout, clearT = clearTimeout, subtle = globalThis.crypto?.subtle, esperaNombreMs = ESPERA_NOMBRE_MS }) {
  const piezas = new Map()
  let el = null
  let corrida = 0

  async function bajar(nombre, clave = nombre) {
    try {
      const r = await fetcher(base + CARPETA + nombre + '.mp3')
      if (!r.ok) return false
      piezas.set(clave, url.createObjectURL(await r.blob()))
      return true
    } catch { return false }
  }

  // Nombre pregrabado: devuelve la dirección del audio o null. Nunca lanza. Con caché por nombre; solo se recuerdan los aciertos.
  const enVuelo = new Map()
  function nombrePregrabado(nombre) {
    const n = normalizarNombre(nombre)
    if (!slug || !n) return Promise.resolve(null)
    if (piezas.has('n:' + n)) return Promise.resolve(piezas.get('n:' + n))
    if (enVuelo.has(n)) return enVuelo.get(n)
    const p = (async () => {
      try {
        const h = await huellaNombre(n, subtle)
        if (!h) return null
        return (await bajar(`n-${slug}-${h}`, 'n:' + n)) ? piezas.get('n:' + n) : null
      } catch { return null }
    })().finally(() => enVuelo.delete(n))
    enVuelo.set(n, p)
    return p
  }

  async function decirNombre(pre) {
    let t = null
    const src = await Promise.race([pre, new Promise((r) => { t = setT(() => r(null), esperaNombreMs) })])
    clearT(t)
    if (src) { try { await tocar(src); return true } catch { /* sigue el llamado sin el nombre */ } }
    return false
  }

  // Una sola etiqueta <audio>: el toque de «Activar sonido» la deja autorizada para los llamados siguientes.
  const elemento = () => { if (!el && Elemento) el = new Elemento(); return el }

  function tocar(src) {
    return new Promise((listo, falla) => {
      const a = elemento()
      if (!a || !src) { falla(new Error('sin audio')); return }
      let t = null
      const fin = (f) => () => { clearT(t); a.onended = null; a.onerror = null; f() }
      a.onended = fin(listo)
      a.onerror = fin(() => falla(new Error('audio')))
      t = setT(fin(() => falla(new Error('tiempo'))), ESPERA_PIEZA_MS)
      a.src = src
      const p = a.play()
      p?.catch?.(fin(() => falla(new Error('bloqueado'))))
    })
  }

  return {
    /** Baja las grabaciones. La bienvenida con el nombre del jardín existe solo en la feria que la tenga. */
    async precargar() {
      await Promise.all(FIJAS.map((n) => bajar(archivoFijo(n), n)))
      if (slug) await bajar(`bienvenida-${slug}`, 'bienvenida-evento')
    },
    /** Dice el llamado; si falta una grabación o el audio falla, lo dice entero la voz de la tablet. */
    async llamar(turno) {
      const yo = ++corrida
      const partes = partesDeLlamado(turno)
      const completas = partes?.every((p) => typeof p !== 'string' || piezas.has(p))
      if (!completas) { voz.anunciar(fraseLlamado(turno)); return 'voz' }
      const quien = partes.find((p) => typeof p !== 'string')
      const pre = quien ? nombrePregrabado(quien.nombre) : null
      try {
        let conModulo = false
        for (const p of partes) {
          if (yo !== corrida) return 'cortado'
          if (typeof p !== 'string') conModulo = await decirNombre(pre)
          else if (!(conModulo && p.startsWith('modulo-'))) await tocar(piezas.get(p))
        }
        return 'grabado'
      } catch {
        if (yo === corrida) voz.anunciar(fraseLlamado(turno))
        return 'voz'
      }
    },
    async bienvenida() {
      corrida++
      const src = piezas.get('bienvenida-evento') || piezas.get('bienvenida')
      try { await tocar(src); return true } catch { voz.anunciar('Sonido activado.'); return false }
    },
  }
}
