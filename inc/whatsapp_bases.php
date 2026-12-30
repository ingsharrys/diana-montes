<?php
/**
 * Mis bases (Admin › WhatsApp › Mis bases): las bases de contactos subidas, una por una.
 *
 * Una base es el nombre que se le puso al archivo al subirlo (wa_contactos.lista). Cada
 * celular está una sola vez en toda la plataforma: al unir bases no quedan repetidos.
 *
 * De cada archivo se guarda qué filas no entraron y por qué (wa_cargas, wa_cargas_fuera),
 * para verlas y corregirlas. Nada de esto borra contactos:
 *   - depurar aparta el contacto (depurado_at): deja de contar y de recibir mensajes, no
 *     vuelve a entrar si se sube el mismo archivo, y se puede restaurar;
 *   - unir cambia el nombre de la base y cada contacto recuerda de cuál vino
 *     (lista_origen): se pueden volver a separar.
 *
 * WhatsApp no deja saber si un número lo usa antes de escribirle. Se sabe cuando Meta
 * avisa que el mensaje llegó o que no se pudo entregar (error 131026).
 */

/** Error de Meta que habla del número: no tiene WhatsApp o no puede recibirlo. Los demás son límites de Meta o fallas de la plantilla o la cuenta. */
const WA_ERROR_SIN_WHATSAPP = '131026';

/** La persona detuvo en WhatsApp los mensajes de marketing de la campaña: no se le insiste. */
const WA_ERROR_DETUVO = '131050';

/** En qué va cada número: [etiqueta, color de la etiqueta, qué quiere decir]. */
const WA_NUMEROS = [
    'funciona'  => ['Funciona', 'tag-green', 'Le llegó un mensaje de la campaña o respondió.'],
    'comprobar' => ['Por comprobar', 'tag-grey', 'Está bien escrito. Se sabe si recibe WhatsApp cuando se le envía un mensaje.'],
    'error'     => ['No recibe WhatsApp', 'tag-red', 'Meta no pudo entregarle el mensaje: el número no tiene WhatsApp o lo tiene sin actualizar.'],
    'inventado' => ['Parece inventado', 'tag-red', 'Termina en siete cifras iguales o en escalera, como 1234567.'],
];

/** Finales de un celular que parecen inventados: siete cifras iguales o en escalera. */
const WA_NUMERO_INVENTADO = '^3[0-9]{2}(0{7}|1{7}|2{7}|3{7}|4{7}|5{7}|6{7}|7{7}|8{7}|9{7}|0123456|1234567|2345678|3456789|9876543|8765432|7654321|6543210)$';

/** Por qué una fila del archivo no entró a la base: [título del grupo, ¿se corrige aquí?]. */
const WA_FUERA = [
    'celular'   => ['Celular mal escrito', true],
    'nombre'    => ['Sin nombre', true],
    'repetido'  => ['Repetidos en el archivo', false],
    'otra_base' => ['Ya estaban en tus bases', false],
    'red'       => ['Ya son parte de la red', false],
    'depurado'  => ['Ya los habías depurado', false],
];

/** Contactos por página. */
const WA_BASE_POR_PAGINA = 50;

/** ¿Ya están las tablas y columnas de Mis bases? (hace falta "Actualizar plataforma") */
function wa_bases_listo(PDO $db): bool
{
    return wa_contactos_listo($db) && esquema_tiene($db, 'wa_contactos', 'depurado_at')
        && esquema_tiene($db, 'wa_cargas') && esquema_tiene($db, 'wa_cargas_fuera');
}

/** Condición SQL de los contactos sin depurar (vacía si la plataforma aún no se actualiza). */
function wa_sql_sin_depurar(PDO $db, string $c = 'c'): string
{
    return esquema_tiene($db, 'wa_contactos', 'depurado_at') ? " AND $c.depurado_at IS NULL" : '';
}

/* ======================= Qué se sabe de cada número ======================= */

/** Une a wa_contactos c, como m, lo que pasó con sus mensajes masivos: cuándo le llegó uno y cuándo Meta dijo que no recibe WhatsApp. */
function wa_sql_avisos_masivos(PDO $db): string
{
    if (!wa_campana_contactos_listo($db)) return ' LEFT JOIN (SELECT NULL AS contacto_id, NULL AS llego, NULL AS fallo) m ON m.contacto_id = c.id';
    return " LEFT JOIN (SELECT contacto_id, MAX(COALESCE(leido_at, entregado_at)) AS llego,
                               MAX(IF(estado = 'error' AND error_codigo = '" . WA_ERROR_SIN_WHATSAPP . "', error_at, NULL)) AS fallo
                        FROM wa_mensajes WHERE contacto_id IS NOT NULL GROUP BY contacto_id) m ON m.contacto_id = c.id";
}

