// Carnet de juego 10 x 15 cm horizontal (1800 x 1200 px = 300 ppp). Documento de JUEGO:
// sin RUN, sin código de barras ni zona legible por máquina, sin logo ni diseño oficial.
// layoutCarnet es pura (y se prueba); componer() solo dibuja lo que ella dice.
import { loadImage } from '../feria/media.js'
import { layoutAfiche, dibujarAfiche } from './afiche.js'

export const W = 1800
export const H = 1200
export const AZUL = '#0039A6'
export const ROJO = '#D52B1E'
export const BLANCO = '#FFFFFF'
export const TINTA = '#0B1E4F'
export const LEGAL = 'DOCUMENTO DE JUEGO · SIN VALIDEZ LEGAL'
export const TITULO = 'REGISTRO CIVIL DEL JARDÍN'
/** «Registro Civil del Jardín Arcoíris» cuando la institución es un jardín (Luis, 11-nov-2026); si no, el título genérico. */
export function tituloDe(institucion) {
  const jardin = String(institucion || '').split('·')[0].trim()
  return /^jard[ií]n\s+\S/i.test(jardin) ? ('REGISTRO CIVIL DEL ' + jardin).toLocaleUpperCase('es-CL') : TITULO
}
export const PAIS = 'REPÚBLICA DE CHILE'
// Redes de la marca al pie (Luis, 11-nov-2026). Mismos datos que public/data/marca.json.
export const INSTAGRAM = '@Cumple_Click'
export const WEB = 'cumpleclick.com'
// Íconos Phosphor 2.1.1 (bold), en coordenadas de 256.
export const ICONO = {
  instagram: 'M128,80a48,48,0,1,0,48,48A48.05,48.05,0,0,0,128,80Zm0,72a24,24,0,1,1,24-24A24,24,0,0,1,128,152ZM176,20H80A60.07,60.07,0,0,0,20,80v96a60.07,60.07,0,0,0,60,60h96a60.07,60.07,0,0,0,60-60V80A60.07,60.07,0,0,0,176,20Zm36,156a36,36,0,0,1-36,36H80a36,36,0,0,1-36-36V80A36,36,0,0,1,80,44h96a36,36,0,0,1,36,36ZM196,76a16,16,0,1,1-16-16A16,16,0,0,1,196,76Z',
  web: 'M128,20A108,108,0,1,0,236,128,108.12,108.12,0,0,0,128,20Zm0,187a113.4,113.4,0,0,1-20.39-35h40.82a116.94,116.94,0,0,1-10,20.77A108.61,108.61,0,0,1,128,207Zm-26.49-59a135.42,135.42,0,0,1,0-40h53a135.42,135.42,0,0,1,0,40ZM44,128a83.49,83.49,0,0,1,2.43-20H77.25a160.63,160.63,0,0,0,0,40H46.43A83.49,83.49,0,0,1,44,128Zm84-79a113.4,113.4,0,0,1,20.39,35H107.59a116.94,116.94,0,0,1,10-20.77A108.61,108.61,0,0,1,128,49Zm50.73,59h30.82a83.52,83.52,0,0,1,0,40H178.75a160.63,160.63,0,0,0,0-40Zm20.77-24H173.71a140.82,140.82,0,0,0-15.5-34.36A84.51,84.51,0,0,1,199.52,84ZM97.79,49.64A140.82,140.82,0,0,0,82.29,84H56.48A84.51,84.51,0,0,1,97.79,49.64ZM56.48,172H82.29a140.82,140.82,0,0,0,15.5,34.36A84.51,84.51,0,0,1,56.48,172Zm101.73,34.36A140.82,140.82,0,0,0,173.71,172h25.81A84.51,84.51,0,0,1,158.21,206.36Z',
}
const TOP = 170
const BOTTOM = 190

const SUBTITULO = {
  cedula: 'CÉDULA DE IDENTIDAD DE JUEGO',
  nacimiento: 'PARTIDA DE NACIMIENTO DE JUEGO',
  amistad: 'CERTIFICADO DE AMISTAD',
  funcionaria: 'CREDENCIAL DE FUNCIONARIA DE JUEGO',
}
const FRASE = {
  nacimiento: 'nació para jugar, aprender y soñar',
  amistad: 'es una gran amistad en este jardín',
}

