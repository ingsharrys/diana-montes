<?php
/**
 * WhatsApp Business (Cloud API de Meta): saludos automáticos con plantillas
 * aprobadas, notificaciones de la red y métricas de cada mensaje.
 *
 * Flujo:
 *   1. Cada día (cron) se encolan los saludos de las ocasiones activas:
 *      cumpleaños, día de cada profesión y fechas especiales (Día de la
 *      Mujer, del Hombre, Amor y Amistad…). Los eventos (bienvenida, "alguien
 *      se unió a tu red", "subiste de nivel") se encolan al registrarse.
 *   2. El cron envía la cola con la plantilla de cada ocasión (tope diario,
 *      horario, reintentos). Nunca se repite: un mensaje por persona,
 *      ocasión y año (clave única).
 *   3. Meta avisa por webhook cada estado (enviado, entregado, leído, con
 *      error) y las respuestas. Quien responda SALIR queda dado de baja.
 *
 * Solo se escribe a quien dio su consentimiento (Ley 1581) y no se ha dado de baja.
 * Las funciones reciben el PDO para servir a la landing, el admin, el cron y el webhook.
 */

/** Datos del simpatizante que una plantilla puede usar en sus variables {{1}}, {{2}}… */
const WA_VARIABLES = [
    'primer_nombre'     => 'Primer nombre',
    'nombre'            => 'Nombre completo',
    'profesion'         => 'Profesión u oficio',
    'zona'              => 'Barrio o vereda',
    'lider'             => 'Líder de su red',
    'enlace_panel'      => 'Enlace de su panel de promotor',
    'enlace_invitacion' => 'Su enlace para invitar',
    'invitado'          => 'Quién se unió a su red (ocasión "Alguien se unió a tu red")',
    'nivel_promotor'    => 'Nivel alcanzado (ocasión "Subiste de nivel")',
    'tarea'             => 'Título de la tarea o evento (ocasiones de tareas)',
    'fecha_tarea'       => 'Fecha de la tarea o evento',
    'lugar_tarea'       => 'Lugar de la tarea o evento',
    'enlace_portal'     => 'Enlace para entrar a su panel (/mi)',
    'puesto_votacion'   => 'Puesto y mesa de votación',
    'texto_campana'     => 'Texto que escribes en cada envío masivo',
];

require_once __DIR__ . '/datos_personales.php';
require_once __DIR__ . '/whatsapp_campanas.php';
require_once __DIR__ . '/conversemos.php';
require_once __DIR__ . '/whatsapp_contactos.php';
require_once __DIR__ . '/whatsapp_bases.php';
require_once __DIR__ . '/whatsapp_fechas.php';
require_once __DIR__ . '/whatsapp_media.php';
require_once __DIR__ . '/whatsapp_reemplazos.php';
require_once __DIR__ . '/whatsapp_pruebas.php';

/** Dirección pública del sitio (para los enlaces que van en los mensajes). */
function wa_sitio(): string
{
    return rtrim((string)(defined('LANDING_URL') ? LANDING_URL : 'https://dianamontes.com'), '/');
}

/** Palabras con las que una persona se da de baja o vuelve a suscribirse. */
const WA_PALABRAS_BAJA   = ['salir', 'baja', 'stop', 'cancelar', 'no mas', 'no quiero'];
const WA_PALABRAS_VOLVER = ['volver', 'alta', 'suscribir'];

/** Valor de configuración (constantes de admin/config/config.php). */
function wa_cfg(string $clave, $defecto = null)
{
    return defined($clave) && constant($clave) !== '' ? constant($clave) : $defecto;
}

/* ======================= Ritmo de envío ======================= */

/** Aviso cuando Meta frena el número (131048): se para para no gastar la lista en errores. */
const WA_FRENO_META = 'Meta frenó los envíos de este número (límite o reportes de spam). Se reanuda en el próximo ciclo; si sigue, baja el ritmo o el tope.';

/** Límite diario de Meta por nivel del número (personas distintas en 24 h). */
const WA_TIERS_META = ['TIER_50' => 50, 'TIER_250' => 250, 'TIER_1K' => 1000, 'TIER_2K' => 2000, 'TIER_10K' => 10000, 'TIER_100K' => 100000];

/**
 * Ritmo de envío: tope diario, mensajes por minuto y horario (hora de inicio y de fin).
 * Lo que la dirección guarda en WhatsApp › Configuración manda sobre config.php
 * (WA_LIMITE_DIARIO, WA_POR_MINUTO, WA_HORA_INICIO, WA_HORA_FIN).
 */
function wa_ritmo(PDO $db, bool $recargar = false): array
{
    static $cache = null;
    if ($cache !== null && !$recargar) return $cache;
    $r = [
        'tope'       => (int)wa_cfg('WA_LIMITE_DIARIO', 250),
        'por_minuto' => (int)wa_cfg('WA_POR_MINUTO', 12),   // 12 = los 60 cada 5 minutos de siempre
        'inicio'     => (int)wa_cfg('WA_HORA_INICIO', 7),
        'fin'        => (int)wa_cfg('WA_HORA_FIN', 21),
    ];
    try {
        if (esquema_tiene($db, 'configuracion')) {
            $st = $db->query("SELECT clave, valor FROM configuracion WHERE clave IN ('wa_limite_diario', 'wa_por_minuto', 'wa_hora_inicio', 'wa_hora_fin')");
            $mapa = ['wa_limite_diario' => 'tope', 'wa_por_minuto' => 'por_minuto', 'wa_hora_inicio' => 'inicio', 'wa_hora_fin' => 'fin'];
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) if (is_numeric($v)) $r[$mapa[$k]] = (int)$v;
        }
    } catch (Throwable $e) { /* sin la tabla, lo de config.php */ }
    return $cache = $r;
}

