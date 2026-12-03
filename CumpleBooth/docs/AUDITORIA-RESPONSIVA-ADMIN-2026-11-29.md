# Auditoría responsiva del panel de administración — 2026-11-29

Pedido de Luis (29-nov-2026): que el panel se vea cómodo y profesional en cualquier dispositivo, y ordenar
«celebraciones» (una temática) frente a «eventos» (varios mundos). Este documento es solo el diagnóstico; no se cambió código.

## Cómo se midió

- Código: `main` en `b861f5d`, servido en local con `php -S` y una base SQLite desechable (6 fiestas y 2 ferias de ejemplo).
- 22 pantallas del panel en cinco anchos: 360, 390, 768, 1024 y 1280 px (110 mediciones, 0 errores), con puppeteer-core y Chrome.
- Por pantalla: desborde horizontal, controles de menos de 40 px de alto, campos con letra menor a 16 px (iOS hace zoom al
  tocarlos), textos de menos de 12 px, dónde termina el menú y alto total de la página. Capturas de página completa a 360, 768 y 1280.
- No se probó en un teléfono ni una tablet reales.

## Lo que está bien

- Ninguna pantalla se desborda hacia el lado en ningún ancho (desborde 0 en las 110 mediciones).
- Todas declaran `meta viewport`.

## Hallazgos

| # | Hallazgo | Evidencia |
|---|---|---|
| 1 | El encabezado y el menú están copiados en cada página y salen distintos | Fin del menú a 360 px: 196 (Contenido), 212 (Agenda), 386, 407, 426, 526, 553, 578 y 666 px según la página. En Agenda y Contenido es una tira que se corta («Temáti…»); en Solicitudes, Datos de la marca, Invitaciones y Perfil del protagonista no hay menú, solo «Volver a fiestas» |
| 2 | En el celular el menú ocupa más de media pantalla antes del contenido | En Fiestas termina en el píxel 526 de 740; en Mensajes, en el 666 |
| 3 | Íconos incompletos y repetidos | Agenda, Ferias, Finanzas y Contenido no tienen ícono en Fiestas; en Ferias y Usuarios ningún ítem lo tiene; el mismo ícono se repite en Fiestas, Solicitudes, Mensajes y Usuarios |
| 4 | La tarjeta de cada fiesta es una pila de 16 botones | A 360 px la lista de 8 fiestas mide 9.441 px (≈ 1.180 px por fiesta). Dos botones son solo ícono, sin texto. Se muestra el slug técnico completo |
| 5 | Los eventos aparecen dentro de «Fiestas» | Cada feria sale como «Feria: …» con una temática ancla (Reino de Hielo) y con botones que no le aplican: Invitaciones, Álbum, Perfil del protagonista, Juegos. También cuenta en «fiestas activas» |
| 6 | Campos que hacen zoom en iPhone | Campos con letra menor a 16 px: 24 en Fiestas, 9 en Invitaciones, 8 en Editar fiesta, 5 en Nueva fiesta y Mensajes, 4 en Álbum |
| 7 | Controles chicos para el dedo | Temáticas: 104 de 118 controles miden menos de 40 px (selector de archivos de 21 px, desplegables de 19 px). Agenda en tablet: 33 de 58. Contenido en tablet: 31 de 52. Botones `.btn` de 36 px |
| 8 | Letra menor a 12 px | 62 textos en Temáticas, 37 en Perfil del protagonista, 11 en Fiestas |
| 9 | Roturas puntuales | Temáticas: el aviso de límites del servidor se parte en cinco columnas angostas en el celular. Perfil del protagonista: el botón fijo «Guardar» tapa la etiqueta «Tipo de evento» |
| 10 | Nombre de la marca mezclado | Títulos de pestaña con «CumpleBooth» en Ajustes, Comprobante, Finanzas, Planes y Mensajes; el resto dice «CumpleClick» |
| 11 | Sin sistema de cortes | `_style.css.php` usa siete anchos distintos (480, 520, 640, 720, 760, 820 y 900 px) y diez páginas suman los suyos |

## Propuesta de orden de trabajo

1. Un solo encabezado y un solo menú para todo el panel, con un ícono por opción (Phosphor 2.1.1) y agrupado en tres bloques.
   En el celular, barra corta con botón «Menú»; en tablet y computador, menú completo.
2. Tarjeta de fiesta con tres acciones a la vista y el resto en «Más». Datos técnicos fuera de la vista.
3. «Fiestas» solo con celebraciones; los eventos en su propia pestaña (ver el reordenamiento celebración/evento).
4. Reglas comunes: campos a 16 px, controles de 44 px, tres cortes (celular, tablet, computador).
5. Roturas puntuales (hallazgo 9) y nombre de la marca (hallazgo 10).

Estado (29-nov-2026): Luis aprobó este orden de trabajo y el nombre «Eventos» con tres tipos (feria o fecha especial, colegio o jardín, empresa). Maqueta del menú, la tarjeta, «Más» y la pestaña Eventos en celular, tablet y computador: https://claude.ai/artifact/AqLE5i77Wz8tN4S9izxkfX (privada, de Luis). Luis aprobó la maqueta, la regla de mundos y el orden de los PR el mismo día. Diseño: `Docs/superpowers/specs/2026-11-29-cumpleclick-panel-responsivo-eventos-design.md`; plan: `Docs/superpowers/plans/2026-11-29-cumpleclick-panel-responsivo-eventos.md`; ticket AT-CUMPLECLICK-029. Todavía no se cambió código del panel. Reparto con la sesión de Navidad: este trabajo cubre `public/admin/**`; las superficies públicas las ve esa sesión.

## Después de la parte A (30-nov-2026)

Misma medición, ahora como prueba del repositorio (`tests/backend/panel-responsivo.cjs`): 21 pantallas a 360, 390, 768,
1024 y 1280 px con Chrome, base SQLite de ejemplo. Quedan fuera Eventos (`ferias.php`) y Álbum (`album.php`), que se migran
en la parte B.

| Hallazgo | Antes | Después |
|---|---|---|
| 1 y 2. Menú distinto por página; ocupa media pantalla | Terminaba entre el píxel 134 y el 734 según la página; cuatro páginas sin menú | Un solo menú; en el celular termina en el píxel 56 en las 19 pantallas medidas |
| 3. Íconos incompletos | Dibujos distintos por página, repetidos | Phosphor 2.1.1, un ícono por opción; ninguna página define íconos propios |
| 4. Tarjeta de 16 botones | Lista de 8 fiestas a 360 px: 9.949 px | 2.391 px; hasta cuatro botones por tarjeta y el resto en «Más» |
| 5. Eventos dentro de «Fiestas» | — | Sin cambio: es la parte B |
| 6. Campos bajo 16 px | 24 en Fiestas, 22 en Invitaciones y otros | 0 |
| 7. Controles bajo 44 px | 104 en Temáticas y otros | 0 |
| 8. Textos bajo 12 px | 62 en Temáticas, 36 en Perfil del protagonista y otros | 0 |
| 9. Roturas puntuales | Aviso de límites en cinco columnas; «Guardar» tapaba una etiqueta | Corregidas |
| 10. «CumpleBooth» en títulos | Cinco páginas | Ninguna |
| 11. Cortes de ancho sueltos | Siete en la hoja común, más los de diez páginas | Dos (768 y 1100 px); dos excepciones a 1099 px comentadas |

Incumplimientos del informe: 169 antes, 0 después (en modo estricto, sin contar las dos páginas de la parte B).
Lo que la medición no cubre y sigue sin probarse está en `docs/FTP-MANIFEST.md`, apartado «No probado» de esta entrega.
