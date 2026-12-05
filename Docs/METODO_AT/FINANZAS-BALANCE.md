# Finanzas AT: pagos reales, medidor de créditos y agente Balance

Fecha: 21-oct-2026 · rama `claude/finanzas-balance` (worktree `C:/wamp64/www/automatiza-tech/.worktrees/retomar-eje`). **Estado: EN PROD desde el 21-oct-2026 (OK de Luis; PR #98, código `2d18cf1`).** Subido por SSH con el cargador de PROD cotejado contra `main`; respaldo del cargador en `~/respaldos/finanzas-balance-antes-20261021.tar.gz`. Verificado: las dos tablas creadas (`at_fin_schema = 1`), las tres pestañas se dibujan sin errores y la API responde 401 sin clave. Rollback: restaurar `inc/admin-at-finanzas.php` desde ese respaldo. Diseño y decisiones de Luis: `Docs/superpowers/specs/2026-10-21-finanzas-balance-design.md`.

Esta guía es pública como el resto del repo: **no lleva montos reales ni nombres de clientes**. Todos los números de los ejemplos son inventados.

## Para qué sirve

Luis quiere ver **cuánto gasta AutomatizaTech cada mes**, con cada pago real, y un **medidor de cada saldo prepagado** (por ejemplo, cuánto de una recarga ya se usó en imágenes y videos). Lo lleva un agente de finanzas, **Balance** (`at-balance-claude` / `at-balance-codex`), con la regla de que los demás agentes le avisan lo que gastan (ver la última viñeta de «Orquestacion multiagente AT» en `CLAUDE.md` y `AGENTS.md`).

**Diferencia con lo que ya existía.** El módulo «💰 Finanzas AT» de wp-admin ya tenía un **catálogo de suscripciones** (clase `OmniATFinanceController`, tabla `{prefix}omnichannel_at_expenses`): proveedor, monto, moneda y periodo mensual, anual o único, con el gasto mensual *proyectado*. Eso no es un registro de pagos. El módulo nuevo guarda **los pagos reales** (`{prefix}at_fin_movimientos`) y las cuentas prepagadas (`{prefix}at_fin_cuentas`).

- El catálogo **no cambió de comportamiento** y vive en la pestaña «Suscripciones».
- Un pago real puede enlazarse a una suscripción del catálogo (`gasto_id`), pero es opcional.
- Un solo puente entre los dos: al confirmar «renovación pagada» en una suscripción, se registra además un `pago` con la referencia `renov-<id>-<AAAA-MM>`, así repetir el clic no lo duplica. Si ese registro falla, la renovación queda guardada igual y el panel avisa para anotarlo a mano.

## Los cuatro tipos de movimiento

| Tipo | Qué registra | Cuenta | Suma al gasto del mes | Efecto en el saldo |
|---|---|---|---|---|
| `pago` | Gasto directo: hosting, una suscripción, una licencia | opcional | Sí | Ninguno |
| `recarga` | Dinero que se carga a una cuenta prepagada | obligatoria | Sí | Sube |
| `consumo` | Lo que se gasta de esa cuenta (una imagen, un video) | obligatoria | **No** (ya se contó en la recarga) | Baja |
| `ajuste` | Cuadre con el saldo real del proveedor | obligatoria | **No** | Suma o resta (puede ser negativo) |

Reglas comunes: monedas `CLP` o `USD`; el monto es positivo (solo el `ajuste` puede ser negativo) y distinto de cero; la fecha no puede ser futura; en recarga, consumo y ajuste la **moneda debe ser la de la cuenta** (el saldo se lleva en la moneda de la cuenta y no se mezclan).

## Cómo se calcula

- **Gasto del mes** = suma en pesos (`monto_clp`) de los **pagos y recargas** del mes. Consumos y ajustes no suman; si sumaran, el mismo dinero se contaría dos veces. Los pagos o recargas en dólares con tipo de cambio pendiente todavía **no entran** al total (ver más abajo).
- **Saldo estimado de una cuenta** = recargas + ajustes − consumos, en la moneda de la cuenta. Puede salir negativo (por ejemplo, si el consumo se anotó antes que la recarga): se muestra en rojo, sin error.
- **Uso de la última recarga** = lo consumido desde la fecha de la última recarga, en monto y en porcentaje de esa recarga. Si la cuenta no tiene recargas, el uso queda vacío (`null`), sin división por cero.
- **Resumen** (`/finanzas/resumen`): total del mes, desglose por categoría y por proveedor, cantidad de pendientes y comparación con los **6 meses anteriores**. Un mes sin movimientos da ceros.

## Tipo de cambio

- **Fuente:** dólar observado de `https://mindicador.cl/api/dolar/DD-MM-AAAA`. CLP vale 1.
- **Días sin valor** (fin de semana o feriado): se usa el último valor anterior, **hasta 7 días atrás**. Un pago de un sábado no queda pendiente ni falla.
- **Caché:** cada valor se guarda por fecha en la opción `at_fin_tc_cache` (hasta 120 fechas). Lo que ya está en la caché se usa siempre, aunque la fuente esté en pausa.
- **El dólar de hoy sin publicar:** si hoy todavía no hay valor publicado, el movimiento queda con el **último valor anterior** y `tc_estado = ok`; **no se refresca después**, aunque mindicador publique el de hoy más tarde. Lo único que se evita es guardar ese valor en la caché bajo la fecha de hoy (así los registros siguientes sí consultan de nuevo). Si hace falta el valor exacto, registrar el pago con `tipo_cambio` manual.
- **Si la fuente falla:** el movimiento se guarda igual con `tc_estado = pendiente` y sin `monto_clp`; la pestaña «Pagos por mes» lo marca «pendiente» y avisa cuántos pagos o recargas todavía no suman al total.
- **Tiempos y pausa:** cada consulta espera como máximo **5 s** y la caminata de días hacia atrás se corta a los **15 s** en total. Tras una falla de red o un HTTP distinto de 200 se guarda el transient `at_fin_tc_caida` por **10 minutos**: mientras exista no se llama a mindicador (devuelve «sin valor» al instante). Una respuesta 200 con la serie vacía (fin de semana o feriado) no cuenta como caída.
- **Cómo se completan los pendientes:** al abrir «Pagos por mes» y, después de crear un movimiento por la API, se reintentan unos pocos. Si en esa misma petición se registró un movimiento que quedó pendiente no se insiste; y con la pausa activa el reintento sale al instante sin tocar la red.
- **Manual:** quien registra puede mandar el tipo de cambio (`tipo_cambio`, por ejemplo el que cobró el banco); queda con `tc_estado = manual`.
- **Por eso cada pago se registra con su fecha real:** el dólar es el de ese día.

Estados: `ok` (obtenido), `pendiente` (no se pudo obtener), `manual` (lo dio quien registró).

## Cuadrar con el saldo real

Higgsfield no tiene endpoint de saldo (`/v1/credits`, `/v1/balance` y `/v1/me` responden 405), así que el saldo de sus cuentas es una **estimación** que se contrasta con el saldo que muestra el panel del proveedor.

En la pestaña «Cuentas», cada cuenta trae un campo para el saldo real y el botón **«Cuadrar»**:

1. Se escribe el saldo real (`30` o `30,50`).
2. El panel calcula `saldo real − saldo estimado` y registra un `ajuste` por esa diferencia, con la nota «saldo real del panel: X».
3. Si ya coincide, no registra nada y lo dice.
4. Si la cuenta tuvo movimientos desde que se abrió la página, **no cuadra a ciegas**: avisa que la cuenta cambió y hay que volver a cuadrar.
5. Dos envíos iguales seguidos no duplican el ajuste (la referencia del cuadre sale de la cuenta, el último movimiento visto y el saldo real).

Por la API o el script el mismo cuadre se hace calculando la diferencia a mano y registrando un `ajuste` con signo (negativo si el real es menor que el estimado).

## API

Prefijo `automatiza-tech/v1`. Base en PROD: `https://automatizatech.cl/?rest_route=/automatiza-tech/v1` (también sirve `/wp-json/automatiza-tech/v1`).

**Autenticación:** cabecera `X-AT-Secret` con el valor de `AT_REST_SECRET` (la misma de Retomar), comparada con `hash_equals`. La clave **nunca** se pega en la línea de comando, en un documento ni en un log.

| Ruta | Qué hace |
|---|---|
| `POST /finanzas/movimiento` | Registra un movimiento. Idempotente por `referencia`. |
| `GET /finanzas/resumen?mes=AAAA-MM` | Total del mes, desglose, pendientes y comparación con 6 meses. Sin `mes`, usa el actual. |
| `GET /finanzas/cuentas` | Cada cuenta con recargado, consumido, ajustes, saldo estimado y uso de la última recarga. |
| `POST /finanzas/cuenta` | Crea o actualiza una cuenta por `slug` (no se cambia la moneda de una cuenta que ya tiene movimientos). |

Campos de `POST /finanzas/movimiento`: `tipo`, `fecha`, `monto`, `moneda`, `proveedor`, `cuenta` (slug), `categoria`, `descripcion`, `proyecto`, `tipo_cambio`, `gasto_id`, `referencia`, `registrado_por`, `notas`. El monto acepta coma o punto decimal y espacios («1,26» = 1.26).

| Código | Cuándo |
|---|---|
| `201` | Movimiento (o cuenta) creado. |
| `200` | El movimiento ya existía con los mismos datos: mismo `id`, no se duplica. También es lo que responde al actualizar una cuenta. |
| `409` | La `referencia` ya existe con **datos distintos**. No reintentar: revisar cuál registro es el correcto. |
| `422` | Datos no válidos (tipo, fecha, monto, moneda, cuenta inexistente o con otra moneda, mes mal escrito). Trae `message` y la lista `errores`. |
| `401` | Falta la cabecera o la clave no coincide (WordPress responde 403 si hay una sesión iniciada sin la clave). |

## Idempotencia y referencias entre agentes

Cada movimiento tiene una `referencia` única:

- **Con referencia** (lo correcto cuando existe un número): se usa el id de la generación, el número de factura o boleta, o el id del pedido. Misma referencia y mismos datos: 200 y no se duplica. Misma referencia con datos distintos: 409.
- **Sin referencia:** el servidor la deriva de los datos (tipo, fecha, cuenta, proveedor, monto, moneda y descripción). Eso solo protege el **mismo registro repetido con exactamente esos datos**; si dos agentes lo anotan con otra descripción, monto o fecha, quedan dos registros.
- **Qué cuenta como «la misma» referencia:** el cotejo no distingue mayúsculas ni acentos (colación `_ci` de la base): `Factura-12` y `factura-12` son la misma, igual que `Renovación` y `renovacion`.
- **Regla entre agentes:** quien gasta usa como referencia el id, la factura o el pedido que le avisa a Balance, y **Balance reutiliza exactamente esa misma referencia**. Así, aunque los dos lo registren, queda uno solo.
- Dos consumos legítimos idénticos el mismo día se tomarían por repetidos: se distinguen con la descripción o con una referencia propia.
- **Renovaciones del catálogo:** el pago de una renovación se registra con la fecha en que se **confirma** (referencia `renov-<id>-<AAAA-MM>`). Si se confirma tarde, queda en el mes de la confirmación y no en el del vencimiento.

## Script y encargo de Balance (fuera del repo)

Ambos viven fuera del repo porque este es público.

- **Script `registrar.py`:** `C:/Users/luis_/Documents/Codex/Shared-Tools/finanzas/registrar.py`; manual completo en `C:/Users/luis_/Documents/Codex/Shared-Tools/finanzas/README.md`. Python 3.10 o superior, sin instalar nada. Registra pagos, recargas, consumos y ajustes; consulta `resumen` y `cuentas`; crea o actualiza cuentas. Lee `AT_REST_SECRET` de la variable de entorno o por su etiqueta exacta en el archivo de claves, y no la imprime. `--seco` muestra el pedido sin enviarlo. Rechaza «15.990» (punto de miles) y decimales en pesos antes de enviar.
- **Encargo de Balance:** `C:/Users/luis_/Documents/Codex/Shared-Tools/Encargo-Balance-Finanzas-AT.md`; es el mismo para `at-balance-claude` y `at-balance-codex`. Trae el contexto, la rutina semanal (preguntar, registrar solo lo confirmado, cuadrar, informar), los límites (no paga ni recarga, no muestra claves, no registra sin dato confirmado) y los comandos.

Ejemplo ficticio de un consumo (el monto no es real):

```
python registrar.py consumo --monto 1,26 --moneda USD --proveedor Higgsfield --cuenta higgsfield-demo --proyecto CumpleClick --descripcion "Video de prueba" --fecha 2026-10-20 --referencia gen-12345 --por Balance
```

## Las pestañas del panel

wp-admin › **Finanzas AT** (`admin.php?page=at-finanzas`, con `&tab=pagos`, `&tab=cuentas` o `&tab=proveedores`):

1. **Suscripciones:** el catálogo de siempre, sin cambios.
2. **Pagos por mes:** selector de mes, total en pesos, desglose por categoría, comparación con los 6 meses anteriores, lista de movimientos (moneda original y equivalente en pesos, con los pendientes marcados) y un formulario para registrar un pago o recarga a mano.
3. **Cuentas:** cada cuenta con su saldo estimado, una barra de uso de la última recarga, sus últimos movimientos y el botón «Cuadrar».
4. **Proveedores:** resumen por proveedor y detalle con suscripciones (ver la sección siguiente).

## Proveedores (pestaña y suscripciones)

Cuarta pestaña de wp-admin › **Finanzas AT** (`&tab=proveedores`). Muestra cuánto se gasta en cada proveedor de infraestructura (hosting, VPS, dominios, correo, agente de IA) y, al abrir uno, su detalle. No cambia «Suscripciones», «Pagos por mes» ni «Cuentas»: los pagos de un proveedor son los mismos movimientos `pago` de siempre, así que suman al gasto del mes **una sola vez**.

**Qué muestra**

- **Lista:** una fila por proveedor con lo gastado este mes y en los últimos 12 meses (el mes actual y los 11 anteriores), cantidad de pagos, suscripciones vigentes y cuántas vencen en 15 días (⚠ y en rojo si alguna vence en 7 días o menos y no se renueva sola). Un pago en dólares sin valor en pesos aparece como «pendiente» con su monto original, no como $0. Los proveedores que solo tienen suscripciones también salen.
- **Detalle** (`&proveedor=<clave>`): tarjetas (12 meses, este mes, vigentes, vencen pronto), aviso rojo si hay alerta, tabla de suscripciones (servicio, recurso, dueño, precio y periodo de renovación, estado como chip, renovación automática, próxima fecha y decisión), gasto de 12 meses por dueño (`proyecto`; vacío = «Sin asignar») y la lista de pagos.
- **Reglas:** un proveedor inexistente o con caracteres raros en `?proveedor=` da «Sin datos», sin error y con todo escapado. El total de un mes por proveedor es el mismo que suman sus variantes en «Pagos por mes».

**Nombres de proveedor.** Se agrupan sin distinguir mayúsculas ni espacios sobrantes («HostiNger » y «hostinger» son una fila) y se muestra el nombre escrito con más frecuencia. No se reescriben los movimientos existentes.

**Cómo se cargan los pagos.** Con `POST /finanzas/movimiento`, como cualquier pago: `tipo` = `pago`, `proveedor`, `categoria` (vps, hosting, dominios, correo, agente-ia), `proyecto` (el dueño: AT, una marca o un cliente), `descripcion` (servicio y recurso) y `referencia` = `<proveedor>-<id de pago del proveedor>`. La referencia única impide duplicados al repetir la carga; el dólar se convierte como cualquier pago.

**Cómo se cargan las suscripciones.** Con `POST /finanzas/suscripcion` (cabecera `X-AT-Secret`, igual que el resto). Crea o actualiza por `proveedor` + `ref_externa` (el id de la suscripción en el proveedor): repetirla es seguro.

| Campo | Valores |
|---|---|
| `proveedor`, `ref_externa` | Obligatorios (hasta 120 caracteres). |
| `servicio`, `recurso`, `dueno`, `decision`, `actualizado_por` | Texto libre. |
| `precio_renovacion` | Número mayor o igual a cero (sin punto de miles). |
| `moneda` | `CLP` o `USD` (por defecto `CLP`). |
| `periodo` | `mensual`, `anual` o `desconocido` (por defecto). |
| `estado` | `activa` (por defecto), `vence_pronto`, `en_prueba`, `caducada` o `cancelada`. |
| `renovacion_auto` | `1`/`0`, `true`/`false`. |
| `proxima_fecha` | `AAAA-MM-DD` o vacío. |

**Actualizar y borrar.** En una actualización se escriben solo las columnas que llegan; las que no se envían se conservan, y un campo en `null` cuenta como no enviado. **Para borrar un texto (o dejar vacío el precio o la fecha) se manda `""`.** Límites (si se pasan: `400`, nunca se recorta en silencio): `proveedor` y `ref_externa` hasta 120 caracteres; `decision` hasta 2.000; `precio_renovacion` entre 0 y 9.999.999.999 y, en pesos, sin decimales; `proxima_fecha` entre 2020-01-01 y hoy + 10 años. `servicio` (120), `recurso` (255), `dueno` (80) y `actualizado_por` (60) sí se recortan. `ref_externa` distingue mayúsculas («sub_AbC» y «sub_abc» son suscripciones distintas); `proveedor`, no. `estado`, `periodo` y `moneda` se comparan completos con su lista, así que «vence_pronto_zzz» se rechaza. Respuestas: `201` creada, `200` actualizada, `400` datos no válidos (con la lista `errores`), `401` sin clave o clave mala.

**Consultar.** `GET /finanzas/proveedores` devuelve por proveedor: `clave`, `nombre`, `mes_clp`, `doce_clp`, `pagos`, `pendientes`, `por_moneda` (monto original), `vigentes`, `vencen_pronto` y `alertas`, más la fecha de referencia `hoy`.

**Vence pronto / alerta.** Una suscripción vigente (ni caducada ni cancelada) con `proxima_fecha` entre hoy y hoy+15 días vence pronto; si faltan 7 días o menos y `renovacion_auto` es 0, es alerta roja. Sin fecha o con fecha inválida no cuenta.

**Base de datos.** Tabla nueva `{prefijo}at_fin_suscripciones` (esquema 2: `at_fin_schema` pasa de `1` a `2`), con `UNIQUE (proveedor, ref_externa)` e índice por `proxima_fecha`. La migración corre sola, no toca las tablas del esquema 1 y, si falla, no rompe el sitio: se reintenta en la siguiente petición.

**Diccionario de datos de `{prefijo}at_fin_suscripciones`**

| Columna | Tipo | Para qué |
|---|---|---|
| `id` | bigint unsigned, PK | Identificador interno. |
| `proveedor` | varchar(120) | Nombre del proveedor; junto con `ref_externa` es único. No distingue mayúsculas. |
| `ref_externa` | varchar(120), `utf8mb4_bin` | Id de la suscripción en el proveedor; distingue mayúsculas. |
| `servicio` | varchar(120) | Qué es (VPS, hosting, dominio, correo…). |
| `recurso` | varchar(255) | Recurso concreto (nombre del servidor, del dominio…). |
| `dueno` | varchar(80) | A quién se carga: AT, una marca o un cliente. |
| `precio_renovacion` | decimal(14,4), nulo | Precio de la próxima renovación, en `moneda`. |
| `moneda` | char(3) | `CLP` o `USD`. |
| `periodo` | varchar(16) | `mensual`, `anual` o `desconocido`. |
| `estado` | varchar(20) | `activa`, `vence_pronto`, `en_prueba`, `caducada` o `cancelada`. |
| `renovacion_auto` | tinyint(1) | 1 si el proveedor la renueva solo. |
| `proxima_fecha` | date, nulo | Próxima renovación o vencimiento. Índice para la consulta de vencimientos de la sincronización. |
| `decision` | text | Decisión de Luis (mantener, cancelar, revisar…); hasta 2.000 caracteres. |
| `actualizado_por` | varchar(60) | Quién cargó o cambió el dato por última vez. |
| `created_at`, `updated_at` | datetime | Control (hora de Chile). |

Datos de este documento y de las pruebas: inventados; nada de montos reales ni nombres de clientes (repositorio público).

## Despliegue a PROD

**Solo con el OK de Luis**, por SSH como siempre. Nada de esto está desplegado.

Archivos, todos bajo `wp-content/themes/automatiza-tech/`:

| Orden | Archivo | Clasificación |
|---|---|---|
| 1 | `inc/finanzas/puras.php` | OBLIGATORIO |
| 1 | `inc/finanzas/datos.php` | OBLIGATORIO |
| 1 | `inc/finanzas/cambio.php` | OBLIGATORIO |
| 1 | `inc/finanzas/api.php` | OBLIGATORIO |
| 1 | `inc/finanzas/panel.php` | OBLIGATORIO |
| 1 | `inc/finanzas/cargar.php` | OBLIGATORIO |
| 2 (al final) | `inc/admin-at-finanzas.php` | OBLIGATORIO: es el que carga los anteriores |

`functions.php` no se toca. Primero la carpeta `inc/finanzas/` completa y recién después `inc/admin-at-finanzas.php`: si este último llegara primero, buscaría archivos que aún no existen.

Pasos:

0. **Antes de subir nada** (solo lectura en PROD):
   - Comparar el md5 de `inc/admin-at-finanzas.php` en PROD con el de la versión del commit `3a9f00e` (`git show 3a9f00e:wp-content/themes/automatiza-tech/inc/admin-at-finanzas.php | md5sum`). **Si difiere, detenerse**: alguien cambió el catálogo en PROD y subir el archivo local lo pisaría.
   - Buscar `function at_fin_` en el tema de PROD (`grep -rn "function at_fin_" wp-content/themes/automatiza-tech/`) para descartar choques de nombres con código que no sea de este módulo.
1. Respaldo de `inc/admin-at-finanzas.php` actual (y de la carpeta `inc/finanzas/` si ya existiera).
2. Subir los seis archivos de `inc/finanzas/`.
3. `php -l` sobre los siete archivos en el servidor.
4. Subir `inc/admin-at-finanzas.php`. Ese archivo carga el módulo con `is_readable()`: una subida parcial deja el sitio en pie, solo sin el módulo.
5. Comparar md5 local contra PROD de los siete archivos.
6. Verificar las **tres pestañas con sesión iniciada** y la **API desde afuera** (sin clave debe responder 401).
7. **Después de la primera carga**, verificar por SSH que existen las dos tablas: `SHOW TABLES LIKE '%at_fin_%'` debe devolver **dos** (`at_fin_cuentas` y `at_fin_movimientos`). Si devuelve menos, la opción `at_fin_schema` no queda marcada y se reintenta sola en la petición siguiente.
8. Después, con Balance: crear las cuentas iniciales y cargar los pagos anteriores que Luis confirme.

Las tablas se crean solas la primera vez que se abre el panel o llega una petición REST (`dbDelta`). La opción `at_fin_schema` = `1` se guarda **solo si las dos tablas existen** después de `dbDelta`; con «Proveedores» pasa a `2` cuando también existe `at_fin_suscripciones`. No hay migración manual.

No subir: los archivos de `tests/finanzas/`, ni archivos temporales o de respaldo.

## Rollback

Restaurar `inc/admin-at-finanzas.php` desde el respaldo. Eso **desconecta el módulo** (las rutas REST y las pestañas nuevas dejan de existir) y la página vuelve a mostrar solo el catálogo. Las tablas `at_fin_cuentas` y `at_fin_movimientos` y las opciones pueden quedarse: no afectan a nada. Los archivos de `inc/finanzas/` quedan inertes sin quien los cargue.

## Verificación local (21-oct-2026)

Todas las suites en verde con PHP 8.3.28:

- `tests/finanzas/`: puras 121, API 82, datos 91 y panel 106 (400 controles). Incluyen la pausa ante la caída de mindicador, el tope de tiempo, los montos con punto de miles y el desempate de recargas; la red se simula, nunca se llama a mindicador.
- Regresión `tests/retomar/`: puras 251 y once suites con WordPress (1.252 controles en total), sin fallas.

Esto prueba el código en local; **no acredita PROD** ni la lectura real de mindicador desde el servidor.

## Pendientes y límites conocidos

- **Montos con punto de miles:** «15.990» (y «1.234.567», y también «12.500» en dólares, porque es ambiguo) se rechazan con 422 y el aviso «El monto parece llevar punto de miles»; hay que escribir `15990` o con coma decimal. En pesos tampoco se aceptan decimales («En pesos no hay decimales.»). Las fechas anteriores al 2020-01-01 se rechazan («Fecha demasiado antigua.»).
- **Categorías:** una categoría escrita con mayúsculas distintas («Hosting» y «hosting») sale en dos filas del desglose.
- **Conteo de pendientes del resumen:** incluye consumos y ajustes en dólares sin tipo de cambio, aunque estos no cambian el total del mes. El aviso de la pestaña «Pagos por mes» sí cuenta solo pagos y recargas.
- **Segunda etapa:** registro automático del consumo de fotos que generan solos el renderer de propuestas y el de Retomar. Hoy esos consumos los anota Balance o quien los gasta.
- **Renovación doble en Suscripciones (corregida, EN PROD el 21-oct-2026, PR #99):** antes, recargar la página después de «✅ Sí, lo pagué» renovaba otra vez la suscripción. Ahora la acción se procesa antes de dibujar y la página vuelve sin la acción en la URL, y una fila ya renovada o cerrada responde «Esta suscripción ya fue renovada o cerrada.». Respaldo: `~/respaldos/finanzas-renovacion-doble-antes-20261021.tar.gz`.
- **Fuera de alcance:** no hay importación de extractos bancarios ni pagos o recargas automáticos.
