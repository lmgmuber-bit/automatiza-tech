/* CumpleClick Admin — design system autocontenido, sin fuentes ni CDNs remotos.
   Identidad oficial "El globo dulce": ver design/MANUAL-DE-MARCA.md y
   design/tokens.css (fuente de verdad de la paleta). */

/* Baloo 2 self-hosted, misma familia que el kiosco y el logo. Copiadas con
   nombre estable desde @fontsource para no depender del hash del build. */
@font-face {
  font-family: 'Baloo 2'; font-style: normal; font-weight: 600; font-display: swap;
  src: url('fonts/baloo2-600.woff2') format('woff2');
}
@font-face {
  font-family: 'Baloo 2'; font-style: normal; font-weight: 700; font-display: swap;
  src: url('fonts/baloo2-700.woff2') format('woff2');
}
@font-face {
  font-family: 'Baloo 2'; font-style: normal; font-weight: 800; font-display: swap;
  src: url('fonts/baloo2-800.woff2') format('woff2');
}

:root {
  /* Paleta oficial CumpleClick (design/tokens.css) */
  --primary: #8B5CF6;        /* Violeta Globo */
  --primary-dark: #6d3fd4;
  --primary-soft: #EDE4FB;
  --cta: #D6307F;            /* Fucsia Click — acción principal */
  --cta-dark: #B02566;
  --accent: #FBBF24;         /* Amarillo Lente */
  --bg: #FFF8EC;             /* Crema */
  --bg2: #F6EFFF;
  --text: #4C2882;           /* Tinta Violeta */
  --text-muted: #7c6a9c;
  --card-bg: #ffffff;
  --border: #E9D8FD;
  --shadow: 0 1px 2px rgba(76,40,130,.06), 0 6px 20px rgba(139,92,246,.10);
  --shadow-hover: 0 4px 8px rgba(76,40,130,.08), 0 14px 32px rgba(139,92,246,.20);
  --danger: #DC2626;
  --danger-soft: #FEE2E2;
  --success: #16A34A;
  --success-soft: #DCFCE7;
  --warn: #B45309;
  --warn-soft: #FEF3C7;
  --radius: 20px;
  --radius-sm: 12px;
  --font-display: 'Baloo 2', 'Segoe UI Rounded', 'Segoe UI', system-ui, sans-serif;
  --font-body: 'Baloo 2', 'Segoe UI', system-ui, -apple-system, sans-serif;
}

* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
body {
  color: var(--text);
  font-family: var(--font-body);
  line-height: 1.55;
  /* fondo cálido con un leve degradado + puntos de confeti muy sutiles (CSS puro,
     cero peticiones de red, decorativo sin distraer del contenido) */
  background-color: var(--bg);
  background-image:
    radial-gradient(circle at 8px 8px, rgba(139,92,246,.08) 1.6px, transparent 1.6px),
    radial-gradient(circle at 26px 26px, rgba(251,191,36,.10) 1.6px, transparent 1.6px),
    linear-gradient(160deg, var(--bg) 0%, var(--bg2) 100%);
  background-size: 34px 34px, 34px 34px, 100% 100%;
  background-attachment: fixed;
  min-height: 100vh;
}
h1, h2, h3, .logo, .login-logo { font-family: var(--font-display); font-weight: 600; }
a { color: var(--primary); }
code { background: var(--primary-soft); padding: 1px 6px; border-radius: 5px; font-size: .88em; font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace; }
small { color: var(--text-muted); }
.muted { color: var(--text-muted); }
.small { font-size: .85rem; }
.sr-only {
  position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
  overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0;
}

:focus-visible {
  outline: 3px solid var(--cta);
  outline-offset: 2px;
  border-radius: 4px;
}

.wrap { max-width: 1180px; margin: 0 auto; padding: 24px 18px 64px; }

