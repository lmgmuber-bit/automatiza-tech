import React, { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { createClient, leerClave } from './api.js'
import Totem from './Totem.jsx'
import Cabina from './Cabina.jsx'
import { useWakeLock } from './hooks.js'
import { Icon } from './Icon.jsx'
import './registro.css'
// Letra de marquesina del afiche de cine (OFL, alojada con el sitio).
import '@fontsource/limelight/latin-400.css'

const BASE = import.meta.env.BASE_URL
const SLUG = /^[a-z0-9][a-z0-9-]{0,63}$/i

function Aviso({ texto }) {
  return <main className="rc rc-vacio"><div className="rc-aviso rc-aviso-grande" role="alert"><Icon name="warning" /><span>{texto}</span></div></main>
}

function App() {
  useWakeLock()
  const q = new URLSearchParams(location.search)
  const f = (q.get('f') || '').trim()
  // La clave viaja en el fragmento (#k=...): no llega al servidor en la URL ni queda en sus registros.
  const k = leerClave(location.hash)
  const p = (q.get('p') || '').trim()
  if (!f || !SLUG.test(f) || !k) return <Aviso texto="Falta el enlace completo del registro. Pídeselo al equipo de CumpleClick." />
  if (p !== 'totem' && p !== 'cabina') return <Aviso texto="Este enlace no indica si es el tótem o la cabina. Pídeselo de nuevo al equipo de CumpleClick." />
  const client = createClient({ base: BASE, f, k })
  return p === 'totem' ? <Totem client={client} slug={f} /> : <Cabina client={client} slug={f} />
}

createRoot(document.getElementById('root')).render(<StrictMode><App /></StrictMode>)
