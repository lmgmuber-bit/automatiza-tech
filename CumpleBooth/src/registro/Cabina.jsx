import React, { useEffect, useRef, useState } from 'react'
import { LLEVA_FOTO, NOMBRE_MAX, TODOS_LOS_TRAMITES, mensajeError, subirFoto } from './api.js'
import { Icon, Estrella, TRAMITE_ICON } from './Icon.jsx'
import { useEstado } from './hooks.js'
import { FullscreenButton } from '../feria/fullscreen.jsx'
import Camera from '../feria/Camera.jsx'
import { ensureCanvasFonts } from '../fonts.js'
import { componer, descargar } from './carnet.js'
import '../feria/feria.css'

const BASE = import.meta.env.BASE_URL

export default function Cabina({ client, slug }) {
  const { data, error, refresh } = useEstado(() => client.estado())
  const [paso, setPaso] = useState('fila') // fila | validar | camara | revisar | carnet
  const [turno, setTurno] = useState(null) // { turno, etiqueta, tramite, nombre }
  const [nombre, setNombre] = useState('')
  const [autoriza, setAutoriza] = useState(false)
  const [foto, setFoto] = useState('')
  const [carnet, setCarnet] = useState('')
  const [subida, setSubida] = useState('idle') // idle | subiendo | ok | error
  const [fallo, setFallo] = useState('')
  const [ocupado, setOcupado] = useState(false)
  const [nombreFuncionaria, setNombreFuncionaria] = useState('')
  const [tias, setTias] = useState([])
  const guardado = useRef('')
  const pend = useRef(null) // conserva carnet y foto en memoria para reintentar
  const evento = data?.evento || {}
  // Feria de cine retro (Luis, 13-nov-2026): la misma cabina, sin tótem; cada niño sale con su afiche. Se reconoce por el nombre de la feria.
  const esCine = /(^|\s)cine(\s|$)/i.test(String(evento.nombre || ''))
  const [ninos, setNinos] = useState([])
  const [nombreCine, setNombreCine] = useState('')
  const titulo = useRef(null)
  useEffect(() => { titulo.current?.focus() }, [paso])
  useEffect(() => { if (esCine) document.title = 'Cine Retro · CumpleClick' }, [esCine])
  // La película «¿Qué es el cine?» (intro para los niños), a pantalla completa desde la misma cabina (Luis, 14-nov-2026).
  const [pelicula, setPelicula] = useState(false)
  const [falloPelicula, setFalloPelicula] = useState(false)
  const video = useRef(null)
  const capa = useRef(null)
  useEffect(() => {
    if (!pelicula || !video.current) return
    video.current.play().catch(() => { /* sin autoplay con sonido: el control de reproducir queda a mano */ })
    // Pantalla completa para la capa entera y no solo el video: así el botón de cerrar sigue a la vista.
    if (capa.current && !document.fullscreenElement) capa.current.requestFullscreen?.().catch(() => { /* la capa ya cubre la pantalla */ })
  }, [pelicula])
  const cerrarPelicula = () => {
    if (document.fullscreenElement === capa.current) document.exitFullscreen?.().catch(() => {})
    setPelicula(false); setFalloPelicula(false)
  }

  // Dos carnets por hoja de la Selphy (Luis, 11-nov-2026): el primero espera en la bandeja y se imprime junto con el siguiente.
  // La bandeja se guarda en la sesión del navegador para no perderla si se recarga la página.
  const leerBandeja = () => { try { return JSON.parse(sessionStorage.getItem('rc-bandeja-' + slug) || '[]') } catch { return [] } }
  const [bandeja, setBandejaEstado] = useState(leerBandeja)
  const setBandeja = (b) => { setBandejaEstado(b); try { sessionStorage.setItem('rc-bandeja-' + slug, JSON.stringify(b)) } catch { /* sin almacenamiento */ } }
  const [hoja, setHoja] = useState([])
  useEffect(() => {
    if (!hoja.length) return undefined
    const t = setTimeout(() => window.print(), 60)
    const fin = () => setHoja([])
    window.addEventListener('afterprint', fin, { once: true })
    return () => { clearTimeout(t); window.removeEventListener('afterprint', fin) }
  }, [hoja])
  function imprimirDeADos() {
    if (!carnet || !turno) return
    const resto = bandeja.filter((x) => x.turno !== turno.turno)
    const juntos = [...resto, { turno: turno.turno, etiqueta: turno.etiqueta, img: carnet }]
    if (juntos.length >= 2) { setHoja(juntos.slice(0, 2)); setBandeja(juntos.slice(2)) } else setBandeja(juntos)
  }
  const enBandeja = turno && bandeja.some((x) => x.turno === turno.turno)
  // El afiche de cine es 10 x 15 y se imprime solo, a hoja completa (Luis, 15-nov-2026): sin bandeja de a dos.
  const esAfiche = turno?.tramite === 'cine'
  function imprimirAfiche() { if (carnet && turno) setHoja([{ turno: turno.turno, etiqueta: turno.etiqueta, img: carnet, uno: true }]) }
  function imprimirLoQueEspera() { if (bandeja.length) { setHoja(bandeja.slice(0, 2)); setBandeja(bandeja.slice(2)) } }

  // Hace sonar la bienvenida en el tótem (lo ve en su próximo sondeo, unos 2 s).
  const [avisoBienvenida, setAvisoBienvenida] = useState('')
  async function bienvenidaTotem() {
    try { await client.bienvenida(); setAvisoBienvenida('Sonando en el tótem') } catch { setAvisoBienvenida('No se pudo, reintenta') }
    setTimeout(() => setAvisoBienvenida(''), 3000)
  }
  const guard = async (fn) => {
    if (ocupado) return
    setOcupado(true); setFallo('')
    try { await fn() } catch (e) { setFallo(mensajeError(e)); refresh() } finally { setOcupado(false) }
  }

  const empezar = (t) => { setTurno(t); setNombre(t.nombre || ''); setAutoriza(false); setFoto(''); setCarnet(''); setSubida('idle'); setPaso('validar') }

  const llamar = () => guard(async () => {
    const r = await client.llamar()
    if (!r.llamando) { refresh(); return }
    empezar(r.llamando)
  })

  const validar = () => guard(async () => {
    const r = await client.validar(turno.turno, nombre.trim(), autoriza)
    // El carnet lleva el nombre que el servidor guardó, no el que quedó en el input.
    guardado.current = String(r?.nombre || nombre.trim()); setNombre(guardado.current)
    if (LLEVA_FOTO(turno.tramite)) { setPaso('camara'); return }
    await armarCarnet(null)
  })

  const funcionaria = (persona) => guard(async () => {
    const r = await client.funcionaria(persona ? persona.nombre : nombreFuncionaria.trim(), persona?.id)
    setNombreFuncionaria('')
    if (r.llamando) empezar(r.llamando)
  })

  const cine = (persona) => guard(async () => {
    const r = await client.cine(persona ? persona.nombre : nombreCine.trim(), persona?.id)
    setNombreCine('')
    if (r.llamando) empezar(r.llamando)
  })

  const abrirCine = () => guard(async () => {
    setPaso('cine'); setNinos([])
    setNinos((await client.lista('cine')).personas || [])
  })

  const abrirFuncionaria = () => guard(async () => {
    setPaso('funcionaria'); setTias([])
    setTias((await client.lista('funcionaria')).personas || [])
  })

  const ausente = () => guard(async () => { await client.ausente(turno.turno); setTurno(null); setPaso('fila'); refresh() })

  async function armarCarnet(fotoSrc) {
    await ensureCanvasFonts()
    const img = await componer({
      tipo: turno.tramite, nombre: guardado.current || nombre.trim(), etiqueta: turno.etiqueta,
      institucion: evento.organizador || evento.nombre || '', fecha: turno.fecha_texto || evento.fecha_texto || '', dia: turno.dia || '',
    }, { fotoSrc, base: BASE })
    setCarnet(img); setPaso('carnet')
    pend.current = { img, turno: turno.turno, etiqueta: turno.etiqueta }
    enviar()
  }

  // El carnet ya se ve; la subida corre aparte y se puede reintentar sin perder nada.
  async function enviar() {
    const p = pend.current
    if (!p) return
    setSubida('subiendo'); setFallo('')
    try {
      // El token se conserva: reintentar tras un fallo de emitir no vuelve a subir la foto de un niño.
      // El archivo se nombra con la etiqueta: el nombre del niño no debe quedar en cc_photos.original_name.
      if (!p.token) p.token = await subirFoto({ base: BASE, image: p.img, name: p.etiqueta, party: slug, key: client.key, turno: p.turno })
      await client.emitir(p.turno, p.token)
      pend.current = null
      setSubida('ok'); refresh()
    } catch (e) { setSubida('error'); setFallo(mensajeError(e)) }
  }

  const siguiente = () => { pend.current = null; setTurno(null); setFoto(''); setCarnet(''); setPaso('fila'); setFallo(''); refresh() }
  const llamando = data?.llamando
  const fila = data?.fila || []

  return <main className={esCine ? 'rc rc-cabina rc-cine' : 'rc rc-cabina'} data-paso={paso}>
    <header className="rc-top">
      <span className="rc-insignia">{esCine ? <Icon name="film" className="rc-estrella" /> : <Estrella className="rc-estrella" />}</span>
      <strong>{esCine ? 'Cabina · Cine Retro' : 'Cabina · Registro Civil del Jardín'}</strong>
      <FullscreenButton className="rc-fs" />
    </header>

    {(error || fallo) && <div className="rc-aviso" role="alert"><Icon name="warning" />
      <span>{fallo || mensajeError(error)}</span>
      {subida === 'error' && <button type="button" className="rc-btn rc-btn-claro" onClick={enviar}><Icon name="retry" />Reintentar subida</button>}
    </div>}

    {paso === 'fila' && esCine && <section className="rc-centro rc-fila">
      <div className="rc-marquesina"><h1 ref={titulo} tabIndex={-1}>Cine retro</h1></div>
      <p className="rc-ayuda">{data ? (data.emitidos === 1 ? '1 afiche listo' : `${data.emitidos} afiches listos`) : 'Cargando…'}</p>
      {!llamando && <button type="button" className="rc-btn rc-btn-azul rc-btn-pelicula" onClick={() => setPelicula(true)}><Icon name="play" />Ver la película «¿Qué es el cine?»</button>}
      {llamando
        ? <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado} onClick={llamar}><Icon name="film" />Continuar con {llamando.nombre || llamando.etiqueta}</button>
        : <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado} onClick={abrirCine}><Icon name="film" />Nuevo afiche de cine</button>}
      {/* En cine van solo los niños (Luis, 13-nov): sin carnet de funcionaria. */}
      {bandeja.length > 0 && <button type="button" className="rc-btn rc-btn-azul" onClick={imprimirLoQueEspera}><Icon name="printer" />Imprimir el afiche que espera ({bandeja[0].etiqueta})</button>}
    </section>}

    {paso === 'cine' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>¿Quién es la estrella?</h1>
      {ninos.length > 0 && <div className="rc-nombres">
        {ninos.map((p) => <button key={p.id} type="button" className="rc-btn rc-btn-nombre" disabled={ocupado} onClick={() => cine(p)}><Icon name="film" /><span>{p.nombre}</span></button>)}
      </div>}
      <label className="rc-campo"><span className="rc-sr">Nombre del niño o la niña</span>
        <input value={nombreCine} maxLength={NOMBRE_MAX} autoComplete="off" placeholder={ninos.length > 0 ? 'Otro nombre' : 'Nombre'} onChange={(e) => setNombreCine(e.target.value)} /></label>
      <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado || !nombreCine.trim()} onClick={() => cine()}><Icon name="check" />Continuar</button>
      <button type="button" className="rc-btn rc-btn-claro" disabled={ocupado} onClick={() => setPaso('fila')}><Icon name="back" />Volver</button>
    </section>}

    {paso === 'fila' && !esCine && <section className="rc-centro rc-fila">
      <h1 ref={titulo} tabIndex={-1}>Fila de atención</h1>
      <p className="rc-ayuda">{data ? `${data.en_espera} en espera · ${data.emitidos} atendidos` : 'Cargando…'}</p>
      <ol className="rc-lista" aria-label="Personas en espera">
        {fila.length === 0 && <li className="rc-vacia">No hay nadie esperando.</li>}
        {fila.map((f) => <li key={f.turno}><strong>{f.etiqueta}</strong><span>{f.nombre}</span><Icon name={TRAMITE_ICON[f.tramite] || 'card'} /></li>)}
      </ol>
      {llamando && <p className="rc-ayuda">En atención: <strong>{llamando.etiqueta}</strong> {llamando.nombre}</p>}
      <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado || (!llamando && fila.length === 0)} onClick={llamar}>
        <Icon name="megaphone" />{llamando ? `Continuar con ${llamando.etiqueta}` : 'Llamar siguiente'}</button>
      {!llamando && <button type="button" className="rc-btn rc-btn-claro" disabled={ocupado} onClick={abrirFuncionaria}><Icon name="card" />Carnet de funcionaria</button>}
      {bandeja.length > 0 && <button type="button" className="rc-btn rc-btn-azul" onClick={imprimirLoQueEspera}><Icon name="printer" />Imprimir el carnet que espera ({bandeja[0].etiqueta})</button>}
      <button type="button" className="rc-btn rc-btn-claro" disabled={ocupado} onClick={bienvenidaTotem}><Icon name="speaker" />{avisoBienvenida || 'Bienvenida en el tótem'}</button>
    </section>}

    {paso === 'funcionaria' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>Credencial de funcionaria</h1>
      {tias.length > 0 && <div className="rc-nombres">
        {tias.map((p) => <button key={p.id} type="button" className="rc-btn rc-btn-nombre" disabled={ocupado} onClick={() => funcionaria(p)}><Icon name="card" /><span>{p.nombre}</span></button>)}
      </div>}
      <label className="rc-campo"><span className="rc-sr">Nombre de la funcionaria</span>
        <input value={nombreFuncionaria} maxLength={NOMBRE_MAX} autoComplete="off" placeholder={tias.length > 0 ? 'Otro nombre' : 'Nombre'} onChange={(e) => setNombreFuncionaria(e.target.value)} /></label>
      <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado || !nombreFuncionaria.trim()} onClick={() => funcionaria()}><Icon name="check" />Continuar</button>
      <button type="button" className="rc-btn rc-btn-claro" disabled={ocupado} onClick={() => setPaso('fila')}><Icon name="absent" />Volver a la fila</button>
    </section>}

    {paso === 'validar' && turno && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>Validar atención</h1>
      <strong className="rc-numero-enorme rc-numero-tuyo">{turno.etiqueta}</strong>
      <p className="rc-ayuda"><Icon name={TRAMITE_ICON[turno.tramite]} /> {TODOS_LOS_TRAMITES[turno.tramite]?.nombre}</p>
      <label className="rc-campo"><span className="rc-sr">Nombre</span>
        <input value={nombre} maxLength={NOMBRE_MAX} autoComplete="off" onChange={(e) => setNombre(e.target.value)} /></label>
      <label className="rc-check"><input type="checkbox" checked={autoriza} onChange={(e) => setAutoriza(e.target.checked)} />
        <span>{turno.tramite === 'funcionaria' ? 'La funcionaria autorizó su foto' : 'El apoderado autorizó la foto'}</span></label>
      <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado || !autoriza || !nombre.trim()} onClick={validar}>
        <Icon name="check" />Validar atención</button>
      <button type="button" className="rc-btn rc-btn-claro" disabled={ocupado} onClick={ausente}><Icon name="absent" />{esCine ? 'Cancelar' : 'No se presentó'}</button>
      {!esCine && <button type="button" className="rc-btn rc-btn-claro" disabled={ocupado} onClick={bienvenidaTotem}><Icon name="speaker" />{avisoBienvenida || 'Bienvenida en el tótem'}</button>}
    </section>}

    {paso === 'camara' && <div className="feria-kiosco rc-camara">
      <Camera filter="" segmenter={null} scene={null} base={BASE} onCapture={(src) => { setFoto(src); setPaso('revisar') }} />
    </div>}

    {paso === 'revisar' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>¿Quedó bien la foto?</h1>
      <img className="rc-revision" src={foto} alt="Vista previa de la foto tomada" />
      <button type="button" className="rc-btn rc-btn-rojo rc-btn-gigante" disabled={ocupado} onClick={() => guard(() => armarCarnet(foto))}><Icon name="check" />Aceptar foto</button>
      <button type="button" className="rc-btn rc-btn-claro" onClick={() => { setFoto(''); setPaso('camara') }}><Icon name="repeat" />Repetir foto</button>
    </section>}

    {paso === 'carnet' && <section className="rc-centro">
      <h1 ref={titulo} tabIndex={-1}>{turno?.tramite === 'cine' ? '¡Tu afiche está listo!' : '¡Tu carnet está listo!'}</h1>
      <img className="rc-carnet-vista" src={carnet} alt={turno?.tramite === 'cine' ? `Afiche de cine ${turno?.etiqueta || ''}` : `Carnet de juego ${turno?.etiqueta || ''}`} />
      {enBandeja && <p className="rc-ayuda" role="status">Este carnet se imprime junto con el siguiente, en la misma hoja.</p>}
      <p className="rc-estado-subida" role="status">
        {subida === 'subiendo' && 'Guardando una copia…'}
        {subida === 'ok' && 'Copia guardada.'}
        {subida === 'error' && (esAfiche ? 'No se pudo guardar la copia. El afiche sigue aquí.' : 'No se pudo guardar la copia. El carnet sigue aquí.')}
      </p>
      <div className="rc-acciones">
        {esAfiche
          ? <button type="button" className="rc-btn rc-btn-azul" onClick={imprimirAfiche}><Icon name="printer" />Imprimir el afiche</button>
          : <button type="button" className="rc-btn rc-btn-azul" disabled={enBandeja} onClick={imprimirDeADos}><Icon name="printer" />{bandeja.length && !enBandeja ? 'Imprimir los dos carnets' : enBandeja ? 'Esperando el siguiente' : 'Imprimir (2 por hoja)'}</button>}
        <button type="button" className="rc-btn rc-btn-azul" onClick={() => descargar(carnet, turno?.etiqueta)}><Icon name="download" />Descargar</button>
        <button type="button" className="rc-btn rc-btn-rojo" disabled={subida === 'subiendo' || subida === 'error'} onClick={siguiente}><Icon name="next" />Siguiente</button>
      </div>
    </section>}

    {pelicula && <div ref={capa} className="rc-pelicula" role="dialog" aria-modal="true" aria-label="Película ¿Qué es el cine?">
      {falloPelicula
        ? <p className="rc-aviso rc-aviso-grande" role="alert"><Icon name="warning" /><span>No se pudo cargar la película. Revisa la conexión e intenta de nuevo.</span></p>
        : <video ref={video} src={BASE + 'cine/intro-que-es-el-cine.mp4'} controls controlsList="nofullscreen" playsInline preload="auto" onEnded={cerrarPelicula} onError={() => setFalloPelicula(true)} />}
      <button type="button" className="rc-btn rc-btn-claro rc-pelicula-cerrar" onClick={cerrarPelicula}><Icon name="close" />Cerrar la película</button>
    </div>}

    {/* Área de impresión: solo el carnet, 148 x 100 mm sin márgenes. */}
    {hoja.length > 0 && <div className={hoja[0].uno ? 'rc-print rc-print-uno' : 'rc-print'}>{hoja.map((h) => <img key={h.turno} src={h.img} alt="" />)}</div>}
  </main>
}
