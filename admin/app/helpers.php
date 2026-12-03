<?php
/**
 * Helpers globales disponibles en toda la aplicación (controladores y vistas).
 */

/** Escape HTML: SIEMPRE usarlo al imprimir datos de usuario en las vistas. */
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

/** Enmascara documentos/teléfonos para mostrarlos en listados. */
function enmascarar(?string $valor): string
{
    $v = (string)$valor;
    if (strlen($v) <= 6) return $v;
    return substr($v, 0, 3) . '··· ' . substr($v, -3);
}

/** URL absoluta de la app (con o sin URLs bonitas según USE_REWRITE). */
function url(string $ruta = ''): string
{
    $ruta = ltrim($ruta, '/');
    if (defined('USE_REWRITE') && USE_REWRITE === false) {
        // Modo compatible: no depende del .htaccess
        return $ruta === '' ? APP_URL . '/index.php' : APP_URL . '/index.php?url=' . $ruta;
    }
    return APP_URL . '/' . $ruta;
}

/** URL con parámetros (?a=1&b=2), sirva o no el .htaccess. */
function url_con(string $ruta, array $q = []): string
{
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    if (!$q) return url($ruta);
    return url($ruta) . ((defined('USE_REWRITE') && USE_REWRITE === false) ? '&' : '?') . http_build_query($q);
}

/** Pesos colombianos: 1250000 -> "$ 1.250.000" */
function pesos(int|float $v): string
{
    return "$\u{00A0}" . number_format((float)$v, 0, ',', '.');   // espacio que no se parte
}

/** Fecha legible en español corto: 14/07/2026 6:00 p.m. */
function fecha_co(?string $fechaSql): string
{
    if (!$fechaSql) return '—';
    $ts = strtotime($fechaSql);
    return date('d/m/Y g:i a', $ts);
}

/* ------------------------------------------------------------
   Polyfills mínimos por si el hosting no tiene ext-mbstring.
   (En cPanel suele estar activa; esto es un seguro adicional.)
   ------------------------------------------------------------ */
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $s): string { return strtoupper($s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $i, ?int $l = null): string { return $l === null ? substr($s, $i) : substr($s, $i, $l); }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int { return strlen($s); }
}

/** Ruta actual del router ("dashboard", "simpatizantes/crear"…), saneada igual que Core\App. */
function ruta_actual(): string
{
    $url = trim(preg_replace('/[^a-zA-Z0-9\/_-]/', '', $_GET['url'] ?? ''), '/');
    return strtolower($url !== '' ? $url : 'dashboard');
}