/** En qué va el número de wa_contactos c (una clave de WA_NUMEROS), en SQL. Manda lo último que se supo de él. */
function wa_sql_numero(): string
{
    $nunca = "TIMESTAMP'1970-01-01 00:00:00'";
    $llego = "GREATEST(COALESCE(c.entregado_at, $nunca), COALESCE(c.leido_at, $nunca), COALESCE(c.respondio_at, $nunca), COALESCE(c.registrado_at, $nunca), COALESCE(m.llego, $nunca))";
    $fallo = "GREATEST(IF(c.envio_estado = 'error' AND c.error_codigo = '" . WA_ERROR_SIN_WHATSAPP . "', COALESCE(c.enviado_at, c.encolado_at, c.created_at), $nunca), COALESCE(m.fallo, $nunca))";
    return "CASE WHEN $fallo > $llego THEN 'error'
                 WHEN $llego > $nunca THEN 'funciona'
                 WHEN c.telefono REGEXP '" . WA_NUMERO_INVENTADO . "' THEN 'inventado'
                 ELSE 'comprobar' END";
}

/** Contacto que ya es parte de la red (entró por el chat o se registró por otro lado), en SQL. */
const WA_SQL_CONTACTO_EN_RED = '(c.simpatizante_id IS NOT NULL OR EXISTS (SELECT 1 FROM simpatizantes sr WHERE sr.telefono = c.telefono))';

/** Qué tiene de malo un celular que no entró ("Tiene 9 dígitos: le falta 1"). */
function wa_celular_problema(string $tel): string
{
    $n = normalizar_celular($tel);
    $d = strlen($n);
    if ($d === 0) return 'No trae celular';
    if ($d < 10)  return "Tiene $d " . ($d === 1 ? 'dígito' : 'dígitos') . ': ' . ($d === 9 ? 'le falta 1' : 'le faltan ' . (10 - $d));
    if ($d >= 20) return "Tiene $d dígitos: parece que trae dos números";
    if ($d > 10)  return "Tiene $d dígitos: " . ($d === 11 ? 'le sobra 1' : 'le sobran ' . ($d - 10));
    return str_starts_with($n, '60') ? 'Es un teléfono fijo, no un celular' : 'Un celular empieza por 3';
}

/**
 * Qué pasó con la invitación de un contacto y con la persona: [texto, color de la etiqueta].
 * Un error que no es del número se explica en español para no confundirlo con un número malo.
 */
function wa_contacto_situacion(array $c): array
{
    if (!empty($c['en_red']) || $c['simpatizante_id']) return ['Ya está en la red', 'tag-green'];
    if ($c['baja_at'])             return ['Pidió no recibir mensajes', 'tag-grey'];
    if ($c['respuesta'] === 'no')  return ['Dijo No', 'tag-grey'];
    if ($c['respuesta'] === 'si')  return ['Dijo Sí', 'tag-green'];
    if ($c['envio_estado'] === 'error') return [($c['error_codigo'] ?? '') === WA_ERROR_SIN_WHATSAPP ? 'No le llegó la invitación' : 'No le llegó: ' . wa_error_en_corto($c['error_codigo'] ?? null, $c['error_detalle']), 'tag-gold'];
    return match ($c['envio_estado']) {
        'en_cola'   => ['Invitación en cola', 'tag-gold'],
        'enviado'   => $c['enviado_at'] && strtotime($c['enviado_at']) < time() - 2 * 86400 ? ['Enviada, sin entregar', 'tag-gold'] : ['Invitación enviada', 'tag-blue'],
        'entregado' => ['Le llegó la invitación', 'tag-blue'],
        'leido'     => ['Leyó la invitación', 'tag-blue'],
        default     => ['Sin invitar', 'tag-grey'],
    };
}

/** Motivo de un mensaje que no llegó, en pocas palabras. Si no conocemos el código, el texto de Meta. */
function wa_error_en_corto(?string $codigo, ?string $detalle): string
{
    if ((string)$codigo === WA_ERROR_SIN_WHATSAPP) return 'el número no recibe WhatsApp';
    if ($m = wa_motivo_entrega($codigo)) return str_starts_with($m['titulo'], 'Meta') ? $m['titulo'] : mb_strtolower(mb_substr($m['titulo'], 0, 1)) . mb_substr($m['titulo'], 1);
    return trim((string)$detalle) !== '' ? (string)$detalle : 'Meta no dijo por qué';
}

/* ======================= Las bases ======================= */

/** El nombre de una base tal como está guardado, aunque lo escriban con otras mayúsculas o tildes. Si no existe, el mismo. */
function wa_base_nombre(PDO $db, string $lista): string
{
    $lista = mb_substr(trim(preg_replace('/\s+/u', ' ', $lista)), 0, 80);
    foreach (['wa_contactos', 'wa_cargas'] as $tabla) {
        if ($lista === '' || !esquema_tiene($db, $tabla)) continue;
        $st = $db->prepare("SELECT lista FROM $tabla WHERE lista = :l ORDER BY id LIMIT 1");
        $st->execute(['l' => $lista]);
        if (($ya = $st->fetchColumn()) !== false) return (string)$ya;
    }
    return $lista;
}

/** ¿Hay una base con ese nombre? (con contactos o, si no entró nadie, con su archivo) */
function wa_base_existe(PDO $db, string $lista): bool
{
    foreach (['wa_contactos', 'wa_cargas'] as $tabla) {
        $st = $db->prepare("SELECT 1 FROM $tabla WHERE lista = :l LIMIT 1");
        $st->execute(['l' => $lista]);
        if ($st->fetchColumn()) return true;
    }
    return false;
}

