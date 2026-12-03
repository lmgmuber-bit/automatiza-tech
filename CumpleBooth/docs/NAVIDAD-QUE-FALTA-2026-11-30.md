# Navidad del Viejito Pascuero: qué está listo y qué falta para venderla (30-nov-2026)

Análisis pedido por Luis el 29-nov («haz esta búsqueda exhaustiva, este análisis intenso y ve qué más hace falta»). Método:
buscar cada lugar del código donde se registró la temática más reciente (Casa de Muñecas) y la temática completa de
referencia (Spidey), y revisar si Navidad está ahí; más el recorrido completo en local (kiosco, evento, invitación, juego
y landing) con capturas en `Documents/AT-Informes/CumpleClick/2026-11-29-tematica-navidad-evidencias/`.

Rama `claude/tematica-navidad`, PR lmgmuber-bit/automatiza-tech#151 (borrador). Ticket `Docs/ORCHESTRATION/AT-CUMPLECLICK-028.yaml`.

## Listo en el PR (verificado en local)

| Pieza | Dónde | Cómo se verificó |
|---|---|---|
| Temática en el kiosco: seis personajes, bienvenida, saludos y despedida (voz Matilda v3), ruleta, rompecabezas, juegos | `themes.json`, `themes/navidad/` | Recorrido en el navegador; `feria-marcos` saca foto de Navidad con encaje medido |
| Marco grande (foto de 711 px sobre 1080) | `frameBox` | Prueba que exige 650 px o más |
| Asómate con el grupo pisando el piso de la escena | `asomate`, `lib.php`, `App.jsx` | Prueba de cuerpos, huecos y suelo; pantalla de elección revisada |
| El Show 3D con escenario propio «El Show de Navidad» (plan Full) | `fullGame`, `StageConcert3D.jsx`, `themeFlow.js`, `lib.php` | Recorrido con Chrome hasta el show en juego |
| Foto grupal con marco rojo dibujado por código | `grupal`, `fondo-grupal.jpg` | Foto grupal compuesta con cámara falsa |
| Fondo propio en el selector y el kiosco de un evento, y banderines con sus colores | `src/feria/fondo.js`, `lib.ferias.php` | Capturas del evento; foto con banderines rojo, verde y amarillo |
| Invitación propia: datos dentro del marco rojo y recorrido de seis saludos y despedida | `event-profile-presets.json`, `invitacion.php` | Invitación sembrada y abierta en celular; prueba del centro del texto |
| Tarjeta en «Elige tu mundo» de la landing | `sitio/index.php`, `sitio/assets/img/mundo-navidad*` | Grilla 4 + 3 en escritorio, carrusel en celular |

## Falta (en orden de importancia para diciembre)

| # | Qué | Por qué importa | Quién / cómo | Costo |
|---|---|---|---|---|
| 1 | **Mezclar `lib.ferias.php` con el PR #152** (Registro Civil y Cine Retro, en PROD y no en `main`) y rehacer el build | Sin esto, subir el PR rompe las ferias 3 y 4 | Orden aprobado por Luis: #152 primero, #151 después; luego se rehace la mezcla contra `main` | 0 |
| 2 | ~~Música~~ **Resuelta el 3-dic** | Luis eligió la caja musical | `themes/navidad/musica-fondo.mp3`: «Christmas tree music box» (shaunlolz, Freesound 328652, CC0 1.0), mid-side decodificado a estéreo y nivelado a −18,8 LUFS | 0 |
| 3 | **El chatbot del sitio no conoce Navidad** | La regla del proyecto: si el sitio cambia temáticas, el prompt del agente en n8n también. El formulario ya ofrece «Navidad» como tipo de evento | **OK de Luis el 30-nov**: el cambio en n8n (PROD) se aplica el mismo día en que suba la tarjeta de la landing, lo aplica Confeti, dueña del flujo, con el texto y las pruebas de `CHATBOT-NAVIDAD-2026-11-30.md`. El bot no da precio de Navidad: deriva a WhatsApp | 0 |
| 4 | ~~Precio de Navidad~~ **Resuelto el 30-nov** | Luis decidió no publicar precio: lo da él por privado | Ni el sitio, ni la tarjeta, ni el bot muestran un precio de Navidad | — |
| 5 | **Revisión B de Codex del último ciclo** (El Show, foto grupal, invitación, landing) | Método del piloto | Codex por cargos | 0 (plan de Codex) |
| 6 | **OK de Luis para mergear y desplegar** | Gate | Luis | — |
| 7 | **Tablet física con un niño** | Asómate con cámara real, marco grande y el acento de las voces solo se ven ahí | Luis o el operador en la próxima fiesta | 0 |
| 8 | **Modo adulto «Foto con el Viejito Pascuero»** (para el actor del colegio) | Está en la rama local `claude/cumpleclick-sdd`, sin push | Decisión de Luis: cuándo se ofrece | 0 |
| 9 | **Eventos escolares** (cursos, lista de autorizados, tipo de evento) | Ticket 024; la parte de tipo de evento va en la parte B del AT-CUMPLECLICK-029 de Confeti | Confeti, después de #152 y #151 | 0 |

## Opcional (no bloquea la venta)

- Música propia para el álbum (`musica-album.mp3`), como en Hielo.
- Carteles de marca A4 con Navidad en la lista de temáticas (`design/generadores/arte/carteles.py`).
- Juego 3D propio de Navidad: hoy el menú de juegos ofrece tres juegos a Hielo y a Spidey, y uno a Héroes (según `CLAUDE.md`, conteo del 12-sep).
- Intro de la invitación con el nombre (como `intro-fiesta-<slug>.mp4` de Casa de Muñecas): costaría créditos.
- La lámina de la invitación en celular: el arreglo general va en el PR #153 (marco de 180 a 300 px: mínimos de 10 y 10,5 px; Navidad mide 197 px a 360).

## Lo que no se pudo verificar

- Cómo suena la música elegida en la tablet (no la escuchamos).
- El prompt actual del chatbot en n8n (no se leyó para no exponer configuración; se asume que no menciona Navidad porque la temática no estaba en el sitio).
- Si un colegio aceptará la cabina con la tablet acostada para la foto grupal (supuesto del 12-sep).
