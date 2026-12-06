import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import QRCode from 'qrcode'
import FeriaBooth from './feria/FeriaBooth.jsx'
import { apiQuery, faltaElegirMundo, feriaFromResponse, returnUrl } from './feria/contract.js'
import { cargarLogoOrganizador, dibujarSelloOrganizador, loadImage } from './feria/media.js'
import { createFeriaPhoto } from './feria/photo.js'
import { ensureCanvasFonts } from './fonts.js'
import { applyThemeColors } from './themeVars.js'
import {
  getSquarePhotoGeometry,
  getTrackCharacterGeometry,
  normalizeFrameBox,
} from './frameGeometry.js'
import ToyTrack3D, { supports3D } from './ToyTrack3D.jsx'
import ThemeWorld3D from './ThemeWorld3D.jsx'
import StageConcert3D from './StageConcert3D.jsx'
import { createAudioKit, createBeatClock, DEFAULT_BPM } from './gameAudio.js'
import { configurarRecords, guardarRecord, textoRecord, formatoSegundos } from './records.js'
import { resolveThemeFlow } from './themeFlow.js'
import { conVersion } from './assetVersion.js'
import { selectSpinnerWinnerIndex } from './spinnerWinner.js'
import { celdaBajoPunto, esArrastre, intercambiar } from './puzzleArrastre.js'
import { guiaEnPantalla, rectFotoEnLienzo } from './asomateGuia.js'
import { prepararVideo, urlDeVideo } from './videoListo.js'
import { ajusteParaCara } from './caraAuto.js'
import { detectarCara, prepararDetector } from './detectorCara.js'
import { cabinaAdulto, partirEnLineas, textoCinta } from './cumpleAdulto.js'
import { crearGuardadoUnaVez } from './guardarUnaVez.js'
import { navAdulto } from './navAdulto.js'
import Animador from './animador/Animador.jsx'
import { PREDICTION_OPTIONS, createPredictionSubmissionToken, predictionLabels, predictionSummary, validPrediction } from './predictions.js'

/* ============================================================
   RUNTIME CONFIG — multi-fiesta, cero rebuilds ★
   Ya NO se edita nada por cliente en este archivo. Todo llega en runtime
   desde api.php?p=<slug> (ver docs/ARQUITECTURA.md § "Front (React)").

   Componentes de pantalla (Intro, Spinner, VideoPersonaje, composeImage,
   burstConfetti, etc.) leen estas variables de MÓDULO. <BoothApp> solo se
   monta después de que buildRuntime() las haya poblado con la respuesta de
   la API — por eso es seguro que sigan siendo "constantes" desde el punto
   de vista de esos componentes, aunque técnicamente sean `let` reasignables.
   ============================================================ */
const BASE = import.meta.env.BASE_URL // base relativa './' — funciona en cualquier carpeta
// Isotipo oficial CumpleClick ("El globo dulce") — ver design/MANUAL-DE-MARCA.md
const BRAND_LOGO_SRC = BASE + 'brand/cumpleclick-mark.svg'

let CONFIG = null
let FERIA = null
// En la feria, Asómate y la foto de todos van directo al QR en un solo toque (Luis, 6-dic): la copia queda en la tablet
// y el QR aparece, sin un «Guardar» seguido de «Guardar y ver mi QR».
const TEXTO_QR_FERIA = '📲 Ver el QR para descargar'
let FERIA_THEME = null
// Versión de assets del tema activo (rompe-cache). La escribe buildRuntime.
let ASSETS_VERSION = 0
let PARTY_SLUG = null
let THEME_SLUG = null
// Juego 3D "Tu Cumple en 3D" (carpeta hermana juego/, mismo hosting que el kiosco).
// Solo las temáticas con mundo 3D lo ofrecen desde la bienvenida; el juego recibe
// la fiesta por ?p= y, con ?kiosco=1, muestra "Volver al kiosco" en pausa y al final.
// Fiestas Patrias (26-09): su juego es Chile en Volantín, que el menú ofrece por la temática de la fiesta.
const TEMAS_JUEGO_3D = ['hielo', 'heroes', 'spidey', 'fiestas-patrias']
function juego3dUrl() {
  return BASE + 'juego/?p=' + encodeURIComponent(PARTY_SLUG || '') + '&kiosco=1'
}
let STORAGE_KEY = null
let PERSONAJES = []
let CHAR_IMG = {}
let CHAR_VIDEO = {}
let CHAR_PNG = {} // recorte transparente OPCIONAL por personaje (solo si pngExists=true)
let CHAR_RUN_ATLAS = {} // hoja multivista OPCIONAL para el runner 3D Full
// Narración OPCIONAL (voz Alice) antes del primer juego: "Antes de tomarte
// una foto con <Personaje>, juguemos un rato. Si no, puedes oprimir Saltar."
// Mismo patrón resiliente que CHAR_VIDEO: si el mp3 no existe, playSound()
// falla en silencio y el juego arranca igual, sin narración.
let CHAR_JUEGO_AUDIO = {}
let THEME_FLOW = resolveThemeFlow(null)
let WELCOME_VIDEO_PRIMARY = BASE + 'welcome-car.mp4'
// Video de suspenso opcional entre la captura y el resultado ("Cargando tu
// foto..."). Sin asset, la pantalla no aparece — el flujo sigue igual que
// antes de esto para el resto de las temáticas.
let REVELACION_VIDEO = null
// Segundo saludo de entrada opcional. Solo Carreras lo tiene hoy; las demás
// temáticas continúan usando el saludo genérico hasta que tengan su asset.
let WELCOME_VIDEO_ALT = null
let WELCOME_VIDEO_TURN = 0 // persiste entre invitados durante la sesión del kiosco
let WELCOME_VIDEO_TURN_KEY = null
let DIPLOMA = '' // theme.diploma — título honorífico del diploma (ej "Piloto Oficial del Equipo")
let THEME_LABEL = '' // theme.franquicia (ej "Cars") con fallback a theme.nombre — rótulo sobre el marco
let INVITADOS_DEFAULT = []
let MUSIC_ENABLED = true
// Cumpleaños de adulto: textos de la cabina ya llenos con nombre y edad (src/cumpleAdulto.js).
let CABINA_ADULTO = null
let GRUPO_IMG = null
let CONFETTI_COLORS = ['#e8000d', '#ffb800', '#1a1a1a', '#c0c0c0', '#ffffff', '#ffd166'] // fallback antes de runtime

const brandLogoCache = { img: null, ready: false, failed: false, promise: null }

function preloadBrandLogo() {
  if (brandLogoCache.promise) return brandLogoCache.promise
  if (typeof Image === 'undefined') return Promise.resolve(false)
  brandLogoCache.promise = new Promise((resolve) => {
    const img = new Image()
    brandLogoCache.img = img
    img.onload = () => {
      brandLogoCache.ready = true
      resolve(true)
    }
    img.onerror = () => {
      brandLogoCache.failed = true
      resolve(false)
    }
    img.src = BRAND_LOGO_SRC
  })
  return brandLogoCache.promise
}

function getBrandLogo() {
  return brandLogoCache.ready ? brandLogoCache.img : null
}

// Aplica los colores de la temática como variables CSS globales.
// Los 9 tokens de color los vuelca applyThemeColors() (src/themeVars.js), que
// comparte con el Álbum Recuerdo; acá quedan solo los fondos que son propios
// del kiosco.
function applyThemeVars(colors) {
  if (!colors) return
  const root = document.documentElement.style
  applyThemeColors(colors)
  if (THEME_SLUG) {
    // Absoluta a propósito: una URL relativa dentro de una custom property se
    // resuelve contra la hoja de estilos donde se usa var() (dist/assets/*.css
    // tras el build de Vite), no contra index.html — con ruta relativa termina
    // pidiendo dist/assets/themes/... (404). Con new URL() queda absoluta y
    // no importa dónde vive el CSS.
    const grupoUrl = new URL(conVersion(BASE + 'themes/' + THEME_SLUG + '/grupo-personajes.png', ASSETS_VERSION), document.baseURI).href
    root.setProperty('--grupo-bg', `url("${grupoUrl}")`)
  }
  if (CONFIG?.images?.roulette) {
    root.setProperty('--roulette-bg', `url("${new URL(CONFIG.images.roulette, document.baseURI).href}")`)
  } else {
    root.removeProperty('--roulette-bg')
  }
}

// Construye el RUNTIME (módulo-nivel) a partir de {party, theme} de api.php.
// Se llama UNA vez, antes de montar <BoothApp>, así que cuando los
// componentes de pantalla la lean ya está completo.
function buildRuntime(party, theme, slug) {
  PARTY_SLUG = slug
  THEME_SLUG = theme.slug || slug
  // Rompe-cache: toda URL de asset DEL TEMA pasa por ver(). Los genéricos
  // compartidos (videos/, audio/) quedan sin versión: no viven en la carpeta
  // del tema y casi nunca cambian.
  ASSETS_VERSION = Number(theme.assetsVersion) || 0
  const ver = (u) => conVersion(u, ASSETS_VERSION)
  WELCOME_VIDEO_PRIMARY = theme.videos?.welcome ? ver(theme.videos.welcome) : BASE + 'welcome-car.mp4'
  REVELACION_VIDEO = theme.videos?.revelacion ? ver(BASE + theme.videos.revelacion) : null
  WELCOME_VIDEO_ALT = THEME_SLUG === 'carreras'
    ? ver(BASE + 'themes/carreras/saludo-rayo-mcqueen-v3.mp4')
    : null
  STORAGE_KEY = 'booth_' + slug
  // Marcador de la fiesta: los récords se guardan por slug, así una fiesta
  // nueva arranca limpia y no hereda las marcas de la anterior.
  configurarRecords(STORAGE_KEY)
  WELCOME_VIDEO_TURN_KEY = STORAGE_KEY + '_welcome_video_turn'
  // Mantiene el turno aun si el operador recarga la página mientras prueba.
  // Si el navegador bloquea sessionStorage, el contador en memoria conserva
  // la alternancia mientras el kiosco siga abierto.
  try {
    WELCOME_VIDEO_TURN = Math.max(0, Number.parseInt(sessionStorage.getItem(WELCOME_VIDEO_TURN_KEY) || '0', 10) || 0)
  } catch {
    WELCOME_VIDEO_TURN = 0
  }
  CONFIG = {
    nombre: party.nombre,
    videos: {
      saludo: BASE + 'videos/saludo.mp4',
      // Overridable por tema (theme.videos.despedida) igual que welcome y
      // revelacion. El genérico 'videos/despedida.mp4' históricamente ni
      // siquiera existe en disco — VideoScreen ya cae a una tarjeta con
      // emoji si el archivo falla, así que temas sin despedida propia
      // siguen viéndose exactamente igual que antes de esto.
      despedida: theme.videos?.despedida ? ver(BASE + theme.videos.despedida) : BASE + 'videos/despedida.mp4',
    },
    images: {
      fondo: ver(BASE + theme.images.sala), // sala con marco dorado (compositing + transicion)
      bienvenida: ver(BASE + theme.images.banner), // pantalla de bienvenida (intro)
      roulette: theme.images.roulette ? ver(BASE + theme.images.roulette) : null,
    },
    audio: {
      captura: BASE + 'audio/captura.mp3', // opcional, genérico (no por temática)
      confetti: BASE + 'audio/confetti.mp3', // opcional, genérico (no por temática)
      nota: BASE + 'audio/nota.mp3', // opcional, genérico: al atrapar en el juego de copos
      error: BASE + 'audio/error.mp3', // opcional, genérico: al tocar una trampa en el juego de copos
      // Música de fondo en loop. Una temática sin pista todavía (la adulta del piloto) no la
      // publica, y entonces no suena nada en vez de pedir un archivo que no existe.
      musica: theme.musica ? ver(BASE + theme.musica) : null,
      // Música exclusiva de la pantalla de juegos (Luis, 2026-07-26: en los
      // juegos suena "Y si hacemos un muñeco", en el resto "Libre soy").
      // Sin este archivo el juego conserva la música de fondo normal.
      musicaJuego: theme.musicaJuego ? ver(BASE + theme.musicaJuego) : null,
    },
    // Endpoint PHP que guarda la foto y devuelve URL pública (solo en prod/Hostinger).
    // En localhost no existe → el QR cae a texto automáticamente.
    uploadEndpoint: BASE + 'upload.php',
    predictionEndpoint: BASE + 'prediction-api.php',
    // Geometría del marco decorativo del fondo. Ya viene resuelta desde el
    // backend (override de la fiesta o default de la temática).
    frameBox: normalizeFrameBox(party.frameBox),
    // "Asómate y sé el héroe": el invitado pone la cara en el hueco del personaje.
    // El backend ya resolvió las rutas y verificó que los archivos existan; si la
    // temática no lo trae, queda null y el botón de la bienvenida no aparece.
    asomate: theme.asomate?.personajes?.length
      ? {
          // Se copia el bloque entero y recién después se reescriben las rutas. Enumerando
          // los campos a mano se perdieron `boton` y `titulo` sin ningún error: el kiosco
          // siguió mostrando "sé el héroe" en una fiesta de hielo aunque el servidor ya
          // mandaba el texto bueno.
          ...theme.asomate,
          fondo: ver(BASE + theme.asomate.fondo),
          personajes: theme.asomate.personajes.map((p) => ({
            ...p,
            png: ver(BASE + p.png),
          })),
        }
      : null,
    // "Foto grupal": el fondo con el marco grande. El backend ya verificó que el archivo
    // exista y que el recuadro sea válido; acá solo se resuelve la ruta, igual que arriba.
    // Sin este bloque el botón no aparece y el kiosco se comporta como antes.
    // `otras` (5-dic-2026, Navidad: el pesebre): más fotos de todos de la misma temática, cada una con su fondo.
    grupal: theme.grupal?.fondo
      ? {
          ...theme.grupal,
          fondo: ver(BASE + theme.grupal.fondo),
          otras: (Array.isArray(theme.grupal.otras) ? theme.grupal.otras : [])
            .filter((o) => o?.fondo)
            .map((o) => ({ ...o, fondo: ver(BASE + o.fondo) })),
        }
      : null,
    // fecha de la fiesta — el api actual NO la expone (ver docs/ARQUITECTURA.md), así
    // que normalmente queda vacía. Se lee de forma defensiva por si algún día se agrega.
    fecha: party.fecha || '',
    // Música de fondo habilitada por el admin (default true si no viene del API)
    musicaHabilitada: party.musica !== false,
    servicePlan: party.service_plan === 'full' ? 'full' : 'booth',
    eventType: ['baby_shower', 'adult_birthday'].includes(party.event_type) ? party.event_type : 'child_birthday',
    // La edad de la celebrada. El servidor solo la manda en un cumpleaños de adulto.
    edad: Number.isInteger(party.edad) ? party.edad : null,
    // Juegos del animador apagados desde el admin (solo fiestas adultas). Sin la clave, ninguno.
    animadorApagados: Array.isArray(party.animadorApagados)
      ? party.animadorApagados.filter((id) => typeof id === 'string')
      : [],
    // Voces del animador de esta fiesta (índice de audios, solo en el servidor). Sin la clave, mudo.
    vocesAnimador: typeof party.vocesAnimador === 'string' && /^themes\/[\w-]+\/voces-fiesta-[\w-]+\/indice\.json(\?v=\w+)?$/.test(party.vocesAnimador)
      ? BASE + party.vocesAnimador
      : null,
  }
  MUSIC_ENABLED = CONFIG.musicaHabilitada && Boolean(CONFIG.audio.musica)
  CABINA_ADULTO = CONFIG.eventType === 'adult_birthday'
    ? cabinaAdulto(theme.cabinaAdulto, { nombre: nombreEvento(), edad: CONFIG.edad })
    : null
  if (CABINA_ADULTO?.revista) CABINA_ADULTO.revista.fondo = ver(BASE + CABINA_ADULTO.revista.fondo)
  CONFETTI_COLORS = Array.isArray(theme.confetti) && theme.confetti.length ? theme.confetti : CONFETTI_COLORS
  DIPLOMA = theme.diploma || ''
  THEME_LABEL = (theme.franquicia || theme.nombre || '').toUpperCase()
  PERSONAJES = (theme.personajes || []).map((p) => ({ emoji: p.emoji, name: p.name }))
  CHAR_IMG = {}
  CHAR_VIDEO = {}
  CHAR_PNG = {}
  CHAR_RUN_ATLAS = {}
  THEME_FLOW = resolveThemeFlow(theme)
  // Las URLs que publica el flujo también son assets del tema.
  for (const campo of ['photoSessionVideo', 'photoSessionPoster', 'photoSessionTeaser', 'photoSessionTeaserVideo', 'starVideo']) {
    if (THEME_FLOW[campo]) THEME_FLOW[campo] = ver(THEME_FLOW[campo])
  }
  ;(theme.personajes || []).forEach((p) => {
    CHAR_IMG[p.name] = ver(BASE + p.img)
    // Video de saludo OPCIONAL por temática: themes/<tema>/saludo-<base-del-img>.mp4
    // (si el archivo no existe, VideoPersonaje cae a la imagen automáticamente)
    CHAR_VIDEO[p.name] = ver(BASE + p.img.replace(/([^/]+)\.(jpe?g|png)$/i, 'saludo-$1.mp4'))
    // Narración OPCIONAL antes del juego: themes/<tema>/invitacion-juego-<base-del-img>.mp3
    CHAR_JUEGO_AUDIO[p.name] = ver(BASE + p.img.replace(/([^/]+)\.(jpe?g|png)$/i, 'invitacion-juego-$1.mp3'))
    // Recorte transparente OPCIONAL del personaje (themes/<slug>/<base>-cut.png).
    // Solo se registra si el backend confirmó que el archivo existe (pngExists).
    if (p.pngExists && p.png) {
      CHAR_PNG[p.name] = ver(BASE + p.png)
    }
    // El backend publica el atlas únicamente en plan Full y tras confirmar
    // que existe en disco. ThemeWorld3D conserva fallback al recorte/JPG si
    // la carga falla después (por ejemplo, un FTP incompleto).
    if (p.runnerAtlasExists && p.runnerAtlas) {
      CHAR_RUN_ATLAS[p.name] = ver(BASE + p.runnerAtlas)
    }
  })
  INVITADOS_DEFAULT = Array.isArray(party.invitados) ? party.invitados : []
  preloadBrandLogo()
  // La despedida se baja entera ahora, una vez por carga del kiosco. En el wifi del salón el
  // primer cuadro no llegaba a tiempo y el invitado veía una tarjeta en vez del video
  // (Luis, tablet, 2026-09-10). Si falla la descarga se sigue usando la URL de red.
  prepararVideo(CONFIG.videos.despedida)
  // El detector de caras de Asómate NO se carga acá: son 9 MB de WebAssembly que en una tablet
  // lenta competían con la primera bienvenida (la Tab A7 la reproducía a tirones). Se carga al
  // tocar el botón de Asómate; de ahí a la primera foto pasan más de 15 s.
  // Precarga imagen grupal para watermark en diploma
  const grupoUrl = ver(BASE + 'themes/' + THEME_SLUG + '/grupo-personajes.png')
  const gi = new Image()
  gi.onload = () => { GRUPO_IMG = gi }
  gi.src = grupoUrl
}

const REDUCE_MOTION =
  typeof window !== 'undefined' &&
  window.matchMedia &&
  window.matchMedia('(prefers-reduced-motion: reduce)').matches

function takeWelcomeVideoTurn() {
  const turn = WELCOME_VIDEO_TURN++
  try {
    sessionStorage.setItem(WELCOME_VIDEO_TURN_KEY, String(WELCOME_VIDEO_TURN))
  } catch {
    // La alternancia en memoria sigue siendo suficiente para la sesión activa.
  }
  return turn
}

/* ============================================================
   Confetti propio (canvas, sin librerias)
   CONFETTI_COLORS es `let` de módulo — buildRuntime() lo reemplaza con la
   paleta de la temática antes de que <BoothApp> (y por tanto cualquier
   pantalla que dispare confetti) se monte.
   ============================================================ */
function burstConfetti(canvas, { duration = 2600, count = 160 } = {}) {
  if (!canvas) return
  if (REDUCE_MOTION) return
  const ctx = canvas.getContext('2d')
  const dpr = window.devicePixelRatio || 1
  const W = (canvas.width = canvas.clientWidth * dpr)
  const H = (canvas.height = canvas.clientHeight * dpr)
  const parts = Array.from({ length: count }, () => ({
    x: Math.random() * W,
    y: -20 - Math.random() * H * 0.4,
    r: (6 + Math.random() * 8) * dpr,
    vx: (-1 + Math.random() * 2) * 2 * dpr,
    vy: (2 + Math.random() * 4) * dpr,
    rot: Math.random() * Math.PI,
    vr: -0.2 + Math.random() * 0.4,
    color: CONFETTI_COLORS[(Math.random() * CONFETTI_COLORS.length) | 0],
  }))
  const start = performance.now()
  let raf
  const tick = (now) => {
    const t = now - start
    ctx.clearRect(0, 0, W, H)
    parts.forEach((p) => {
      p.x += p.vx
      p.y += p.vy
      p.vy += 0.04 * dpr
      p.rot += p.vr
      ctx.save()
      ctx.translate(p.x, p.y)
      ctx.rotate(p.rot)
      ctx.fillStyle = p.color
      ctx.fillRect(-p.r / 2, -p.r / 2, p.r, p.r * 0.6)
      ctx.restore()
    })
    if (t < duration) raf = requestAnimationFrame(tick)
    else ctx.clearRect(0, 0, W, H)
  }
  raf = requestAnimationFrame(tick)
  return () => cancelAnimationFrame(raf)
}

/* ============================================================
   helpers
   ============================================================ */
function playSound(src) {
  try {
    const a = new Audio(src)
    a.volume = 0.85
    a.play().catch(() => {})
  } catch {}
}
/* ============================================================
   Cache de precarga del PNG transparente del personaje (composeImage
   es síncrona y se llama en Preview, así que el PNG se precarga ANTES,
   apenas la ruleta elige personaje — para cuando el invitado llegue a
   Preview, normalmente ya está listo). Si no hay pngExists para ese
   personaje, o no cargó a tiempo, composeImage simplemente lo omite.
   ============================================================ */
const charPngCache = {} // name -> { img: Image, ready: bool, failed: bool }

function preloadCharPng(name) {
  if (!name) return
  const src = CHAR_PNG[name]
  if (!src) return
  if (charPngCache[name]) return // ya se inició (o terminó) la carga
  const img = new Image()
  const entry = { img, ready: false, failed: false }
  charPngCache[name] = entry
  img.onload = () => {
    entry.ready = true
  }
  img.onerror = () => {
    entry.failed = true
  }
  img.src = src
}

// Devuelve el <img> ya cargado del personaje, o null (aún cargando / sin PNG / falló).
function getCharPng(name) {
  const entry = name && charPngCache[name]
  return entry && entry.ready ? entry.img : null
}

/* ============================================================
   Invitados — lista inicial = party.invitados (buildRuntime), con
   localStorage como prioridad si la tablet ya tiene una lista guardada.
   PERSONAJES / CHAR_IMG (los 6 de la ruleta) también los puebla buildRuntime
   con theme.personajes. Todo esto ya está listo cuando <BoothApp> se monta.
   ============================================================ */
function loadInvitados() {
  try {
    const s = localStorage.getItem(STORAGE_KEY + "_invitados")
    if (s) {
      const arr = JSON.parse(s)
      if (Array.isArray(arr) && arr.length) return arr
    }
  } catch {}
  return INVITADOS_DEFAULT
}
function saveInvitados(list) {
  try {
    localStorage.setItem(STORAGE_KEY + "_invitados", JSON.stringify(list))
  } catch {}
}

const SCREENS = ['intro', 'prediccion', 'prediction-save', 'invitados', 'spinner', 'photo-session', 'video-personaje', 'juego', 'transition', 'capture', 'revelacion', 'prediction-reveal', 'preview', 'qr', 'diploma', 'farewell']

// Volumen de la música de fondo. Bajo a propósito: es ambiente, nunca compite
// con las voces de los personajes ni con la narración.
const MUSIC_VOL = 0.15
// Mientras suena la narración de entrada al juego, la música baja a ~1/4 para
// que se entienda lo que dice (Luis, 2026-07-26).
const MUSIC_VOL_NARRACION = 0.04
// Duración de esa narración con margen: los mp3 rondan los 5s.
const NARRACION_JUEGO_MS = 6000

/* ============================================================
   App — puerta de entrada RUNTIME
   1) Lee ?p=<slug> de la URL. Sin slug → NoPartyScreen.
   2) fetch('api.php?p='+slug) → LoadingScreen mientras tanto.
   3) OK → buildRuntime() + applyThemeVars() y recién ahí monta <BoothApp>.
   4) Error/404/inactiva → ErrorScreen con botón reintentar.
   ============================================================ */
export default function App() {
  const [status, setStatus] = useState('loading') // 'loading' | 'noparty' | 'ready' | 'error'
  const [errorCode, setErrorCode] = useState(null)
  const [slug, setSlug] = useState(null)
  const [retryTick, setRetryTick] = useState(0)

  useEffect(() => {
    const p = new URLSearchParams(location.search).get('p')
    if (!p) {
      setStatus('noparty')
      return
    }
    setSlug(p)
    setStatus('loading')
    let alive = true

    fetch(BASE + 'api.php?' + apiQuery(location.search), { cache: 'no-store' })
      .then(async (res) => {
        const data = await res.json().catch(() => null)
        if (!data || !data.ok) {
          throw new Error((data && data.error) || 'http_' + res.status)
        }
        return data
      })
      .then((data) => {
        if (!alive) return
        FERIA = feriaFromResponse(data)
        // Evento sin mundo elegido: al selector, que es donde se elige (o entra directo si hay uno solo).
        if (FERIA && faltaElegirMundo(location.search)) { location.replace(returnUrl('', FERIA.slug)); return }
        FERIA_THEME = FERIA ? data.theme : null
        buildRuntime(data.party, data.theme, p)
        if (FERIA) THEME_LABEL = (data.theme.nombre || '').toUpperCase()
        // Los récords de los minijuegos guardan el nombre del niño en la tablet: en una feria son desconocidos.
        if (FERIA) configurarRecords(null)
        applyThemeVars(data.theme && data.theme.colors)
        setStatus('ready')
      })
      .catch((err) => {
        if (!alive) return
        setErrorCode((err && err.message) || 'unknown')
        setStatus('error')
      })

    return () => {
      alive = false
    }
  }, [retryTick])

  if (status === 'noparty') return <NoPartyScreen />
  if (status === 'loading') return <LoadingScreen />
  if (status === 'error') {
    return <ErrorScreen code={errorCode} onRetry={() => setRetryTick((t) => t + 1)} />
  }
  // status === 'ready' → RUNTIME ya está poblado, es seguro montar la app
  if (FERIA) return <FeriaBooth key={slug} feria={FERIA} theme={THEME_SLUG} themeData={FERIA_THEME}
    characters={PERSONAJES} filter={FERIA_THEME?.filtro} base={BASE} Spinner={Spinner} Character={VideoPersonaje}
    renderPhoto={composeFeriaPhoto} renderDiploma={composeFeriaDiploma}
    asomate={CONFIG.asomate || null} gameFor={feriaGameFor} Game={Juego} AsomatePick={AsomateElegir} Capture={Capture}
    AsomateReview={AsomatePreview} asomatePerson={personajeDeAsomate} prepareAsomate={prepararAsomateFeria}
    grupal={CONFIG.grupal || null} GrupalReview={GrupalPreview} AvisoGrupal={AvisoAcostar}
    welcomeSrc={FERIA_THEME?.videos?.welcome || THEME_SLUG === 'carreras' ? WELCOME_VIDEO_PRIMARY : null}
    despedidaSrc={FERIA_THEME?.videos?.despedida ? CONFIG.videos.despedida : null}
    volantinUrl={THEME_SLUG === 'fiestas-patrias' ? BASE + 'juego/volantin/' : null}
    music={MUSIC_ENABLED ? CONFIG.audio.musica : null} />
  return <BoothApp key={slug} />
}

/* ============================================================
   Pantallas de la puerta de entrada (sin RUNTIME todavía, look genérico)
   ============================================================ */
// Adaptadores exclusivos de feria; el recorrido normal conserva sus compositores.
// THEME_FLOW se reasigna al cargar la temática: se consulta al momento, no se copia.
const feriaGameFor = (nombre) => THEME_FLOW.gameFor(nombre)
const prepararAsomateFeria = () => { prepararDetector(BASE).catch(() => {}) }

async function composeFeriaPhoto(source, name, person, filter, segmenter) {
  await Promise.all([ensureCanvasFonts(), preloadBrandLogo()])
  return createFeriaPhoto({ source, name, person, filter, segmenter, base: BASE, theme: FERIA_THEME,
    frame: async (image) => {
      const [background, character] = await Promise.all([
        loadImage(CONFIG.images.fondo), loadImage(CHAR_PNG[person?.name]).catch(() => null),
      ])
      return composeImage(background, image, name, character, person?.name || '')
    },
  })
}

async function composeFeriaDiploma(name, person, heroe = null) {
  // El logo del organizador (031) va como sello; si no llega, el diploma sale como siempre (cargarLogoOrganizador nunca falla).
  const [, , sello] = await Promise.all([ensureCanvasFonts(), preloadBrandLogo(), cargarLogoOrganizador(FERIA)])
  // Asómate: el diploma se arma sobre la escena del niño convertido en personaje, como en DiplomaScreen.
  if (heroe) return composeDiploma(name, null, await loadImage(heroe).catch(() => null), sello)
  const [winner, hero] = await Promise.all([
    loadImage(CHAR_IMG[person?.name]).catch(() => null), loadImage(CHAR_PNG[person?.name]).catch(() => null),
  ])
  return composeDiploma(name, winner, hero, sello)
}

function NoPartyScreen() {
  return (
    <div className="app">
      <section className="screen gate-screen">
        <div className="gate-emoji">🎪</div>
        <h1 className="gate-title">Fiesta no configurada</h1>
        <p className="gate-text">Pide el enlace a tu organizador para entrar a la fiesta correcta.</p>
      </section>
    </div>
  )
}

function LoadingScreen() {
  return (
    <div className="app">
      <section className="screen gate-screen">
        <div className="gate-emoji">🎪</div>
        <div className="gate-spinner" aria-hidden />
        <p className="gate-text">Preparando la fiesta…</p>
      </section>
    </div>
  )
}

function ErrorScreen({ code, onRetry }) {
  const msg =
    code === 'not_found'
      ? 'No encontramos esta fiesta. Revisa el enlace con tu organizador.'
      : code === 'inactive'
      ? 'Esta fiesta todavía no está activa. Inténtalo más tarde.'
      : 'No pudimos cargar la fiesta. Revisa tu conexión e inténtalo de nuevo.'
  return (
    <div className="app">
      <section className="screen gate-screen">
        <div className="gate-emoji">😵‍💫</div>
        <h1 className="gate-title">Algo no salió bien</h1>
        <p className="gate-text">{msg}</p>
        <button className="cta" onClick={onRetry}>
          🔄 Reintentar
        </button>
      </section>
    </div>
  )
}

