// Afiche de cine retro 10 x 15 cm horizontal (1800 x 1200 px = 300 ppp), mismo tamaño que el carnet: se imprime de a dos por
// hoja en la Selphy y queda en la galería igual (Luis, 13-nov-2026, actividad de cine retro del jardín).
// Dirección visual «Matiné de Plata»: terciopelo vino, oro viejo y retrato en plata sepia, con rayos art déco, cinta
// perforada, grano de película y viñeta. Todo dibujado por código: sin personajes, sin marcas, sin imágenes de terceros.
// layoutAfiche es pura (y se prueba); dibujarAfiche solo dibuja lo que ella dice.
import { ajustar, medidaAprox, numeroDeJuego, INSTAGRAM, WEB } from './carnet.js'

export const W = 1800
export const H = 1200
export const ORO = '#E9C46A'
export const ORO_CLARO = '#FFE7A3'
export const ORO_OSCURO = '#8A6114'
export const CREMA = '#FFF1D6'
export const VINO = '#3E0A10'
export const TELON = '#8E1A22'
// Letra de marquesina (Limelight, OFL, alojada con el sitio) para lo que «anuncia»; Baloo 2 para lo que se lee.
export const MARQUESINA = 'Limelight'
export const TITULO_CINE = 'CINE RETRO'
// Ajustes del retrato: false deja la foto en color (por si Luis prefiere el color para los papás).
export const FOTO_SEPIA = true

/** «CINE RETRO DEL JARDÍN ARCOÍRIS» cuando la institución es un jardín; si no, «CINE RETRO». */
export function tituloCine(institucion) {
  const jardin = String(institucion || '').split('·')[0].trim()
  return /^jard[ií]n\s+\S/i.test(jardin) ? (TITULO_CINE + ' DEL ' + jardin).toLocaleUpperCase('es-CL') : TITULO_CINE
}

export function layoutAfiche(datos, medida = medidaAprox) {
  const nombre = String(datos.nombre || '').trim()
  const base = numeroDeJuego(datos.etiqueta)
  const numero = base && /^\d{2}-\d{2}$/.test(String(datos.dia || '')) ? base.replace('Nº ', `Nº ${datos.dia}-`) : base
  const inst = String(datos.institucion || '').trim()
  const fecha = String(datos.fecha || '').trim()
  const textos = []
  const add = (id, text, x, y, size, o = {}) => {
    if (!text) return
    const fam = o.fam ?? 'Baloo 2'
    const weight = o.weight ?? 800
    const mide = (t, s) => medida(t, s, fam, weight)
    const max = o.max ?? 760
    const fit = o.fit ? ajustar(text, max, mide, size, o.minimo) : { size, width: mide(text, size) }
    textos.push({ id, text, x, y, size: fit.size, width: fit.width, max, weight, fam, align: o.align ?? 'center', color: o.color ?? CREMA, estilo: o.estilo ?? 'sombra' })
  }
  // El retrato es la «pantalla», con marquesina de focos y esquinas escalonadas. Vertical, como la cara en la cédula.
  const foto = { x: 176, y: 196, w: 588, h: 784 }
  const marco = { x: foto.x - 52, y: foto.y - 52, w: foto.w + 104, h: foto.h + 104 }
  const focos = []
  const lado = 26 // los focos van por el centro de la moldura
  const nx = 12
  const ny = 16
  for (let i = 0; i <= nx; i++) {
    const x = marco.x + lado + ((marco.w - 2 * lado) * i) / nx
    focos.push({ x, y: marco.y + lado }, { x, y: marco.y + marco.h - lado })
  }
  for (let j = 1; j < ny; j++) {
    const y = marco.y + lado + ((marco.h - 2 * lado) * j) / ny
    focos.push({ x: marco.x + lado, y }, { x: marco.x + marco.w - lado, y })
  }
  const c = 1290 // centro del panel derecho
  const ancho = 800
  add('estreno', '¡GRAN ESTRENO!', c, 262, 118, { fam: MARQUESINA, weight: 400, color: ORO, max: ancho, fit: true, estilo: 'marquesina' })
  add('lbl', 'PROTAGONISTA', c, 398, 44, { fam: MARQUESINA, weight: 400, color: CREMA, max: ancho })
  add('nombre', nombre, c, 512, 156, { color: '#FFFFFF', max: ancho - 40, fit: true, minimo: 40, estilo: 'brillo' })
  add('titulo', tituloCine(inst), c, 708, 50, { fam: MARQUESINA, weight: 400, color: ORO, max: ancho, fit: true, minimo: 26 })
  add('fecha', fecha, c, 784, 44, { weight: 700, max: ancho, fit: true, minimo: 26 })
  add('numero', numero ? 'FUNCIÓN ' + numero : '', c, 852, 42, { weight: 700, color: ORO, max: ancho, fit: true, minimo: 26 })
  // Pie: logo, «Colabora CumpleClick» y las redes, centrados en el panel derecho.
  const logo = { x: 0, y: 945, w: 96, h: 96 }
  const s = 36
  const mideB = (t, z) => medida(t, z, 'Baloo 2', 700)
  const anchoRedes = s + 12 + mideB(INSTAGRAM, 34) + 32 + s + 12 + mideB(WEB, 34)
  const anchoPie = logo.w + 26 + Math.max(mideB('Colabora CumpleClick', 44), anchoRedes)
  logo.x = Math.round(c - anchoPie / 2)
  const tx = logo.x + logo.w + 26
  add('colabora', 'Colabora CumpleClick', tx, logo.y + 24, 44, { color: CREMA, weight: 700, align: 'left', max: 620, estilo: 'plano' })
  const yRed = logo.y + 74
  const iconos = [{ tipo: 'instagram', x: tx, y: yRed - s / 2, s }]
  add('instagram', INSTAGRAM, tx + s + 12, yRed, 34, { color: CREMA, weight: 700, align: 'left', estilo: 'plano' })
  const xWeb = tx + s + 12 + mideB(INSTAGRAM, 34) + 32
  iconos.push({ tipo: 'web', x: xWeb, y: yRed - s / 2, s })
  add('web', WEB, xWeb + s + 12, yRed, 34, { color: CREMA, weight: 700, align: 'left', estilo: 'plano' })
  // Cinta de película entre el nombre y el título; estrellas a los lados de «PROTAGONISTA».
  const cinta = { x: c - ancho / 2, y: 610, w: ancho, h: 40 }
  const estrellas = [{ cx: c - 232, cy: 396, r: 22 }, { cx: c + 232, cy: 396, r: 22 }]
  // Rayos art déco: nacen tras el título y se apagan antes de llegar al retrato.
  const rayos = { cx: c, cy: 262, n: 28 }
  // Cintas perforadas arriba y abajo, a todo el ancho.
  const bordes = [{ y: 0, h: 64 }, { y: H - 64, h: 64 }]
  return { W, H, tipo: 'cine', foto, marco, focos, cinta, estrellas, rayos, bordes, logo, iconos, textos, sepia: FOTO_SEPIA }
}

