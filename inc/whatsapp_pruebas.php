<?php
/**
 * Pruebas de plantillas: qué pasó de verdad con cada una.
 *
 * Que Meta acepte un mensaje no quiere decir que llegue. Unos segundos después avisa
 * por el webhook si lo recibió el celular, si lo abrieron o por qué no lo entregó.
 * Aquí se guarda ese resultado (Admin › WhatsApp › Plantillas › Enviar una prueba)
 * y se explican los motivos de Meta en palabras sencillas.
 */

/** Días que se guarda una prueba: tiene el celular de una persona. */
const WA_PRUEBA_DIAS = 30;

/**
 * Recorrido de una prueba. Los avisos de Meta pueden llegar en desorden, así que solo se avanza.
 * "entregado" va después de "error": si llegó a uno de los equipos de la persona, llegó.
 */
const WA_PRUEBA_RECORRIDO = ['enviando', 'aceptado', 'retenido', 'enviado', 'error', 'entregado', 'leido'];

/**
 * Motivos por los que Meta no entrega un mensaje (su código de error):
 * [título, qué pasó, qué hacer, ¿se arregla si esa persona le escribe primero a la campaña?].
 * {numero} se cambia por el número de la campaña, si se conoce.
 */
const WA_MOTIVOS_ENTREGA = [
    // Por la persona o su celular
    '131049' => ['Límite de marketing de Meta',
        'Meta limita cuántos mensajes de marketing recibe cada persona, sumando los de todas las empresas, y ese celular ya llegó a su límite.',
        'Desde ese celular escribe «Hola» al WhatsApp de la campaña{numero} y envía la prueba otra vez: durante 24 horas ese límite no cuenta. Si no, espera un día; insistir antes no sirve.', true],
    '130472' => ['Ese celular no recibe mensajes de marketing',
        'Meta tiene ese celular en un grupo pequeño de personas que no reciben mensajes de marketing de ninguna empresa. No es un error de la campaña.',
        'Desde ese celular escribe «Hola» al WhatsApp de la campaña{numero} y envía la prueba otra vez, o prueba con otro celular.', true],
    '131050' => ['Ese celular detuvo los mensajes de marketing',
        'Desde ese celular se pidió en WhatsApp no recibir más ofertas y anuncios de la campaña.',
        'En ese celular abre el chat de la campaña y reanuda las ofertas y anuncios, o prueba con otro celular.'],
    '131026' => ['Ese celular no puede recibirla',
        'Meta no pudo entregarla: el número no tiene WhatsApp, su WhatsApp está desactualizado o no ha aceptado las condiciones nuevas de WhatsApp.',
        'Revisa que el número esté bien escrito, actualiza WhatsApp en ese celular y envía la prueba otra vez.'],
    '131056' => ['Muchos mensajes seguidos al mismo celular',
        'Salieron muchos mensajes seguidos a ese celular y Meta los frenó.',
        'Espera unos minutos y envía la prueba otra vez.'],
    '131021' => ['Es el mismo número de la campaña',
        'Ese es el número desde el que escribe la campaña, y no puede escribirse a sí mismo.',
        'Prueba con otro celular.'],
    // Por la plantilla
    '131053' => ['Meta no pudo abrir la imagen o el video',
        'Meta no pudo descargar la imagen o el video de la plantilla.',
        'Vuelve a subir el archivo en «Plantillas en la plataforma» y envía la prueba otra vez.'],
    '132001' => ['Meta no encuentra la plantilla',
        'Meta no encuentra esta plantilla aprobada en su idioma.',
        'Pulsa «Traer plantillas de Meta» y mira en qué estado quedó.'],
    '132015' => ['Plantilla pausada por Meta',
        'Meta pausó esta plantilla por baja calidad: varias personas la bloquearon o la reportaron.',
        'Usa otra plantilla mientras Meta la reactiva.'],
    '132016' => ['Plantilla desactivada por Meta',
        'Meta desactivó esta plantilla para siempre por baja calidad.',
        'Crea otra plantilla con un texto distinto.'],
    // Por la cuenta de la campaña: así no le llega a nadie
    '131042' => ['Problema con el pago en Meta',
        'Meta no pudo cobrar los mensajes de la cuenta de WhatsApp. No es ese celular: mientras siga así no le llega a nadie.',
        'Entra a business.facebook.com, abre la facturación de la cuenta de WhatsApp y revisa la tarjeta, el saldo y el límite de gasto.'],
    '131031' => ['Cuenta de WhatsApp bloqueada',
        'Meta bloqueó o limitó la cuenta de WhatsApp de la campaña. No es ese celular: mientras siga así no le llega a nadie.',
        'Entra al Administrador de WhatsApp en business.facebook.com y revisa el aviso de la cuenta.'],
    '368' => ['Cuenta de WhatsApp limitada',
        'Meta limitó la cuenta de WhatsApp de la campaña por sus políticas. No es ese celular: mientras siga así no le llega a nadie.',
        'Entra al Administrador de WhatsApp en business.facebook.com y revisa el aviso de la cuenta.'],
    '130497' => ['La cuenta no puede escribir a este país',
        'Meta no le permite a la cuenta de la campaña escribir a celulares de este país. No es ese celular: mientras siga así no le llega a nadie.',
        'Entra al Administrador de WhatsApp en business.facebook.com y revisa las restricciones de la cuenta.'],
    '131048' => ['Meta frenó el número de la campaña',
        'Varias personas bloquearon o reportaron mensajes de la campaña y Meta frenó el número por ahora.',
        'Espera unas horas y revisa la calidad del número en Configuración, con «Probar conexión con Meta».'],
    '131037' => ['Falta aprobar el nombre del número',
        'Meta todavía no aprueba el nombre que muestra el WhatsApp de la campaña.',
        'Entra al Administrador de WhatsApp en business.facebook.com y revisa el nombre del número.'],
    '133010' => ['Número de la campaña sin registrar',
        'El número de la campaña no está registrado en la plataforma de WhatsApp.',
        'Entra al Administrador de WhatsApp en business.facebook.com y termina el registro del número.'],
    '190' => ['La llave de acceso no sirve',
        'Meta no aceptó la llave de acceso (WA_TOKEN): venció o la cambiaron.',
        'Genera una llave nueva en Meta y ponla en config.php.'],
    '130429' => ['Muchos mensajes a la vez',
        'El número de la campaña envió demasiados mensajes a la vez.',
        'Espera unos minutos y envía la prueba otra vez.'],
    '131000' => ['Falla de Meta', 'Meta tuvo una falla y no la entregó.', 'Espera unos minutos y envía la prueba otra vez.'],
    '131016' => ['Falla de Meta', 'El servicio de Meta no está disponible por ahora.', 'Espera unos minutos y envía la prueba otra vez.'],
    'red'    => ['Meta no respondió', 'El servidor no pudo conectarse con Meta o la respuesta tardó demasiado.', 'Espera un momento. Si la prueba no aparece en el celular, envíala otra vez.'],
];

