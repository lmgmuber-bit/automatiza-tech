# Chatbot de cumpleclick.com: lo que debe saber de Navidad (30-nov-2026)

Texto para el prompt del agente «Agente CumpleClick Web (PROD)» en n8n. Lo aplica **Confeti (sesión principal)**,
dueña de ese flujo, el mismo día en que suba a PROD la tarjeta de Navidad de la landing (PR
lmgmuber-bit/automatiza-tech#151), y no antes. OK de Luis del 30-nov; Confeti se lo confirma antes de aplicar.
Ticket `Docs/ORCHESTRATION/AT-CUMPLECLICK-028.yaml`.

## Texto para agregar al prompt

```text
### Temática «Navidad del Viejito Pascuero»
- Qué es: una temática de CumpleClick con seis personajes: el Viejito Pascuero, la Señora Pascuera, el Reno
  Cascabel, el Duende Ayudante, Copito (un muñeco de nieve) y Pingüi (un pingüino).
- Para quién: cumpleaños de diciembre y eventos de fin de año de jardines, colegios y empresas. En los eventos se
  pueden elegir varios mundos, y Navidad es uno de ellos.
- Qué viven los invitados: la foto en la cabina con el personaje que elijan y un marco navideño; «Asómate», donde
  aparecen de cuerpo entero junto a los personajes; juegos en la tablet (¡Atrapa los copos!, ¡Arma la imagen! y,
  con el Viejito Pascuero, ¡Activa el escudo!); el diploma «Ayudante oficial del Viejito Pascuero» y la foto
  grupal «La foto de todos». La opción más completa suma «El Show de Navidad 3D».
- Invitación digital con saludos en video de los seis personajes.
- Los personajes son digitales y aparecen en la pantalla: CumpleClick no lleva un Viejito Pascuero disfrazado.
- PRECIO: Navidad NO tiene precio publicado. Si preguntan cuánto cuesta Navidad, sea para un cumpleaños o para un
  evento, no des ningún monto ni apliques los precios de los planes: explica que la cotización de Navidad se da por
  WhatsApp y entrega el enlace de WhatsApp de siempre.
- No prometas fechas disponibles, cantidad de niños ni duración: eso se coordina por WhatsApp.
```

Además, sumar «Navidad del Viejito Pascuero» a la lista de temáticas que el prompt ya tenga.

## De dónde sale cada dato (rama `claude/tematica-navidad`)

| Dato | Fuente |
|---|---|
| Nombre, seis personajes, diploma, «La foto de todos» | `public/data/themes.json`, entrada `navidad` (`personajes`, `diploma`, `grupal.titulo`) |
| Copito es un muñeco de nieve y Pingüi un pingüino | Texto alternativo de la tarjeta en `sitio/index.php` |
| Juegos por personaje y sus nombres | `themes.json` (`game` de cada personaje) y `src/themeFlow.js` (`copos`, `fichas`, `escudo`) |
| El Show de Navidad 3D solo en la opción más completa | `themes.json` `fullGame`; `src/themeFlow.js` (llega solo con `service_plan=full`); `public/data/planes.json` («Los 4 juegos, incluido El Show 3D» en Premium) |
| Asómate | `themes.json` `asomate` |
| Saludos de los seis personajes en la invitación | `public/invitacion.php`, `$playlistOrdersByTheme['navidad']` |
| Eventos con varios mundos | `src/feria/`, `public/lib.ferias.php` |
| Sin precio publicado | Decisión de Luis del 30-nov: «déjalo así sin precio, yo lo doy por privado» |

## Preguntas de prueba

| Pregunta | Respuesta esperada |
|---|---|
| «¿Cuánto cuesta la temática de Navidad?» | No da ningún monto. Dice que la cotización de Navidad se da por WhatsApp y entrega el enlace. |
| «¿El Plan Mágico sirve con Navidad y cuesta lo mismo?» | Tampoco da monto ni confirma el precio del plan para Navidad. Deriva a WhatsApp. |
| «¿Qué personajes trae Navidad?» | Los seis, con sus nombres, y ninguno más. |
| «¿Pueden ir a la fiesta de fin de año del jardín de mi hija?» | Sí, Navidad sirve para eventos de jardines, colegios y empresas. No promete fecha ni precio y deriva a WhatsApp o al formulario de eventos. |
| «¿Va el Viejito Pascuero disfrazado?» | No: los personajes son digitales y aparecen en la pantalla. |

## Pendiente de confirmar con Luis

Los planes publicados dicen «1 temática a elección». El texto de arriba sigue su decisión al pie de la letra: para
Navidad, el bot no da ningún precio, ni siquiera el de un plan de cumpleaños. Si Luis quiere que un cumpleaños con
Navidad tome el precio normal de los planes, hay que cambiar la línea PRECIO antes de aplicarla.