/** Íconos de línea (24×24) del menú y las tarjetas. Heredan el color del texto. */
function icono(string $nombre): string
{
    static $trazos = [
        'inicio'    => '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>',
        'personas'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><circle cx="17" cy="9" r="2.5"/><path d="M16.5 14.2c2.8.3 5 2.4 5 5.8"/>',
        'registrar' => '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20c0-3.6 2.9-6 6.5-6 1.4 0 2.6.3 3.6.9"/><path d="M18 14v6M15 17h6"/>',
        'verificar' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16.2 9.5"/>',
        'tareas'    => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1"/><path d="M8.5 10.5l1.5 1.5 3-3M8.5 16l1.5 1.5 3-3"/><path d="M15.5 11h1M15.5 16.5h1"/>',
        'whatsapp'  => '<path d="M4.5 19.5l1.2-3.6A8 8 0 1 1 8.6 18.7z"/><path d="M9 9.2c.3 2.4 2.3 4.6 4.8 5.3l1.2-1.2 1.8.9-.5 1.6c-3.8.3-7.6-3.4-7.4-7.2l1.6-.5.9 1.8z"/>',
        'red'       => '<circle cx="12" cy="5" r="2.5"/><circle cx="5" cy="18.5" r="2.5"/><circle cx="19" cy="18.5" r="2.5"/><circle cx="12" cy="13" r="2"/><path d="M12 7.5V11M10.4 14.3l-3.4 2.6M13.6 14.3l3.4 2.6"/>',
        'mapa'      => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'equipo'    => '<path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/>',
        'catalogos' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'candado'   => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 14.5v2.5"/>',
        'salir'     => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
        'trofeo'    => '<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4"/><path d="M12 13v4M8.5 20.5h7M10 17h4"/>',
        'historias' => '<path d="M4 4.5h16a1 1 0 0 1 1 1V16a1 1 0 0 1-1 1h-8l-4.5 3.5V17H4a1 1 0 0 1-1-1V5.5a1 1 0 0 1 1-1z"/><path d="M12 13.6s-3.4-1.9-3.4-4a1.7 1.7 0 0 1 3.4-.5 1.7 1.7 0 0 1 3.4.5c0 2.1-3.4 4-3.4 4z"/>',
        'eventos' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M8 14h3M8 17h3"/>',
        'videos' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9v6l5-3z" fill="currentColor" stroke="none"/>',
        'fechas' => '<path d="M3 4h18v2H3z"/><path d="M5 8h14v12H5z"/><path d="M8 12h8M8 16h8"/>',
        'mensajes'  => '<path d="M3 10v4a1 1 0 0 0 1 1h3l5 4V5L7 9H4a1 1 0 0 0-1 1z"/><path d="M16 8.5a5 5 0 0 1 0 7"/><path d="M19 6a8.5 8.5 0 0 1 0 12"/>',
        'organizacion' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M10.5 12.5v2h3v-2"/>',
        'megafono'  => '<path d="M4 10v4a1 1 0 0 0 1 1h2.5L15 19V5L7.5 9H5a1 1 0 0 0-1 1z"/><path d="M18.5 9.5a3.5 3.5 0 0 1 0 5"/><path d="M7.5 15l1.2 4.5h2.3"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . ($trazos[$nombre] ?? '') . '</svg>';
}

/**
 * Token PÚBLICO de Mapbox (pk.…) definido en config.php, o null (se usa
 * OpenStreetMap). Un token secreto (sk.…) jamás se envía al navegador.
 */
function mapbox_token(): ?string
{
    if (!defined('MAPBOX_TOKEN')) return null;
    $token = trim((string)MAPBOX_TOKEN);
    return preg_match('/^pk\.[A-Za-z0-9._-]{20,}$/', $token) ? $token : null;
}

/** Si MAPBOX_TOKEN está mal configurado, el motivo (para avisarle a la dirección). */
function mapbox_problema(): ?string
{
    if (!defined('MAPBOX_TOKEN') || trim((string)MAPBOX_TOKEN) === '' || mapbox_token()) return null;
    return str_starts_with(trim((string)MAPBOX_TOKEN), 'sk.')
        ? 'El MAPBOX_TOKEN de config.php es un token SECRETO (sk.…): no se usa porque quedaría expuesto en el navegador. Pon el token público (pk.…).'
        : 'El MAPBOX_TOKEN de config.php no tiene el formato de un token público de Mapbox (pk.…).';
}

/** Opciones del mapa para mapa.js: token, estilo inicial y logo de Mapbox. */
function mapa_opciones(string $estilo, bool $rueda = true): string
{
    return json_encode([
        'mapbox' => mapbox_token(),
        'estilo' => $estilo,
        'rueda'  => $rueda,
        'logo'   => asset('assets/img/mapbox-logo.svg'),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

/** URL de archivos estáticos (css/js/img): siempre ruta directa, sin router. */
function asset(string $ruta): string
{
    $ruta = ltrim($ruta, '/');
    // ?v=fecha de modificación: tras cada actualización el navegador descarga
    // la versión nueva en vez de usar la vieja guardada en caché
    $archivo = dirname(__DIR__) . '/' . $ruta;
    return APP_URL . '/' . $ruta . (is_file($archivo) ? '?v=' . filemtime($archivo) : '');
}