/** Medida aproximada para pruebas; en el navegador se pasa la del canvas con la fuente real. */
export const medidaAprox = (texto, size) => String(texto).length * size * 0.56

/** Solo el número de la etiqueta: "A-012" -> "Nº 012". Nunca formato de RUN. */
export function numeroDeJuego(etiqueta) {
  const m = /^[A-Z]-(\d{1,4})$/.exec(String(etiqueta || '').trim())
  return m ? `Nº ${m[1].padStart(3, '0')}` : ''
}

/** Achica la letra hasta que quepa en `max`; nunca corta. Devuelve {size, width}. */
export function ajustar(texto, max, medida, size, minimo = 22) {
  let s = size
  while (s > minimo && medida(texto, s) > max) s -= 2
  return { size: s, width: medida(texto, s) }
}

export function layoutCarnet(datos, medida = medidaAprox) {
  const tipo = SUBTITULO[datos.tipo] ? datos.tipo : 'cedula'
  const nombre = String(datos.nombre || '').trim()
  // Con el día delante (Nº 12-11-001): la actividad dura dos días y cada día parte en 001 (Luis, 11-nov-2026).
  const base = numeroDeJuego(datos.etiqueta)
  const numero = base && /^\d{2}-\d{2}$/.test(String(datos.dia || '')) ? base.replace('Nº ', `Nº ${datos.dia}-`) : base
  const inst = String(datos.institucion || '').trim()
  const fecha = String(datos.fecha || '').trim()
  const textos = []
  const add = (id, text, x, y, size, o = {}) => {
    if (!text) return
    const max = o.max ?? W - 2 * 60
    const fit = o.fit ? ajustar(text, max, medida, size, o.minimo) : { size, width: medida(text, size) }
    textos.push({ id, text, x, y, size: fit.size, width: fit.width, max, weight: o.weight ?? 700, align: o.align ?? 'left', color: o.color ?? TINTA })
  }

  const bandas = [
    { id: 'superior', x: 0, y: 0, w: W, h: TOP, color: AZUL },
    { id: 'inferior', x: 0, y: H - BOTTOM, w: W, h: BOTTOM, color: ROJO },
  ]
  // Solo en los documentos de los niños. La credencial lleva la foto de una adulta: es la que podría hacerse pasar por real.
  if (tipo === 'funcionaria') {
    add('titulo', tituloDe(inst), 230, TOP / 2, 78, { color: BLANCO, weight: 800, max: W - 230 - 60, fit: true })
  } else {
    add('pais', PAIS, 230, 50, 46, { color: BLANCO, weight: 700, max: W - 230 - 60, fit: true })
    add('titulo', tituloDe(inst), 230, 116, 66, { color: BLANCO, weight: 800, max: W - 230 - 60, fit: true })
  }
  add('legal', LEGAL, W / 2, H - BOTTOM / 2, 76, { color: BLANCO, weight: 800, align: 'center', max: W - 120, fit: true, minimo: 56 })
  const estrella = { cx: 120, cy: TOP / 2, r: 62, color: BLANCO }

  let foto = null
  const logo = { x: 0, y: 0, w: 100, h: 100 }
  const conFoto = tipo === 'cedula' || tipo === 'funcionaria'
  if (conFoto) {
    foto = { x: 70, y: TOP + 70, w: 525, h: 700, borde: 4 }
    const x = 700
    const ancho = W - 70 - x
    add('sub', SUBTITULO[tipo], x, 232, 40, { weight: 700, color: AZUL, max: ancho, fit: true })
    add('lbl-nombre', 'NOMBRE', x, 300, 36, { color: '#4A5A8A', weight: 600 })
    add('nombre', nombre, x, 385, 118, { max: ancho, fit: true, weight: 800, minimo: 30 })
    add('lbl-numero', 'Nº DE JUEGO', x, 510, 36, { color: '#4A5A8A', weight: 600 })
    add('numero', numero, x, 590, 120, { color: ROJO, weight: 800, max: ancho, fit: true })
    add('lbl-inst', 'INSTITUCIÓN', x, 700, 36, { color: '#4A5A8A', weight: 600 })
    add('institucion', inst, x, 765, 64, { max: ancho, fit: true, minimo: 28 })
    add('fecha', fecha, x, 845, 48, { max: ancho, fit: true, weight: 600, minimo: 26 })
    logo.x = x; logo.y = 905
  } else {
    const c = W / 2
    add('sub', SUBTITULO[tipo], c, 255, 54, { weight: 800, color: AZUL, align: 'center', max: W - 200, fit: true })
    add('lbl-se', 'Se certifica que', c, 360, 62, { weight: 600, align: 'center', color: '#4A5A8A' })
    add('nombre', nombre, c, 505, 170, { align: 'center', weight: 800, max: W - 200, fit: true, minimo: 40 })
    add('frase', FRASE[tipo], c, 650, 70, { align: 'center', weight: 700, max: W - 200, fit: true, minimo: 36 })
    add('numero', numero, c, 770, 60, { align: 'center', color: ROJO, weight: 800 })
    add('institucion', [inst, fecha].filter(Boolean).join(' · '), c, 850, 46, { align: 'center', weight: 600, max: W - 200, fit: true, minimo: 26 })
    logo.x = 560; logo.y = 905
  }
  // Pie: a la derecha del logo, «Colabora CumpleClick» arriba y, debajo, Instagram y la página web con sus íconos.
  const tx = logo.x + logo.w + 24
  add('colabora', 'Colabora CumpleClick', tx, logo.y + 26, 46, { color: AZUL, weight: 700, max: 620 })
  const yRed = logo.y + 78
  const s = 38
  const iconos = [{ tipo: 'instagram', x: tx, y: yRed - s / 2, s }]
  add('instagram', INSTAGRAM, tx + s + 12, yRed, 36, { color: TINTA, weight: 700 })
  const xWeb = tx + s + 12 + medida(INSTAGRAM, 36) + 34
  iconos.push({ tipo: 'web', x: xWeb, y: yRed - s / 2, s })
  add('web', WEB, xWeb + s + 12, yRed, 36, { color: TINTA, weight: 700 })
  return { W, H, tipo, bandas, estrella, foto, logo, iconos, textos, fondo: tipo === 'cedula' ? FONDO_CEDULA : tipo === 'funcionaria' ? null : FONDO_CERTIFICADO, jardin: tipo === 'funcionaria' }
}