/**
 * Las bases con sus cifras, la más nueva primero (con $solo, únicamente esa). También las de un
 * archivo del que no entró nadie porque todos ya estaban. Cada una trae: lista, total (sin depurados),
 * funciona, comprobar, error, inventado, con_error (los dos juntos), depurados, por_invitar, en_red,
 * no_quieren, reintentar, desde, origenes => [base => n], cargas => [archivos] y fuera => [motivo => n].
 */
function wa_bases_listar(PDO $db, ?string $solo = null): array
{
    $donde = $solo === null ? '' : ' WHERE c.lista = :l';
    $p = $solo === null ? [] : ['l' => $solo];
    $st = $db->prepare(
        "SELECT MIN(t.lista) AS lista, SUM(t.activo) AS total, SUM(t.activo AND t.numero = 'funciona') AS funciona, SUM(t.activo AND t.numero = 'comprobar') AS comprobar,
                SUM(t.activo AND t.numero = 'error') AS error, SUM(t.activo AND t.numero = 'inventado') AS inventado,
                SUM(NOT t.activo AND t.motivo <> 'corregido') AS depurados, SUM(t.activo AND t.pendiente AND NOT t.en_red) AS por_invitar, SUM(t.activo AND t.en_red) AS en_red,
                SUM(t.activo AND NOT t.en_red AND t.no_quiere) AS no_quieren, SUM(t.activo AND t.reintentar) AS reintentar, MIN(t.created_at) AS desde
         FROM (SELECT c.lista, c.created_at, c.depurado_at IS NULL AS activo, COALESCE(c.depurado_motivo, '') AS motivo, " . wa_sql_numero() . " AS numero, (c.envio_estado = 'pendiente' AND c.baja_at IS NULL) AS pendiente,
                      " . WA_SQL_CONTACTO_EN_RED . " AS en_red, (c.baja_at IS NOT NULL OR COALESCE(c.respuesta, '') = 'no') AS no_quiere, (" . wa_sql_reintentar() . ") AS reintentar
               FROM wa_contactos c" . wa_sql_avisos_masivos($db) . "$donde) t
         GROUP BY t.lista"
    );
    $st->execute($p);
    $bases = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $lista = wa_base_nombre($db, (string)$b['lista']);
        $bases[$lista] = array_map('intval', array_diff_key($b, ['lista' => 1, 'desde' => 1])) + ['lista' => $lista, 'desde' => $b['desde'], 'origenes' => [], 'cargas' => [], 'fuera' => []];
        $bases[$lista]['con_error'] = $bases[$lista]['error'] + $bases[$lista]['inventado'];
    }

    // De qué bases vienen los contactos de una base unida
    $st = $db->prepare("SELECT c.lista, c.lista_origen, COUNT(*) AS n FROM wa_contactos c WHERE c.lista_origen IS NOT NULL AND COALESCE(c.depurado_motivo, '') <> 'corregido'"
                       . ($solo === null ? '' : ' AND c.lista = :l') . ' GROUP BY c.lista, c.lista_origen ORDER BY n DESC');
    $st->execute($p);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) if (isset($bases[$o['lista']])) $bases[$o['lista']]['origenes'][$o['lista_origen']] = (int)$o['n'];

    // Sus archivos y lo que no entró de cada uno
    $st = $db->prepare('SELECT g.*, u.nombre AS usuario FROM wa_cargas g LEFT JOIN usuarios u ON u.id = g.usuario_id' . ($solo === null ? '' : ' WHERE g.lista = :l') . ' ORDER BY g.id DESC');
    $st->execute($p);
    $deCarga = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $lista = (string)$g['lista'];
        $bases[$lista] ??= array_fill_keys(['total', 'funciona', 'comprobar', 'error', 'inventado', 'con_error', 'depurados', 'por_invitar', 'en_red', 'no_quieren', 'reintentar'], 0)
                         + ['lista' => $lista, 'desde' => $g['created_at'], 'origenes' => [], 'cargas' => [], 'fuera' => []];
        $g['resumen'] = json_decode((string)$g['resumen'], true) ?: [];
        $bases[$lista]['cargas'][] = $g;
        if ($g['lista_origen'] !== null) $bases[$lista]['origenes'] += [$g['lista_origen'] => 0];   // aunque no le quede ningún contacto
        $deCarga[(int)$g['id']] = $lista;
    }
    if ($deCarga) {
        $sql = 'SELECT carga_id, motivo, COUNT(*) AS n FROM wa_cargas_fuera' . ($solo === null ? '' : ' WHERE carga_id IN (' . implode(',', array_keys($deCarga)) . ')') . ' GROUP BY carga_id, motivo';
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $x) {
            $lista = $deCarga[(int)$x['carga_id']] ?? null;
            if ($lista !== null) $bases[$lista]['fuera'][$x['motivo']] = ($bases[$lista]['fuera'][$x['motivo']] ?? 0) + (int)$x['n'];
        }
    }
    // La más nueva primero: por su último archivo o, si es de antes de guardar los archivos, por su primer contacto
    $bases = array_values(array_filter($bases, fn($b) => $b['total'] || $b['depurados'] || $b['cargas']));
    $fecha = fn(array $b) => max((string)$b['desde'], (string)($b['cargas'][0]['created_at'] ?? ''));
    usort($bases, fn($a, $b) => $fecha($b) <=> $fecha($a) ?: ($b['cargas'][0]['id'] ?? 0) <=> ($a['cargas'][0]['id'] ?? 0) ?: strcmp($a['lista'], $b['lista']));
    return $bases;
}