function BoothApp() {
  const isBabyShower = CONFIG.eventType === 'baby_shower'
  // Cumpleaños de adulto: sin ruleta ni personajes. Juego de atrapar (se puede saltar),
  // frase elegida, foto en el marco «Se busca» y QR.
  const isAdulto = CONFIG.eventType === 'adult_birthday'
  const [fraseAdulto, setFraseAdulto] = useState('')
  const [titularRevista, setTitularRevista] = useState('')
  const [screen, setScreen] = useState('intro')
  const [invitado, setInvitado] = useState(null)
  const [personaje, setPersonaje] = useState(null)
  // Modo Asomate: el elenco elegido y una foto por nino, en el mismo orden.
  const [trasInvitados, setTrasInvitados] = useState('spinner')
  // La foto grupal: una sola captura, sin ajustes ni dueño.
  const [grupalFoto, setGrupalFoto] = useState(null)
  // Cuál de las fotos de todos de la temática (la principal o una de `grupal.otras`, como el pesebre).
  const [grupalCfg, setGrupalCfg] = useState(null)
  // Adulto: la foto de todos se abre desde la bienvenida o desde los juegos; «Volver» vuelve ahí.
  const [grupalDesde, setGrupalDesde] = useState(null)
  const [asomateElenco, setAsomateElenco] = useState([])
  const [asomateFotos, setAsomateFotos] = useState([])
  // La escena de Asomate recompuesta para el diploma. Se arma al guardar, con los recursos
  // ya cargados; rehacerla en la pantalla del diploma obligaria a volver a bajar todo.
  const [asomateHeroe, setAsomateHeroe] = useState(null)
  const [photo, setPhoto] = useState(null)
  const [result, setResult] = useState(null)
  const [prediction, setPrediction] = useState(null)
  const [gameScore, setGameScore] = useState(null)
  const [invitadosList, setInvitadosList] = useState(loadInvitados)
  const [gestion, setGestion] = useState(
    () => new URLSearchParams(location.search).has('invitados')
  )
  const [muted, setMuted] = useState(false)
  // Botón "volver" (2026-09-15): en la fiesta, para repetir la ruleta o cambiar de niño había
  // que recargar la página. Abre una hoja con las vueltas posibles desde la pantalla actual.
  const [volverAbierto, setVolverAbierto] = useState(false)
  const bgRef = useRef(null)
  const musicRef = useRef(null)
  const musicTrackRef = useRef(null) // pista sonando, para no reiniciarla en cada render
  const musicPosRef = useRef({}) // { [url de la pista]: segundo en que se dejó }
  const tapCornerR = useRef(0)

  // Inicia música de fondo (requiere gesto del usuario — se llama desde Intro)
  const startMusic = useCallback(() => {
    if (musicRef.current) return
    if (!MUSIC_ENABLED) return
    const audio = new Audio(CONFIG.audio.musica)
    audio.loop = true
    audio.volume = MUSIC_VOL
    audio.play().catch(() => {})
    musicRef.current = audio
    musicTrackRef.current = CONFIG.audio.musica
  }, [])

  // Sincroniza mute/unmute
  useEffect(() => {
    if (!musicRef.current) return
    musicRef.current.muted = muted
  }, [muted])

  // Pista y volumen de la música según la pantalla.
  //  - La pantalla de juegos puede tener su propia canción (musicaJuego).
  //  - Los videos con voz propia (pase de artista, saludo, despedida) la
  //    bajan al mismo nivel que la narración del juego: se sigue oyendo de
  //    fondo, pero sin competir con la voz (Luis, 2026-07-27).
  //  - Al entrar al juego suena la narración "Antes de tomarte una foto
  //    con...", así que la música baja unos segundos y después vuelve.
  useEffect(() => {
    if (!musicRef.current) return
    const audio = musicRef.current

    const track = (screen === 'juego' && CONFIG.audio.musicaJuego) || CONFIG.audio.musica
    if (track !== musicTrackRef.current) {
      // Cada pista RETOMA donde se quedó, no vuelve a empezar (Luis,
      // 2026-07-26): en una fiesta el mismo invitado entra y sale del juego
      // varias veces, y reiniciar "Libre soy" desde el segundo 0 cada vez
      // hacía que solo se escuchara siempre la misma intro.
      if (musicTrackRef.current) {
        musicPosRef.current[musicTrackRef.current] = audio.currentTime
      }
      musicTrackRef.current = track
      audio.src = track
      const desde = musicPosRef.current[track] || 0
      // Siempre por 'loadedmetadata': cambiar `src` dispara una recarga, pero
      // `readyState` puede seguir informando el valor de la pista ANTERIOR
      // durante un tick, y el seek se aplicaría al archivo equivocado.
      audio.addEventListener(
        'loadedmetadata',
        () => {
          try {
            audio.currentTime = desde < audio.duration ? desde : 0
          } catch {}
          audio.play().catch(() => {})
        },
        { once: true },
      )
      audio.load()
    }

    const conVozPropia =
      screen === 'photo-session' || screen === 'video-personaje' || screen === 'farewell'
    if (conVozPropia) {
      audio.volume = MUSIC_VOL_NARRACION
      return
    }

    if (screen === 'juego') {
      audio.volume = MUSIC_VOL_NARRACION
      const t = setTimeout(() => {
        if (musicRef.current) musicRef.current.volume = MUSIC_VOL
      }, NARRACION_JUEGO_MS)
      return () => clearTimeout(t)
    }

    audio.volume = MUSIC_VOL
  }, [screen])

  const updateInvitados = (list) => {
    setInvitadosList(list)
    saveInvitados(list)
  }

  // precargar fondo
  useEffect(() => {
    const img = new Image()
    img.src = CONFIG.images.fondo
    img.onload = () => (bgRef.current = img)
    img.onerror = () => (bgRef.current = null)
  }, [])

  const go = (s) => setScreen(s)
  const finishPredictionSave = useCallback(() => setScreen('capture'), [])
  const reset = () => {
    setInvitado(null)
    setPersonaje(null)
    setPhoto(null)
    setResult(null)
    setAsomateHeroe(null)
    setPrediction(null)
    setGameScore(null)
    setFraseAdulto('')
    setTitularRevista('')
    setScreen('intro')
  }

  // Adulto: «🏠 Inicio» desde cualquier pantalla, sin recargar. Además de reset() olvida la foto
  // grupal y Asómate; la cámara se libera sola al desmontarse Capture.
  const inicio = () => {
    reset()
    setGrupalFoto(null)
    setGrupalDesde(null)
    setAsomateElenco([])
    setAsomateFotos([])
    setTrasInvitados('spinner')
  }
  const nav = isAdulto ? navAdulto(screen, { hayFoto: Boolean(photo), grupalDesde }) : null
  const volverAdulto = (destino) => {
    if (destino === 'asomate-elegir') setAsomateFotos([])
    go(destino)
  }

  // toque 4x esquina sup-DERECHA => gestión de invitados (oculto para niños)
  const cornerTapRight = () => {
    tapCornerR.current += 1
    if (tapCornerR.current >= 4) {
      tapCornerR.current = 0
      setGestion(true)
    }
    setTimeout(() => (tapCornerR.current = 0), 1500)
  }

  // Dónde se puede volver atrás: del recorrido de la ruleta (no de Asómate, que ya tiene su
  // propio Atrás, ni del baby shower, que no pasa por la ruleta).
  const conVolver = !isBabyShower && !isAdulto && trasInvitados === 'spinner'
    && ['invitados', 'spinner', 'photo-session', 'video-personaje', 'juego', 'transition'].includes(screen)
  const volverA = (destino) => {
    setVolverAbierto(false)
    if (destino === 'intro') { reset(); return }
    setPersonaje(null)
    if (destino === 'invitados') setInvitado(null)
    go(destino)
  }

  return (
    <div className={`app${conVolver ? ' app--con-volver' : ''}${nav ? ' app--nav-adulto' : ''}`}>
      <div className="corner-hit-right" onClick={cornerTapRight} aria-hidden />

      {nav && !nav.propia && (
        <NavAdulto
          onInicio={inicio}
          volver={nav.volver}
          onVolver={nav.volver ? () => volverAdulto(nav.volver.destino) : null}
        />
      )}

      {conVolver && !volverAbierto && (
        <button className="volver-btn" type="button" onClick={() => setVolverAbierto(true)} aria-label="Volver atrás">
          ←
        </button>
      )}
      {volverAbierto && (
        <div className="volver-hoja" role="dialog" aria-label="Volver atrás">
          <p>¿A dónde volvemos?</p>
          {screen !== 'invitados' && screen !== 'spinner' && (
            <button className="cta" onClick={() => volverA('spinner')}>🎡 Volver a la ruleta</button>
          )}
          {screen !== 'invitados' && (
            <button className="cta" onClick={() => volverA('invitados')}>{CABINA_ADULTO ? '👥 Elegir otro invitado' : '🧒 Elegir otro niño'}</button>
          )}
          <button className="cta" onClick={() => volverA('intro')}>🏠 Volver al inicio</button>
          <button className="cta ghost" onClick={() => setVolverAbierto(false)}>Seguir aquí ✖</button>
        </div>
      )}

      {/* Botón mute flotante — siempre visible excepto en intro */}
      {screen !== 'intro' && MUSIC_ENABLED && (
        <button
          className="mute-btn"
          onClick={() => setMuted((m) => !m)}
          aria-label={muted ? 'Activar música' : 'Silenciar música'}
        >
          {muted ? '🔇' : '🎵'}
        </button>
      )}

      {gestion && (
        <GestionInvitados
          list={invitadosList}
          onSave={updateInvitados}
          onClose={() => setGestion(false)}
        />
      )}

      {screen === 'intro' && (
        <Intro
          onStart={() => {
            startMusic()
            setTrasInvitados('spinner')
            if (isAdulto) setInvitado('')
            go(isBabyShower ? 'prediccion' : isAdulto ? 'juego' : 'invitados')
          }}
          onAnimador={() => go('animador')}
          onRevista={() => {
            startMusic()
            setInvitado('')
            go('revista-titular')
          }}
          onGrupal={(cfg) => {
            // Sin lista de invitados y sin detector de caras: la foto es de todos y el
            // detector son 9 MB para encontrar UNA cara.
            startMusic()
            setInvitado('')
            setGrupalFoto(null)
            setGrupalCfg(cfg || CONFIG.grupal)
            setGrupalDesde('intro')
            go('grupal-capturar')
          }}
          onAsomate={() => {
            // Empieza a cargar el detector de caras ahora (9 MB, una vez por carga del kiosco).
            // Si no llega a tiempo o falla, la foto se ajusta con la guía y los mandos.
            prepararDetector(BASE).catch(() => {})
            startMusic()
            setAsomateElenco([])
            setAsomateFotos([])
            setAsomateHeroe(null)
            setTrasInvitados('asomate-elegir')
            // Un cumpleaños de adulto no tiene lista de niños: se elige la figura directo.
            if (isAdulto) {
              setInvitado('')
              go('asomate-elegir')
            } else {
              go('invitados')
            }
          }}
        />
      )}
      {screen === 'prediccion' && isBabyShower && (
        <PredictionScreen
          onDone={(value) => {
            setPrediction(value)
            setInvitado(value.guest_name)
            go('juego')
          }}
        />
      )}
      {screen === 'invitados' && (
        <ListaInvitados
          invitados={invitadosList}
          etiqueta={trasInvitados === 'asomate-elegir'
            ? 'Elegir personaje 🦸'
            : PERSONAJES.length ? 'Toca para girar la ruleta 🎉' : 'Toca para tu foto 📸'}
          onStart={(nombre) => {
            setInvitado(nombre)
            // Asomate tambien pasa por aca: sin invitado el diploma salia a nombre de
            // "Invitado" y sin personaje, y la foto entraba a la galeria como foto.png,
            // sin dueno. Un toque mas, y el recuerdo queda con nombre.
            // Una temática sin personajes (Fiestas Patrias, 26-09) no tiene ruleta: con cero personajes el Spinner
            // quedaba trabado (ángulo 360/0 y personaje indefinido). Se pasa directo a la cámara.
            go(trasInvitados === 'spinner' && !PERSONAJES.length ? 'capture' : trasInvitados)
          }}
        />
      )}
      {screen === 'spinner' && (
        <Spinner
          onDone={(p) => {
            setPersonaje(p)
            // precarga el PNG transparente del personaje (si existe) ya mismo:
            // para cuando el invitado llegue a Preview (tras video+transición+captura)
            // normalmente ya está listo, sin bloquear nada si no llega a tiempo.
            preloadCharPng(p.name)
            go(THEME_FLOW.afterSpinner(p.name))
          }}
        />
      )}
      {screen === 'photo-session' && (
        <PhotoSessionVideo
          invitado={invitado}
          onDone={() => go('video-personaje')}
        />
      )}
      {screen === 'video-personaje' && personaje && (
        <VideoPersonaje
          personaje={personaje}
          invitado={invitado}
          onDone={() => go(THEME_FLOW.afterCharacter(personaje.name))}
        />
      )}
      {screen === 'juego' && isAdulto && (
        <JuegoCopos
          config={{ kind: 'copos', seconds: 20, label: CABINA_ADULTO.juego.label, emojis: CABINA_ADULTO.juego.emojis }}
          invitado=""
          personaje={null}
          onDone={(score) => {
            setGameScore(Number.isFinite(score) ? score : 0)
            go('frase-adulto')
          }}
        />
      )}
      {screen === 'frase-adulto' && isAdulto && (
        <FraseAdulto
          onElegir={(frase) => {
            setFraseAdulto(frase)
            // Cambiar la frase no obliga a repetir la foto (revisión B, CX-19).
            go(photo ? 'preview-adulto' : 'capture')
          }}
          onCancel={inicio}
        />
      )}
      {screen === 'animador' && CABINA_ADULTO && (
        <Animador
          nombre={nombreEvento()}
          edad={CONFIG.edad}
          clave={STORAGE_KEY + '_animador'}
          apagados={CONFIG.animadorApagados}
          baseImagenes={BASE + 'themes/' + THEME_SLUG + '/animador/'}
          voces={CONFIG.vocesAnimador}
          invitados={invitadosList.map((i) => ({ name: i?.name, g: i?.g })).filter((i) => typeof i.name === 'string' && i.name.trim())}
          onSalir={inicio}
          onFotoGrupal={CONFIG.grupal ? () => {
            setInvitado('')
            setGrupalFoto(null)
            setGrupalCfg(CONFIG.grupal)
            setGrupalDesde('animador')
            go('grupal-capturar')
          } : null}
        />
      )}
      {screen === 'revista-titular' && CABINA_ADULTO?.revista && (
        <FraseAdulto
          titulo="Elige el titular"
          sub="Va en la portada, debajo de la foto de los dos."
          opciones={CABINA_ADULTO.revista.titulares}
          sinTexto="Solo la portada, sin titular"
          onElegir={(titular) => {
            setTitularRevista(titular)
            go(photo ? 'revista-preview' : 'revista-capturar')
          }}
          onCancel={inicio}
        />
      )}
      {screen === 'revista-capturar' && CABINA_ADULTO?.revista && (
        <Capture
          onCancel={isAdulto ? inicio : undefined}
          onCapture={(dataUrl) => {
            setPhoto(dataUrl)
            go('revista-preview')
          }}
        />
      )}
      {screen === 'revista-preview' && CABINA_ADULTO?.revista && photo && (
        <PreviewRevista
          photo={photo}
          titular={titularRevista}
          onRetry={() => {
            setPhoto(null)
            go('revista-capturar')
          }}
          onOtroTitular={() => go('revista-titular')}
          onInicio={inicio}
          onSave={(composed) => {
            setResult(composed)
            go('qr')
          }}
        />
      )}
      {screen === 'preview-adulto' && isAdulto && photo && (
        <PreviewAdulto
          photo={photo}
          bgRef={bgRef}
          frase={fraseAdulto}
          score={gameScore}
          onRetry={() => {
            setPhoto(null)
            go('capture')
          }}
          onOtraFrase={() => go('frase-adulto')}
          onInicio={inicio}
          onSave={(composed) => {
            setResult(composed)
            go('qr')
          }}
        />
      )}
      {screen === 'juego' && !isAdulto && (
        isBabyShower ? (
          <JuegoCopos
            config={{ kind: 'copos', seconds: 15, label: '¡Atrapa los chupetes!', emojis: ['🍼'] }}
            invitado={invitado}
            personaje={null}
            onDone={(score) => {
              setGameScore(Number.isFinite(score) ? score : 0)
              go('prediction-save')
            }}
          />
        ) : (
          <Juego
            invitado={invitado}
            personaje={personaje}
            onDone={() => go(THEME_FLOW.afterGame())}
          />
        )
      )}
      {screen === 'prediction-save' && isBabyShower && prediction && (
        <PredictionSave
          prediction={prediction}
          score={gameScore}
          onDone={finishPredictionSave}
        />
      )}
      {screen === 'transition' && (
        <TransicionWow invitado={invitado} personaje={personaje} onDone={() => go('capture')} />
      )}
      {screen === 'capture' && (
        <Capture
          onCancel={isAdulto ? inicio : undefined}
          onCapture={(dataUrl) => {
            setPhoto(dataUrl)
            go(isBabyShower ? 'prediction-reveal' : isAdulto ? 'preview-adulto' : (REVELACION_VIDEO ? 'revelacion' : 'preview'))
          }}
        />
      )}
      {screen === 'revelacion' && <Revelacion invitado={invitado} onDone={() => go('preview')} />}
      {screen === 'prediction-reveal' && isBabyShower && prediction && (
        <PredictionReveal
          photo={photo}
          bgRef={bgRef}
          prediction={prediction}
          score={gameScore}
          onRetry={() => {
            setPhoto(null)
            go('capture')
          }}
          onDone={(composed) => {
            setResult(composed)
            go('qr')
          }}
        />
      )}
      {screen === 'preview' && (
        <Preview
          photo={photo}
          bgRef={bgRef}
          invitado={invitado}
          personaje={personaje}
          onRetry={() => {
            setPhoto(null)
            go('capture')
          }}
          onSave={(composed) => {
            setResult(composed)
            go('qr')
          }}
        />
      )}
      {/* Asomate y se el heroe. Es un camino APARTE: no toca la ruleta, el juego ni el
          recorrido de siempre. Reutiliza Capture y QRScreen, asi que la foto se sube,
          se descarga por QR y termina en la despedida igual que cualquier otra. */}
      {screen === 'asomate-elegir' && (
        <AsomateElegir
          onDone={(elenco) => {
            setAsomateElenco(elenco)
            setAsomateFotos([])
            go('asomate-capturar')
          }}
          onCancel={isAdulto ? inicio : () => go('intro')}
        />
      )}
      {screen === 'asomate-capturar' && asomateElenco.length > 0 && (
        <>
          {/* Se fotografia de a un nino por vez. La alternativa —una sola foto de los tres
              y repartirla en franjas— exige que se queden quietos y en orden, y basta que
              uno se corra para que su cara termine en el hueco del de al lado. */}
          {asomateElenco.length > 1 && (
            <p className="asomate-turno-aviso">
              Le toca a {asomateElenco[asomateFotos.length]?.emoji}{' '}
              <strong>{asomateElenco[asomateFotos.length]?.nombre}</strong>
              {' '}· {asomateFotos.length + 1} de {asomateElenco.length}
            </p>
          )}
          <Capture
          onCancel={isAdulto ? inicio : undefined}
            key={asomateFotos.length}
            guia={asomateElenco[asomateFotos.length]}
            onCapture={(dataUrl) => {
              const fotos = [...asomateFotos, dataUrl]
              setAsomateFotos(fotos)
              if (fotos.length >= asomateElenco.length) go('asomate-preview')
            }}
          />
        </>
      )}
      {screen === 'asomate-preview' && asomateElenco.length > 0 && (
        <AsomatePreview
          elenco={asomateElenco}
          fotos={asomateFotos}
          invitado={invitado}
          onRetry={() => { setAsomateFotos([]); go('asomate-capturar') }}
          onSave={(compuesta, heroe) => { setResult(compuesta); setAsomateHeroe(heroe); go('qr') }}
        />
      )}
      {screen === 'grupal-capturar' && (
        <>
          <AvisoAcostar />
          <Capture
          onCancel={isAdulto ? inicio : undefined}
            onCapture={(dataUrl) => {
              setGrupalFoto(dataUrl)
              go('grupal-preview')
            }}
          />
        </>
      )}
      {screen === 'grupal-preview' && grupalFoto && (
        <GrupalPreview
          foto={grupalFoto}
          config={grupalCfg || CONFIG.grupal}
          onRetry={() => { setGrupalFoto(null); go('grupal-capturar') }}
          onSave={(compuesta) => { setResult(compuesta); go('qr') }}
        />
      )}
      {screen === 'qr' && (
        <QRScreen
          imageDataUrl={result}
          invitado={invitado}
          archivarComo={grupalFoto ? 'grupal-' + (nombreEvento() || 'fiesta') : null}
          isBabyShower={isBabyShower}
          // En un cumpleaños de adulto no hay diploma: el recuerdo ya va impreso en la foto.
          onDiploma={isAdulto ? null : () => go('diploma')}
          onDone={() => go('farewell')}
        />
      )}
      {screen === 'diploma' && (
        /* En Asomate el personaje no sale de la ruleta sino del hueco elegido:
           sin esto el diploma se dibujaba sin imagen y a nombre de "Invitado". */
        <DiplomaScreen
          invitado={invitado}
          personaje={personaje || personajeDeAsomate(asomateElenco)}
          heroe={asomateHeroe}
          prediction={prediction}
          score={gameScore}
          onDone={() => go('farewell')}
        />
      )}
      {screen === 'farewell' && (
        <VideoScreen
          src={urlDeVideo(CONFIG.videos.despedida)}
          skipLabel="Terminar"
          finale
          onDone={isAdulto ? inicio : reset}
        />
      )}
    </div>
  )
}

function PredictionScreen({ onDone }) {
  const [value, setValue] = useState({ guest_name: '', parecido: '', peso: '', fecha: '' })
  const [touched, setTouched] = useState(false)
  const submissionTokenRef = useRef('')
  if (!submissionTokenRef.current) submissionTokenRef.current = createPredictionSubmissionToken()

  const choose = (key, option) => setValue((current) => ({ ...current, [key]: option }))
  const submit = (event) => {
    event.preventDefault()
    setTouched(true)
    if (validPrediction(value)) onDone({
      ...value,
      guest_name: value.guest_name.trim(),
      submission_token: submissionTokenRef.current,
    })
  }

  // Las tres preguntas se muestran juntas y no una por pantalla: en una fiesta
  // hay cola detras del pedestal y cada pantalla extra son dos toques mas y
  // varios segundos por invitado. Lo que si cambia es como se ven: fichas
  // grandes que se reconocen de pie y a un metro.
  const question = (key, title, kicker, orden) => (
    <fieldset className="prediction-question" style={{ '--orden': orden }}>
      <legend>
        <span className="prediction-flag">{kicker}</span>
        {title}
      </legend>
      <div className="prediction-options">
        {PREDICTION_OPTIONS[key].map((option) => {
          const elegida = value[key] === option.value
          return (
            <button
              key={option.value}
              type="button"
              className={elegida ? 'ficha is-selected' : 'ficha'}
              aria-pressed={elegida}
              onClick={() => choose(key, option.value)}
            >
              <b className="ficha__valor">{option.short || option.label}</b>
              <small className="ficha__label">{option.label}</small>
              <span className="ficha__sello" aria-hidden="true" />
            </button>
          )
        })}
      </div>
    </fieldset>
  )

  // Guirnalda de progreso. Tres banderines que se encienden al responder: en un
  // baby shower dice "te faltan dos" mucho mejor que una barra de porcentaje,
  // y ademas es el unico idioma visual que la cabina ya tiene.
  const respondidas = ['parecido', 'peso', 'fecha'].filter((key) => value[key]).length

  return (
    <section className="screen prediction-screen" style={{ backgroundImage: `url(${CONFIG.images.fondo})` }}>
      <div className="prediction-veil" />
      <div className="prediction-motas" aria-hidden="true">
        {Array.from({ length: 14 }, (unused, i) => <i key={i} style={{ '--i': i }} />)}
      </div>

      <form className="prediction-panel" onSubmit={submit}>
        <div className="prediction-guirnalda" aria-hidden="true">
          {[0, 1, 2].map((i) => (
            <span key={i} className={i < respondidas ? 'is-on' : ''} style={{ '--i': i }} />
          ))}
        </div>

        <p className="prediction-eyebrow">Una apuesta para recordar</p>
        <h1>¿Cómo imaginas al bebé?</h1>
        <p className="prediction-lead">Tres toques y listo. Tu apuesta va en tu foto y queda en el tablero de los papás.</p>

        <label className="prediction-name">
          <span>Tu nombre</span>
          <input
            value={value.guest_name}
            onChange={(event) => setValue((current) => ({ ...current, guest_name: event.target.value }))}
            maxLength={80}
            autoComplete="name"
            placeholder="Ej. Camila"
          />
        </label>

        {question('parecido', '¿A quién se parecerá?', '01', 1)}
        {question('peso', '¿Cuánto pesará?', '02', 2)}
        {question('fecha', '¿Cuándo llegará?', '03', 3)}

        {touched && !validPrediction(value) && (
          <p className="prediction-error" role="alert">Falta tu nombre o alguna respuesta.</p>
        )}
        <button className="cta prediction-submit" type="submit">Sellar mi apuesta</button>
      </form>
    </section>
  )
}

function PredictionSave({ prediction, score, onDone }) {
  const [attempt, setAttempt] = useState(0)
  const [error, setError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    let alive = true
    setError('')
    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
      setError('No hay conexión. Revisa la red del quiosco y vuelve a intentar.')
      return () => controller.abort()
    }
    fetch(CONFIG.predictionEndpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      cache: 'no-store',
      signal: controller.signal,
      body: JSON.stringify({ ...prediction, puntaje_juego: score, party: PARTY_SLUG }),
    })
      .then(async (response) => {
        const data = await response.json().catch(() => null)
        if (!response.ok || !data?.ok) throw new Error(data?.error || 'save_failed')
      })
      .then(() => { if (alive) onDone() })
      .catch((saveError) => {
        if (!alive || saveError?.name === 'AbortError') return
        setError(saveError?.message === 'rate_limited'
          ? 'Se hicieron muchos intentos seguidos. Espera un momento y vuelve a probar.'
          : 'No pudimos guardar la predicción. La foto no comenzará hasta que quede segura.')
      })
    return () => { alive = false; controller.abort() }
  }, [attempt, onDone, prediction, score])

  const etiquetas = predictionLabels(prediction)

  return (
    <section className="screen prediction-saving">
      <div className="prediction-saving__aura" aria-hidden="true" />
      {error ? (
        <div className="prediction-saving__panel is-error" role="alert">
          <p className="prediction-eyebrow">Tu apuesta sigue aquí</p>
          <h1>No se pudo guardar todavía</h1>
          <p>{error}</p>
          <button className="cta" onClick={() => setAttempt((value) => value + 1)}>Reintentar guardado</button>
        </div>
      ) : (
        <div className="prediction-saving__panel">
          <p className="prediction-eyebrow">Predicción lista</p>
          <h1>Sellando tu apuesta…</h1>

          {/* La espera es un POST y puede durar 200 ms o tres segundos. En vez
              de un spinner que no dice nada, se le muestra al invitado LO QUE
              acaba de apostar: si la red se demora, mira sus tres respuestas
              en vez de mirar puntitos. Y si vuelve al instante, la tarjeta ya
              estaba ahi y no alcanza a verse un parpadeo. */}
          <div className="boleto" aria-hidden="true">
            <p className="boleto__nombre">{prediction.guest_name}</p>
            <ul className="boleto__lineas">
              <li><span>Se parecerá</span><b>{etiquetas.parecido}</b></li>
              <li><span>Pesará</span><b>{etiquetas.peso}</b></li>
              <li><span>Llegará</span><b>{etiquetas.fecha}</b></li>
            </ul>
            <span className="boleto__lacre" />
          </div>

          <p className="sr-only">{predictionSummary(prediction)}</p>
          <div className="prediction-saving__dots" aria-label="Guardando"><i /><i /><i /></div>
        </div>
      )}
    </section>
  )
}

