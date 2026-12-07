# Registro Civil del Jardín: simulacro con tótem y cabina de carnet

Pedido de Luis, 9-nov-2026. Ticket `AT-CUMPLECLICK-027`. Este repositorio es público: ningún nombre de jardín, niño, apoderado, dirección ni enlace real va en código, pruebas, commits o documentos.

## Para qué es

Una actividad de jardín infantil donde 20 a 25 niños simulan sacar la cédula. Una tablet hace de tótem y otra de módulo con cámara. El niño se va con un carnet en pantalla y, si los apoderados lo compran ($1.000 la hoja), impreso como recuerdo para la nevera. CumpleClick aparece como colaborador.

## No objetivos y límites

- **No se usa el logo del Gobierno de Chile ni se replica la cédula real.** El carnet dice que es de juego, mide 10×15 cm y no lleva RUN, código de barras, zona legible por máquina ni elementos de seguridad. Por pedido de Luis la cédula de los niños toma motivos generales del anverso vigente (ver el final). Agregar logo, escudo o cualquiera de esos elementos exige autorización escrita del Registro Civil.
- No hay QR ni enlace público al carnet de un niño.
- No se indexa: `noindex,nofollow`. Superficie pública SEO: NOT_APPLICABLE, es una herramienta de evento.
- No se toca el kiosco de fiestas (`src/App.jsx`), ni `upload.php`, ni la columna de `cc_parties`.

## Recorrido

**Tótem (tablet 1, `registro.html?f=<slug>&k=<clave>&p=totem`).** Pantalla de reposo con «Bienvenidos al Registro Civil del Jardín», el número que se está llamando y cuántos esperan. Tocar «Sacar número» → elegir trámite → escribir el nombre con ayuda de un adulto → número grande en pantalla (por ejemplo `A-012`) y cuántos hay delante → a los 10 s vuelve al reposo. Suena un aviso cuando cambia el número llamado.

**Cabina (tablet 2, `...&p=cabina`).** La tía o Luis ve la fila con nombres y toca «Llamar siguiente». Pantalla «Validar atención»: nombre corregible y casilla obligatoria «El apoderado autorizó la foto». Si el niño no está, «No se presentó». Validado: cámara con cuenta regresiva de 3 → revisar (repetir o aceptar) → carnet en pantalla → «Imprimir» (10×15, Selphy), «Descargar» (JPG, para pegarlo en Word) y «Siguiente».

## Trámites

| Código | En el tótem | Letra | Documento |
|---|---|---|---|
| `cedula` | Cédula de identidad | A | Carnet con foto |
| `nacimiento` | Partida de nacimiento | B | «Se certifica que … nació para jugar, aprender y soñar», sin fecha de nacimiento ni otro dato |
| `amistad` | Certificado de amistad | C | «Se certifica que … es una gran amistad en este jardín» |

Decisión de Confeti: el «otro trámite» es el certificado de amistad, y la partida no pide fecha de nacimiento para no recoger un dato más de un menor.

## Reutilización

El evento es una **feria** de `admin/ferias.php` (`retencion_dias` 7, un mundo infantil marcado, el que sea). De ahí salen el número (`cb_feria_reservar_numero`), el nombre en `cc_feria_fotos`, la galería con búsqueda y la reimpresión 10×15 del admin. `Camera.jsx`, `fullscreen.jsx` y `ensureCanvasFonts` se importan tal cual.

## Datos

Migración `029_registro_turnos` (solo crea una tabla, reversible con `.down`):

`cc_registro_turnos`: `id`, `feria_id` (FK cc_ferias CASCADE), `feria_foto_id` UNIQUE (FK cc_feria_fotos CASCADE), `tramite` VARCHAR(16), `estado` VARCHAR(16) (`espera`, `llamado`, `atencion`, `emitido`, `ausente`), `autorizado_at` DATETIME NULL, `created_at`, `updated_at`. Índice (`feria_id`, `estado`). Sin nombres: el nombre vive en `cc_feria_fotos.nombre`.

## Contrato `public/registro-api.php`

JSON, `Cache-Control: no-store`. Toda llamada lleva `f` (slug) y `k`. `k` = primeros 32 hex de `cb_hmac(slug, 'registro-civil')`, comparados con `hash_equals`. Feria inexistente, cerrada o clave mala: 404 `no_disponible`. Rate limit con `cb_rate_limit` por feria e identidad, holgado para dos tablets con sondeo cada 2 s.

`GET ?f&k&pantalla=totem|cabina` →
```json
{"ok":true,
 "evento":{"nombre":"","organizador":"","fecha_texto":""},
 "llamando":{"turno":7,"etiqueta":"A-012","tramite":"cedula","estado":"llamado","nombre":"Sofía"},
 "fila":[{"turno":8,"etiqueta":"A-013","tramite":"cedula","nombre":"Tomás"}],
 "en_espera":3,"emitidos":9}
```
`llamando` es `null` si no hay turno en `llamado` o `atencion`. `nombre` solo aparece con `pantalla=cabina`; en el tótem esas claves no van. `fila` en orden de número, máximo 30.