/** Una base con sus cifras, o null si no existe. */
function wa_base(PDO $db, string $lista): ?array
{
    return $lista === '' ? null : (wa_bases_listar($db, wa_base_nombre($db, $lista))[0] ?? null);
}

/**
 * Contactos de una base. $filtro: '' (todos), funciona, comprobar, error (con los que parecen inventados) o
 * depurados. $q busca por nombre o celular; con $celularCompleto solo encuentra celulares escritos enteros
 * (para quien no puede verlos). Con $pagina 0 salen todos, uno por uno (para la descarga). Devuelve ['filas', 'total', 'paginas', 'pagina'].
 */
function wa_base_contactos(PDO $db, string $lista, string $filtro = '', string $q = '', int $pagina = 1, bool $celularCompleto = false): array
{
    $donde = 'c.lista = :l AND ' . ($filtro === 'depurados' ? "c.depurado_at IS NOT NULL AND c.depurado_motivo <> 'corregido'" : 'c.depurado_at IS NULL');
    $p = ['l' => $lista];
    $numeros = ['funciona' => "'funciona'", 'comprobar' => "'comprobar'", 'error' => "'error', 'inventado'"][$filtro] ?? null;
    if ($numeros) $donde .= ' AND (' . wa_sql_numero() . ") IN ($numeros)";
    if ($q !== '') {
        $digitos = normalizar_celular($q);
        $porCelular = $celularCompleto ? strlen($digitos) === 10 : strlen($digitos) >= 3;
        $donde .= ' AND (c.nombre LIKE :q' . ($porCelular ? ' OR c.telefono LIKE :t' : '') . ')';
        $p['q'] = '%' . addcslashes($q, '%_\\') . '%';
        if ($porCelular) $p['t'] = $celularCompleto ? $digitos : "%$digitos%";
    }
    $desde = ' FROM wa_contactos c' . wa_sql_avisos_masivos($db);
    $st = $db->prepare("SELECT COUNT(*)$desde WHERE $donde");
    $st->execute($p);
    $total = (int)$st->fetchColumn();
    $paginas = max(1, (int)ceil($total / WA_BASE_POR_PAGINA));
    $limite = '';
    if ($pagina > 0) {
        $pagina = min($pagina, $paginas);
        $limite = ' LIMIT ' . WA_BASE_POR_PAGINA . ' OFFSET ' . ($pagina - 1) * WA_BASE_POR_PAGINA;
    }
    $st = $db->prepare('SELECT c.*, z.nombre AS zona_nombre, ' . wa_sql_numero() . ' AS numero, ' . WA_SQL_CONTACTO_EN_RED . " AS en_red$desde LEFT JOIN zonas z ON z.id = c.zona_id
                        WHERE $donde ORDER BY " . ($filtro === 'depurados' ? 'c.depurado_at DESC, c.nombre, c.id' : 'c.nombre, c.id') . $limite);
    $st->execute($p);
    $st->setFetchMode(PDO::FETCH_ASSOC);
    return ['filas' => $pagina > 0 ? $st->fetchAll() : $st, 'total' => $total, 'paginas' => $paginas, 'pagina' => $pagina];
}

/* ======================= Archivos subidos y lo que no entró ======================= */

/** Guarda el archivo que se subió y las filas que no entraron. $fuera: [[nombre, celular, motivo, otros datos o null]…]. */
function wa_carga_anotar(PDO $db, string $lista, array $cuentas, array $fuera, string $archivo, ?int $usuarioId): int
{
    $db->prepare('INSERT INTO wa_cargas (lista, archivo, resumen, usuario_id) VALUES (:l, :a, :r, :u)')->execute([
        'l' => $lista, 'a' => mb_substr($archivo, 0, 160) ?: null, 'r' => json_encode($cuentas, JSON_UNESCAPED_UNICODE), 'u' => $usuarioId,
    ]);
    $id = (int)$db->lastInsertId();
    foreach (array_chunk($fuera, 300) as $grupo) {
        $p = [];
        foreach ($grupo as [$nombre, $tel, $motivo, $datos]) {
            array_push($p, $id, mb_substr($nombre, 0, 150) ?: null, mb_substr($tel, 0, 40) ?: null, $motivo, $datos ? (json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: null) : null);
        }
        $db->prepare('INSERT INTO wa_cargas_fuera (carga_id, nombre, telefono, motivo, datos) VALUES ' . implode(',', array_fill(0, count($grupo), '(?, ?, ?, ?, ?)')))->execute($p);
    }
    return $id;
}

/**
 * Filas de los archivos de una base que no entraron, las que se pueden corregir primero. $motivo: una clave de
 * WA_FUERA, o '' para todas. A cada una se le agrega "porque" (la explicación, con dónde está hoy ese celular).
 */
function wa_base_fuera(PDO $db, string $lista, string $motivo = '', string $q = '', int $pagina = 1, bool $celularCompleto = false): array
{
    $donde = 'g.lista = :l'; $p = ['l' => $lista];
    if (isset(WA_FUERA[$motivo])) { $donde .= ' AND f.motivo = :m'; $p['m'] = $motivo; }
    if ($q !== '') {
        $digitos = normalizar_celular($q);
        $porCelular = $celularCompleto ? strlen($digitos) === 10 : strlen($digitos) >= 3;
        $donde .= ' AND (f.nombre LIKE :q' . ($porCelular ? ' OR f.telefono LIKE :t' : '') . ')';
        $p['q'] = '%' . addcslashes($q, '%_\\') . '%';
        if ($porCelular) $p['t'] = $celularCompleto ? $digitos : "%$digitos%";
    }
    $st = $db->prepare("SELECT COUNT(*) FROM wa_cargas_fuera f JOIN wa_cargas g ON g.id = f.carga_id WHERE $donde");
    $st->execute($p);
    $total = (int)$st->fetchColumn();
    $paginas = max(1, (int)ceil($total / WA_BASE_POR_PAGINA));
    $limite = '';
    if ($pagina > 0) {
        $pagina = min($pagina, $paginas);
        $limite = ' LIMIT ' . WA_BASE_POR_PAGINA . ' OFFSET ' . ($pagina - 1) * WA_BASE_POR_PAGINA;
    }
    $st = $db->prepare("SELECT f.id, f.nombre, f.telefono, f.motivo, g.archivo FROM wa_cargas_fuera f JOIN wa_cargas g ON g.id = f.carga_id
                        WHERE $donde ORDER BY FIELD(f.motivo, '" . implode("', '", array_keys(WA_FUERA)) . "'), f.id" . $limite);
    $st->execute($p);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);

    // Dónde está hoy cada celular que ya se tenía
    $donde = [];
    foreach (array_chunk(array_values(array_unique(array_filter(array_column($filas, 'telefono')))), 500) as $tels) {
        $st = $db->prepare('SELECT telefono, nombre, lista, depurado_at, depurado_motivo FROM wa_contactos WHERE telefono IN (' . implode(',', array_fill(0, count($tels), '?')) . ')');
        $st->execute($tels);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) $donde[$c['telefono']] = $c;
    }
    foreach ($filas as &$f) {
        $c = $donde[$f['telefono']] ?? null;
        $corregido = ($c['depurado_motivo'] ?? '') === 'corregido';
        $esta = !$c ? '' : ($corregido ? ': tenía un error y ya lo corregiste'
              : ': está ' . ($c['lista'] === $lista ? 'en esta base' : 'en «' . $c['lista'] . '»') . ($c['depurado_at'] ? ', en Depurados,' : '')
                . ($c['nombre'] !== $f['nombre'] ? ' a nombre de ' . $c['nombre'] : ''));
        $f['porque'] = match ($f['motivo']) {
            'celular'   => wa_celular_problema((string)$f['telefono']),
            'nombre'    => 'La fila no trae el nombre',
            'red'       => 'Ya es parte de la red: no hace falta invitar a esta persona',
            'depurado'  => $corregido ? 'Ese número tenía un error y ya lo corregiste' : 'Ya lo habías apartado de tus bases' . ($c && !$c['depurado_at'] ? ', y luego lo restauraste' : ''),
            default     => rtrim(($f['motivo'] === 'repetido' ? 'Venía más de una vez en el archivo' : 'Ya lo tenías') . $esta, ','),
        };
    }
    unset($f);
    return ['filas' => $filas, 'total' => $total, 'paginas' => $paginas, 'pagina' => $pagina];
}

