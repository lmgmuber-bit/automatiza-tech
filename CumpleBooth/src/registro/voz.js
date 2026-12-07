// Voz del tótem: dice el número y el nombre con la voz de la propia tablet (speechSynthesis).
// La página no manda el texto a ningún servidor. Lo que haga el motor de voz del sistema depende de la tablet: se descartan
// las voces que el navegador declara remotas, y en Android esa marca no informa (Vigía, 9-nov-2026).

const DIGITOS = ['cero', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve']

/** Los niños atienden en el módulo 1; las funcionarias tienen el suyo. */
export const moduloDe = (tramite) => (tramite === 'funcionaria' ? 2 : 1)

/**
 * "A-001" → "Atención. Número A, cero, cero, uno. Sofía. Pasar al módulo uno."
 * Los dígitos van uno a uno: si no, la voz lee "A menos uno".
 */
export function fraseLlamado({ etiqueta, nombre, tramite }) {
  const [letra = '', numero = ''] = String(etiqueta || '').split('-')
  const digitos = [...numero].map((d) => DIGITOS[Number(d)] ?? d).join(', ')
  const quien = String(nombre || '').trim()
  return `Atención. Número ${letra}, ${digitos}.${quien ? ` ${quien}.` : ''} Pasar al módulo ${moduloDe(tramite) === 1 ? 'uno' : 'dos'}.`
}

/** La voz más cercana a Chile que tenga la tablet; algunos Android escriben el idioma como es_CL. */
export function elegirVoz(voces = []) {
  const idioma = (v) => String(v?.lang || '').replace('_', '-').toLowerCase()
  const locales = voces.filter((v) => v?.localService !== false)
  for (const buscado of ['es-cl', 'es-419', 'es-mx', 'es-us', 'es-ar']) {
    const v = locales.find((x) => idioma(x) === buscado)
    if (v) return v
  }
  return locales.find((x) => idioma(x).startsWith('es')) || null
}

export function crearVoz({ synth = globalThis.speechSynthesis, Utter = globalThis.SpeechSynthesisUtterance, setT = setTimeout, clearT = clearTimeout } = {}) {
  const disponible = Boolean(synth && Utter)
  return {
    disponible,
    /** Dice un texto y avisa al terminar. Nunca se queda colgada: si el motor no responde, sigue a los 5 s. */
    hablar(texto) {
      return new Promise((listo) => {
        if (!disponible || !texto) { listo(false); return }
        let t = null
        const fin = (ok) => { clearT(t); listo(ok) }
        try {
          const u = new Utter(texto)
          const voz = elegirVoz(synth.getVoices?.() || [])
          u.lang = voz?.lang?.replace('_', '-') || 'es-CL'
          if (voz) u.voice = voz
          u.rate = 0.9
          u.onend = () => fin(true)
          u.onerror = () => fin(false)
          t = setT(() => fin(false), 5000)
          synth.speak(u)
        } catch { fin(false) }
      })
    },
    /** Corta lo que esté diciendo y anuncia. Sin voz en el dispositivo no hace nada: la pantalla igual muestra el número. */
    anunciar(texto) {
      if (!disponible || !texto) return false
      try {
        const u = new Utter(texto)
        const voz = elegirVoz(synth.getVoices?.() || [])
        u.lang = voz?.lang?.replace('_', '-') || 'es-CL'
        if (voz) u.voice = voz
        u.rate = 0.9
        u.volume = 1
        synth.cancel()
        synth.speak(u)
        return true
      } catch { return false }
    },
  }
}