// Fondo de la credencial: un jardín dibujado por código. Sin logo ni emblema de ninguna institución.
function dibujarJardin(ctx) {
  const piso = H - BOTTOM
  const g = ctx.createLinearGradient(0, TOP, W, piso)
  g.addColorStop(0, '#FFF6DD'); g.addColorStop(1, '#E6F4E2')
  ctx.fillStyle = g; ctx.fillRect(0, TOP, W, piso - TOP)
  ctx.save()
  ctx.globalAlpha = 0.28; ctx.fillStyle = '#F2B632'
  ctx.beginPath(); ctx.arc(1600, 335, 96, 0, Math.PI * 2); ctx.fill()
  ctx.strokeStyle = '#F2B632'; ctx.lineWidth = 16; ctx.lineCap = 'round'
  for (let i = 0; i < 12; i++) {
    const a = (i * Math.PI) / 6
    ctx.beginPath(); ctx.moveTo(1600 + Math.cos(a) * 124, 335 + Math.sin(a) * 124); ctx.lineTo(1600 + Math.cos(a) * 168, 335 + Math.sin(a) * 168); ctx.stroke()
  }
  ctx.globalAlpha = 0.2; ctx.fillStyle = '#6BB36A'
  ctx.beginPath(); ctx.moveTo(620, piso)
  ctx.bezierCurveTo(900, piso - 190, 1180, piso - 40, 1400, piso - 130)
  ctx.bezierCurveTo(1560, piso - 200, 1700, piso - 120, W, piso - 170)
  ctx.lineTo(W, piso); ctx.closePath(); ctx.fill()
  for (const [x, y, c] of [[1370, 660, '#E8604C'], [1500, 610, '#4A90D9'], [1640, 680, '#E8604C'], [1720, 590, '#F2B632']]) {
    ctx.globalAlpha = 0.26; ctx.fillStyle = c
    for (let i = 0; i < 5; i++) {
      const a = (i * 2 * Math.PI) / 5
      ctx.beginPath(); ctx.arc(x + Math.cos(a) * 26, y + Math.sin(a) * 26, 19, 0, Math.PI * 2); ctx.fill()
    }
    ctx.fillStyle = '#F2B632'; ctx.beginPath(); ctx.arc(x, y, 14, 0, Math.PI * 2); ctx.fill()
  }
  ctx.restore()
}

