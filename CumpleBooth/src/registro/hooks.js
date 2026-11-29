import { useEffect, useRef, useState } from 'react'
import { createPoller } from './api.js'

/** Sondea el estado cada 2 s (en pausa con la pestaña oculta). Devuelve {data, error, refresh}. */
export function useEstado(fetchEstado) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const ref = useRef(null)
  const fn = useRef(fetchEstado)
  fn.current = fetchEstado
  useEffect(() => {
    const p = createPoller({
      fetchEstado: () => fn.current(),
      onData: (d) => { setData(d); setError(null) },
      onError: (e) => setError(e),
    })
    ref.current = p
    return () => p.stop()
  }, [])
  return { data, error, refresh: () => ref.current?.refresh() }
}

/** Mantiene la pantalla encendida si el navegador lo permite. */
export function useWakeLock() {
  useEffect(() => {
    let lock = null
    let vivo = true
    const pedir = async () => {
      try { if (vivo && navigator.wakeLock && !document.hidden) lock = await navigator.wakeLock.request('screen') } catch { /* no es obligatorio */ }
    }
    pedir()
    document.addEventListener('visibilitychange', pedir)
    return () => { vivo = false; document.removeEventListener('visibilitychange', pedir); try { lock?.release() } catch { /* idem */ } }
  }, [])
}

/** Aviso sonoro corto; solo suena si el navegador ya tuvo un toque del usuario. */
export function pitido() {
  try {
    const Ctx = window.AudioContext || window.webkitAudioContext
    if (!Ctx) return
    const ctx = new Ctx()
    const t = ctx.currentTime
    ;[880, 1175].forEach((f, i) => {
      const o = ctx.createOscillator(); const g = ctx.createGain()
      o.type = 'sine'; o.frequency.value = f
      g.gain.setValueAtTime(0.0001, t + i * 0.22)
      g.gain.exponentialRampToValueAtTime(0.25, t + i * 0.22 + 0.03)
      g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.22 + 0.4)
      o.connect(g).connect(ctx.destination); o.start(t + i * 0.22); o.stop(t + i * 0.22 + 0.45)
    })
    setTimeout(() => ctx.close?.(), 1200)
  } catch { /* sin audio, la pantalla igual muestra el número */ }
}