function composePredictionImage(bgImg, photoImg, prediction, score) {
  const W = bgImg?.naturalWidth || 1080
  const H = bgImg?.naturalHeight || 1920
  const canvas = document.createElement('canvas')
  canvas.width = W
  canvas.height = H
  const ctx = canvas.getContext('2d')
  if (bgImg) ctx.drawImage(bgImg, 0, 0, W, H)
  else { ctx.fillStyle = cssVar('--bg-light1', '#fff3f7'); ctx.fillRect(0, 0, W, H) }

  const geometry = getSquarePhotoGeometry(CONFIG.frameBox, W, H)
  ctx.save()
  roundedSquarePath(ctx, geometry.photoLeft, geometry.photoTop, geometry.photoSide, W * 0.008)
  ctx.clip()
  const cropSide = Math.min(photoImg.width, photoImg.height)
  ctx.drawImage(
    photoImg,
    (photoImg.width - cropSide) / 2,
    (photoImg.height - cropSide) / 2,
    cropSide,
    cropSide,
    geometry.photoLeft,
    geometry.photoTop,
    geometry.photoSide,
    geometry.photoSide,
  )
  ctx.restore()
  roundedSquarePath(ctx, geometry.photoLeft, geometry.photoTop, geometry.photoSide, W * 0.008)
  ctx.lineWidth = Math.max(3, W * 0.006)
  ctx.strokeStyle = 'rgba(255,255,255,.92)'
  ctx.stroke()
  if (THEME_LABEL) drawThemeRibbon(ctx, geometry.cx, geometry.top, geometry.side, W)

  /* La ficha de la apuesta.
   *
   * Va MAS ABAJO que antes (0.69 -> 0.742, unos 100 px en un lienzo de 1920):
   * arriba tapaba el borde inferior del marco y parte de la foto, que es
   * justamente lo que el invitado quiere ver.
   *
   * Y va como marca de agua, no como tarjeta: antes era blanco al 91% con
   * sombra, o sea un sticker pegado encima de la decoracion que el cliente
   * pago. Ahora es un cristal translucido con filo claro; la escena se ve por
   * detras y el texto sigue leyendose porque la tinta es oscura y llena.
   *
   * El limite inferior no es libre: la marca de agua de CumpleClick arranca en
   * 0.927 (ver drawBrandWatermark), asi que el panel cierra en 0.925 para no
   * pisarla.
   *
   * Esto vale para TODAS las tematicas de baby shower: la funcion es una sola y
   * lee CONFIG.frameBox, no tiene nada escrito por tema.
   */
  const labels = predictionLabels(prediction)
  const panelX = W * 0.075
  const panelY = H * 0.742
  const panelW = W * 0.85
  const panelH = H * 0.183
  ctx.save()
  ctx.fillStyle = 'rgba(255,255,255,.66)'
  roundRectPath(ctx, panelX, panelY, panelW, panelH, W * 0.045)
  ctx.fill()
  ctx.lineWidth = Math.max(2, W * 0.0035)
  ctx.strokeStyle = 'rgba(255,255,255,.72)'
  ctx.stroke()
  ctx.restore()
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.fillStyle = cssVar('--dark1', '#38244f')
  ctx.font = `800 ${Math.round(W * 0.052)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText(`La predicción de ${prediction.guest_name}`, W / 2, panelY + panelH * 0.18)
  ctx.font = `700 ${Math.round(W * 0.034)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText(`Se parecerá: ${labels.parecido}`, W / 2, panelY + panelH * 0.40)
  ctx.fillText(`Peso: ${labels.peso}`, W / 2, panelY + panelH * 0.58)
  ctx.fillText(`Llegará: ${labels.fecha}`, W / 2, panelY + panelH * 0.76)
  ctx.fillStyle = cssVar('--pink', '#8c5de8')
  ctx.font = `800 ${Math.round(W * 0.037)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText(`${Number.isFinite(score) ? score : 0} puntos en Atrapa los chupetes`, W / 2, panelY + panelH * 0.91)
  drawBrandWatermark(ctx, W, H)
  return exportarFoto(canvas)
}

function PredictionReveal({ photo, bgRef, prediction, score, onRetry, onDone }) {
  const [composed, setComposed] = useState(null)
  const [failed, setFailed] = useState(false)
  const confettiRef = useRef(null)

  useEffect(() => {
    if (!photo) return undefined
    let alive = true
    const image = new Image()
    image.onload = async () => {
      await Promise.all([ensureCanvasFonts(), preloadBrandLogo()])
      if (!alive) return
      try {
        setComposed(composePredictionImage(bgRef.current, image, prediction, score))
        burstConfetti(confettiRef.current, { duration: 2300, count: 150 })
      } catch {
        setFailed(true)
      }
    }
    image.onerror = () => setFailed(true)
    image.src = photo
    return () => { alive = false }
  }, [photo, bgRef, prediction, score])

  const saveAndContinue = () => {
    if (!composed) return
    const link = document.createElement('a')
    link.href = composed
    link.download = `prediccion-${prediction.guest_name}-${Date.now()}.${extensionDe(composed)}`
    document.body.appendChild(link)
    link.click()
    link.remove()
    onDone(composed)
  }

  return (
    <section className={composed ? 'screen prediction-reveal is-listo' : 'screen prediction-reveal'}>
      <div className="prediction-reveal__headline">
        <p className="prediction-eyebrow">Así imaginas el gran día</p>
        <h1>¡Predicción revelada!</h1>
      </div>

      {/* La foto compuesta llegaba y aparecia, sin mas. Es el momento de mayor
          pago del recorrido —el invitado lleva un minuto esperando verse— y se
          resolvia como cargar una imagen. Ahora entra girando desde el canto,
          como una foto que alguien da vuelta sobre la mesa, y un destello la
          recorre una sola vez al asentarse. Una vez: repetirlo lo convierte en
          un banner publicitario. */}
      <div className="revelado">
        {composed ? (
          <>
            <img src={composed} alt={`Predicción de ${prediction.guest_name}`} />
            <span className="revelado__brillo" aria-hidden="true" />
          </>
        ) : (
          <div className="revelado__espera">
            <span className="revelado__marco" aria-hidden="true" />
            <p>{failed ? 'No pudimos preparar la imagen.' : 'Revelando tu predicción…'}</p>
          </div>
        )}
      </div>

      <div className="prediction-reveal__actions">
        <button className="cta ghost" onClick={onRetry}>Repetir foto</button>
        <button className="cta" disabled={!composed} onClick={saveAndContinue}>Guardar y ver mi QR</button>
      </div>
      <canvas ref={confettiRef} className="confetti-canvas" />
    </section>
  )
}

/* ============================================================
   1-B) LISTA INVITADOS — muestra quiénes vinieron + bienvenida
   ============================================================ */
function ListaInvitados({ invitados, onStart, etiqueta = 'Toca para girar la ruleta 🎉' }) {
  const [selected, setSelected] = useState(null)
  const [welcome, setWelcome] = useState(null)
  const [readyToSpin, setReadyToSpin] = useState(false)
  const advanceTimer = useRef(null)
  const welcomeVideoRef = useRef(null)
  // Para saber si el video sigue avanzando cuando vence el temporizador.
  const welcomeProgress = useRef({ t: -1, desde: 0 })

  useEffect(() => () => clearTimeout(advanceTimer.current), [])

  // Red de seguridad: normalmente avanza `onEnded` del video. Este timer solo
  // cubre el caso de un video que ni termina ni falla. Antes era un valor fijo
  // de 5.2s, lo que CORTABA cualquier bienvenida más larga (la intro inmersiva
  // de Reino de Hielo dura 14s y se veía apenas un tercio). Ahora se reajusta
  // con la duración real en cuanto el navegador lee los metadatos.
  //
  // Y cuando vence, ANTES de cortar mira el video: si sigue avanzando (una
  // tablet lenta que arrancó tarde o se trabó un momento) le da el tiempo que le
  // falta, hasta un tope. En la Tab A7 la bienvenida de spidey arrancaba con
  // retraso y el temporizador la cortaba a los 7,1 s, con Spin a media frase
  // (Luis, 2026-09-10). Solo un video que no avanza se abandona.
  const WELCOME_TOPE_MS = 45000
  const scheduleAdvance = (ms) => {
    clearTimeout(advanceTimer.current)
    if (!welcomeProgress.current.desde) welcomeProgress.current.desde = Date.now()
    advanceTimer.current = setTimeout(() => {
      const v = welcomeVideoRef.current
      const avanzo = v && !v.ended && !v.paused && v.currentTime > welcomeProgress.current.t + 0.05
      const dentroDelTope = Date.now() - welcomeProgress.current.desde < WELCOME_TOPE_MS
      if (avanzo && dentroDelTope && Number.isFinite(v.duration)) {
        welcomeProgress.current.t = v.currentTime
        scheduleAdvance(Math.max(800, (v.duration - v.currentTime) * 1000 + 600))
        return
      }
      setWelcome(null)
      setReadyToSpin(true)
    }, ms)
  }

  // Nombre → video de bienvenida → al terminar, pantalla de "toca para girar"
  // (el invitado arranca la ruleta con su propio toque).
  const pick = (name, g) => {
    // Se alterna por selección: video de pista, video clásico, y así
    // sucesivamente. El segundo solo se ofrece cuando el asset existe.
    const useAlternateVideo = Boolean(WELCOME_VIDEO_ALT) && takeWelcomeVideoTurn() % 2 === 0
    setSelected(name)
    setWelcome({
      name,
      g,
      src: useAlternateVideo ? WELCOME_VIDEO_ALT : WELCOME_VIDEO_PRIMARY,
      isAlternateVideo: useAlternateVideo,
    })
    // Margen amplio hasta conocer la duración; se ajusta en onLoadedMetadata.
    scheduleAdvance(REDUCE_MOTION ? 1200 : 20000)
  }

  const ninas = invitados.filter((i) => i.g === 'f')
  const varones = invitados.filter((i) => i.g === 'm')

  const renderGroup = (titulo, arr) =>
    arr.length > 0 && (
      <>
        <p className="invitados-group">{titulo}</p>
        {arr.map(({ name, g }) => (
          <button
            key={name}
            className={`invitado-item ${selected === name ? 'checked' : ''}`}
            onClick={() => pick(name, g)}
          >
            <span className="check">{selected === name ? '✓' : '○'}</span>
            <span>{name}</span>
          </button>
        ))}
      </>
    )

  const skipWelcome = () => {
    clearTimeout(advanceTimer.current)
    setWelcome(null)
    setReadyToSpin(true)
  }

  return (
    <section className="screen invitados-list">
      {welcome && (
        <div className={`welcome-popup${welcome.isAlternateVideo ? ' welcome-popup--personalized-video' : ''}`} onClick={skipWelcome}>
          {welcome.isAlternateVideo && <div className="welcome-video-label-mask" aria-hidden="true" />}
          <h2>{welcome.g === 'f' ? '¡Bienvenida!' : '¡Bienvenido!'}</h2>
          <p className="welcome-name">{welcome.name}</p>
          <div className="welcome-car3d" aria-hidden="true">
            {REDUCE_MOTION ? (
              <span className="welcome-car3d-emoji">🏎️</span>
            ) : (
              <video
                className="welcome-car3d-video"
                src={welcome.src}
                autoPlay
                /* Sin muted: la bienvenida ahora trae voces (Spidey, 2026-09-02)
                   y llegaba muda al kiosco. El invitado ya tocó su nombre, así
                   que el autoplay con sonido está permitido; la música de fondo
                   va a 0.15 y no compite. */
                playsInline
                ref={welcomeVideoRef}
                onLoadedMetadata={(e) => {
                  // Ya se conoce cuánto dura: el watchdog se ajusta para no
                  // cortar bienvenidas largas ni esperar de más en las cortas.
                  const dur = Number(e.currentTarget?.duration)
                  welcomeProgress.current = { t: -1, desde: Date.now() }
                  if (Number.isFinite(dur) && dur > 0) {
                    scheduleAdvance(Math.min(30000, dur * 1000 + 600))
                  }
                }}
                onEnded={skipWelcome}
                onError={() => {
                  // Si el video alternativo faltara al desplegar, el kiosco
                  // conserva el saludo original en vez de dejar una pantalla vacía.
                  if (welcome.isAlternateVideo) {
                    setWelcome((current) => current && ({
                      ...current,
                      src: BASE + 'welcome-car.mp4',
                      isAlternateVideo: false,
                    }))
                  } else {
                    skipWelcome()
                  }
                }}
              />
            )}
          </div>
        </div>
      )}
      {readyToSpin && (
        <div className="spin-ready-popup">
          <p className="spin-ready-emoji pulse">🎡</p>
          <h2>¡{selected}, es tu turno!</h2>
          <button className="cta pulse" onClick={() => onStart(selected)}>
            {etiqueta}
          </button>
        </div>
      )}
      <div className="invitados-header">
        <h2>¿Quién se toma la foto?</h2>
        <p>Elige tu nombre 🎉</p>
      </div>
      <div className="invitados-scroll">
        {/* En un cumpleaños de adulto: mujeres y hombres, nunca niñas y varones. */}
        {renderGroup(CABINA_ADULTO ? 'Mujeres' : 'Niñas', ninas)}
        {renderGroup(CABINA_ADULTO ? 'Hombres' : 'Varones', varones)}
      </div>
      {!welcome && !readyToSpin && selected && (
        <div className="selected-hint">
          <span className="selected-hint-emoji">🏎️</span>
          <span>¡{selected} es tu turno!</span>
        </div>
      )}
      {!welcome && !readyToSpin && !selected && (
        <div className="selected-hint">
          <span className="selected-hint-emoji">👆</span>
          <span>Elige tu nombre para empezar</span>
        </div>
      )}
    </section>
  )
}

/* ============================================================
   GESTIÓN DE INVITADOS — agregar / eliminar (overlay)
   ============================================================ */
function GestionInvitados({ list, onSave, onClose }) {
  const [items, setItems] = useState(list)
  const [nombre, setNombre] = useState('')
  const [genero, setGenero] = useState('f')

  const add = () => {
    const n = nombre.trim()
    if (!n) return
    if (items.some((i) => i.name.toLowerCase() === n.toLowerCase())) {
      setNombre('')
      return
    }
    setItems((arr) => [...arr, { name: n, g: genero }])
    setNombre('')
  }
  const remove = (name) => setItems((arr) => arr.filter((i) => i.name !== name))

  const guardar = () => {
    onSave(items)
    onClose()
  }

  const ninas = items.filter((i) => i.g === 'f')
  const varones = items.filter((i) => i.g === 'm')

  const grupo = (titulo, arr) => (
    <>
      <p className="gestion-group">{titulo} ({arr.length})</p>
      {arr.length === 0 && <p className="gestion-empty">— sin invitados —</p>}
      {arr.map(({ name }) => (
        <div key={name} className="gestion-item">
          <span>{name}</span>
          <button className="gestion-del" onClick={() => remove(name)} aria-label={`Eliminar ${name}`}>
            ✕
          </button>
        </div>
      ))}
    </>
  )

  return (
    <div className="gestion">
      <div className="gestion-head">
        <h2>Gestión de invitados</h2>
        <p>{items.length} en total</p>
      </div>

      <div className="gestion-add">
        <input
          className="gestion-input"
          type="text"
          placeholder="Nombre del invitado"
          value={nombre}
          onChange={(e) => setNombre(e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && add()}
        />
        <div className="gestion-gen">
          <button
            className={`gen-btn ${genero === 'f' ? 'on' : ''}`}
            onClick={() => setGenero('f')}
          >
            {CABINA_ADULTO ? '👩 Mujer' : '👧 Niña'}
          </button>
          <button
            className={`gen-btn ${genero === 'm' ? 'on' : ''}`}
            onClick={() => setGenero('m')}
          >
            {CABINA_ADULTO ? '👨 Hombre' : '👦 Varón'}
          </button>
        </div>
        <button className="cta gestion-addbtn" onClick={add}>
          ＋ Agregar
        </button>
      </div>

      <div className="gestion-scroll">
        {grupo(CABINA_ADULTO ? 'Mujeres' : 'Niñas', ninas)}
        {grupo(CABINA_ADULTO ? 'Hombres' : 'Varones', varones)}
      </div>

      <div className="gestion-foot">
        <button className="cta ghost" onClick={onClose}>
          Cancelar
        </button>
        <button className="cta" onClick={guardar}>
          💾 Guardar
        </button>
      </div>
    </div>
  )
}

/* ============================================================
   1-C) SPINNER — ruleta gira personajes Disney
   ============================================================ */
// Cuántas veces puede girar un niño antes de que la ruleta le pregunte qué personaje quiere.
// En la fiesta del 13-sep giraban y giraban buscando a uno en particular (Luis, 2026-09-15).
const RULETA_MAX_GIROS = 3

function Spinner({ onDone }) {
  const [winner, setWinner] = useState(null)
  // Cada reintento incrementa spinId y relanza el efecto del giro.
  const [spinId, setSpinId] = useState(0)
  const giros = spinId + 1
  const [eligiendo, setEligiendo] = useState(false)
  const rotRef = useRef(null)
  // Rotación acumulada: el reintento gira HACIA ADELANTE desde donde quedó la
  // rueda; si el giro partiera de 0 otra vez se vería rebobinar de golpe.
  const baseRot = useRef(0)
  const autoRef = useRef(null)
  const n = PERSONAJES.length
  const angle = 360 / n
  // se elige el GANADOR una sola vez; la rueda gira para dejarlo bajo la flecha
  const winIdx = useRef(selectSpinnerWinnerIndex(PERSONAJES, {
    themeSlug: THEME_SLUG,
    search: location.search,
    hostname: location.hostname,
  }))

  useEffect(() => {
    const win = winIdx.current
    const base = baseRot.current
    // El slot win queda bajo la flecha cuando la rotación ≡ -win*angle (mod
    // 360). Cinco vueltas desde donde está la rueda, más el ajuste para caer
    // en el ganador.
    if (FERIA && REDUCE_MOTION) {
      if (rotRef.current) rotRef.current.style.setProperty('--spin', `${-win * angle}deg`)
      setWinner(PERSONAJES[win])
      autoRef.current = setTimeout(() => onDone(PERSONAJES[win]), 8000)
      return () => clearTimeout(autoRef.current)
    }
    const bruto = base + 360 * 5
    const ajuste = ((-win * angle - bruto) % 360 + 360) % 360
    const finalR = bruto + ajuste
    const dur = REDUCE_MOTION ? 600 : 3600
    const start = performance.now()
    const easeOut = (t) => 1 - Math.pow(1 - t, 3)
    let raf
    const tick = (now) => {
      const t = Math.min(1, (now - start) / dur)
      const r = base + (finalR - base) * easeOut(t)
      if (rotRef.current) rotRef.current.style.setProperty('--spin', r + 'deg')
      if (t < 1) {
        raf = requestAnimationFrame(tick)
      } else {
        baseRot.current = finalR
        setWinner(PERSONAJES[win])
        // La tarjeta de ganador trae el botón de reintento, así que se le da
        // tiempo a decidir; si nadie toca nada el flujo sigue solo — un kiosco
        // no puede quedarse pegado esperando a un niño que ya se fue.
        autoRef.current = setTimeout(() => onDone(PERSONAJES[win]), 8000)
      }
    }
    raf = requestAnimationFrame(tick)
    return () => {
      cancelAnimationFrame(raf)
      clearTimeout(autoRef.current)
    }
  }, [onDone, spinId])

  const reintentar = () => {
    clearTimeout(autoRef.current)
    winIdx.current = selectSpinnerWinnerIndex(PERSONAJES, {
      themeSlug: THEME_SLUG,
      search: location.search,
      hostname: location.hostname,
      excludeIndex: winIdx.current,
    })
    setWinner(null)
    setSpinId((id) => id + 1)
  }

  const aceptar = () => {
    clearTimeout(autoRef.current)
    onDone(winner)
  }

  // Después de RULETA_MAX_GIROS giros, en vez de girar otra vez se elige el personaje a dedo.
  // Mientras elige, el kiosco espera más (20 s) pero no para siempre: si nadie toca nada,
  // sigue con el último ganador.
  const abrirEleccion = () => {
    clearTimeout(autoRef.current)
    setEligiendo(true)
    autoRef.current = setTimeout(() => onDone(winner), 20000)
  }
  const cerrarEleccion = () => {
    clearTimeout(autoRef.current)
    setEligiendo(false)
    autoRef.current = setTimeout(() => onDone(winner), 8000)
  }
  const elegir = (p) => {
    clearTimeout(autoRef.current)
    onDone(p)
  }

  return (
    <section className={`screen spinner${CONFIG.images.roulette ? ' has-themed-background' : ''}`}>
      {eligiendo && (
        <div className="spinner-elegir" role="dialog" aria-label="Elegir personaje">
          <p className="spinner-elegir__titulo">¿Qué personaje te gustaría?</p>
          <div className="spinner-elegir__grid">
            {PERSONAJES.map((p) => (
              <button key={p.name} type="button" className="spinner-elegir__btn" onClick={() => elegir(p)}>
                <span className="spinner-elegir__emoji" aria-hidden="true">{p.emoji}</span>
                <span>{p.name}</span>
              </button>
            ))}
          </div>
          <button className="cta ghost" onClick={cerrarEleccion}>Volver a la ruleta</button>
        </div>
      )}
      <div className="spinner-wrapper">
        <div className="spinner-pointer">▼</div>
        <div className="spinner-rotator" ref={rotRef} style={{ '--spin': '0deg' }}>
          <div className="spinner-wheel-v2" />
          {PERSONAJES.map((p, i) => (
            <div
              key={i}
              className="spinner-slot-char"
              style={{
                // Radio proporcional a la rueda (--slot-radius), no px fijos.
                transform: `rotate(${i * angle}deg) translateY(calc(var(--slot-radius) * -1)) rotate(-${i * angle}deg)`,
              }}
            >
              <div className="slot-inner">
                <span className="char-emoji">{p.emoji}</span>
                <span className="char-name">{p.name}</span>
              </div>
            </div>
          ))}
        </div>
        {winner && (
          <div className="spinner-winner">
            <p className="winner-emoji" style={{ fontSize: '60px' }}>{winner.emoji}</p>
            <p className="winner-text">¡Ganador!</p>
            <h2 className="winner-name">{winner.name}</h2>
          </div>
        )}
      </div>
      {/* Los botones van FUERA del circulo del ganador. Dentro quedaban de 32 px de alto
          (el minimo tactil son 44) porque la tarjeta es redonda y no cabe nada mas, y encima
          quedaban apretados entre la rueda y el cuadro del teaser. Aca abajo mandan el ancho
          de la pantalla, no el diametro del circulo. */}
      {winner && (
        <div className="spinner-winner-actions">
          <button className="cta" onClick={aceptar}>
            ✅ ¡Me gusta!
          </button>
          {giros >= RULETA_MAX_GIROS ? (
            <button className="cta ghost" onClick={abrirEleccion}>
              🎯 Elegir mi personaje
            </button>
          ) : (
            <button className="cta ghost" onClick={reintentar}>
              🔁 Girar de nuevo
            </button>
          )}
        </div>
      )}
      {/* Mientras hay ganador el teaser estorba: se lleva el espacio que necesitan los
          botones y compite con el nombre que se acaba de revelar. */}
      {!winner && (THEME_FLOW.photoSessionTeaserVideo || THEME_FLOW.photoSessionTeaser) && THEME_FLOW.teaserLabel && (
        <div className="spinner-artist-teaser">
          {THEME_FLOW.photoSessionTeaserVideo ? (
            // Video en loop mudo: los artistas bailando mientras gira la ruleta.
            // Si el MP4 faltara en un deploy parcial, cae al poster (imagen fija).
            <video
              src={THEME_FLOW.photoSessionTeaserVideo}
              poster={THEME_FLOW.photoSessionTeaser || undefined}
              autoPlay
              loop
              muted
              playsInline
              preload="auto"
              aria-label={`${THEME_FLOW.teaserLabel} bailando`}
            />
          ) : (
            <img src={THEME_FLOW.photoSessionTeaser} alt={THEME_FLOW.teaserLabel} />
          )}
          <span className="spinner-artist-teaser__ribbon">
            {THEME_FLOW.teaserLabel}
          </span>
        </div>
      )}
    </section>
  )
}

/**
 * El personaje que representa una tanda de Asomate, para el diploma.
 *
 * El diploma busca la imagen por `personaje.name` en CHAR_IMG (los JPG de la tematica),
 * asi que devuelve esa forma y no el recorte con hueco. En la grupal manda el primero:
 * el diploma es del invitado que se anoto, los demas son sus amigos.
 */
function personajeDeAsomate(elenco) {
  const primero = elenco && elenco[0]
  return primero ? { name: primero.nombre, emoji: primero.emoji } : null
}

/* ============================================================
   Asómate y sé el héroe — la cara del invitado en el cuerpo del personaje
   ============================================================ */

/**
 * Altura común a la que se dibujan TODOS los personajes de la escena.
 *
 * No basta con escalar cada uno por su propia altura: si uno es más ancho que su carril hay
 * que achicarlo, y entonces vuelve a quedar más bajo que los demás (paso con Kristoff, que
 * salía a la mitad de Olaf). Se busca primero la mayor altura que TODOS pueden alcanzar sin
 * salirse de su carril, y recién después se escala cada uno a esa altura.
 */
function alturaComunAsomate(lista, W, H, banda) {
  const total = lista.length
  const carril = (W / total) * (total === 1 ? 0.86 : 0.94)
  // `banda.alto` dice cuanto del lienzo puede ocupar la figura. El diploma pide una banda
  // mas baja que la foto: alli la escena comparte el lienzo con el titulo y el nombre, y a
  // la altura de la foto la cara del nino quedaba debajo del texto.
  let altura = H * (banda && banda.alto ? banda.alto : (total === 1 ? 0.8 : 0.62))
  for (const p of lista) {
    const g = p.personaje
    altura = Math.min(altura, (g.pies - g.arriba) * (carril / (g.der - g.izq)))
  }
  return altura
}

/**
 * Dibuja la escena: fondo, las fotos de los invitados dentro de sus óvalos, y los personajes
 * (que ya traen el hueco recortado) encima.
 *
 * La escala la manda la ALTURA DE LA FIGURA, no el hueco de la cara. Escalando por el hueco
 * los cuerpos quedan de tamaños muy distintos —los personajes no comparten la proporción
 * cabeza/cuerpo: la de Elsa es el 15% de su cuerpo y la de Olaf el 28%— y uno sale al doble
 * de alto que otro. El costo es que el hueco queda de distinto tamaño según el personaje,
 * que se nota mucho menos.
 */
function componerAsomate(fondoImg, lista, titulo, opciones = {}) {
  // El lienzo mide lo que mide el fondo DE VERDAD, no lo que llegó: el CDN de Hostinger le
  // entrega a una tablet Android una copia de 800 px de ancho (2026-09-10), y con eso la foto
  // salía de 800×1422 en vez de 1080×1920.
  const W = Math.max(1080, fondoImg?.naturalWidth || 1080)
  const H = fondoImg?.naturalWidth ? Math.round((W * fondoImg.naturalHeight) / fondoImg.naturalWidth) : Math.round((W * 16) / 9)
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const ctx = c.getContext('2d')

  if (fondoImg) ctx.drawImage(fondoImg, 0, 0, W, H)

  const total = lista.length
  const banda = opciones.banda
  const alturaComun = alturaComunAsomate(lista, W, H, banda)
  const sitios = lista.map((p, i) => {
    const g = p.personaje
    const k = alturaComun / (g.pies - g.arriba)
    const ox = (W / total) * (i + 0.5) - ((g.izq + g.der) / 2) * k
    // Los pies de todos en el mismo suelo: alineando por la cara quedan flotando.
    // `opciones.suelo` viene de la temática (30-09): el piso de la escena de Navidad empieza en 0,86 del alto, y con los pies
    // en 0,8 un grupo quedaba flotando delante de la pared. Sin dato, los de siempre.
    const suelo = banda && banda.suelo ? banda.suelo : (opciones.suelo || (total === 1 ? 0.9 : 0.8))
    const oy = H * suelo - g.pies * k
    return { k, ox, oy, hx: ox + g.cx * k, hy: oy + g.cy * k, rx: g.rx * k, ry: g.ry * k }
  })

  // 1) las fotos, detrás y recortadas al óvalo
  sitios.forEach((s, i) => {
    const { foto, ajuste } = lista[i]
    ctx.save()
    ctx.beginPath()
    ctx.ellipse(s.hx, s.hy, s.rx, s.ry, 0, 0, Math.PI * 2)
    ctx.clip()
    if (foto) {
      // El mismo rectángulo que la guía de la cámara da por hecho (asomateGuia.js): si esto
      // cambiara acá y no allá, el óvalo de la cámara y el hueco dejarían de coincidir.
      const r = rectFotoEnLienzo(s, foto, ajuste || {})
      ctx.drawImage(foto, r.x, r.y, r.ancho, r.alto)
    } else {
      ctx.fillStyle = 'rgba(255,255,255,0.78)'
      ctx.fillRect(s.hx - s.rx, s.hy - s.ry, s.rx * 2, s.ry * 2)
    }
    // Sombra hacia dentro: sin esto la cara se ve pegada encima, no adentro del traje.
    ctx.shadowColor = 'rgba(0,0,0,.45)'
    ctx.shadowBlur = s.rx * 0.22
    ctx.lineWidth = s.rx * 0.18
    ctx.strokeStyle = 'rgba(0,0,0,.5)'
    ctx.beginPath()
    ctx.ellipse(s.hx, s.hy, s.rx + ctx.lineWidth / 2, s.ry + ctx.lineWidth / 2, 0, 0, Math.PI * 2)
    ctx.stroke()
    ctx.restore()
  })

  // 2) los personajes, encima. Se dibujan con las medidas ANOTADAS en themes.json (w, h), no
  // con las del archivo que llegó: el CDN le entrega a la tablet una copia achicada a 800 px
  // de ancho, y dibujándola a su tamaño natural el personaje salía más chico que su óvalo,
  // con la foto asomando por fuera del traje. Solo Spidey, de 711 px, se salvaba. (Luis lo
  // vio en la tablet el 2026-09-10; desde el escritorio no se reproducía.)
  sitios.forEach((s, i) => {
    const { png, personaje: g } = lista[i]
    if (!png) return
    const ancho = (g.w > 0 ? g.w : png.naturalWidth) * s.k
    const alto = (g.h > 0 ? g.h : png.naturalHeight) * s.k
    ctx.drawImage(png, s.ox, s.oy, ancho, alto)
  })

  // 3) El saludo de la temática en la pared libre sobre el grupo (Luis, 5-dic: con dos o tres asomados quedaba media foto de
  // pared vacía). Solo si de verdad hay espacio: con uno solo, el personaje llena el alto y no se dibuja. No va en el diploma
  // (`banda`), que tiene su propio título. `tituloConSaludo` es el renglón de abajo para cuando el saludo NO se dibujó
  // arriba (un niño solo: «¡Feliz Navidad, Sofía!»), así el saludo no sale dos veces.
  let saludoArriba = false
  const saludo = !banda && typeof opciones.saludo === 'string' ? opciones.saludo.trim() : ''
  if (saludo) {
    const techo = Math.min(...sitios.map((s, i) => s.oy + lista[i].personaje.arriba * s.k))
    const desde = H * 0.12
    const hasta = techo - H * 0.025
    const libre = hasta - desde
    if (libre >= H * 0.1) {
      // Con tres asomados la pared libre es de un tercio del alto: en un renglón el saludo quedaba chico y la pared seguía
      // vacía. Si hay alto de sobra se parte en dos renglones grandes por el espacio del medio, y se rodea de estrellas.
      const palabras = saludo.split(/\s+/)
      const corte = Math.ceil(palabras.length / 2)
      const renglones = libre >= H * 0.25 && palabras.length > 1
        ? [palabras.slice(0, corte).join(' '), palabras.slice(corte).join(' ')]
        : [saludo]
      const alto = renglones.length > 1 ? 0.36 : 0.55
      let fs = Math.min(renglones.length > 1 ? W * 0.2 : W * 0.14, libre * alto)
      ctx.save()
      const fuente = () => { ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif` }
      const ancho = () => Math.max(...renglones.map((r) => ctx.measureText(r).width))
      fuente()
      while (ancho() > W * 0.84 && fs > W * 0.05) { fs -= 2; fuente() }
      ctx.textAlign = 'center'
      ctx.textBaseline = 'middle'
      const cy = (desde + hasta) / 2
      const paso = fs * 1.02
      const ys = renglones.map((_, i) => cy + (i - (renglones.length - 1) / 2) * paso)
      ctx.lineJoin = 'round'
      ctx.shadowColor = 'rgba(0,0,0,.28)'
      ctx.shadowBlur = fs * 0.14
      ctx.shadowOffsetY = fs * 0.05
      ctx.lineWidth = fs * 0.16
      ctx.strokeStyle = '#ffffff'
      renglones.forEach((r, i) => ctx.strokeText(r, W / 2, ys[i]))
      ctx.shadowColor = 'transparent'
      ctx.fillStyle = cssVar('--accent', '#C62828')
      renglones.forEach((r, i) => ctx.fillText(r, W / 2, ys[i]))
      if (renglones.length > 1) {
        // Estrellas doradas alrededor del bloque, en el espacio que sobra arriba y abajo de los renglones.
        const media = ancho() / 2
        const arriba = ys[0] - fs * 0.62
        const abajo = ys[ys.length - 1] + fs * 0.62
        const estrellas = [
          [W / 2 - media - fs * 0.05, arriba - fs * 0.1, 0.24], [W / 2 + media + fs * 0.05, arriba + fs * 0.05, 0.18],
          [W / 2, arriba - fs * 0.32, 0.2], [W / 2 - media * 0.55, abajo + fs * 0.3, 0.16],
          [W / 2 + media * 0.6, abajo + fs * 0.24, 0.22],
        ]
        ctx.fillStyle = cssVar('--yellow', '#F4C542')
        ctx.strokeStyle = '#ffffff'
        ctx.lineWidth = fs * 0.04
        for (const [x, y, r] of estrellas) {
          if (y - fs * r < desde || y + fs * r > hasta) continue
          ctx.beginPath()
          for (let k = 0; k < 10; k++) {
            const a = -Math.PI / 2 + (k * Math.PI) / 5
            const rr = k % 2 ? fs * r * 0.45 : fs * r
            ctx.lineTo(x + rr * Math.cos(a), y + rr * Math.sin(a))
          }
          ctx.closePath()
          ctx.stroke()
          ctx.fill()
        }
      }
      ctx.restore()
      saludoArriba = true
    }
  }
  if (!saludoArriba && opciones.tituloConSaludo) titulo = opciones.tituloConSaludo

  if (titulo) {
    // Mismo panel que usa el resto del kiosco: blanco translúcido y tinta --dark1.
    const cuerpo = Math.round(W * 0.052)
    ctx.font = `800 ${cuerpo}px 'Baloo 2', system-ui, sans-serif`
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    const an = Math.min(ctx.measureText(titulo).width, W * 0.82)
    const cx = W / 2
    const cy = H * 0.9
    const px = W * 0.055
    const py = cuerpo * 0.62
    ctx.save()
    ctx.fillStyle = 'rgba(255,255,255,.66)'
    roundRectPath(ctx, cx - an / 2 - px, cy - cuerpo / 2 - py, an + px * 2, cuerpo + py * 2, W * 0.045)
    ctx.fill()
    ctx.lineWidth = Math.max(2, W * 0.0035)
    ctx.strokeStyle = 'rgba(255,255,255,.72)'
    ctx.stroke()
    ctx.restore()
    ctx.fillStyle = cssVar('--dark1', '#38244f')
    ctx.fillText(titulo, cx, cy, W * 0.82)
  }

  // El diploma dibuja su propia marca de agua: dos logos encimados se ven como un error.
  if (opciones.marca !== false) drawBrandWatermark(ctx, W, H)
  return exportarFoto(c)
}

/**
 * La FOTO GRUPAL: una sola foto con todos, dentro del marco grande del fondo `grupal`.
 *
 * Por qué no reutiliza el compositor de siempre: ese inscribe un CUADRADO dentro del marco
 * (`getSquareFrameGeometry`), que es lo correcto para una cara y lo peor posible para un
 * grupo. Acá el hueco es el rectángulo completo y la foto entra en modo "cubrir": se escala
 * por el lado que falte y se recorta el sobrante, así el marco nunca queda con franjas
 * blancas a los costados.
 *
 * `frameBox` viene medido al armar el fondo, no estimado después. Esa es la diferencia con
 * baby-rosas, donde el recuadro se midió a ojo y la foto salió chica y descentrada.
 */