/* --- Header --- */
.topbar {
  display: flex; align-items: center; gap: 18px; flex-wrap: wrap;
  padding: 6px 4px; margin-bottom: 22px;
}
.logo {
  display: inline-flex; align-items: center; gap: 10px;
  font-size: 1.35rem; color: var(--text); white-space: nowrap;
}
.logo-mark {
  display: inline-flex; align-items: center; justify-content: center;
  width: 38px; height: 38px; border-radius: 12px; flex-shrink: 0;
  background: linear-gradient(135deg, var(--primary), #a855f7);
  color: #fff; box-shadow: 0 4px 12px rgba(139,92,246,.35);
}
.logo span { color: var(--cta); }

.kpis { display: flex; gap: 12px; flex-wrap: wrap; margin-left: auto; }
.kpi-card {
  display: flex; align-items: center; gap: 10px;
  background: var(--card-bg); border-radius: var(--radius-sm);
  box-shadow: var(--shadow); padding: 10px 16px 10px 12px;
}
.kpi-icon {
  display: flex; align-items: center; justify-content: center;
  width: 34px; height: 34px; border-radius: 10px;
  background: var(--primary-soft); color: var(--primary); flex-shrink: 0;
}
.kpi-card:nth-of-type(2) .kpi-icon { background: #FCE7F0; color: var(--cta-dark); }
.kpi-text { display: flex; flex-direction: column; line-height: 1.15; }
.kpi-text strong { font-family: var(--font-display); font-size: 1.25rem; color: var(--text); }
.kpi-text span { font-size: .74rem; color: var(--text-muted); white-space: nowrap; font-weight: 600; }

.btn-ghost.logout-btn { background: transparent; box-shadow: none; }
.btn-ghost.logout-btn:hover { background: var(--primary-soft); }

/* --- Tabs (segmented control) --- */
.tabs {
  display: inline-flex; gap: 4px; margin: 0 0 22px; flex-wrap: wrap;
  background: var(--primary-soft); padding: 5px; border-radius: 999px;
}
.tab {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 9px 18px; min-height: 40px;
  border-radius: 999px; text-decoration: none; color: var(--text);
  font-weight: 700; font-size: .92rem; cursor: pointer;
  transition: background .2s, box-shadow .2s, color .2s;
}
.tab:hover { background: rgba(139,92,246,.1); }
.tab.active { background: var(--card-bg); color: var(--primary); box-shadow: var(--shadow); }
.tab.active:hover { background: var(--card-bg); }

main { display: flex; flex-direction: column; gap: 20px; }

.card {
  background: var(--card-bg);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 22px 24px;
}
.card h2 { margin: 0 0 6px; color: var(--text); font-size: 1.3rem; }
.card > p.muted:first-of-type { margin-top: 0; }

.alert {
  display: flex; align-items: flex-start; gap: 10px;
  padding: 13px 16px; border-radius: var(--radius-sm);
  font-size: .92rem; font-weight: 700;
}
.alert ul { margin: 4px 0 0; padding-left: 18px; font-weight: 500; }
.alert-ok { background: var(--success-soft); color: #14532d; }
.alert-error { background: var(--danger-soft); color: #7f1d1d; }
.alert svg { flex-shrink: 0; margin-top: 2px; }

/* --- Botones --- */
.btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  min-height: 44px; padding: 0 18px;
  border-radius: 999px; border: none; cursor: pointer;
  font-size: .95rem; font-weight: 700; font-family: var(--font-body);
  text-decoration: none; white-space: nowrap;
  transition: background .2s, box-shadow .2s, transform .15s, color .2s;
}
.btn:active { transform: scale(.97); }
.btn-primary { background: var(--primary); color: #fff; }
.btn-primary:hover { background: var(--primary-dark); box-shadow: var(--shadow-hover); }
.btn-cta { background: var(--cta); color: #fff; box-shadow: 0 4px 14px rgba(214,48,127,.35); }
.btn-cta:hover { background: var(--cta-dark); box-shadow: 0 6px 20px rgba(214,48,127,.45); }
.btn-ghost { background: var(--primary-soft); color: var(--text); }
.btn-ghost:hover { background: #e2d3f8; }
.btn-danger { background: var(--danger-soft); color: var(--danger); }
.btn-danger:hover { background: #fecaca; }
.btn-block { width: 100%; }
.btn-icon {
  min-width: 44px; padding: 0 12px;
  background: var(--primary-soft); color: var(--text);
}
.btn-icon:hover { background: #e2d3f8; }
.btn-icon.copied { background: var(--success-soft); color: var(--success); }

/* --- Login --- */
.login-body {
  min-height: 100vh; display: flex; align-items: center; justify-content: center;
  padding: 20px;
}
.login-card {
  background: var(--card-bg); border-radius: var(--radius); box-shadow: var(--shadow-hover);
  padding: 40px 30px; width: 100%; max-width: 360px;
  display: flex; flex-direction: column; gap: 20px;
}
.login-logo { display: flex; flex-direction: column; align-items: center; gap: 12px; font-size: 1.3rem; text-align: center; }
.login-logo span { color: var(--cta); }
.login-form { display: flex; flex-direction: column; gap: 10px; }
.login-form label { font-weight: 700; font-size: .9rem; }
.input-icon {
  display: flex; align-items: center; gap: 10px;
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 0 12px; background: #fff;
  transition: border-color .2s;
}
.input-icon:focus-within { border-color: var(--primary); }
.input-icon svg { color: var(--text-muted); flex-shrink: 0; }
.input-icon input {
  border: none; outline: none; padding: 12px 0; flex: 1;
  font-size: 1rem; font-family: var(--font-body); min-height: 44px; background: transparent;
}

/* --- Formulario de fiesta --- */
.form-card { max-width: 640px; }
.party-form { display: flex; flex-direction: column; gap: 16px; }
.field { display: flex; flex-direction: column; gap: 6px; min-width: 0; max-width: 100%; }
.party-form fieldset { min-inline-size: 0; width: 100%; }
.field label { font-weight: 700; font-size: .92rem; }
.field small { font-size: .8rem; }
/* Todos los tipos de campo de texto, no solo `text` y `date`: los de correo, telefono,
   numero, hora, clave y URL quedaban con el estilo por defecto del navegador (cuadrados
   y de 21 px) al lado de los demas, que es lo que se ve como "HTML puro". */
.field input[type="text"],
.field input[type="date"],
.field input[type="email"],
.field input[type="tel"],
.field input[type="number"],
.field input[type="time"],
.field input[type="url"],
.field input[type="password"],
.field input:not([type]),
.field select,
.field textarea {
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 10px 14px; font-size: 1rem; font-family: var(--font-body);
  min-height: 44px; background: #fff; color: var(--text);
  transition: border-color .2s, box-shadow .2s;
  min-width: 0; max-width: 100%;
}
.field textarea { min-height: 120px; resize: vertical; }
.field input:focus, .field select:focus, .field textarea:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(139,92,246,.12); }
.field input[readonly] { background: #f3ecfb; color: var(--text-muted); }
.checkbox-field {
  display: flex; align-items: center; gap: 10px; font-weight: 700; cursor: pointer;
}
.checkbox-field input { width: 20px; height: 20px; cursor: pointer; accent-color: var(--primary); }
/* Los cuatro numeros del calibrador de marco no tenian estilo y quedaban en 20 px de
   alto: imposibles de tocar desde un telefono, que es donde Luis edita a veces. */
input[type="number"].frame-value {
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 8px 10px; font: inherit; min-height: 44px; background: #fff; color: var(--text);
}
.form-actions { display: flex; gap: 10px; flex-wrap: wrap; }
.contacto-fila {
  display: grid;
  /* `minmax(0, ...)` y no `1fr`: `1fr` es `minmax(auto, 1fr)` y no deja que la columna
     baje del ancho minimo del input, asi que la fila se salia del recuadro. */
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, .9fr) auto;
  gap: 8px; align-items: center; margin: 0 0 8px;
}
.contacto-fila input[type="text"], .contacto-fila input[type="email"], .contacto-fila select {
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 9px 12px; font: inherit; min-height: 42px; background: #fff; color: var(--text);
  min-width: 0;   /* el ancho por defecto de un input tambien empuja la grilla */
}
.contacto-fila .checkbox-field { font-size: .85rem; white-space: nowrap; }
/* La linea para tomar el precio de un plan: etiqueta, selector y explicacion, uno debajo
   del otro. Sin esto los tres quedaban en linea y el texto se colaba entre medio. */
.cobro-plan {
  display: flex; flex-direction: column; gap: 5px;
  font-weight: 700; font-size: .9rem; margin: 0 0 14px;
}
.cobro-plan select {
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 9px 12px; font: inherit; font-weight: 400; min-height: 42px;
  background: #fff; color: var(--text); width: 100%; max-width: min(100%, 380px); min-width: 0;
}
.cobro-plan small { font-weight: 400; font-size: .8rem; color: var(--text-muted); }
/* Bloque para mandarle el comprobante al papa, al pie del cobro. Va separado por una linea
   arriba porque es una accion que sale de la ficha, no un campo mas del formulario. */
.cobro-envio {
  margin: 16px 0 0; padding: 14px 0 0; border-top: 1px solid var(--border);
  display: flex; flex-direction: column; align-items: flex-start; gap: 10px;
}
.cobro-envio p { margin: 0; }
.cobro-envio .btn { align-self: flex-start; }
.cobro-envio__faltan {
  margin: 0; padding-left: 18px; font-size: .86rem; color: var(--text-muted);
  display: flex; flex-direction: column; gap: 4px;
}
.cobro-envio__faltan li { line-height: 1.4; }

/* Los cuatro correos de la fiesta. Cada uno es un bloque que se apila y no una fila de tabla:
   la ficha es una columna angosta y tres columnas ahi no caben. Una media query no servia
   —mide la ventana, no el contenedor—, y por eso la version anterior se veia rota en pantalla
   ancha: la ventana era de 1170 px pero la columna de 610. */
.envio { padding: 14px 0; border-top: 1px solid var(--border); }
.envio:first-of-type { border-top: none; padding-top: 8px; }
.envio__cab {
  display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between;
  gap: 2px 14px;
}
.envio__cab h4 { margin: 0; font-size: .96rem; }
.envio__estado { margin: 0; font-size: .86rem; color: var(--text-muted); }
.envio__estado strong { color: var(--text); }
.envio__que { margin: 3px 0 0; }
.envio__campos { margin-top: 10px; max-width: 460px; }
.envio__campos label { font-size: .82rem; }
.envio__campos input { min-height: 38px; }
.envio__botones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
.envio__botones .btn { align-self: flex-start; }
.envio__aviso { margin: 6px 0 0; }
.envio__motivo { display: block; margin-top: 2px; }
.envios__pdf {
  display: inline-block; margin-left: 6px; padding: 1px 6px; border-radius: 999px;
  background: var(--border); color: var(--text-muted); font-size: .68rem; font-weight: 700;
  letter-spacing: .04em; vertical-align: middle;
}
.envios__falla { display: block; margin-top: 2px; color: #b4232a; font-weight: 700; font-size: .82rem; }
/* El mensaje listo para WhatsApp va plegado: es util tenerlo a mano, pero cuatro cuadros de
   texto abiertos convierten el panel en un muro. */
.envio__mensaje { margin-top: 10px; }
.envio__mensaje summary {
  cursor: pointer; font-size: .84rem; font-weight: 700; color: var(--brand);
  padding: 4px 0; list-style-position: inside;
}
.envio__mensaje textarea {
  width: 100%; margin-top: 8px; padding: 10px 12px; font: inherit; font-size: .86rem;
  line-height: 1.45; border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  background: var(--surface-soft, #faf8fe); color: var(--text); resize: vertical;
}
/* El formulario de los correos existe solo para que los botones se cuelguen de el con
   `form="cc-envios"`: no tiene nada que mostrar. */
.oculto-visual { display: none; }

.cobro-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(170px, 100%), 1fr)); gap: 12px 14px; }
.cobro-grid label { min-width: 0; display: flex; flex-direction: column; gap: 5px; font-weight: 700; font-size: .9rem; }
.cobro-grid input {
  width: 100%; min-width: 0;
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 9px 12px; font: inherit; font-weight: 400; min-height: 42px; background: #fff; color: var(--text);
}
@media (max-width: 767px) { .contacto-fila { grid-template-columns: 1fr; } }

/* --- Lista de fiestas --- */
.list-header {
  display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
  margin-bottom: 4px;
}
.list-header h2 { margin: 0; }
.empty-state {
  text-align: center; color: var(--text-muted); padding: 52px 24px;
  display: flex; flex-direction: column; align-items: center; gap: 14px;
}
.empty-state .empty-icon {
  display: flex; align-items: center; justify-content: center;
  width: 64px; height: 64px; border-radius: 50%;
  background: var(--primary-soft); color: var(--primary);
}
.empty-state p { margin: 0; font-size: .98rem; }

.chip {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 4px 12px; border-radius: 999px; font-size: .8rem; font-weight: 700;
  background: var(--primary-soft);
  color: var(--text);
  border: 1px solid var(--chip-color);
}
.badge {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 4px 10px; border-radius: 999px; font-size: .78rem; font-weight: 700;
}
.badge-ok { background: var(--success-soft); color: var(--success); }
.badge-off { background: #f1f1f4; color: #6b7280; }
.badge-warn { background: var(--warn-soft); color: var(--warn); }
/* Duracion de un video en el Album Recuerdo: informativo, no un estado. */
.badge--video { background: var(--primary-soft); color: var(--primary-dark); }

.party-url { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.party-url input {
  flex: 1; min-width: 180px; min-height: 44px;
  border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  padding: 0 12px; font-size: .88rem; color: var(--text-muted);
  background: #f9f6fd; font-family: ui-monospace, Consolas, monospace;
}

.party-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.inline-form { display: inline-flex; margin: 0; }

/* --- Temáticas: grid de tarjetas (reemplaza la tabla ancha) --- */
.themes-intro { margin: 0 0 18px; }
.themes-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
  gap: 16px;
}
.theme-card {
  background: var(--card-bg); border-radius: var(--radius);
  box-shadow: var(--shadow); padding: 18px 20px;
  border-left: 5px solid var(--chip-color, var(--primary));
  display: flex; flex-direction: column; gap: 12px;
  transition: box-shadow .2s;
}
.theme-card:hover { box-shadow: var(--shadow-hover); }
.theme-card-head { display: flex; flex-direction: column; gap: 3px; }
.theme-card-head .chip { align-self: flex-start; }
.theme-franchise { font-family: var(--font-display); font-size: 1.08rem; display: flex; align-items: baseline; gap: 6px; flex-wrap: wrap; }
.theme-generic { font-family: var(--font-body); font-size: .82rem; font-weight: 600; color: var(--text-muted); }
.theme-slug { font-size: .76rem; color: var(--text-muted); font-family: ui-monospace, Consolas, monospace; }
.theme-meta { font-size: .8rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: .03em; }

.personajes-row { display: flex; gap: 6px; flex-wrap: wrap; }
.personaje-pill {
  display: inline-flex; align-items: center; justify-content: center;
  width: 30px; height: 30px; border-radius: 50%;
  background: var(--bg); font-size: 1.05rem; cursor: default;
}

.theme-status-row { display: flex; align-items: center; }
.missing-details { width: 100%; }
.missing-details summary {
  list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;
}
.missing-details summary::-webkit-details-marker { display: none; }
.missing-details[open] summary .badge-warn { border-radius: 999px 999px 0 0; }
.missing-list {
  margin: 0; padding: 8px 12px; font-size: .78rem; color: var(--warn);
  background: var(--warn-soft); border-radius: 0 0 var(--radius-sm) var(--radius-sm);
  list-style: none; display: flex; flex-wrap: wrap; gap: 5px 10px;
}
.missing-list li::before { content: "· "; }

.theme-upload-form { display: flex; flex-direction: column; gap: 8px; align-items: flex-start; padding-top: 4px; border-top: 1px dashed var(--border); }
.theme-upload-form input[type="file"] {
  font-size: .78rem; width: 100%; color: var(--text); font-family: var(--font-body);
}
.upload-names { font-size: .78rem; color: var(--text-muted); width: 100%; }
.upload-names summary { cursor: pointer; font-weight: 700; color: var(--primary); list-style: none; }
.upload-names summary::-webkit-details-marker { display: none; }
.upload-names summary::before { content: "▸ "; }
.upload-names[open] summary::before { content: "▾ "; }
.upload-names ul { margin: 6px 0 0; padding-left: 4px; list-style: none; }
.upload-names li { margin-bottom: 3px; }
.upload-names code { font-size: .78rem; }
.btn-sm { min-height: 36px; padding: 0 16px; font-size: .85rem; }

.upload-limits { display: inline-flex; align-items: center; gap: 6px; }

/* --- Ficha de temática: inventario visual + prompts privados --- */
.theme-detail-link { align-self: flex-start; }
.theme-detail-head {
  display: flex; align-items: flex-end; justify-content: space-between; gap: 18px;
  padding: 8px 4px 14px; border-bottom: 4px solid var(--chip-color, var(--primary));
}
.theme-detail-head h2 { margin: 6px 0 0; font-family: var(--font-display); font-size: clamp(1.55rem, 3vw, 2.2rem); color: var(--text); }
.theme-detail-head p { margin: 3px 0 0; }
.detail-back { color: var(--primary); font-weight: 800; text-decoration: none; font-size: .88rem; }
.detail-back:hover { text-decoration: underline; }
.detail-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
.detail-stat {
  min-height: 92px; padding: 16px; border: 1px solid #ede9fe; border-radius: 16px;
  background: rgba(255,255,255,.92); box-shadow: var(--shadow);
  display: flex; flex-direction: column; justify-content: center; gap: 4px;
}
.detail-stat strong { color: var(--text); font-family: var(--font-display); font-size: 1.2rem; }
.detail-stat span { color: var(--text-muted); font-size: .78rem; font-weight: 700; }
.camouflage-note { display: flex; align-items: flex-start; gap: 14px; background: #fff7ed; border: 1px solid #fed7aa; }
.camouflage-note > svg { color: #c2410c; flex: 0 0 auto; margin-top: 2px; }
.camouflage-note strong { color: #9a3412; }
.camouflage-note p { margin: 3px 0 0; color: #7c2d12; font-size: .88rem; }
.production-studio {
  display: grid; grid-template-columns: minmax(240px, .8fr) minmax(420px, 1.4fr);
  align-items: center; gap: 26px; overflow: hidden;
  color: #fff; border: 0;
  background:
    radial-gradient(circle at 92% -20%, rgba(255,255,255,.24), transparent 36%),
    linear-gradient(135deg, #35105f 0%, #7c2fa2 48%, #da297a 100%);
}
.production-studio h2 { margin: 4px 0 6px; color: #fff; }
.production-studio p { margin: 0; color: rgba(255,255,255,.82); font-size: .9rem; line-height: 1.45; }
.production-studio .eyebrow { color: #ffd44d; font-size: .7rem; font-weight: 900; letter-spacing: .16em; }
.production-steps {
  list-style: none; margin: 0; padding: 0; display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px;
}
.production-steps li {
  position: relative; min-height: 104px; padding: 12px 8px;
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 7px;
  text-align: center; border: 1px solid rgba(255,255,255,.24); border-radius: 16px;
  background: rgba(255,255,255,.1); backdrop-filter: blur(8px);
}
.production-steps li:not(:last-child)::after {
  content: '›'; position: absolute; right: -9px; z-index: 2; color: #ffd44d;
  font-size: 1.5rem; font-weight: 900;
}
.production-steps strong {
  width: 30px; height: 30px; display: grid; place-items: center;
  border-radius: 50%; color: #35105f; background: #ffd44d;
}
.production-steps span { font-size: .73rem; line-height: 1.3; font-weight: 800; }
.detail-section-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; margin-bottom: 20px; }
.detail-section-head p { margin: 4px 0 0; }
.detail-upload-form { display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap; }
.detail-upload-form input[type="file"] { max-width: 260px; font: inherit; font-size: .78rem; }
.asset-filters { display: flex; flex-wrap: wrap; gap: 8px; margin: -4px 0 18px; }
.asset-filter {
  min-height: 38px; padding: 0 14px; border: 1px solid #ddd6fe; border-radius: 999px;
  background: #fff; color: var(--text-muted); font: 800 .76rem var(--font); cursor: pointer;
}
.asset-filter:hover, .asset-filter.active { color: #fff; border-color: var(--primary); background: var(--primary); }
.asset-detail-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 18px; }
.asset-card[hidden] { display: none; }
.asset-card { overflow: hidden; border: 1px solid #e9dff7; border-radius: 18px; background: #fff; box-shadow: 0 7px 20px rgba(76,29,149,.08); }
.asset-card.asset-missing { border-style: dashed; }
.asset-preview { min-height: 220px; aspect-ratio: 16/10; background: linear-gradient(145deg, #f5f3ff, #fff7ed); display: grid; place-items: center; overflow: hidden; position: relative; }
.asset-preview img, .asset-preview video { width: 100%; height: 100%; object-fit: contain; background: #171026; }
.asset-preview audio { position: absolute; left: 14px; right: 14px; bottom: 14px; width: calc(100% - 28px); }
.asset-media-placeholder { display: flex; flex-direction: column; align-items: center; gap: 8px; color: var(--text-muted); font-size: .82rem; font-weight: 800; }
.asset-media-placeholder svg { width: 36px; height: 36px; opacity: .65; }
.asset-card-body { padding: 16px; }
.asset-title-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.asset-title-row > div { min-width: 0; display: grid; gap: 3px; }
.asset-group-label { color: var(--primary); font-size: .61rem; font-weight: 900; letter-spacing: .1em; }
.asset-title-row code { overflow-wrap: anywhere; color: var(--text); font-weight: 800; }
.asset-human-label { margin: 5px 0 0; color: var(--text-muted); font-size: .82rem; font-weight: 700; }
.asset-meta-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 14px; margin: 14px 0; padding: 12px; border-radius: 12px; background: #faf7ff; }
.asset-meta-list div { min-width: 0; }
.asset-meta-list dt { color: var(--text-muted); font-size: .68rem; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; }
.asset-meta-list dd { margin: 2px 0 0; color: var(--text); font-size: .78rem; overflow-wrap: anywhere; }
.asset-slot-upload {
  display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: 8px;
  margin: 0 0 14px; padding: 12px; border: 1px solid #e9d5ff; border-radius: 13px;
  background: linear-gradient(135deg, #faf5ff, #fff7ed);
}
.asset-slot-upload label { min-width: 0; display: grid; gap: 5px; color: var(--text); font-size: .75rem; font-weight: 800; }
.asset-slot-upload input[type="file"] { min-width: 0; width: 100%; font: .72rem var(--font); }
.prompt-form { display: flex; flex-direction: column; gap: 7px; border-top: 1px solid var(--border); padding-top: 14px; }
.prompt-form label { font-size: .84rem; font-weight: 800; color: var(--text); }
.prompt-form textarea {
  width: 100%; min-height: 150px; padding: 11px 12px; resize: vertical;
  border: 1.5px solid var(--border); border-radius: 12px; background: #fff;
  color: var(--text); font: .82rem/1.5 ui-monospace, Consolas, monospace;
}
.prompt-form textarea:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(139,92,246,.12); outline: none; }
.prompt-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.asset-no-prompt { border-top: 1px solid var(--border); margin: 14px 0 0; padding-top: 12px; }
.prompt-history { margin-top: 10px; border-top: 1px dashed var(--border); padding-top: 10px; }
.prompt-history summary { cursor: pointer; font-size: .82rem; font-weight: 800; color: var(--primary); list-style: none; }
.prompt-history summary::-webkit-details-marker { display: none; }
.prompt-history summary::before { content: '▸ '; }
.prompt-history[open] summary::before { content: '▾ '; }
.prompt-history-list { list-style: none; margin: 10px 0 0; padding: 0; display: flex; flex-direction: column; gap: 10px; max-height: 260px; overflow-y: auto; }
.prompt-history-list li { background: var(--bg2); border-radius: var(--radius-sm); padding: 10px 12px; }
.prompt-history-meta { display: flex; align-items: center; gap: 8px; margin-bottom: 4px; }
.prompt-history-text { margin: 0 0 8px; font: .78rem/1.4 ui-monospace, Consolas, monospace; color: var(--text-muted); white-space: pre-wrap; word-break: break-word; }

/* --- Responsive: en celular (menos de 768px) las cards apilan --- */
@media (max-width: 767px) {
  .topbar { flex-direction: column; align-items: flex-start; }
  .kpis { margin-left: 0; width: 100%; }
  .kpi-card { flex: 1; }
  .party-url, .party-actions { flex-direction: column; align-items: stretch; }
  .party-url input { min-width: 0; }
  .btn { width: 100%; }
  /* Sin `wrap`, una barra con varios botones los deja a todos al 100% en una sola fila:
     tres botones de ancho completo uno al lado del otro se salen de la pantalla. */
  .inline-form { width: 100%; flex-wrap: wrap; }
  .inline-form .btn { width: 100%; }
  .themes-grid { grid-template-columns: 1fr; }
  .theme-detail-head, .detail-section-head { flex-direction: column; align-items: stretch; }
  .asset-detail-grid { grid-template-columns: 1fr; }
  .detail-upload-form { justify-content: flex-start; }
  .production-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .production-steps li:nth-child(2)::after { display: none; }
  .asset-slot-upload { grid-template-columns: 1fr; }
}

/* Excepción a los dos cortes: con el menú lateral de 212px, 4 estadísticas en fila no caben bajo 1100px (contenido de ~500 a ~830px; la medición original fue 820px sin menú) y el estudio de producción, que pide 686px de contenido, tampoco cabe en dos columnas hasta ahí. Los números salen de las medidas del menú y de la regla antigua, no de un navegador: confirmar con la medición automática. */
@media (max-width: 1099px) { .detail-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 1099px) { .production-studio { grid-template-columns: 1fr; } }

/* Calibrador visual persistente de frameBox. */
.frame-calibrator { border: 1px solid #ddd6fe; border-radius: 16px; padding: 16px; }
.frame-calibrator legend { font-weight: 800; color: #4C1D95; padding: 0 8px; }
.frame-preview { position: relative; width: min(280px, 100%); aspect-ratio: 9/16; margin: 12px auto; background-size: cover; background-position: center; border-radius: 14px; overflow: hidden; box-shadow: inset 0 0 0 2px #ffffff99; }
.frame-preview span { position: absolute; border: 3px solid var(--cta); border-radius: 4px; background: rgba(214,48,127,.2); box-shadow: 0 0 0 2px #fff; pointer-events: none; }
.frame-grid { display: grid; grid-template-columns: repeat(4, minmax(72px, 1fr)); gap: 10px; }
.frame-grid label { display: grid; gap: 4px; font-size: .8rem; font-weight: 700; }
.frame-grid input { width: 100%; }
@media (max-width: 767px) { .frame-grid { grid-template-columns: repeat(2, 1fr); } }

/* --- Modal vista previa de imágenes en inventario de assets --- */
.asset-preview { cursor: pointer; transition: opacity .15s; }
.asset-preview:hover { opacity: .88; }
.asset-preview:has(audio) { cursor: default; }
.asset-preview:has(audio):hover { opacity: 1; }

.modal-overlay {
  position: fixed; inset: 0; z-index: 1000;
  background: rgba(23, 18, 38, .82);
  display: flex; align-items: center; justify-content: center;
  padding: 22px;
  animation: modal-fade-in .18s ease;
}
@keyframes modal-fade-in { from { opacity: 0; } to { opacity: 1; } }

.modal-content {
  position: relative; max-width: 92vw; max-height: 92vh;
  background: #171026; border-radius: var(--radius);
  overflow: hidden; box-shadow: 0 22px 64px rgba(0,0,0,.55);
}
.modal-content img {
  display: block; max-width: 92vw; max-height: 88vh;
  object-fit: contain; margin: 0 auto;
}
.modal-content video {
  display: block; max-width: 92vw; max-height: 88vh;
  margin: 0 auto; background: #171026;
}

.modal-close {
  position: absolute; top: 10px; right: 10px; z-index: 10;
  width: 42px; height: 42px; border-radius: 50%;
  background: rgba(255,255,255,.12); color: #fff;
  border: none; font-size: 1.6rem; line-height: 1;
  cursor: pointer; display: grid; place-items: center;
  transition: background .2s;
  font-family: var(--font-body);
}
.modal-close:hover { background: rgba(255,255,255,.28); }

@media (max-width: 767px) {
  .modal-overlay { padding: 8px; }
  .modal-content { max-width: 98vw; max-height: 88vh; border-radius: var(--radius-sm); }
  .modal-content img { max-width: 98vw; max-height: 84vh; }
  .modal-content video { max-width: 98vw; max-height: 84vh; }
  .modal-close { width: 36px; height: 36px; top: 6px; right: 6px; }
}

/* --- Navegación prev/next dentro del modal --- */
.modal-nav {
  position: absolute; top: 50%; transform: translateY(-50%); z-index: 10;
  width: 44px; height: 56px; border-radius: 10px;
  background: rgba(255,255,255,.10); color: #fff;
  border: none; font-size: 2rem; cursor: pointer;
  display: grid; place-items: center;
  transition: background .2s;
  font-family: var(--font-body); line-height: 1;
}
.modal-nav:hover { background: rgba(255,255,255,.24); }
.modal-prev { left: 8px; }
.modal-next { right: 8px; }

@media (max-width: 767px) {
  .modal-nav { width: 36px; height: 46px; border-radius: 8px; font-size: 1.6rem; }
  .modal-prev { left: 4px; }
  .modal-next { right: 4px; }
}

/* ==========================================================================
   Álbum Recuerdo (admin/album.php)
   Solo clases nuevas: la vista reutiliza .wrap, .topbar, .card, .kpis,
   .party-url, .party-actions y los botones ya definidos arriba.
   ========================================================================== */

.album-context {
  margin: 0; margin-left: auto;
  font-family: var(--font-display); font-size: 1.02rem; color: var(--text);
}
.album-back { margin-left: 12px; }

.album-token-card { border-color: var(--success); background: var(--success-soft); }
.album-token-card h2 { display: flex; align-items: center; gap: 8px; }

/* Formulario en columna: etiqueta arriba, control abajo, sin rejilla. */
.stack-form { display: flex; flex-direction: column; gap: 8px; }
.stack-form > label:not(.check-row) {
  font-size: .82rem; font-weight: 700; color: var(--text-muted);
  text-transform: uppercase; letter-spacing: .04em; margin-top: 8px;
}
.stack-form input[type="text"],
.stack-form input[type="date"],
.stack-form textarea {
  width: 100%; padding: 10px 12px; border-radius: 10px;
  border: 1px solid var(--border); background: var(--card-bg);
  font-family: var(--font-body); font-size: .95rem; color: var(--text);
}
.stack-form textarea { resize: vertical; }
.stack-form .party-actions { margin-top: 14px; }

/* Casilla + texto que puede ocupar varias líneas sin desalinear el cuadrito. */
.check-row {
  display: flex; align-items: flex-start; gap: 10px;
  font-size: .95rem; line-height: 1.45; cursor: pointer;
}
.check-row input[type="checkbox"] { margin-top: 3px; flex: 0 0 auto; width: 18px; height: 18px; }
.check-row .warn-inline { color: #c2410c; font-style: normal; font-weight: 600; }

.plain-list { list-style: none; margin: 14px 0 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.plain-list li { font-size: .92rem; color: var(--text-muted); }
.plain-list strong { color: var(--text); }

@media (max-width: 767px) {
  .album-context { margin-left: 0; width: 100%; }
  .album-back { margin-left: 0; }
}

/* --- Curaduría del Álbum Recuerdo --- */

.organizer-upload { margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--border); }
.organizer-upload input[type="file"] { font-family: var(--font-body); font-size: .9rem; }

.curation-filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
.chip {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 7px 14px; border-radius: 999px;
  border: 1px solid var(--border); background: var(--card-bg);
  color: var(--text-muted); text-decoration: none;
  font-size: .86rem; font-weight: 700;
}
.chip:hover { border-color: var(--primary); color: var(--text); }
.chip.is-active { background: var(--primary); border-color: var(--primary); color: #fff; }
.chip-count {
  min-width: 20px; padding: 1px 6px; border-radius: 999px;
  background: rgba(0,0,0,.10); font-size: .78rem; text-align: center;
}
.chip.is-active .chip-count { background: rgba(255,255,255,.24); }

.bulk-approve { margin-bottom: 16px; }
.empty-note { padding: 22px 0; text-align: center; }

.curation-grid {
  list-style: none; margin: 0; padding: 0;
  display: grid; gap: 14px;
  grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
}

.tile {
  display: flex; flex-direction: column;
  border: 1px solid var(--border); border-radius: var(--radius-sm);
  background: var(--card-bg); overflow: hidden;
  box-shadow: var(--shadow);
}
.tile.is-pending { border-color: var(--warn); }
.tile.is-hidden { opacity: .62; }
.tile.is-removed { opacity: .5; border-style: dashed; }
.tile.is-cover { border-color: var(--cta); border-width: 2px; }
.tile.is-dragging { opacity: .4; }
.tile[draggable="true"] { cursor: grab; }

.tile-media { position: relative; aspect-ratio: 4 / 3; background: var(--bg2); }
.tile-media img, .tile-video { width: 100%; height: 100%; object-fit: cover; display: block; }
.tile-missing {
  position: absolute; inset: 0; display: grid; place-items: center;
  font-size: .82rem; color: var(--text-muted);
}

.tile-badges { position: absolute; top: 6px; left: 6px; right: 40px; display: flex; flex-wrap: wrap; gap: 4px; }

/* Curaduría: marcar varios (20-sep). La casilla va arriba a la derecha, lejos de las
   insignias, y grande para el dedo; la tarjeta marcada se enmarca del color del botón. */
.seleccion-barra {
  display: flex; flex-wrap: wrap; align-items: center; gap: 12px;
  margin: 0 0 12px; padding-bottom: 10px; border-bottom: 1px solid var(--border);
}
.seleccion-barra .curacion-eliminar { margin-left: auto; }
.tile-marca { position: absolute; top: 6px; right: 6px; z-index: 3; }
.tile-marca input { display: block; width: 26px; height: 26px; cursor: pointer; accent-color: var(--cta); }
.tile:has(.tile-marca input:checked) { outline: 3px solid var(--cta); outline-offset: -3px; }
.badge {
  padding: 2px 8px; border-radius: 999px;
  font-size: .68rem; font-weight: 800; letter-spacing: .03em;
  background: rgba(0,0,0,.62); color: #fff;
}
.badge--guest { background: var(--primary); }
.badge--organizer { background: var(--cta); }
.badge--cover { background: var(--cta); }
.badge--state { background: var(--warn); }

.tile-note {
  padding: 8px 10px; border-top: 1px solid var(--border);
  font-size: .82rem; color: var(--text-muted); display: flex; flex-direction: column; gap: 2px;
}
.tile-note strong { color: var(--text); }

.tile-actions {
  display: flex; flex-wrap: wrap; gap: 5px;
  padding: 8px; margin-top: auto; border-top: 1px solid var(--border);
}

.tile-order {
  display: flex; align-items: center; justify-content: center; gap: 10px;
  padding: 6px 8px; border-top: 1px solid var(--border); background: var(--bg2);
}
.tile-position { font-family: var(--font-display); font-weight: 700; color: var(--text-muted); min-width: 24px; text-align: center; }
.tile-order .btn[disabled] { opacity: .35; cursor: not-allowed; }

.reorder-form { margin-top: 14px; }

/* Perfil del protagonista */
.event-profile-admin { max-width:1040px; }
.profile-page-head,.profile-card-head,.profile-person-head,.profile-fields-head { display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap; }
.profile-page-head h1 { margin:0;color:var(--text);font:700 clamp(1.7rem,4vw,2.5rem)/1.1 var(--font-display); }
.profile-page-head p { margin:.35rem 0 0; }
.profile-eyebrow { color:var(--cta);font-weight:800;text-transform:uppercase;letter-spacing:.06em;font-size:.78rem; }
.profile-page-actions { display:flex;align-items:center;justify-content:flex-end;gap:10px;flex-wrap:wrap; }
.profile-page-actions .btn { min-height:42px; }
/* Estado de publicación: el admin debe saber de un vistazo qué ve el invitado. */
.profile-status { display:flex;align-items:center;gap:10px;padding:10px 14px;border:1px solid var(--border);border-radius:14px;background:#fff;font-weight:800;font-size:.9rem; }
.profile-status-dot { flex:0 0 auto;width:11px;height:11px;border-radius:50%;background:var(--muted); }
.profile-status[data-state=live] { border-color:var(--success);background:#f0fdf4;color:#166534; }
.profile-status[data-state=live] .profile-status-dot { background:var(--success); }
.profile-status[data-state=off] { border-color:var(--border);color:var(--muted); }
.profile-status[data-state=incomplete] { border-color:#f59e0b;background:#fffbeb;color:#92400e; }
.profile-status[data-state=incomplete] .profile-status-dot { background:#f59e0b; }
.profile-stack,.profile-people,.profile-fields { display:flex;flex-direction:column;gap:18px; }
.profile-grid { display:grid;gap:14px; }
.profile-grid--2 { grid-template-columns:repeat(2,minmax(0,1fr)); }
.profile-grid--3 { grid-template-columns:repeat(3,minmax(0,1fr)); }
.profile-grid-span { grid-column:1/-1; }
.profile-switch { display:flex;align-items:center;gap:10px;font-weight:800;cursor:pointer; }
.profile-switch input { position:absolute;opacity:0; }
.profile-switch span { width:50px;height:28px;padding:3px;border-radius:999px;background:#d1d5db;transition:.2s; }
.profile-switch span::after { content:'';display:block;width:22px;height:22px;border-radius:50%;background:#fff;box-shadow:0 2px 7px rgba(0,0,0,.2);transition:.2s; }
.profile-switch input:focus-visible + span { outline:3px solid color-mix(in srgb,var(--cta) 45%,transparent);outline-offset:3px; }
.profile-switch input:checked + span { background:var(--success); }
.profile-switch input:checked + span::after { transform:translateX(22px); }
.profile-sort-list { display:flex;flex-direction:column;gap:10px; }
.profile-sort-row { display:grid;grid-template-columns:1fr auto auto;gap:10px;align-items:center;padding:10px;border:1px solid var(--border);border-radius:14px;background:#faf7ff; }
.profile-sort-row input[type=text],.profile-field-row input,.profile-field-row select,.profile-field-row textarea,.profile-video-card input[type=number] { width:100%;min-height:44px;border:1.5px solid var(--border);border-radius:var(--radius-sm);padding:9px 12px;font:inherit;color:var(--text);background:#fff; }
.profile-person { padding:20px;border:2px solid var(--border);border-radius:18px;background:linear-gradient(145deg,#fff,#fcfaff); }
.profile-person h3,.profile-person h4,.profile-quote h3 { margin:0;color:var(--text); }
.profile-consents { display:grid;gap:8px;margin:16px 0;padding:14px;border-radius:14px;background:#f8f4ff; }
.profile-ai-consent { color:#7c2d12; }
.profile-fields-head { align-items:baseline;margin:18px 0 10px; }
.profile-fields-head h4 { margin:0; }
.profile-fields-head p { margin:0; }
/* Los datos se agrupan por bloque publicable en vez de ser una lista plana. */
.profile-field-group { padding:12px;border:1px solid var(--border);border-radius:16px;background:#fbf9ff; }
.profile-field-group-head { display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px; }
.profile-field-group-head h5 { margin:0;color:var(--text);font:800 1rem/1.2 var(--font-display); }
.profile-field-rows { display:flex;flex-direction:column;gap:10px; }
.profile-group-empty { margin:0;padding:10px 12px;border:1px dashed var(--border);border-radius:12px;color:var(--muted);font-size:.86rem; }
.profile-field-row { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.5fr) minmax(0,.9fr) auto auto;gap:10px;align-items:end;padding:10px;border:1px solid var(--border);border-radius:14px;background:#fff; }
.profile-field-cell { display:grid;gap:4px;min-width:0; }
.profile-field-cell > span { color:var(--muted);font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em; }
.profile-field-visible { align-self:center;white-space:nowrap; }
.profile-order-actions { display:flex;gap:6px;align-items:center; }
.profile-order-actions .btn-icon { flex:0 0 44px; }
.profile-person-index { color:var(--muted);font-size:.82rem;font-weight:700; }
.privacy-card { display:grid;grid-template-columns:auto 1fr;gap:16px;border:2px solid #f59e0b;background:#fffbeb; }
.privacy-card h2 { margin:0; }.privacy-card p { margin:.4rem 0 .8rem; }
.privacy-icon { display:grid;place-items:center;width:44px;height:44px;border-radius:50%;background:var(--warn-soft);color:var(--warn); }
/* La barra flota sobre el formulario, así que el contenedor reserva su alto:
   antes tapaba de forma permanente la primera fila de campos. `scroll-padding`
   evita además que el campo enfocado con teclado quede debajo de la barra. */
.profile-stack { padding-bottom:84px; }
html:has(.profile-savebar) { scroll-padding-bottom:110px; }
.profile-savebar { position:sticky;bottom:10px;z-index:4;display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:-84px;padding:13px 16px;border:1px solid var(--border);border-radius:18px;background:rgba(255,255,255,.97);box-shadow:var(--shadow-hover);backdrop-filter:blur(6px); }
.profile-upload-form,.profile-approval-form { display:grid;gap:12px; }
.profile-photo-card h2,.profile-video-card h2 { display:flex;align-items:center;gap:8px; }
.profile-quote { margin-top:20px;padding:18px;border:1px solid var(--border);border-radius:16px;background:#faf7ff; }
.profile-quote-meta { display:flex;gap:16px;flex-wrap:wrap;margin:10px 0; }
.profile-quote pre { max-height:320px;overflow:auto;white-space:pre-wrap;padding:14px;border-radius:12px;background:#211938;color:#fff;font-size:.78rem; }
/* `1fr` respeta el min-content del hijo: el select de tipo de evento, con
   opciones largas, inflaba la columna y hacía scrollear la página entera en
   horizontal. `minmax(0,1fr)` deja que el contenido se encoja. */
@media(max-width:767px){.profile-grid--2,.profile-grid--3{grid-template-columns:minmax(0,1fr)}.profile-field-row,.profile-sort-row{grid-template-columns:minmax(0,1fr)}.profile-field-row{align-items:stretch}.profile-order-actions{justify-content:flex-end}.privacy-card{grid-template-columns:1fr}.profile-savebar{bottom:4px}.event-profile-admin .btn{white-space:normal}.profile-page-actions{justify-content:flex-start;width:100%}.profile-status{width:100%}}
.event-profile-admin .field,.event-profile-admin .field select,.event-profile-admin .field input,.event-profile-admin .field textarea { max-width:100%;min-width:0; }
.event-profile-admin select { text-overflow:ellipsis; }
@media(prefers-reduced-motion:reduce){.profile-switch span,.profile-switch span::after{transition:none}}

/* Contador de solicitudes sin atender, dentro de la pestaña. */
.tab-badge {
  display: inline-block;
  min-width: 20px;
  margin-left: 6px;
  padding: 1px 7px;
  border-radius: 999px;
  background: #D6307F;
  color: #fff;
  font-size: 12px;
  font-weight: 800;
  line-height: 18px;
  text-align: center;
}

/* Bloque del enlace de confirmados: hereda de .envio y solo agrega lo suyo — el cuadro
   con la URL, monoespaciado para poder revisarla de un vistazo antes de compartirla. */
.envio--confirmados .envio__enlace {
  width: 100%;
  margin: 8px 0 4px;
  padding: 8px 10px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--bg-soft, #f6f8fc);
  color: var(--text);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: .78rem;
  line-height: 1.45;
  resize: vertical;
}

/* Lista de confirmados en la ficha. Una linea por familia; el nombre de los ninos llega
   como texto libre, asi que se deja fluir y se corta con puntos si no cabe. */
.rsvp-lista { list-style: none; margin: 8px 0 0; padding: 0; }
.rsvp-lista li {
  display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px;
  padding: 7px 0; border-top: 1px solid var(--border); font-size: .88rem;
}
.rsvp-lista li:first-child { border-top: none; }
.rsvp-lista__ninos { color: var(--text-muted); overflow-wrap: anywhere; }
.rsvp-lista__cuando { margin-left: auto; font-variant-numeric: tabular-nums; white-space: nowrap; }

/* Descargar todas las fotos en un ZIP (2026-10-21): el boton y su explicacion en una linea; en el
   celular la explicacion baja sola. */
.fotos-descargar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin: 0 0 14px; }
.fotos-descargar .muted { flex: 1 1 260px; }

/* Fotos del kiosco: seleccion multiple. Reusa .tile y .tile-media del album para que se
   vean iguales; lo unico propio es la casilla encima y el encuadre. */
.fotos-barra {
  display: flex; flex-wrap: wrap; align-items: center; gap: 12px;
  margin: 0 0 12px; padding-bottom: 10px; border-bottom: 1px solid var(--border);
}
.fotos-todas { display: inline-flex; align-items: center; gap: 8px; font-size: .9rem; cursor: pointer; }
.fotos-todas input { width: 18px; height: 18px; }
.fotos-opcion { display: inline-flex; align-items: center; gap: 6px; font-size: .9rem; }
.fotos-opcion select { padding: 6px 8px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg2); color: inherit; font: inherit; }
.fotos-opcion input[type="checkbox"] { width: 18px; height: 18px; }
/* Borrar se va al extremo opuesto de Imprimir: son el boton de todos los dias y el que no
   tiene vuelta atras, y no conviene tenerlos pegados en una tablet. */
.fotos-barra .fotos-borrar { margin-left: auto; }
/* La foto del kiosco es 9:16; con el `cover` del album se le comia media imagen, asi que
   se muestra entera sobre un fondo neutro. */
.foto-kiosco .tile-media { aspect-ratio: 3 / 4; cursor: pointer; }
.foto-kiosco .tile-media img { object-fit: contain; background: var(--bg2); }
.foto-kiosco__marca input {
  position: absolute; top: 8px; left: 8px; z-index: 2;
  width: 22px; height: 22px; cursor: pointer;
}
.foto-kiosco__marca input:checked ~ img { opacity: .55; }
.foto-kiosco:has(input:checked) { border-color: var(--danger, #d92b4b); border-width: 2px; }
.foto-kiosco__marca input:focus-visible ~ img { outline: 3px solid var(--cta); outline-offset: -3px; }
.foto-kiosco .tile-body { padding: 8px 10px 10px; }
.foto-kiosco .tile-nombre { margin: 0 0 2px; font-size: .86rem; overflow-wrap: anywhere; }

/* ── Marco 2026-11 ── */
/* Marco común (AT-CUMPLECLICK-029): barra en celular, menú fijo desde 768px. Cortes únicos: 768 y 1100. */
.marco { min-height: 100vh; }
.marco-barra {
  position: sticky; top: 0; z-index: 30; height: 56px; padding: 0 16px;
  display: flex; align-items: center; gap: 10px;
  background: var(--card-bg); border-bottom: 1px solid var(--border);
}
.marco-isotipo { display: block; flex: none; }
.marco-barra-titulo { flex: 1; min-width: 0; font-size: 1.15rem; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.marco-boton {
  min-height: 44px; padding: 0 14px; border-radius: var(--radius-sm); border: 1px solid var(--border);
  background: var(--card-bg); color: var(--text); font: inherit; font-size: 1rem; font-weight: 700;
  display: inline-flex; align-items: center; gap: 8px; cursor: pointer; text-decoration: none;
}
.marco-boton:hover { background: var(--primary-soft); }
.marco-boton svg, .marco-item svg, .marco-perfil svg { flex: none; }
.marco a:focus-visible, .marco button:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

.marco-menu {
  background: var(--card-bg); padding: 12px 14px 0; display: flex; flex-direction: column; gap: 2px;
  border-bottom: 1px solid var(--border);
}
.marco-menu-cabeza { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 0 0 4px; }
.marco-marca { display: inline-flex; align-items: center; gap: 8px; padding: 0 12px; font-size: 1.4rem; font-weight: 800; color: var(--primary-dark); }
.marco-cerrar { display: none; }
.marco-grupo { margin: 10px 0 0 12px; font-size: .8125rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--text-muted); }
.marco-item {
  min-height: 44px; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 10px;
  padding: 0 12px; font-size: 1rem; font-weight: 600; color: var(--text); text-decoration: none;
}
.marco-item:hover { background: var(--bg2); }
.marco-item.activa { background: var(--primary-soft); font-weight: 700; }
.marco-contador {
  margin-left: auto; min-width: 24px; height: 24px; padding: 0 7px; border-radius: 999px;
  background: var(--cta-dark); color: #fff; font-size: .8125rem; font-weight: 700; display: grid; place-items: center;
}
.marco-pie {
  margin-top: 12px; padding: 12px 12px 16px; border-top: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  /* Pegado al borde de abajo: en una pantalla baja el menú se desliza y «Salir» sigue a la mano. */
  position: sticky; bottom: 0; background: var(--card-bg);
}
.marco-pie form { margin: 0; }
.marco-quien { display: flex; flex-direction: column; min-width: 0; }
.marco-nombre { font-weight: 700; overflow-wrap: anywhere; }
.marco-perfil { min-height: 44px; display: inline-flex; align-items: center; gap: 6px; font-size: .9375rem; font-weight: 600; color: var(--text-muted); text-decoration: none; }
.marco-perfil:hover { color: var(--primary-dark); }

.marco-contenido { padding: 16px; min-width: 0; }
.marco-titulo { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 16px; }
/* En celular el título ya está en la barra: el h1 queda para lectores de pantalla. */
.marco-titulo h1 { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; margin: 0; font-size: 2rem; font-weight: 800; line-height: 1.1; }
.marco-subtitulo { margin: 2px 0 0; font-size: .9375rem; font-weight: 500; color: var(--text-muted); }
.marco-acciones { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

/* Sin JavaScript el menú ya está desplegado: el botón «Menú» de la barra no hace falta. */
html:not(.js) .marco-boton[data-abre] { display: none; }

/* Con JavaScript, en celular el menú parte plegado y se abre como panel sobre el contenido. */
@media (max-width: 767.98px) {
  .js .marco-menu {
    position: fixed; top: 0; left: 0; bottom: 0; z-index: 40; width: min(320px, 86vw);
    overflow-y: auto; border-right: 1px solid var(--border); border-bottom: 0;
    box-shadow: var(--shadow-hover); transform: translateX(-102%); visibility: hidden;
    transition: transform .2s ease, visibility 0s linear .2s;
  }
  .js .marco-menu.abierto { transform: none; visibility: visible; transition: transform .2s ease, visibility 0s; }
  .js .marco-cerrar { display: inline-flex; }
}
@media (min-width: 768px) {
  .marco { display: flex; align-items: flex-start; }
  .marco-barra, .marco-cerrar, .js .marco-cerrar { display: none; }
  .marco-menu {
    position: sticky; top: 0; height: 100vh; overflow-y: auto; flex: none; width: 212px;
    border-bottom: 0; border-right: 1px solid var(--border); padding: 18px 14px 0;
  }
  .marco-pie { margin-top: auto; flex-wrap: wrap; }
  .marco-menu { overscroll-behavior: contain; }
  .marco-contenido { flex: 1; padding: 24px 28px; }
  .marco-titulo h1 { position: static; width: auto; height: auto; overflow: visible; clip: auto; white-space: normal; }
}
@media (min-width: 1100px) {
  .marco-menu { width: 240px; }
  .marco-contenido { padding: 28px 32px; max-width: 1200px; }
}
@media (prefers-reduced-motion: reduce) {
  .js .marco-menu, .js .marco-menu.abierto { transition: none; }
}

/* ── Reglas de tamaño 2026-11 ── */
/* Reglas comunes (AT-CUMPLECLICK-029, spec §7): campos a 16px, controles de 44px, foco visible, piso de 12px. */
/* `!important` solo en font-size y min-height: hay reglas con clase (`.cobro-grid input`, `.fotos-opcion select`, los campos de archivo) y estilos de cada página que, con más especificidad, harían perder estas reglas sin avisar. */
input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="color"]), select, textarea { font-size: max(16px, 1rem) !important; }
.btn, .tab, .filtro, .asset-filter,
label:has(> input[type="checkbox"]), label:has(> input[type="radio"]),
input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="color"]), select,
input[type="file"]::file-selector-button { min-height: 44px !important; }
input[type="file"]::file-selector-button { font: inherit; cursor: pointer; }
/* Casillas: se dibujan chicas, pero la etiqueta que las envuelve da la zona de toque de 44px. */
.checkbox-field, .check-row, .fotos-todas, .fotos-opcion { min-height: 44px; }
.tile-marca { display: grid; place-items: center; min-width: 44px; min-height: 44px; }
:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
.small, .muted.small { font-size: max(12px, .85rem); }
.badge, .chip { font-size: max(12px, .75rem); }
/* Piso de 12px: cada selector con letra menor sube a .75rem (12px). */
.kpi-text span, .production-steps span, .asset-group-label, .asset-meta-list dt,
.envios__pdf, .profile-field-cell > span, .production-studio .eyebrow { font-size: .75rem; }
code { font-size: max(12px, .88em); }

/* ── Fiestas 2026-11 ── */
/* Lista de fiestas (AT-CUMPLECLICK-029, tarea A5): tarjeta corta, filtros, buscador y cuadro «Más». */
.fiestas-barra { display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px; }
.filtros { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 4px; scrollbar-width: thin; }
.filtro {
  flex: none; display: inline-flex; align-items: center; padding: 0 16px; border-radius: 999px;
  background: var(--primary-soft); color: var(--text); font-weight: 700; text-decoration: none; white-space: nowrap;
}
.filtro:hover { background: var(--border); }
.filtro.activo { background: var(--primary); color: #fff; }
.buscador { display: flex; gap: 8px; }
.buscador input[type="search"] {
  flex: 1; min-width: 0; padding: 0 12px; border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  background: #fff; color: var(--text); font-family: var(--font-body);
}
.buscador .btn { width: auto; flex: none; }

/* 300 px y no 320: a 1280 px el contenido mide 976 px y con 320 solo caben dos columnas (la maqueta aprobada trae tres). */
.fiestas-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr)); gap: 14px; }
.fiesta { display: flex; flex-direction: column; gap: 10px; min-width: 0; border-top: 3px solid var(--chip-accent, var(--primary)); }
.fiesta-cabeza { display: flex; flex-direction: column; gap: 6px; }
.fiesta-nombre { margin: 0; font-size: 1.1rem; line-height: 1.25; overflow-wrap: anywhere; }
.fiesta-pastillas { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.fiesta-datos { margin: 0; overflow-wrap: anywhere; }
.fiesta-acciones { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: auto; }
.fiesta-op { width: 100%; justify-content: center; gap: 8px; min-width: 0; }
.fiesta-op svg { flex: none; }
.fiesta-op.copied { background: var(--success-soft); color: var(--success); }
.fiesta-peligro { color: var(--danger); background: var(--danger-soft); }

/* El cuadro «Más»: hoja desde abajo en celular, cuadro centrado de 420px desde tablet. */
.hoja {
  border: 0; padding: 0; background: var(--card-bg); color: var(--text); box-shadow: var(--shadow-hover);
  width: 100%; max-width: none; max-height: 85dvh; margin: auto 0 0; overflow: auto;
  border-radius: var(--radius) var(--radius) 0 0;
}
.hoja::backdrop { background: rgba(40, 20, 70, .45); }
.hoja-cuerpo { padding: 16px; display: flex; flex-direction: column; gap: 14px; }
.hoja-cabeza { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; }
.hoja-cabeza h2 { margin: 0; font-size: 1.1rem; line-height: 1.25; overflow-wrap: anywhere; }
.hoja-cabeza .btn { width: auto; flex: none; }
.hoja-grupo { display: flex; flex-direction: column; gap: 8px; }
.hoja-grupo h3 { margin: 0; font-size: .8125rem; letter-spacing: .07em; text-transform: uppercase; color: var(--text-muted); }
.hoja .fiesta-op { justify-content: flex-start; }
.hoja-form { display: flex; margin: 0; }
.hoja-form .btn { width: 100%; }
.hoja-invitado { flex-direction: column; gap: 8px; }
.hoja-etiqueta { display: flex; align-items: center; gap: 8px; font-weight: 700; }
.hoja-invitado input[type="text"], .hoja-invitado select {
  min-width: 0; padding: 0 12px; border: 1.5px solid var(--border); border-radius: var(--radius-sm);
  background: #fff; color: var(--text); font-family: var(--font-body);
}
@media (prefers-reduced-motion: no-preference) {
  .hoja[open] { animation: hoja-sube .2s ease; }
  @keyframes hoja-sube { from { transform: translateY(24px); opacity: 0; } to { transform: none; opacity: 1; } }
}
@media (min-width: 768px) {
  .hoja { width: 420px; max-width: calc(100vw - 32px); margin: auto; border-radius: var(--radius); }
}
@media (min-width: 1100px) {
  .fiestas-barra { flex-direction: row; align-items: center; justify-content: space-between; }
  .buscador { width: 360px; }
}

/* ── Arreglos puntuales 2026-11 ── */
/* Temáticas: con `inline-flex` cada <strong> del aviso de límites era una columna; en celular el aviso es un párrafo. */
@media (max-width: 767px) { .upload-limits { display: block; } .upload-limits svg { vertical-align: -3px; margin-right: 6px; } }
/* Perfil del protagonista: la barra «Guardar» mide 128px cuando el texto se parte (bajo 1100px) y 72px en una línea; el formulario reserva su alto más 16px para que no tape el último campo. */
#profile-form { --barra-guardar: 128px; padding-bottom: calc(var(--barra-guardar) + 16px); }
#profile-form .profile-savebar { margin-bottom: calc(var(--barra-guardar) * -1); }
@media (min-width: 1100px) { #profile-form { --barra-guardar: 72px; } }