// Motivos inspirados en el anverso vigente (copihue arriba a la derecha, cóndor y cordillera, degradado tras la foto),
// dibujados por código y muy pálidos. Es decoración: ninguna medida de seguridad ni elemento oficial se imita.
export const FONDO_CEDULA = {
  atras: [[0, 900], [170, 800], [300, 870], [470, 760], [640, 860], [820, 740], [1010, 870], [1180, 770], [1360, 860], [1540, 750], [1690, 840], [1800, 790]],
  frente: [[0, 960], [260, 880], [520, 950], [780, 870], [1060, 955], [1320, 880], [1600, 950], [1800, 900]],
  piso: H - BOTTOM,
  copihue: { cx: 1625, cy: 345, r: 118 },
  condor: { cx: 1490, cy: 640, s: 92 },
}

// Los certificados llevan el mismo paisaje de Chile (Luis, 11-nov-2026): copihue y cóndor corridos a las esquinas para no tapar el texto centrado.
export const FONDO_CERTIFICADO = { ...FONDO_CEDULA, copihue: { cx: 1660, cy: 330, r: 95 }, condor: { cx: 190, cy: 360, s: 70 } }

function dibujarCopihue(ctx, { cx, cy, r }) {
  ctx.save(); ctx.translate(cx, cy); ctx.globalAlpha = 0.2; ctx.fillStyle = ROJO
  for (const a of [-0.42, 0, 0.42]) {
    ctx.save(); ctx.rotate(a); ctx.beginPath(); ctx.moveTo(0, -r * 0.85)
    ctx.bezierCurveTo(r * 0.62, -r * 0.55, r * 0.5, r * 0.55, 0, r)
    ctx.bezierCurveTo(-r * 0.5, r * 0.55, -r * 0.62, -r * 0.55, 0, -r * 0.85); ctx.fill(); ctx.restore()
  }
  ctx.globalAlpha = 0.22; ctx.strokeStyle = '#2E7D4F'; ctx.lineWidth = 9; ctx.beginPath()
  ctx.moveTo(0, -r * 0.82); ctx.bezierCurveTo(r * 0.1, -r * 1.2, r * 0.5, -r * 1.3, r * 0.9, -r * 1.2); ctx.stroke()
  ctx.restore()
}

function dibujarCondor(ctx, { cx, cy, s }) {
  ctx.save(); ctx.translate(cx, cy); ctx.globalAlpha = 0.2; ctx.fillStyle = AZUL; ctx.beginPath(); ctx.moveTo(0, 0)
  ctx.quadraticCurveTo(-s * 0.7, -s * 0.5, -s * 1.5, -s * 0.12); ctx.quadraticCurveTo(-s * 0.75, -s * 0.14, -s * 0.16, s * 0.22)
  ctx.lineTo(0, s * 0.42); ctx.lineTo(s * 0.16, s * 0.22)
  ctx.quadraticCurveTo(s * 0.75, -s * 0.14, s * 1.5, -s * 0.12); ctx.quadraticCurveTo(s * 0.7, -s * 0.5, 0, 0); ctx.fill(); ctx.restore()
}

