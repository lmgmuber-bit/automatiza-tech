"""Arma el sprite SVG de íconos de la landing (`sitio/inc/iconos.svg`) desde Phosphor 2.1.1.

Por qué un sprite y no la fuente de íconos: la fuente completa pesa 147 KB (woff2) más 78 KB de CSS, y la
landing usa unos cincuenta íconos. Con el sprite van solo esos, incrustados en la página, sin pedir nada más
y sin el parpadeo de una fuente que todavía no carga.

No usa librerías: lee el WOFF 1.0 (el mismo sfnt con cada tabla comprimida con zlib), saca de la tabla
`cmap` el glifo de cada código, y convierte sus contornos TrueType (curvas cuadráticas) a trazados SVG.

Uso:
    python scripts/sitio-iconos.py --woff RUTA/Phosphor.woff --css RUTA/style.css

`--woff` y `--css` son los de @phosphor-icons/web 2.1.1, peso regular (licencia MIT). En este equipo hay una
copia en `C:/wamp64/www/quecubre/public/vendor/phosphor/`. Los nombres que se incluyen salen de buscar
`cc_icono('nombre')` en `sitio/**/*.php`: agregar un ícono es usarlo y volver a correr este script.
"""
from __future__ import annotations

import argparse
import re
import struct
import sys
import zlib
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
SITIO = RAIZ / 'sitio'
SALIDA = SITIO / 'inc' / 'iconos.svg'


def leer_woff(ruta: Path) -> dict[str, bytes]:
    datos = ruta.read_bytes()
    if datos[:4] != b'wOFF':
        raise SystemExit(f'{ruta} no es un WOFF 1.0')
    num_tablas = struct.unpack('>H', datos[12:14])[0]
    tablas: dict[str, bytes] = {}
    for i in range(num_tablas):
        base = 44 + i * 20
        tag, offset, comp, orig, _ = struct.unpack('>4sIIII', datos[base:base + 20])
        bloque = datos[offset:offset + comp]
        tablas[tag.decode('latin-1')] = zlib.decompress(bloque) if comp < orig else bloque
    return tablas


def mapa_cmap(cmap: bytes) -> dict[int, int]:
    """Código -> índice de glifo. Soporta los formatos 4 y 12, que son los que traen las fuentes de íconos."""
    n = struct.unpack('>H', cmap[2:4])[0]
    mejor = None
    for i in range(n):
        plat, enc, off = struct.unpack('>HHI', cmap[4 + i * 8:12 + i * 8])
        fmt = struct.unpack('>H', cmap[off:off + 2])[0]
        if fmt == 12 or (fmt == 4 and mejor is None):
            mejor = (fmt, off)
    if mejor is None:
        raise SystemExit('la fuente no trae una tabla cmap de formato 4 o 12')
    fmt, off = mejor
    m: dict[int, int] = {}
    if fmt == 12:
        grupos = struct.unpack('>I', cmap[off + 12:off + 16])[0]
        for g in range(grupos):
            ini, fin, glifo = struct.unpack('>III', cmap[off + 16 + g * 12:off + 28 + g * 12])
            for c in range(ini, fin + 1):
                m[c] = glifo + (c - ini)
        return m
    segx2 = struct.unpack('>H', cmap[off + 6:off + 8])[0]
    seg = segx2 // 2
    fins = struct.unpack(f'>{seg}H', cmap[off + 14:off + 14 + segx2])
    inis = struct.unpack(f'>{seg}H', cmap[off + 16 + segx2:off + 16 + 2 * segx2])
    deltas = struct.unpack(f'>{seg}h', cmap[off + 16 + 2 * segx2:off + 16 + 3 * segx2])
    rango_off = off + 16 + 3 * segx2
    rangos = struct.unpack(f'>{seg}H', cmap[rango_off:rango_off + segx2])
    for s in range(seg):
        for c in range(inis[s], fins[s] + 1):
            if c == 0xFFFF:
                continue
            if rangos[s] == 0:
                g = (c + deltas[s]) & 0xFFFF
            else:
                p = rango_off + s * 2 + rangos[s] + (c - inis[s]) * 2
                g = struct.unpack('>H', cmap[p:p + 2])[0]
                if g:
                    g = (g + deltas[s]) & 0xFFFF
            m[c] = g
    return m


