import { PENDONES_GENERICOS } from './fondo.js'
import { filterFor, souvenirLines } from './contract.js'

export function loadImage(src, ms = 15000) {
  return new Promise((resolve, reject) => {
    if (!src) { resolve(null); return }
    const image = new Image()
    const timer = setTimeout(() => { image.onload = image.onerror = null; reject(new Error('La imagen demoró demasiado en cargar.')) }, ms)
    image.onload = () => { clearTimeout(timer); resolve(image) }
    image.onerror = () => { clearTimeout(timer); reject(new Error('No pudimos cargar la imagen. Revisa la conexión.')) }
    image.src = src
  })
}

export async function filteredPhoto(src, filter) {
  const image = await loadImage(src)
  if (filter !== 'bn') return image
  const canvas = document.createElement('canvas')
  canvas.width = image.naturalWidth; canvas.height = image.naturalHeight
  const context = canvas.getContext('2d')
  context.filter = filterFor(filter)
  context.drawImage(image, 0, 0)
  return canvas
}

// Se reserva espacio NUEVO bajo la composición completa; no se tapa la cara,
// el nombre del personaje ni el sello del diploma existente.
// Franja de recuerdo (Luis, 26-09, en la feria): pendones de la feria, el logo real de CumpleClick y el
// organizador nombrado. Es la misma imagen para la foto impresa y para la digital del QR.
// Desde el 5-dic-2026 (AT-CUMPLECLICK-031) el organizador puede llevar también su logo (`feria.logo`): va en la fila
// de abajo, sobre una placa clara para que un logo oscuro se lea encima del morado. Antes iba "sin su logo".
let logoMarca = null
const cargarLogo = () => (logoMarca ||= loadImage(new URL('brand/cumpleclick-mark.svg', document.baseURI).href).catch(() => null))

// Logo del organizador. Una espera corta y nunca un error: si no llega, la foto y el diploma salen igual, sin logo.
// Se guarda la promesa por URL para no bajarlo en cada foto; si falló, se olvida y se reintenta en la próxima.
const LOGO_ORGANIZADOR_MS = 4000
const logosOrganizador = new Map()
export function cargarLogoOrganizador(feria) {
  const ruta = typeof feria?.logo === 'string' ? feria.logo.trim() : ''
  if (!ruta) return Promise.resolve(null)
  const url = new URL(ruta, document.baseURI).href
  if (!logosOrganizador.has(url)) {
    logosOrganizador.set(url, loadImage(url, LOGO_ORGANIZADOR_MS).catch(() => { logosOrganizador.delete(url); return null }))
  }
  return logosOrganizador.get(url)
}

const anchoDe = (img) => img?.naturalWidth || img?.width || 0
const altoDe = (img) => img?.naturalHeight || img?.height || 0

function rectRedondeado(ctx, x, y, w, h, r) {
  ctx.beginPath()
  ctx.moveTo(x + r, y); ctx.lineTo(x + w - r, y); ctx.quadraticCurveTo(x + w, y, x + w, y + r)
  ctx.lineTo(x + w, y + h - r); ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h)
  ctx.lineTo(x + r, y + h); ctx.quadraticCurveTo(x, y + h, x, y + h - r)
  ctx.lineTo(x, y + r); ctx.quadraticCurveTo(x, y, x + r, y); ctx.closePath()
}

/** Mide la placa del logo para un alto dado: ancho según la proporción del logo, con tope. */
function medirPlaca(logo, alto, anchoMax) {
  const margen = alto * 0.12
  const interiorH = alto - margen * 2
  const proporcion = anchoDe(logo) / altoDe(logo)
  const interiorW = Math.min(interiorH * proporcion, anchoMax - margen * 2)
  return { ancho: interiorW + margen * 2, margen, interiorW, interiorH: Math.min(interiorH, interiorW / proporcion) }
}

/** Placa clara redondeada con el logo contenido (sin deformar). */
function dibujarPlacaLogo(ctx, logo, x, yCentro, medida, alto) {
  const { ancho, margen, interiorW, interiorH } = medida
  ctx.save()
  ctx.fillStyle = '#ffffff'
  rectRedondeado(ctx, x, yCentro - alto / 2, ancho, alto, alto * 0.16)
  ctx.fill()
  ctx.drawImage(logo, x + margen, yCentro - interiorH / 2, interiorW, interiorH)
  ctx.restore()
}

/**
 * Sello del organizador para el diploma: un medallón blanco con doble filete dorado y el logo adentro, contenido
 * en el cuadrado inscrito. Sin logo no dibuja nada (el diploma queda como siempre).
 */
export function dibujarSelloOrganizador(ctx, logo, cx, cy, r) {
  if (!logo || !anchoDe(logo) || !altoDe(logo)) return
  ctx.save()
  ctx.shadowColor = 'rgba(0,0,0,0.32)'; ctx.shadowBlur = r * 0.18; ctx.shadowOffsetY = r * 0.05
  ctx.fillStyle = '#ffffff'
  ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI * 2); ctx.fill()
  ctx.shadowColor = 'transparent'
  ctx.lineWidth = r * 0.07; ctx.strokeStyle = '#c6922e'
  ctx.beginPath(); ctx.arc(cx, cy, r - ctx.lineWidth / 2, 0, Math.PI * 2); ctx.stroke()
  ctx.lineWidth = r * 0.02; ctx.strokeStyle = '#f2d27a'
  ctx.beginPath(); ctx.arc(cx, cy, r * 0.86, 0, Math.PI * 2); ctx.stroke()
  // El logo entra en el rectángulo de su misma proporción inscrito en el círculo interior (radio 0,8 r): un logo
  // ancho aprovecha el ancho del medallón en vez de quedar metido en un cuadrado.
  const a = anchoDe(logo) / altoDe(logo)
  const h = (2 * r * 0.8) / Math.sqrt(1 + a * a)
  const w = h * a
  ctx.beginPath(); ctx.arc(cx, cy, r * 0.84, 0, Math.PI * 2); ctx.clip()
  ctx.drawImage(logo, cx - w / 2, cy - h / 2, w, h)
  ctx.restore()
}