function dibujarCordillera(ctx, puntos, piso, color, nieve) {
  ctx.fillStyle = color; ctx.beginPath(); ctx.moveTo(puntos[0][0], piso)
  for (const [x, y] of puntos) ctx.lineTo(x, y)
  ctx.lineTo(puntos[puntos.length - 1][0], piso); ctx.closePath(); ctx.fill()
  if (!nieve) return
  ctx.fillStyle = 'rgba(255,255,255,.85)'
  for (let i = 1; i < puntos.length - 1; i++) {
    const [px, py] = puntos[i]; const [ax, ay] = puntos[i - 1]; const [bx, by] = puntos[i + 1]
    if (py >= ay || py >= by) continue
    ctx.beginPath(); ctx.moveTo(px, py); ctx.lineTo(px + (ax - px) * 0.3, py + (ay - py) * 0.3); ctx.lineTo(px + (bx - px) * 0.3, py + (by - py) * 0.3); ctx.closePath(); ctx.fill()
  }
}

function dibujarFondo(ctx, layout) {
  const { W: ancho, fondo, foto } = layout
  const g = ctx.createLinearGradient(0, TOP, ancho, fondo.piso)
  g.addColorStop(0, '#E3EDFF'); g.addColorStop(0.55, '#FFFDF6'); g.addColorStop(1, '#FCE9E7')
  ctx.fillStyle = g; ctx.fillRect(0, TOP, ancho, fondo.piso - TOP)
  dibujarCordillera(ctx, fondo.atras, fondo.piso, 'rgba(0,57,166,.13)', true)
  dibujarCordillera(ctx, fondo.frente, fondo.piso, 'rgba(0,57,166,.09)', false)
  dibujarCopihue(ctx, fondo.copihue)
  dibujarCondor(ctx, fondo.condor)
  // Degradado que protege la foto, como panel suave a su alrededor. Los certificados no llevan foto.
  if (!foto) return
  const m = 34
  const p = ctx.createLinearGradient(0, foto.y - m, 0, foto.y + foto.h + m)
  p.addColorStop(0, 'rgba(0,57,166,.22)'); p.addColorStop(1, 'rgba(213,43,30,.14)')
  ctx.fillStyle = p; ctx.fillRect(foto.x - m, foto.y - m, foto.w + 2 * m, foto.h + 2 * m)
}

function estrellaPath(ctx, cx, cy, r) {
  ctx.beginPath()
  for (let i = 0; i < 10; i++) {
    const a = -Math.PI / 2 + (i * Math.PI) / 5
    const rr = i % 2 ? r * 0.42 : r
    ctx[i ? 'lineTo' : 'moveTo'](cx + Math.cos(a) * rr, cy + Math.sin(a) * rr)
  }
  ctx.closePath()
}

/** Dibuja el layout. `foto` = imagen ya cargada (o null). Devuelve el canvas. */
export function dibujar(canvas, layout, { foto = null, logo = null } = {}) {
  canvas.width = layout.W; canvas.height = layout.H
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#FFFDF6'; ctx.fillRect(0, 0, layout.W, layout.H)
  if (layout.fondo) dibujarFondo(ctx, layout)
  if (layout.jardin) dibujarJardin(ctx)
  // Marco fino azul: se ve de juego y no de documento oficial.
  ctx.strokeStyle = AZUL; ctx.lineWidth = 6; ctx.strokeRect(3, 3, layout.W - 6, layout.H - 6)
  for (const b of layout.bandas) { ctx.fillStyle = b.color; ctx.fillRect(b.x, b.y, b.w, b.h) }
  ctx.fillStyle = layout.estrella.color
  estrellaPath(ctx, layout.estrella.cx, layout.estrella.cy, layout.estrella.r); ctx.fill()
  if (layout.foto) {
    const f = layout.foto
    ctx.fillStyle = AZUL; ctx.fillRect(f.x - f.borde, f.y - f.borde, f.w + 2 * f.borde, f.h + 2 * f.borde)
    ctx.fillStyle = '#E6ECFA'; ctx.fillRect(f.x, f.y, f.w, f.h)
    if (foto) {
      const iw = foto.naturalWidth || foto.width; const ih = foto.naturalHeight || foto.height
      const obj = f.w / f.h
      let sw = iw; let sh = ih
      if (iw / ih > obj) sw = ih * obj; else sh = iw / obj
      ctx.drawImage(foto, (iw - sw) / 2, (ih - sh) / 2, sw, sh, f.x, f.y, f.w, f.h)
    }
  }
  if (logo) ctx.drawImage(logo, layout.logo.x, layout.logo.y, layout.logo.w, layout.logo.h)
  if (typeof Path2D !== 'undefined') {
    for (const i of layout.iconos || []) {
      ctx.save(); ctx.translate(i.x, i.y); ctx.scale(i.s / 256, i.s / 256)
      ctx.fillStyle = AZUL; ctx.fill(new Path2D(ICONO[i.tipo])); ctx.restore()
    }
  }
  ctx.textBaseline = 'middle'
  for (const t of layout.textos) {
    ctx.font = `${t.weight} ${t.size}px "Baloo 2", sans-serif`
    ctx.textAlign = t.align; ctx.fillStyle = t.color
    ctx.fillText(t.text, t.x, t.y)
  }
  return canvas
}