def contornos(glyf: bytes, loca: list[int], indice: int) -> list[list[tuple[int, int, bool]]]:
    ini, fin = loca[indice], loca[indice + 1]
    if fin == ini:
        return []
    g = glyf[ini:fin]
    ncont = struct.unpack('>h', g[0:2])[0]
    if ncont < 0:
        raise SystemExit(f'el glifo {indice} es compuesto; este script no los convierte')
    p = 10
    fines = struct.unpack(f'>{ncont}H', g[p:p + 2 * ncont])
    p += 2 * ncont
    largo_instr = struct.unpack('>H', g[p:p + 2])[0]
    p += 2 + largo_instr
    npts = fines[-1] + 1
    banderas: list[int] = []
    while len(banderas) < npts:
        b = g[p]
        p += 1
        banderas.append(b)
        if b & 8:
            rep = g[p]
            p += 1
            banderas.extend([b] * rep)
    def coords(corto: int, igual: int) -> list[int]:
        nonlocal p
        vals, v = [], 0
        for b in banderas:
            if b & corto:
                d = g[p]
                p += 1
                v += d if b & igual else -d
            elif not b & igual:
                v += struct.unpack('>h', g[p:p + 2])[0]
                p += 2
            vals.append(v)
        return vals
    xs = coords(2, 16)
    ys = coords(4, 32)
    salida, desde = [], 0
    for f in fines:
        salida.append([(xs[i], ys[i], bool(banderas[i] & 1)) for i in range(desde, f + 1)])
        desde = f + 1
    return salida


def a_svg(conts, alto: int) -> str:
    """Contornos cuadráticos -> trazado SVG. El eje Y de la fuente sube; el del SVG baja: y' = alto - y."""
    # Enteros: en una grilla de 1024 unidades, medio punto de error no se ve y el sprite pesa un tercio menos.
    def pt(x, y):
        return f'{round(x)} {round(alto - y)}'
    partes = []
    for c in conts:
        if not c:
            continue
        # Empezar en un punto sobre la curva; si no hay, en el medio de los dos primeros.
        k = next((i for i, q in enumerate(c) if q[2]), None)
        if k is None:
            x0 = (c[0][0] + c[1][0]) / 2
            y0 = (c[0][1] + c[1][1]) / 2
            puntos = c[:] + [c[0]]
            inicio = (x0, y0)
        else:
            puntos = c[k + 1:] + c[:k + 1]
            inicio = (c[k][0], c[k][1])
        d = [f'M{pt(*inicio)}']
        control = None
        for x, y, sobre in puntos:
            if sobre:
                if control is None:
                    d.append(f'L{pt(x, y)}')
                else:
                    d.append(f'Q{pt(*control)} {pt(x, y)}')
                    control = None
            else:
                if control is not None:
                    mx, my = (control[0] + x) / 2, (control[1] + y) / 2
                    d.append(f'Q{pt(*control)} {pt(mx, my)}')
                control = (x, y)
        if control is not None:
            d.append(f'Q{pt(*control)} {pt(*inicio)}')
        d.append('Z')
        partes.append(''.join(d))
    return ''.join(partes)


def usados() -> list[str]:
    nombres: set[str] = set()
    for php in SITIO.rglob('*.php'):
        # Llamadas literales y los datos que se pasan después a cc_icono() (`'icono' => 'nombre'`).
        nombres.update(re.findall(r"(?:cc_icono\(|'icono' => )'([a-z0-9-]+)'", php.read_text(encoding='utf-8')))
    return sorted(nombres)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--woff', required=True, type=Path)
    ap.add_argument('--css', required=True, type=Path)
    args = ap.parse_args()

    css = args.css.read_text(encoding='utf-8')
    codigos = {m[0]: int(m[1], 16) for m in re.findall(r'\.ph\.ph-([a-z0-9-]+):before\s*\{\s*content:\s*"\\([0-9a-f]+)"', css)}
    t = leer_woff(args.woff)
    unidades = struct.unpack('>H', t['head'][18:20])[0]
    formato_loca = struct.unpack('>h', t['head'][50:52])[0]
    nglifos = struct.unpack('>H', t['maxp'][4:6])[0]
    if formato_loca == 0:
        loca = [v * 2 for v in struct.unpack(f'>{nglifos + 1}H', t['loca'][:2 * (nglifos + 1)])]
    else:
        loca = list(struct.unpack(f'>{nglifos + 1}I', t['loca'][:4 * (nglifos + 1)]))
    ascendente = struct.unpack('>h', t['hhea'][4:6])[0]
    cmap = mapa_cmap(t['cmap'])

    nombres = usados()
    faltan = [n for n in nombres if n not in codigos]
    if faltan:
        print('No existen en Phosphor 2.1.1:', ', '.join(faltan), file=sys.stderr)
        return 1

    # El cuadro del ícono es el em entero; en Phosphor el ascendente coincide con unitsPerEm.
    simbolos = []
    for n in nombres:
        d = a_svg(contornos(t['glyf'], loca, cmap[codigos[n]]), ascendente)
        simbolos.append(f'<symbol id="i-{n}" viewBox="0 0 {unidades} {unidades}"><path d="{d}"/></symbol>')
    SALIDA.parent.mkdir(parents=True, exist_ok=True)
    SALIDA.write_text(
        '<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">'
        '<!-- Phosphor Icons 2.1.1 (regular), licencia MIT. Generado por scripts/sitio-iconos.py: no editar a mano. -->'
        + ''.join(simbolos) + '</svg>\n',
        encoding='utf-8',
    )
    print(f'{len(nombres)} íconos, {SALIDA.stat().st_size} bytes -> {SALIDA.relative_to(RAIZ)}')
    print(f'unitsPerEm={unidades} ascendente={ascendente}')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