// ---------- Dibujo ----------

/** PRNG fijo: el mismo grano y los mismos rayones en cada afiche (así dos afiches impresos juntos son gemelos). */
function prng(semilla) {
  let s = semilla >>> 0
  return () => { s = (s + 0x6D2B79F5) >>> 0; let t = s; t = Math.imul(t ^ (t >>> 15), t | 1); t ^= t + Math.imul(t ^ (t >>> 7), t | 61); return ((t ^ (t >>> 14)) >>> 0) / 4294967296 }
}

function dibujarTelon(ctx, w, h) {
  const pliegue = 64
  for (let px = 0; px < w; px += pliegue) {
    const g = ctx.createLinearGradient(px, 0, px + pliegue, 0)
    g.addColorStop(0, '#5C0E15'); g.addColorStop(0.42, TELON); g.addColorStop(0.58, '#A3262E'); g.addColorStop(1, '#4E0B12')
    ctx.fillStyle = g; ctx.fillRect(px, 0, Math.min(pliegue, w - px), h)
  }
}

function dibujarRayos(ctx, r) {
  // Cada rayo se rellena con un degradado radial que se apaga solo: sin recorte, no queda ningún borde recto a la vista.
  const largo = 900
  const g = ctx.createRadialGradient(r.cx, r.cy, 40, r.cx, r.cy, largo)
  g.addColorStop(0, 'rgba(255,214,140,.16)'); g.addColorStop(0.55, 'rgba(255,214,140,.07)'); g.addColorStop(1, 'rgba(255,214,140,0)')
  ctx.save(); ctx.fillStyle = g
  for (let i = 0; i < r.n; i++) {
    const a0 = (i / r.n) * Math.PI * 2
    const a1 = ((i + 0.5) / r.n) * Math.PI * 2
    ctx.beginPath(); ctx.moveTo(r.cx, r.cy)
    ctx.lineTo(r.cx + Math.cos(a0) * largo, r.cy + Math.sin(a0) * largo)
    ctx.lineTo(r.cx + Math.cos(a1) * largo, r.cy + Math.sin(a1) * largo)
    ctx.closePath(); ctx.fill()
  }
  ctx.restore()
}