/** Compone el carnet completo y devuelve un data URL JPEG 92. Las fuentes deben estar cargadas (ensureCanvasFonts). */
export async function componer(datos, { fotoSrc = null, base = './' } = {}) {
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  const medida = (texto, size, fam = 'Baloo 2', peso = 800) => {
    ctx.font = `${peso} ${size}px "${fam}", sans-serif`
    return ctx.measureText(texto).width
  }
  // El afiche anuncia con letra de marquesina (Limelight): hay que tenerla cargada antes de medir y dibujar.
  if (datos.tipo === 'cine' && typeof document !== 'undefined' && document.fonts) {
    try { await document.fonts.load('400 100px "Limelight"') } catch { /* sin la fuente cae a Baloo 2, que mide igual de bien */ }
  }
  const [foto, logo] = await Promise.all([
    fotoSrc ? loadImage(fotoSrc).catch(() => null) : null,
    loadImage(new URL(base + 'brand/cumpleclick-mark.svg', document.baseURI).href).catch(() => null),
  ])
  // El afiche de cine (Luis, 13-nov-2026) usa el mismo tamaño, la misma subida y la misma impresión que el carnet.
  if (datos.tipo === 'cine') dibujarAfiche(canvas, layoutAfiche(datos, medida), { foto, logo, iconos: ICONO })
  else dibujar(canvas, layoutCarnet(datos, medida), { foto, logo })
  return conResolucion(canvas.toDataURL('image/jpeg', 0.92))
}

/**
 * Marca el JPEG a 300 ppp (cabecera JFIF). El canvas lo deja sin resolución y Word lo pega a 96 ppp: unos 47 cm de ancho.
 * Con 300 ppp entra a 15,24 x 10,16 cm (6 x 4 pulgadas, el 10x15) y caben dos por hoja carta u oficio (Luis, 11-nov-2026).
 * Si la imagen no trae cabecera JFIF se devuelve igual.
 */
export function conResolucion(dataUrl, ppp = 300) {
  const coma = String(dataUrl).indexOf(',')
  if (coma < 0) return dataUrl
  const bin = atob(dataUrl.slice(coma + 1))
  if (bin.charCodeAt(2) !== 0xff || bin.charCodeAt(3) !== 0xe0 || bin.slice(6, 11) !== 'JFIF ') return dataUrl
  const d = String.fromCharCode(1, (ppp >> 8) & 255, ppp & 255, (ppp >> 8) & 255, ppp & 255)
  return dataUrl.slice(0, coma + 1) + btoa(bin.slice(0, 13) + d + bin.slice(18))
}

/** Nombre del archivo: carnet-A-012.jpg */
export const nombreArchivo = (etiqueta) => `carnet-${String(etiqueta || 'juego').replace(/[^A-Za-z0-9-]/g, '')}.jpg`

export function descargar(src, etiqueta) {
  const a = document.createElement('a')
  a.href = src; a.download = nombreArchivo(etiqueta)
  document.body.appendChild(a); a.click(); a.remove()
}