`POST` JSON con `accion`:

| accion | Datos extra | Efecto y respuesta |
|---|---|---|
| `sacar` | `tramite`, `nombre` | Nombre obligatorio tras `cb_feria_limpiar_nombre`. Reserva número, crea turno `espera`. `{ok,turno,etiqueta,delante}` |
| `llamar` | — | Si ya hay uno en `llamado`/`atencion` lo devuelve; si no, pasa el menor en `espera` a `llamado` con escritura condicional. `{ok,llamando}` (`null` si la fila está vacía) |
| `validar` | `turno`, `nombre`, `autoriza:true` | Sin `autoriza===true`: 422 `falta_autorizacion`. Guarda nombre y `autorizado_at`, estado `atencion`. `{ok}` |
| `ausente` | `turno` | De `llamado`/`atencion` a `ausente`. `{ok}` |
| `emitir` | `turno`, `foto` (token de `ver.php?t=`) | Exige `atencion` y `autorizado_at`. Liga la foto a `cc_feria_fotos` verificando que sea de la fiesta. Estado `emitido`. `{ok}` |

Errores: `{ok:false,error}` con 400, 404, 409 `estado_invalido`, 422, 429 con `Retry-After`, 503. Nunca se filtra el mensaje de PDO.

La subida usa `upload.php` sin cambios (`party`, `name`, `image`), sin `feria_reserva`, y `emitir` hace la unión. La letra de la etiqueta sale de `tramite`; los dígitos son `numero` con tres cifras, los mismos del `F-012` de la galería del admin.

## Enlaces en el admin

En `admin/ferias.php`, cada feria con la migración aplicada muestra «Tótem» y «Cabina» con sus enlaces completos y botón copiar. La página ya pasa por `_acceso.php`.

## Carnet

`src/registro/carnet.js`: lienzo 1800×1200 (10×15 horizontal), JPEG 92. La distribución es una función pura probada (`layoutCarnet`). Franja superior azul `#0039A6` con estrella blanca y «REGISTRO CIVIL DEL JARDÍN»; foto 3:4 a la izquierda recortada al centro; a la derecha Nombre, Nº de juego (`Nº 012`, nunca formato RUN), institución (`evento.organizador` o `evento.nombre`) y fecha; franja inferior roja `#D52B1E` con «DOCUMENTO DE JUEGO · SIN VALIDEZ LEGAL» en letra grande; logo real `brand/cumpleclick-mark.svg` con «Colabora CumpleClick». Nombre largo: la letra se achica, no se corta. Los certificados usan el mismo lienzo y las mismas franjas, sin foto.

Imprimir: área de impresión con `@page { size: 148mm 100mm; margin: 0 }`. Descargar: `carnet-A-012.jpg`. No se descarga solo.

## Privacidad

Fotos de menores, Ley 19.628 y Ley 21.719 (rige desde el 1-dic-2026). La autorización es por niño y la registra la casilla, pero no reemplaza el permiso escrito del apoderado, que el jardín debe reunir antes.

**Borrado a los 7 días.** `scripts/retention.php` tiene un corte general de 30 días que anonimizaría todas las fiestas antiguas; no hay registro de que esté programado en PROD. Por eso va un script propio `scripts/registro-borrar-vencidos.php`: dry-run por defecto, `--apply` para ejecutar, solo actúa sobre ferias con turnos cuya `fecha + retencion_dias` venció: borra los archivos, marca `cc_photos.deleted_at`, deja `cc_feria_fotos.nombre` vacío y elimina los turnos. Se programa a diario en hPanel. Las copias descargadas en la tablet o el PC las borra quien las bajó.

## Interfaz

Azul, rojo y blanco, Baloo 2, botones enormes para tablet vertical. Íconos Phosphor 2.1.1 como SVG en línea, una sola familia, `aria-hidden` los decorativos y `aria-label` si el botón solo tiene ícono. Sin internet o con error de red: aviso visible y reintento, sin perder la foto ya tomada. Sondeo cada 2 s, en pausa con la pestaña oculta. Pantalla encendida con `wakeLock` si existe.

## Documentación de entrega

Pieza chica. Aplica: guía de uso de una página y evidencias de la prueba local. NO APLICA, por ser una herramienta de un evento sobre módulos ya documentados: manuales técnicos separados, diagramas y diccionario, salvo la tabla descrita aquí.

## Fuera de esta versión

Voz que anuncie el número, lista precargada de niños, hoja A4 con varios carnets.

## Lista cerrada y voz del tótem (9-nov-2026)

Pedido de Luis después de ver la primera versión. Manda sobre todo lo anterior donde difiera.