function componerGrupal(fondoImg, fotoImg, caja, titulo, opciones = {}) {
  // El lienzo mide lo que mide el fondo DE VERDAD: el CDN le entrega a Android una copia de
  // 800 px y con eso todas las medidas relativas caerían en el lugar equivocado.
  const W = Math.max(1080, fondoImg?.naturalWidth || 1080)
  const H = fondoImg?.naturalWidth
    ? Math.round((W * fondoImg.naturalHeight) / fondoImg.naturalWidth)
    : Math.round((W * 16) / 9)
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const ctx = c.getContext('2d')
  if (fondoImg) ctx.drawImage(fondoImg, 0, 0, W, H)

  const hueco = {
    x: Math.round((Number(caja?.x) || 0) * W),
    y: Math.round((Number(caja?.y) || 0) * H),
    w: Math.round((Number(caja?.w) || 0) * W),
    h: Math.round((Number(caja?.h) || 0) * H),
  }

  if (fotoImg && hueco.w > 0 && hueco.h > 0) {
    // "Cubrir": se toma del original el rectángulo más grande que tenga la forma del hueco.
    const k = Math.max(hueco.w / fotoImg.naturalWidth, hueco.h / fotoImg.naturalHeight)
    const anchoUtil = hueco.w / k
    const altoUtil = hueco.h / k
    const sx = (fotoImg.naturalWidth - anchoUtil) / 2
    // Se recorta más de arriba que de abajo: en una foto de grupo lo que sobra es el techo,
    // y los pies y el piso son justo lo que no se puede perder.
    const sy = (fotoImg.naturalHeight - altoUtil) * 0.35
    ctx.save()
    ctx.beginPath()
    ctx.rect(hueco.x, hueco.y, hueco.w, hueco.h)
    ctx.clip()
    ctx.drawImage(fotoImg, sx, sy, anchoUtil, altoUtil, hueco.x, hueco.y, hueco.w, hueco.h)
    ctx.restore()
  }

  if (titulo) {
    const fs = Math.round(W * 0.05)
    ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif`
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    // `textoY` (fracción del alto) lo fija la temática cuando su fondo trae algo bajo el marco, como los personajes de
    // Navidad: el renglón va en el espacio libre entre los dos. Sin él, la posición de siempre, pegada al hueco.
    const cy = Number(opciones.textoY) > 0
      ? H * Number(opciones.textoY)
      : Math.min(H * 0.94, hueco.y + hueco.h + fs * 1.6)
    const anchoTexto = Math.min(ctx.measureText(titulo).width, W * 0.84)
    const pad = W * 0.05
    const alto = fs * 0.62
    ctx.save()
    ctx.fillStyle = 'rgba(255,255,255,.72)'
    roundRectPath(ctx, W / 2 - anchoTexto / 2 - pad, cy - fs / 2 - alto, anchoTexto + pad * 2, fs + alto * 2, W * 0.045)
    ctx.fill()
    ctx.lineWidth = Math.max(2, W * 0.0035)
    ctx.strokeStyle = 'rgba(255,255,255,.72)'
    ctx.stroke()
    ctx.restore()
    ctx.fillStyle = cssVar('--dark1', '#38244f')
    ctx.fillText(titulo, W / 2, cy, W * 0.82)
  }

  if (opciones.marca !== false) drawBrandWatermark(ctx, W, H)
  return exportarFoto(c)
}

/** El texto del pie. En grupo saluda a todos; solo, al invitado. */
function tituloAsomate(invitado, cuantos) {
  // En una feria no hay cumpleañero (26-09: salía "Tomás en el cumple de <feria>" en la foto que se lleva la gente).
  // 5-dic: tampoco el nombre de la feria: la franja de abajo ya lo imprime y «Amigos en Feria navideña» lo repetía (Luis).
  if (FERIA) return cuantos > 1 ? (invitado ? `${invitado} y sus amigos` : '¡Amigos!') : (invitado ? `¡${invitado}!` : '')
  const quien = nombreEvento()
  // En un cumpleaños de adulto la foto de todos sigue la broma de la temática: «cómplices».
  if (cuantos > 1 && CABINA_ADULTO) return quien ? `Los cómplices de ${quien}` : '¡Los cómplices!'
  if (CABINA_ADULTO) return CABINA_ADULTO.recuerdo
  if (cuantos > 1) return quien ? `El cumple de ${quien} y sus amigos` : '¡Amigos!'
  if (invitado && quien) return `${invitado} en el cumple de ${quien}`
  if (quien) return `¡Feliz cumple, ${quien}!`
  return invitado ? `¡${invitado}!` : ''
}

/**
 * Elegir cuántos se asoman y con qué personaje cada uno.
 *
 * Cada niño se fotografía por separado, por turnos. La alternativa —una sola foto de los
 * tres y repartir la imagen en franjas— exige que se queden quietos y en orden, y con niños
 * de cuatro años eso no pasa: bastaba que uno se corriera para que su cara terminara en el
 * hueco del de al lado.
 */
function AsomateElegir({ onDone, onCancel }) {
  const disponibles = CONFIG.asomate?.personajes || []
  // En un cumpleaños de adulto se asoma la pareja: parte en «Los dos».
  const [cuantos, setCuantos] = useState(CABINA_ADULTO && disponibles.length > 1 ? 2 : 1)
  const [turno, setTurno] = useState(0)   // a que nino le toca elegir
  const [elegidos, setElegidos] = useState([disponibles[0], disponibles[1], disponibles[2]])

  const cambiarCuantos = (n) => {
    setCuantos(n)
    setTurno(0)
    setElegidos((prev) => prev.map((p, i) => p || disponibles[Math.min(i, disponibles.length - 1)]))
  }
  const elegir = (indice, personaje) =>
    setElegidos((prev) => prev.map((p, i) => (i === indice ? personaje : p)))

  const listos = elegidos.slice(0, cuantos).filter(Boolean)

  return (
    <section className="screen asomate-elegir">
      <h1 className="asomate-titulo">
        {CONFIG.asomate?.titulo || '¿Con quién te quieres asomar?'}
      </h1>

      {disponibles.length > 1 && (
        <div className="asomate-cuantos" role="group" aria-label="Cuántos se asoman">
          {[1, 2, 3].map((n) => (
            <button
              key={n}
              className="cta asomate-cuantos__btn"
              aria-pressed={cuantos === n}
              onClick={() => cambiarCuantos(n)}
            >
              {n === 1 ? 'Yo solo' : n === 2 ? 'Los dos' : 'Los tres'}
            </button>
          ))}
        </div>
      )}

      {/* Un nino por vez. Mostrando los tres a la vez eran 18 tarjetas y pantalla y media
          de scroll: para elegir, un nino de cuatro anos se pierde. */}
      <div className="asomate-turno">
        {cuantos > 1 && (
          <p className="asomate-turno__quien">
            {CABINA_ADULTO ? 'Persona' : 'Niño'} {turno + 1} de {cuantos}
          </p>
        )}
        <div className="asomate-grid">
          {disponibles.map((p) => (
            <button
              key={p.clave}
              className="asomate-card"
              aria-pressed={elegidos[turno]?.clave === p.clave}
              onClick={() => elegir(turno, p)}
            >
              <img src={p.png} alt="" loading="lazy" />
              <span>
                {p.emoji} {p.nombre}
              </span>
            </button>
          ))}
        </div>
      </div>

      <div className="asomate-pie">
        <button
          className="cta ghost"
          onClick={() => (turno > 0 ? setTurno(turno - 1) : onCancel())}
        >
          ← {turno > 0 ? 'Atrás' : 'Volver'}
        </button>
        {turno + 1 < cuantos ? (
          <button className="cta" onClick={() => setTurno(turno + 1)} disabled={!elegidos[turno]}>
            {CABINA_ADULTO ? 'Siguiente persona →' : 'Siguiente niño →'}
          </button>
        ) : (
          <button className="cta" onClick={() => onDone(listos)} disabled={listos.length < cuantos}>
            {cuantos > 1 ? '📸 A las fotos' : '📸 A la foto'}
          </button>
        )}
      </div>
    </section>
  )
}

/** Compone, deja ajustar cada cara en su hueco y guarda. */
/**
 * "Pon la tablet acostada": el aviso de la foto grupal.
 *
 * El marco de la foto grupal es apaisado y la camara de una tablet de pie entrega un cuadro
 * vertical: al encajarlo sobrevive solo el 31% del alto, medido sobre una foto real de la
 * fiesta. Acostada, la camara entrega casi la forma del marco y el grupo sale grande.
 *
 * Avisa mientras la pantalla este de pie y se va solo al girarla. No bloquea la captura: con
 * el giro bloqueado —que es lo normal en una tablet de kiosco— bloquear dejaria el modo
 * inservible en plena fiesta.
 */
function AvisoAcostar() {
  const [dePie, setDePie] = useState(
    () => typeof window !== 'undefined' && window.innerHeight > window.innerWidth
  )

  useEffect(() => {
    const mirar = () => setDePie(window.innerHeight > window.innerWidth)
    window.addEventListener('resize', mirar)
    window.addEventListener('orientationchange', mirar)
    mirar()
    return () => {
      window.removeEventListener('resize', mirar)
      window.removeEventListener('orientationchange', mirar)
    }
  }, [])

  if (!dePie) return null
  return (
    <p className="grupal-acostar" role="status">
      🔄 <strong>Pon la tablet acostada</strong> para que salgan todos
    </p>
  )
}

/**
 * Vista previa de la foto de todos.
 *
 * Mucho mas simple que la de Asomate y a proposito: una foto, sin mandos. En Asomate los
 * mandos existen porque la cara tiene que caer dentro de un hueco de pocos pixeles; aca la
 * foto llena un rectangulo grande y moverla solo sirve para empeorarla.
 */
function GrupalPreview({ foto, onRetry, onSave, config = CONFIG.grupal }) {
  const [compuesta, setCompuesta] = useState(null)
  const [sinMarco, setSinMarco] = useState(false)

  useEffect(() => {
    let vivo = true
    const cargar = (src) =>
      new Promise((ok) => {
        if (!src) return ok(null)
        const i = new Image()
        i.onload = () => ok(i)
        i.onerror = () => ok(null)
        i.src = src
      })
    Promise.all([
      cargar(config?.fondo),
      cargar(foto),
      ensureCanvasFonts(),
      preloadBrandLogo(),
    ]).then(([fondo, img]) => {
      if (!vivo) return
      try {
        // `tituloAsomate(null, 2)` es el texto de grupo: "El cumple de X y sus amigos". En una feria la franja de abajo
        // ya imprime el nombre de la feria, y «Amigos en <feria>» lo repetía (Luis, 5-dic): ahí va el saludo de la
        // temática si lo tiene («¡Feliz Navidad!»).
        // Una foto que no es la principal (el pesebre) usa su propio mensaje también en las fiestas: «El cumple de X y
        // sus amigos» no dice nada del nacimiento del Niño Jesús.
        const propio = config && config !== CONFIG.grupal ? config.mensaje : ''
        const texto = propio || (FERIA && config?.mensaje) || tituloAsomate(null, 2)
        setCompuesta(componerGrupal(fondo, img, config?.frameBox, texto, { textoY: config?.textoY }))
      } catch (e) {
        // Si componer falla, la foto del grupo sigue siendo la foto del grupo: se muestra sin
        // marco y se puede guardar. Antes una excepción acá dejaba "Preparando la foto…" fijo
        // para siempre, sin aviso y sin salida, con doce personas esperando.
        console.error('no se pudo componer la foto grupal', e)
        setSinMarco(true)
        setCompuesta(foto)
      }
    })
    return () => {
      vivo = false
    }
  }, [foto, config])

  return (
    <section className="screen screen--preview">
      <h2 className="preview-title">{config?.titulo || 'La foto de todos'}</h2>
      {compuesta
        ? <img className="preview-img" src={compuesta} alt="La foto de todos" />
        : <p className="muted">Preparando la foto…</p>}
      {sinMarco && <p className="muted">No se pudo poner el marco, pero la foto está lista para guardar.</p>}
      <div className="preview-actions">
        <button className="cta cta--ghost" onClick={onRetry}>Repetir</button>
        <button
          className="cta"
          disabled={!compuesta}
          onClick={() => {
            if (!compuesta) return
            // A la tablet antes que al servidor: esta foto es de doce personas y no se
            // repite, así que perderla por el wifi es el peor caso de toda la fiesta.
            // En feria la copia la guarda la cabina de feria con su número F-###, en el mismo toque que el QR.
            if (!FERIA) guardarEnLaTablet(compuesta, `grupal-${nombreEvento() || 'fiesta'}`)
            onSave(compuesta)
          }}
        >
          {FERIA ? TEXTO_QR_FERIA : 'Guardar'}
        </button>
      </div>
    </section>
  )
}

const ZOOM_MINIMO = 0.25

function AsomatePreview({ elenco, fotos, invitado, onRetry, onSave }) {
  const [compuesta, setCompuesta] = useState(null)
  const [ajustes, setAjustes] = useState(() => elenco.map(() => ({ zoom: 1, dx: 0, dy: 0 })))
  const [quien, setQuien] = useState(0)
  const recursos = useRef(null)

  useEffect(() => {
    let vivo = true
    const cargar = (src) =>
      new Promise((ok) => {
        if (!src) return ok(null)
        const i = new Image()
        i.onload = () => ok(i)
        i.onerror = () => ok(null)
        i.src = src
      })
    Promise.all([
      cargar(CONFIG.asomate?.fondo),
      Promise.all(elenco.map((p) => cargar(p.png))),
      Promise.all(fotos.map((f) => cargar(f))),
      ensureCanvasFonts(),
      preloadBrandLogo(),
    ]).then(async ([fondo, pngs, imgs]) => {
      if (!vivo) return
      recursos.current = { fondo, pngs, imgs }
      setAjustes((a) => [...a]) // dispara el redibujo con los recursos ya cargados
      // Ajuste automático: se busca la cara en cada foto y los mandos parten de ahí. Con
      // seis personajes probados en la tablet, solo Spidey salía bien al centro y tamaño
      // fijos (Luis, 2026-09-10). Si el detector no está o no ve nada, quedan como estaban.
      const caras = await Promise.all(imgs.map((img) => (img ? detectarCara(img, { base: BASE }) : null)))
      if (!vivo) return
      setAjustes((a) =>
        a.map((ajuste, i) => {
          const auto = caras[i] && imgs[i] ? ajusteParaCara(caras[i], imgs[i], elenco[i]) : null
          return auto || ajuste
        })
      )
    })
    return () => {
      vivo = false
    }
  }, [elenco, fotos])

  useEffect(() => {
    const r = recursos.current
    if (!r) return
    const lista = elenco.map((personaje, i) => ({
      personaje,
      png: r.pngs[i],
      foto: r.imgs[i],
      ajuste: ajustes[i],
    }))
    // El saludo de la temática («¡Feliz Navidad!», `asomate.mensaje`) llena la pared vacía sobre el grupo. En una feria, si
    // no cupo arriba (un niño solo), va en el renglón de abajo con el nombre.
    const saludo = CONFIG.asomate?.mensaje || ''
    const conNombre = (s, n) => { const m = /^¡(.+)!$/.exec(s); return m ? `¡${m[1]}, ${n}!` : `${s} ${n}` }
    setCompuesta(componerAsomate(r.fondo, lista, tituloAsomate(invitado, elenco.length), {
      suelo: Number(CONFIG.asomate?.suelo) || undefined,
      saludo,
      tituloConSaludo: FERIA && saludo ? (elenco.length === 1 && invitado ? conNombre(saludo, invitado) : saludo) : null,
    }))
  }, [ajustes, elenco, invitado])

  // El tamaño nunca baja de ZOOM_MINIMO: antes el mando recalculaba su mínimo desde el valor
  // actual y, empujándolo varias veces, llegaba a cero o negativo (revisión B de Codex, CX-03).
  const mover = (clave, valor) => {
    if (!Number.isFinite(valor)) return
    const v = clave === 'zoom' ? Math.max(ZOOM_MINIMO, valor) : valor
    setAjustes((a) => a.map((x, i) => (i === quien ? { ...x, [clave]: v } : x)))
  }

  /**
   * Guarda la foto y, con ella, la escena que va a llevar el diploma.
   *
   * El diploma NO usa la ilustracion del personaje (eso es lo que hace el diploma de la
   * ruleta, donde no existe ninguna foto del nino con el personaje). Aca la gracia es que
   * el nino se convirtio en heroe, asi que esa misma escena es la que va enmarcada.
   *
   * Se recompone en vez de reusar la foto: mas chica y sin titulo al pie, para que el
   * encabezado y el nombre del diploma no le tapen la cara ni le corten los pies.
   */
  const guardar = () => {
    const r = recursos.current
    if (!compuesta || !r) return
    const lista = elenco.map((personaje, i) => ({
      personaje,
      png: r.pngs[i],
      foto: r.imgs[i],
      ajuste: ajustes[i],
    }))
    const paraDiploma = componerAsomate(r.fondo, lista, '', {
      banda: { alto: 0.5, suelo: 0.79 },
      marca: false,
    })
    // Primero a la tablet y después al servidor, igual que la cabina: si el wifi se cae, la
    // foto ya está en el aparato. Hasta hoy Asómate no dejaba ninguna copia y, si la subida
    // fallaba, la pantalla igual decía que la descarga local estaba segura.
    // En feria la copia la guarda la cabina de feria con su número F-###; aquí saldría una segunda sin número.
    if (!FERIA) guardarEnLaTablet(compuesta, `asomate-${invitado || 'invitados'}`)
    onSave(compuesta, paraDiploma)
  }

  const mando = (clave, min, max, etiqueta) => {
    const valor = ajustes[quien]?.[clave] ?? 0
    // El ajuste automático puede dejar el valor fuera del recorrido normal (una cara en la
    // esquina del cuadro se corre varios huecos): el mando se estira para incluirlo.
    const desde = clave === 'zoom' ? Math.max(ZOOM_MINIMO, Math.min(min, valor - 0.5)) : Math.min(min, valor - 0.5)
    const hasta = Math.max(max, valor + 0.5)
    return (
      <label className="asomate-mando">
        <span>{etiqueta}</span>
        <input
          type="range"
          min={desde}
          max={hasta}
          step="0.01"
          value={valor}
          onChange={(e) => mover(clave, parseFloat(e.target.value))}
        />
      </label>
    )
  }

  return (
    <section className="screen preview asomate-preview">
      {compuesta ? (
        <img className="preview-img" src={compuesta} alt="Tu foto con el personaje" />
      ) : (
        <div className="loading">Preparando tu foto…</div>
      )}
      <div className="asomate-mandos">
        {elenco.length > 1 && (
          <div className="asomate-quien" role="group" aria-label="A quién ajustar">
            {elenco.map((p, i) => (
              <button
                key={i}
                className="cta asomate-quien__btn"
                aria-pressed={quien === i}
                onClick={() => setQuien(i)}
              >
                {p.emoji} {i + 1}
              </button>
            ))}
          </div>
        )}
        {mando('zoom', 0.45, 3.5, '🔍 Tamaño')}
        {mando('dx', -1.2, 1.2, '↔ Izquierda o derecha')}
        {mando('dy', -1.2, 1.2, '↕ Subir o bajar')}
      </div>
      <div className="preview-bar">
        <button className="cta ghost" onClick={onRetry}>
          🔄 Otra vez
        </button>
        <button className="cta" onClick={guardar} disabled={!compuesta}>
          {FERIA ? TEXTO_QR_FERIA : '💾 Guardar'}
        </button>
      </div>
    </section>
  )
}

/* ============================================================
   Video personalizado — saludo del personaje al invitado
   ============================================================ */
function PhotoSessionVideo({ invitado, onDone }) {
  const videoRef = useRef(null)
  const doneRef = useRef(false)
  const [failed, setFailed] = useState(!THEME_FLOW.photoSessionVideo)
  const [needsTap, setNeedsTap] = useState(false)

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  const startPlayback = useCallback(() => {
    const video = videoRef.current
    if (!video) return
    const promise = video.play()
    if (promise && typeof promise.catch === 'function') {
      promise
        .then(() => setNeedsTap(false))
        .catch(() => setNeedsTap(true))
    }
  }, [])

  useEffect(() => {
    if (failed) return
    startPlayback()
    const watchdog = setTimeout(() => {
      const video = videoRef.current
      if (video && video.readyState < 2 && !doneRef.current) setFailed(true)
    }, 1800)
    return () => {
      clearTimeout(watchdog)
      videoRef.current?.pause()
    }
  }, [failed, startPlayback])

  // Si el MP4 faltara durante un despliegue parcial, el póster conserva el
  // contexto y el kiosco continúa sin quedar bloqueado.
  useEffect(() => {
    if (!failed) return
    const timer = setTimeout(finish, REDUCE_MOTION ? 1000 : 2800)
    return () => clearTimeout(timer)
  }, [failed, finish])

  return (
    <section className={`screen video-screen photo-session-screen photo-session--${THEME_SLUG}`}>
      {!failed ? (
        <video
          ref={videoRef}
          className="video"
          src={THEME_FLOW.photoSessionVideo}
          poster={THEME_FLOW.photoSessionPoster || undefined}
          autoPlay
          playsInline
          preload="auto"
          aria-label="Invitación animada para entrar a la sesión de fotos"
          onEnded={finish}
          onError={() => setFailed(true)}
        />
      ) : THEME_FLOW.photoSessionPoster ? (
        <img
          className="photo-session-poster"
          src={THEME_FLOW.photoSessionPoster}
          alt="Alfombra de entrada a la sesión de fotos"
        />
      ) : (
        <div className="video-fallback"><div className="big-emoji">📸✨</div></div>
      )}

      <div className="photo-session-copy" aria-live="polite">
        <span className="photo-session-kicker">✨ Pase de artista ✨</span>
        <h2>¡{invitado || 'Artista'}, las cámaras te esperan!</h2>
        <p>Tus anfitrionas te acompañan a la sesión.</p>
      </div>

      {needsTap && !failed && (
        <button className="photo-session-play" onClick={startPlayback}>
          🔊 Toca para escuchar
        </button>
      )}

      <button className="skip" onClick={finish}>
        Continuar ⏭
      </button>
    </section>
  )
}

function VideoPersonaje({ personaje, invitado, onDone }) {
  const vRef = useRef(null)
  // Video de saludo por temática (themes/<tema>/saludo-<personaje>.mp4)
  const videoSrc = CHAR_VIDEO[personaje.name] || null
  const imgSrc = CHAR_IMG[personaje.name] || null
  // sin ruta de video → directo a la imagen (sin esperar el watchdog)
  const [failed, setFailed] = useState(!videoSrc)
  const [needsTap, setNeedsTap] = useState(false)
  const doneRef = useRef(false)

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  // Igual que PhotoSessionVideo: en una tablet real sin gesto reciente, Chrome
  // rechaza el autoplay CON sonido (play() se resuelve rejected, no dispara
  // onError) y el video queda congelado en silencio sin avisar. Se detecta el
  // rechazo y se ofrece un botón para reintentar con un toque directo.
  const startPlayback = useCallback(() => {
    const v = vRef.current
    if (!v) return
    const promise = v.play()
    if (promise && typeof promise.catch === 'function') {
      promise.then(() => setNeedsTap(false)).catch(() => setNeedsTap(true))
    }
  }, [])

  useEffect(() => {
    if (failed) return
    startPlayback()
    const t = setTimeout(() => {
      const v = vRef.current
      if (v && v.readyState < 2 && !doneRef.current) setFailed(true)
    }, 1200)
    return () => clearTimeout(t)
  }, [failed, startPlayback])

  // sin video: mostrar imagen 4s y avanzar
  useEffect(() => {
    if (!failed) return
    const t = setTimeout(finish, 4000)
    return () => clearTimeout(t)
  }, [failed, finish])

  return (
    <section className="screen video-screen">
      {!failed ? (
        <>
          <video
            ref={vRef}
            className="video"
            src={videoSrc}
            autoPlay
            playsInline
            onEnded={finish}
            onError={() => setFailed(true)}
          />
          <div className="photo-prep-overlay">
            <p className="photo-prep-name">¡{invitado}!</p>
            <p className="photo-prep-sub">Prepárate para la foto con:</p>
            <p className="photo-prep-char">{personaje.name}</p>
          </div>
          {needsTap && (
            <button className="photo-session-play" onClick={startPlayback}>
              🔊 Toca para escuchar
            </button>
          )}
        </>
      ) : (
        <div className="char-saludo">
          {imgSrc && <img className="char-saludo-img" src={imgSrc} alt={personaje.name} />}
          <div className="char-saludo-text">
            <h2 className="char-saludo-hola">¡Hola {invitado}!</h2>
            <p className="char-saludo-sub">{personaje.name} te da la bienvenida 🎉</p>
          </div>
        </div>
      )}
      <button className="skip" onClick={finish}>
        Continuar ⏭
      </button>
    </section>
  )
}

/* Presentación WOW previa a El Show 3D. El MP4 final es mudo para que la
   música del kiosco continúe; si falta o no carga, el watchdog avanza sin
   bloquear la fila de invitados. */
function VideoJuegoEstrella({ src, personaje, onDone }) {
  const videoRef = useRef(null)
  const doneRef = useRef(false)

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  useEffect(() => {
    const video = videoRef.current
    if (!video || !src) {
      finish()
      return undefined
    }
    const playback = video.play()
    if (playback && typeof playback.catch === 'function') playback.catch(finish)
    const watchdog = setTimeout(() => {
      if (video.readyState < 2) finish()
    }, 1800)
    return () => {
      clearTimeout(watchdog)
      video.pause()
    }
  }, [finish, src])

  return (
    <section className="screen star-game-video-screen">
      <video
        ref={videoRef}
        className="star-game-video"
        src={src}
        autoPlay
        muted
        playsInline
        preload="auto"
        aria-label={`Presentación del juego estrella con ${personaje?.name || 'el personaje'}`}
        onEnded={finish}
        onError={finish}
      />
      <div className="star-game-video-copy" aria-live="polite">
        <span>⭐ Experiencia Full ⭐</span>
        <h2>¡Te salió el juego estrella!</h2>
        <p>{personaje?.name} te espera en El Show 3D</p>
      </div>
      <button className="skip" onClick={finish}>Omitir ⏭</button>
    </section>
  )
}

/* ============================================================
   0) PANTALLA COMPLETA — lo mismo que hacen los juegos
   ============================================================ */

/**
 * Si el navegador de la tablet sabe hacerlo. iPad no: Safari solo deja pantalla completa a
 * los videos, y ahí el botón no se dibuja en vez de quedar como un botón que no hace nada.
 */
function pantallaCompletaDisponible() {
  if (typeof document === 'undefined') return false
  const raiz = document.documentElement
  return Boolean(raiz.requestFullscreen || raiz.webkitRequestFullscreen)
}

function pantallaCompletaActiva() {
  if (typeof document === 'undefined') return false
  return Boolean(document.fullscreenElement || document.webkitFullscreenElement)
}

/**
 * 🔴 Esto SOLO funciona dentro de un gesto de la persona. Llamarlo al cargar la pantalla o
 * al girar la tablet no hace nada: el navegador lo rechaza y no avisa. Por eso se llama
 * desde los toques de la bienvenida y no desde un efecto.
 */
function entrarPantallaCompleta() {
  const raiz = typeof document !== 'undefined' ? document.documentElement : null
  const pedir = raiz && (raiz.requestFullscreen || raiz.webkitRequestFullscreen)
  if (!pedir || pantallaCompletaActiva()) return
  try {
    const r = pedir.call(raiz, { navigationUI: 'hide' })
    if (r && typeof r.catch === 'function') r.catch(() => {})
  } catch {
    /* el navegador puede negarse; el kiosco sigue funcionando igual */
  }
}

function salirPantallaCompleta() {
  const fin = document.exitFullscreen || document.webkitExitFullscreen
  if (!fin || !pantallaCompletaActiva()) return
  try {
    const r = fin.call(document)
    if (r && typeof r.catch === 'function') r.catch(() => {})
  } catch {
    /* idem */
  }
}

/**
 * El botón de pantalla completa de la bienvenida.
 *
 * Sirve también para SALIR, que es la mitad que suele faltar: en la tablet se sale
 * deslizando desde el borde de arriba y quien atiende la fiesta no tiene por qué saberlo.
 */
function PantallaCompleta() {
  const [activa, setActiva] = useState(pantallaCompletaActiva)

  useEffect(() => {
    const mirar = () => setActiva(pantallaCompletaActiva())
    document.addEventListener('fullscreenchange', mirar)
    document.addEventListener('webkitfullscreenchange', mirar)
    return () => {
      document.removeEventListener('fullscreenchange', mirar)
      document.removeEventListener('webkitfullscreenchange', mirar)
    }
  }, [])

  if (!pantallaCompletaDisponible()) return null

  const texto = activa ? 'Salir de pantalla completa' : 'Pantalla completa'
  return (
    <button
      className="intro-pantalla"
      type="button"
      aria-label={texto}
      aria-pressed={activa}
      title={texto}
      onClick={(event) => {
        event.stopPropagation()
        if (activa) salirPantallaCompleta()
        else entrarPantallaCompleta()
      }}
    >
      <span aria-hidden="true">{activa ? '\u2921' : '\u26f6'}</span>
    </button>
  )
}

/* ============================================================
   1) INTRO — gate de toque (desbloquea audio/autoplay)
   ============================================================ */
function Intro({ onStart, onAsomate, onGrupal, onRevista, onAnimador }) {
  const start = () => {
    // desbloquea audio con un sonido silencioso dentro del gesto
    try {
      const a = new Audio()
      a.play().catch(() => {})
    } catch {}
    // Y aprovecha el mismo gesto para la pantalla completa: fuera de un toque, el navegador
    // la rechaza. Nadie tiene que acordarse de apretar nada.
    entrarPantallaCompleta()
    onStart()
  }
  return (
    <section
      className={`screen intro intro--${THEME_SLUG}${CABINA_ADULTO ? ' intro--adulto' : ''}`}
      style={{ backgroundImage: `url(${CONFIG.images.bienvenida})` }}
      onClick={start}
    >
      <div className="intro-veil" />
      <CumpleClickBrand className="intro-brand" inverse />
      <PantallaCompleta />
      {/* La foto de todos: icono chico abajo a la izquierda para no tapar la decoración.
          La dispara un adulto una o dos veces en la fiesta; los botones grandes son los que
          tocan los niños toda la tarde, y darles el mismo peso era equivocado. */}
      {CONFIG.grupal && (
        <button
          className="intro-grupal"
          type="button"
          aria-label={CONFIG.grupal?.titulo || 'Foto grupal'}
          title={CONFIG.grupal?.titulo || 'Foto grupal'}
          onClick={(event) => {
            event.stopPropagation()
            entrarPantallaCompleta()
            onGrupal()
          }}
        >
          <span aria-hidden="true">📸</span>
        </button>
      )}
      {/* Las otras fotos de todos de la temática (Navidad: el pesebre), apiladas sobre la primera. */}
      {(CONFIG.grupal?.otras || []).map((otra, i) => (
        <button
          key={otra.clave || i}
          className="intro-grupal intro-grupal--otra"
          style={{ '--grupal-fila': i + 1 }}
          type="button"
          aria-label={otra.titulo || 'Otra foto de todos'}
          title={otra.titulo || 'Otra foto de todos'}
          onClick={(event) => {
            event.stopPropagation()
            entrarPantallaCompleta()
            onGrupal(otra)
          }}
        >
          <span aria-hidden="true">⭐</span>
        </button>
      ))}
      <div className="intro-content">
        {CABINA_ADULTO ? (
          // El «¡SE BUSCA!» ya viene pintado en el fondo: el titular lo continúa.
          <div className="intro-adulto">
            <h1 className="intro-title intro-title--adulto">{CABINA_ADULTO.titulo}</h1>
            {textoCinta({ nombre: nombreEvento() }) && (
              <p className="intro-cinta-adulto">{textoCinta({ nombre: nombreEvento() })}</p>
            )}
            <p className="intro-lema-adulto">¡{CABINA_ADULTO.lema}!</p>
          </div>
        ) : (
        <h1 className="intro-title">
          {/* Un baby shower no es "la fiesta de Valentina": Valentina todavia
              no nacio. La bienvenida cambia de forma segun la modalidad. */}
          {/* Sin nombre la frase cambia entera, no se recorta: "de" seguido
              de nada es exactamente lo que se quiere evitar. */}
          {esBabyShower()
            ? (nombreEvento()
                ? <>¡Bienvenidos al<br />baby shower de<br />{nombreEvento()}!</>
                : <>¡Bienvenidos al<br />baby shower!</>)
            : (nombreEvento()
                ? <>¡Bienvenidos a la<br />fiesta de<br />{nombreEvento()}!</>
                : <>¡Bienvenidos a<br />la fiesta!</>)}
        </h1>
        )}
        {!CABINA_ADULTO && (
        <div className="intro-party-decoration" aria-hidden="true">
          <div className="intro-party-flags">
            <i /><i /><i /><i /><i />
          </div>
          <span>¡A celebrar!</span>
        </div>
        )}
        {/* La etiqueta con el nombre sobre la torta se quitó (Luis, 2026-09-09): el nombre
            ya está en el titular de arriba, y en Spidey la etiqueta caía sobre el texto del
            botón de entrar. El CSS .intro-cake-name se deja por si se quiere recuperar. */}
        <div className="intro-bottom">
          <button
            className="cta pulse"
            onClick={(event) => {
              event.stopPropagation()
              start()
            }}
          >
            {CABINA_ADULTO ? '📸 Tomarme una foto' : '🎉 Toca para entrar'}
          </button>
          <p className="hint">{CABINA_ADULTO
            ? `Antes, un juego cortito: ${CABINA_ADULTO.juego.label.replace(/^¡|!$/g, '').toLowerCase()} 😏`
            : 'Te tomaremos una foto de recuerdo 📸'}</p>
          {CABINA_ADULTO && (
            <button
              className="cta cta--animador"
              onClick={(event) => {
                event.stopPropagation()
                onAnimador()
              }}
            >
              🎲 Juegos de la fiesta
            </button>
          )}
          {CABINA_ADULTO?.revista && (
            <button
              className="cta cta--revista"
              onClick={(event) => {
                event.stopPropagation()
                entrarPantallaCompleta()
                onRevista()
              }}
            >
              📰 Portada en pareja
            </button>
          )}
          {TEMAS_JUEGO_3D.includes(THEME_SLUG) && (
            <button
              className="cta cta--juego3d"
              onClick={(event) => {
                event.stopPropagation()
                location.href = juego3dUrl()
              }}
            >
              🎮 Aventura 3D
            </button>
          )}
          {/* Solo si la tematica trae recortes con hueco (CONFIG.asomate). Una tematica
              sin eso no muestra el boton y se comporta exactamente como antes. */}
          {CONFIG.asomate && (
            <button
              className="cta cta--asomate"
              onClick={(event) => {
                event.stopPropagation()
                entrarPantallaCompleta()
                onAsomate()
              }}
            >
              {CONFIG.asomate?.boton || '🦸 Asómate y sé el héroe'}
            </button>
          )}
        </div>
      </div>
    </section>
  )
}

/**
 * Como se nombra el evento en los textos que ve el invitado.
 *
 * "la fiesta de Valentina" no sirve para un baby shower: Valentina todavia no
 * nacio. Se resuelve una vez y no en cada pantalla porque lo usan tanto los
 * componentes como las funciones que pintan el recuerdito en canvas, que no
 * reciben props.
 */
// Funciones y no constantes: CONFIG se llena con la respuesta de api.php, y a
// la hora en que el modulo se evalua todavia vale null. Resueltas al importar,
// el kiosco entero moria con "Cannot read properties of null".
const esBabyShower = () => CONFIG?.eventType === 'baby_shower'
// Dos variantes porque el articulo cambia con la preposicion: "por venir AL
// baby shower" pero "EN EL baby shower". Con una sola quedaba "en al baby
// shower de Valentina" impreso en el recuerdito que el invitado se lleva.
//
// Y el nombre puede venir VACIO. En un baby shower "aun no saben" no hay
// nombre que poner, que es justo el caso para el que se hizo esa tematica:
// el recuerdito que el invitado se lleva impreso decia "Gracias por venir al
// baby shower de " y ahi terminaba (reporte de Luis 2026-08-31). Sin nombre
// no se rellena el hueco: cambia la frase entera, que es como ya lo resuelve
// `fraseA()` en src/album/evento.js para el Album Recuerdo.
const nombreEvento = () => String(CONFIG?.nombre || '').trim()
const eventoFraseA = () => {
  if (FERIA) return `a ${FERIA.nombre}`
  const nombre = nombreEvento()
  if (esBabyShower()) return nombre ? `al baby shower de ${nombre}` : 'al baby shower'
  return nombre ? `a la fiesta de ${nombre}` : 'a la fiesta'
}
const eventoFraseEn = () => {
  if (FERIA) return FERIA.nombre
  const nombre = nombreEvento()
  if (esBabyShower()) return nombre ? `el baby shower de ${nombre}` : 'el baby shower'
  return nombre ? `la fiesta de ${nombre}` : 'la fiesta'
}

function CumpleClickBrand({ className = '', inverse = false }) {
  return (
    <div className={`brand-lockup ${inverse ? 'brand-lockup--inverse' : ''} ${className}`.trim()}>
      <img src={BRAND_LOGO_SRC} alt="CumpleClick" />
      <span className="brand-lockup__copy">
        <strong>CumpleClick</strong>
        <small>by AutomatizaTech</small>
      </span>
    </div>
  )
}

/* ============================================================
   2/6) VIDEO (saludo / despedida) — resiliente si falta el archivo
   ============================================================ */
// Cuánto se le espera al video antes de mostrar la tarjeta. Con el archivo ya en memoria
// arranca en el acto; esto solo manda cuando hubo que ir a buscarlo a la red.
const VIDEO_ESPERA_MS = 6000

function VideoScreen({ src, onDone, skipLabel, finale }) {
  const vRef = useRef(null)
  const [failed, setFailed] = useState(false)
  const doneRef = useRef(false)
  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  useEffect(() => {
    const v = vRef.current
    if (!v) return
    // Si el navegador no deja reproducir (autoplay bloqueado), un cuadro quieto no sirve de
    // despedida: mejor la tarjeta, que avanza sola.
    v.play().catch(() => setFailed(true))
    // Red de seguridad: si el video no carga, no bloquear el flujo. Antes eran 1,2 s fijos y
    // en el wifi del salón la despedida de spidey (2,7 MB) no alcanzaba a tener el primer
    // cuadro: se veía la tarjeta en vez del video. Ahora se espera VIDEO_ESPERA_MS; lo normal
    // es que ni se note, porque la despedida viene bajada de antemano (videoListo.js). Un
    // archivo que falta sigue cayendo al instante por onError, y el botón de saltar sigue ahí.
    const t = setTimeout(() => {
      if (v.readyState < 2 && !doneRef.current) setFailed(true)
    }, VIDEO_ESPERA_MS)
    return () => clearTimeout(t)
  }, [])

  // si el video falta, mostrar tarjeta animada y auto-avanzar
  useEffect(() => {
    if (!failed) return
    const t = setTimeout(finish, 3200)
    return () => clearTimeout(t)
  }, [failed, finish])

  return (
    <section className={`screen video-screen ${finale ? 'finale' : ''}`}>
      {!failed ? (
        <video
          ref={vRef}
          className="video"
          src={src}
          autoPlay
          playsInline
          onEnded={finish}
          onError={() => setFailed(true)}
        />
      ) : (
        <div className="video-fallback">
          <div className="big-emoji">{finale ? '👋✨' : '🏎️🎈'}</div>
          <h2>
            {finale
              ? `¡Gracias por venir ${eventoFraseA()}!`
              : `¡Hola! Bienvenido ${eventoFraseA()}`}
          </h2>
        </div>
      )}
      <button className="skip" onClick={finish}>
        {skipLabel} ⏭
      </button>
    </section>
  )
}

/* ============================================================
   2-B) JUEGO "ATRAPA LOS COPOS" — opcional por temática
   Se intercala entre el saludo del personaje y la cámara.

   Decisiones:
   - La caída usa animación CSS, no requestAnimationFrame: son ~10 copos vivos
     y mover estado de React 60 veces por segundo recalentaría el árbol en una
     tablet modesta. El toque solo cambia estado al atrapar.
   - SIEMPRE hay botón de saltar visible: la fila de invitados no se detiene
     porque a un niño no le interese jugar.
   - Con prefers-reduced-motion no se anima nada: se ofrece saltar directo.
   ============================================================ */
const COPO_EMOJIS = ['❄️', '❅', '❆', '✻']
// Copo "trampa": no es de la temática, no suma y da error al tocarlo — mismo
// símbolo en las 10 temáticas (Luis, 2026-07-28), para que un niño aprenda a
// distinguirlo aunque cambie el set de emojis correctos.
const COPO_TRAMPA_EMOJI = '💣'
const COPO_TRAMPA_PROB = 0.18

/* Recortes de Carreras que conservan el encuadre 9:16 del retrato en vez de
   ajustarse a la silueta. Medido 2026-08-03 sobre el canal alfa: el auto ocupa
   apenas el 28,6% del alto en Rayo y el 37,8% en Mate, el resto es aire
   transparente — sin recortarlo salen diminutos sobre el pedestal de El Show.
   Los otros cuatro (`sally`, `cruz`, `el-rey`, `luigi`) vienen del removebg
   original, ya ajustados al 96-98%, y por eso NO entran acá: recortarlos otra
   vez no cambiaría nada. Si algún día se regeneran estos dos ya ajustados,
   sacarlos de esta lista y `charTrim` deja de hacer falta. */
const CARRERAS_CUT_CON_AIRE = new Set(['Rayo McQueen', 'Mate'])

/**
 * Despachador: elige el juego según el personaje que salió en la ruleta.
 * Un personaje puede traer el suyo propio (el muñeco de nieve se arma) y si no,
 * cae al juego de la temática. Si no hay ninguno, avanza sin estorbar.
 *
 * Un personaje puede traer VARIOS juegos (array en themes.json): el primero
 * siempre se juega, y por cada juego siguiente se OFRECE como bonus opcional
 * con botón de Sí/Omitir — nunca se sortea al azar (Luis, 2026-07-25).
 */
function Juego({ invitado, personaje, onDone }) {
  const lista = THEME_FLOW.gamesFor?.(personaje?.name) || []
  const [idx, setIdx] = useState(0)
  const [ofreciendo, setOfreciendo] = useState(false)
  const [videoEstrellaVisto, setVideoEstrellaVisto] = useState(false)

  useEffect(() => {
    if (!lista.length) onDone()
  }, [lista.length, onDone])

  // Narración una sola vez, justo al entrar (antes del PRIMER juego, no del
  // bonus): "Antes de tomarte una foto con <Personaje>, juguemos un rato..."
  useEffect(() => {
    if (!lista.length) return
    const src = personaje?.name && CHAR_JUEGO_AUDIO[personaje.name]
    if (src) playSound(src)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [personaje?.name])

  if (!lista.length) return null
  const config = lista[idx]
  const siguiente = lista[idx + 1] || null

  const alTerminarJuego = () => {
    if (siguiente) setOfreciendo(true)
    else onDone()
  }

  if (ofreciendo && siguiente) {
    /* Tres salidas, siempre las mismas en TODAS las temáticas (esto es código
       compartido: lo único que cambia por temática es qué juegos hay en la
       cadena, nunca las opciones):

         1. Jugar el que se ofrece.
         2. Saltar SOLO ese y ver el siguiente — se avanza el índice pero se
            sigue ofreciendo. Solo aparece si de verdad queda otro después,
            porque si no `siguiente` se vuelve null y la pantalla caería a
            JUGAR ese juego en vez de saltarlo.
         3. Irse a la foto, descartando todo lo que falte.

       La 3 existe para que la fila de invitados nunca se trabe porque a un
       niño no le interesó jugar. */
    const faltan = lista.length - (idx + 1)
    return (
      <div className="screen juego juego-oferta">
        <div className="juego-panel">
          <p className="juego-title">¿Jugamos otro?</p>
          {siguiente.label && <p className="juego-sub">{siguiente.label}</p>}
          <div className="juego-oferta__botones">
            <button
              className="juego-oferta__btn juego-oferta__btn--si"
              onClick={() => { setIdx(idx + 1); setOfreciendo(false) }}
            >
              Sí, jugar
            </button>
            {faltan > 1 && (
              <button
                className="juego-oferta__btn juego-oferta__btn--otro"
                onClick={() => setIdx(idx + 1)}
              >
                Ese no, muéstrame otro 🔀
              </button>
            )}
            <button className="juego-oferta__btn juego-oferta__btn--omitir" onClick={onDone}>
              Ir a mi foto 📸
            </button>
          </div>
        </div>
      </div>
    )
  }

  if (config.kind === 'armar-muneco') {
    return <JuegoMuneco config={config} invitado={invitado} personaje={personaje} onDone={alTerminarJuego} />
  }
  if (config.kind === 'fichas') {
    return <JuegoFichas config={config} invitado={invitado} personaje={personaje} onDone={alTerminarJuego} />
  }
  if (config.kind === 'ritmo') {
    return <JuegoRitmo config={config} invitado={invitado} personaje={personaje} onDone={alTerminarJuego} />
  }
  if (config.kind === 'escudo') {
    return <JuegoEscudo config={config} invitado={invitado} personaje={personaje} onDone={alTerminarJuego} />
  }
  // 'concierto3d' (El Show) y 'mundo3d' (runner de carriles) comparten los
  // mismos assets del personaje: el atlas 2×2 sirve de recorrido de carriles
  // en uno y de poses de baile en el otro.
  if (config.kind === 'concierto3d') {
    const charName = personaje?.name
    const charSrc = (charName && (CHAR_PNG[charName] || CHAR_IMG[charName])) || null
    const esCarreras = THEME_SLUG === 'carreras'
    // Rayo usa su recorte aprobado, no el atlas de auto generico.
    const runnerAtlasSrc = esCarreras && charName === 'Rayo McQueen'
      ? null
      : ((charName && CHAR_RUN_ATLAS[charName]) || null)
    /* La pantalla LED del escenario mostraba la portada de la fiesta. En
       Carreras esa portada es la sala de cumpleaños (arco de globos, torta,
       regalos y los seis autos chiquitos), así que detrás del personaje se
       leía como una foto de otra fiesta colgada del escenario y la estrella
       quedaba compitiendo con ella (Luis, 2026-08-03). Se cambia por una recta
       de circuito propia de la pantalla: banderas a cuadros, tribuna y asfalto
       mojado, con el centro oscuro y vacío justamente para que el personaje
       recorte encima. Aplica a TODA la temática y no solo a Rayo: el asset no
       tiene personajes, así que sirve igual para los seis, y limitarlo a la
       estrella dejaba a los otros cinco con la sala de cumpleaños detrás. */
    const bannerSrc = esCarreras
      ? BASE + 'themes/carreras/fondo-pantalla-circuito.jpg'
      : CONFIG.images.bienvenida
    // Solo los recortes que traen aire de sobra necesitan reencuadre; ver
    // CARRERAS_CUT_CON_AIRE, que explica por qué son exactamente dos.
    const charTrim = esCarreras && CARRERAS_CUT_CON_AIRE.has(charName)
    if (!videoEstrellaVisto && THEME_FLOW.starVideoAppliesTo?.(charName)) {
      return (
        <VideoJuegoEstrella
          src={THEME_FLOW.starVideo}
          personaje={personaje}
          onDone={() => setVideoEstrellaVisto(true)}
        />
      )
    }
    return (
      <StageConcert3D
        config={config}
        invitado={invitado}
        personaje={personaje}
        charSrc={charSrc}
        runnerAtlasSrc={runnerAtlasSrc}
        bannerSrc={bannerSrc}
        bannerFallbackSrc={CONFIG.images.bienvenida}
        charTrim={charTrim}
        onDone={alTerminarJuego}
      />
    )
  }
  if (config.kind === 'mundo3d') {
    const charName = personaje?.name
    const charSrc = (charName && (CHAR_PNG[charName] || CHAR_IMG[charName])) || null
    // Rayo usa su recorte aprobado, no el atlas de auto generico.
    const runnerAtlasSrc = THEME_SLUG === 'carreras' && charName === 'Rayo McQueen'
      ? null
      : ((charName && CHAR_RUN_ATLAS[charName]) || null)
    return (
      <ThemeWorld3D
        config={config}
        invitado={invitado}
        personaje={personaje}
        charSrc={charSrc}
        runnerAtlasSrc={runnerAtlasSrc}
        onDone={alTerminarJuego}
      />
    )
  }
  return <JuegoCopos config={config} invitado={invitado} personaje={personaje} onDone={alTerminarJuego} />
}

/* ── Armar al muñeco de nieve — ARRASTRAR (rediseño 2026-07-25) ────────────
   Reemplaza el rompecabezas de fichas: ahora hay siluetas fijas mostrando
   dónde va cada pieza sobre un fondo de nieve, y piezas sueltas abajo que
   se arrastran hasta su silueta. El radio de "acierto" es generoso a
   propósito — un dedo de niño no suelta en el píxel exacto.

   Coordenadas en % del escenario (no en px): así el juego escala igual en
   tablet que en teléfono sin recalcular nada. Ojos y botones van
   pre-dibujados dentro de cabeza/panza (decoración estática, no son piezas)
   para no inflar el juego a más de 6 piezas.
   ───────────────────────────────────────────────────────────────────────── */
const MUNECO_PARTES = [
  { id: 'cabeza',    forma: 'cabeza', target: { x: 50, y: 18 } },
  { id: 'panza',     forma: 'panza',  target: { x: 50, y: 44 } },
  { id: 'base',      forma: 'base',   target: { x: 50, y: 77 } },
  { id: 'brazo-izq', forma: 'brazo',  target: { x: 21, y: 45 }, rot: -24 },
  { id: 'brazo-der', forma: 'brazo',  target: { x: 79, y: 45 }, rot: 24 },
  // Corrida a la derecha del centro: así la zanahoria sobresale del rostro en
  // vez de quedar encima de los ojos tapándole la cara.
  { id: 'nariz',     forma: 'nariz',  target: { x: 57, y: 20 } },
]

// Una sola función de forma para silueta, pieza suelta y pieza colocada:
// las tres son el mismo dibujo, solo cambia la clase que las envuelve.
function FormaMuneco({ forma }) {
  if (forma === 'brazo') return <span className="mp-brazo" />
  if (forma === 'nariz') return <span className="mp-nariz" />
  if (forma === 'cabeza') {
    return (
      <span className="mp-cabeza">
        {/* Los tres mechones, las cejas y el diente son lo que hace que se
            lea como Olaf y no como un muñeco de nieve cualquiera. */}
        <span className="mp-pelo mp-pelo--izq" />
        <span className="mp-pelo mp-pelo--centro" />
        <span className="mp-pelo mp-pelo--der" />
        <span className="mp-ceja mp-ceja--izq" />
        <span className="mp-ceja mp-ceja--der" />
        <span className="mp-ojo mp-ojo--izq" />
        <span className="mp-ojo mp-ojo--der" />
        <span className="mp-diente" />
      </span>
    )
  }
  return (
    <span className={`mp-cuerpo mp-cuerpo--${forma}`}>
      <span className="mp-boton" />
    </span>
  )
}

function JuegoMuneco({ config, invitado, personaje, onDone }) {
  const [colocadas, setColocadas] = useState([])
  const [arrastre, setArrastre] = useState(null) // { id, x, y } en px de pantalla
  const stageRef = useRef(null)
  const doneRef = useRef(false)
  const inicioRef = useRef(performance.now())
  const [esRecord, setEsRecord] = useState(false)
  const [record] = useState(() => textoRecord('armar-muneco', formatoSegundos))

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  const listo = colocadas.length === MUNECO_PARTES.length

  useEffect(() => {
    if (!listo || REDUCE_MOTION) return undefined
    // Igual que en fichas: sin puntaje, el récord es el mejor tiempo.
    setEsRecord(guardarRecord('armar-muneco', performance.now() - inicioRef.current, invitado, 'menor'))
    const t = setTimeout(finish, 3000)
    return () => clearTimeout(t)
  }, [listo, finish, invitado])

  const soltar = (id, clientX, clientY) => {
    const stage = stageRef.current
    const parte = MUNECO_PARTES.find((p) => p.id === id)
    if (!stage || !parte) return false
    const rect = stage.getBoundingClientRect()
    const targetX = rect.left + (parte.target.x / 100) * rect.width
    const targetY = rect.top + (parte.target.y / 100) * rect.height
    const dist = Math.hypot(clientX - targetX, clientY - targetY)
    // Radio de acierto generoso: 24% del ancho del escenario. Un dedo de
    // niño en tablet no suelta en el punto exacto.
    const radio = rect.width * 0.24
    if (dist <= radio) {
      setColocadas((prev) => (prev.includes(id) ? prev : [...prev, id]))
      return true
    }
    return false
  }

  const empezarArrastre = (id) => (e) => {
    if (colocadas.includes(id)) return
    e.preventDefault()
    const point = e.touches ? e.touches[0] : e
    setArrastre({ id, x: point.clientX, y: point.clientY })
  }

  useEffect(() => {
    if (!arrastre) return undefined
    const mover = (e) => {
      const point = e.touches ? e.touches[0] : e
      setArrastre((prev) => (prev ? { ...prev, x: point.clientX, y: point.clientY } : prev))
    }
    const terminar = (e) => {
      const point = e.changedTouches ? e.changedTouches[0] : e
      soltar(arrastre.id, point.clientX, point.clientY)
      setArrastre(null)
    }
    window.addEventListener('pointermove', mover)
    window.addEventListener('pointerup', terminar)
    window.addEventListener('touchmove', mover, { passive: false })
    window.addEventListener('touchend', terminar)
    return () => {
      window.removeEventListener('pointermove', mover)
      window.removeEventListener('pointerup', terminar)
      window.removeEventListener('touchmove', mover)
      window.removeEventListener('touchend', terminar)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [arrastre?.id])

  const faltantes = MUNECO_PARTES.filter((p) => !colocadas.includes(p.id))
  const arrastrandoParte = arrastre && MUNECO_PARTES.find((p) => p.id === arrastre.id)

  return (
    <section
      className="screen juego juego--muneco"
      style={config.image ? { backgroundImage: `url("${config.image}")` } : undefined}
    >
      <div className="juego-hud">
        <span className="juego-hud__item">⛄ {colocadas.length}/{MUNECO_PARTES.length}</span>
        {record && <span className="juego-hud__item juego-hud__record">🏆 {record}</span>}
      </div>

      {listo && esRecord && <p className="juego-record-nuevo">🏆 ¡NUEVO RÉCORD!</p>}
      <h2 className="juego-title">{listo ? '¡Lo armaste!' : config.label}</h2>
      <p className="juego-sub">
        {listo
          ? `${personaje?.name || 'Tu amigo'} está listo para la foto`
          : `${invitado ? invitado + ', a' : 'A'}rrastra las piezas a su lugar`}
      </p>

      <div ref={stageRef} className={`mp-stage${listo ? ' mp-stage--listo' : ''}`}>
        {/* Siluetas: solo se ven mientras su pieza no está colocada. */}
        {MUNECO_PARTES.filter((p) => !colocadas.includes(p.id)).map((p) => (
          <span
            key={`silueta-${p.id}`}
            className="mp-silueta"
            data-parte={p.id}
            style={{
              left: `${p.target.x}%`,
              top: `${p.target.y}%`,
              transform: `translate(-50%,-50%) rotate(${p.rot || 0}deg)`,
            }}
          >
            <FormaMuneco forma={p.forma} />
          </span>
        ))}
        {/* Piezas ya colocadas: fijas en su lugar final. */}
        {MUNECO_PARTES.filter((p) => colocadas.includes(p.id)).map((p) => (
          <span
            key={`fija-${p.id}`}
            className="mp-pieza mp-pieza--fija"
            data-parte={p.id}
            style={{
              left: `${p.target.x}%`,
              top: `${p.target.y}%`,
              transform: `translate(-50%,-50%) rotate(${p.rot || 0}deg)`,
            }}
          >
            <FormaMuneco forma={p.forma} />
          </span>
        ))}
      </div>

      {!listo && (
        <div className="mp-bandeja">
          {faltantes.map((p) => (
            <button
              key={p.id}
              type="button"
              className="mp-pieza mp-pieza--suelta"
              onPointerDown={empezarArrastre(p.id)}
              onTouchStart={empezarArrastre(p.id)}
              style={{ visibility: arrastre?.id === p.id ? 'hidden' : 'visible' }}
              aria-label={`Pieza ${p.id}`}
            >
              <FormaMuneco forma={p.forma} />
            </button>
          ))}
        </div>
      )}

      {/* Pieza fantasma que sigue al dedo mientras se arrastra. */}
      {arrastrandoParte && (
        <span
          className="mp-pieza mp-pieza--arrastrando"
          data-parte={arrastrandoParte.id}
          style={{
            left: arrastre.x,
            top: arrastre.y,
            transform: `translate(-50%,-50%) rotate(${arrastrandoParte.rot || 0}deg)`,
          }}
        >
          <FormaMuneco forma={arrastrandoParte.forma} />
        </span>
      )}

      {listo && <button className="cta pulse" onClick={finish}>Ahora sí, mi foto 📸</button>}

      <button className="juego-skip" onClick={finish}>Saltar ⏭</button>
    </section>
  )
}


/* ── Rompecabezas de fichas (kind: "fichas") ───────────────────────────────
   El niño arma la imagen del personaje intercambiando piezas: toca una,
   toca otra y se cambian de lugar. Se eligió intercambio y no arrastre
   porque el drag sobre una tablet falla mucho con dedos chicos. No hay
   forma de perder ni de trabarse: cualquier permutación se resuelve con
   intercambios. La imagen la publica la API en game.image.
   Coexiste con "armar-muneco" (arrastre) como un tipo de juego distinto,
   asignable a cualquier personaje vía themes.json.
   ───────────────────────────────────────────────────────────────────────── */
function barajarPiezas(total) {
  const orden = Array.from({ length: total }, (_, i) => i)
  for (let i = orden.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1))
    ;[orden[i], orden[j]] = [orden[j], orden[i]]
  }
  // Un barajado que devuelva la imagen ya armada arruinaría el juego.
  const yaResuelto = orden.every((v, i) => v === i)
  if (yaResuelto && total > 1) {
    ;[orden[0], orden[1]] = [orden[1], orden[0]]
  }
  return orden
}

function JuegoFichas({ config, invitado, personaje, onDone }) {
  const cols = config.cols || 3
  const filas = config.filas || 3
  const total = cols * filas
  const [orden, setOrden] = useState(() => barajarPiezas(total))
  const [elegida, setElegida] = useState(null)
  // Arrastre (2026-09-15): en la fiesta los niños arrastraban las piezas en vez de tocar dos.
  // { desde, x0, y0, x, y, movido, lado, sobre }: la pieza que se levantó, dónde empezó el
  // dedo, dónde va, si ya se movió lo suficiente para ser arrastre, el tamaño de la ficha
  // fantasma y la casilla que hay debajo del dedo. Tocar dos piezas sigue funcionando.
  const [arrastre, setArrastre] = useState(null)
  // La misma información en un ref: los oyentes de la ventana la leen sin cerrar sobre un
  // render viejo, y así no hay efectos secundarios dentro de un actualizador de estado.
  const arrastreRef = useRef(null)
  const fijarArrastre = (v) => { arrastreRef.current = v; setArrastre(v) }
  const tableroRef = useRef(null)
  const [esRecord, setEsRecord] = useState(false)
  // En los rompecabezas no hay puntaje: el récord es el MEJOR TIEMPO, y por
  // eso se guarda con modo 'menor'.
  const [record] = useState(() => textoRecord('fichas', formatoSegundos))
  const doneRef = useRef(false)
  const inicioRef = useRef(performance.now())

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  const listo = orden.every((v, i) => v === i)

  useEffect(() => {
    if (!listo || REDUCE_MOTION) return undefined
    setEsRecord(guardarRecord('fichas', performance.now() - inicioRef.current, invitado, 'menor'))
    const t = setTimeout(finish, 3200)
    return () => clearTimeout(t)
  }, [listo, finish, invitado])

  const tocar = (pos) => {
    if (listo) return
    if (elegida === null) {
      setElegida(pos)
      return
    }
    if (elegida === pos) {
      setElegida(null)
      return
    }
    setOrden((prev) => intercambiar(prev, elegida, pos))
    setElegida(null)
  }

  // Levantar una pieza. Si el dedo se mueve más de UMBRAL_ARRASTRE_PX es un arrastre y al
  // soltar se cambia por la casilla que quede debajo; si no se movió, es el toque de siempre.
  const levantar = (pos) => (e) => {
    if (listo || arrastreRef.current) return
    const rect = tableroRef.current?.getBoundingClientRect()
    const lado = rect ? rect.width / cols : 0
    fijarArrastre({ desde: pos, x0: e.clientX, y0: e.clientY, x: e.clientX, y: e.clientY, movido: false, lado, sobre: pos })
  }

  useEffect(() => {
    if (!arrastre) return undefined
    const mover = (e) => {
      const prev = arrastreRef.current
      if (!prev) return
      const movido = prev.movido || esArrastre(e.clientX - prev.x0, e.clientY - prev.y0)
      const rect = tableroRef.current?.getBoundingClientRect()
      const sobre = movido ? celdaBajoPunto(rect, cols, filas, e.clientX, e.clientY) : prev.sobre
      fijarArrastre({ ...prev, x: e.clientX, y: e.clientY, movido, sobre })
    }
    const soltar = (e) => {
      const prev = arrastreRef.current
      if (!prev) return
      fijarArrastre(null)
      if (!prev.movido) {
        tocar(prev.desde)
        return
      }
      const rect = tableroRef.current?.getBoundingClientRect()
      const hasta = celdaBajoPunto(rect, cols, filas, e.clientX, e.clientY)
      if (hasta >= 0 && hasta !== prev.desde) {
        setOrden((orden) => intercambiar(orden, prev.desde, hasta))
        setElegida(null)
      }
    }
    window.addEventListener('pointermove', mover)
    window.addEventListener('pointerup', soltar)
    window.addEventListener('pointercancel', soltar)
    return () => {
      window.removeEventListener('pointermove', mover)
      window.removeEventListener('pointerup', soltar)
      window.removeEventListener('pointercancel', soltar)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [arrastre?.desde, cols, filas])

  const bienPuestas = orden.filter((v, i) => v === i).length
  const fondoPieza = (pieza) => ({
    backgroundImage: `url("${config.image}")`,
    backgroundSize: `${cols * 100}% ${filas * 100}%`,
    backgroundPosition: `${cols > 1 ? ((pieza % cols) * 100) / (cols - 1) : 0}% ${filas > 1 ? (Math.floor(pieza / cols) * 100) / (filas - 1) : 0}%`,
  })
  const arrastrando = arrastre && arrastre.movido

  if (!config.image) {
    // Sin imagen publicada no hay rompecabezas posible: se avanza sin trabar
    // al invitado. Mejor saltarse el juego que mostrar un tablero roto.
    return (
      <section className="screen juego juego--muneco juego--fichas">
        <div className="juego-panel">
          <h2 className="juego-title">¡Vamos a tu foto!</h2>
          <button className="cta pulse" onClick={finish}>Continuar 📸</button>
        </div>
      </section>
    )
  }

  return (
    <section className="screen juego juego--muneco juego--fichas">
      <div className="juego-hud">
        <span className="juego-hud__item">🧩 {bienPuestas}/{total}</span>
        {record && <span className="juego-hud__item juego-hud__record">🏆 {record}</span>}
      </div>

      {/* Pista: cómo debe quedar armado. Una vez resuelto sobra — el propio
          tablero ya es la imagen completa. Va grande y arriba del tablero: en la
          fiesta la miniatura de 56 px no se veía (Luis, 2026-09-15). */}
      {!listo && (
        <div className="juego-pista">
          <span className="juego-pista__etiqueta">Así se ve</span>
          <img className="juego-pista__img" src={config.image} alt="Referencia del rompecabezas" />
        </div>
      )}

      {listo && esRecord && <p className="juego-record-nuevo">🏆 ¡NUEVO RÉCORD!</p>}
      <h2 className="juego-title">{listo ? '¡Lo armaste!' : config.label}</h2>
      <p className="juego-sub">
        {listo
          ? `${personaje?.name || 'Tu amigo'} está listo para la foto`
          : `${invitado ? invitado + ', a' : 'A'}rrastra una pieza sobre otra para cambiarlas`}
      </p>

      <div
        ref={tableroRef}
        className={`puzzle-tablero${listo ? ' puzzle-tablero--listo' : ''}${arrastrando ? ' puzzle-tablero--arrastrando' : ''}`}
        style={{ '--puzzle-cols': cols, '--puzzle-filas': filas }}
      >
        {orden.map((pieza, pos) => (
          <button
            key={pos}
            type="button"
            className={`puzzle-pieza${elegida === pos ? ' puzzle-pieza--elegida' : ''}${pieza === pos ? ' puzzle-pieza--ok' : ''}${arrastrando && arrastre.desde === pos ? ' puzzle-pieza--origen' : ''}${arrastrando && arrastre.sobre === pos && arrastre.desde !== pos ? ' puzzle-pieza--destino' : ''}`}
            onPointerDown={levantar(pos)}
            aria-label={`Pieza ${pos + 1}`}
            style={fondoPieza(pieza)}
          />
        ))}
      </div>

      {/* Ficha fantasma que sigue al dedo mientras se arrastra. */}
      {arrastrando && (
        <span
          className="puzzle-fantasma"
          aria-hidden="true"
          style={{ left: arrastre.x, top: arrastre.y, width: arrastre.lado, height: arrastre.lado, ...fondoPieza(orden[arrastre.desde]) }}
        />
      )}

      {listo && <button className="cta pulse" onClick={finish}>Ahora sí, mi foto 📸</button>}

      <button className="juego-skip" onClick={finish}>Saltar ⏭</button>
    </section>
  )
}

/* ── Juego de ritmo (reescrito 2026-08-01) ────────────────────────────────
   La versión anterior se llamaba "ritmo" pero no tenía ritmo: encendía un
   carril al azar cada 680ms y no sonaba nada. Ahora es un juego de ritmo de
   verdad — notas que caen hacia los pads, música sintetizada a 112 BPM y
   puntaje por precisión.

   Comparte motor con El Show 3D (`src/gameAudio.js`): misma batería, mismo
   reloj anclado, mismas ventanas de acierto. Así los dos juegos "de tocar al
   beat" del kiosco se sienten igual y hay un solo lugar donde tocar el tempo.

   Las notas se posicionan en % del campo (no en px) y todo escala con el
   lienzo: funciona igual en un celular que en la tablet de 10".
   ─────────────────────────────────────────────────────────────────────── */
const RITMO_W_PERFECT = 0.17   // ±170ms — dedos de niño, no de músico
const RITMO_W_GOOD = 0.33
const RITMO_APPROACH = 1.7     // segundos que tarda una nota en bajar
const RITMO_LEAD_IN = 2.2

function construirChartRitmo(segundos, carriles, eighth) {
  const notas = []
  let seed = 20260801
  const rnd = () => {
    seed = (seed * 1664525 + 1013904223) >>> 0
    return seed / 4294967296
  }
  let carril = Math.floor(carriles / 2)
  const pasos = Math.max(1, Math.floor(segundos / eighth))
  for (let paso = 0; paso < pasos; paso += 1) {
    const compas = Math.floor(paso / 8)
    const enTiempo = paso % 2 === 0
    let hay = enTiempo
    if (!enTiempo && compas >= 2 && rnd() < Math.min(0.38, 0.1 + compas * 0.05)) hay = true
    if (!hay) continue
    if (notas.length) {
      const salto = rnd() < 0.6 ? (rnd() < 0.5 ? -1 : 1) : 0
      carril = Math.max(0, Math.min(carriles - 1, carril + salto))
    }
    notas.push({ t: RITMO_LEAD_IN + paso * eighth, carril, hecha: false })
  }
  return notas
}

function JuegoRitmo({ config, invitado, personaje, onDone }) {
  const lanes = config.lanes || 4
  const segundos = config.seconds || 15
  // Pool fijo de notas manipuladas por DOM directo, NO por estado de React.
  // A lo sumo hay APPROACH/corchea ≈ 7 notas en vuelo; 12 sobra. Con estado
  // de React esto re-renderizaba el juego 60 veces por segundo y en una
  // tablet Android de gama media se notaba el tirón.
  const notaRefs = useRef([])
  const [score, setScore] = useState(0)
  const [combo, setCombo] = useState(0)
  const [best, setBest] = useState(0)
  const [aciertos, setAciertos] = useState(0)
  const [left, setLeft] = useState(segundos)
  const [golpe, setGolpe] = useState(null)   // {carril, tipo, id} para el flash del pad
  const [fase, setFase] = useState(REDUCE_MOTION ? 'done' : 'playing')
  const [esRecord, setEsRecord] = useState(false)
  // Se lee UNA vez al montar: es el récord a batir, no debe cambiar bajo los
  // pies del jugador cuando él mismo lo supere a mitad de partida.
  const [record] = useState(() => textoRecord('ritmo'))
  const doneRef = useRef(false)
  const apiRef = useRef(null)

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  useEffect(() => {
    if (REDUCE_MOTION) return undefined
    const kit = createAudioKit()
    const reloj = createBeatClock(kit)
    const chart = construirChartRitmo(segundos, lanes, reloj.eighth)
    const total = chart.length
    const fin = RITMO_LEAD_IN + segundos + 0.8
    const st = { proxima: 0, score: 0, combo: 0, best: 0, aciertos: 0, seg: -1 }
    let raf = 0
    let vivo = true
    const timers = new Set()

    const flash = (carril, tipo) => {
      const id = Math.random()
      setGolpe({ carril, tipo, id })
      const t = window.setTimeout(() => {
        timers.delete(t)
        if (vivo) setGolpe((g) => (g && g.id === id ? null : g))
      }, 320)
      timers.add(t)
    }

    const romperCombo = () => {
      st.combo = 0
      setCombo(0)
    }

    reloj.start()

    apiRef.current = (carril) => {
      if (!vivo) return
      if (kit && kit.ctx.state === 'suspended') kit.resume()
      const t = reloj.now()
      let objetivo = null
      let mejor = Infinity
      for (let i = st.proxima; i < chart.length; i += 1) {
        const n = chart[i]
        if (n.t > t + RITMO_W_GOOD) break
        if (n.hecha || n.carril !== carril) continue
        const d = Math.abs(n.t - t)
        if (d < mejor) { mejor = d; objetivo = n }
      }
      const ahora = kit ? kit.ctx.currentTime : 0
      if (!objetivo) {
        romperCombo()
        flash(carril, 'miss')
        if (kit) kit.miss(ahora)
        return
      }
      objetivo.hecha = true
      const perfecto = mejor <= RITMO_W_PERFECT
      st.aciertos += 1
      st.combo += 1
      st.best = Math.max(st.best, st.combo)
      st.score += perfecto ? 100 : 50
      setScore(st.score)
      setCombo(st.combo)
      setAciertos(st.aciertos)
      flash(carril, perfecto ? 'perfect' : 'good')
      if (kit) (perfecto ? kit.perfect(ahora, st.combo) : kit.good(ahora))
      if (navigator.vibrate) navigator.vibrate(perfecto ? 16 : 10)
    }

    const loop = () => {
      if (!vivo) return
      const t = reloj.now()
      reloj.tick(t)

      const seg = Math.max(0, Math.ceil(RITMO_LEAD_IN + segundos - t))
      if (seg !== st.seg) { st.seg = seg; setLeft(seg) }

      // Notas que pasaron de largo: cortan la racha, no restan puntos.
      while (st.proxima < chart.length && chart[st.proxima].t < t - RITMO_W_GOOD) {
        if (!chart[st.proxima].hecha) romperCombo()
        st.proxima += 1
      }

      if (t >= fin) {
        setBest(st.best)
        // El récord se cierra acá, con el puntaje final: si se guardara en
        // cada acierto, el marcador mostraría marcas de partidas a medias.
        setEsRecord(guardarRecord('ritmo', st.score, invitado, 'mayor'))
        setFase('done')
        if (kit) kit.cheer(kit.ctx.currentTime)
        return
      }

      // Notas en vuelo, escritas directo al DOM. `p` va de 0 (arriba) a 1 (pad).
      let slot = 0
      for (let i = st.proxima; i < chart.length && slot < notaRefs.current.length; i += 1) {
        const n = chart[i]
        const dt = n.t - t
        if (dt > RITMO_APPROACH) break
        if (n.hecha) continue
        const el = notaRefs.current[slot]
        if (el) {
          const p = Math.min(1, 1 - dt / RITMO_APPROACH)
          el.style.display = 'block'
          el.style.setProperty('--lane', n.carril)
          el.style.top = `${p * 100}%`
          el.style.opacity = p < 0.06 ? String(p / 0.06) : '1'
        }
        slot += 1
      }
      for (let i = slot; i < notaRefs.current.length; i += 1) {
        const el = notaRefs.current[i]
        if (el) el.style.display = 'none'
      }

      raf = requestAnimationFrame(loop)
    }
    raf = requestAnimationFrame(loop)

    return () => {
      vivo = false
      if (raf) cancelAnimationFrame(raf)
      timers.forEach((t) => window.clearTimeout(t))
      timers.clear()
      apiRef.current = null
      if (kit) kit.close()
    }
  }, [lanes, segundos])

  const tocar = (carril) => apiRef.current?.(carril)

  if (REDUCE_MOTION) {
    return (
      <section className="screen juego juego--ritmo">
        <div className="juego-panel">
          <h2 className="juego-title">{config.label}</h2>
          <p className="juego-sub">Puedes seguir directo a tu foto.</p>
          <button className="cta pulse" onClick={finish}>Ir a mi foto 📸</button>
        </div>
      </section>
    )
  }

  // El chart es determinista: se cuenta una vez, no en cada render del HUD.
  const totalNotas = useMemo(
    () => Math.max(1, construirChartRitmo(segundos, lanes, 60 / DEFAULT_BPM / 2).length),
    [segundos, lanes],
  )
  const precision = aciertos / totalNotas
  const estrellas = precision >= 0.7 ? 3 : precision >= 0.4 ? 2 : 1

  return (
    <section
      className={`screen juego juego--ritmo${combo >= 8 ? ' is-fuego' : ''}`}
      style={config.image ? { backgroundImage: `url("${config.image}")` } : undefined}
      onKeyDown={(e) => {
        const n = Number(e.key)
        if (n >= 1 && n <= lanes) tocar(n - 1)
      }}
      tabIndex={0}
    >
      <div className="juego-hud">
        <span className="juego-hud__item">🎵 {score}</span>
        <span className="juego-hud__item">⏱ {left}s</span>
        {record && <span className="juego-hud__item juego-hud__record">🏆 {record}</span>}
      </div>

      {fase === 'playing' ? (
        <>
          <h2 className="juego-title">{config.label}</h2>
          <p className="juego-sub">
            {invitado ? `¡Vamos ${invitado}! ` : ''}Toca cuando la nota llegue abajo
          </p>
          {combo >= 3 && <div className="ritmo-combo">x{combo}</div>}

          <div className="ritmo-pista" style={{ '--ritmo-lanes': lanes }}>
            {/* Pool fijo: el bucle de animación les escribe top/--lane directo,
                sin pasar por React. Van en % del alto de la pista, así que
                escalan solas con el lienzo. */}
            {/* La zona de caída excluye la altura de los pads: así top:100%
                cae EXACTO sobre la línea de acierto y no detrás de los pads. */}
            <div className="ritmo-caida" aria-hidden="true">
              {Array.from({ length: 12 }, (_, i) => (
                <span
                  key={i}
                  ref={(el) => { notaRefs.current[i] = el }}
                  className="ritmo-nota"
                  style={{ display: 'none' }}
                />
              ))}
            </div>
            <div className="ritmo-pads">
              {Array.from({ length: lanes }, (_, carril) => {
                const g = golpe && golpe.carril === carril ? golpe.tipo : null
                return (
                  <button
                    key={carril}
                    type="button"
                    className={`ritmo-pad${g ? ` ritmo-pad--${g}` : ''}`}
                    onPointerDown={() => tocar(carril)}
                    aria-label={`Carril ${carril + 1}`}
                  />
                )
              })}
            </div>
          </div>
        </>
      ) : (
        <div className="juego-panel">
          {esRecord && <p className="juego-record-nuevo">🏆 ¡NUEVO RÉCORD!</p>}
          <p className="juego-resultado-emoji">{'★'.repeat(estrellas)}{'☆'.repeat(3 - estrellas)}</p>
          <h2 className="juego-title">¡Gran presentación!</h2>
          <p className="juego-sub">
            {score > 0 ? `${score} puntos` : '¡Casi!'}
            {best >= 3 ? ` · racha de ${best}` : ''}
            {personaje?.name ? ` · ${personaje.name} te espera` : ''}
          </p>
          <button className="cta pulse" onClick={finish}>Ahora sí, mi foto 📸</button>
        </div>
      )}
      <button className="juego-skip" onClick={finish}>Saltar ⏭</button>
    </section>
  )
}

/* ── Juego de escudo (reescrito 2026-08-01) ───────────────────────────────
   Antes era UN emoji que se teletransportaba cada 850ms: sin racha, sin
   riesgo y sin nada que mirar. Ahora hay varios escudos a la vez, cada uno
   con su propia vida — si uno se apaga solo, corta la racha. Eso le da al
   niño una razón para moverse rápido en vez de esperar el salto.

   Las metas viven en % del campo, así que el área de juego crece con el
   lienzo: en la tablet de 10" hay más espacio real, no los mismos píxeles.
   ─────────────────────────────────────────────────────────────────────── */
const ESCUDO_META = 10

function JuegoEscudo({ config, invitado, personaje, onDone }) {
  const segundos = config.seconds || 15
  const [metas, setMetas] = useState([])
  const [chispas, setChispas] = useState([])
  const [score, setScore] = useState(0)
  const [combo, setCombo] = useState(0)
  const [best, setBest] = useState(0)
  const [left, setLeft] = useState(segundos)
  const [fase, setFase] = useState(REDUCE_MOTION ? 'done' : 'playing')
  const [esRecord, setEsRecord] = useState(false)
  const [record] = useState(() => textoRecord('escudo'))
  const doneRef = useRef(false)
  const idRef = useRef(0)
  const comboRef = useRef(0)
  const bestRef = useRef(0)
  const scoreRef = useRef(0)

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  // Cuenta regresiva.
  useEffect(() => {
    if (fase !== 'playing') return undefined
    const t = setInterval(() => {
      setLeft((v) => {
        if (v <= 1) {
          clearInterval(t)
          setBest(bestRef.current)
          setEsRecord(guardarRecord('escudo', scoreRef.current, invitado, 'mayor'))
          setFase('done')
          return 0
        }
        return v - 1
      })
    }, 1000)
    return () => clearInterval(t)
  }, [fase])

  // Aparición de escudos. Cada uno se apaga solo si nadie lo toca: ahí está
  // la tensión que antes no existía.
  useEffect(() => {
    if (fase !== 'playing') return undefined
    const timers = new Set()
    const spawn = setInterval(() => {
      idRef.current += 1
      const id = idRef.current
      const vidaMs = 1500 + Math.random() * 900
      setMetas((list) => [
        ...list.slice(-5),
        { id, x: 14 + Math.random() * 72, y: 16 + Math.random() * 66, vidaMs },
      ])
      const t = window.setTimeout(() => {
        timers.delete(t)
        setMetas((list) => {
          if (!list.some((m) => m.id === id)) return list // ya la tocaron
          comboRef.current = 0
          setCombo(0)
          return list.filter((m) => m.id !== id)
        })
      }, vidaMs)
      timers.add(t)
    }, 720)
    return () => {
      clearInterval(spawn)
      timers.forEach((t) => window.clearTimeout(t))
    }
  }, [fase])

  useEffect(() => {
    if (fase !== 'done' || REDUCE_MOTION) return undefined
    const t = setTimeout(finish, 2600)
    return () => clearTimeout(t)
  }, [fase, finish])

  const activar = (meta) => {
    setMetas((list) => list.filter((m) => m.id !== meta.id))
    comboRef.current += 1
    bestRef.current = Math.max(bestRef.current, comboRef.current)
    setCombo(comboRef.current)
    // scoreRef espeja el puntaje porque el temporizador cierra el récord desde
    // un setInterval, donde el `score` del closure ya estaría viejo.
    scoreRef.current += comboRef.current >= 5 ? 2 : 1
    setScore(scoreRef.current)
    playSound(CONFIG.audio.nota)
    if (navigator.vibrate) navigator.vibrate(14)
    // Chispa en el lugar exacto del impacto: feedback sin costo de layout.
    const chispaId = meta.id + 1e6
    setChispas((list) => [...list, { id: chispaId, x: meta.x, y: meta.y }])
    setTimeout(() => setChispas((list) => list.filter((c) => c.id !== chispaId)), 520)
  }

  if (REDUCE_MOTION) {
    return (
      <section className="screen juego juego--escudo">
        <div className="juego-panel">
          <h2 className="juego-title">{config.label}</h2>
          <button className="cta pulse" onClick={finish}>Ir a mi foto 📸</button>
        </div>
      </section>
    )
  }

  const estrellas = score >= ESCUDO_META * 1.6 ? 3 : score >= ESCUDO_META ? 2 : 1

  return (
    <section
      className={`screen juego juego--escudo${combo >= 5 ? ' is-fuego' : ''}`}
      style={config.image ? { backgroundImage: `url("${config.image}")` } : undefined}
    >
      <div className="juego-hud">
        <span className="juego-hud__item">🛡️ {score}</span>
        <span className="juego-hud__item">⏱ {left}s</span>
        {record && <span className="juego-hud__item juego-hud__record">🏆 {record}</span>}
      </div>
      {fase === 'playing' ? (
        <>
          <h2 className="juego-title">{config.label}</h2>
          <p className="juego-sub">
            {invitado ? `${invitado}, a` : 'A'}ctiva los escudos antes de que se apaguen
          </p>
          {combo >= 3 && <div className="ritmo-combo">x{combo}</div>}
          <div className="escudo-field">
            {metas.map((m) => (
              <button
                key={m.id}
                type="button"
                className="escudo-target"
                style={{
                  left: `${m.x}%`,
                  top: `${m.y}%`,
                  // La barra de vida del escudo es la propia animación: se
                  // encoge hasta apagarse, así se ve cuál está por vencer.
                  animationDuration: `${m.vidaMs}ms`,
                }}
                onPointerDown={() => activar(m)}
                aria-label="Activar escudo"
              >
                🛡️
              </button>
            ))}
            {chispas.map((c) => (
              <span
                key={c.id}
                className="escudo-chispa"
                style={{ left: `${c.x}%`, top: `${c.y}%` }}
                aria-hidden="true"
              />
            ))}
          </div>
        </>
      ) : (
        <div className="juego-panel">
          {esRecord && <p className="juego-record-nuevo">🏆 ¡NUEVO RÉCORD!</p>}
          <p className="juego-resultado-emoji">{'★'.repeat(estrellas)}{'☆'.repeat(3 - estrellas)}</p>
          <h2 className="juego-title">¡Ciudad protegida!</h2>
          <p className="juego-sub">
            {score} escudos{best >= 3 ? ` · racha de ${best}` : ''}
            {personaje?.name ? ` · ${personaje.name} te espera` : ''}
          </p>
          <button className="cta pulse" onClick={finish}>Ahora sí, mi foto 📸</button>
        </div>
      )}
      <button className="juego-skip" onClick={finish}>Saltar ⏭</button>
    </section>
  )
}

function JuegoCopos({ config, invitado, personaje, onDone }) {
  const flow = config || THEME_FLOW.game || { seconds: 15, label: '¡Atrapa los copos!' }
  // El HUD y la pantalla de resultado usaban ❄️ fijo aunque la temática atrape
  // otra cosa (estrellas, cocos...). Ahora toman el propio emoji de la
  // temática y solo caen en ❄️ si no definió ninguno (Luis, 2026-07-28).
  const iconoJuego = flow.emojis?.[0] || COPO_EMOJIS[0]
  const [copos, setCopos] = useState([])
  const [avisos, setAvisos] = useState([]) // 🚫 flotante transitorio al tocar una trampa
  const [score, setScore] = useState(0)
  const [combo, setCombo] = useState(0)
  const [left, setLeft] = useState(flow.seconds)
  const [phase, setPhase] = useState(REDUCE_MOTION ? 'done' : 'playing')
  const [esRecord, setEsRecord] = useState(false)
  const [record] = useState(() => textoRecord('copos'))
  const idRef = useRef(0)
  const doneRef = useRef(false)
  const comboRef = useRef(0)
  const scoreRef = useRef(0)

  // Un solo camino de salida: evita que el temporizador y el botón disparen
  // onDone dos veces y salten una pantalla de más.
  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone(scoreRef.current)
  }, [onDone])

  // Cuenta regresiva.
  useEffect(() => {
    if (phase !== 'playing') return undefined
    const t = setInterval(() => {
      setLeft((v) => {
        if (v <= 1) {
          clearInterval(t)
          setEsRecord(guardarRecord('copos', scoreRef.current, invitado, 'mayor'))
          setPhase('done')
          return 0
        }
        return v - 1
      })
    }, 1000)
    return () => clearInterval(t)
  }, [phase])

  // Aparición de copos + limpieza de los que ya cayeron enteros.
  useEffect(() => {
    if (phase !== 'playing') return undefined
    const spawn = setInterval(() => {
      idRef.current += 1
      const id = idRef.current
      const trampa = Math.random() < COPO_TRAMPA_PROB
      const copo = {
        id,
        trampa,
        leftPct: 6 + Math.random() * 84,
        durationS: 3.4 + Math.random() * 1.8,
        sizeRem: 2.2 + Math.random() * 1.6,
        emoji: trampa
          ? COPO_TRAMPA_EMOJI
          : (flow.emojis?.length ? flow.emojis : COPO_EMOJIS)[id % (flow.emojis?.length || COPO_EMOJIS.length)],
      }
      setCopos((list) => [...list.slice(-14), copo])
      // Se descarta solo cuando terminó su caída; no queda basura en el DOM.
      setTimeout(() => {
        setCopos((list) => list.filter((c) => c.id !== id))
      }, copo.durationS * 1000 + 200)
    }, 430)
    return () => clearInterval(spawn)
  }, [phase])

  // Al terminar el tiempo se muestra el resultado un instante y se avanza solo.
  useEffect(() => {
    if (phase !== 'done' || REDUCE_MOTION) return undefined
    const t = setTimeout(finish, 2600)
    return () => clearTimeout(t)
  }, [phase, finish])

  const atrapar = (id, ev) => {
    const item = copos.find((c) => c.id === id)
    setCopos((list) => list.filter((c) => c.id !== id))

    // Trampa: no suma, avisa con sonido + 🚫 flotante donde tocó. Nunca cuenta
    // como acierto (Luis, 2026-07-28: "que no tome como correcto").
    if (item?.trampa) {
      comboRef.current = 0
      setCombo(0)
      playSound(CONFIG.audio.error)
      const campo = ev?.currentTarget?.closest('.juego-campo')
      const rect = campo?.getBoundingClientRect()
      if (rect && ev) {
        const avisoId = id + 1e6
        const x = ev.clientX - rect.left
        const y = ev.clientY - rect.top
        setAvisos((list) => [...list, { id: avisoId, x, y }])
        setTimeout(() => {
          setAvisos((list) => list.filter((a) => a.id !== avisoId))
        }, 550)
      }
      return
    }

    // Racha: a partir de 5 seguidos cada acierto vale doble. Mismo lenguaje
    // que Ritmo, Escudo y El Show 3D, para que los juegos se sientan de la
    // misma familia y el niño entienda el premio sin que nadie se lo explique.
    comboRef.current += 1
    setCombo(comboRef.current)
    // Igual que en Escudo: el temporizador cierra el récord desde un
    // setInterval y ahí el `score` del closure ya está viejo.
    scoreRef.current += comboRef.current >= 5 ? 2 : 1
    setScore(scoreRef.current)
    playSound(CONFIG.audio.nota)
  }

  if (REDUCE_MOTION) {
    return (
      <section className="screen juego">
        <div className="juego-panel">
          <h2 className="juego-title">{flow.label}</h2>
          <p className="juego-sub">Este juego usa animación. Puedes seguir directo a tu foto.</p>
          <button className="cta pulse" onClick={finish}>Ir a mi foto 📸</button>
        </div>
      </section>
    )
  }

  return (
    <section
      className={`screen juego${flow.image ? ' juego--copos' : ''}${combo >= 5 ? ' is-fuego' : ''}`}
      style={flow.image ? { backgroundImage: `url("${flow.image}")` } : undefined}
    >
      <div className="juego-hud">
        <span className="juego-hud__item">{iconoJuego} {score}</span>
        <span className="juego-hud__item">⏱ {left}s</span>
        {record && <span className="juego-hud__item juego-hud__record">🏆 {record}</span>}
      </div>

      {phase === 'playing' && combo >= 3 && <div className="ritmo-combo">x{combo}</div>}

      {phase === 'playing' && (
        <>
          <h2 className="juego-title">{flow.label}</h2>
          <p className="juego-sub">
            {invitado ? `¡Vamos ${invitado}!` : '¡Vamos!'} Tócalos antes de que lleguen al suelo
          </p>
          <div className="juego-campo" aria-hidden="true">
            {copos.map((c) => (
              <button
                key={c.id}
                type="button"
                className={`copo${c.trampa ? ' copo--trampa' : ''}`}
                style={{
                  left: `${c.leftPct}%`,
                  fontSize: `${c.sizeRem}rem`,
                  animationDuration: `${c.durationS}s`,
                }}
                onPointerDown={(ev) => atrapar(c.id, ev)}
                aria-label={c.trampa ? 'Objeto incorrecto' : 'Copo de nieve'}
              >
                {c.emoji}
              </button>
            ))}
            {avisos.map((a) => (
              <span key={a.id} className="copo-aviso" style={{ left: a.x, top: a.y }}>
                🚫
              </span>
            ))}
          </div>
        </>
      )}

      {phase === 'done' && (
        <div className="juego-panel">
          {esRecord && <p className="juego-record-nuevo">🏆 ¡NUEVO RÉCORD!</p>}
          <p className="juego-resultado-emoji">{score >= 10 ? '🏆' : iconoJuego}</p>
          <h2 className="juego-title">
            {score === 0 ? '¡Casi!' : `¡Atrapaste ${score}!`}
          </h2>
          <p className="juego-sub">
            {personaje?.name ? `${personaje.name} está orgulloso de ti` : '¡Muy bien!'}
          </p>
          <button className="cta pulse" onClick={finish}>Ahora sí, mi foto 📸</button>
        </div>
      )}

      <button className="juego-skip" onClick={finish}>
        Saltar ⏭
      </button>
    </section>
  )
}

/* ============================================================
   3) TRANSICION WOW — parallax + confetti, auto-avanza
   ============================================================ */
const TRANSITION_DURATION_MS = 3800 // no reduced-motion; el path 3D usa el mismo valor

function TransicionWow({ invitado, personaje, onDone }) {
  const confRef = useRef(null)
  // Se calcula una sola vez por pantalla (supports3D() ya cachea el resultado
  // a nivel de módulo — no vuelve a probar WebGL en cada invitado).
  const [use3D] = useState(() => supports3D())

  useEffect(() => {
    const stop = burstConfetti(confRef.current, { duration: 3500, count: 200 })
    const t = setTimeout(onDone, REDUCE_MOTION ? 1200 : TRANSITION_DURATION_MS)
    return () => {
      stop && stop()
      clearTimeout(t)
    }
  }, [onDone])

  // Preferimos el recorte transparente del ganador (mismo que usa la foto
  // compuesta); si aún no cargó o no existe, el JPG normal también sirve
  // como textura (se ve con fondo rectangular, pero no rompe la escena).
  const charName = personaje && personaje.name
  const charSrc = (charName && (getCharPng(charName)?.src || CHAR_IMG[charName])) || null

  return (
    <section className="screen transition">
      {use3D ? (
        <ToyTrack3D charSrc={charSrc} durationMs={TRANSITION_DURATION_MS} />
      ) : (
        <div
          className="transition-bg"
          style={{ backgroundImage: `url(${CONFIG.images.fondo})` }}
        />
      )}
      <div className="transition-overlay" />
      <div className="transition-text">
        <h2>¡Ahora nos tomaremos una foto!</h2>
        <p>Sonríe {invitado},</p>
        {nombreEvento() !== '' && <h1>{nombreEvento()}</h1>}
      </div>
      <canvas ref={confRef} className="confetti-canvas" />
    </section>
  )
}

/* ============================================================
   4) CAPTURE — webcam en vivo + capturar
   ============================================================ */
/**
 * La guía de Asómate sobre la cámara: el óvalo donde va a caer el hueco del personaje, con
 * el resto del cuadro oscurecido para que el niño ponga la cara ahí. Es una capa aparte del
 * video: la foto se captura del video y la guía nunca sale en ella. El óvalo es simétrico,
 * así que da lo mismo que la vista en vivo esté espejada.
 */
function GuiaAsomate({ personaje, caja }) {
  const g = guiaEnPantalla(personaje, caja, caja)
  return (
    <svg
      className="cam-guia"
      viewBox={`0 0 ${caja.ancho} ${caja.alto}`}
      width={caja.ancho}
      height={caja.alto}
      aria-hidden="true"
    >
      <defs>
        <mask id="cam-guia-hueco">
          <rect width="100%" height="100%" fill="#fff" />
          <ellipse cx={g.cx} cy={g.cy} rx={g.rx} ry={g.ry} fill="#000" />
        </mask>
      </defs>
      <rect width="100%" height="100%" fill="rgba(0,0,0,0.45)" mask="url(#cam-guia-hueco)" />
      <ellipse className="cam-guia__borde" cx={g.cx} cy={g.cy} rx={g.rx} ry={g.ry} />
    </svg>
  )
}

// `resolucion`: lo que se le pide a la cámara como ideal. Las fiestas siguen en 1280×720; la feria pide 1920×1080
// para que la cara salga nítida en la tablet (AT-CUMPLECLICK-031).
const CAPTURA_RESOLUCION = { ancho: 1280, alto: 720 }
function Capture({ onCapture, guia, onCancel, resolucion = CAPTURA_RESOLUCION }) {
  const videoRef = useRef(null)
  const streamRef = useRef(null)
  const [error, setError] = useState(null)
  const [count, setCount] = useState(null)
  const [ready, setReady] = useState(false)
  const [attempt, setAttempt] = useState(0) // reintentos sin recargar la página
  const [cameras, setCameras] = useState([])
  const [selectedCamera, setSelectedCamera] = useState('')
  // Asómate: la caja del video y el tamaño del cuadro, para ubicar la guía. Se mide cuando
  // la cámara ya entrega imagen y cada vez que la caja cambia (giro de la tablet, barra del
  // navegador que aparece o se esconde).
  const [cajaGuia, setCajaGuia] = useState(null)
  // La cuenta regresiva en curso. Si la pantalla se desmonta a medias (Inicio o Volver en un
  // cumpleaños de adulto), se cancela y no dispara una foto sobre la pantalla siguiente.
  const cuentaRef = useRef(null)
  useEffect(() => () => {
    if (cuentaRef.current) clearInterval(cuentaRef.current)
    cuentaRef.current = null
  }, [])

  useEffect(() => {
    if (!guia || !ready) return undefined
    const video = videoRef.current
    const medir = () => {
      if (!video || !video.videoWidth) return
      setCajaGuia({
        ancho: video.clientWidth,
        alto: video.clientHeight,
        videoWidth: video.videoWidth,
        videoHeight: video.videoHeight,
      })
    }
    medir()
    window.addEventListener('resize', medir)
    const observador = typeof ResizeObserver !== 'undefined' && video ? new ResizeObserver(medir) : null
    if (observador) observador.observe(video)
    return () => {
      window.removeEventListener('resize', medir)
      if (observador) observador.disconnect()
    }
  }, [guia, ready])

  useEffect(() => {
    let cancelled = false
    setError(null)
    setReady(false)

    // Si en 10s no llegan fotogramas, avisar aunque getUserMedia haya
    // entregado un stream. Algunos Chrome dejan play() pendiente y antes la
    // UI quedaba para siempre detrás de "Abriendo la cámara…".
    const watchdog = setTimeout(() => {
      const video = videoRef.current
      if (!cancelled && (!video || video.readyState < 2 || !video.videoWidth)) {
        setError(streamRef.current
          ? 'La cámara fue detectada, pero no está entregando imagen. Revisa la tapa física de privacidad, elige otra cámara o cierra Zoom/Teams y reintenta.'
          : 'Chrome todavía no entrega acceso a la cámara. Acepta el permiso en la barra de dirección y toca Reintentar.')
      }
    }, 10000)

    async function startCam() {
      try {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          throw Object.assign(new Error('insecure'), { name: 'InsecureContext' })
        }
        if (streamRef.current) streamRef.current.getTracks().forEach((track) => track.stop())
        const videoConstraints = selectedCamera
          ? { deviceId: { exact: selectedCamera }, width: { ideal: resolucion.ancho }, height: { ideal: resolucion.alto } }
          : { facingMode: { ideal: 'user' }, width: { ideal: resolucion.ancho }, height: { ideal: resolucion.alto } }
        const stream = await navigator.mediaDevices.getUserMedia({
          video: videoConstraints,
          audio: false,
        })
        if (cancelled) {
          stream.getTracks().forEach((t) => t.stop())
          return
        }
        streamRef.current = stream
        if (videoRef.current) {
          const video = videoRef.current
          const markReady = () => {
            if (!cancelled && video.videoWidth > 0 && video.readyState >= 2) {
              clearTimeout(watchdog)
              setReady(true)
            }
          }
          video.onloadedmetadata = markReady
          video.oncanplay = markReady
          video.onplaying = markReady
          video.srcObject = stream
          video.play().then(markReady).catch(() => {
            // loadedmetadata/canplay siguen siendo la fuente de verdad.
          })

          const devices = await navigator.mediaDevices.enumerateDevices()
          if (!cancelled) {
            const videoDevices = devices
              .filter((device) => device.kind === 'videoinput')
              .map((device, index) => ({
                id: device.deviceId,
                label: device.label || `Cámara ${index + 1}`,
              }))
            setCameras(videoDevices)

            // Chrome puede elegir primero una cámara virtual (teléfono/OBS) que
            // entrega un lienzo negro. En modo automático priorizamos hardware
            // físico; el usuario conserva siempre el selector para cambiarlo.
            if (!selectedCamera) {
              const activeId = stream.getVideoTracks()[0]?.getSettings?.().deviceId || ''
              const active = videoDevices.find((device) => device.id === activeId)
              const isVirtual = (label) => /virtual|obs|manycam|snap camera/i.test(label || '')
              const physical = videoDevices.find((device) => !isVirtual(device.label))
              if (active && isVirtual(active.label) && physical && physical.id !== active.id) {
                setSelectedCamera(physical.id)
              }
            }
          }
        }
      } catch (e) {
        if (cancelled) return
        const name = e && e.name
        setError(
          name === 'NotAllowedError'
            ? 'Permiso de cámara denegado. Toca el ícono de cámara/candado en la barra de dirección, elige "Permitir" y reintenta.'
            : name === 'NotReadableError'
            ? 'La cámara está ocupada por otra aplicación. Ciérrala (Zoom, Teams, otra pestaña) y reintenta.'
            : name === 'NotFoundError'
            ? 'No se encontró ninguna cámara en este dispositivo.'
            : name === 'InsecureContext'
            ? 'El navegador bloquea la cámara en esta dirección. Usa http://localhost o la URL HTTPS de producción.'
            : 'No se pudo abrir la cámara. Reintenta o recarga la página.'
        )
      }
    }
    startCam()
    // IMPORTANTE: apagar la camara al salir de la pantalla
    return () => {
      cancelled = true
      clearTimeout(watchdog)
      if (streamRef.current) streamRef.current.getTracks().forEach((t) => t.stop())
      streamRef.current = null
    }
  }, [attempt, selectedCamera])

  const doCapture = () => {
    const v = videoRef.current
    if (!v || !v.videoWidth) return
    const c = document.createElement('canvas')
    c.width = v.videoWidth
    c.height = v.videoHeight
    // se guarda SIN espejo (texto legible); la vista en vivo si va espejada
    c.getContext('2d').drawImage(v, 0, 0, c.width, c.height)
    playSound(CONFIG.audio.captura)
    onCapture(c.toDataURL('image/png'))
  }

  const startCountdown = () => {
    if (cuentaRef.current) return
    let n = 3
    setCount(n)
    const iv = setInterval(() => {
      n -= 1
      if (n <= 0) {
        clearInterval(iv)
        cuentaRef.current = null
        setCount(null)
        doCapture()
      } else setCount(n)
    }, 800)
    cuentaRef.current = iv
  }

  return (
    <section className="screen capture">
      {cameras.length > 1 && (
        <label className="camera-picker">
          <span>Cámara</span>
          <select
            value={selectedCamera}
            onChange={(event) => setSelectedCamera(event.target.value)}
            aria-label="Elegir cámara"
          >
            <option value="">Automática</option>
            {cameras.map((camera) => (
              <option key={camera.id} value={camera.id}>{camera.label}</option>
            ))}
          </select>
        </label>
      )}
      {error ? (
        <div className="cam-error">
          <div className="big-emoji">📷❌</div>
          <p>{error}</p>
          <button className="cta" onClick={() => setAttempt((a) => a + 1)}>
            Reintentar
          </button>
          <button className="cta ghost" onClick={() => location.reload()} style={{ marginTop: 12 }}>
            Recargar página
          </button>
          {/* Cumpleaños de adulto: sin cámara igual se puede volver y jugar (revisión B, CX-10). */}
          {onCancel && (
            <button className="cta ghost" onClick={onCancel} style={{ marginTop: 12 }}>
              🏠 Volver al inicio
            </button>
          )}
        </div>
      ) : (
        <>
          <video ref={videoRef} className="cam mirror" playsInline muted autoPlay />
          {guia && ready && cajaGuia && <GuiaAsomate personaje={guia} caja={cajaGuia} />}
          {!ready && (
            <div className="cam-waiting">
              <div className="big-emoji">📷</div>
              <p>Abriendo la cámara…</p>
              <p className="cam-waiting-sub">Si el navegador pide permiso, toca “Permitir”</p>
            </div>
          )}
          {count !== null && <div className="countdown">{count}</div>}
          <div className="capture-bar">
            <button className="shutter" onClick={startCountdown} aria-label="Capturar foto" disabled={!ready}>
              📸
            </button>
            <p className="capture-hint">
              {guia ? 'Pon tu cara dentro del óvalo y toca el botón' : '¡Sonríe! Toca el botón'}
            </p>
          </div>
        </>
      )}
    </section>
  )
}

/* ============================================================
   5) PREVIEW — compone foto DENTRO del marco sobre el fondo
   ============================================================ */
function roundedSquarePath(ctx, x, y, size, radius) {
  const r = Math.max(0, Math.min(radius, size / 2))
  ctx.beginPath()
  ctx.moveTo(x + r, y)
  ctx.lineTo(x + size - r, y)
  ctx.quadraticCurveTo(x + size, y, x + size, y + r)
  ctx.lineTo(x + size, y + size - r)
  ctx.quadraticCurveTo(x + size, y + size, x + size - r, y + size)
  ctx.lineTo(x + r, y + size)
  ctx.quadraticCurveTo(x, y + size, x, y + size - r)
  ctx.lineTo(x, y + r)
  ctx.quadraticCurveTo(x, y, x + r, y)
  ctx.closePath()
}

/**
 * Como sale del lienzo la foto que se entrega y se sube.
 *
 * JPEG y no PNG: el PNG de una foto de 1080x1920 pesa ~2,2 MB y el mismo lienzo en JPEG 92
 * pesa ~350 KB. Seis veces menos por el wifi del salon, que es donde el invitado decide si
 * guarda la foto o se aburre. La perdida existe —JPEG siempre pierde— pero medida sobre una
 * foto real da 1 punto de error sobre 255, y ampliando 3x el texto (lo peor para JPEG) no se
 * distingue del PNG. Por debajo de 90 si aparece halo en las letras, por eso 92 y no menos.
 *
 * La captura de la camara NO pasa por aca: se compone desde ella y comprimirla antes seria
 * una perdida de mas, sin ganar nada.
 */
const CALIDAD_JPEG = 0.92
/**
 * La extension que de verdad tiene el archivo, leida del propio data URL.
 *
 * Escrita a mano se desincroniza: al pasar el kiosco a JPEG, las descargas siguieron
 * llamandose ".png" y en la galeria publica el mismo desfase hizo que "Emilia.jpg" no
 * calzara con la invitada Emilia.
 */
function extensionDe(dataUrl) {
  return /^data:image\/png/i.test(dataUrl || '') ? 'png' : 'jpg'
}

function exportarFoto(canvas) {
  return canvas.toDataURL('image/jpeg', CALIDAD_JPEG)
}

/**
 * Baja la foto a la tablet. Es el respaldo de la fiesta: si el wifi del salón se cae, la
 * foto ya está en el aparato y se recupera después.
 *
 * 🔴 Se llama ANTES de subir, nunca después. Un corte entre las dos deja la foto sin
 * ninguna copia, y el niño ya se fue.
 *
 * Devuelve si se pudo: el navegador puede negarse (una pestaña sin permiso de descarga), y
 * quien llame tiene que poder decir la verdad en vez de prometer un respaldo que no existe.
 */
function guardarEnLaTablet(imagen, nombre) {
  if (!imagen) return false
  try {
    const a = document.createElement('a')
    a.href = imagen
    a.download = `${nombre}-${Date.now()}.${extensionDe(imagen)}`
    document.body.appendChild(a)
    a.click()
    a.remove()
    return true
  } catch {
    return false
  }
}

function composeImage(bgImg, photoImg, invitado = '', charImg = null, charName = '') {
  const W = bgImg?.naturalWidth || 1080
  const H = bgImg?.naturalHeight || 1920
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const ctx = c.getContext('2d')

  if (bgImg) ctx.drawImage(bgImg, 0, 0, W, H)
  else {
    ctx.fillStyle = '#ffe9d9'
    ctx.fillRect(0, 0, W, H)
  }

  // La imagen base YA contiene el marco dorado. Solo rellenamos su área útil:
  // dibujar otro aro encima era lo que hacía ver la foto desalineada.
  const {
    oy,
    oh,
    photoLeft,
    photoTop,
    photoSide,
    top: frameTop,
    left: frameLeft,
    right: frameRight,
    cx: frameCx,
    cy: frameCy,
    side: frameSide,
  } = getSquarePhotoGeometry(CONFIG.frameBox, W, H)
  const photoRadius = W * 0.006

  // Foto del invitado con recorte cuadrado y cover-fit, centrada dentro del
  // marco existente y dejando visible todo su borde decorativo.
  ctx.save()
  roundedSquarePath(ctx, photoLeft, photoTop, photoSide, photoRadius)
  ctx.clip()
  const cropSide = Math.min(photoImg.width, photoImg.height)
  const sx = (photoImg.width - cropSide) / 2
  const sy = (photoImg.height - cropSide) / 2
  ctx.drawImage(photoImg, sx, sy, cropSide, cropSide, photoLeft, photoTop, photoSide, photoSide)
  ctx.restore()

  // Filo fino: integra la foto con el marco sin fabricar un segundo marco.
  roundedSquarePath(ctx, photoLeft, photoTop, photoSide, photoRadius)
  ctx.lineWidth = Math.max(2, W * 0.004)
  ctx.strokeStyle = 'rgba(255,246,211,0.92)'
  ctx.stroke()

  // Cintillo con el nombre de la temática (ej "CARS"), a caballo sobre el
  // borde superior del marco dorado — como una placa de trofeo.
  if (THEME_LABEL) drawThemeRibbon(ctx, frameCx, frameTop, frameSide, W)

  // Agradecimiento al costado del marco: K-Pop a la derecha (Luis, 2026-07-28),
  // Héroes a la izquierda y alineado a la izquierda (Luis, 2026-08-01, con
  // captura). El resto sigue como siempre: centrado debajo de la foto completa.
  // Héroes pasó a la derecha el 26-09: con el marco calibrado sobre fondo-sala.jpg (antes usaba el marco por
  // defecto y la foto caía sobre los globos) a la izquierda quedan 190 px y el texto salía diminuto sobre el borde.
  const textSide = THEME_SLUG === 'kpop' || THEME_SLUG === 'heroes' ? 'right' : null
  const textBeside = textSide !== null
  const textSideMargin = W * 0.045
  const textSideCx = textSide === 'right' ? (frameRight + W) / 2 : frameLeft / 2
  const textSideMaxW = textSide === 'left' ? Math.max(W * 0.18, frameLeft - textSideMargin * 2) : W * 0.3
  const textSideX = textSideMargin
  // El texto comienza debajo del marco completo, no encima de la foto.
  const textBaseY = oy + oh + H * 0.018

  // Pie de foto con el personaje que salió en la ruleta. La pista del
  // personaje termina en 88% del alto, así que la placa vive en la franja
  // libre de abajo sin taparlo ni chocar con el watermark de marca (que va
  // pegado al borde izquierdo).
  let charPlateBottom = null
  if (charName) {
    charPlateBottom = H * 0.945
    drawCharacterNamePlate(ctx, charName, W / 2, charPlateBottom, W)
  }

  // El personaje sorteado queda centrado y apoyado en la pista inferior. Si el
  // PNG aún no cargó o no existe, se omite sin romper el compositing.
  if (charImg && charImg.naturalWidth) {
    const placement = getTrackCharacterGeometry(
      charImg.naturalWidth,
      charImg.naturalHeight,
      W,
      H,
      THEME_SLUG === 'hielo' || THEME_SLUG === 'kpop'
    )
    if (placement) {
      // Sombra de contacto para que ruedas/pies se sientan apoyados en la pista.
      ctx.save()
      ctx.fillStyle = 'rgba(0,0,0,0.28)'
      ctx.filter = `blur(${Math.max(3, W * 0.009)}px)`
      ctx.beginPath()
      ctx.ellipse(
        W / 2,
        placement.bottom + H * 0.006,
        placement.width * 0.34,
        Math.max(H * 0.008, placement.height * 0.055),
        0,
        0,
        Math.PI * 2
      )
      ctx.fill()
      ctx.restore()

      ctx.save()
      ctx.shadowColor = 'rgba(0,0,0,0.32)'
      ctx.shadowBlur = W * 0.016
      ctx.shadowOffsetY = W * 0.01
      ctx.drawImage(charImg, placement.left, placement.top, placement.width, placement.height)
      ctx.restore()
    }
  }

  ctx.textAlign = textSide === 'left' ? 'left' : 'center'
  ctx.textBaseline = 'middle'

  const textCx = textSide === 'left' ? textSideX : textBeside ? textSideCx : W / 2
  const maxW1 = textBeside ? textSideMaxW : W * 0.86
  const maxW2 = textBeside ? textSideMaxW : W * 0.88

  // Línea 1: "Muchas gracias {invitado}"
  const line1 = invitado ? `Muchas gracias ${invitado}` : 'Muchas gracias'
  let fs1 = Math.round(W * 0.046)
  ctx.font = `800 ${fs1}px 'Baloo 2', system-ui, sans-serif`
  while (ctx.measureText(line1).width > maxW1 && fs1 > (textBeside ? 12 : 14)) {
    fs1 -= 2
    ctx.font = `800 ${fs1}px 'Baloo 2', system-ui, sans-serif`
  }
  const line1Y = textBeside ? frameCy - fs1 * 0.75 : textBaseY
  ctx.shadowColor = 'rgba(0,0,0,0.5)'
  ctx.shadowBlur = 10
  ctx.shadowOffsetY = 3
  ctx.lineJoin = 'round'
  ctx.lineWidth = Math.max(3, fs1 * 0.09)
  ctx.strokeStyle = cssVar('--dark2', '#7a0008')
  ctx.strokeText(line1, textCx, line1Y)
  ctx.fillStyle = cssVar('--yellow', '#ffb800')
  ctx.fillText(line1, textCx, line1Y)

  // Línea 2: "por venir al baby shower de X" o "a la fiesta de X" segun la
  // modalidad. Es el texto que el invitado se lleva impreso o en el celular,
  // asi que decirle "fiesta" a un baby shower se nota.
  const line2 = `por venir ${eventoFraseA()}`
  let fs2 = Math.round(W * 0.036)
  ctx.font = `800 ${fs2}px 'Baloo 2', system-ui, sans-serif`
  while (ctx.measureText(line2).width > maxW2 && fs2 > (textBeside ? 10 : 12)) {
    fs2 -= 2
    ctx.font = `800 ${fs2}px 'Baloo 2', system-ui, sans-serif`
  }
  const line2Y = line1Y + fs1 * 1.35
  ctx.lineWidth = Math.max(2, fs2 * 0.09)
  ctx.strokeStyle = cssVar('--dark2', '#7a0008')
  ctx.strokeText(line2, textCx, line2Y)
  ctx.fillStyle = cssVar('--yellow', '#ffb800')
  ctx.fillText(line2, textCx, line2Y)
  ctx.shadowColor = 'transparent'

  drawBrandWatermark(ctx, W, H)

  return exportarFoto(c)
}

/**
 * Placa inferior con el nombre del personaje que salió en la ruleta (ej
 * "Chilli"). El cintillo superior lleva la TEMÁTICA (ej "BLUEY"); esta placa
 * lleva el personaje concreto que acompaña al invitado en su foto.
 */
function drawCharacterNamePlate(ctx, name, cx, centerY, W, maxTextWidthRatio = 0.6) {
  const label = String(name).trim()
  if (!label) return

  let fs = Math.round(W * 0.042)
  ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif`
  while (ctx.measureText(label).width > W * maxTextWidthRatio && fs > 14) {
    fs -= 2
    ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif`
  }

  const padX = W * 0.05
  const plateW = Math.min(W * (maxTextWidthRatio + 0.18), ctx.measureText(label).width + padX * 2)
  const plateH = fs * 1.9
  const left = cx - plateW / 2
  const top = centerY - plateH / 2
  const radius = plateH / 2

  ctx.save()
  ctx.shadowColor = 'rgba(0,0,0,0.35)'
  ctx.shadowBlur = W * 0.012
  ctx.shadowOffsetY = W * 0.004
  ctx.beginPath()
  // Pill: dos semicírculos y el cuerpo recto (compatible sin roundRect).
  ctx.moveTo(left + radius, top)
  ctx.lineTo(left + plateW - radius, top)
  ctx.arc(left + plateW - radius, top + radius, radius, -Math.PI / 2, Math.PI / 2)
  ctx.lineTo(left + radius, top + plateH)
  ctx.arc(left + radius, top + radius, radius, Math.PI / 2, -Math.PI / 2)
  ctx.closePath()
  const grad = ctx.createLinearGradient(left, top, left, top + plateH)
  grad.addColorStop(0, cssVar('--pink', '#e8000d'))
  grad.addColorStop(1, cssVar('--dark1', '#b30009'))
  ctx.fillStyle = grad
  ctx.fill()
  ctx.lineWidth = Math.max(2, W * 0.0035)
  ctx.strokeStyle = cssVar('--yellow', '#ffb800')
  ctx.stroke()
  ctx.restore()

  ctx.save()
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillStyle = '#fff'
  ctx.shadowColor = 'rgba(0,0,0,0.4)'
  ctx.shadowBlur = 6
  ctx.shadowOffsetY = 2
  ctx.fillText(label, cx, centerY + fs * 0.04)
  ctx.restore()
}

/**
 * Cintillo/placa con el nombre de la temática (ej "CARS"), centrado sobre
 * el borde superior del marco dorado — como una placa de trofeo, no compite
 * con el arco de globos ni el texto de agradecimiento debajo de la foto.
 */
function drawThemeRibbon(ctx, cx, frameTop, frameSide, W) {
  const ribbonW = frameSide * 0.74
  const ribbonH = frameSide * 0.135
  const left = cx - ribbonW / 2
  const top = frameTop - ribbonH / 2
  const notch = ribbonH * 0.4

  ctx.save()
  ctx.shadowColor = 'rgba(0,0,0,0.35)'
  ctx.shadowBlur = W * 0.012
  ctx.shadowOffsetY = W * 0.004

  // Cinta: rectángulo con muescas triangulares en los extremos.
  ctx.beginPath()
  ctx.moveTo(left, top)
  ctx.lineTo(left + ribbonW, top)
  ctx.lineTo(left + ribbonW - notch, top + ribbonH / 2)
  ctx.lineTo(left + ribbonW, top + ribbonH)
  ctx.lineTo(left, top + ribbonH)
  ctx.lineTo(left + notch, top + ribbonH / 2)
  ctx.closePath()
  const grad = ctx.createLinearGradient(left, top, left, top + ribbonH)
  grad.addColorStop(0, cssVar('--pink', '#e8000d'))
  grad.addColorStop(1, cssVar('--dark1', '#b30009'))
  ctx.fillStyle = grad
  ctx.fill()
  ctx.lineWidth = Math.max(2, W * 0.003)
  ctx.strokeStyle = cssVar('--yellow', '#ffb800')
  ctx.stroke()
  ctx.restore()

  ctx.save()
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  let fs = Math.round(ribbonH * 0.62)
  ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif`
  while (ctx.measureText(THEME_LABEL).width > ribbonW * 0.82 && fs > 10) {
    fs -= 2
    ctx.font = `800 ${fs}px 'Baloo 2', system-ui, sans-serif`
  }
  ctx.fillStyle = cssVar('--yellow', '#ffb800')
  ctx.fillText(THEME_LABEL, cx, top + ribbonH / 2 + fs * 0.04)
  ctx.restore()
}

function drawBrandWatermark(ctx, W, H) {
  const logo = getBrandLogo()
  if (!logo) return

  // Isotipo CumpleClick oficial como marca de agua: sin tarjeta ni recreaciones.
  const markW = W * 0.085
  const markH = markW * (logo.naturalHeight / logo.naturalWidth)
  const x = W * 0.03
  const y = H - markH - H * 0.025

  ctx.save()
  ctx.globalAlpha = 0.42
  ctx.drawImage(logo, x, y, markW, markH)
  ctx.restore()
}

// dev: permite verificar el compositing sin webcam desde la consola
if (import.meta.env.DEV && typeof window !== 'undefined') {
  window.__composeImage = composeImage
}

/* ============================================================
   REVELACIÓN — suspenso opcional entre la captura y el resultado
   ("Cargando tu foto..."). Solo aparece si el tema publicó el video;
   ninguna temática sin él ve una pantalla nueva.
   ============================================================ */
function Revelacion({ invitado, onDone }) {
  const doneRef = useRef(null)
  const vRef = useRef(null)
  const [needsTap, setNeedsTap] = useState(false)

  const finish = useCallback(() => {
    if (doneRef.current) return
    doneRef.current = true
    onDone()
  }, [onDone])

  // Red de seguridad si el video no carga: no deja al invitado varado
  // mirando una pantalla que nunca avanza.
  useEffect(() => {
    const t = setTimeout(finish, REDUCE_MOTION ? 500 : 6000)
    return () => clearTimeout(t)
  }, [finish])

  // Igual que VideoPersonaje/PhotoSessionVideo: sin gesto reciente, Chrome
  // rechaza el autoplay con sonido (play() rejected, no dispara onError) y el
  // video queda congelado en silencio. Se ofrece un botón para reintentar con
  // un toque directo; el watchdog de arriba igual avanza aunque no se toque.
  const startPlayback = useCallback(() => {
    const v = vRef.current
    if (!v) return
    const promise = v.play()
    if (promise && typeof promise.catch === 'function') {
      promise.then(() => setNeedsTap(false)).catch(() => setNeedsTap(true))
    }
  }, [])

  useEffect(() => {
    if (REDUCE_MOTION || !REVELACION_VIDEO) return undefined
    startPlayback()
    return undefined
  }, [startPlayback])

  if (REDUCE_MOTION || !REVELACION_VIDEO) {
    finish()
    return null
  }

  return (
    <section className="screen revelacion">
      <video
        ref={vRef}
        className="revelacion-video"
        src={REVELACION_VIDEO}
        autoPlay
        muted={false}
        playsInline
        onEnded={finish}
        onError={finish}
      />
      {/* El nombre va en HTML, nunca horneado en el video: así sirve para
          cualquier invitado sin regenerar nada. */}
      <div className="revelacion-overlay">
        <p className="revelacion-texto">Cargando tu foto{invitado ? `, ${invitado}` : ''}...</p>
      </div>
      {needsTap && (
        <button className="photo-session-play" onClick={startPlayback}>
          🔊 Toca para escuchar
        </button>
      )}
    </section>
  )
}

function Preview({ photo, bgRef, invitado, personaje, onRetry, onSave }) {
  const [composed, setComposed] = useState(null)
  const confRef = useRef(null)

  useEffect(() => {
    if (!photo) return
    let cancelled = false
    let detachLoad = null
    const charName = personaje && personaje.name
    const p = new Image()
    p.onload = async () => {
      if (cancelled) return
      await Promise.all([ensureCanvasFonts(), preloadBrandLogo()])
      if (cancelled) return
      const draw = () => {
        if (cancelled) return
        setComposed(composeImage(bgRef.current, p, invitado, getCharPng(charName), charName))
      }
      draw()
      // el PNG del personaje puede seguir cargando (precargado desde el spinner):
      // si aún no está listo, recompone en cuanto termine, sin bloquear la vista inicial.
      const entry = charName && charPngCache[charName]
      if (entry && !entry.ready && !entry.failed) {
        const onLoad = () => !cancelled && draw()
        entry.img.addEventListener('load', onLoad, { once: true })
        detachLoad = () => entry.img.removeEventListener('load', onLoad)
      }
    }
    p.src = photo
    return () => {
      cancelled = true
      if (detachLoad) detachLoad()
    }
  }, [photo, bgRef, invitado, personaje])

  // Igual que en las vistas adultas (revisión B2, CX-24): una descarga, un paso al QR y, mientras
  // guarda, «Otra foto» bloqueado; si la vista se va antes, el paso al QR se cancela.
  const { guardando, guardar, libre } = useGuardarUnaVez()
  const save = () => {
    if (!composed) return
    guardar(() => {
      guardarEnLaTablet(composed, `foto-${invitado || 'invitado'}`)
      playSound(CONFIG.audio.confetti)
      burstConfetti(confRef.current, { duration: 2600, count: 180 })
    }, () => onSave(composed))
  }

  return (
    <section className="screen preview">
      {composed ? (
        <img className="preview-img" src={composed} alt="Tu foto en la fiesta" />
      ) : (
        <div className="loading">Preparando tu foto…</div>
      )}
      <div className="preview-bar">
        <button className="cta ghost" onClick={libre(onRetry)} disabled={guardando}>
          🔄 Otra foto
        </button>
        <button className="cta" onClick={save} disabled={!composed || guardando}>
          💾 Guardar
        </button>
      </div>
      <canvas ref={confRef} className="confetti-canvas" />
    </section>
  )
}

/* ============================================================
   Cumpleaños de adulto — elegir la frase y componer la foto «Se busca»
   ============================================================ */
function FraseAdulto({
  onElegir,
  onCancel,
  titulo = 'Elige tu frase',
  sub = 'Va impresa bajo tu foto. Es broma: nadie queda fichado.',
  opciones = CABINA_ADULTO.frases,
  sinTexto = 'Sin frase, solo la foto',
}) {
  return (
    <section className="screen frase-adulto">
      <h2 className="frase-adulto__titulo">{titulo}</h2>
      <p className="frase-adulto__sub">{sub}</p>
      <div className="frase-adulto__lista">
        {opciones.map((frase) => (
          <button key={frase} type="button" className="frase-adulto__opcion" onClick={() => onElegir(frase)}>
            {frase}
          </button>
        ))}
        <button type="button" className="frase-adulto__opcion frase-adulto__opcion--sola" onClick={() => onElegir('')}>
          {sinTexto}
        </button>
      </div>
      <button type="button" className="cta ghost" onClick={onCancel}>🏠 Volver al inicio</button>
    </section>
  )
}

const FUENTE_CARTEL = "'Anton', 'Baloo 2', Impact, sans-serif"

// Anton solo la usa la cabina adulta: se pide aquí y no al abrir el kiosco, así una fiesta
// infantil no baja una fuente que no va a dibujar.
function cargarFuenteCartel() {
  if (typeof document === 'undefined' || !document.fonts) return Promise.resolve(false)
  return document.fonts.load("400 60px 'Anton'").then(() => document.fonts.check("400 60px 'Anton'")).catch(() => false)
}

function composeCabinaAdulto(bgImg, photoImg, frase, score) {
  // Mismo criterio que la foto grupal: el CDN le entrega a Android una copia de 800 px, así
  // que el lienzo se fija en 1080 de ancho y todo se mide en proporción.
  const W = Math.max(1080, bgImg?.naturalWidth || 1080)
  const H = bgImg?.naturalWidth ? Math.round((W * bgImg.naturalHeight) / bgImg.naturalWidth) : Math.round((W * 16) / 9)
  const canvas = document.createElement('canvas')
  canvas.width = W
  canvas.height = H
  const ctx = canvas.getContext('2d')
  if (bgImg) ctx.drawImage(bgImg, 0, 0, W, H)
  else { ctx.fillStyle = '#F90B78'; ctx.fillRect(0, 0, W, H) }

  // La foto, entera y sin retoque, en el cuadrado interior del marco dorado.
  const g = getSquarePhotoGeometry(CONFIG.frameBox, W, H)
  const lado = Math.min(photoImg.width, photoImg.height)
  ctx.drawImage(photoImg, (photoImg.width - lado) / 2, (photoImg.height - lado) / 2, lado, lado,
    g.photoLeft, g.photoTop, g.photoSide, g.photoSide)
  ctx.lineWidth = Math.max(3, W * 0.005)
  ctx.strokeStyle = '#191218'
  ctx.strokeRect(g.photoLeft, g.photoTop, g.photoSide, g.photoSide)

  const caja = (c) => c && { x: c.x * W, y: c.y * H, w: c.w * W, h: c.h * H }
  const ajustar = (texto, maxPx, anchoMax) => {
    let px = maxPx
    ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
    while (ctx.measureText(texto).width > anchoMax && px > 18) {
      px -= 2
      ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
    }
    return px
  }
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'

  // Cinta dorada: el nombre de la celebrada (la edad va en el lema, debajo).
  const cinta = caja(CABINA_ADULTO?.cinta)
  const textoDeCinta = textoCinta({ nombre: nombreEvento() })
  if (cinta && textoDeCinta) {
    ajustar(textoDeCinta, Math.round(cinta.h * 0.72), cinta.w * 0.9)
    ctx.fillStyle = '#191218'
    ctx.fillText(textoDeCinta, cinta.x + cinta.w / 2, cinta.y + cinta.h * 0.54, cinta.w * 0.9)
  }

  // Panel crema: la frase elegida (o el recuerdo si no eligió), el lema y el puntaje.
  const panel = caja(CABINA_ADULTO?.panel)
  if (panel) {
    // Frase vacía = el invitado eligió «Sin frase»: el panel lleva solo el lema (revisión B, CX-09).
    const principal = frase
    const anchoUtil = panel.w * 0.88
    // Primero un renglón, achicando hasta un mínimo legible; si no cabe, dos renglones.
    // Con la letra máxima en dos renglones la frase tocaba el borde de arriba del panel.
    const medir = (s) => ctx.measureText(s).width
    const texto = principal.toLocaleUpperCase('es-CL')
    let px = 0
    let lineas = null
    for (const [desde, hasta, renglones] of [[0.27, 0.19, 1], [0.21, 0.1, 2]]) {
      for (px = Math.round(panel.h * desde); px >= Math.round(panel.h * hasta); px -= 2) {
        ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
        lineas = partirEnLineas(texto, anchoUtil, medir, renglones)
        if (lineas) break
      }
      if (lineas) break
    }
    lineas = principal ? (lineas || [texto]) : []
    const altoLinea = px * 1.08
    const centroFrase = panel.y + panel.h * 0.37
    ctx.lineJoin = 'round'
    lineas.forEach((linea, i) => {
      const y = centroFrase + (i - (lineas.length - 1) / 2) * altoLinea
      ctx.lineWidth = Math.max(4, px * 0.09)
      ctx.strokeStyle = '#191218'
      // maxWidth: una palabra sin espacios más ancha que el panel se comprime en vez de salirse (CX-16).
      ctx.strokeText(linea, panel.x + panel.w / 2, y, anchoUtil)
      ctx.fillStyle = '#F90B78'
      ctx.fillText(linea, panel.x + panel.w / 2, y, anchoUtil)
    })
    // Anton no trae « »: el lema va como grito de cartel, igual que en la bienvenida.
    const lema = `¡${CABINA_ADULTO.lema.toLocaleUpperCase('es-CL')}!`
    ajustar(lema, Math.round(panel.h * 0.13), anchoUtil)
    ctx.fillStyle = '#191218'
    const yLema = !principal ? (score > 0 ? 0.42 : 0.5) : (score > 0 ? 0.74 : 0.8)
    ctx.fillText(lema, panel.x + panel.w / 2, panel.y + panel.h * yLema, anchoUtil)
    if (score > 0) {
      ctx.font = `800 ${Math.round(panel.h * 0.085)}px 'Baloo 2', system-ui, sans-serif`
      ctx.fillStyle = '#7A0039'
      ctx.fillText(`${CABINA_ADULTO.juego.label.replace(/^¡|!$/g, '')}: ${score} ${score === 1 ? 'punto' : 'puntos'}`, panel.x + panel.w / 2, panel.y + panel.h * (principal ? 0.9 : 0.68), anchoUtil)
    }
  }
  drawBrandWatermark(ctx, W, H)
  return exportarFoto(canvas)
}

/**
 * Portada de revista para una pareja. La foto entra en modo «cubrir» en el hueco 4:5 (sin
 * franjas, recortando más del techo que de los pies, como la foto grupal); arriba el nombre de
 * la revista, encima de la foto solo un sello chico en la esquina con la edad (las caras van al
 * centro) y abajo el titular. Ningún texto va delante de una cara.
 */
function composeRevista(fondoImg, fotoImg, titular) {
  const R = CABINA_ADULTO.revista
  const W = Math.max(1080, fondoImg?.naturalWidth || 1080)
  const H = fondoImg?.naturalWidth ? Math.round((W * fondoImg.naturalHeight) / fondoImg.naturalWidth) : Math.round((W * 16) / 9)
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const ctx = c.getContext('2d')
  if (fondoImg) ctx.drawImage(fondoImg, 0, 0, W, H)
  else { ctx.fillStyle = '#F90B78'; ctx.fillRect(0, 0, W, H) }
  const caja = (b) => ({ x: b.x * W, y: b.y * H, w: b.w * W, h: b.h * H })
  const hueco = caja(R.foto)
  const k = Math.max(hueco.w / fotoImg.naturalWidth, hueco.h / fotoImg.naturalHeight)
  const anchoUtil = hueco.w / k
  const altoUtil = hueco.h / k
  ctx.drawImage(fotoImg, (fotoImg.naturalWidth - anchoUtil) / 2, (fotoImg.naturalHeight - altoUtil) * 0.3, anchoUtil, altoUtil,
    hueco.x, hueco.y, hueco.w, hueco.h)

  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.lineJoin = 'round'
  const cartel = (texto, px, x, y, anchoMax, relleno, borde) => {
    ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
    while (ctx.measureText(texto).width > anchoMax && px > 16) {
      px -= 2
      ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
    }
    if (borde) {
      ctx.lineWidth = Math.max(4, px * 0.09)
      ctx.strokeStyle = borde
      ctx.strokeText(texto, x, y, anchoMax)
    }
    ctx.fillStyle = relleno
    ctx.fillText(texto, x, y, anchoMax)
    return px
  }

  // Cabecera: nombre de la revista y la edición.
  const altoCabecera = hueco.y
  if (R.edicion) {
    ctx.font = `800 ${Math.round(W * 0.026)}px 'Baloo 2', system-ui, sans-serif`
    ctx.fillStyle = '#FFF0D4'
    ctx.fillText(R.edicion.toLocaleUpperCase('es-CL'), W / 2, altoCabecera * 0.1)
  }
  ctx.save()
  ctx.shadowColor = '#191218'
  ctx.shadowOffsetX = W * 0.008
  ctx.shadowOffsetY = W * 0.008
  cartel(R.titulo.toLocaleUpperCase('es-CL'), Math.round(altoCabecera * 0.64), W / 2, altoCabecera * 0.6, W * 0.86, '#FFF0D4', '#191218')
  ctx.restore()

  // Sello con la edad de la celebrada, en la esquina de arriba a la derecha de la foto.
  if (Number.isInteger(CONFIG.edad)) {
    const r = W * 0.085
    const cx = hueco.x + hueco.w - r * 0.75
    const cy = hueco.y + r * 0.75
    ctx.beginPath()
    for (let i = 0; i < 24; i++) {
      const a = (Math.PI * 2 * i) / 24 - Math.PI / 2
      const rr = i % 2 ? r * 0.8 : r
      ctx.lineTo(cx + rr * Math.cos(a), cy + rr * Math.sin(a))
    }
    ctx.closePath()
    ctx.fillStyle = '#D8AA43'
    ctx.fill()
    ctx.lineWidth = Math.max(3, W * 0.004)
    ctx.strokeStyle = '#191218'
    ctx.stroke()
    cartel(String(CONFIG.edad), Math.round(r * 0.9), cx, cy + r * 0.03, r * 1.3, '#191218', null)
  }

  // Panel: «EXCLUSIVA», el titular y de quién es la fiesta.
  const panel = caja(R.panel)
  const anchoTexto = panel.w * 0.88
  // Titular vacío = «Solo la portada, sin titular»: sin EXCLUSIVA ni titular (revisión B, CX-09).
  const texto = (titular || '').toLocaleUpperCase('es-CL')
  if (texto) {
    ctx.font = `800 ${Math.round(panel.h * 0.13)}px 'Baloo 2', system-ui, sans-serif`
    ctx.fillStyle = '#F90B78'
    ctx.fillText('★ EXCLUSIVA ★', panel.x + panel.w / 2, panel.y + panel.h * 0.16)
  }
  const medir = (s) => ctx.measureText(s).width
  let px = 0
  let lineas = null
  for (const [desde, hasta, renglones] of [[0.3, 0.2, 1], [0.24, 0.12, 2]]) {
    for (px = Math.round(panel.h * desde); px >= Math.round(panel.h * hasta); px -= 2) {
      ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
      lineas = partirEnLineas(texto, anchoTexto, medir, renglones)
      if (lineas) break
    }
    if (lineas) break
  }
  lineas = texto ? (lineas || [texto]) : []
  lineas.forEach((linea, i) => {
    const y = panel.y + panel.h * 0.52 + (i - (lineas.length - 1) / 2) * px * 1.06
    ctx.font = `400 ${px}px ${FUENTE_CARTEL}`
    ctx.lineWidth = Math.max(3, px * 0.08)
    ctx.strokeStyle = '#191218'
    ctx.strokeText(linea, panel.x + panel.w / 2, y, anchoTexto)
    ctx.fillStyle = '#F90B78'
    ctx.fillText(linea, panel.x + panel.w / 2, y, anchoTexto)
  })
  const quien = nombreEvento()
  if (quien) {
    ctx.font = `700 ${Math.round(panel.h * 0.1)}px 'Baloo 2', system-ui, sans-serif`
    ctx.fillStyle = '#191218'
    ctx.fillText(`En la fiesta de ${quien} · ${CABINA_ADULTO.lema}`, panel.x + panel.w / 2, panel.y + panel.h * (texto ? 0.87 : 0.5), anchoTexto)
  }
  drawBrandWatermark(ctx, W, H)
  return exportarFoto(c)
}

/**
 * Barra de navegación del cumpleaños de adulto: arriba a la izquierda, «← Volver» (si hay un paso
 * anterior) y «🏠 Inicio». La bienvenida tiene ahí la pantalla completa, pero en ella no se dibuja.
 * `bloqueada`: la vista previa está guardando y no se puede salir a medias (CX-24).
 */
function NavAdulto({ onInicio, volver = null, onVolver = null, bloqueada = false }) {
  return (
    <nav className="nav-adulto" aria-label="Navegación del kiosco">
      {volver && onVolver && (
        <button type="button" className="nav-adulto__btn" onClick={onVolver} disabled={bloqueada}
          aria-label={volver.aria} title={volver.aria}>
          <span aria-hidden="true">←</span> Volver
        </button>
      )}
      <button type="button" className="nav-adulto__btn" onClick={onInicio} disabled={bloqueada}
        aria-label="Volver al inicio" title="Volver al inicio">
        <span aria-hidden="true">🏠</span> Inicio
      </button>
    </nav>
  )
}

// Guardar una sola vez y cancelar el paso al QR si la vista se va antes (revisión B2, CX-24).
// Lo usan las vistas previas adultas y, desde el tercer ciclo, la infantil.
// Mientras guarda, la vista no ofrece otra foto ni otro texto: la foto ya bajó y lo que
// sigue es el QR. `libre(fn)` envuelve esos botones con la misma guarda.
function useGuardarUnaVez() {
  const ref = useRef(null)
  if (!ref.current) ref.current = crearGuardadoUnaVez()
  const [guardando, setGuardando] = useState(false)
  useEffect(() => {
    const g = ref.current
    g.armar()
    return () => g.soltar()
  }, [])
  const guardar = useCallback((ahora, despues) => {
    if (ref.current.guardar(ahora, despues, REDUCE_MOTION ? 300 : 1600)) setGuardando(true)
  }, [])
  const libre = useCallback((fn) => () => { if (!ref.current.usado) fn() }, [])
  return { guardando, guardar, libre }
}

function PreviewRevista({ photo, titular, onRetry, onOtroTitular, onInicio, onSave }) {
  const [composed, setComposed] = useState(null)
  const confRef = useRef(null)

  useEffect(() => {
    let vivo = true
    const cargar = (src) => new Promise((ok) => {
      const i = new Image()
      i.onload = () => ok(i)
      i.onerror = () => ok(null)
      i.src = src
    })
    Promise.all([cargar(CABINA_ADULTO.revista.fondo), cargar(photo), ensureCanvasFonts(), cargarFuenteCartel(), preloadBrandLogo()])
      .then(([fondo, img]) => {
        if (!vivo) return
        try {
          setComposed(img ? composeRevista(fondo, img, titular) : photo)
        } catch (e) {
          // Si componer falla, la foto sigue siendo la foto: se muestra sin portada y se guarda.
          console.error('no se pudo componer la portada', e)
          setComposed(photo)
        }
      })
    return () => { vivo = false }
  }, [photo, titular])

  // Un solo guardado aunque se toque dos veces (revisión B, CX-11): una descarga y un onSave.
  const { guardando, guardar, libre } = useGuardarUnaVez()
  const save = () => {
    if (!composed) return
    guardar(() => {
      guardarEnLaTablet(composed, `portada-${nombreEvento() || 'fiesta'}`)
      playSound(CONFIG.audio.confetti)
      burstConfetti(confRef.current, { duration: 2600, count: 180 })
    }, () => onSave(composed))
  }

  return (
    <section className="screen preview">
      {onInicio && <NavAdulto onInicio={libre(onInicio)} bloqueada={guardando} />}
      {composed ? (
        <img className="preview-img" src={composed} alt="Su portada de revista" />
      ) : (
        <div className="loading">Imprimiendo la portada…</div>
      )}
      <div className="preview-bar">
        <button className="cta ghost" onClick={libre(onRetry)} disabled={guardando}>🔄 Otra foto</button>
        <button className="cta ghost" onClick={libre(onOtroTitular)} disabled={guardando}>✏️ Otro titular</button>
        <button className="cta" onClick={save} disabled={!composed || guardando}>💾 Guardar</button>
      </div>
      <canvas ref={confRef} className="confetti-canvas" />
    </section>
  )
}

function PreviewAdulto({ photo, bgRef, frase, score, onRetry, onOtraFrase, onInicio, onSave }) {
  const [composed, setComposed] = useState(null)
  const confRef = useRef(null)

  useEffect(() => {
    if (!photo) return undefined
    let cancelled = false
    const p = new Image()
    p.onload = async () => {
      if (cancelled) return
      await Promise.all([ensureCanvasFonts(), cargarFuenteCartel(), preloadBrandLogo()])
      if (!cancelled) setComposed(composeCabinaAdulto(bgRef.current, p, frase, score))
    }
    p.src = photo
    return () => { cancelled = true }
  }, [photo, bgRef, frase, score])

  const { guardando, guardar, libre } = useGuardarUnaVez()
  const save = () => {
    if (!composed) return
    guardar(() => {
      guardarEnLaTablet(composed, `foto-${nombreEvento() || 'fiesta'}`)
      playSound(CONFIG.audio.confetti)
      burstConfetti(confRef.current, { duration: 2600, count: 180 })
    }, () => onSave(composed))
  }

  return (
    <section className="screen preview">
      {onInicio && <NavAdulto onInicio={libre(onInicio)} bloqueada={guardando} />}
      {composed ? (
        <img className="preview-img" src={composed} alt="Tu ficha de la fiesta" />
      ) : (
        <div className="loading">Preparando tu ficha…</div>
      )}
      <div className="preview-bar">
        <button className="cta ghost" onClick={libre(onRetry)} disabled={guardando}>🔄 Otra foto</button>
        <button className="cta ghost" onClick={libre(onOtraFrase)} disabled={guardando}>✏️ Otra frase</button>
        <button className="cta" onClick={save} disabled={!composed || guardando}>💾 Guardar</button>
      </div>
      <canvas ref={confRef} className="confetti-canvas" />
    </section>
  )
}

/* ============================================================
   QR Screen — genera QR code para descargar la foto en el celular
   ============================================================ */
async function uploadPhoto(imageDataUrl, invitado) {
  const res = await fetch(CONFIG.uploadEndpoint, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ image: imageDataUrl, name: invitado || 'foto', party: PARTY_SLUG }),
  })
  const data = await res.json().catch(() => null)
  if (!res.ok) {
    const error = new Error((data && data.error) || 'upload_failed')
    error.status = res.status
    throw error
  }
  if (!data || !data.url) throw new Error('no_url')
  return data.url
}