// `conLogoOrganizador: false`: la franja del diploma (revisión B, 5-dic): el diploma ya lleva el logo como sello y no
// se repite abajo. La de la foto sí lo lleva.
export async function withRemembrance(src, feria, held, pendones = PENDONES_GENERICOS, { conLogoOrganizador = true } = {}) {
  const [image, logo, logoOrg] = await Promise.all([loadImage(src), cargarLogo(), conLogoOrganizador ? cargarLogoOrganizador(feria) : null])
  const canvas = document.createElement('canvas')
  canvas.width = image.naturalWidth; canvas.height = image.naturalHeight
  const W = canvas.width; const H = canvas.height; const footer = Math.round(H * 0.13)
  const top = H - footer
  const context = canvas.getContext('2d')
  context.fillStyle = '#fff8eb'; context.fillRect(0, 0, W, H)
  const scale = top / H
  context.drawImage(image, (W - W * scale) / 2, 0, W * scale, top)
  context.fillStyle = '#47206e'; context.fillRect(0, top, W, footer)

  // Guirnalda: un hilo y banderines triangulares colgando del borde de la franja.
  const cuantos = 22; const paso = W / cuantos; const alto = footer * 0.2
  context.strokeStyle = '#f4e3c3'; context.lineWidth = Math.max(1, W * 0.002)
  context.beginPath(); context.moveTo(0, top + 1); context.lineTo(W, top + 1); context.stroke()
  for (let i = 0; i < cuantos; i++) {
    const x = i * paso
    context.fillStyle = pendones[i % pendones.length]
    context.beginPath(); context.moveTo(x + paso * 0.1, top + 1); context.lineTo(x + paso * 0.9, top + 1); context.lineTo(x + paso * 0.5, top + alto); context.closePath(); context.fill()
  }

  const { titulo, organiza, etiqueta } = souvenirLines(feria, held)
  // Ajusta la letra al ancho y devuelve cuánto mide el texto ya ajustado.
  const ajustar = (text, max, size) => {
    let font = size
    do { context.font = `700 ${font}px 'Baloo 2', sans-serif`; font -= 1 } while (context.measureText(text).width > max && font > 12)
    return Math.min(max, context.measureText(text).width)
  }
  const line = (text, x, y, max, size, align = 'center') => {
    if (!text) return
    ajustar(text, max, size)
    context.textAlign = align; context.textBaseline = 'middle'; context.fillStyle = '#ffffff'
    context.fillText(text, x, y, max)
  }
  line(titulo, W / 2, top + footer * 0.44, W * 0.92, W * 0.042)

  // Fila de abajo: marca a la izquierda, organizador al centro, número a la derecha.
  const filaY = top + footer * 0.77
  const lado = footer * 0.3
  let x = W * 0.04
  if (logo) { context.drawImage(logo, x, filaY - lado / 2, lado, lado); x += lado + W * 0.012 }
  line('CumpleClick', x, filaY, W * 0.2, W * 0.03, 'left')
  if (logoOrg && anchoDe(logoOrg) && altoDe(logoOrg)) {
    // Con logo: placa + texto como un solo grupo centrado en el hueco que ocupaba el texto solo. El texto va en dos
    // renglones (organizador arriba, Instagram abajo): en uno solo, al lado de la placa, la letra quedaba ilegible.
    const desde = W * 0.33, hasta = W * 0.79
    const alto = footer * 0.38
    const medida = medirPlaca(logoOrg, alto, W * 0.17)
    const nombreOrg = feria?.organizador ? `Organiza ${feria.organizador}` : ''
    const renglones = [[nombreOrg, W * 0.026], [feria?.organizador_ig || '', W * 0.022]].filter(([t]) => t)
    const espacio = renglones.length ? W * 0.014 : 0
    const libre = hasta - desde - medida.ancho - espacio
    const anchos = renglones.map(([t, size]) => ajustar(t, libre, size))
    const anchoTexto = anchos.length ? Math.max(...anchos) : 0
    const x0 = (desde + hasta) / 2 - (medida.ancho + espacio + anchoTexto) / 2
    dibujarPlacaLogo(context, logoOrg, x0, filaY, medida, alto)
    const paso = footer * 0.13
    renglones.forEach(([t, size], i) => {
      const y = renglones.length === 1 ? filaY : filaY + (i === 0 ? -paso / 2 : paso / 2)
      line(t, x0 + medida.ancho + espacio, y, anchos[i] + 1, size, 'left')
    })
  } else {
    line(organiza, W * 0.54, filaY, W * 0.42, W * 0.027)
  }
  line(etiqueta, W * 0.96, filaY, W * 0.16, W * 0.045, 'right')
  return canvas.toDataURL('image/jpeg', 0.92)
}

export function downloadImage(src, label) {
  const link = document.createElement('a')
  link.href = src
  link.download = `cumpleclick-${String(label || 'foto').replace(/[^a-zA-Z0-9-]/g, '')}.jpg`
  document.body.appendChild(link); link.click(); link.remove()
}
