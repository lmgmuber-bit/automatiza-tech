// Medición responsiva del panel de CumpleClick (AT-CUMPLECLICK-029). No arregla nada: solo mide.
// Uso (desde CumpleBooth/):
//   CC_QA_PHP=<php.exe> CC_QA_CHROME=<chrome.exe> [CC_QA_OUT=<carpeta>] node tests/backend/panel-responsivo.cjs [--estricto] [--excluir=a.php,b.php] [--solo=index.php,agenda.php]
// Levanta un php -S efímero con SQLite y una clave maestra efímera (nunca se imprime ni se guarda).
const fs = require('node:fs'), path = require('node:path'), os = require('node:os'), cp = require('node:child_process'), crypto = require('node:crypto'), net = require('node:net');
const puppeteer = require('puppeteer-core');
const arg = (n) => { const a = process.argv.find((x) => x.startsWith('--' + n + '=')); return a ? a.slice(n.length + 3).split(',').map((s) => s.trim()).filter(Boolean) : []; };
const estricto = process.argv.includes('--estricto'), excluir = arg('excluir'), solo = arg('solo');
const root = path.resolve(__dirname, '../..'), php = process.env.CC_QA_PHP || 'php', chrome = process.env.CC_QA_CHROME;
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'cc-panel-resp-'));
const out = process.env.CC_QA_OUT || path.join(tmp, 'evidencia');
fs.mkdirSync(out, { recursive: true });
for (const d of ['state', 'photos', 'sessions', 'acceptances', 'profiles', 'invitations']) fs.mkdirSync(path.join(tmp, d));
const ANCHOS = [[360, 740], [390, 844], [768, 1024], [1024, 768], [1280, 800]], CAPTURAS = [360, 768, 1280];
const F = 'ej-lucia-hielo';
// [nombre de pantalla, archivo .php, ruta con consulta]
const PANTALLAS = [
  ['index/fiestas', 'index.php', '/admin/index.php'], ['index/temas', 'index.php', '/admin/index.php?view=temas'],
  ['index/tema', 'index.php', '/admin/index.php?view=tema&slug=carreras'], ['index/nueva', 'index.php', '/admin/index.php?action=nueva'],
  ['index/editar', 'index.php', '/admin/index.php?action=editar&slug=' + F],
  ['agenda', 'agenda.php', '/admin/agenda.php'], ['contenido', 'contenido.php', '/admin/contenido.php'], ['leads', 'leads.php', '/admin/leads.php'],
  ['marca', 'marca.php', '/admin/marca.php'], ['mensajes', 'mensajes.php', '/admin/mensajes.php?p=' + F], ['comprobante', 'comprobante.php', '/admin/comprobante.php?p=' + F],
  ['planes', 'planes.php', '/admin/planes.php'], ['finanzas', 'finanzas.php', '/admin/finanzas.php'], ['ajustes', 'ajustes.php', '/admin/ajustes.php'],
  ['usuarios', 'usuarios.php', '/admin/usuarios.php'], ['perfil', 'perfil.php', '/admin/perfil.php'],
  ['invitations', 'invitations.php', '/admin/invitations.php?party=' + F], ['aceptaciones', 'aceptaciones.php', '/admin/aceptaciones.php?party=' + F],
  ['event-profile', 'event-profile.php', '/admin/event-profile.php?party=' + F], ['ferias', 'ferias.php', '/admin/ferias.php'], ['ferias/nueva', 'ferias.php', '/admin/ferias.php?nueva=1'], ['album', 'album.php', '/admin/album.php?party=' + F],
].filter((p) => !solo.length || solo.includes(p[1]));