function uploadErrorMessage(error) {
  const code = error && error.message
  if (code === 'party_quota_exceeded' || code === 'quota_exceeded') {
    return 'La galería de esta fiesta alcanzó su límite. Tu foto sigue guardada en la tablet.'
  }
  if (code === 'rate_limited') {
    return 'Se subieron muchas fotos seguidas. Espera un momento y vuelve a intentarlo.'
  }
  if (code === 'inactive' || code === 'party_inactive') {
    return 'La galería de esta fiesta ya no está activa. Tu foto sigue guardada en la tablet.'
  }
  if (code === 'image_too_large' || code === 'too_big' || code === 'bad_image'
      || code === 'bad_base64' || code === 'png_required' || code === 'invalid_png'
      || code === 'invalid_dimensions') {
    return 'La foto no pudo validarse para la galería. Puedes conservar la descarga de la tablet.'
  }
  return 'No pudimos subir la foto. Revisa la conexión y vuelve a intentarlo; la descarga local no se perdió.'
}

function QRScreen({ imageDataUrl, invitado, archivarComo = null, isBabyShower = false, onDiploma, onDone }) {
  const [qrUrl, setQrUrl] = useState(null)
  const [mode, setMode] = useState('loading') // loading | ready | error
  const [errorText, setErrorText] = useState('')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    if (!imageDataUrl) return
    let alive = true
    setMode('loading')
    setQrUrl(null)
    setErrorText('')

    const makeQR = (text, ecl = 'M') =>
      QRCode.toDataURL(text, {
        width: 320,
        margin: 2,
        errorCorrectionLevel: ecl,
        color: { dark: '#3a1f2b', light: '#ffffff' },
      })

    // Solo se muestra QR si el backend confirmó una URL pública real.
    // `archivarComo` existe para la foto grupal: no tiene dueno y con `invitado` quedaria
    // archivada a nombre del ultimo nino que jugo.
    uploadPhoto(imageDataUrl, archivarComo || invitado)
      .then((publicUrl) => makeQR(publicUrl, 'M'))
      .then((q) => {
        if (!alive) return
        setQrUrl(q)
        setMode('ready')
      })
      .catch((error) => {
        if (!alive) return
        setErrorText(uploadErrorMessage(error))
        setMode('error')
      })

    return () => {
      alive = false
    }
  }, [imageDataUrl, invitado, attempt])

  return (
    <section
      className="screen qr-screen"
      style={{ backgroundImage: `url(${CONFIG.images.fondo})` }}
    >
      <div className="qr-veil" />
      <div className="qr-content">
        <CumpleClickBrand />
        <h1 className="qr-brand">{isBabyShower
          ? (nombreEvento() || 'Baby shower')
          : (nombreEvento() ? `Fiesta de ${nombreEvento()}` : 'La fiesta')}</h1>
        <h2 className="qr-title">{isBabyShower ? '¡Tu predicción está lista!' : '¡Tu foto está lista! 📸'}</h2>
        <p className="qr-sub">
          {mode === 'error'
            ? 'La descarga local está segura'
            : 'Escanéalo con tu celular para descargarla'}
        </p>
        <div className="qr-card">
          {qrUrl ? (
            <img className="qr-img" src={qrUrl} alt="Código QR de tu foto" />
          ) : mode === 'error' ? (
            <div className="qr-placeholder qr-placeholder--error" role="alert">
              <strong>No se generó un QR falso</strong>
              <span>{errorText}</span>
              <button className="qr-retry" onClick={() => setAttempt((value) => value + 1)}>
                Reintentar subida
              </button>
            </div>
          ) : (
            <div className="qr-placeholder">Generando QR…</div>
          )}
        </div>
        <div className="qr-actions">
          {onDiploma && (
            <button className="cta" onClick={onDiploma}>
              {isBabyShower ? 'Ver mi recuerdito' : '🎓 Ver diploma'}
            </button>
          )}
          <button className="cta ghost" onClick={onDone}>
            ✨ Siguiente invitado
          </button>
        </div>
      </div>
    </section>
  )
}