/** Motivo de Meta explicado: título, qué pasó, qué hacer y si se arregla escribiendo primero. Null si no lo conocemos. */
function wa_motivo_entrega(?string $codigo, ?string $numero = null): ?array
{
    $m = WA_MOTIVOS_ENTREGA[(string)$codigo] ?? null;
    if (!$m) return null;
    return ['titulo' => $m[0], 'que' => $m[1], 'hacer' => str_replace('{numero}', $numero ? " ($numero)" : '', $m[2]), 'escribir' => $m[3] ?? false];
}

function wa_pruebas_listo(PDO $db): bool
{
    return esquema_tiene($db, 'wa_pruebas');
}

/** Anota una prueba que está por salir. Las viejas se borran. */
function wa_prueba_crear(PDO $db, string $telefono, string $plantilla): int
{
    $db->exec('DELETE FROM wa_pruebas WHERE created_at < NOW() - INTERVAL ' . WA_PRUEBA_DIAS . ' DAY');
    $db->prepare('INSERT INTO wa_pruebas (telefono, plantilla) VALUES (:t, :p)')->execute(['t' => $telefono, 'p' => mb_substr($plantilla, 0, 120)]);
    return (int)$db->lastInsertId();
}

/** Anota lo que respondió Meta al enviarla ($r: lo que devuelve wa_enviar_plantilla). */
function wa_prueba_respuesta(PDO $db, int $id, array $r): void
{
    $db->prepare('UPDATE wa_pruebas SET wamid = :w, estado = :e, error_codigo = :c, error_detalle = :d WHERE id = :id')->execute([
        'w' => $r['wamid'], 'e' => $r['ok'] ? (empty($r['retenido']) ? 'aceptado' : 'retenido') : 'error',
        'c' => $r['codigo'], 'd' => $r['detalle'], 'id' => $id,
    ]);
}

/**
 * Aviso del webhook (sent, delivered, read o failed). Devuelve cuántas pruebas cambió.
 * Meta puede avisar antes de que se alcance a guardar el identificador del mensaje: si hay
 * una prueba saliendo a ese celular en este momento, se espera un instante y se vuelve a buscar.
 */
