import React, { useEffect, useState } from 'react'
import { Icon } from '../registro/Icon.jsx'
import { pideGirar } from './contract.js'

// «Gira la tablet» (AT-CUMPLECLICK-031, decisión de Luis): el mismo mecanismo que el aviso de tablet acostada de la
// foto grupal (AvisoAcostar en App.jsx: mirar resize y orientationchange, avisar sin bloquear), al revés. No bloquea:
// con el giro trabado, que es lo normal en un kiosco, bloquear dejaría la cabina inservible en pleno evento.
const tactil = () => typeof window !== 'undefined' && ((navigator.maxTouchPoints || 0) > 0 || Boolean(window.matchMedia?.('(pointer: coarse)').matches))

export function AvisoGirar() {
  const [mostrar, setMostrar] = useState(() => typeof window !== 'undefined' && pideGirar(innerWidth, innerHeight, tactil()))
  useEffect(() => {
    const mirar = () => setMostrar(pideGirar(innerWidth, innerHeight, tactil()))
    window.addEventListener('resize', mirar)
    window.addEventListener('orientationchange', mirar)
    mirar()
    return () => { window.removeEventListener('resize', mirar); window.removeEventListener('orientationchange', mirar) }
  }, [])
  if (!mostrar) return null
  return <p className="feria-girar" role="status"><Icon name="rotate" size="1.4em" /><span><strong>Gira la tablet</strong> y déjala de pie para verlo todo</span></p>
}