// Se ejecuta dentro de la página.
function medir() {
  const d = document, de = d.documentElement, w = innerWidth;
  const nombre = (e) => e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (typeof e.className === 'string' && e.className.trim() ? '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.') : '');
  const visible = (e) => {
    const r = e.getBoundingClientRect(), cs = getComputedStyle(e);
    if (!(r.width > 0 && r.height > 0) || cs.visibility === 'hidden' || cs.display === 'none') return false;
    return !(r.left >= w || r.right <= 0); // fuera de pantalla (menú plegado) no cuenta
  };
  const todos = [...d.body.querySelectorAll('*')].filter((e) => !/^(SCRIPT|STYLE|OPTION|NOSCRIPT|PATH|SVG)$/i.test(e.tagName) && visible(e));
  const sel = 'a.btn,button,.tab,input,select,[type=file]';
  const controles = [], vistos = new Set();
  for (const e of d.body.querySelectorAll(sel)) {
    if (!visible(e) || (e.tagName === 'INPUT' && e.type === 'hidden')) continue;
    let t = e;
    if (e.tagName === 'INPUT' && /^(checkbox|radio)$/.test(e.type)) { const l = e.closest('label') || (e.id && d.querySelector('label[for="' + CSS.escape(e.id) + '"]')); if (l && visible(l)) t = l; }
    if (vistos.has(t)) continue; vistos.add(t);
    controles.push([t, t.getBoundingClientRect().height]);
  }
  const bajo44 = controles.filter(([, h]) => Math.round(h * 10) / 10 < 44).map(([e, h]) => nombre(e) + '(' + Math.round(h) + ')');
  const textLike = /^(text|email|tel|number|url|search|password|date|time|datetime-local|month|week|)$/;
  const campos = todos.filter((e) => e.tagName === 'SELECT' || e.tagName === 'TEXTAREA' || (e.tagName === 'INPUT' && textLike.test(e.type)));
  const bajo16 = campos.filter((e) => parseFloat(getComputedStyle(e).fontSize) < 16).map((e) => nombre(e) + '(' + parseFloat(getComputedStyle(e).fontSize) + ')');
  const bajo12 = todos.filter((e) => [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 0) && parseFloat(getComputedStyle(e).fontSize) < 12)
    .map((e) => nombre(e) + '(' + parseFloat(getComputedStyle(e).fontSize) + ')');
  const barras = [...d.querySelectorAll('.marco-barra,.tabs,.topbar')].filter(visible);
  const menuFin = barras.length ? Math.round(Math.max(...barras.map((b) => b.getBoundingClientRect().bottom))) : -1;
  const lista = d.querySelector('.fiestas-lista,.party-list,.lista-fiestas');
  const dedup = (a) => { const m = {}; a.forEach((x) => { m[x] = (m[x] || 0) + 1; }); return Object.entries(m).sort((a, b) => b[1] - a[1]).slice(0, 6).map(([k, v]) => k + (v > 1 ? ' x' + v : '')); };
  return {
    titulo: d.title, marco: !!d.querySelector('.marco-barra'),
    desborde: Math.max(0, Math.max(de.scrollWidth, d.body.scrollWidth) - w),
    menu_fin: menuFin, campos_bajo_16: bajo16.length, controles_bajo_44: bajo44.length, textos_bajo_12: bajo12.length,
    alto: de.scrollHeight, alto_lista_fiestas: lista ? Math.round(lista.getBoundingClientRect().height) : null,
    detalle: { campos: dedup(bajo16), controles: dedup(bajo44), textos: dedup(bajo12) },
  };
}