/* ============================================================
   6-B) DIPLOMA — segunda descarga tras la foto: diploma vertical
   premium, personalizado con el título de la temática (DIPLOMA).
   ============================================================ */
function cssVar(name, fallback) {
  try {
    const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim()
    return v || fallback
  } catch {
    return fallback
  }
}

function formatFecha(iso) {
  if (!iso) return ''
  try {
    const d = new Date(iso + 'T00:00:00')
    if (isNaN(d.getTime())) return iso
    return d.toLocaleDateString('es-CL', { day: 'numeric', month: 'long', year: 'numeric' })
  } catch {
    return iso
  }
}

function roundRectPath(ctx, x, y, w, h, r) {
  ctx.beginPath()
  ctx.moveTo(x + r, y)
  ctx.arcTo(x + w, y, x + w, y + h, r)
  ctx.arcTo(x + w, y + h, x, y + h, r)
  ctx.arcTo(x, y + h, x, y, r)
  ctx.arcTo(x, y, x + w, y, r)
  ctx.closePath()
}

// Cubre un área sin deformar la ilustración vertical del personaje.
function drawImageCover(ctx, image, x, y, width, height) {
  const imageWidth = image.naturalWidth || image.width
  const imageHeight = image.naturalHeight || image.height
  if (!imageWidth || !imageHeight) return false
  const scale = Math.max(width / imageWidth, height / imageHeight)
  const drawnWidth = imageWidth * scale
  const drawnHeight = imageHeight * scale
  ctx.drawImage(image, x + (width - drawnWidth) / 2, y + (height - drawnHeight) / 2, drawnWidth, drawnHeight)
  return true
}