- **Lista.** El admin pega en la feria una lista de niños y otra de funcionarias (`cc_registro_personas`, migración 030). Un nombre largo o repetido se rechaza, no se corta. El tótem muestra los niños disponibles para el trámite elegido; la cabina, las funcionarias. Sigue habiendo un camino para escribir un nombre fuera de la lista.
- **Un nombre, un trámite.** `UNIQUE(persona_id, tramite)` impide sacar dos veces el mismo trámite con el mismo nombre. «No se presentó» suelta el enlace y el nombre vuelve a la lista.
- **Voz.** Al cambiar el número llamado, el tótem emite el aviso sonoro y dice «Atención. Número A, cero, cero, uno. Nombre. Pasar al módulo uno.» con `speechSynthesis`, la voz de la propia tablet. La página no envía el texto a ningún servidor; lo que haga el motor de voz del sistema no se verificó en la tablet. El navegador exige un toque previo: de ahí el botón «Activar sonido», que después pasa a «Repetir llamado». Niños en módulo 1, funcionarias en módulo 2; la numeración de módulos fue decisión de Confeti.
- **Cambia una regla de privacidad.** La clave de tótem ahora recibe, solo el día de la feria, el nombre del llamado y, a pedido (`?lista=<trámite>`), la lista de niños. La fila de espera sigue siendo solo de la cabina. La lista de funcionarias solo la recibe la clave de cabina; el nombre de una funcionaria sí llega al tótem cuando la llaman. Luis lo pidió de forma expresa: el nombre se anuncia en voz alta. Un nombre escrito a mano no llega al tótem y se anuncia por el número.
- **Voz final.** «Atención», número y módulo son grabaciones de Matilda v3 (`public/voz-registro/`, sin nombres de niños), bajadas una vez al abrir el tótem. El nombre lo dice la voz de la tablet en el momento, para que un niño agregado suene sin grabarlo antes, sin mandar su nombre a ElevenLabs. Si falla el audio, la voz de la tablet dice el llamado entero. La bienvenida con el nombre del jardín va solo en el servidor, por feria.
- **Credencial de funcionaria.** Fondo de jardín dibujado por código. No lleva logo de JUNJI ni de otra institución real: en una credencial con foto de una adulta parecería emitida por ella.
- **Retiro de la lista.** Quien se quita de la lista después de sacar número conserva ese turno, pero no aparece más ni saca otro trámite (`retirado_at`).
- **Texto del carnet.** Los documentos de los niños dicen «República de Chile», a pedido de Luis. La credencial de funcionaria no lo lleva porque tiene la foto de una adulta. Siguen fuera logo, escudo, RUN, chip, QR, MRZ y medidas de seguridad. La institución es el campo organizador de la feria.
- **Borrado.** La lista se borra junto con las fotos. Si nunca hubo turnos, vence a los 7 días de la fecha de la feria.
- **Límite conocido.** «Un nombre, un trámite» vale para quien elige de la lista. Escribir un nombre a mano sigue permitido, a propósito, para el niño que no está en ella; con esa vía un mismo niño podría sacar dos números. Lo controla el adulto que acompaña.
- **Datos.** `cc_registro_personas`: `id`, `feria_id` (FK a `cc_ferias`, CASCADE), `tipo` (`nino` o `funcionaria`), `nombre` (VARCHAR(40); el servidor acepta 20), `orden`, `created_at`, `updated_at`. `cc_registro_turnos.persona_id`: FK a `cc_registro_personas`, SET NULL, con `UNIQUE(persona_id, tramite)`.

## Cambios tras las revisiones (9-nov-2026)

Mandan sobre lo anterior donde difieran.

- **Claves por rol.** Tótem y cabina tienen claves distintas, en el fragmento del enlace (`#k=`) y en la cabecera `X-Registro-Key`. El servidor decide el rol por la clave; `pantalla` ya no existe. La clave de tótem solo lee sin nombres y saca números.
- **Guardas.** En una feria con turnos, `upload.php` exige clave de cabina, `feria-api.php` responde 404 y el Álbum queda cerrado.
- **Borrado.** Vence a los 7 días del último turno, sin mirar la fecha de la ficha. Desactiva feria y fiesta, y borra miniaturas y `original_name`. La API se cierra el día siguiente a la feria.
- **Credencial de funcionaria.** Trámite `funcionaria`, letra F, solo desde la cabina con la acción `funcionaria` (`nombre`), que entra directo a atención si no hay otro turno en curso. Lleva foto, sin los motivos de la cédula porque es la foto de una adulta, y la casilla dice que la funcionaria autorizó. El tótem no la ofrece.
- **Fondo de la cédula.** Pedido de Luis: acercarla al anverso vigente manteniendo los textos. Degradado tras la foto, cordillera, cóndor y copihue muy pálidos, dibujados por código. Siguen fuera logo o escudo oficial, RUN, chip, código QR, zona legible por máquina y cualquier medida de seguridad. La leyenda de juego no se achica.
