# -*- coding: utf-8 -*-
"""Fondo de foto grupal dibujado sobre la ESCENA DESPEJADA de una temática (29-11-2026, Navidad).

`marco-grupal.py` tapa el marco que ya trae `fondo-sala.jpg` con uno más ancho. En Navidad no sirve: el marco de la
sala es cuadrado, rojo y grueso, y un marco ancho encima dejaba asomar el viejo arriba y abajo (marco doble). Aquí la
base es `fondo-escena.jpg` (la pared libre bajo el arco de globos, la misma escena de Asómate) y el marco se dibuja
con el estilo del de la sala: moldura roja de tres tonos con estrellas doradas. Cero créditos y geometría exacta: el
`frameBox` sale por construcción.

Uso: python marco-grupal-escena.py navidad
Escribe public/themes/<tema>/fondo-grupal.jpg y muestra el frameBox para themes.json (bloque "grupal").
"""
import json
import math
import os
import sys

from PIL import Image, ImageDraw, ImageFilter

AQUI = os.path.dirname(os.path.abspath(__file__))
TEMAS_DIR = os.path.abspath(os.path.join(AQUI, "..", "..", "..", "public", "themes"))

# Por temática: caja exterior del marco en fracciones del lienzo (x0, y0, x1), proporción del hueco, grosor relativo,
# colores (claro, cuerpo, oscuro) y color de las estrellas. Navidad: colores medidos en su fondo-sala.jpg
# (cuerpo ~ (199,31,28), sombra ~ (130,5,0)) y el amarillo de la temática (#F4C542).
ESTILOS = {
    # 5-dic-2026 (Luis): «el marco más grande y, si hay espacio abajo, los personajes». El marco pasa de 742 a 958 px de
    # hueco (69 % -> 89 % del ancho) y en el piso, bajo el mensaje, se paran los seis personajes de la temática.
    # `personajes`: recortes <clave>-cut.png de izquierda a derecha y su escala relativa (los del centro, delante y un
    # poco más grandes). `piso` = fracción del alto donde apoyan los pies; `alto` = alto del más alto, en fracción.
    "navidad": {"caja": (0.02, 0.15, 0.98), "proporcion": 1.5, "grosor": 0.036,
                "colores": ((236, 84, 72), (199, 31, 28), (122, 8, 4)), "estrella": (244, 197, 66),
                "personajes": {"orden": [("reno", 0.86), ("duende", 0.92), ("pascuero", 1.0), ("pascuera", 1.0),
                                         ("nieve", 0.92), ("pinguino", 0.86)],
                               "piso": 0.925, "alto": 0.27, "desde": 0.13, "hasta": 0.99},
                # Nombre nuevo y no el de siempre: el CDN de Hostinger guarda las copias por nombre de archivo.
                "salida": "fondo-grupal-2.jpg"},
    # 5-dic-2026 (Luis): segunda foto de todos de Navidad, con el pesebre. La escena la generó el Motor AT (Qwen-Image,
    # calidad alta, ~US$0,03, un intento) y está en fuentes/pesebre-escena.jpg ya a 1080 x 1920. El marco va entre la
    # estrella de Belén (termina en y ~300) y el techo del establo (empieza en y ~914): proporción 1,75, casi la de la
    # cámara de la tablet acostada (16:9), así se recorta poco del grupo.
    "navidad-pesebre": {"tema": "navidad", "base": "fuentes/pesebre-escena.jpg",
                        "caja": (0.035, 0.155, 0.965), "proporcion": 1.75, "grosor": 0.036,
                        "colores": ((236, 84, 72), (199, 31, 28), (122, 8, 4)), "estrella": (244, 197, 66),
                        "salida": "fondo-pesebre.jpg"},
}


def poner_personajes(im, tema, cfg):
    """Pega los recortes de la temática parados en el piso, en fila y solapados un poco. Los de las puntas van detrás:
    se pegan primero, de afuera hacia adentro. `desde` deja libre la esquina de abajo a la izquierda, donde el kiosco
    pone la marca de agua de CumpleClick."""
    W, H = im.size
    recortes = []
    for clave, esc in cfg["orden"]:
        rc = Image.open(os.path.join(TEMAS_DIR, tema, clave + "-cut.png")).convert("RGBA")
        rc = rc.crop(rc.split()[3].getbbox())
        recortes.append((rc, esc))
    alto_max = max(rc.height for rc, _ in recortes)
    base = H * cfg["alto"] / alto_max
    medidas = [(rc.resize((round(rc.width * base * e), round(rc.height * base * e)), Image.LANCZOS)) for rc, e in recortes]
    x0, x1 = W * cfg["desde"], W * cfg["hasta"]
    # Centros repartidos parejo entre el centro del primero y el del último.
    c0 = x0 + medidas[0].width / 2
    c1 = x1 - medidas[-1].width / 2
    centros = [c0 + (c1 - c0) * k / (len(medidas) - 1) for k in range(len(medidas))]
    piso = round(H * cfg["piso"])
    orden = sorted(range(len(medidas)), key=lambda k: -abs(k - (len(medidas) - 1) / 2))
    sombra = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    ds = ImageDraw.Draw(sombra)
    for k in range(len(medidas)):
        m = medidas[k]
        ds.ellipse([centros[k] - m.width * 0.38, piso - 14, centros[k] + m.width * 0.38, piso + 14], fill=(0, 0, 0, 90))
    im = Image.alpha_composite(im, sombra.filter(ImageFilter.GaussianBlur(10)))
    for k in orden:
        m = medidas[k]
        im.alpha_composite(m, (round(centros[k] - m.width / 2), piso - m.height))
    return im


