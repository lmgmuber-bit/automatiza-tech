import React, { useEffect, useRef, useState } from 'react'
import { NOMBRE_MAX, TRAMITES, mensajeError } from './api.js'
import { Icon, Estrella, TRAMITE_ICON } from './Icon.jsx'
import { useEstado, pitido } from './hooks.js'
import { crearVoz, moduloDe } from './voz.js'
import { crearLlamador } from './llamador.js'
import { FullscreenButton } from '../feria/fullscreen.jsx'

const VUELTA_S = 10
const PAUSA_VOZ_MS = 800 // lo que dura el aviso sonoro antes de la voz
const voz = crearVoz()

export default function Totem({ client, slug }) {
  const llamador = useRef(null)
  if (!llamador.current) llamador.current = crearLlamador({ base: import.meta.env.BASE_URL, slug, voz })
  useEffect(() => { llamador.current.precargar() }, [])
  const { data, error } = useEstado(() => client.estado())
  const [paso, setPaso] = useState('reposo') // reposo | tramite | nombre | numero
  const [tramite, setTramite] = useState('')
  const [nombre, setNombre] = useState('')
  const [turno, setTurno] = useState(null)
  const [enviando, setEnviando] = useState(false)
  const [fallo, setFallo] = useState('')
  const [segundos, setSegundos] = useState(VUELTA_S)
  const [lista, setLista] = useState(null) // null mientras carga; [] sin lista cerrada
  const [escribir, setEscribir] = useState(false)
  const [sonido, setSonido] = useState(false)
  const titulo = useRef(null)
  const pedidoLista = useRef(0)

  // Aviso sonoro y voz cuando cambia el número llamado.
  const llamando = data?.llamando || null
  const llamado = llamando?.etiqueta || ''
  const antes = useRef(null)
  useEffect(() => {
    const cambio = antes.current !== null && llamado && llamado !== antes.current
    antes.current = llamado
    if (!cambio) return undefined
    pitido()
    const turnoLlamado = llamando
    const t = setTimeout(() => llamador.current.llamar(turnoLlamado), PAUSA_VOZ_MS)
    return () => clearTimeout(t)
  }, [llamado]) // eslint-disable-line react-hooks/exhaustive-deps

  // El navegador exige un toque antes de sonar: este botón da la bienvenida y después sirve para repetir el llamado.
  function tocarSonido() {
    setSonido(true)
    if (llamando) llamador.current.llamar(llamando); else llamador.current.bienvenida()
  }

  // La bienvenida también se puede pedir a distancia: suena cuando cambia la marca que trae el sondeo (la primera lectura no suena).
  const marcaBienvenida = data?.bienvenida ?? null
  const bienvenidaVista = useRef(null)
  useEffect(() => {
    if (marcaBienvenida === null) return
    const cambio = bienvenidaVista.current !== null && marcaBienvenida !== bienvenidaVista.current
    bienvenidaVista.current = marcaBienvenida
    if (cambio && sonido) llamador.current.bienvenida()
  }, [marcaBienvenida]) // eslint-disable-line react-hooks/exhaustive-deps

  function repetirBienvenida() {
    setSonido(true)
    llamador.current.bienvenida()
  }

  useEffect(() => { titulo.current?.focus() }, [paso])

  // A los 10 s del número vuelve al reposo.
  useEffect(() => {
    if (paso !== 'numero') return undefined
    setSegundos(VUELTA_S)
    const t = setInterval(() => setSegundos((s) => s - 1), 1000)
    return () => clearInterval(t)
  }, [paso])
  useEffect(() => { if (paso === 'numero' && segundos <= 0) volver() }, [segundos, paso])

  function volver() { setPaso('reposo'); setTramite(''); setNombre(''); setTurno(null); setFallo(''); setLista(null); setEscribir(false) }

  async function cargarLista(codigo) {
    const pedido = ++pedidoLista.current
    setLista(null)
    let personas = []
    try { personas = (await client.lista(codigo)).personas || [] } catch { /* sin lista: queda escribir el nombre */ }
    if (pedido === pedidoLista.current) setLista(personas)
  }

  function elegirTramite(codigo) { setTramite(codigo); setEscribir(false); setPaso('nombre'); cargarLista(codigo) }

  async function sacar(persona) {
    const texto = persona ? persona.nombre : nombre.trim()
    if (enviando || !texto) return
    setEnviando(true); setFallo('')
    try {
      const r = await client.sacar(tramite, texto, persona?.id)
      setNombre(texto); setTurno(r); setPaso('numero')
    } catch (e) {
      setFallo(mensajeError(e))
      if (persona) cargarLista(tramite)
    } finally { setEnviando(false) }
  }

  const evento = data?.evento || {}
  const esperan = data?.en_espera ?? 0

  return <main className="rc rc-totem" data-paso={paso}>
    <header className="rc-top">
      <span className="rc-insignia"><Estrella className="rc-estrella" /></span>
      <strong>Registro Civil del Jardín</strong>
      <FullscreenButton className="rc-fs" />
    </header>

    {(error || fallo) && <div className="rc-aviso" role="alert"><Icon name="warning" />
      <span>{fallo || mensajeError(error)}</span>
      {fallo && <button type="button" className="rc-btn rc-btn-claro" onClick={() => setFallo('')}><Icon name="check" />Entendido</button>}
    </div>}

    {paso === 'reposo' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>Bienvenidos al Registro Civil del Jardín</h1>
      {evento.nombre && <p className="rc-evento">{evento.nombre}</p>}
      <div className="rc-llamando" aria-live="polite">
        <span className="rc-etiqueta-chica">Ahora llamamos al número</span>
        <strong className="rc-numero-enorme" aria-label={llamado ? `Número ${llamado}` : 'Todavía no llamamos a nadie'}>{llamado || '--'}</strong>
        {llamando?.nombre && <strong className="rc-llamado-nombre">{llamando.nombre}</strong>}
        {llamando && <span className="rc-modulo">Pasar al módulo {moduloDe(llamando.tramite)}</span>}
        {data && <span className="rc-esperan">{esperan === 1 ? 'Espera 1 persona' : `Esperan ${esperan} personas`}</span>}
      </div>
      <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" onClick={() => setPaso('tramite')} disabled={!data}><Icon name="ticket" />Sacar número</button>
      {voz.disponible && <button type="button" className="rc-btn rc-btn-claro" onClick={tocarSonido} disabled={sonido && !llamando}><Icon name="megaphone" />{sonido ? 'Repetir llamado' : 'Activar sonido'}</button>}
      {sonido && <button type="button" className="rc-btn rc-btn-claro" onClick={repetirBienvenida}><Icon name="speaker" />Repetir bienvenida</button>}
    </section>}

    {paso === 'tramite' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>¿Qué trámite quieres hacer?</h1>
      <div className="rc-tramites">
        {Object.values(TRAMITES).map((t) => <button key={t.codigo} type="button" className="rc-btn rc-btn-tramite" onClick={() => elegirTramite(t.codigo)}>
          <Icon name={TRAMITE_ICON[t.codigo]} /><span>{t.nombre}</span></button>)}
      </div>
      <button type="button" className="rc-btn rc-btn-claro" onClick={repetirBienvenida}><Icon name="speaker" />Repetir bienvenida</button>
      <button type="button" className="rc-btn rc-btn-claro" onClick={volver}><Icon name="back" />Volver</button>
    </section>}

    {paso === 'nombre' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>¿Cómo te llamas?</h1>
      {lista === null && <p className="rc-ayuda">Buscando la lista…</p>}
      {lista?.length > 0 && !escribir && <>
        <p className="rc-ayuda">Busca tu nombre con ayuda de un adulto.</p>
        <div className="rc-nombres">
          {lista.map((p) => <button key={p.id} type="button" className="rc-btn rc-btn-nombre" disabled={enviando} onClick={() => sacar(p)}><Icon name="ticket" /><span>{p.nombre}</span></button>)}
        </div>
        <button type="button" className="rc-btn rc-btn-claro" onClick={() => setEscribir(true)}><Icon name="next" />No estoy en la lista</button>
      </>}
      {lista !== null && (lista.length === 0 || escribir) && <>
        <p className="rc-ayuda">Escribe tu nombre con ayuda de un adulto.</p>
        <label className="rc-campo"><span className="rc-sr">Tu nombre</span>
          <input value={nombre} maxLength={NOMBRE_MAX} autoComplete="off" autoCapitalize="words" enterKeyHint="done"
            onChange={(e) => setNombre(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') sacar() }} />
        </label>
        <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={!nombre.trim() || enviando} onClick={() => sacar()}>
          <Icon name="ticket" />{enviando ? 'Sacando…' : 'Sacar mi número'}</button>
      </>}
      <button type="button" className="rc-btn rc-btn-claro" onClick={() => { setLista(null); setEscribir(false); setPaso('tramite') }}><Icon name="back" />Cambiar trámite</button>
    </section>}

    {paso === 'numero' && turno && <section className="rc-centro" aria-live="polite">
      <h1 ref={titulo} tabIndex={-1}>¡Listo, {nombre.trim()}!</h1>
      <span className="rc-etiqueta-chica">Tu número es</span>
      <strong className="rc-numero-enorme rc-numero-tuyo">{turno.etiqueta}</strong>
      <p className="rc-ayuda">{turno.delante === 0 ? 'Eres el siguiente.' : turno.delante === 1 ? 'Hay 1 persona antes que tú.' : `Hay ${turno.delante} personas antes que tú.`} Espera a que llamemos tu número.</p>
      <button type="button" className="rc-btn rc-btn-azul" onClick={volver}><Icon name="check" />Listo ({Math.max(segundos, 0)})</button>
    </section>}

    <footer className="rc-pie"><span>Juego de CumpleClick · no es un documento oficial</span></footer>
  </main>
}
