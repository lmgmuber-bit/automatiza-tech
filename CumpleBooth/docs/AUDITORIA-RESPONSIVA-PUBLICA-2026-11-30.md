# Auditoría responsiva de las superficies públicas en celular (29 y 30-nov-2026)

Pedido de Luis (29-nov): «corrige todo lo de diseño, lo responsivo; hay temas que no están del todo responsivos, en celular
no se ve bien». Reparto con Confeti (sesión principal): el panel admin y el orden eventos/cumpleaños los lleva Confeti
(`docs/AUDITORIA-RESPONSIVA-ADMIN-2026-11-29.md`, rama `claude/eventos-y-responsivo`); las superficies públicas, aquí. La
landing (`sitio/`) va por una propuesta de rediseño aparte, en `Documents/AT-Informes/CumpleClick/2026-11-30-propuesta-rediseno-sitio/`
(fuera del repo).

Rama `claude/cumpleclick-celular` desde `main` (`b861f5d`). Ticket: el mismo del piloto que corresponda cuando Luis lo
asigne; cargos: Lienzo (CSS), Centinela (barrido y pruebas). Hecho por el orquestador Claude («Confeti · temática Navidad»);
los cargos nativos no se convocaron (NOT_RUN como cargo). Revisión B de Codex: pendiente.

## Método

1. Servidor local (PHP 8.5 + build de Vite de la rama) con base SQLite temporal y datos ficticios: una invitación publicada
   por temática (`scripts/seed-revision-local.php`: 14 casos en `main`, 18 con los que suma la rama de Navidad), una fiesta por temática para el kiosco,
   un evento de prueba para el selector y enlaces firmados de manual, asistencia, álbum y aportes.
2. `scripts/responsivo/barrido.cjs`: abre cada pantalla a 360, 390, 430 y 768 px (Chrome con perfil de celular) y mide
   desborde horizontal, elementos que se salen sin estar recortados, controles de menos de 36 px y textos de menos de 12 px,
   con captura de pantalla y de página entera (recorriéndola, para que aparezcan las secciones que se revelan al bajar).
3. `scripts/responsivo/lamina.cjs`: mide la lámina de cada invitación (`.inv-plate`): ancho, tamaño de cada línea visible y
   si algo se sale del marco.
4. Revisión visual de las capturas: las cifras no bastan (ninguna pantalla se desbordaba y aun así había texto ilegible).

## Hallazgos y arreglos

| # | Superficie | Hallazgo (medido a 360 px) | Arreglo | Después |
|---|---|---|---|---|
| 1 | Invitación, lámina | El marco pintado mide 112 a 223 px de ancho; la frase, la fecha y el lugar quedaban en 6,4 a 8,7 px (Carreras, K-Pop, Familia Canina, Tropical, Hielo, baby shower) | `invitation.css`: con el marco de menos de 180 px, la frase sube a 10,5 px como mínimo y la fecha y el lugar se ocultan dentro del marco (están en grande justo debajo, en «Cuándo / Dónde»); de 180 a 300 px, mínimos de 10 y 10,5 px. La imagen que se descarga la arma el servidor y no cambia | K-Pop, Familia Canina y Tropical: 6,4 → 10,5 px; Carreras: 6,7 / 8,7 → 10 / 10,5 px; nada se sale del marco en ninguna temática |
| 2 | Invitación baby shower | Etiquetas del contador del inicio en 9,6 px; contador dentro de la lámina en 9 px | `.inv-hero-count-label` con piso de .72rem; contador de la lámina con piso de .64rem | 9,6 → 11,5 px |
| 3 | Invitación baby shower | Botón «Yo lo regalo» de 35 px de alto | `min-height: 44px` | 44 px |
| 4 | Regalos y predicciones de los papás | 21 controles de 32 a 34 px («Guardar», «Subir», «Bajar», pestañas) | `.mini` y `.otra-pantalla` con alto mínimo de 40 px | 21 → 0 |
| 5 | Manual de la fiesta | La tabla de datos se salía por la derecha (el correo no se cortaba) y el margen de celular no se aplicaba (la regla base lo pisaba) | `overflow-wrap:anywhere` en los valores y la regla de celular después de la base | Margen de 20 px a cada lado |

Totales a 360 px en las 28 pantallas medidas: controles de menos de 36 px, 65 → 15 (queda en cada invitación el enlace de
texto «AutomatizaTech» del pie, que como enlace dentro de un texto está exento en WCAG 2.5.8); textos de menos de 12 px,
159 → 129 (casi todos entre 11,5 y 11,8 px).

## Lo que se miró y está bien

Desborde horizontal: 0 en todas las pantallas y anchos. Selector de evento, menú de juegos (`juego/index.html`),
asistencia de los papás, estados del álbum («todavía no publicado») y de aportes («recepción cerrada»).

## Lo que queda (no se arregló aquí)

- **Kiosco en celular:** está pensado para la tablet. En un teléfono de 360 px el lienzo 9:16 deja franjas arriba y abajo y
  el «¡A celebrar!» de la bienvenida queda en 9,4 px. Si se quiere usar en teléfono, es un trabajo aparte.
- **Galería con fotos, álbum con contenido y subida de aportes abierta:** la base local no tenía fotos ni la recepción
  abierta (el script de demo de baby shower usa SQL de MySQL y falla con SQLite). Falta revisarlas con contenido.
- **Landing:** va en la propuesta de rediseño (Lienzo con Fable).
- **Teléfono físico:** todo es Chrome emulado.

## Para subir (lista FTP; nada desplegado)

| Orden | Clase | Local | PROD (dentro de `public_html/`) |
|---|---|---|---|
| 1 | OBLIGATORIO | `CumpleBooth/public/assets/invitation.css` | `app/assets/invitation.css` |
| 2 | OBLIGATORIO | `CumpleBooth/public/regalos-papas.php`, `CumpleBooth/public/predicciones.php` | `app/regalos-papas.php`, `app/predicciones.php` |
| 3 | OBLIGATORIO | `CumpleBooth/public/lib.manual.php` | `app/lib.manual.php` |

Sin build ni migración. Antes, cotejar por sha256 que los cuatro archivos de PROD sean los de `main`; respaldarlos en
`~/respaldos/`. No subir `tests/`, `docs/` ni `scripts/responsivo/`.