// Sello circular con estrella de 5 puntas — usado arriba y abajo del diploma.
function drawStarSeal(ctx, cx, cy, r, colorA, colorB) {
  ctx.save()
  const g = ctx.createRadialGradient(cx, cy, r * 0.1, cx, cy, r)
  g.addColorStop(0, colorB)
  g.addColorStop(1, colorA)
  ctx.shadowColor = 'rgba(0,0,0,0.25)'
  ctx.shadowBlur = r * 0.25
  ctx.shadowOffsetY = r * 0.08
  ctx.beginPath()
  ctx.arc(cx, cy, r, 0, Math.PI * 2)
  ctx.fillStyle = g
  ctx.fill()
  ctx.shadowColor = 'transparent'
  ctx.lineWidth = Math.max(1, r * 0.06)
  ctx.strokeStyle = 'rgba(255,255,255,0.85)'
  ctx.stroke()

  const spikes = 5
  const outerR = r * 0.6
  const innerR = outerR * 0.48
  let rot = -Math.PI / 2
  const step = Math.PI / spikes
  ctx.beginPath()
  ctx.moveTo(cx + Math.cos(rot) * outerR, cy + Math.sin(rot) * outerR)
  for (let i = 0; i < spikes; i++) {
    rot += step
    ctx.lineTo(cx + Math.cos(rot) * innerR, cy + Math.sin(rot) * innerR)
    rot += step
    ctx.lineTo(cx + Math.cos(rot) * outerR, cy + Math.sin(rot) * outerR)
  }
  ctx.closePath()
  ctx.fillStyle = 'rgba(255,255,255,0.92)'
  ctx.fill()
  ctx.restore()
}

