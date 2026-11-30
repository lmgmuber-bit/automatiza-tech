// Genera public/admin/_iconos.php desde @phosphor-icons/core (peso regular).
// Uso: node scripts/generar-iconos-admin.mjs
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = join(dirname(fileURLToPath(import.meta.url)), '..');
const NOMBRES = ['confetti', 'tent', 'calendar-dots', 'tray', 'palette', 'chat-circle-dots', 'megaphone', 'seal-check', 'chart-line-up', 'tag', 'users-three', 'gear-six', 'user-circle', 'sign-out', 'list', 'x', 'dots-three', 'pencil-simple', 'images', 'qr-code', 'game-controller', 'book-open', 'envelope-simple', 'signature', 'power', 'star', 'user-plus', 'receipt', 'copy', 'arrow-square-out', 'copy-simple', 'trash', 'graduation-cap', 'buildings', 'plus', 'check', 'warning', 'arrow-left', 'magnifying-glass', 'download-simple', 'lock', 'link', 'caret-right', 'phone', 'image', 'video', 'arrow-clockwise', 'caret-up', 'caret-down'];
const carpeta = join(raiz, 'node_modules/@phosphor-icons/core/assets/regular');

const filas = NOMBRES.map((n) => {
  let svg;
  try { svg = readFileSync(join(carpeta, `${n}.svg`), 'utf8'); }
  catch { console.error(`Falta el ícono "${n}" en @phosphor-icons/core 2.1.1`); process.exit(1); }
  const m = svg.match(/<svg[^>]*>([\s\S]*?)<\/svg>/);
  if (!m) { console.error(`SVG ilegible: ${n}`); process.exit(1); }
  const interior = m[1].trim();
  if (interior.includes("'") || interior.includes('<?')) { console.error(`Contenido no permitido en ${n}`); process.exit(1); }
  return `    '${n}' => '${interior}',`;
});

const php = `<?php
// GENERADO: no editar a mano. Fuente: scripts/generar-iconos-admin.mjs (@phosphor-icons/core 2.1.1, peso regular).
if (!defined('ADMIN_ICONOS')) {
    define('ADMIN_ICONOS', [
${filas.join('\n')}
    ]);
}

if (!function_exists('admin_icono')) {
    /** SVG inline de Phosphor. Sin etiqueta es decorativo (aria-hidden); con etiqueta lleva role="img". */
    function admin_icono(string $nombre, int $tam = 20, string $etiqueta = ''): string
    {
        if (!isset(ADMIN_ICONOS[$nombre])) {
            error_log('admin_icono: ícono desconocido "' . $nombre . '"');
            return '';
        }
        $acc = $etiqueta === ''
            ? 'aria-hidden="true" focusable="false"'
            : 'role="img" aria-label="' . htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') . '"';
        return '<svg class="ico" viewBox="0 0 256 256" width="' . $tam . '" height="' . $tam . '" fill="currentColor" ' . $acc . '>' . ADMIN_ICONOS[$nombre] . '</svg>';
    }
}
`;
writeFileSync(join(raiz, 'public/admin/_iconos.php'), php);
console.log(`_iconos.php: ${NOMBRES.length} íconos`);
