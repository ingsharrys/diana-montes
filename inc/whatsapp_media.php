<?php
/**
 * Plantillas con imagen o video en el encabezado.
 *
 * - Al crearla desde la plataforma, el archivo se guarda en uploads/wa/ (es público:
 *   Meta lo descarga de ahí en cada envío) y además se sube a Meta como ejemplo para
 *   la revisión (API de carga reanudable, con el id de la app).
 * - Una plantilla con imagen o video creada en WhatsApp Manager se trae con «Traer
 *   plantillas de Meta», que además baja la imagen o el video de ejemplo que tiene allá
 *   y lo deja como el archivo que se envía. Se cambia en Plantillas o en Contactos (📎).
 * - En cada envío va el componente "header" con el enlace al archivo.
 */

/** Formato => [nombre, tipos permitidos (MIME => extensión), MB máximos, "la imagen", "imágenes"] */
const WA_MEDIA = [
    'IMAGE' => ['Imagen', ['image/jpeg' => 'jpg', 'image/png' => 'png'], 5, 'la imagen', 'imágenes'],
    'VIDEO' => ['Video', ['video/mp4' => 'mp4'], 16, 'el video', 'videos'],
];

function wa_media_dir(): string
{
    return dirname(__DIR__) . '/uploads/wa';
}

function wa_media_url(string $archivo): string
{
    return rtrim(wa_sitio(), '/') . '/uploads/wa/' . rawurlencode($archivo);
}

/** Lo máximo que deja subir el servidor (upload_max_filesize y post_max_size), en bytes; 0 si no se sabe. */
function wa_limite_subida(): int
{
    $bytes = function ($v): int {
        $v = trim((string)$v);
        $n = (float)$v;
        return (int)match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
    };
    $l = array_filter([$bytes(ini_get('upload_max_filesize')), $bytes(ini_get('post_max_size'))]);
    return $l ? (int)min($l) : 0;
}

/** Guarda el archivo subido para el encabezado (valida tipo y tamaño). Devuelve [ruta, url, mime, error]. */
function wa_media_guardar(array $f, string $formato): array
{
    $tipo = WA_MEDIA[$formato] ?? null;
    if (!$tipo) return [null, null, null, 'Tipo de encabezado no válido.'];
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return [null, null, null, 'El archivo pesa más de lo que deja subir el servidor (' . ini_get('upload_max_filesize') . '). Súbelo más liviano o aumenta el límite en cPanel.'];
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)($f['tmp_name'] ?? ''))) return [null, null, null, 'Elige ' . $tipo[3] . ' que va en el encabezado.'];
    return wa_media_almacenar((string)$f['tmp_name'], $formato, true);
}

/**
 * Revisa un archivo (su tipo real, no la extensión, y su tamaño) y lo deja en uploads/wa
 * con un nombre aleatorio. $subido: viene de un formulario; si no, se copia (el temporal
 * lo borra quien llama). Devuelve [ruta, url, mime, error].
 */
function wa_media_almacenar(string $origen, string $formato, bool $subido): array
{
    $tipo = WA_MEDIA[$formato] ?? null;
    if (!$tipo || !is_file($origen)) return [null, null, null, 'Tipo de encabezado no válido.'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($origen);
    if ($mime === 'application/mp4') $mime = 'video/mp4';
    if (!isset($tipo[1][$mime])) return [null, null, null, $formato === 'IMAGE' ? 'La imagen debe ser JPG o PNG.' : 'El video debe ser MP4.'];
    if ($formato === 'VIDEO') {   // un MP4 de verdad empieza con la marca "ftyp"
        $h = @fopen($origen, 'rb');
        $cab = $h ? (string)fread($h, 12) : '';
        if ($h) fclose($h);
        if (strlen($cab) < 12 || substr($cab, 4, 4) !== 'ftyp') return [null, null, null, 'El archivo no es un MP4 válido.'];
    }
    if ((int)filesize($origen) > $tipo[2] * 1048576) return [null, null, null, 'WhatsApp acepta ' . $tipo[4] . ' de máximo ' . $tipo[2] . ' MB.'];
    $dir = wa_media_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return [null, null, null, 'No se pudo crear la carpeta uploads/wa en el servidor.'];
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php\\d?|phtml|phar)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    // Nombre aleatorio, nunca el que trae el archivo
    $archivo = strtolower($formato) . '-' . bin2hex(random_bytes(12)) . '.' . $tipo[1][$mime];
    $ok = $subido ? move_uploaded_file($origen, $dir . '/' . $archivo) : copy($origen, $dir . '/' . $archivo);
    if (!$ok) return [null, null, null, 'No se pudo guardar el archivo en uploads/wa.'];
    @chmod($dir . '/' . $archivo, 0644);
    return [$dir . '/' . $archivo, wa_media_url($archivo), $mime, null];
}

/** ¿El enlace es de Meta? Solo de ahí se descargan ejemplos (o del servidor de la API configurada, para pruebas). */
function wa_media_enlace_de_meta(string $url): bool
{
    $u = parse_url($url) ?: [];
    $host = strtolower((string)($u['host'] ?? ''));
    $esquema = strtolower((string)($u['scheme'] ?? ''));
    if ($host === '' || !in_array($esquema, ['http', 'https'], true) || isset($u['user'])) return false;
    $api = parse_url((string)wa_cfg('WA_API_BASE', 'https://graph.facebook.com')) ?: [];
    if ($host === strtolower((string)($api['host'] ?? '')) && $esquema === strtolower((string)($api['scheme'] ?? ''))) return true;
    return $esquema === 'https' && (bool)preg_match('/(^|\.)(whatsapp\.net|fbcdn\.net|fbsbx\.com|facebook\.com)$/', $host);
}