function wa_prueba_aviso(PDO $db, string $tipo, string $wamid, string $telefono, ?string $codigo = null, ?string $detalle = null): int
{
    $estado = ['sent' => 'enviado', 'delivered' => 'entregado', 'read' => 'leido', 'failed' => 'error'][$tipo] ?? null;
    if (!$estado || !wa_pruebas_listo($db)) return 0;

    $buscar = $db->prepare("SELECT SUM(wamid = :w) AS esta, SUM(estado = 'enviando' AND created_at >= NOW() - INTERVAL 1 MINUTE) AS saliendo
                            FROM wa_pruebas WHERE wamid = :w2 OR telefono = :t");
    for ($i = 0; ; $i++) {
        $buscar->execute(['w' => $wamid, 'w2' => $wamid, 't' => $telefono]);
        $hay = $buscar->fetch(PDO::FETCH_ASSOC);
        if ((int)$hay['esta'] > 0) break;
        if ((int)$hay['saliendo'] === 0 || $i >= 6) return 0;   // no es de una prueba
        usleep(300000);
    }

    $orden = "FIELD(estado, '" . implode("', '", WA_PRUEBA_RECORRIDO) . "')";
    $st = $db->prepare("UPDATE wa_pruebas SET estado = :e, error_codigo = :c, error_detalle = :d WHERE wamid = :w AND $orden < :o");
    $st->execute(['e' => $estado, 'c' => $estado === 'error' ? $codigo : null, 'd' => $estado === 'error' ? $detalle : null,
                  'w' => $wamid, 'o' => array_search($estado, WA_PRUEBA_RECORRIDO, true) + 1]);
    return $st->rowCount();
}

/**
 * Últimas pruebas, la más nueva primero. A cada una se le agrega "motivo" (por qué no llegó, explicado) y
 * "escribio": esa persona le escribió a la campaña después de la prueba, y con eso deja de contar el límite de marketing.
 * "hace" son segundos calculados en la base (el reloj del servidor puede tener otra zona horaria).
 */
function wa_pruebas_recientes(PDO $db, int $limite = 5): array
{
    if (!wa_pruebas_listo($db)) return [];
    $pruebas = $db->query('SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS hace FROM wa_pruebas ORDER BY id DESC LIMIT ' . $limite)->fetchAll(PDO::FETCH_ASSOC);
    $numero = wa_numero_campana($db);
    $escribio = $db->prepare('SELECT COUNT(*) FROM wa_entrantes WHERE telefono = :t AND recibido_at >= :desde');
    foreach ($pruebas as &$p) {
        $p['hace'] = (int)$p['hace'];
        $p['motivo'] = $p['estado'] === 'error' ? wa_motivo_entrega($p['error_codigo'], $numero) : null;
        $p['escribio'] = false;
        if (!empty($p['motivo']['escribir'])) {
            $escribio->execute(['t' => $p['telefono'], 'desde' => $p['created_at']]);
            $p['escribio'] = (int)$escribio->fetchColumn() > 0;
        }
    }
    unset($p);
    return $pruebas;
}

/** ¿La página se sigue actualizando sola? Hasta 10 minutos después de la última prueba, o hasta que la abran. */
function wa_pruebas_en_vivo(array $pruebas): bool
{
    return $pruebas && $pruebas[0]['hace'] < 600 && $pruebas[0]['estado'] !== 'leido';
}

/**
 * Número de WhatsApp de la campaña como lo muestra Meta («+57 300 1234567»), para decir a dónde escribir.
 * Se le pregunta a Meta una sola vez (con $preguntar) y queda guardado con el id del número.
 */
function wa_numero_campana(PDO $db, bool $preguntar = false): ?string
{
    if (!wa_configurado() || !esquema_tiene($db, 'configuracion')) return null;
    $id = (string)wa_cfg('WA_PHONE_NUMBER_ID');
    $guardado = explode('|', (string)$db->query("SELECT valor FROM configuracion WHERE clave = 'wa_numero_campana'")->fetchColumn(), 2);
    if ($guardado[0] === $id && ($guardado[1] ?? '') !== '') return $guardado[1];
    if (!$preguntar) return null;
    [$http, $j] = wa_api('GET', $id . '?fields=display_phone_number');
    $numero = $http === 200 ? trim((string)($j['display_phone_number'] ?? '')) : '';
    if ($numero === '') return null;
    $db->prepare("INSERT INTO configuracion (clave, valor) VALUES ('wa_numero_campana', :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)")
       ->execute(['v' => mb_substr("$id|$numero", 0, 255)]);
    return $numero;
}