function dibujarCintaHorizontal(ctx, x, y, w, h) {
  ctx.fillStyle = '#120305'; ctx.fillRect(x, y, w, h)
  const hueco = Math.round(h * 0.34)
  const paso = Math.round(hueco * 2.1)
  ctx.fillStyle = 'rgba(255,241,214,.88)'
  for (const fila of [y + h * 0.16, y + h * 0.84 - hueco * 0.62]) {
    for (let px = x + paso / 2; px < x + w - hueco; px += paso) {
      ctx.beginPath()
      if (ctx.roundRect) ctx.roundRect(px, fila, hueco, hueco * 0.62, 4); else ctx.rect(px, fila, hueco, hueco * 0.62)
      ctx.fill()
    }
  }
}

function estrella(ctx, cx, cy, r) {
  ctx.beginPath()
  for (let i = 0; i < 10; i++) {
    const a = -Math.PI / 2 + (i * Math.PI) / 5
    const rr = i % 2 ? r * 0.42 : r
    ctx[i ? 'lineTo' : 'moveTo'](cx + Math.cos(a) * rr, cy + Math.sin(a) * rr)
  }
  ctx.closePath(); ctx.fill()
}

/** Moldura dorada con biselado y esquinas escalonadas (art déco). */
function dibujarMarco(ctx, m) {
  const paso = 22
  const escalonado = (x, y, w, h, e) => {
    ctx.beginPath()
    ctx.moveTo(x + e, y); ctx.lineTo(x + w - e, y); ctx.lineTo(x + w - e, y + e / 2); ctx.lineTo(x + w - e / 2, y + e / 2); ctx.lineTo(x + w - e / 2, y + e)
    ctx.lineTo(x + w, y + e); ctx.lineTo(x + w, y + h - e); ctx.lineTo(x + w - e / 2, y + h - e); ctx.lineTo(x + w - e / 2, y + h - e / 2); ctx.lineTo(x + w - e, y + h - e / 2)
    ctx.lineTo(x + w - e, y + h); ctx.lineTo(x + e, y + h); ctx.lineTo(x + e, y + h - e / 2); ctx.lineTo(x + e / 2, y + h - e / 2); ctx.lineTo(x + e / 2, y + h - e)
    ctx.lineTo(x, y + h - e); ctx.lineTo(x, y + e); ctx.lineTo(x + e / 2, y + e); ctx.lineTo(x + e / 2, y + e / 2); ctx.lineTo(x + e, y + e / 2)
    ctx.closePath()
  }
  ctx.save()
  ctx.shadowColor = 'rgba(0,0,0,.55)'; ctx.shadowBlur = 40; ctx.shadowOffsetY = 18
  escalonado(m.x - 14, m.y - 14, m.w + 28, m.h + 28, 46); ctx.fillStyle = '#1E0407'; ctx.fill()
  ctx.restore()
  const oro = ctx.createLinearGradient(m.x, m.y, m.x + m.w, m.y + m.h)
  oro.addColorStop(0, ORO_CLARO); oro.addColorStop(0.35, '#C99A2E'); oro.addColorStop(0.6, '#F3D27A'); oro.addColorStop(1, ORO_OSCURO)
  escalonado(m.x, m.y, m.w, m.h, 40); ctx.fillStyle = oro; ctx.fill()
  // Filete interior oscuro y un hilo claro: el biselado.
  ctx.strokeStyle = 'rgba(60,30,4,.55)'; ctx.lineWidth = 3; ctx.strokeRect(m.x + paso * 2.2, m.y + paso * 2.2, m.w - paso * 4.4, m.h - paso * 4.4)
  ctx.strokeStyle = 'rgba(255,240,190,.75)'; ctx.lineWidth = 2; ctx.strokeRect(m.x + 6, m.y + 6, m.w - 12, m.h - 12)
}

/** Retrato en plata sepia: escala de grises con un tono cálido y un poco más de contraste, por píxel (funciona en todo navegador). */
function aSepia(ctx, x, y, w, h) {
  let img
  try { img = ctx.getImageData(x, y, w, h) } catch { return }
  const d = img.data
  for (let i = 0; i < d.length; i += 4) {
    let l = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]
    l = Math.max(0, Math.min(255, (l - 128) * 1.12 + 128))
    d[i] = Math.min(255, l * 1.07 + 10); d[i + 1] = Math.min(255, l * 0.98 + 4); d[i + 2] = Math.min(255, l * 0.82)
  }
  ctx.putImageData(img, x, y)
}