/**
 * Descarga la imagen o el video de ejemplo que tiene una plantilla en Meta (la que se
 * creó en WhatsApp Manager) y lo deja en uploads/wa para enviarlo. Devuelve [url, error].
 */
function wa_media_descargar(string $url, string $formato): array
{
    $tipo = WA_MEDIA[$formato] ?? null;
    if (!$tipo || !wa_media_enlace_de_meta($url)) return [null, 'El ejemplo no viene de Meta.'];
    $tmp = @tempnam(sys_get_temp_dir(), 'wa_');
    $fh = $tmp ? @fopen($tmp, 'wb') : false;
    if (!$fh) return [null, 'No se pudo crear un archivo temporal en el servidor.'];
    $max = $tipo[2] * 1048576;
    $bytes = 0;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
        CURLOPT_WRITEFUNCTION  => function ($ch, string $datos) use ($fh, &$bytes, $max): int {
            $bytes += strlen($datos);
            return $bytes > $max ? 0 : (int)fwrite($fh, $datos);   // devolver 0 corta la descarga
        },
    ]);
    $ok = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fh);
    if ($bytes > $max) { @unlink($tmp); return [null, 'El ejemplo pesa más de ' . $tipo[2] . ' MB.']; }
    if ($ok === false || $http !== 200 || $bytes === 0) { @unlink($tmp); return [null, 'Meta no entregó el archivo de ejemplo' . ($http ? " (HTTP $http)" : '') . '.']; }
    [, $propia, , $error] = wa_media_almacenar($tmp, $formato, false);
    @unlink($tmp);
    return [$propia, $error];
}

/** Borra un archivo de uploads/wa a partir de su enlace (si es nuestro). */
function wa_media_borrar(?string $url): void
{
    if (!$url || !preg_match('#/uploads/wa/((?:image|video)-[a-f0-9]{24}\.(?:jpg|png|mp4))$#', $url, $m)) return;
    @unlink(wa_media_dir() . '/' . $m[1]);
}

/** Encabezado con archivo de una plantilla (según sus extras): ['formato', 'link'] (link null si falta el archivo) o null si no lleva. */
function wa_media_de_plantilla($extras): ?array
{
    $x = is_array($extras) ? $extras : (json_decode((string)$extras, true) ?: []);
    $formato = (string)($x['formato'] ?? '');
    if (!isset(WA_MEDIA[$formato])) return null;
    return ['formato' => $formato, 'link' => ($x['media'] ?? '') !== '' ? (string)$x['media'] : null];
}

/** ¿Se puede enviar? Si lleva imagen o video, tiene que tener su archivo. */
function wa_plantilla_con_archivo(array $p): bool
{
    $m = wa_media_de_plantilla($p['extras'] ?? null);
    return !$m || $m['link'] !== null;
}

/** Id de la app de Meta: WA_APP_ID o el de la app del token (se guarda para no preguntarlo cada vez). */
function wa_app_id(PDO $db): ?string
{
    if (wa_cfg('WA_APP_ID')) return (string)wa_cfg('WA_APP_ID');
    $guardado = esquema_tiene($db, 'configuracion') ? $db->query("SELECT valor FROM configuracion WHERE clave = 'wa_app_id'")->fetchColumn() : false;
    if ($guardado) return (string)$guardado;
    [$http, $j] = wa_api('GET', 'app');
    if ($http !== 200 || empty($j['id'])) return null;
    if (esquema_tiene($db, 'configuracion')) {
        $db->prepare("INSERT INTO configuracion (clave, valor) VALUES ('wa_app_id', :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)")->execute(['v' => (string)$j['id']]);
    }
    return (string)$j['id'];
}

/**
 * Sube a Meta el archivo de ejemplo que pide para revisar una plantilla con imagen o
 * video (API de carga reanudable). Devuelve [handle, error].
 */
function wa_meta_subir_ejemplo(PDO $db, string $ruta, string $mime): array
{
    $app = wa_app_id($db);
    if (!$app) return [null, 'No pude saber el id de la app de Meta. Agrega WA_APP_ID en config.php (developers.facebook.com → tu app: es el número que sale como "ID de la app").'];
    [$http, $j] = wa_api('POST', $app . '/uploads?file_name=' . rawurlencode(basename($ruta)) . '&file_length=' . filesize($ruta) . '&file_type=' . rawurlencode($mime));
    if ($http !== 200 || empty($j['id'])) return [null, 'Meta no abrió la carga del archivo: ' . ($j['error']['message'] ?? "HTTP $http")];
    $ch = curl_init(rtrim((string)wa_cfg('WA_API_BASE', 'https://graph.facebook.com'), '/') . '/' . wa_cfg('WA_API_VERSION', 'v23.0') . '/' . $j['id']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 180,
        CURLOPT_HTTPHEADER     => ['Authorization: OAuth ' . wa_cfg('WA_TOKEN'), 'file_offset: 0', 'Content-Type: application/octet-stream'],
        CURLOPT_POSTFIELDS     => (string)file_get_contents($ruta),
    ]);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $red = curl_error($ch);
    curl_close($ch);
    $r = json_decode((string)$resp, true) ?: [];
    if ($resp === false) return [null, 'No hubo conexión con Meta para subir el archivo: ' . $red];
    if ($http !== 200 || empty($r['h'])) return [null, 'Meta no recibió el archivo: ' . ($r['error']['message'] ?? "HTTP $http")];
    return [(string)$r['h'], null];
}