/** Guarda el ritmo desde el admin. Devuelve [ok, mensaje de error]. */
function wa_ritmo_guardar(PDO $db, int $tope, int $porMinuto, int $inicio, int $fin): array
{
    if (!esquema_tiene($db, 'configuracion')) return [false, 'Primero pulsa "Actualizar plataforma" en la Vista rápida.'];
    if ($tope < 1 || $tope > 100000) return [false, 'El tope diario va de 1 a 100.000 mensajes.'];
    if ($porMinuto < 1 || $porMinuto > 60) return [false, 'Los mensajes por minuto van de 1 a 60.'];
    if ($inicio < 0 || $inicio > 23 || $fin < 1 || $fin > 24 || $inicio >= $fin) return [false, 'La hora de inicio tiene que ser antes de la hora de fin.'];
    $st = $db->prepare('INSERT INTO configuracion (clave, valor) VALUES (:c, :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
    foreach (['wa_limite_diario' => $tope, 'wa_por_minuto' => $porMinuto, 'wa_hora_inicio' => $inicio, 'wa_hora_fin' => $fin] as $c => $v) {
        $st->execute(['c' => $c, 'v' => (string)$v]);
    }
    wa_ritmo($db, true);
    return [true, null];
}

/** ¿Es hora de enviar? (entre la hora de inicio y la de fin, en la zona horaria de la campaña) */
function wa_en_horario(PDO $db, ?DateTimeImmutable $ahora = null): bool
{
    $ritmo = wa_ritmo($db);
    $hora = (int)($ahora ?? new DateTimeImmutable('now', new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota'))))->format('G');
    return $hora >= $ritmo['inicio'] && $hora < $ritmo['fin'];
}

/** Cuántos mensajes salen en un día completo: el tope diario o lo que alcanza el ritmo en el horario (lo menor). */
function wa_envios_por_dia(PDO $db): int
{
    $r = wa_ritmo($db);
    return max(1, min($r['tope'], $r['por_minuto'] * 60 * max(1, $r['fin'] - $r['inicio'])));
}

/** "5 a. m." / "9 p. m." / "12 m." */
function wa_hora_texto(int $h): string
{
    if ($h === 24) return '12 de la noche';
    $h %= 24;
    if ($h === 0) return '12 a. m.';
    if ($h === 12) return '12 m.';
    return ($h > 12 ? $h - 12 : $h) . ($h < 12 ? ' a. m.' : ' p. m.');
}

/** "Salen entre las 5 a. m. y las 9 p. m., 4 por minuto, hasta 3.000 al día" */
function wa_ritmo_texto(PDO $db): string
{
    $r = wa_ritmo($db);
    return 'Salen entre las ' . wa_hora_texto($r['inicio']) . ' y las ' . wa_hora_texto($r['fin']) . ', ' . $r['por_minuto']
         . ' por minuto, hasta ' . number_format($r['tope'], 0, ',', '.') . ' al día';
}

/**
 * Cuántos mensajes puede enviar esta vuelta: los mensajes por minuto multiplicados por
 * los minutos desde la vuelta anterior (con el cron cada minuto salen de a 4; cada 5
 * minutos, de a 20). Si el cron y "Enviar desde esta página" corren a la vez, cada uno
 * envía su parte y el ritmo total se mantiene. Tras una pausa larga, máximo 5 minutos.
 */
function wa_cupo_vuelta(PDO $db): int
{
    $porMinuto = max(1, wa_ritmo($db)['por_minuto']);
    if (!esquema_tiene($db, 'configuracion')) return $porMinuto * 5;
    $ultima = $db->query("SELECT valor FROM configuracion WHERE clave = 'wa_ultima_vuelta'")->fetchColumn();
    $minutos = is_numeric($ultima) ? min(5, max(0, (time() - (int)$ultima) / 60)) : 1;
    $lote = (int)round($porMinuto * $minutos);
    // Solo se cuenta la vuelta si envía algo: así el tiempo que falta se sigue sumando
    if ($lote > 0) {
        $db->prepare("INSERT INTO configuracion (clave, valor) VALUES ('wa_ultima_vuelta', :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)")
           ->execute(['v' => (string)time()]);
    }
    return $lote;
}

/** Una vuelta de envío al ritmo configurado: primero la red (saludos, masivos) y, con lo que quede, los contactos. */
function wa_vuelta(PDO $db): array
{
    $lote = wa_cupo_vuelta($db);
    $s = ['lote' => $lote];
    if ($lote < 1) return $s;
    $s['envio'] = wa_procesar_cola($db, $lote);
    $resto = $lote - (int)($s['envio']['enviados'] ?? 0);
    if ($resto > 0 && wa_contactos_listo($db) && empty($s['envio']['detenido'])) $s['contactos'] = wa_contactos_procesar($db, $resto);
    return $s;
}

/**
 * Progreso de los envíos para el panel en vivo: si el proceso está corriendo, lo enviado
 * hoy, lo que falta, cuánto tarda y los últimos mensajes (contactos y red).
 */
function wa_progreso(PDO $db): array
{
    $ritmo = wa_ritmo($db);
    $ultima = esquema_tiene($db, 'configuracion') ? $db->query("SELECT valor FROM configuracion WHERE clave = 'wa_ultima_vuelta'")->fetchColumn() : false;
    $c = ['en_cola' => 0, 'enviados_hoy' => 0, 'entregados_hoy' => 0, 'leidos_hoy' => 0, 'errores_hoy' => 0, 'enviados_total' => 0];
    if (wa_contactos_listo($db)) {
        $c = array_map('intval', $db->query("SELECT COALESCE(SUM(envio_estado = 'en_cola'), 0) AS en_cola,
                    COALESCE(SUM(enviado_at >= CURDATE()), 0) AS enviados_hoy, COALESCE(SUM(entregado_at >= CURDATE()), 0) AS entregados_hoy,
                    COALESCE(SUM(leido_at >= CURDATE()), 0) AS leidos_hoy,
                    COALESCE(SUM(envio_estado = 'error' AND COALESCE(enviado_at, encolado_at) >= CURDATE()), 0) AS errores_hoy,
                    COALESCE(SUM(enviado_at IS NOT NULL), 0) AS enviados_total
             FROM wa_contactos")->fetch(PDO::FETCH_ASSOC));
    }
    $pausadas = wa_campanas_en_pausa($db);   // los envíos masivos en pausa van aparte: no están saliendo
    $m = array_map('intval', $db->query("SELECT COALESCE(SUM(estado = 'pendiente' AND ocasion_id NOT IN ($pausadas)), 0) AS pendientes,
                                                COALESCE(SUM(estado = 'pendiente' AND ocasion_id IN ($pausadas)), 0) AS en_pausa, COALESCE(SUM(enviado_at >= CURDATE()), 0) AS enviados_hoy,
                                                COALESCE(SUM(estado = 'error' AND error_at >= CURDATE()), 0) AS errores_hoy
                                         FROM wa_mensajes")->fetch(PDO::FETCH_ASSOC));
    // Por qué se detuvo la última vuelta (tope, Meta frenó el número, token…)
    $detenido = null; $ultimaVuelta = null;
    if (esquema_tiene($db, 'wa_cron_log')) {
        $log = $db->query('SELECT detalle, TIMESTAMPDIFF(SECOND, inicio, NOW()) AS hace FROM wa_cron_log ORDER BY inicio DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        if ($log && (int)$log['hace'] < 900) {
            $d = json_decode((string)$log['detalle'], true) ?: [];
            foreach (['envio', 'contactos'] as $k) if (is_array($d[$k] ?? null) && !empty($d[$k]['detenido'])) $detenido = (string)$d[$k]['detenido'];
            $ultimaVuelta = ['enviados' => (int)($d['envio']['enviados'] ?? 0) + (int)($d['contactos']['enviados'] ?? 0),
                             'errores' => (int)($d['envio']['errores'] ?? 0) + (int)($d['contactos']['errores'] ?? 0)];
        }
    }
    // Últimos mensajes: invitaciones a contactos y mensajes a la red
    $feed = [];
    if (wa_contactos_listo($db)) {
        foreach ($db->query("SELECT id, nombre, telefono, envio_estado AS estado, error_detalle AS detalle, enviado_at AS fecha,
                                    TIMESTAMPDIFF(SECOND, enviado_at, NOW()) AS hace
                             FROM wa_contactos WHERE enviado_at IS NOT NULL ORDER BY enviado_at DESC, id DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $feed[] = $f + ['tipo' => 'Contacto', 'clave' => 'contacto'];
        }
    }
    // Mensajes de la cola: a la red y, en los envíos masivos, también a contactos subidos
    $conContactos = wa_campana_contactos_listo($db);
    foreach ($db->query("SELECT m.id, " . ($conContactos ? "COALESCE(s.nombre, c.nombre) AS nombre, COALESCE(s.telefono, c.telefono, m.telefono) AS telefono, m.contacto_id"
                                                         : "s.nombre, s.telefono, NULL AS contacto_id") . ",
                                m.estado, m.error_detalle AS detalle, COALESCE(m.enviado_at, m.error_at) AS fecha,
                                TIMESTAMPDIFF(SECOND, COALESCE(m.enviado_at, m.error_at), NOW()) AS hace
                         FROM wa_mensajes m " . ($conContactos ? "LEFT JOIN simpatizantes s ON s.id = m.simpatizante_id LEFT JOIN wa_contactos c ON c.id = m.contacto_id"
                                                               : "JOIN simpatizantes s ON s.id = m.simpatizante_id") . "
                         WHERE COALESCE(m.enviado_at, m.error_at) IS NOT NULL ORDER BY COALESCE(m.enviado_at, m.error_at) DESC, m.id DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $feed[] = $f + ['tipo' => $f['contacto_id'] ? 'Contacto' : 'Red', 'clave' => 'red'];
    }
    usort($feed, fn($a, $b) => strcmp((string)$b['fecha'], (string)$a['fecha']));
    // La hora se saca de "hace cuántos segundos" (calculado en la base): así sale en la hora de la campaña
    $ahoraTz = new DateTimeImmutable('now', new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota')));
    $feed = array_map(fn($f) => [
        'id' => (int)$f['id'], 'clave' => $f['clave'],
        // Primeras palabras del mensaje tal como le llegó (con su nombre)
        'extracto' => mb_strimwidth(preg_replace('/\s+/u', ' ', (string)(wa_como_llego($db, $f['clave'], (int)$f['id'])['mensaje']['texto'] ?? '')), 0, 90, '…'),
        'tipo' => $f['tipo'], 'nombre' => wa_contacto_rotulo($f['nombre']), 'tel' => strlen((string)$f['telefono']) > 6 ? substr($f['telefono'], 0, 3) . '··· ' . substr($f['telefono'], -3) : (string)$f['telefono'],
        'estado' => (string)$f['estado'], 'detalle' => (string)($f['detalle'] ?? ''), 'hace' => (int)$f['hace'], 'hora' => $ahoraTz->modify('-' . max(0, (int)$f['hace']) . ' seconds')->format('g:i a'),
    ], array_slice($feed, 0, 15));

    $enCola = $c['en_cola'] + $m['pendientes'];
    $porDia = wa_envios_por_dia($db);
    return [
        'ritmo'       => $ritmo,
        'texto_ritmo' => wa_ritmo_texto($db),
        'en_horario'  => wa_en_horario($db),
        'hace_vuelta' => is_numeric($ultima) ? max(0, time() - (int)$ultima) : null,   // segundos desde la última vuelta que envió
        'ultima_vuelta' => $ultimaVuelta,
        'detenido'    => $detenido,
        'en_cola'     => $enCola,
        'en_pausa'    => $m['en_pausa'],
        'contactos'   => $c,
        'red'         => $m,
        'enviados_hoy' => $c['enviados_hoy'] + $m['enviados_hoy'],
        'errores_hoy' => $c['errores_hoy'] + $m['errores_hoy'],
        'quedan_hoy'  => max(0, $ritmo['tope'] - ($c['enviados_hoy'] + $m['enviados_hoy'])),
        'minutos_restantes' => $ritmo['por_minuto'] > 0 ? (int)ceil($enCola / $ritmo['por_minuto']) : null,
        'dias_restantes' => $porDia > 0 ? (int)ceil($enCola / $porDia) : null,
        'feed'        => $feed,
        'hora'        => $ahoraTz->format('g:i:s a'),
    ];
}

/** Plantilla por nombre (prefiere el idioma dado), con cuerpo, variables y extras. */
function wa_plantilla_por_nombre(PDO $db, string $nombre, string $idioma = ''): ?array
{
    static $cache = [];
    $k = $nombre . '|' . $idioma;
    if (array_key_exists($k, $cache)) return $cache[$k];
    $st = $db->prepare('SELECT nombre, idioma, cuerpo, variables, num_variables, extras FROM wa_plantillas WHERE nombre = :n ORDER BY (idioma = :i) DESC, id LIMIT 1');
    $st->execute(['n' => $nombre, 'i' => $idioma]);
    return $cache[$k] = ($st->fetch(PDO::FETCH_ASSOC) ?: null);
}

/** El mensaje armado con los datos de la persona: cuerpo, encabezado, pie y botones (una variable sin dato va en blanco). */
function wa_mensaje_render(?array $tpl, array $valores): array
{
    if (!$tpl) return ['texto' => '', 'encabezado' => '', 'pie' => '', 'botones' => [], 'media' => null];
    $x = json_decode((string)($tpl['extras'] ?? ''), true) ?: [];
    $texto = preg_replace_callback('/\{\{\s*(\d+)\s*\}\}/', fn($m) => wa_limpiar_parametro((string)($valores[(int)$m[1] - 1] ?? ''), ''), (string)$tpl['cuerpo']);
    return [
        'texto'      => (string)$texto,
        'encabezado' => (string)($x['encabezado'] ?? ''),
        'pie'        => (string)($x['pie'] ?? ''),
        'botones'    => array_values(array_map(fn($b) => ['tipo' => (string)($b['tipo'] ?? ''), 'texto' => (string)($b['texto'] ?? '')], (array)($x['botones'] ?? []))),
        'media'      => wa_media_de_plantilla($x),
    ];
}

/**
 * Cómo le llegó (o le va a llegar) el mensaje a una persona: la plantilla con sus datos,
 * en qué va (enviado, entregado, leído o el error) y lo que respondió.
 * $tipo: 'contacto' (invitación a la base de Excel) o 'red' (mensaje a un registro).
 */
function wa_como_llego(PDO $db, string $tipo, int $id): ?array
{
    $tz = new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota'));
    $ahora = new DateTimeImmutable('now', $tz);
    // Las horas salen de "hace cuántos segundos" (calculado en la base): así van en la hora de la campaña
    $hora = fn($hace) => $hace === null ? null : $ahora->modify('-' . max(0, (int)$hace) . ' seconds')->format('d/m g:i a');
    $dif = fn(string $col) => "TIMESTAMPDIFF(SECOND, $col, NOW())";
    if ($tipo === 'contacto') {
        if (!wa_contactos_listo($db)) return null;
        $st = $db->prepare("SELECT c.*, z.nombre AS zona_nombre, {$dif('c.enviado_at')} AS h_env, {$dif('c.entregado_at')} AS h_ent,
                                   {$dif('c.leido_at')} AS h_lei, {$dif('c.respondio_at')} AS h_resp, {$dif('c.registrado_at')} AS h_reg
                            FROM wa_contactos c LEFT JOIN zonas z ON z.id = c.zona_id WHERE c.id = :id");
        $st->execute(['id' => $id]);
        if (!($c = $st->fetch(PDO::FETCH_ASSOC)) || !$c['plantilla']) return null;
        $tpl = wa_plantilla_por_nombre($db, (string)$c['plantilla'], (string)$c['idioma']);
        $valores = $tpl ? wa_contactos_valores($db, $c, (string)$tpl['variables']) : [];
        $estado = (string)$c['envio_estado'];
        $respuesta = $c['respuesta'] ? ['texto' => $c['respuesta'] === 'si' ? 'Sí' : 'No', 'hora' => $hora($c['h_resp'])] : null;
        $nota = $c['registrado_at'] ? 'Se unió a la red el ' . $hora($c['h_reg']) : ($c['baja_at'] ? 'Se dio de baja' : null);
        $persona = ['nombre' => wa_contacto_rotulo($c['nombre']), 'telefono' => (string)$c['telefono']];
        $tiempos = ['enviado' => $hora($c['h_env']), 'entregado' => $hora($c['h_ent']), 'leido' => $hora($c['h_lei'])];
        $error = $estado === 'error' ? (string)$c['error_detalle'] : null;
    } else {
        // Mensaje de la cola: a un registro de la red o, en un envío masivo, a un contacto subido
        $conContactos = wa_campana_contactos_listo($db);
        $st = $db->prepare("SELECT m.*, " . ($conContactos
                                       ? "COALESCE(s.nombre, c.nombre) AS nombre, COALESCE(s.telefono, c.telefono, m.telefono) AS telefono,
                                          zc.nombre AS c_zona, c.ubicacion AS c_ubicacion, c.lista AS c_lista,"
                                       : "s.nombre, s.telefono, NULL AS c_lista,") . "
                                   s.token_panel, s.codigo_promotor, pr.nombre AS profesion, z.nombre AS zona,
                                   u.nombre AS lider, pv.nombre AS puesto, s.mesa, o.nombre AS ocasion, op.nombre AS plantilla_ocasion,
                                   {$dif('m.enviado_at')} AS h_env, {$dif('m.entregado_at')} AS h_ent, {$dif('m.leido_at')} AS h_lei
                            FROM wa_mensajes m " . ($conContactos
                                       ? "LEFT JOIN simpatizantes s ON s.id = m.simpatizante_id
                                          LEFT JOIN wa_contactos c ON c.id = m.contacto_id
                                          LEFT JOIN zonas zc ON zc.id = c.zona_id"
                                       : "JOIN simpatizantes s ON s.id = m.simpatizante_id") . "
                            LEFT JOIN wa_ocasiones o ON o.id = m.ocasion_id
                            LEFT JOIN wa_plantillas op ON op.id = o.plantilla_id
                            LEFT JOIN profesiones pr ON pr.id = s.profesion_id
                            LEFT JOIN zonas z ON z.id = s.zona_id
                            LEFT JOIN usuarios u ON u.id = s.lider_id
                            LEFT JOIN puestos_votacion pv ON pv.id = s.puesto_id
                            WHERE m.id = :id");
        $st->execute(['id' => $id]);
        if (!($m = $st->fetch(PDO::FETCH_ASSOC))) return null;
        // Lo que ya salió, con su plantilla; lo que está en cola, con la que tenga ahora la ocasión
        $nombrePlantilla = (string)($m['estado'] === 'pendiente' ? ($m['plantilla_ocasion'] ?: $m['plantilla']) : ($m['plantilla'] ?: $m['plantilla_ocasion']));
        if ($nombrePlantilla === '') return null;
        if (!empty($m['contacto_id'])) $m['zona'] = wa_zona_de_contacto($m['c_zona'], $m['c_ubicacion']);
        $tpl = wa_plantilla_por_nombre($db, $nombrePlantilla);
        $valores = $tpl ? wa_valores($db, $m, (string)$tpl['variables']) : [];
        $estado = (string)$m['estado'];
        $respuesta = null;
        $nota = implode(' · ', array_filter([$m['ocasion'] ? 'Ocasión: ' . $m['ocasion'] : '',
                                             !empty($m['contacto_id']) ? 'Contacto subido (base «' . $m['c_lista'] . '»)' : ''])) ?: null;
        $persona = ['nombre' => wa_contacto_rotulo($m['nombre']), 'telefono' => (string)$m['telefono']];
        $tiempos = ['enviado' => $hora($m['h_env']), 'entregado' => $hora($m['h_ent']), 'leido' => $hora($m['h_lei'])];
        $error = $estado === 'error' ? trim(($m['error_codigo'] ? '(' . $m['error_codigo'] . ') ' : '') . (string)$m['error_detalle']) : null;
    }
    return [
        'tipo'      => $tipo,
        'nombre'    => $persona['nombre'],
        'tel'       => strlen($persona['telefono']) > 6 ? substr($persona['telefono'], 0, 3) . '··· ' . substr($persona['telefono'], -3) : $persona['telefono'],
        'plantilla' => $tpl['nombre'] ?? '',
        'mensaje'   => wa_mensaje_render($tpl, $valores),
        'estado'    => $estado,
        'tiempos'   => $tiempos,
        'error'     => $error,
        'respuesta' => $respuesta,
        'nota'      => $nota,
    ];
}

/** ¿Hay credenciales para enviar? */
function wa_configurado(): bool
{
    return wa_cfg('WA_PHONE_NUMBER_ID') && wa_cfg('WA_TOKEN');
}

/** ¿Ya existen las tablas de WhatsApp? (se crean con "Actualizar plataforma") */
function wa_disponible(PDO $db): bool
{
    return esquema_tiene($db, 'wa_mensajes') && esquema_tiene($db, 'wa_ocasiones');
}

/** Condición común: solo personas con consentimiento, sin baja y con celular válido. */
function wa_sql_contactable(string $s = 's'): string
{
    return "$s.consentimiento_datos = 1 AND $s.wa_baja_at IS NULL AND $s.telefono REGEXP '^3[0-9]{9}$'";
}

/* =========================================================================
   Encolar
   ========================================================================= */

/**
 * Encola un mensaje de una ocasión tipo evento para un simpatizante (si la
 * ocasión está activa y tiene plantilla). $sufijo distingue eventos repetibles,
 * p. ej. "nuevo_invitado:123". Devuelve true si quedó en cola.
 */
function wa_evento(PDO $db, string $ocasion, int $simpatizanteId, string $sufijo = ''): bool
{
    if (!wa_disponible($db)) return false;
    $st = $db->prepare(
        "INSERT IGNORE INTO wa_mensajes (simpatizante_id, ocasion_id, clave)
         SELECT s.id, o.id, :clave
         FROM simpatizantes s JOIN wa_ocasiones o ON o.clave = :ocasion AND o.activa = 1 AND o.plantilla_id IS NOT NULL
         WHERE s.id = :id AND " . wa_sql_contactable()
    );
    $st->execute(['clave' => $ocasion . ($sufijo !== '' ? ':' . $sufijo : ''), 'ocasion' => $ocasion, 'id' => $simpatizanteId]);
    return $st->rowCount() > 0;
}

/** Eventos de un registro nuevo: bienvenida, aviso al promotor y, si aplica, su subida de nivel. */
function wa_eventos_registro(PDO $db, int $nuevoId, ?int $referidoPor): void
{
    if (!wa_disponible($db)) return;
    wa_evento($db, 'bienvenida', $nuevoId);
    if ($referidoPor) {
        wa_evento($db, 'nuevo_invitado', $referidoPor, (string)$nuevoId);
        // La subida de nivel la encola red_actualizar_puntos() al sumar los puntos del invitado
    }
}

/**
 * ¿La regla de una fecha especial cae hoy?
 *   'MM-DD'  -> fecha fija (03-08 = 8 de marzo)
 *   'n-d-MM' -> n-ésimo día d de la semana del mes MM (0 = domingo … 6 = sábado);
 *               '3-6-09' = tercer sábado de septiembre (Amor y Amistad)
 */
function wa_regla_hoy(string $regla, DateTimeImmutable $hoy): bool
{
    // 'AAAA-MM-DD': una sola vez, en esa fecha (fechas especiales puntuales)
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $regla)) return $hoy->format('Y-m-d') === $regla;
    if (preg_match('/^(\d{2})-(\d{2})$/', $regla, $m)) {
        return $hoy->format('m-d') === "$m[1]-$m[2]";
    }
    if (preg_match('/^([1-5])-([0-6])-(\d{2})$/', $regla, $m)) {
        if ($hoy->format('m') !== $m[3] || (int)$hoy->format('w') !== (int)$m[2]) return false;
        return (int)ceil((int)$hoy->format('j') / 7) === (int)$m[1];
    }
    return false;
}

/** La regla en palabras: "8 de marzo", "tercer sábado de septiembre". */
function wa_regla_texto(?string $regla): string
{
    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $dias  = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $orden = ['', 'primer', 'segundo', 'tercer', 'cuarto', 'quinto'];
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$regla, $m)) return (int)$m[3] . ' de ' . ($meses[(int)$m[2]] ?? '?') . ' de ' . $m[1];
    if (preg_match('/^(\d{2})-(\d{2})$/', (string)$regla, $m)) return (int)$m[2] . ' de ' . ($meses[(int)$m[1]] ?? '?');
    if (preg_match('/^([1-5])-([0-6])-(\d{2})$/', (string)$regla, $m)) return $orden[(int)$m[1]] . ' ' . $dias[(int)$m[2]] . ' de ' . ($meses[(int)$m[3]] ?? '?');
    return '';
}

/** Próxima fecha (desde $desde, incluido) en que cae una regla. */
function wa_regla_proxima(string $regla, DateTimeImmutable $desde): ?DateTimeImmutable
{
    for ($i = 0; $i < 400; $i++) {
        $d = $desde->modify("+$i day");
        if (wa_regla_hoy($regla, $d)) return $d;
    }
    return null;
}

/**
 * Encola los saludos del día de todas las ocasiones activas. Idempotente:
 * correrlo varias veces el mismo día no duplica nada. Devuelve [ocasión => encolados].
 */
function wa_generar_del_dia(PDO $db, DateTimeImmutable $hoy): array
{
    if (!wa_disponible($db)) return [];
    $md   = $hoy->format('m-d');
    $anio = $hoy->format('Y');
    // En años no bisiestos, quien cumple el 29 de febrero recibe su saludo el 28
    $mdCumple = ($md === '02-28' && $hoy->format('L') === '0') ? ['02-28', '02-29'] : [$md, $md];
    $base = "INSERT IGNORE INTO wa_mensajes (simpatizante_id, ocasion_id, clave) ";
    $r = [];

    $ocasiones = $db->query(
        "SELECT * FROM wa_ocasiones WHERE activa = 1 AND plantilla_id IS NOT NULL AND tipo <> 'evento'"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($ocasiones as $o) {
        $st = null; $p = ['o' => $o['id']];
        if ($o['tipo'] === 'cumpleanos') {
            $st = $db->prepare($base . "SELECT s.id, :o, :clave FROM simpatizantes s
                  WHERE DATE_FORMAT(s.fecha_nacimiento, '%m-%d') IN (:md1, :md2) AND " . wa_sql_contactable());
            $p += ['clave' => "cumpleanos:$anio", 'md1' => $mdCumple[0], 'md2' => $mdCumple[1]];
        } elseif ($o['tipo'] === 'profesion') {
            $st = $db->prepare($base . "SELECT s.id, :o, CONCAT('profesion:', :anio, ':', pr.id) FROM simpatizantes s
                  JOIN profesiones pr ON pr.id = s.profesion_id
                  WHERE DATE_FORMAT(pr.dia_celebracion, '%m-%d') = :md AND " . wa_sql_contactable());
            $p += ['anio' => $anio, 'md' => $md];
        } elseif ($o['tipo'] === 'fecha' && $o['regla'] && wa_regla_hoy($o['regla'], $hoy)) {
            $st = $db->prepare($base . "SELECT s.id, :o, :clave FROM simpatizantes s
                  WHERE " . wa_sql_contactable() . ($o['genero'] ? ' AND s.genero = :g' : ''));
            $p += ['clave' => $o['clave'] . ":$anio"];
            if ($o['genero']) $p['g'] = $o['genero'];
        }
        if ($st) {
            $st->execute($p);
            $r[$o['nombre']] = $st->rowCount();
        }
    }
    return $r;
}

/* =========================================================================
   Cliente de la API (Graph)
   ========================================================================= */

/** Llamada a la Graph API. Devuelve [código HTTP, respuesta decodificada]. */
function wa_api(string $metodo, string $ruta, ?array $cuerpo = null): array
{
    $url = rtrim((string)wa_cfg('WA_API_BASE', 'https://graph.facebook.com'), '/') . '/'
         . wa_cfg('WA_API_VERSION', 'v23.0') . '/' . ltrim($ruta, '/');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . wa_cfg('WA_TOKEN'), 'Content-Type: application/json'],
    ]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $red  = curl_error($ch);
    curl_close($ch);
    if ($resp === false) return [0, ['error' => ['code' => 'red', 'message' => $red ?: 'Sin conexión con Meta']]];
    return [$http, json_decode((string)$resp, true) ?: []];
}

/**
 * Lo que va en una variable cuando falta el dato (por ejemplo, alguien sin nombre): un
 * espacio invisible, porque Meta no acepta variables vacías. La persona ve "¡Hola, !":
 * nunca un nombre ni un dato de ejemplo. Si Meta rechazara ese carácter, se reintenta
 * una vez con el blanco de respaldo, que WhatsApp también muestra vacío.
 */
const WA_VACIO          = "\u{200B}";
const WA_VACIO_RESPALDO = "\u{2800}";

/** Meta no acepta saltos de línea, tabulaciones ni más de 4 espacios seguidos en una variable. */
function wa_limpiar_parametro(string $texto, string $vacio = WA_VACIO): string
{
    $texto = preg_replace('/[\r\n\t]+/', ' ', $texto);
    $texto = preg_replace('/ {4,}/', '   ', $texto);
    $texto = mb_substr(trim($texto), 0, 900);
    return $texto === '' ? $vacio : $texto;   // sin dato: en blanco
}

/**
 * Envía una plantilla. Devuelve ['ok', 'wamid', 'codigo', 'detalle', 'reintentar', 'credenciales'].
 */
function wa_enviar_plantilla(string $telefono, string $plantilla, string $idioma, array $parametros, ?array $media = null, string $vacio = WA_VACIO): array
{
    // Con imagen o video en el encabezado: sin el archivo, Meta la rechazaría
    if ($media && empty($media['link'])) {
        return ['ok' => false, 'wamid' => null, 'codigo' => 'archivo', 'detalle' => 'Falta la imagen o el video de la plantilla: súbelo en WhatsApp › Plantillas.',
                'reintentar' => false, 'credenciales' => false];
    }
    $textos = array_map(fn($v) => wa_limpiar_parametro((string)$v, $vacio), array_values($parametros));
    $tpl = ['name' => $plantilla, 'language' => ['code' => $idioma]];
    $componentes = [];
    if ($media) {
        $t = strtolower($media['formato']);   // image | video
        $componentes[] = ['type' => 'header', 'parameters' => [['type' => $t, $t => ['link' => $media['link']]]]];
    }
    if ($textos) {
        $componentes[] = ['type' => 'body', 'parameters' => array_map(fn($t) => ['type' => 'text', 'text' => $t], $textos)];
    }
    if ($componentes) $tpl['components'] = $componentes;
    $r = wa_resultado(wa_api('POST', wa_cfg('WA_PHONE_NUMBER_ID') . '/messages', [
        'messaging_product' => 'whatsapp',
        'to'                => '57' . $telefono,
        'type'              => 'template',
        'template'          => $tpl,
    ]));
    // Si Meta no aceptó una variable en blanco, se intenta una vez con el blanco de respaldo
    if (!$r['ok'] && $vacio === WA_VACIO && in_array(WA_VACIO, $textos, true)
        && in_array($r['codigo'], ['100', '131008', '131009', '132018'], true)) {
        return wa_enviar_plantilla($telefono, $plantilla, $idioma, $parametros, $media, WA_VACIO_RESPALDO);
    }
    return $r;
}

/** Texto libre (solo se permite dentro de las 24 h siguientes a un mensaje de la persona). */
function wa_enviar_texto(string $telefono, string $texto): array
{
    return wa_enviar_mensaje($telefono, ['type' => 'text', 'text' => ['body' => $texto]]);
}

/** Cualquier mensaje (texto, interactivo, plantilla con botones): $mensaje = ['type' => …, …]. */
function wa_enviar_mensaje(string $telefono, array $mensaje): array
{
    return wa_resultado(wa_api('POST', wa_cfg('WA_PHONE_NUMBER_ID') . '/messages',
        ['messaging_product' => 'whatsapp', 'to' => '57' . $telefono] + $mensaje));
}

/** Interpreta la respuesta de Meta: éxito, error definitivo, error temporal o credenciales caídas. */
function wa_resultado(array $r): array
{
    [$http, $j] = $r;
    if ($http >= 200 && $http < 300 && !empty($j['messages'][0]['id'])) {
        return ['ok' => true, 'wamid' => $j['messages'][0]['id'], 'codigo' => null, 'detalle' => null, 'reintentar' => false, 'credenciales' => false,
                // Meta la aceptó pero la tiene en espera mientras revisa la calidad de la plantilla
                'retenido' => ($j['messages'][0]['message_status'] ?? '') === 'held_for_quality_assessment'];
    }
    $e = $j['error'] ?? [];
    $codigo = (string)($e['code'] ?? $http);
    $detalle = trim(($e['error_data']['details'] ?? '') ?: ($e['message'] ?? 'Error desconocido'));
    // Temporales: red, servidor de Meta caído o límites (de velocidad, o 131048: Meta frenó el número por ahora)
    $temporales = ['red', '0', '1', '2', '4', '80007', '130429', '131000', '131016', '131048', '131056', '133004'];
    return [
        'ok' => false, 'wamid' => null, 'codigo' => $codigo, 'detalle' => mb_substr($detalle, 0, 250),
        'reintentar'   => $http >= 500 || in_array($codigo, $temporales, true),
        'credenciales' => $http === 401 || $codigo === '190',
    ];
}

/* =========================================================================
   Envío de la cola
   ========================================================================= */

/** Valores de las variables de la plantilla para un mensaje de la cola. */
function wa_valores(PDO $db, array $m, ?string $variables): array
{
    $campos = array_values(array_filter(array_map('trim', explode(',', (string)$variables))));
    if (!$campos) return [];
    $landing = rtrim((string)(defined('LANDING_URL') ? LANDING_URL : ''), '/');
    $partes  = explode(':', $m['clave']);
    $valores = [];
    foreach ($campos as $campo) {
        switch ($campo) {
            // Sin nombre, la variable va en blanco (wa_limpiar_parametro): nunca uno de ejemplo
            case 'primer_nombre': $v = mb_convert_case(mb_strtolower((string)strtok((string)$m['nombre'], ' ')), MB_CASE_TITLE); break;
            case 'nombre':        $v = (string)$m['nombre']; break;
            case 'profesion':     $v = $m['profesion'] ?? ''; break;
            case 'zona':          $v = $m['zona'] ?? ''; break;
            case 'lider':         $v = $m['lider'] ?? ''; break;
            case 'enlace_panel':  $v = $m['token_panel'] ? "$landing/mi/?t={$m['token_panel']}" : $landing; break;
            case 'enlace_invitacion': $v = $m['codigo_promotor'] ? "$landing/?ref={$m['codigo_promotor']}#sumate" : $landing; break;
            case 'invitado':
                $st = $db->prepare('SELECT nombre FROM simpatizantes WHERE id = :id');
                $st->execute(['id' => (int)($partes[1] ?? 0)]);
                $v = promotor_nombre_corto((string)$st->fetchColumn()) ?: 'una persona';
                break;
            case 'nivel_promotor':
                // Mensajes encolados antes de los puntos guardaban invitados (3, 10, 25)
                $umbral = (int)($partes[1] ?? 0);
                $umbral = [3 => 30, 10 => 100, 25 => 250][$umbral] ?? $umbral;
                $v = promotor_nivel($umbral)['actual'][1];
                break;
            case 'tarea': case 'fecha_tarea': case 'lugar_tarea':
                $t = red_tarea_de_asignacion($db, (int)($partes[1] ?? 0));
                $v = !$t ? '' : ($campo === 'tarea' ? $t['titulo']
                     : ($campo === 'fecha_tarea' ? (red_fecha($t['fecha']) ?: 'por definir') : ($t['lugar'] ?: 'por definir')));
                break;
            case 'enlace_portal': $v = "$landing/mi/"; break;
            // En un mensaje que ya salió, el texto que llevaba ese día (el envío pudo cambiar después)
            case 'texto_campana': $v = $partes[0] === 'campana' ? wa_campana_texto($db, (int)($partes[1] ?? 0), $m['enviado_at'] ?? $m['error_at'] ?? null) : ''; break;
            case 'puesto_votacion':
                // Meta no acepta variables vacías: si aún no se sabe el puesto, se indica dónde consultarlo
                $v = !empty($m['puesto'])
                    ? $m['puesto'] . (($m['mesa'] ?? '') !== '' ? ', mesa ' . $m['mesa'] : '')
                    : 'el que te asignó la Registraduría (consúltalo con tu cédula en registraduria.gov.co)';
                break;
            default: $v = '';
        }
        $valores[] = $v;
    }
    return $valores;
}

/** Un registro de la red por su celular, con los mismos datos que usa la cola (para las pruebas). */
function wa_persona_por_telefono(PDO $db, string $telefono): ?array
{
    $st = $db->prepare('SELECT s.nombre, s.telefono, s.token_panel, s.codigo_promotor, pr.nombre AS profesion, z.nombre AS zona,
                               u.nombre AS lider, pv.nombre AS puesto, s.mesa
                        FROM simpatizantes s
                        LEFT JOIN profesiones pr ON pr.id = s.profesion_id
                        LEFT JOIN zonas z        ON z.id = s.zona_id
                        LEFT JOIN usuarios u     ON u.id = s.lider_id
                        LEFT JOIN puestos_votacion pv ON pv.id = s.puesto_id
                        WHERE s.telefono = :t LIMIT 1');
    $st->execute(['t' => $telefono]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Valores para "Enviar prueba": los datos reales de ese celular (en la red o en los
 * contactos); el nombre que se escriba manda. Lo que depende de cada envío (texto del
 * envío masivo, tarea, nivel) va de ejemplo. Nunca se inventa un nombre ni un dato de
 * la persona: si no lo hay, la variable va en blanco.
 */
function wa_valores_prueba(PDO $db, string $telefono, string $variables, string $nombre = ''): array
{
    $campos = array_values(array_filter(array_map('trim', explode(',', $variables))));
    $persona = wa_persona_por_telefono($db, $telefono);
    $contacto = $persona ? null : wa_contacto_por_telefono($db, $telefono);
    $m = $persona ?: ['nombre' => (string)($contacto['nombre'] ?? ''), 'zona' => (string)($contacto['zona_nombre'] ?? ''), 'profesion' => '',
                      'lider' => '', 'token_panel' => null, 'codigo_promotor' => null, 'puesto' => null, 'mesa' => null];
    if ($nombre !== '') $m['nombre'] = $nombre;
    $m['clave'] = 'prueba';
    $reales = wa_valores($db, $m, implode(',', $campos));
    $deEjemplo = ['texto_campana', 'tarea', 'fecha_tarea', 'lugar_tarea', 'nivel_promotor'];
    return array_map(fn($c, $v) => in_array($c, $deEjemplo, true) ? WA_EJEMPLOS[$c] : $v, $campos, $reales);
}

/**
 * Envía hasta $max mensajes pendientes. Respeta el tope diario
 * (WA_LIMITE_DIARIO), vence lo encolado hace más de 2 días, reintenta los
 * errores temporales (3 intentos) y se detiene si el token dejó de servir.
 * Un candado evita que dos procesos envíen a la vez.
 */
function wa_procesar_cola(PDO $db, int $max = 50): array
{
    $r = ['enviados' => 0, 'errores' => 0, 'reintentos' => 0, 'vencidos' => 0, 'omitidos' => 0, 'detenido' => null];
    if (!wa_disponible($db)) { $r['detenido'] = 'Falta actualizar la plataforma.'; return $r; }
    if (!wa_configurado())   { $r['detenido'] = 'Faltan las credenciales de WhatsApp en config.php.'; return $r; }
    if ((int)$db->query("SELECT GET_LOCK('wa_cola', 0)")->fetchColumn() !== 1) { $r['detenido'] = 'Otro envío está en curso.'; return $r; }

    try {
        $r['vencidos'] = $db->exec(
            "UPDATE wa_mensajes SET estado = 'omitido', error_detalle = 'Vencido: no se envió a tiempo'
             WHERE estado = 'pendiente' AND creado_at < NOW() - INTERVAL 2 DAY
               AND ocasion_id NOT IN (SELECT id FROM wa_ocasiones WHERE clave LIKE '" . WA_CAMPANA_PREFIJO . "%')"
        );
        // El tope diario es uno solo: mensajes a la red + invitaciones a contactos
        $hoy = (int)$db->query("SELECT COUNT(*) FROM wa_mensajes WHERE enviado_at >= CURDATE()")->fetchColumn() + wa_contactos_enviados_hoy($db);
        $cupo = max(0, wa_ritmo($db)['tope'] - $hoy);
        if ($cupo === 0) { $r['detenido'] = 'Se alcanzó el tope diario de envíos.'; return $r; }

        // Cada mensaje es de un registro de la red o (envíos masivos) de un contacto subido. Un envío a miles
        // de contactos tarda días: si en ese tiempo el contacto se registró y se dio de baja, tampoco le llega.
        // Los envíos masivos en pausa se quedan en la cola.
        $conContactos = wa_campana_contactos_listo($db);
        $lote = $db->query(
            "SELECT m.id, m.clave, m.intentos, " . ($conContactos
                ? "m.contacto_id, COALESCE(s.nombre, c.nombre) AS nombre, COALESCE(s.telefono, c.telefono) AS telefono,
                   COALESCE(s.wa_baja_at, c.baja_at, (SELECT MAX(sb.wa_baja_at) FROM simpatizantes sb WHERE sb.telefono = c.telefono)) AS wa_baja_at, zc.nombre AS c_zona, c.ubicacion AS c_ubicacion,"
                : "NULL AS contacto_id, s.nombre, s.telefono, s.wa_baja_at,") . "
                    s.token_panel, s.codigo_promotor,
                    pr.nombre AS profesion, z.nombre AS zona, u.nombre AS lider, pv.nombre AS puesto, s.mesa,
                    o.plantilla_id, pl.nombre AS plantilla, pl.idioma, pl.variables, pl.extras AS pl_extras
             FROM wa_mensajes m " . ($conContactos
                ? "LEFT JOIN simpatizantes s ON s.id = m.simpatizante_id
                   LEFT JOIN wa_contactos c  ON c.id = m.contacto_id
                   LEFT JOIN zonas zc        ON zc.id = c.zona_id"
                : "JOIN simpatizantes s ON s.id = m.simpatizante_id") . "
             JOIN wa_ocasiones o      ON o.id = m.ocasion_id
             LEFT JOIN wa_plantillas pl ON pl.id = o.plantilla_id
             LEFT JOIN profesiones pr ON pr.id = s.profesion_id
             LEFT JOIN zonas z        ON z.id = s.zona_id
             LEFT JOIN usuarios u     ON u.id = s.lider_id
             LEFT JOIN puestos_votacion pv ON pv.id = s.puesto_id
             WHERE m.estado = 'pendiente' AND m.ocasion_id NOT IN (" . wa_campanas_en_pausa($db) . ")
             ORDER BY (o.clave LIKE '" . WA_CAMPANA_PREFIJO . "%'), m.id LIMIT " . min($max, $cupo)
        )->fetchAll(PDO::FETCH_ASSOC);

        $omitir = $db->prepare("UPDATE wa_mensajes SET estado = 'omitido', error_detalle = :d WHERE id = :id");
        $ok     = $db->prepare("UPDATE wa_mensajes SET estado = 'enviado', wamid = :w, telefono = :t, plantilla = :p,
                                       enviado_at = NOW(), intentos = intentos + 1 WHERE id = :id");
        $error  = $db->prepare("UPDATE wa_mensajes SET estado = :e, error_codigo = :c, error_detalle = :d, telefono = :t,
                                       plantilla = :p, intentos = intentos + 1, error_at = IF(:e2 = 'error', NOW(), error_at)
                                WHERE id = :id");

        foreach ($lote as $m) {
            // La vuelta puede durar minutos: si entre tanto pausaron o cancelaron el envío masivo, o le cambiaron la plantilla, no sale así
            $campana = conv_campana_de_clave($m['clave']);
            if ($campana && !wa_campana_sigue($db, $campana, $m)) continue;
            // Un envío masivo sin plantilla (la eliminaron) espera en pausa a que le elijan otra: no se omite a los que faltan
            if ($campana && !$m['plantilla'] && wa_campana_pausar($db, $campana, 'Su plantilla se eliminó: elige otra para seguir.')) continue;
            if (!$m['telefono'] || $m['wa_baja_at'] || !$m['plantilla']) {
                $omitir->execute(['d' => !$m['telefono'] ? 'Ya no está en la base o no tiene celular' : ($m['wa_baja_at'] ? 'Se dio de baja' : 'La ocasión ya no tiene plantilla'), 'id' => $m['id']]);
                $r['omitidos']++;
                continue;
            }
            if ($m['contacto_id']) $m['zona'] = wa_zona_de_contacto($m['c_zona'], $m['c_ubicacion']);
            $res = wa_enviar_plantilla($m['telefono'], $m['plantilla'], $m['idioma'] ?: 'es', wa_valores($db, $m, $m['variables']), wa_media_de_plantilla($m['pl_extras']));
            if ($res['ok']) {
                $ok->execute(['w' => $res['wamid'], 't' => $m['telefono'], 'p' => $m['plantilla'], 'id' => $m['id']]);
                $r['enviados']++;
                continue;
            }
            if ($res['credenciales']) { $r['detenido'] = 'Meta rechazó el token (' . $res['detalle'] . '). Revisa WA_TOKEN.'; break; }
            // El problema es de la plantilla, no de esta persona: les fallaría a todos. El envío masivo queda en pausa con todos los que faltan
            if ($campana && isset(WA_ERRORES_PLANTILLA[$res['codigo']])
                && wa_campana_pausar($db, $campana, '«' . $m['plantilla'] . '» no se puede enviar: ' . WA_ERRORES_PLANTILLA[$res['codigo']] . '.')) continue;
            $definitivo = !$res['reintentar'] || (int)$m['intentos'] + 1 >= 3;
            $estado = $definitivo ? 'error' : 'pendiente';
            $error->execute(['e' => $estado, 'e2' => $estado, 'c' => $res['codigo'], 'd' => $res['detalle'],
                             't' => $m['telefono'], 'p' => $m['plantilla'], 'id' => $m['id']]);
            $definitivo ? $r['errores']++ : $r['reintentos']++;
            if (!$definitivo && in_array($res['codigo'], ['80007', '130429'], true)) { $r['detenido'] = 'Límite de velocidad de Meta: se reanuda en el próximo ciclo.'; break; }
            if ($res['codigo'] === '131048') { $r['detenido'] = WA_FRENO_META; break; }
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('wa_cola')");
    }
    return $r;
}

/* =========================================================================
   Webhook: estados, respuestas y bajas
   ========================================================================= */

/** Archivo donde el webhook anota cada llamada (fuera de public_html; se puede cambiar con WA_LOG). */
function wa_traza_archivo(): string
{
    return (string)wa_cfg('WA_LOG', dirname(__DIR__, 2) . '/logs/whatsapp-webhook.log');
}

/** Anota una línea en el registro del webhook (sin datos personales). Rota al pasar de 1 MB. */
function wa_traza(string $linea): void
{
    $f = wa_traza_archivo();
    if (!is_dir(dirname($f)) || (is_file($f) && !is_writable($f)) || (!is_file($f) && !is_writable(dirname($f)))) {
        error_log('[whatsapp-webhook] ' . $linea);
        return;
    }
    if (is_file($f) && filesize($f) > 1048576) @rename($f, $f . '.1');
    @file_put_contents($f, date('Y-m-d H:i:s') . '  ' . $linea . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/** Resumen de una notificación de Meta para el registro: campo, mensajes y estados con su código de error (sin contenido). */
function wa_traza_resumen(array $payload): string
{
    $campos = []; $msgs = 0; $estados = 0; $tipos = []; $cuales = [];
    foreach ($payload['entry'] ?? [] as $e) foreach ($e['changes'] ?? [] as $c) {
        $campos[] = $c['field'] ?? '?';
        $msgs += count($c['value']['messages'] ?? []);
        $estados += count($c['value']['statuses'] ?? []);
        foreach ($c['value']['messages'] ?? [] as $m) $tipos[] = $m['type'] ?? '?';
        foreach ($c['value']['statuses'] ?? [] as $s) $cuales[] = ($s['status'] ?? '?') . (isset($s['errors'][0]['code']) ? ' ' . $s['errors'][0]['code'] : '');
    }
    $linea = 'campo=' . (implode(',', array_unique($campos)) ?: '—') . " mensajes=$msgs" . ($tipos ? ' (' . implode(',', $tipos) . ')' : '')
           . " estados=$estados" . ($cuales ? ' (' . implode(', ', array_unique($cuales)) . ')' : '');
    return mb_substr(preg_replace('/[[:cntrl:]]+/', ' ', $linea), 0, 300);   // también se anotan llamadas que no son de Meta
}

/** Verifica la firma X-Hub-Signature-256 que Meta calcula con el App Secret. */
function wa_firma_valida(string $cuerpoCrudo, ?string $firma): bool
{
    $secreto = (string)wa_cfg('WA_APP_SECRET', '');
    if ($secreto === '' || !$firma || !str_starts_with($firma, 'sha256=')) return false;
    return hash_equals('sha256=' . hash_hmac('sha256', $cuerpoCrudo, $secreto), $firma);
}

/** Normaliza un texto para comparar palabras clave ("Salír!" -> "salir"). */
function wa_normalizar(string $t): string
{
    $t = mb_strtolower(trim($t));
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return trim(preg_replace('/[^a-z0-9 ]+/', '', $t));
}

/** Procesa una notificación del webhook. Devuelve un resumen de lo aplicado. */
function wa_procesar_webhook(PDO $db, array $payload): array
{
    $r = ['estados' => 0, 'mensajes' => 0, 'bajas' => 0, 'altas' => 0];
    if (!wa_disponible($db)) return $r;

    $sql = [
        'sent'      => "UPDATE wa_mensajes SET enviado_at = COALESCE(enviado_at, FROM_UNIXTIME(:ts)),
                               estado = IF(estado = 'pendiente', 'enviado', estado) WHERE wamid = :w",
        'delivered' => "UPDATE wa_mensajes SET entregado_at = COALESCE(entregado_at, FROM_UNIXTIME(:ts)),
                               estado = IF(estado IN ('pendiente', 'enviado'), 'entregado', estado) WHERE wamid = :w",
        'read'      => "UPDATE wa_mensajes SET leido_at = COALESCE(leido_at, FROM_UNIXTIME(:ts)),
                               entregado_at = COALESCE(entregado_at, FROM_UNIXTIME(:ts2)), estado = 'leido' WHERE wamid = :w",
        'failed'    => "UPDATE wa_mensajes SET estado = 'error', error_at = FROM_UNIXTIME(:ts),
                               error_codigo = :c, error_detalle = :d WHERE wamid = :w",
    ];

    foreach ($payload['entry'] ?? [] as $entry) {
        foreach ($entry['changes'] ?? [] as $cambio) {
            $v = $cambio['value'] ?? [];

            foreach ($v['statuses'] ?? [] as $s) {
                $tipo = $s['status'] ?? '';
                if (!isset($sql[$tipo]) || empty($s['id'])) continue;
                $p = ['ts' => (int)($s['timestamp'] ?? time()), 'w' => $s['id']];
                if ($tipo === 'read') $p['ts2'] = $p['ts'];
                if ($tipo === 'failed') {
                    $e = $s['errors'][0] ?? [];
                    $p['c'] = (string)($e['code'] ?? '');
                    $p['d'] = mb_substr(trim(($e['error_data']['details'] ?? '') ?: ($e['title'] ?? $e['message'] ?? 'Falló la entrega')), 0, 250);
                }
                $st = $db->prepare($sql[$tipo]);
                $st->execute($p);
                $r['estados'] += $st->rowCount();
                if ($st->rowCount() > 0) continue;
                // No está en wa_mensajes: es una invitación a un contacto o una prueba de plantilla
                $r['estados'] += wa_contactos_estado_webhook($db, $tipo, $s['id'], $p['ts'] ?? time(), $p['d'] ?? null, $p['c'] ?? null)
                    ?: wa_prueba_aviso($db, $tipo, $s['id'], substr((string)($s['recipient_id'] ?? ''), -10), $p['c'] ?? null, $p['d'] ?? null);
            }

            foreach ($v['messages'] ?? [] as $msg) {
                $tel = substr(preg_replace('/\D/', '', (string)($msg['from'] ?? '')), -10);
                if (strlen($tel) !== 10) continue;
                $texto = $msg['text']['body'] ?? ($msg['button']['text'] ?? ($msg['interactive']['button_reply']['title'] ?? null));
                $st = $db->prepare('SELECT id FROM simpatizantes WHERE telefono = :t LIMIT 1');
                $st->execute(['t' => $tel]);
                $simpId = $st->fetchColumn() ?: null;

                $ins = $db->prepare('INSERT IGNORE INTO wa_entrantes (telefono, simpatizante_id, tipo, texto, wamid, recibido_at)
                                     VALUES (:t, :s, :tipo, :x, :w, FROM_UNIXTIME(:ts))');
                $ins->execute(['t' => $tel, 's' => $simpId, 'tipo' => mb_substr((string)($msg['type'] ?? 'texto'), 0, 20),
                               'x' => $texto, 'w' => $msg['id'] ?? null, 'ts' => (int)($msg['timestamp'] ?? time())]);
                if ($ins->rowCount() === 0) continue;     // Meta reenvió algo ya procesado
                $r['mensajes']++;

                $palabra = wa_normalizar((string)$texto);
                if (in_array($palabra, WA_PALABRAS_ELIMINAR, true) && solicitudes_listas($db)) {
                    // Pide borrar sus datos: deja de recibir mensajes ya y la solicitud llega a Admin › Datos personales
                    $resp = 'No encontramos un registro con este número. Si te registraste con otro celular, haz la solicitud en ' . wa_sitio() . '/eliminar-datos/';
                    if (!$simpId && ($contacto = wa_contacto_por_telefono($db, $tel))) {
                        // Contacto de una base externa: se borra de inmediato de la lista de invitados (y sus envíos masivos)
                        datos_borrar_contacto($db, (int)$contacto['id']);
                        $r['bajas']++;
                        $resp = 'Listo, borramos tus datos de nuestra lista de contactos y no te volveremos a escribir. ¡Gracias!';
                    }
                    if ($simpId) {
                        $st = $db->prepare('SELECT nombre, documento FROM simpatizantes WHERE id = :id');
                        $st->execute(['id' => $simpId]);
                        $f = $st->fetch(PDO::FETCH_ASSOC) ?: [];
                        $rad = solicitud_crear($db, ['tipo' => 'eliminar', 'canal' => 'whatsapp', 'nombre' => $f['nombre'] ?? '',
                                                     'documento' => $f['documento'] ?? '', 'telefono' => $tel, 'detalle' => 'Escribió por WhatsApp: ' . mb_substr((string)$texto, 0, 200)]);
                        $db->prepare('UPDATE simpatizantes SET wa_baja_at = NOW() WHERE id = :id AND wa_baja_at IS NULL')->execute(['id' => $simpId]);
                        $db->prepare("UPDATE wa_mensajes SET estado = 'omitido', error_detalle = 'Pidió eliminar sus datos' WHERE simpatizante_id = :id AND estado = 'pendiente'")->execute(['id' => $simpId]);
                        $r['bajas']++;
                        $resp = "Recibimos tu solicitud para eliminar tus datos. Tu radicado es $rad. Ya no te enviaremos más mensajes y borraremos tus datos en máximo 15 días hábiles. Consulta el estado en " . wa_sitio() . '/eliminar-datos/';
                    }
                    if (wa_configurado()) wa_enviar_texto($tel, $resp);
                } elseif ($simpId && in_array($palabra, WA_PALABRAS_BAJA, true)) {
                    $db->prepare('UPDATE simpatizantes SET wa_baja_at = NOW() WHERE id = :id AND wa_baja_at IS NULL')->execute(['id' => $simpId]);
                    $db->prepare("UPDATE wa_mensajes SET estado = 'omitido', error_detalle = 'Se dio de baja' WHERE simpatizante_id = :id AND estado = 'pendiente'")->execute(['id' => $simpId]);
                    $r['bajas']++;
                    if (wa_configurado()) wa_enviar_texto($tel, 'Listo, no volverás a recibir mensajes automáticos de la campaña. Si cambias de opinión, responde VOLVER. ¡Gracias!');
                } elseif (!$simpId && in_array($palabra, WA_PALABRAS_BAJA, true) && ($contacto = wa_contacto_por_telefono($db, $tel))) {
                    $db->prepare("UPDATE wa_contactos SET baja_at = NOW(), envio_estado = IF(envio_estado = 'en_cola', 'pendiente', envio_estado) WHERE id = :id")->execute(['id' => $contacto['id']]);
                    if (wa_campana_contactos_listo($db)) {
                        $db->prepare("UPDATE wa_mensajes SET estado = 'omitido', error_detalle = 'Se dio de baja' WHERE contacto_id = :id AND estado = 'pendiente'")->execute(['id' => $contacto['id']]);
                    }
                    $r['bajas']++;
                    if (wa_configurado()) wa_enviar_texto($tel, 'Listo, no volverás a recibir mensajes de la campaña. Si cambias de opinión, responde VOLVER. ¡Gracias!');
                } elseif (!$simpId && in_array($palabra, WA_PALABRAS_VOLVER, true) && ($contacto = wa_contacto_por_telefono($db, $tel))) {
                    $db->prepare('UPDATE wa_contactos SET baja_at = NULL WHERE id = :id')->execute(['id' => $contacto['id']]);
                    $r['altas']++;
                    if (wa_configurado()) wa_enviar_texto($tel, '¡Qué bueno tenerte de vuelta! 💜');
                } elseif ($simpId && in_array($palabra, WA_PALABRAS_VOLVER, true)) {
                    $db->prepare('UPDATE simpatizantes SET wa_baja_at = NULL WHERE id = :id')->execute(['id' => $simpId]);
                    $r['altas']++;
                    if (wa_configurado()) wa_enviar_texto($tel, '¡Qué bueno tenerte de vuelta! Volverás a recibir nuestros saludos.');
                } elseif (($resp = conv_respuesta($palabra)) && conv_listo($db)
                          && ($origen = conv_origen($db, $simpId ? (int)$simpId : null, $msg['context']['id'] ?? null, ($msg['type'] ?? '') === 'button', $tel))) {
                    // Respondió Sí o No al mensaje "Conversemos": con Sí le llega su enlace al chat de datos
                    // (o, si su número no está registrado, la invitación a registrarse)
                    $r['conversemos'] = $simpId
                        ? conv_responder($db, (int)$simpId, $tel, $resp, $origen['campana_id'])
                        : conv_responder_sin_registro($db, $tel, $resp);
                }
            }
        }
    }
    return $r;
}

/* =========================================================================
   Plantillas
   ========================================================================= */

/**
 * Trae las plantillas de la cuenta (WA_WABA_ID) y las guarda conservando el
 * mapeo de variables. Solo se usan plantillas con variables numeradas en el
 * cuerpo ({{1}}, {{2}}…), sin documento ni ubicación en el encabezado y sin
 * botones dinámicos. A una con imagen o video que aún no tiene su archivo aquí
 * (creada en WhatsApp Manager) se le baja el ejemplo que tiene en Meta.
 * Devuelve [cuántas, error o null, ['traidos' => [nombres], 'fallidos' => [nombre => motivo]]].
 */
function wa_sincronizar_plantillas(PDO $db): array
{
    $archivos = ['traidos' => [], 'fallidos' => []];
    if (!wa_cfg('WA_WABA_ID')) return [0, 'Falta WA_WABA_ID en config.php.', $archivos];
    $ruta = wa_cfg('WA_WABA_ID') . '/message_templates?fields=name,language,status,category,components,rejected_reason&limit=100';
    $n = 0;
    $guardar = $db->prepare(
        'INSERT INTO wa_plantillas (nombre, idioma, categoria, estado_meta, cuerpo, num_variables, compatible)
         VALUES (:n, :i, :c, :e, :b, :v, :ok)
         ON DUPLICATE KEY UPDATE categoria = :c2, estado_meta = :e2, cuerpo = :b2, num_variables = :v2, compatible = :ok2'
    );
    $conMotivo = esquema_tiene($db, 'wa_plantillas', 'motivo_rechazo');
    $conExtras = esquema_tiene($db, 'wa_plantillas', 'extras');
    $detalle = $db->prepare('UPDATE wa_plantillas SET ' . implode(', ', array_filter([$conMotivo ? 'motivo_rechazo = :m' : null, $conExtras ? 'extras = :x' : null]))
                            . ' WHERE nombre = :n AND idioma = :i');
    $previo = $conExtras ? $db->prepare('SELECT extras FROM wa_plantillas WHERE nombre = :n AND idioma = :i') : null;
    for ($pagina = 0; $ruta && $pagina < 20; $pagina++) {
        [$http, $j] = wa_api('GET', $ruta);
        if ($http !== 200) return [$n, 'Meta respondió: ' . ($j['error']['message'] ?? "HTTP $http"), $archivos];
        foreach ($j['data'] ?? [] as $t) {
            $cuerpo = ''; $compatible = true; $extras = ['encabezado' => '', 'pie' => '', 'botones' => []]; $ejemplo = '';
            foreach ($t['components'] ?? [] as $c) {
                if ($c['type'] === 'BODY') $cuerpo = $c['text'] ?? '';
                if ($c['type'] === 'HEADER') {
                    $fmt = $c['format'] ?? 'TEXT';
                    if ($fmt === 'TEXT') {
                        if (str_contains($c['text'] ?? '', '{{')) $compatible = false;
                        else $extras['encabezado'] = (string)($c['text'] ?? '');
                    } elseif (isset(WA_MEDIA[$fmt])) {
                        $extras['formato'] = $fmt;   // imagen o video: se envía el archivo guardado aquí
                        $ejemplo = (string)($c['example']['header_handle'][0] ?? '');
                    } else {
                        $compatible = false;         // documento o ubicación: no soportados
                    }
                }
                if ($c['type'] === 'FOOTER') $extras['pie'] = (string)($c['text'] ?? '');
                if ($c['type'] === 'BUTTONS') foreach ($c['buttons'] ?? [] as $b) {
                    if (str_contains($b['url'] ?? '', '{{')) $compatible = false;
                    $extras['botones'][] = ['tipo' => (string)($b['type'] ?? ''), 'texto' => (string)($b['text'] ?? ''), 'valor' => (string)($b['url'] ?? $b['phone_number'] ?? '')];
                }
            }
            preg_match_all('/\{\{\s*([^}\s]+)\s*\}\}/', $cuerpo, $m);
            $vars = array_unique($m[1]);
            if (array_filter($vars, fn($x) => !ctype_digit($x))) $compatible = false;   // variables con nombre: no soportadas
            $p = ['n' => $t['name'], 'i' => $t['language'], 'c' => $t['category'] ?? null, 'e' => $t['status'] ?? null,
                  'b' => $cuerpo, 'v' => count($vars), 'ok' => $compatible ? 1 : 0];
            $guardar->execute($p + ['c2' => $p['c'], 'e2' => $p['e'], 'b2' => $p['b'], 'v2' => $p['v'], 'ok2' => $p['ok']]);
            if ($conMotivo || $conExtras) {
                $q = ['n' => $t['name'], 'i' => $t['language']];
                $motivo = (string)($t['rejected_reason'] ?? '');
                if ($conMotivo) $q['m'] = ($t['status'] ?? '') === 'REJECTED' && $motivo !== '' && $motivo !== 'NONE' ? mb_substr($motivo, 0, 255) : null;
                if ($conExtras) {
                    // El archivo que ya se había subido para esta plantilla se conserva
                    $previo->execute(['n' => $t['name'], 'i' => $t['language']]);
                    $antes = json_decode((string)$previo->fetchColumn(), true) ?: [];
                    if (!empty($extras['formato']) && ($antes['formato'] ?? '') === $extras['formato'] && !empty($antes['media'])) $extras['media'] = $antes['media'];
                    elseif (!empty($antes['media'])) wa_media_borrar($antes['media']);   // ya no lleva ese archivo
                    // Creada en WhatsApp Manager: se usa la imagen o el video de ejemplo que tiene en Meta
                    if (!empty($extras['formato']) && empty($extras['media']) && $ejemplo !== '') {
                        if (count($archivos['traidos']) + count($archivos['fallidos']) < 10) {
                            [$propia, $errArchivo] = wa_media_descargar($ejemplo, $extras['formato']);
                            if ($propia) { $extras['media'] = $propia; $archivos['traidos'][] = $t['name']; }
                            else $archivos['fallidos'][$t['name']] = $errArchivo;
                        }
                    }
                    $q['x'] = wa_extras_json($extras);
                }
                $detalle->execute($q);
            }
            $n++;
        }
        $siguiente = $j['paging']['next'] ?? null;
        $ruta = $siguiente ? preg_replace('#^https?://[^/]+/v[\d.]+/#', '', $siguiente) : null;
    }
    return [$n, null, $archivos];
}

/* ======================= Crear plantillas desde la plataforma ======================= */

/**
 * Valores de ejemplo de cada variable: Meta los pide para revisar la plantilla. Solo se
 * usan para eso (y el contenido de un envío en las pruebas): nunca como nombre o dato
 * de una persona en un mensaje.
 */
const WA_EJEMPLOS = [
    'primer_nombre' => 'María', 'nombre' => 'María Pérez', 'profesion' => 'Docente', 'zona' => 'Centro',
    'lider' => 'Carlos', 'enlace_panel' => 'https://dianamontes.com/mi/', 'enlace_invitacion' => 'https://dianamontes.com/',
    'invitado' => 'Ana P.', 'nivel_promotor' => 'Súper Promotor', 'tarea' => 'Reunión con vecinos del barrio',
    'fecha_tarea' => 'sáb 18 oct, 4:00 p. m.', 'lugar_tarea' => 'Salón comunal', 'enlace_portal' => 'https://dianamontes.com/mi/',
    'puesto_votacion' => 'IE Normal Superior, mesa 12',
    'texto_campana' => 'este sábado a las 8 a. m. hacemos una jornada de limpieza en la quebrada Garzón. ¡Te esperamos con tu familia!',
];

/** Categorías de Meta y cómo se muestran. */
const WA_CATEGORIAS = [
    'UTILITY'        => 'Servicio (utilidad)',
    'MARKETING'      => 'Marketing',
    'AUTHENTICATION' => 'Autenticación',
];

/** Idiomas de plantilla que se ofrecen (código de Meta => nombre). */
const WA_IDIOMAS = ['es' => 'Español', 'es_CO' => 'Español (Colombia)', 'es_MX' => 'Español (México)', 'es_ES' => 'Español (España)'];

/**
 * Plantillas listas para enviar a Meta desde Admin › WhatsApp › Plantillas:
 * nombre => [categoría pedida, ocasiones que la usan, variables en orden, texto].
 * Meta decide la categoría final: los saludos son marketing; los avisos de la
 * cuenta (registro, tareas) se piden como servicio y Meta puede cambiarlos.
 */
const WA_PLANTILLAS_SUGERIDAS = [
    'registro_exitoso' => ['UTILITY', ['bienvenida'], 'primer_nombre, enlace_portal',
        "Hola, {{1}}. Tu registro en la red de Diana Montes quedó confirmado. Tu usuario para entrar a tu panel es tu número de documento y tu clave es la que creaste al registrarte. Entra aquí: {{2}}\n\nSi no deseas recibir más mensajes, responde SALIR."],
    // nuevo_invitado_equipo, nueva_tarea_asignada y nuevo_nivel reemplazan a nuevo_invitado_red, tarea_asignada y subiste_nivel (whatsapp_reemplazos.php)
    'nuevo_invitado_equipo' => ['UTILITY', ['nuevo_invitado'], 'primer_nombre, invitado, enlace_portal',
        "Hola, {{1}}. {{2}} se registró en tu red usando tu enlace personal. Puedes ver tu red y tus puntos en tu panel: {{3}}\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'nueva_tarea_asignada' => ['UTILITY', ['tarea_asignada'], 'primer_nombre, tarea, fecha_tarea, enlace_portal',
        "Hola, {{1}}. Tienes una nueva tarea en la red de Diana Montes: {{2}} (fecha: {{3}}). Revísala y cuéntanos si la puedes hacer en tu panel: {{4}}\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'invitacion_evento' => ['UTILITY', ['invitacion_evento'], 'primer_nombre, tarea, fecha_tarea, lugar_tarea, enlace_portal',
        "Hola, {{1}}. Te invitamos a {{2}} el {{3}} en {{4}}. Confirma si asistirás desde tu panel: {{5}}\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'nuevo_nivel' => ['MARKETING', ['sube_nivel'], 'primer_nombre, nivel_promotor, enlace_portal',
        "¡Felicitaciones, {{1}}! ⭐ Ya eres {{2}} de la red de Diana Montes. Mira lo que desbloqueaste en tu panel: {{3}}\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_cumpleanos' => ['MARKETING', ['cumpleanos'], 'primer_nombre',
        "¡Feliz cumpleaños, {{1}}! 🎂 Que este nuevo año de vida llegue lleno de salud y alegrías para ti y tu familia. Un abrazo grande de Diana Montes y todo el equipo.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_profesion' => ['MARKETING', ['profesion'], 'primer_nombre, profesion',
        "¡Feliz día, {{1}}! 🎉 Hoy celebramos a quienes, como tú, se dedican a {{2}}. Gracias por todo lo que aportas a Garzón con tu trabajo. Con cariño, Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_dia_mujer' => ['MARKETING', ['mujer'], 'primer_nombre',
        "¡Feliz día, {{1}}! 💜 Hoy y siempre, gracias por tu fuerza y por todo lo que haces por tu familia y por Garzón. Un abrazo de Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_dia_hombre' => ['MARKETING', ['hombre'], 'primer_nombre',
        "¡Feliz día, {{1}}! 💪 Gracias por tu esfuerzo diario por tu familia y por Garzón. Un saludo de Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_dia_madre' => ['MARKETING', ['madre'], 'primer_nombre',
        "¡Feliz Día de la Madre, {{1}}! 🌷 Gracias por tu amor, tu entrega y por sacar adelante a tu familia todos los días. Hoy Garzón te celebra. Un abrazo con cariño de Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_dia_padre' => ['MARKETING', ['padre'], 'primer_nombre',
        "¡Feliz Día del Padre, {{1}}! 👨‍👧 Gracias por tu esfuerzo, tu ejemplo y por estar siempre para los tuyos. Que pases un día muy especial en familia. Un saludo de Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_anio_nuevo' => ['MARKETING', ['anio_nuevo'], 'primer_nombre',
        "¡Feliz Año Nuevo, {{1}}! 🎆 Que el año que empieza te traiga salud, trabajo y muchas razones para sonreír. Gracias por acompañarnos; lo mejor para Garzón está por venir. Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'saludo_fecha_especial' => ['MARKETING', [], 'primer_nombre',
        "¡Hola, {{1}}! En esta fecha tan especial te enviamos un saludo lleno de cariño y buenos deseos para ti y los tuyos. Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'vispera_eleccion' => ['MARKETING', ['vispera_eleccion'], 'primer_nombre, puesto_votacion',
        "Hola, {{1}}. ¡Mañana es el gran día para Garzón! 🗳️ Tu lugar de votación es {{2}}. Recuerda llevar tu cédula original y madrugar para votar con calma. Cuento contigo. Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
    'mensaje_campana' => ['MARKETING', [], 'primer_nombre, texto_campana',
        "Hola, {{1}}. Te compartimos un mensaje del equipo de Diana Montes: {{2}}\n\nGracias por ser parte de esta red. Si no deseas recibir más mensajes, responde SALIR."],
    CONV_PLANTILLA => ['MARKETING', [], '', CONV_TEXTO],
    CONV_PLANTILLA_DATOS => ['MARKETING', [], '', CONV_TEXTO_DATOS],
    'recordatorio_votacion' => ['MARKETING', ['dia_eleccion'], 'primer_nombre, puesto_votacion',
        "¡Buenos días, {{1}}! Hoy elegimos el futuro de Garzón 🗳️ Tu lugar de votación es {{2}}. Lleva tu cédula original; las mesas abren a las 8:00 a. m. y cierran a las 4:00 p. m. ¡Gracias por tu apoyo! Diana Montes.\n\nSi no deseas recibir más mensajes, responde SALIR."],
];

/** Para qué sirve cada plantilla sugerida (se muestra en el tablero de estado). */
const WA_PLANTILLAS_USO = [
    'registro_exitoso' => 'Bienvenida y acceso al panel al registrarse',
    'nuevo_invitado_equipo' => 'Aviso al promotor cuando alguien se une a su red',
    'nueva_tarea_asignada' => 'Aviso de una tarea nueva',
    'invitacion_evento' => 'Invitación a reunión o evento',
    'nuevo_nivel' => 'Felicitación al subir de nivel',
    'saludo_cumpleanos' => 'Cumpleaños',
    'saludo_profesion' => 'Día de su profesión u oficio',
    'saludo_dia_mujer' => 'Día de la Mujer (8 de marzo)',
    'saludo_dia_hombre' => 'Día del Hombre (19 de marzo)',
    'saludo_dia_madre' => 'Día de la Madre',
    'saludo_dia_padre' => 'Día del Padre',
    'saludo_anio_nuevo' => 'Año Nuevo',
    'saludo_fecha_especial' => 'Cualquier otra fecha que crees',
    'vispera_eleccion' => 'Víspera de elecciones (con su puesto y mesa)',
    'recordatorio_votacion' => 'Día de elecciones (con su puesto y mesa)',
    'mensaje_campana' => 'Envíos masivos con el texto que escribas en cada uno',
    CONV_PLANTILLA => 'Envío masivo "¿Conversamos?" con botones Sí / No',
    CONV_PLANTILLA_DATOS => 'Respuesta automática al Sí, con el enlace al chat de datos',
];

/** Encabezado, pie y botones que trae una plantilla sugerida (la mayoría no trae). */
function wa_extras_sugerida(string $nombre): array
{
    return conv_extras_plantilla($nombre) ?: ['encabezado' => '', 'pie' => '', 'botones' => []];
}

/**
 * Revisa una plantilla antes de enviarla a Meta (las mismas reglas con que Meta rechaza).
 * Devuelve el error o null.
 */
function wa_error_plantilla(string $nombre, string $cuerpo, int $numCampos): ?string
{
    if (!preg_match('/^[a-z0-9_]{1,512}$/', $nombre)) return 'El nombre solo puede tener minúsculas, números y guion bajo (ej. saludo_cumpleanos).';
    $cuerpo = trim($cuerpo);
    if ($cuerpo === '') return 'Escribe el texto de la plantilla.';
    if (mb_strlen($cuerpo) > 1024) return 'El texto no puede pasar de 1.024 caracteres.';
    preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $cuerpo, $m);
    $nums = array_map('strval', $m[1]);
    foreach ($nums as $v) if (!ctype_digit($v)) return 'Usa variables numeradas: {{1}}, {{2}}…';
    $unicas = array_values(array_unique(array_map('intval', $nums)));
    sort($unicas);
    if ($unicas && $unicas !== range(1, count($unicas))) return 'Las variables deben ir en orden y sin saltos: {{1}}, {{2}}, {{3}}…';
    if (count($unicas) !== $numCampos) return 'Asigna un dato a cada variable del texto (' . count($unicas) . ' variable' . (count($unicas) === 1 ? '' : 's') . ').';
    if (preg_match('/^\{\{/', $cuerpo) || preg_match('/\}\}$/', $cuerpo)) return 'Meta rechaza textos que empiezan o terminan con una variable. Agrega texto antes o después.';
    if (preg_match('/\}\}\s*\{\{/', $cuerpo)) return 'Meta rechaza dos variables seguidas. Pon texto entre ellas.';
    $palabras = count(preg_split('/\s+/u', trim(preg_replace('/\{\{\s*\d+\s*\}\}/', ' ', $cuerpo))) ?: []);
    if ($palabras < 3 * count($unicas) + 1) return 'Hay demasiadas variables para tan poco texto: Meta pide al menos ' . (3 * count($unicas) + 1) . ' palabras fijas.';
    return null;
}

/** Motivos de rechazo que devuelve Meta, en palabras. */
const WA_MOTIVOS_RECHAZO = [
    'ABUSIVE_CONTENT'      => 'Meta considera que el contenido viola sus políticas.',
    'INCORRECT_CATEGORY'   => 'La categoría no corresponde al texto: pídela como marketing.',
    'INVALID_FORMAT'       => 'Formato inválido: revisa las variables, los emojis y que no empiece ni termine con una variable.',
    'SCAM'                 => 'Meta lo vio como posible engaño o fraude.',
    'PROMOTIONAL'          => 'Es promocional y se pidió como servicio: pídela como marketing.',
    'TAG_CONTENT_MISMATCH' => 'El texto no coincide con la categoría pedida.',
];

/** Tipos de botón que se pueden agregar a una plantilla (sin variables, para que se pueda enviar en automático). */
const WA_TIPOS_BOTON = [
    'QUICK_REPLY'  => 'Respuesta rápida',
    'URL'          => 'Abrir un enlace',
    'PHONE_NUMBER' => 'Llamar',
];

/**
 * Limpia y revisa encabezado, pie y botones. Devuelve [extras normalizados, error o null].
 * $in = ['encabezado' => str, 'pie' => str, 'botones' => [['tipo', 'texto', 'valor'], …]].
 */
function wa_extras_plantilla(array $in, bool $enlaceDinamico = false): array
{
    $x = ['encabezado' => trim((string)($in['encabezado'] ?? '')), 'pie' => trim((string)($in['pie'] ?? '')), 'botones' => []];
    if (mb_strlen($x['encabezado']) > 60) return [$x, 'El encabezado no puede pasar de 60 caracteres.'];
    if (mb_strlen($x['pie']) > 60) return [$x, 'El pie de página no puede pasar de 60 caracteres.'];
    if (str_contains($x['encabezado'] . $x['pie'], '{{')) return [$x, 'El encabezado y el pie van sin variables.'];
    if (preg_match('/[\r\n*_~]/', $x['encabezado'])) return [$x, 'El encabezado va en una sola línea, sin formato ni emojis especiales.'];
    $rapidas = $acciones = [];
    foreach ((array)($in['botones'] ?? []) as $b) {
        $tipo = (string)($b['tipo'] ?? ''); $texto = trim((string)($b['texto'] ?? '')); $valor = trim((string)($b['valor'] ?? ''));
        if ($texto === '' && $valor === '') continue;
        if (!isset(WA_TIPOS_BOTON[$tipo])) return [$x, 'Tipo de botón no válido.'];
        if ($texto === '' || mb_strlen($texto) > 25) return [$x, 'El texto de cada botón es obligatorio y de máximo 25 caracteres.'];
        if ($tipo === 'URL' && !str_starts_with($valor, 'https://')) return [$x, "El botón \"$texto\" necesita un enlace que empiece por https://"];
        // Solo las plantillas automáticas (enlace personal) llevan {{1}}, al final del enlace
        $dinamico = $enlaceDinamico && $tipo === 'URL' && preg_match('#^https://[^\s{}]+\{\{1\}\}$#', $valor);
        if (str_contains($texto, '{{') || (!$dinamico && str_contains($valor, '{{'))) return [$x, 'Los botones van sin variables.'];
        if ($tipo === 'QUICK_REPLY') { $rapidas[] = ['tipo' => $tipo, 'texto' => $texto]; continue; }
        if ($tipo === 'URL') {
            if (!preg_match('#^https://[^\s]{4,2000}$#', $valor)) return [$x, "El botón \"$texto\" necesita un enlace que empiece por https://"];
        } else {
            $num = preg_replace('/\D/', '', $valor);
            if (strlen($num) === 10 && $num[0] === '3') $num = '57' . $num;
            if (strlen($num) < 10 || strlen($num) > 15) return [$x, "El botón \"$texto\" necesita un teléfono válido (ej. 3101234567)."];
            $valor = '+' . $num;
        }
        $acciones[] = ['tipo' => $tipo, 'texto' => $texto, 'valor' => $valor];
    }
    if (count(array_filter($acciones, fn($b) => $b['tipo'] === 'URL')) > 2) return [$x, 'Máximo 2 botones de enlace.'];
    if (count(array_filter($acciones, fn($b) => $b['tipo'] === 'PHONE_NUMBER')) > 1) return [$x, 'Máximo 1 botón de llamada.'];
    if (count($rapidas) + count($acciones) > 10) return [$x, 'Máximo 10 botones.'];
    // Meta pide las respuestas rápidas juntas: van primero
    $x['botones'] = array_merge($rapidas, $acciones);
    return [$x, null];
}

/** Componentes de Meta para encabezado, pie y botones. */
function wa_componentes_extras(array $x): array
{
    $c = [];
    if (($x['encabezado'] ?? '') !== '') $c[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $x['encabezado']];
    if (($x['pie'] ?? '') !== '') $c[] = ['type' => 'FOOTER', 'text' => $x['pie']];
    if (!empty($x['botones'])) {
        $c[] = ['type' => 'BUTTONS', 'buttons' => array_map(fn($b) => match ($b['tipo']) {
            'URL'          => ['type' => 'URL', 'text' => $b['texto'], 'url' => $b['valor']]
                              + (str_contains($b['valor'], '{{1}}') ? ['example' => [str_replace('{{1}}', 'a1b2c3d4e5f60718293a4b5c6d7e8f90', $b['valor'])]] : []),
            'PHONE_NUMBER' => ['type' => 'PHONE_NUMBER', 'text' => $b['texto'], 'phone_number' => $b['valor']],
            default        => ['type' => 'QUICK_REPLY', 'text' => $b['texto']],
        }, $x['botones'])];
    }
    return $c;
}

/**
 * Crea la plantilla en Meta (queda "En revisión") y la guarda aquí con sus
 * variables ya asignadas. $campos = datos de WA_VARIABLES en el orden de {{1}}, {{2}}…
 * $extras = encabezado, pie y botones opcionales (ver wa_extras_plantilla).
 * Devuelve ['ok' => bool, 'msg' => string, 'estado' => ?string, 'categoria' => ?string].
 */
function wa_crear_plantilla(PDO $db, string $nombre, string $idioma, string $categoria, string $cuerpo, array $campos, array $extras = [], bool $enlaceDinamico = false, ?array $media = null): array
{
    if (!wa_cfg('WA_WABA_ID') || !wa_cfg('WA_TOKEN')) return ['ok' => false, 'msg' => 'Faltan WA_WABA_ID y WA_TOKEN en config.php.'];
    if (!isset(WA_CATEGORIAS[$categoria]) || $categoria === 'AUTHENTICATION') return ['ok' => false, 'msg' => 'Elige la categoría: servicio o marketing.'];
    if (!isset(WA_IDIOMAS[$idioma])) return ['ok' => false, 'msg' => 'Idioma no válido.'];
    foreach ($campos as $c) if (!isset(WA_VARIABLES[$c])) return ['ok' => false, 'msg' => 'Asigna un dato válido a cada variable.'];
    $cuerpo = trim(str_replace("\r\n", "\n", $cuerpo));
    if ($error = wa_error_plantilla($nombre, $cuerpo, count($campos))) return ['ok' => false, 'msg' => $error];
    [$extras, $error] = wa_extras_plantilla($extras, $enlaceDinamico);
    if ($error) return ['ok' => false, 'msg' => $error];
    // Con enlace personal solo la usan los envíos automáticos (no aparece en los masivos)
    $dinamica = (bool)array_filter($extras['botones'], fn($b) => str_contains($b['valor'] ?? '', '{{'));

    $cuerpoMeta = ['type' => 'BODY', 'text' => $cuerpo];
    if ($campos) $cuerpoMeta['example'] = ['body_text' => [array_map(fn($c) => WA_EJEMPLOS[$c] ?? 'Ejemplo', $campos)]];
    $encabezado = array_filter(wa_componentes_extras($extras), fn($c) => $c['type'] === 'HEADER');
    if ($media) {
        // Imagen o video: Meta pide el archivo de ejemplo para revisarla (el mismo que se va a enviar)
        [$handle, $error] = wa_meta_subir_ejemplo($db, $media['ruta'], $media['mime']);
        if ($error) return ['ok' => false, 'msg' => $error];
        $encabezado = [['type' => 'HEADER', 'format' => $media['formato'], 'example' => ['header_handle' => [$handle]]]];
        $extras['encabezado'] = '';
        $extras['formato'] = $media['formato'];
        $extras['media'] = $media['url'];
    }
    $componentes = array_merge(
        $encabezado,
        [$cuerpoMeta],
        array_filter(wa_componentes_extras($extras), fn($c) => $c['type'] !== 'HEADER')
    );
    [$http, $j] = wa_api('POST', wa_cfg('WA_WABA_ID') . '/message_templates', [
        'name' => $nombre, 'language' => $idioma, 'category' => $categoria, 'components' => array_values($componentes),
    ]);
    if ($http !== 200 || empty($j['id'])) {
        $e = $j['error'] ?? [];
        return ['ok' => false, 'msg' => 'Meta no aceptó la plantilla: ' . ($e['error_user_msg'] ?? $e['message'] ?? "HTTP $http")
                                     . (!empty($e['error_user_title']) ? ' (' . $e['error_user_title'] . ')' : '')];
    }
    $estado = $j['status'] ?? 'PENDING';
    $final  = $j['category'] ?? $categoria;
    $cols = ['nombre' => $nombre, 'idioma' => $idioma, 'categoria' => $final, 'estado_meta' => $estado, 'cuerpo' => $cuerpo,
             'num_variables' => count($campos), 'variables' => implode(',', $campos) ?: null, 'compatible' => $dinamica ? 0 : 1];
    if (esquema_tiene($db, 'wa_plantillas', 'categoria_solicitada')) $cols['categoria_solicitada'] = $categoria;
    if (esquema_tiene($db, 'wa_plantillas', 'extras')) $cols['extras'] = wa_extras_json($extras);
    if (esquema_tiene($db, 'wa_plantillas', 'motivo_rechazo')) $cols['motivo_rechazo'] = null;
    $nombres = array_keys($cols);
    $db->prepare(
        'INSERT INTO wa_plantillas (' . implode(', ', $nombres) . ') VALUES (:' . implode(', :', $nombres) . ')
         ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", array_diff($nombres, ['nombre', 'idioma'])))
    )->execute($cols);
    return ['ok' => true, 'msg' => '', 'estado' => $estado, 'categoria' => $final];
}

/** Encabezado, pie y botones en JSON (null si no hay). */
function wa_extras_json(array $x): ?string
{
    return (($x['encabezado'] ?? '') === '' && ($x['pie'] ?? '') === '' && empty($x['botones']) && empty($x['formato']) && empty($x['media']))
        ? null : json_encode($x, JSON_UNESCAPED_UNICODE);
}

/**
 * Borra una plantilla en Meta (todas sus versiones de idioma) y aquí. Las
 * ocasiones que la usaban quedan sin plantilla y pausadas.
 */
function wa_eliminar_plantilla(PDO $db, string $nombre): array
{
    if (!wa_cfg('WA_WABA_ID') || !wa_cfg('WA_TOKEN')) return [false, 'Faltan WA_WABA_ID y WA_TOKEN en config.php.'];
    [$http, $j] = wa_api('DELETE', wa_cfg('WA_WABA_ID') . '/message_templates?name=' . rawurlencode($nombre));
    $noExiste = ($j['error']['code'] ?? null) === 100 && str_contains(strtolower((string)($j['error']['message'] ?? '')), 'not found');
    if (!($http === 200 && !empty($j['success'])) && !$noExiste) return [false, 'Meta respondió: ' . ($j['error']['error_user_msg'] ?? $j['error']['message'] ?? "HTTP $http")];
    // Si era una plantilla reemplazada y la nueva ya está lista, sus ocasiones pasan a la nueva (no se pausan)
    if (array_key_exists($nombre, WA_PLANTILLAS_REEMPLAZADAS)) wa_reemplazar_plantillas($db);
    $ids = $db->prepare('SELECT id FROM wa_plantillas WHERE nombre = :n');
    $ids->execute(['n' => $nombre]);
    foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $db->prepare('UPDATE wa_ocasiones SET plantilla_id = NULL, activa = 0 WHERE plantilla_id = :p')->execute(['p' => $id]);
    }
    $db->prepare('DELETE FROM wa_plantillas WHERE nombre = :n')->execute(['n' => $nombre]);
    return [true, ''];
}

/** Asigna la plantilla a sus ocasiones sugeridas que aún no tienen plantilla (sin activarlas). */
function wa_vincular_ocasiones(PDO $db, string $nombre, string $idioma, array $ocasiones): int
{
    if (!$ocasiones) return 0;
    $st = $db->prepare('SELECT id FROM wa_plantillas WHERE nombre = :n AND idioma = :i');
    $st->execute(['n' => $nombre, 'i' => $idioma]);
    $id = $st->fetchColumn();
    if (!$id) return 0;
    $n = 0;
    $up = $db->prepare('UPDATE wa_ocasiones SET plantilla_id = :p WHERE clave = :c AND plantilla_id IS NULL');
    foreach ($ocasiones as $clave) { $up->execute(['p' => $id, 'c' => $clave]); $n += $up->rowCount(); }
    return $n;
}

/**
 * Datos de la cuenta de WhatsApp en Meta para conectarla: números (con su
 * identificador) y si la app está suscrita a la cuenta (sin esto no llegan
 * los estados entregado/leído al webhook).
 */
function wa_info_cuenta(): array
{
    $r = ['numeros' => [], 'suscrita' => null, 'apps' => [], 'error' => null];
    if (!wa_cfg('WA_WABA_ID') || !wa_cfg('WA_TOKEN')) { $r['error'] = 'Faltan WA_WABA_ID y WA_TOKEN en config.php.'; return $r; }
    [$http, $j] = wa_api('GET', wa_cfg('WA_WABA_ID') . '/phone_numbers?fields=id,display_phone_number,verified_name,quality_rating,code_verification_status,name_status,messaging_limit_tier');
    if ($http !== 200) { $r['error'] = 'Meta respondió: ' . ($j['error']['message'] ?? "HTTP $http"); return $r; }
    $r['numeros'] = $j['data'] ?? [];
    [$http, $j] = wa_api('GET', wa_cfg('WA_WABA_ID') . '/subscribed_apps');
    if ($http === 200) {
        $r['apps'] = array_map(fn($a) => $a['whatsapp_business_api_data']['name'] ?? ($a['name'] ?? 'app'), $j['data'] ?? []);
        $r['suscrita'] = (bool)$r['apps'];
    }
    return $r;
}

/** Suscribe la app a la cuenta de WhatsApp para recibir los estados en el webhook. */
function wa_suscribir_app(): array
{
    if (!wa_cfg('WA_WABA_ID') || !wa_cfg('WA_TOKEN')) return [false, 'Faltan WA_WABA_ID y WA_TOKEN en config.php.'];
    [$http, $j] = wa_api('POST', wa_cfg('WA_WABA_ID') . '/subscribed_apps');
    return $http === 200 && !empty($j['success'])
        ? [true, '']
        : [false, 'Meta respondió: ' . ($j['error']['message'] ?? "HTTP $http")];
}

/**
 * Crea en Meta todas las plantillas que la plataforma necesita y aún no existen
 * (o fueron rechazadas no se tocan: hay que ajustar su texto). Incluye la del
 * código de acceso de la app. Devuelve [[nombre, ok, mensaje], …].
 */
function wa_crear_faltantes(PDO $db): array
{
    $existentes = [];
    foreach ($db->query('SELECT nombre, estado_meta FROM wa_plantillas')->fetchAll(PDO::FETCH_ASSOC) as $p) $existentes[$p['nombre']] = $p['estado_meta'];
    $r = [];
    [$otp] = wa_plantilla_otp();
    if (!isset($existentes[$otp])) {
        $x = wa_crear_plantilla_otp($db);
        $r[] = [$otp, $x['ok'], $x['ok'] ? 'enviada (Autenticación)' : $x['msg']];
    }
    foreach (WA_PLANTILLAS_SUGERIDAS as $nombre => [$cat, $ocasiones, $vars, $texto]) {
        if (isset($existentes[$nombre])) {
            if ($existentes[$nombre] === 'REJECTED') $r[] = [$nombre, false, 'Meta la rechazó antes: ajusta su texto y envíala desde la lista.'];
            continue;
        }
        $x = wa_crear_plantilla($db, $nombre, 'es', $cat, $texto, array_values(array_filter(array_map('trim', explode(',', $vars)))),
                                wa_extras_sugerida($nombre), true);
        if ($x['ok']) wa_vincular_ocasiones($db, $nombre, 'es', $ocasiones);
        $r[] = [$nombre, $x['ok'], $x['ok'] ? 'enviada (' . (WA_CATEGORIAS[$x['categoria']] ?? $x['categoria']) . ')' : $x['msg']];
    }
    return $r;
}

/* ======================= Cambio de marca en plantillas ya creadas ======================= */

/** La marca pasó de "Diana Lucía Montes" a "Diana Montes": las plantillas ya creadas en Meta se editan. */
const WA_MARCA_ANTERIOR = 'Diana Lucía Montes';
const WA_MARCA = 'Diana Montes';

/** Plantillas guardadas cuyo texto aún dice el nombre anterior. */
function wa_con_marca_anterior(array $plantillas): array
{
    return array_values(array_filter($plantillas, fn($p) => str_contains((string)($p['cuerpo'] ?? ''), WA_MARCA_ANTERIOR)));
}

/**
 * Edita en Meta el texto de las plantillas que dicen el nombre anterior
 * (solo cambia el nombre; encabezado, pie y botones quedan igual). Meta las
 * vuelve a revisar. Devuelve [[nombre, ok, mensaje], …].
 */
function wa_actualizar_marca(PDO $db): array
{
    if (!wa_cfg('WA_WABA_ID') || !wa_cfg('WA_TOKEN')) return [['', false, 'Faltan WA_WABA_ID y WA_TOKEN en config.php.']];
    $r = [];
    $guardar = $db->prepare("UPDATE wa_plantillas SET cuerpo = :b, estado_meta = 'PENDING' WHERE id = :id");
    foreach (wa_con_marca_anterior($db->query('SELECT id, nombre, idioma, cuerpo, variables FROM wa_plantillas')->fetchAll(PDO::FETCH_ASSOC)) as $p) {
        [$http, $j] = wa_api('GET', wa_cfg('WA_WABA_ID') . '/message_templates?fields=id,name,language,components&name=' . rawurlencode($p['nombre']));
        $t = null;
        foreach ($j['data'] ?? [] as $x) if (($x['name'] ?? '') === $p['nombre'] && ($x['language'] ?? '') === $p['idioma']) $t = $x;
        if ($http !== 200 || !$t) { $r[] = [$p['nombre'], false, 'no se encontró en Meta (pulsa "Traer plantillas de Meta")']; continue; }

        $nuevo = str_replace(WA_MARCA_ANTERIOR, WA_MARCA, $p['cuerpo']);
        $campos = array_values(array_filter(array_map('trim', explode(',', (string)$p['variables']))));
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $nuevo, $m);
        $num = count(array_unique($m[1]));
        $componentes = [];
        foreach ($t['components'] ?? [] as $c) {
            if (($c['type'] ?? '') === 'BODY') {
                $c['text'] = $nuevo;
                if ($num && empty($c['example']['body_text'])) $c['example'] = ['body_text' => [array_map(fn($i) => WA_EJEMPLOS[$campos[$i] ?? ''] ?? 'Ejemplo', range(0, $num - 1))]];
            }
            $componentes[] = $c;
        }
        [$http, $j] = wa_api('POST', $t['id'], ['components' => $componentes]);
        if ($http !== 200 || empty($j['success'])) {
            $e = $j['error'] ?? [];
            $r[] = [$p['nombre'], false, 'Meta no aceptó el cambio: ' . ($e['error_user_msg'] ?? $e['message'] ?? "HTTP $http")];
            continue;
        }
        $guardar->execute(['b' => $nuevo, 'id' => $p['id']]);
        $r[] = [$p['nombre'], true, 'actualizada'];
    }
    return $r;
}

/* ======================= Código de acceso (OTP) para la app ======================= */

/** Nombre e idioma de la plantilla de autenticación con botón "Copiar código". */
function wa_plantilla_otp(): array
{
    return [(string)wa_cfg('WA_PLANTILLA_OTP', 'codigo_acceso'), (string)wa_cfg('WA_PLANTILLA_OTP_IDIOMA', 'es')];
}

/**
 * Envía un código de acceso con la plantilla de autenticación. Meta pide el
 * código en el cuerpo y en el botón de copiar.
 */
function wa_enviar_otp(string $telefono, string $codigo): array
{
    [$nombre, $idioma] = wa_plantilla_otp();
    return wa_resultado(wa_api('POST', wa_cfg('WA_PHONE_NUMBER_ID') . '/messages', [
        'messaging_product' => 'whatsapp',
        'to'       => '57' . $telefono,
        'type'     => 'template',
        'template' => [
            'name' => $nombre,
            'language' => ['code' => $idioma],
            'components' => [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
            ],
        ],
    ]));
}

/** Crea en Meta la plantilla de autenticación (categoría AUTHENTICATION) para los códigos de la app. */
function wa_crear_plantilla_otp(PDO $db): array
{
    if (!wa_cfg('WA_WABA_ID') || !wa_cfg('WA_TOKEN')) return ['ok' => false, 'msg' => 'Faltan WA_WABA_ID y WA_TOKEN en config.php.'];
    [$nombre, $idioma] = wa_plantilla_otp();
    [$http, $j] = wa_api('POST', wa_cfg('WA_WABA_ID') . '/message_templates', [
        'name' => $nombre, 'language' => $idioma, 'category' => 'AUTHENTICATION',
        'components' => [
            ['type' => 'BODY', 'add_security_recommendation' => true],
            ['type' => 'FOOTER', 'code_expiration_minutes' => 10],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => 'Copiar código']]],
        ],
    ]);
    if ($http !== 200 || empty($j['id'])) {
        $e = $j['error'] ?? [];
        return ['ok' => false, 'msg' => 'Meta no aceptó la plantilla: ' . ($e['error_user_msg'] ?? $e['message'] ?? "HTTP $http")];
    }
    // Se guarda como no utilizable en ocasiones: solo la usa el inicio de sesión de la app
    $db->prepare(
        "INSERT INTO wa_plantillas (nombre, idioma, categoria, estado_meta, cuerpo, num_variables, compatible)
         VALUES (:n, :i, 'AUTHENTICATION', :e, :b, 1, 0)
         ON DUPLICATE KEY UPDATE categoria = 'AUTHENTICATION', estado_meta = VALUES(estado_meta), compatible = 0"
    )->execute(['n' => $nombre, 'i' => $idioma, 'e' => $j['status'] ?? 'PENDING',
                'b' => '{{1}} es tu código de verificación. Por tu seguridad, no lo compartas. (Código de acceso a la app)']);
    return ['ok' => true, 'msg' => '', 'estado' => $j['status'] ?? 'PENDING'];
}