function dibujarGrano(ctx, w, h) {
  const tam = 256
  const tile = document.createElement('canvas'); tile.width = tam; tile.height = tam
  const t = tile.getContext('2d')
  const img = t.createImageData(tam, tam)
  const r = prng(1928)
  for (let i = 0; i < img.data.length; i += 4) {
    const v = r() * 255
    img.data[i] = v; img.data[i + 1] = v; img.data[i + 2] = v; img.data[i + 3] = 22
  }
  t.putImageData(img, 0, 0)
  ctx.save(); ctx.globalCompositeOperation = 'overlay'
  ctx.fillStyle = ctx.createPattern(tile, 'repeat'); ctx.fillRect(0, 0, w, h)
  ctx.restore()
}

function dibujarRayones(ctx, foto) {
  // Pocos y finos, solo sobre el retrato, como una copia de laboratorio gastada.
  const r = prng(35)
  ctx.save(); ctx.beginPath(); ctx.rect(foto.x, foto.y, foto.w, foto.h); ctx.clip()
  for (let i = 0; i < 5; i++) {
    const x = foto.x + 30 + r() * (foto.w - 60)
    ctx.strokeStyle = `rgba(255,248,230,${0.08 + r() * 0.1})`; ctx.lineWidth = 1 + r() * 1.5
    ctx.beginPath(); ctx.moveTo(x, foto.y); ctx.lineTo(x + (r() - 0.5) * 18, foto.y + foto.h); ctx.stroke()
  }
  for (let i = 0; i < 14; i++) {
    ctx.fillStyle = `rgba(255,248,230,${0.12 + r() * 0.14})`
    ctx.beginPath(); ctx.arc(foto.x + r() * foto.w, foto.y + r() * foto.h, 1 + r() * 2.2, 0, Math.PI * 2); ctx.fill()
  }
  // Viñeta propia del retrato.
  const g = ctx.createRadialGradient(foto.x + foto.w / 2, foto.y + foto.h * 0.42, foto.w * 0.3, foto.x + foto.w / 2, foto.y + foto.h / 2, foto.h * 0.72)
  g.addColorStop(0, 'rgba(30,14,4,0)'); g.addColorStop(1, 'rgba(30,14,4,.5)')
  ctx.fillStyle = g; ctx.fillRect(foto.x, foto.y, foto.w, foto.h)
  ctx.restore()
}

function dibujarTexto(ctx, t) {
  ctx.font = `${t.weight} ${t.size}px "${t.fam}", ${t.fam === 'Baloo 2' ? 'sans-serif' : '"Baloo 2", serif'}`
  ctx.textAlign = t.align
  if (t.estilo === 'marquesina') {
    // Letras de marquesina: sombra profunda, borde oscuro y relleno dorado con brillo arriba.
    ctx.lineJoin = 'round'
    ctx.fillStyle = 'rgba(20,2,4,.8)'; ctx.fillText(t.text, t.x + 7, t.y + 9)
    ctx.strokeStyle = '#2A0607'; ctx.lineWidth = 12; ctx.strokeText(t.text, t.x, t.y)
    const g = ctx.createLinearGradient(0, t.y - t.size / 2, 0, t.y + t.size / 2)
    g.addColorStop(0, '#FFF4C8'); g.addColorStop(0.45, ORO); g.addColorStop(0.55, '#C8921F'); g.addColorStop(1, '#F6D57E')
    ctx.fillStyle = g; ctx.fillText(t.text, t.x, t.y)
    return
  }
  if (t.estilo === 'brillo') {
    ctx.save(); ctx.shadowColor = 'rgba(255,220,150,.55)'; ctx.shadowBlur = 34
    ctx.fillStyle = t.color; ctx.fillText(t.text, t.x, t.y); ctx.restore()
    ctx.fillStyle = 'rgba(30,2,6,.55)'; ctx.fillText(t.text, t.x + 4, t.y + 6)
    ctx.fillStyle = t.color; ctx.fillText(t.text, t.x, t.y)
    return
  }
  if (t.estilo === 'sombra') { ctx.fillStyle = 'rgba(30,2,6,.75)'; ctx.fillText(t.text, t.x + 3, t.y + 4) }
  ctx.fillStyle = t.color; ctx.fillText(t.text, t.x, t.y)
}