/** Borra el historial de un archivo y su lista de los que no entraron. Los contactos no se tocan. */
function wa_carga_borrar(PDO $db, int $id): bool
{
    $db->prepare('DELETE FROM wa_cargas_fuera WHERE carga_id = :id')->execute(['id' => $id]);
    $st = $db->prepare('DELETE FROM wa_cargas WHERE id = :id');
    $st->execute(['id' => $id]);
    return $st->rowCount() > 0;
}

/** Corrige una fila que no entró (celular mal escrito o sin nombre) y la agrega a su base. Devuelve [id del contacto o null, error o null]. */
function wa_fuera_corregir(PDO $db, int $id, string $nombre, string $telefono): array
{
    $st = $db->prepare('SELECT f.*, g.lista, g.lista_origen FROM wa_cargas_fuera f JOIN wa_cargas g ON g.id = f.carga_id WHERE f.id = :id');
    $st->execute(['id' => $id]);
    $f = $st->fetch(PDO::FETCH_ASSOC);
    if (!$f || empty(WA_FUERA[$f['motivo']][1])) return [null, 'Esa fila ya no está por corregir.'];
    [$nombre, $tel, $error] = wa_base_revisar($db, $nombre, $telefono);
    if ($error) return [null, $error];
    $db->beginTransaction();
    try {
        $nuevo = wa_contacto_guardar($db, $tel, ['lista' => $f['lista'], 'lista_origen' => $f['lista_origen'], 'nombre' => $nombre]
                                                + wa_contactos_datos(json_decode((string)$f['datos'], true) ?: [], wa_contactos_zonas($db)));
        $db->prepare('DELETE FROM wa_cargas_fuera WHERE id = :id')->execute(['id' => $id]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    return [$nuevo, null];
}

/**
 * Guarda a una persona con ese celular ($d: columna de wa_contactos => valor) y devuelve su id. Si el número se había
 * apartado al corregirlo, vuelve a usar esa ficha, que conserva lo que ya se sabe de él.
 */
function wa_contacto_guardar(PDO $db, string $tel, array $d): int
{
    $id = 0;
    if (wa_bases_listo($db)) {
        $st = $db->prepare("SELECT id FROM wa_contactos WHERE telefono = :t AND depurado_motivo = 'corregido' LIMIT 1");
        $st->execute(['t' => $tel]);
        $id = (int)$st->fetchColumn();
    }
    if ($id) {
        $d = array_diff_key($d, array_flip(['envio_estado', 'plantilla', 'idioma', 'encolado_at'])) + ['lista_origen' => null, 'depurado_at' => null, 'depurado_motivo' => null];
        $db->prepare('UPDATE wa_contactos SET ' . implode(', ', array_map(fn($c) => "$c = :$c", array_keys($d))) . ' WHERE id = :id')->execute($d + ['id' => $id]);
        return $id;
    }
    $d['telefono'] = $tel;
    $db->prepare('INSERT INTO wa_contactos (' . implode(', ', array_keys($d)) . ') VALUES (:' . implode(', :', array_keys($d)) . ')')->execute($d);
    return (int)$db->lastInsertId();
}

/** Quita de la lista una fila que no entró. */
function wa_fuera_descartar(PDO $db, int $id): bool
{
    $st = $db->prepare('DELETE FROM wa_cargas_fuera WHERE id = :id');
    $st->execute(['id' => $id]);
    return $st->rowCount() > 0;
}

/** Revisa un nombre y un celular escritos a mano. Devuelve [nombre limpio, celular de 10 dígitos, error o null]. $menos: id del contacto que se corrige. */
function wa_base_revisar(PDO $db, string $nombre, string $telefono, int $menos = 0): array
{
    $nombre = mb_substr(normalizar_nombre($nombre), 0, 150);
    $tel = normalizar_celular($telefono);
    if (mb_strlen($nombre) < 2) return [$nombre, $tel, 'Escribe el nombre.'];
    if ($e = error_celular($tel)) return [$nombre, $tel, $tel === '' ? $e : $e . ' ' . wa_celular_problema($tel) . '.'];
    $st = $db->prepare('SELECT nombre FROM simpatizantes WHERE telefono = :t LIMIT 1');
    $st->execute(['t' => $tel]);
    if (($ya = $st->fetchColumn()) !== false) return [$nombre, $tel, 'Ese celular ya es de alguien de la red (' . $ya . '): no hace falta invitarlo.'];
    $st = $db->prepare('SELECT id, nombre, lista, depurado_at, depurado_motivo FROM wa_contactos WHERE telefono = :t AND id <> :id LIMIT 1');
    $st->execute(['t' => $tel, 'id' => $menos]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if ($c && $c['depurado_motivo'] !== 'corregido') {
        return [$nombre, $tel, 'Ese celular ya está en la base «' . $c['lista'] . '» a nombre de ' . $c['nombre'] . ($c['depurado_at'] ? ', en Depurados: puedes restaurarlo desde ahí.' : '.')];
    }
    return [$nombre, $tel, null];
}

/* ======================= Cambiar el nombre, unir y separar ======================= */

/** Mensajes masivos programados que van a alguna de esas bases: [['id', 'nombre', 'lista', 'filtros' => […]]…]. */
function wa_base_programados(PDO $db, array $listas): array
{
    if (!wa_campanas_disponible($db)) return [];
    $r = [];
    foreach ($db->query("SELECT id, nombre, filtros FROM wa_campanas WHERE estado = 'programada'")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $f = wa_campana_filtros(json_decode((string)$c['filtros'], true) ?: []);
        if ($f['lista'] !== '' && in_array(wa_base_nombre($db, $f['lista']), $listas, true)) $r[] = ['id' => (int)$c['id'], 'nombre' => $c['nombre'], 'lista' => $f['lista'], 'filtros' => $f];
    }
    return $r;
}

/** Cambia el nombre de una base. Los mensajes programados para ella siguen yendo a la misma gente. Devuelve el error o null. */
function wa_base_renombrar(PDO $db, string $lista, string $nuevo): ?string
{
    $lista = wa_base_nombre($db, $lista);
    $nuevo = mb_substr(trim(preg_replace('/\s+/u', ' ', $nuevo)), 0, 80);
    if ($nuevo === '') return 'Escribe el nombre de la base.';
    if (!wa_base_existe($db, $lista)) return 'Esa base ya no existe.';
    if (wa_base_existe($db, $nuevo) && wa_base_nombre($db, $nuevo) !== $lista) return 'Ya tienes una base llamada «' . wa_base_nombre($db, $nuevo) . '». Para juntarlas, márcalas en Mis bases y pulsa «Unir».';
    $db->beginTransaction();
    try {
        foreach (wa_base_programados($db, [$lista]) as $c) {
            $c['filtros']['lista'] = $nuevo;
            $db->prepare('UPDATE wa_campanas SET filtros = :f, resumen = :r WHERE id = :id')
               ->execute(['f' => json_encode($c['filtros'], JSON_UNESCAPED_UNICODE), 'r' => wa_campana_resumen($db, $c['filtros']), 'id' => $c['id']]);
        }
        foreach (['wa_contactos', 'wa_cargas'] as $tabla) $db->prepare("UPDATE $tabla SET lista = :n WHERE lista = :l")->execute(['n' => $nuevo, 'l' => $lista]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    return null;
}

/**
 * Junta varias bases en una sola con el nombre $nombre (nuevo o el de una de ellas). Devuelve [contactos que quedaron, error o null].
 * Si hay un mensaje programado para una de ellas no se unen: le llegaría a más gente de la que se eligió.
 */
function wa_bases_unir(PDO $db, array $listas, string $nombre): array
{
    $listas = array_values(array_unique(array_map(fn($l) => wa_base_nombre($db, (string)$l), $listas)));
    $listas = array_values(array_filter($listas, fn($l) => $l !== '' && wa_base_existe($db, $l)));
    if (count($listas) < 2) return [0, 'Marca al menos dos bases para unirlas.'];
    $nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', $nombre)), 0, 80);
    if ($nombre === '') return [0, 'Escribe cómo se va a llamar la base unida.'];
    if (wa_base_existe($db, $nombre)) {
        $nombre = wa_base_nombre($db, $nombre);
        if (!in_array($nombre, $listas, true)) return [0, 'Ya tienes otra base llamada «' . $nombre . '». Márcala también o escribe un nombre distinto.'];
    }
    if ($prog = wa_base_programados($db, $listas)) {
        return [0, 'Hay un mensaje programado para «' . $prog[0]['lista'] . '» («' . $prog[0]['nombre'] . '») y al unirlas le llegaría a todas las bases. Únelas cuando salga, o cancélalo primero en Mensajes masivos.'];
    }
    $db->beginTransaction();
    try {
        foreach ($listas as $l) {
            foreach (['wa_contactos', 'wa_cargas'] as $tabla) {
                $db->prepare("UPDATE $tabla SET lista_origen = COALESCE(lista_origen, :o), lista = :n WHERE lista = :l")->execute(['o' => $l, 'n' => $nombre, 'l' => $l]);
            }
        }
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    $st = $db->prepare('SELECT COUNT(*) FROM wa_contactos c WHERE c.lista = :l AND c.depurado_at IS NULL');
    $st->execute(['l' => $nombre]);
    return [(int)$st->fetchColumn(), null];
}

/** Devuelve los contactos de una base unida a las bases de donde vinieron. Devuelve [nombres de esas bases, error o null]. */
function wa_base_separar(PDO $db, string $lista): array
{
    $lista = wa_base_nombre($db, $lista);
    $origenes = [];
    foreach (['wa_contactos', 'wa_cargas'] as $tabla) {
        $st = $db->prepare("SELECT DISTINCT lista_origen FROM $tabla WHERE lista = :l AND lista_origen IS NOT NULL");
        $st->execute(['l' => $lista]);
        $origenes = array_values(array_unique(array_merge($origenes, $st->fetchAll(PDO::FETCH_COLUMN))));
    }
    if (!$origenes) return [[], 'Esta base no viene de una unión.'];
    if ($prog = wa_base_programados($db, [$lista])) {
        return [[], 'Hay un mensaje programado para esta base («' . $prog[0]['nombre'] . '»). Sepáralas cuando salga, o cancélalo primero en Mensajes masivos.'];
    }
    $db->beginTransaction();
    try {
        foreach ($origenes as $o) {
            foreach (['wa_contactos', 'wa_cargas'] as $tabla) {
                $db->prepare("UPDATE $tabla SET lista = :o, lista_origen = NULL WHERE lista = :l AND lista_origen = :o2")->execute(['o' => $o, 'l' => $lista, 'o2' => $o]);
            }
        }
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    return [$origenes, null];
}

/* ======================= Depurar, restaurar y corregir ======================= */

/** Aparta estos contactos de sus bases y los saca de las colas de envío. Devuelve cuántos. */
function wa_contactos_depurar(PDO $db, array $ids, string $motivo): int
{
    $n = 0;
    $masivos = wa_campana_contactos_listo($db);
    foreach (array_chunk(array_map('intval', $ids), 500) as $grupo) {
        $en = implode(',', $grupo);
        $st = $db->prepare("UPDATE wa_contactos SET depurado_at = NOW(), depurado_motivo = :m, envio_estado = IF(envio_estado = 'en_cola', 'pendiente', envio_estado) WHERE id IN ($en) AND depurado_at IS NULL");
        $st->execute(['m' => $motivo]);
        $n += $st->rowCount();
        if ($masivos) $db->exec("UPDATE wa_mensajes SET estado = 'omitido', error_detalle = 'Se depuró de la base' WHERE contacto_id IN ($en) AND estado = 'pendiente'");
    }
    return $n;
}

/** Aparta de una base los números con error. $tipos: 'error' (Meta dijo que no reciben WhatsApp) y/o 'inventado'. Devuelve cuántos. */
function wa_base_depurar(PDO $db, string $lista, array $tipos): int
{
    $n = 0;
    foreach (array_intersect(['error', 'inventado'], $tipos) as $tipo) {
        $st = $db->prepare('SELECT c.id FROM wa_contactos c' . wa_sql_avisos_masivos($db) . ' WHERE c.lista = :l AND c.depurado_at IS NULL AND (' . wa_sql_numero() . ') = :t');
        $st->execute(['l' => $lista, 't' => $tipo]);
        $n += wa_contactos_depurar($db, $st->fetchAll(PDO::FETCH_COLUMN), $tipo);
    }
    return $n;
}

/** Devuelve a su base un contacto depurado. */
function wa_contacto_restaurar(PDO $db, int $id): bool
{
    $st = $db->prepare("UPDATE wa_contactos SET depurado_at = NULL, depurado_motivo = NULL WHERE id = :id AND depurado_at IS NOT NULL AND depurado_motivo <> 'corregido'");
    $st->execute(['id' => $id]);
    return $st->rowCount() > 0;
}

/** Devuelve a la base todos sus depurados. */
function wa_base_restaurar(PDO $db, string $lista): int
{
    $st = $db->prepare("UPDATE wa_contactos SET depurado_at = NULL, depurado_motivo = NULL WHERE lista = :l AND depurado_at IS NOT NULL AND depurado_motivo <> 'corregido'");
    $st->execute(['l' => $lista]);
    return $st->rowCount();
}

/** Contactos cuya invitación falló por algo que no es su número (un límite de Meta, la plantilla, la cuenta): se les puede volver a escribir. */
function wa_sql_reintentar(): string
{
    return "c.envio_estado = 'error' AND COALESCE(c.error_codigo, '') NOT IN ('" . WA_ERROR_SIN_WHATSAPP . "', '" . WA_ERROR_DETUVO . "')
            AND c.baja_at IS NULL AND COALESCE(c.respuesta, '') <> 'no' AND c.simpatizante_id IS NULL";
}

/** Deja "por invitar" otra vez a los que no les llegó por un motivo que no es su número. Devuelve cuántos. */
function wa_base_reintentar(PDO $db, string $lista): int
{
    $st = $db->prepare("UPDATE wa_contactos c SET c.envio_estado = 'pendiente', c.intentos = 0, c.encolado_at = NULL, c.error_detalle = NULL, c.error_codigo = NULL
                        WHERE c.lista = :l AND c.depurado_at IS NULL AND " . wa_sql_reintentar());
    $st->execute(['l' => $lista]);
    return $st->rowCount();
}

/**
 * Corrige el nombre o el celular de un contacto. Devuelve el error o null.
 * Con un celular nuevo la persona pasa a una ficha limpia (lo que Meta dijo del número viejo no es del nuevo) y el número
 * equivocado queda apartado sin nombre ni datos: así no vuelve a entrar si se sube otra vez el mismo archivo y, si su dueño
 * escribe, el chat le pregunta quién es.
 */
function wa_contacto_corregir(PDO $db, int $id, string $nombre, string $telefono): ?string
{
    $st = $db->prepare("SELECT * FROM wa_contactos WHERE id = :id AND COALESCE(depurado_motivo, '') <> 'corregido'");
    $st->execute(['id' => $id]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return 'Ese contacto ya no está en tus bases.';
    if (normalizar_celular($telefono) === $c['telefono']) {
        $nombre = mb_substr(normalizar_nombre($nombre), 0, 150);
        if (mb_strlen($nombre) < 2) return 'Escribe el nombre.';
        $db->prepare('UPDATE wa_contactos SET nombre = :n WHERE id = :id')->execute(['n' => $nombre, 'id' => $id]);
        return null;
    }
    if ($c['baja_at'] || $c['respuesta'] === 'no') return 'Esta persona pidió no recibir mensajes: no se le puede poner otro celular.';
    if ($c['simpatizante_id']) return 'Esta persona ya está en la red: su celular se cambia en Simpatizantes.';
    [$nombre, $tel, $error] = wa_base_revisar($db, $nombre, $telefono, $id);
    if ($error) return $error;

    $ficha = ['nombre' => $nombre] + array_intersect_key($c, array_flip(['lista', 'lista_origen', 'ref_externa', 'documento', 'ubicacion', 'zona_id', 'direccion', 'zona_tipo']));
    if ($c['envio_estado'] === 'en_cola' && !$c['depurado_at']) $ficha += array_intersect_key($c, array_flip(['envio_estado', 'plantilla', 'idioma', 'encolado_at']));   // conserva su turno
    $db->beginTransaction();
    try {
        $nuevo = wa_contacto_guardar($db, $tel, $ficha);
        // Los mensajes masivos que esperan en la cola salen al número nuevo
        if (wa_campana_contactos_listo($db)) {
            $db->prepare("UPDATE IGNORE wa_mensajes SET contacto_id = :n WHERE contacto_id = :v AND estado = 'pendiente'")->execute(['n' => $nuevo, 'v' => $id]);
        }
        wa_contactos_depurar($db, [$id], 'corregido');
        $db->prepare("UPDATE wa_contactos SET depurado_at = COALESCE(depurado_at, NOW()), depurado_motivo = 'corregido', nombre = '', ref_externa = NULL, documento = NULL,
                             ubicacion = NULL, zona_id = NULL, direccion = NULL, zona_tipo = NULL WHERE id = :id")->execute(['id' => $id]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    return null;
}