let browser, server;
const limpia = (m) => String(m).replace(/[a-f0-9]{32,}/gi, '[oculto]');
(async () => {
  const probe = net.createServer(); await new Promise((r) => probe.listen(0, '127.0.0.1', r)); const port = probe.address().port; await new Promise((r) => probe.close(r));
  const base = 'http://127.0.0.1:' + port, pass = crypto.randomBytes(24).toString('hex');
  const env = { ...process.env, CC_AUDIT_ROOT: root, CC_QA_PASSWORD: pass, CUMPLECLICK_CONFIG_FILE: path.join(tmp, 'no-config.php'), CC_STORAGE_MODE: 'db',
    CC_PDO_DSN: 'sqlite:' + path.join(tmp, 'test.sqlite'), CC_PDO_USER: '', CC_PDO_PASSWORD: '', CC_APP_HMAC_KEY: crypto.randomBytes(32).toString('hex'), CC_PUBLIC_BASE_URL: base,
    CC_PHOTO_DIR: path.join(tmp, 'photos'), CC_STATE_DIR: path.join(tmp, 'state'), CC_ACCEPTANCE_DIR: path.join(tmp, 'acceptances'), CC_EVENT_PROFILE_DIR: path.join(tmp, 'profiles'), CC_EVENT_PROFILE_ENABLED: '1',
    CC_INVITATION_DIR: path.join(tmp, 'invitations'), CC_AJUSTES_PATH: path.join(tmp, 'ajustes.json'), CC_SMTP_HOST: '', CC_SMTP_USER: '', CC_SMTP_PASSWORD: '', CC_NOTIFY_EMAIL: '', CC_LEADS_NOTIFY_EMAIL: '' };
  env.CC_ADMIN_PASSWORD_HASH = cp.execFileSync(php, ['-r', "echo password_hash(getenv('CC_QA_PASSWORD'),PASSWORD_DEFAULT);"], { env, encoding: 'utf8', windowsHide: true }).trim();
  cp.execFileSync(php, [path.join(__dirname, 'seed-panel-responsivo.php')], { env, stdio: 'pipe', windowsHide: true });
  server = cp.spawn(php, ['-d', 'session.save_path=' + path.join(tmp, 'sessions'), '-S', '127.0.0.1:' + port, '-t', path.join(root, 'public')], { env, stdio: 'ignore', windowsHide: true });
  let listo = false; for (let i = 0; i < 60; i++) { try { await fetch(base + '/admin/login.php'); listo = true; break; } catch {} await new Promise((r) => setTimeout(r, 100)); }
  if (!listo) throw Error('Servidor de prueba no disponible');
  browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--disable-background-networking'] });
  const page = await browser.newPage();
  await page.setRequestInterception(true);
  page.on('request', (r) => (r.url().startsWith(base) || r.url().startsWith('data:') || r.url().startsWith('blob:')) ? r.continue() : r.abort());
  await page.setViewport({ width: 1280, height: 800 });
  await page.goto(base + '/admin/maestro.php', { waitUntil: 'networkidle0' }); await page.type('[name=password]', pass);
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type=submit]')]);
  if (/\/(?:login|maestro)\.php/.test(page.url())) throw Error('No se inició sesión de prueba');
  const filas = [];
  for (const [w, h] of ANCHOS) {
    await page.setViewport({ width: w, height: h, deviceScaleFactor: 1, isMobile: w < 768, hasTouch: w < 1100 });
    for (const [nombre, archivo, url] of PANTALLAS) {
      const fila = { pantalla: nombre, archivo, url, ancho: w, excluida: excluir.includes(archivo) };
      try {
        const r = await page.goto(base + url, { waitUntil: 'networkidle2', timeout: 25000 });
        fila.http = r.status(); fila.final = page.url().replace(base, '');
        if (fila.http !== 200 || /\/(?:login|maestro)\.php/.test(page.url())) { fila.error = 'HTTP ' + fila.http + ' -> ' + fila.final; }
        else {
          Object.assign(fila, await page.evaluate(medir));
          if (CAPTURAS.includes(w)) {
            const dir = path.join(out, 'capturas', String(w)); fs.mkdirSync(dir, { recursive: true });
            await page.screenshot({ path: path.join(dir, nombre.replace(/[\/?&=]/g, '_') + '.jpg'), type: 'jpeg', quality: 55, fullPage: true });
          }
        }
      } catch (e) { fila.error = limpia(e.message).slice(0, 160); }
      filas.push(fila);
    }
  }
  fs.writeFileSync(path.join(out, 'resultados.json'), JSON.stringify(filas, null, 1));
  // Tabla resumida
  const col = (s, n) => String(s).padEnd(n);
  console.log(col('pantalla', 15) + col('ancho', 6) + col('desb', 6) + col('menu', 6) + col('c<16', 6) + col('ctl<44', 7) + col('t<12', 6) + col('alto', 7) + 'nota');
  for (const f of filas) {
    if (f.error) { console.log(col(f.pantalla, 15) + col(f.ancho, 6) + 'ERROR ' + f.error + (f.excluida ? ' (excluida)' : '')); continue; }
    console.log(col(f.pantalla, 15) + col(f.ancho, 6) + col(f.desborde, 6) + col(f.menu_fin, 6) + col(f.campos_bajo_16, 6) + col(f.controles_bajo_44, 7) + col(f.textos_bajo_12, 6) + col(f.alto, 7)
      + (f.alto_lista_fiestas != null && f.ancho === 360 ? 'lista=' + f.alto_lista_fiestas + ' ' : '') + (f.excluida ? 'excluida' : ''));
  }
  const motivos = [];
  for (const f of filas) {
    if (f.excluida) continue;
    const m = (t) => motivos.push(f.pantalla + '@' + f.ancho + ': ' + t);
    if (f.error) { m('error ' + f.error); continue; }
    if (f.desborde > 0) m('desborde ' + f.desborde + 'px');
    if (f.ancho <= 390 && f.menu_fin > 60) m('menu_fin ' + f.menu_fin);
    if (f.campos_bajo_16) m(f.campos_bajo_16 + ' campos <16px');
    if (f.controles_bajo_44) m(f.controles_bajo_44 + ' controles <44px');
    if (f.textos_bajo_12) m(f.textos_bajo_12 + ' textos <12px');
    if (f.ancho === 360 && f.alto_lista_fiestas != null && f.alto_lista_fiestas >= 2400) m('lista de fiestas ' + f.alto_lista_fiestas + 'px');
  }
  const salteadas = [...new Set(filas.filter((f) => f.excluida).map((f) => f.archivo))];
  if (salteadas.length) console.log('Excluida(s) de --estricto: ' + salteadas.join(', '));
  console.log('Incumplimientos: ' + motivos.length + (estricto ? ' (modo estricto)' : ' (modo informe)'));
  console.log('Resultados: ' + path.join(out, 'resultados.json'));
  process.exitCode = estricto && motivos.length ? 1 : 0;
})().catch((e) => { console.error('FAIL PANEL-RESPONSIVO: ' + limpia(e.message)); process.exitCode = 1; }).finally(async () => {
  if (browser) await browser.close();
  if (server && server.exitCode === null) { const salio = new Promise((r) => server.once('exit', r)); server.kill(); await salio; }
  fs.rmSync(tmp, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 });
});