def estrella(d, cx, cy, r, color):
    pts = []
    for k in range(10):
        ang = -math.pi / 2 + k * math.pi / 5
        rr = r if k % 2 == 0 else r * 0.45
        pts.append((cx + rr * math.cos(ang), cy + rr * math.sin(ang)))
    d.polygon(pts, fill=color)


def moldura(d, caja, colores, grosor):
    """Moldura de tres tonos, igual que en marco-grupal.py: luz arriba-izquierda, cuerpo, sombra abajo-derecha."""
    claro, cuerpo, oscuro = colores
    x0, y0, x1, y1 = caja
    r = grosor * 0.4
    d.rounded_rectangle([x0, y0, x1, y1], radius=r, fill=cuerpo)
    w = max(3, grosor // 6)
    d.line([(x0 + r, y0 + 3), (x1 - r, y0 + 3)], fill=claro, width=w)
    d.line([(x0 + 3, y0 + r), (x0 + 3, y1 - r)], fill=claro, width=w)
    d.line([(x0 + r, y1 - 3), (x1 - r, y1 - 3)], fill=oscuro, width=w)
    d.line([(x1 - 3, y0 + r), (x1 - 3, y1 - r)], fill=oscuro, width=w)
    # Filete interior oscuro, para que el hueco tenga borde, como el marco de la sala.
    d.rectangle([x0 + grosor - w, y0 + grosor - w, x1 - grosor + w, y1 - grosor + w], outline=oscuro, width=w)


def fondo_grupal(clave):
    est = ESTILOS[clave]
    tema = est.get("tema", clave)
    base = os.path.join(AQUI, est["base"]) if est.get("base") else os.path.join(TEMAS_DIR, tema, "fondo-escena.jpg")
    im = Image.open(base).convert("RGB")
    W, H = im.size
    fx0, fy0, fx1 = est["caja"]
    x0, x1 = round(W * fx0), round(W * fx1)
    grosor = round(W * est["grosor"])
    ab_int = (x1 - x0) - 2 * grosor
    al_int = round(ab_int / est["proporcion"])
    y0 = round(H * fy0)
    y1 = y0 + al_int + 2 * grosor

    sombra = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    ImageDraw.Draw(sombra).rounded_rectangle([x0 + 10, y0 + 16, x1 + 10, y1 + 16], radius=grosor * 0.4, fill=(0, 0, 0, 110))
    im = Image.alpha_composite(im.convert("RGBA"), sombra.filter(ImageFilter.GaussianBlur(grosor * 0.5)))

    capa = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    d = ImageDraw.Draw(capa)
    moldura(d, (x0, y0, x1, y1), est["colores"], grosor)
    # Estrellas doradas sobre la moldura, repartidas como en el marco de la sala.
    r = grosor * 0.28
    n = 7
    for k in range(n):
        x = x0 + grosor / 2 + (x1 - x0 - grosor) * k / (n - 1)
        estrella(d, x, y0 + grosor / 2, r, est["estrella"])
        estrella(d, x, y1 - grosor / 2, r, est["estrella"])
    for k in range(1, 4):
        y = y0 + grosor / 2 + (y1 - y0 - grosor) * k / 4
        estrella(d, x0 + grosor / 2, y, r, est["estrella"])
        estrella(d, x1 - grosor / 2, y, r, est["estrella"])
    # El hueco: blanco liso, que es lo que el kiosco espera para pegar la foto.
    d.rectangle([x0 + grosor, y0 + grosor, x1 - grosor - 1, y1 - grosor - 1], fill=(255, 255, 255, 255))
    im = Image.alpha_composite(im, capa)
    if est.get("personajes"):
        im = poner_personajes(im, tema, est["personajes"])
    im = im.convert("RGB")

    caja = {"x": round((x0 + grosor) / W, 4), "y": round((y0 + grosor) / H, 4),
            "w": round(ab_int / W, 4), "h": round(al_int / H, 4)}
    return im, caja, (ab_int, al_int)


if __name__ == "__main__":
    for tema in sys.argv[1:] or list(ESTILOS):
        im, caja, (ai, hi) = fondo_grupal(tema)
        ruta = os.path.join(TEMAS_DIR, ESTILOS[tema].get("tema", tema), ESTILOS[tema].get("salida", "fondo-grupal.jpg"))
        im.save(ruta, "JPEG", quality=90, optimize=True)
        print("%s: hueco %d x %d px (%.0f%% del ancho, %.2f:1) -> %s" % (tema, ai, hi, 100 * ai / im.width, ai / hi, ruta))
        print('  "grupal": {"fondo": "%s", "frameBox": %s}' % (os.path.basename(ruta), json.dumps(caja)))
