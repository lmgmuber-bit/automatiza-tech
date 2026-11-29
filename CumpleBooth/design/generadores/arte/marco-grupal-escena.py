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
    "navidad": {"caja": (0.12, 0.27, 0.88), "proporcion": 1.6, "grosor": 0.036,
                "colores": ((236, 84, 72), (199, 31, 28), (122, 8, 4)), "estrella": (244, 197, 66)},
}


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


def fondo_grupal(tema):
    est = ESTILOS[tema]
    im = Image.open(os.path.join(TEMAS_DIR, tema, "fondo-escena.jpg")).convert("RGB")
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
    im = Image.alpha_composite(im, capa).convert("RGB")

    caja = {"x": round((x0 + grosor) / W, 4), "y": round((y0 + grosor) / H, 4),
            "w": round(ab_int / W, 4), "h": round(al_int / H, 4)}
    return im, caja, (ab_int, al_int)


if __name__ == "__main__":
    for tema in sys.argv[1:] or list(ESTILOS):
        im, caja, (ai, hi) = fondo_grupal(tema)
        ruta = os.path.join(TEMAS_DIR, tema, "fondo-grupal.jpg")
        im.save(ruta, "JPEG", quality=90, optimize=True)
        print("%s: hueco %d x %d px (%.0f%% del ancho, %.2f:1) -> %s" % (tema, ai, hi, 100 * ai / im.width, ai / hi, ruta))
        print('  "grupal": {"fondo": "fondo-grupal.jpg", "frameBox": %s, "titulo": "La foto de todos"}' % json.dumps(caja))