/** Dibuja el afiche. `foto` y `logo` = imágenes ya cargadas (o null). `iconos` = {tipo: path de 256}. Devuelve el canvas. */
export function dibujarAfiche(canvas, layout, { foto = null, logo = null, iconos = {} } = {}) {
  canvas.width = layout.W; canvas.height = layout.H
  const ctx = canvas.getContext('2d')
  dibujarTelon(ctx, layout.W, layout.H)
  // Luz cálida de proyector sobre el panel de la palabra.
  const luz = ctx.createRadialGradient(1290, 470, 40, 1290, 470, 820)
  luz.addColorStop(0, 'rgba(255,205,120,.42)'); luz.addColorStop(1, 'rgba(30,3,6,.45)')
  ctx.fillStyle = luz; ctx.fillRect(0, 0, layout.W, layout.H)
  dibujarRayos(ctx, layout.rayos)
  dibujarMarco(ctx, layout.marco)
  const f = layout.foto
  ctx.fillStyle = '#120305'; ctx.fillRect(f.x - 8, f.y - 8, f.w + 16, f.h + 16)
  ctx.fillStyle = '#3A2A20'; ctx.fillRect(f.x, f.y, f.w, f.h)
  if (foto) {
    const iw = foto.naturalWidth || foto.width; const ih = foto.naturalHeight || foto.height
    const obj = f.w / f.h
    let sw = iw; let sh = ih
    if (iw / ih > obj) sw = ih * obj; else sh = iw / obj
    ctx.drawImage(foto, (iw - sw) / 2, (ih - sh) / 2, sw, sh, f.x, f.y, f.w, f.h)
    if (layout.sepia) aSepia(ctx, f.x, f.y, f.w, f.h)
  }
  dibujarRayones(ctx, f)
  for (const p of layout.focos) {
    const g = ctx.createRadialGradient(p.x, p.y, 1, p.x, p.y, 15)
    g.addColorStop(0, '#FFFFFF'); g.addColorStop(0.4, '#FFF0B5'); g.addColorStop(0.75, 'rgba(255,196,80,.55)'); g.addColorStop(1, 'rgba(255,190,70,0)')
    ctx.fillStyle = 'rgba(70,40,6,.65)'; ctx.beginPath(); ctx.arc(p.x, p.y + 1, 10, 0, Math.PI * 2); ctx.fill()
    ctx.fillStyle = g; ctx.beginPath(); ctx.arc(p.x, p.y, 15, 0, Math.PI * 2); ctx.fill()
  }
  const cn = layout.cinta
  dibujarCintaHorizontal(ctx, cn.x, cn.y, cn.w, cn.h)
  for (const b of layout.bordes) dibujarCintaHorizontal(ctx, 0, b.y, layout.W, b.h)
  ctx.fillStyle = ORO
  for (const e of layout.estrellas) estrella(ctx, e.cx, e.cy, e.r)
  if (logo) {
    ctx.fillStyle = 'rgba(255,241,214,.94)'; ctx.beginPath()
    ctx.arc(layout.logo.x + layout.logo.w / 2, layout.logo.y + layout.logo.h / 2, layout.logo.w * 0.62, 0, Math.PI * 2); ctx.fill()
    ctx.strokeStyle = ORO; ctx.lineWidth = 4; ctx.stroke()
    ctx.drawImage(logo, layout.logo.x, layout.logo.y, layout.logo.w, layout.logo.h)
  }
  if (typeof Path2D !== 'undefined') {
    for (const i of layout.iconos) {
      if (!iconos[i.tipo]) continue
      ctx.save(); ctx.translate(i.x, i.y); ctx.scale(i.s / 256, i.s / 256)
      ctx.fillStyle = CREMA; ctx.fill(new Path2D(iconos[i.tipo])); ctx.restore()
    }
  }
  ctx.textBaseline = 'middle'
  for (const t of layout.textos) dibujarTexto(ctx, t)
  // Viñeta general y grano de película al final, sobre todo: es la «piel» que une el afiche.
  const v = ctx.createRadialGradient(layout.W / 2, layout.H / 2, layout.H * 0.45, layout.W / 2, layout.H / 2, layout.W * 0.62)
  v.addColorStop(0, 'rgba(0,0,0,0)'); v.addColorStop(1, 'rgba(10,0,2,.42)')
  ctx.fillStyle = v; ctx.fillRect(0, 0, layout.W, layout.H)
  if (typeof document !== 'undefined') dibujarGrano(ctx, layout.W, layout.H)
  return canvas
}