// Genera el diploma vertical (9:16) en canvas, con la paleta de la temática
// activa (leída de las CSS vars ya aplicadas por applyThemeVars).
function composeRecuerdito(invitado = '', prediction = null, score = 0, background = null) {
  const W = 1080
  const H = 1920
  const canvas = document.createElement('canvas')
  canvas.width = W
  canvas.height = H
  const ctx = canvas.getContext('2d')
  const accent = cssVar('--pink', '#8c5de8')
  const accent2 = cssVar('--yellow', '#f0a9c8')
  const ink = cssVar('--dark1', '#302442')

  const gradient = ctx.createLinearGradient(0, 0, W, H)
  gradient.addColorStop(0, cssVar('--bg-light1', '#fff4f8'))
  gradient.addColorStop(1, cssVar('--bg-light2', '#efe9ff'))
  ctx.fillStyle = gradient
  ctx.fillRect(0, 0, W, H)
  if (background?.complete && (background.naturalWidth || background.width)) {
    drawImageCover(ctx, background, 0, 0, W, H)
    ctx.fillStyle = 'rgba(255,250,253,.76)'
    ctx.fillRect(0, 0, W, H)
  }

  const margin = W * 0.065
  ctx.strokeStyle = accent
  ctx.lineWidth = W * 0.012
  roundRectPath(ctx, margin, margin, W - margin * 2, H - margin * 2, W * 0.055)
  ctx.stroke()
  ctx.strokeStyle = 'rgba(255,255,255,.88)'
  ctx.lineWidth = W * 0.005
  roundRectPath(ctx, margin + 20, margin + 20, W - (margin + 20) * 2, H - (margin + 20) * 2, W * 0.045)
  ctx.stroke()

  drawStarSeal(ctx, W / 2, H * 0.13, W * 0.09, accent, accent2)
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.fillStyle = ink
  ctx.font = `800 ${Math.round(W * 0.105)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText('RECUERDITO', W / 2, H * 0.245)
  ctx.fillStyle = accent
  ctx.font = `800 ${Math.round(W * 0.065)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText(invitado || 'Invitado', W / 2, H * 0.33)
  ctx.fillStyle = ink
  ctx.font = `700 ${Math.round(W * 0.041)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText('Cronista del gran día', W / 2, H * 0.385)

  const labels = predictionLabels(prediction || {})
  const rows = [
    ['Se parecerá', labels.parecido],
    ['Pesará', labels.peso],
    ['Llegará', labels.fecha],
  ]
  rows.forEach(([label, value], index) => {
    const y = H * (0.49 + index * 0.105)
    ctx.fillStyle = 'rgba(255,255,255,.88)'
    roundRectPath(ctx, W * 0.14, y - H * 0.039, W * 0.72, H * 0.078, W * 0.035)
    ctx.fill()
    ctx.fillStyle = accent
    ctx.font = `700 ${Math.round(W * 0.029)}px 'Baloo 2', system-ui, sans-serif`
    ctx.fillText(label.toUpperCase(), W / 2, y - H * 0.012)
    ctx.fillStyle = ink
    ctx.font = `800 ${Math.round(W * 0.042)}px 'Baloo 2', system-ui, sans-serif`
    ctx.fillText(value || '—', W / 2, y + H * 0.016)
  })

  ctx.fillStyle = accent
  ctx.font = `800 ${Math.round(W * 0.052)}px 'Baloo 2', system-ui, sans-serif`
  ctx.fillText(`${Number.isFinite(score) ? score : 0} puntos`, W / 2, H * 0.82)
  // El recuerdito es lo que el invitado se lleva y muestra. "Una prediccion
  // para Valentina" describia el papel; lo que corresponde es agradecerle,
  // igual que hace el diploma de las fiestas infantiles.
  // Encoge hasta caber, como ya hace el diploma. "Gracias por venir al baby
  // shower de Valentina" entra justo; con "Maria Jose Fernanda" se salia de la
  // tarjeta, y en el canvas no hay wrap que lo salve.
  ctx.fillStyle = ink
  const cierre = `Gracias por venir ${eventoFraseA()}`
  let fsCierre = Math.round(W * 0.033)
  ctx.font = `600 ${fsCierre}px 'Baloo 2', system-ui, sans-serif`
  while (ctx.measureText(cierre).width > W * 0.8 && fsCierre > 14) {
    fsCierre -= 1
    ctx.font = `600 ${fsCierre}px 'Baloo 2', system-ui, sans-serif`
  }
  ctx.fillText(cierre, W / 2, H * 0.875)
  drawBrandWatermark(ctx, W, H)
  return exportarFoto(canvas)
}

// `selloOrganizador`: logo del organizador de un evento (feria, 031). Solo lo pasa composeFeriaDiploma; en un cumpleaños
// queda en null y el diploma no cambia.
function composeDiploma(invitado = '', winnerImage = null, heroeImagen = null, selloOrganizador = null) {
  const W = 1080
  const H = 1920
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const ctx = c.getContext('2d')

  const bg1 = cssVar('--bg-light1', '#fff3d6')
  const bg2 = cssVar('--bg-light2', '#ffe0cc')
  const accent = cssVar('--pink', '#e8000d')
  const yellow = cssVar('--yellow', '#ffb800')
  const ink = cssVar('--ink', '#2b1a12')
  const dark1 = cssVar('--dark1', '#b30009')

  // Fondo degradado temático, usado como respaldo si falta la imagen del ganador.
  const bgGrad = ctx.createLinearGradient(0, 0, W, H)
  bgGrad.addColorStop(0, bg1)
  bgGrad.addColorStop(1, bg2)
  ctx.fillStyle = bgGrad
  ctx.fillRect(0, 0, W, H)

  // Con Asomate, el protagonista es la foto del niño hecho héroe, y el diploma se arma
  // alrededor de ella. La ilustración del personaje solo entra cuando esa foto no existe,
  // que es el caso del flujo de la ruleta.
  const hayHeroe = heroeImagen && heroeImagen.complete && (heroeImagen.naturalWidth || heroeImagen.width)
  if (hayHeroe) {
    // La escena viene en 9:16, el mismo lienzo del diploma: entra entera, sin recorte y sin
    // deformarse. Sin veladura encima: acá la foto ES el diploma, no su fondo.
    ctx.drawImage(heroeImagen, 0, 0, W, H)
    // Degradados arriba y abajo, no paneles con borde: el texto necesita fondo para leerse,
    // pero un recuadro opaco encima parte la escena en dos. La figura se compuso dentro de
    // la banda 0,29-0,79 justamente para caber entre los dos degradados.
    const velArriba = ctx.createLinearGradient(0, 0, 0, H * 0.32)
    velArriba.addColorStop(0, 'rgba(10,6,22,0.80)')
    velArriba.addColorStop(0.7, 'rgba(10,6,22,0.42)')
    velArriba.addColorStop(1, 'rgba(10,6,22,0)')
    ctx.fillStyle = velArriba
    ctx.fillRect(0, 0, W, H * 0.32)
    const velAbajo = ctx.createLinearGradient(0, H * 0.74, 0, H)
    velAbajo.addColorStop(0, 'rgba(10,6,22,0)')
    velAbajo.addColorStop(0.35, 'rgba(10,6,22,0.52)')
    velAbajo.addColorStop(1, 'rgba(10,6,22,0.86)')
    ctx.fillStyle = velAbajo
    ctx.fillRect(0, H * 0.74, W, H * 0.26)
  }

  // El personaje ganador de la ruleta protagoniza el Diploma. La veladura
  // cálida mantiene el texto legible sin esconder la escena de celebración.
  const hasWinnerBackground = !hayHeroe && winnerImage && winnerImage.complete && (winnerImage.naturalWidth || winnerImage.width)
  if (hasWinnerBackground) {
    ctx.save()
    drawImageCover(ctx, winnerImage, 0, 0, W, H)
    const posterVeil = ctx.createLinearGradient(0, 0, 0, H)
    posterVeil.addColorStop(0, 'rgba(255,250,239,0.68)')
    posterVeil.addColorStop(0.5, 'rgba(255,250,239,0.50)')
    posterVeil.addColorStop(1, 'rgba(255,248,232,0.36)')
    ctx.fillStyle = posterVeil
    ctx.fillRect(0, 0, W, H)
    ctx.restore()
  }

  // Confeti sutil de fondo (paleta de la temática). Con la foto del héroe no va: le queda
  // salpicada encima y ensucia la única imagen que importa.
  const rand = mulberry32(1234567)
  for (let i = 0; !hayHeroe && i < 46; i++) {
    const rx = rand() * W
    const ry = rand() * H
    const rr = 4 + rand() * 7
    ctx.save()
    ctx.globalAlpha = 0.16 + rand() * 0.12
    ctx.translate(rx, ry)
    ctx.rotate(rand() * Math.PI)
    ctx.fillStyle = CONFETTI_COLORS[(rand() * CONFETTI_COLORS.length) | 0]
    ctx.fillRect(-rr / 2, -rr / 2, rr, rr * 0.6)
    ctx.restore()
  }

  // Marca de agua de respaldo: con ganador se usa su ilustración completa.
  if (!hayHeroe && !hasWinnerBackground && GRUPO_IMG && GRUPO_IMG.complete && GRUPO_IMG.naturalWidth) {
    const imgAspect = GRUPO_IMG.naturalWidth / GRUPO_IMG.naturalHeight
    const maxW = W * 0.85
    const maxH = H * 0.65
    let gw, gh
    if (imgAspect > maxW / maxH) { gw = maxW; gh = gw / imgAspect }
    else { gh = maxH; gw = gh * imgAspect }
    ctx.save()
    ctx.globalAlpha = 0.12
    ctx.drawImage(GRUPO_IMG, (W - gw) / 2, (H - gh) / 2, gw, gh)
    ctx.restore()
  }

  const pad = W * 0.055
  if (hayHeroe) {
    // Moldura, no un borde: una banda ancha con degradado y un filete claro por fuera y uno
    // oscuro por dentro. Los dos filetes son lo que hace que se lea como un marco de cuadro
    // y no como una línea dorada dibujada sobre la foto.
    const oro = ctx.createLinearGradient(0, 0, W, H)
    oro.addColorStop(0, '#f7dc85')
    oro.addColorStop(0.34, '#c6922e')
    oro.addColorStop(0.62, '#fbeab4')
    oro.addColorStop(1, '#a97620')
    const m = W * 0.046
    const banda = W * 0.034
    ctx.save()
    ctx.shadowColor = 'rgba(0,0,0,0.55)'
    ctx.shadowBlur = W * 0.022
    ctx.strokeStyle = oro
    ctx.lineWidth = banda
    roundRectPath(ctx, m, m, W - m * 2, H - m * 2, W * 0.045)
    ctx.stroke()
    ctx.shadowColor = 'transparent'
    ctx.lineWidth = W * 0.0045
    const fuera = m - banda / 2
    ctx.strokeStyle = 'rgba(255,247,214,0.92)'
    roundRectPath(ctx, fuera, fuera, W - fuera * 2, H - fuera * 2, W * 0.055)
    ctx.stroke()
    const dentro = m + banda / 2
    ctx.strokeStyle = 'rgba(58,34,4,0.8)'
    roundRectPath(ctx, dentro, dentro, W - dentro * 2, H - dentro * 2, W * 0.035)
    ctx.stroke()
    ctx.restore()
    // Sellos solo en las dos esquinas de arriba: abajo a la izquierda va la marca de agua
    // de CumpleClick y los dos se encimaban.
    const eq = m + W * 0.03
    drawStarSeal(ctx, eq, eq, W * 0.052, accent, yellow)
    // Con logo del organizador, su sello reemplaza a la estrella de la derecha: arriba, fuera del título y de la figura
    // (que vive en la banda 0,29-0,79 del alto).
    if (selloOrganizador) {
      const rs = W * 0.09
      dibujarSelloOrganizador(ctx, selloOrganizador, W - m - rs * 0.55, m + rs * 0.55, rs)
    }
    else drawStarSeal(ctx, W - eq, eq, W * 0.052, accent, yellow)
  } else {
    // Marco decorativo dorado (doble línea)
    ctx.save()
    ctx.strokeStyle = '#c6922e'
    ctx.lineWidth = W * 0.012
    roundRectPath(ctx, pad, pad, W - pad * 2, H - pad * 2, W * 0.05)
    ctx.stroke()
    const pad2 = pad + W * 0.02
    ctx.strokeStyle = '#fbe7ab'
    ctx.lineWidth = W * 0.004
    roundRectPath(ctx, pad2, pad2, W - pad2 * 2, H - pad2 * 2, W * 0.044)
    ctx.stroke()
    ctx.restore()

    // Sello superior
    drawStarSeal(ctx, W / 2, pad + H * 0.075, W * 0.085, accent, yellow)
  }

  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'

  // Diploma infantil: relleno amarillo y contorno rojo de alto contraste,
  // legible tanto en pantalla como al descargar/imprimir el recuerdo.
  const drawDiplomaText = (text, x, y, strokeWidth = W * 0.007) => {
    ctx.save()
    ctx.lineJoin = 'round'
    ctx.miterLimit = 2
    ctx.strokeStyle = accent
    ctx.lineWidth = strokeWidth
    ctx.strokeText(text, x, y)
    ctx.fillStyle = yellow
    ctx.fillText(text, x, y)
    ctx.restore()
  }

  // Con la foto del héroe el texto se va a los dos extremos para no taparla, y baja un poco
  // de tamaño porque tiene menos alto donde repartirse. Sin foto, el reparto es el de
  // siempre: ahí el diploma es texto y puede usar todo el lienzo.
  const Y = hayHeroe
    ? { diploma: 0.094, otorga: 0.154, nombre: 0.214, linea: 0.250, titulo: 0.828, fiesta: 0.884, gracias: 0.936 }
    : { diploma: 0.235, otorga: 0.300, nombre: 0.375, linea: 0.400, titulo: 0.465, fiesta: 0.580, gracias: 0.895 }
  const F = hayHeroe
    ? { diploma: 0.118, otorga: 0.040, nombre: 0.092, titulo: 0.055, fiesta: 0.036, gracias: 0.030 }
    : { diploma: 0.145, otorga: 0.047, nombre: 0.105, titulo: 0.064, fiesta: 0.043, gracias: 0.035 }

  // Título "DIPLOMA"
  ctx.font = `800 ${Math.round(W * F.diploma)}px 'Baloo 2', system-ui, sans-serif`
  ctx.shadowColor = 'rgba(0,0,0,0.18)'
  ctx.shadowBlur = W * 0.01
  ctx.shadowOffsetY = W * 0.006
  drawDiplomaText('DIPLOMA', W / 2, H * Y.diploma, W * 0.009)
  ctx.shadowColor = 'transparent'

  // "Se otorga a"
  ctx.font = `700 ${Math.round(W * F.otorga)}px 'Baloo 2', system-ui, sans-serif`
  drawDiplomaText('Se otorga a', W / 2, H * Y.otorga, W * 0.0045)

  // Nombre del invitado (destacado, shrink-to-fit)
  const nameText = invitado || 'Invitado'
  let fsName = Math.round(W * F.nombre)
  ctx.font = `800 ${fsName}px 'Baloo 2', system-ui, sans-serif`
  while (ctx.measureText(nameText).width > W * 0.82 && fsName > 30) {
    fsName -= 2
    ctx.font = `800 ${fsName}px 'Baloo 2', system-ui, sans-serif`
  }
  drawDiplomaText(nameText, W / 2, H * Y.nombre, W * 0.007)

  // Línea decorativa dorada bajo el nombre
  ctx.strokeStyle = yellow
  ctx.lineWidth = W * 0.006
  ctx.lineCap = 'round'
  ctx.beginPath()
  ctx.moveTo(W * 0.28, H * Y.linea)
  ctx.lineTo(W * 0.72, H * Y.linea)
  ctx.stroke()

  // Título honorífico de la temática (theme.diploma), ej "Piloto Oficial del Equipo"
  const diplomaTitle = DIPLOMA || ''
  if (diplomaTitle) {
    let fsTitle = Math.round(W * F.titulo)
    ctx.font = `800 ${fsTitle}px 'Baloo 2', system-ui, sans-serif`
    while (ctx.measureText(diplomaTitle).width > W * 0.8 && fsTitle > 22) {
      fsTitle -= 2
      ctx.font = `800 ${fsTitle}px 'Baloo 2', system-ui, sans-serif`
    }
    drawDiplomaText(diplomaTitle, W / 2, H * Y.titulo, W * 0.0055)
  }

  // "en la fiesta de {nombre} · {fecha si está}"
  const fecha = formatFecha(CONFIG && CONFIG.fecha)
  const fiestaLine = FERIA ? `en ${FERIA.nombre} · ${FERIA.fecha_texto}` : CONFIG
    ? `en ${eventoFraseEn()}${fecha ? ' · ' + fecha : ''}`
    : ''
  if (fiestaLine) {
    let fsFiesta = Math.round(W * F.fiesta)
    ctx.font = `600 ${fsFiesta}px 'Baloo 2', system-ui, sans-serif`
    while (ctx.measureText(fiestaLine).width > W * 0.84 && fsFiesta > 16) {
      fsFiesta -= 2
      ctx.font = `600 ${fsFiesta}px 'Baloo 2', system-ui, sans-serif`
    }
    drawDiplomaText(fiestaLine, W / 2, H * Y.fiesta, W * 0.004)
  }

  // Sello inferior + agradecimiento final. El sello no va con la foto del héroe: caería
  // justo sobre las piernas del personaje.
  // En un evento con logo, el sello de abajo es el del organizador: entre la línea del evento y el agradecimiento,
  // donde iba la estrella, sin tapar el nombre ni el personaje.
  if (!hayHeroe && selloOrganizador) dibujarSelloOrganizador(ctx, selloOrganizador, W / 2, H * 0.8, W * 0.12)
  else if (!hayHeroe) drawStarSeal(ctx, W / 2, H * 0.8, W * 0.105, dark1, yellow)
  ctx.font = `700 ${Math.round(W * F.gracias)}px 'Baloo 2', system-ui, sans-serif`
  drawDiplomaText('¡Gracias por celebrar con nosotros!', W / 2, H * Y.gracias, W * 0.0035)

  drawBrandWatermark(ctx, W, H)

  return exportarFoto(c)
}

// PRNG determinístico simple (mismo confeti de fondo en cada render del diploma)
function mulberry32(seed) {
  let a = seed
  return function () {
    a |= 0
    a = (a + 0x6d2b79f5) | 0
    let t = Math.imul(a ^ (a >>> 15), 1 | a)
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

// dev: permite verificar el diploma sin pasar por todo el flujo
if (import.meta.env.DEV && typeof window !== 'undefined') {
  window.__composeDiploma = composeDiploma
  // Y la escena de Asomate, para poder mirar el diploma del heroe sin camara ni ninos.
  window.__componerAsomate = componerAsomate
  window.__CONFIG = CONFIG
}

function DiplomaScreen({ invitado, personaje, heroe = null, prediction = null, score = 0, onDone }) {
  const isBabyShower = CONFIG.eventType === 'baby_shower'
  const [diplomaUrl, setDiplomaUrl] = useState(null)
  // El QR del diploma se genera recién al descargar: sube el PNG y muestra el
  // enlace público, igual que la foto (QRScreen). 'idle' = aún no lo pidió.
  const [qrUrl, setQrUrl] = useState(null)
  const [qrMode, setQrMode] = useState('idle') // idle | loading | ready | error
  const [qrError, setQrError] = useState('')
  const aliveRef = useRef(true)

  useEffect(() => {
    let alive = true
    const cargar = (src) =>
      new Promise((ok) => {
        if (!src) return ok(null)
        const img = new Image()
        img.onload = () => ok(img)
        img.onerror = () => ok(null)
        img.src = src
      })

    Promise.all([ensureCanvasFonts(), preloadBrandLogo()])
      .then(() => {
        if (!alive) return null
        // Con escena de Asomate el diploma se arma sobre ella. La ilustracion del personaje
        // solo hace falta en el otro flujo, donde no existe ninguna foto del nino con el.
        const winnerSrc = heroe
          ? null
          : (isBabyShower ? CONFIG.images.fondo : (personaje && CHAR_IMG[personaje.name]))
        return Promise.all([cargar(heroe), cargar(winnerSrc)])
      })
      .then((imgs) => {
        if (!alive || !imgs) return
        setDiplomaUrl(isBabyShower
          ? composeRecuerdito(invitado, prediction, score, imgs[1])
          : composeDiploma(invitado, imgs[1], imgs[0]))
      })
    return () => {
      alive = false
    }
  }, [invitado, personaje, heroe, isBabyShower, prediction, score])

  useEffect(() => () => { aliveRef.current = false }, [])

  // Sube el diploma y arma el QR. Se llama tras la descarga local; si falla,
  // la descarga ya ocurrió y el mensaje lo deja explícito (no se inventa un QR).
  const publishQr = useCallback(() => {
    if (!diplomaUrl) return
    setQrMode('loading')
    setQrUrl(null)
    setQrError('')
    uploadPhoto(diplomaUrl, `${isBabyShower ? 'recuerdito' : 'diploma'}-${invitado || 'invitado'}`)
      .then((publicUrl) =>
        QRCode.toDataURL(publicUrl, {
          width: 320,
          margin: 2,
          errorCorrectionLevel: 'M',
          color: { dark: '#3a1f2b', light: '#ffffff' },
        })
      )
      .then((q) => {
        if (!aliveRef.current) return
        setQrUrl(q)
        setQrMode('ready')
      })
      .catch((error) => {
        if (!aliveRef.current) return
        setQrError(uploadErrorMessage(error))
        setQrMode('error')
      })
  }, [diplomaUrl, invitado, isBabyShower])

  const download = () => {
    if (!diplomaUrl) return
    const a = document.createElement('a')
    a.href = diplomaUrl
    a.download = `${isBabyShower ? 'recuerdito' : 'diploma'}-${invitado}-${Date.now()}.${extensionDe(diplomaUrl)}`
    document.body.appendChild(a)
    a.click()
    a.remove()
    publishQr()
  }

  return (
    <section className="screen diploma-screen">
      <div className={`diploma-content${qrMode === 'idle' ? '' : ' diploma-content--with-qr'}`}>
        {diplomaUrl ? (
          <img className="diploma-img" src={diplomaUrl} alt={`${isBabyShower ? 'Recuerdito' : 'Diploma'} de ${invitado}`} />
        ) : (
          <div className="loading">Preparando tu {isBabyShower ? 'recuerdito' : 'diploma'}…</div>
        )}

        {qrMode !== 'idle' && (
          <div className="diploma-qr">
            {qrMode === 'ready' && qrUrl ? (
              <>
                <img className="diploma-qr__img" src={qrUrl} alt={`Código QR del ${isBabyShower ? 'recuerdito' : 'diploma'}`} />
                <span className="diploma-qr__hint">Escanéalo para bajarlo a otro celular</span>
              </>
            ) : qrMode === 'error' ? (
              <div className="diploma-qr__msg diploma-qr__msg--error" role="alert">
                <strong>{isBabyShower ? 'Recuerdito' : 'Diploma'} descargado en la tablet</strong>
                <span>{qrError}</span>
                <button className="qr-retry" onClick={publishQr}>
                  Reintentar QR
                </button>
              </div>
            ) : (
              <div className="diploma-qr__msg">Generando QR…</div>
            )}
          </div>
        )}

        <div className="diploma-bar">
          <button className="cta" onClick={download} disabled={!diplomaUrl}>
            💾 Descargar {isBabyShower ? 'recuerdito' : 'diploma'}
          </button>
          <button className="cta ghost" onClick={onDone}>
            ✨ Siguiente invitado
          </button>
        </div>
      </div>
    </section>
  )
}
