<?php
/**
 * Contactos por invitar: bases externas (Excel o CSV) a las que se les escribe
 * por WhatsApp para invitarlas a la red. NO son parte de la red de Diana:
 * entran a ella solo cuando responden "Sí" al mensaje de inicio y completan el
 * chat de registro (/conversemos/?r=…). Hasta entonces viven en wa_contactos.
 *
 * Flujo: importar → encolar por tandas (plantilla + filtros) → el cron envía
 * respetando el tope diario compartido con la cola de la red → el webhook
 * anota entregado / leído / respuesta / baja → al registrarse se enlazan con
 * su registro en simpatizantes.
 */

/** Datos que una plantilla puede usar con un contacto (no tiene panel, líder ni puesto). */
const WA_CONTACTO_VARIABLES = ['primer_nombre', 'nombre', 'zona'];

/** Estados de envío y cómo se muestran. */
const WA_CONTACTO_ESTADOS = [
    'pendiente' => 'Por enviar', 'en_cola' => 'En cola', 'enviado' => 'Enviado',
    'entregado' => 'Entregado', 'leido' => 'Leído', 'error' => 'Con error',
];

function wa_contactos_listo(PDO $db): bool
{
    return esquema_tiene($db, 'wa_contactos');
}

/* ======================= Lectura del archivo ======================= */

/**
 * Lee la primera hoja de un .xlsx (o un .csv) y devuelve [filas, error].
 * Cada fila es una lista de textos; la primera es el encabezado.
 */
function wa_contactos_leer_archivo(string $ruta, string $nombreOriginal): array
{
    $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
    if ($ext === 'csv' || $ext === 'txt') return [wa_contactos_leer_csv($ruta), null];
    if ($ext !== 'xlsx') return [[], 'El archivo debe ser Excel (.xlsx) o CSV.'];
    if (!class_exists('ZipArchive') || !class_exists('XMLReader')) return [[], 'El servidor no puede leer Excel. Guarda el archivo como CSV y súbelo de nuevo.'];

    $zip = new ZipArchive();
    if ($zip->open($ruta) !== true) return [[], 'No se pudo abrir el Excel. ¿Está dañado o protegido con clave?'];

    // Primera hoja según el libro (no siempre es sheet1.xml)
    $hoja = 'xl/worksheets/sheet1.xml';
    $libro = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($libro && $rels && preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $libro, $m)
        && preg_match('/<Relationship\b[^>]*Id="' . preg_quote($m[1], '/') . '"[^>]*Target="([^"]+)"/', $rels, $t)) {
        $hoja = 'xl/' . ltrim(preg_replace('#^/?xl/#', '', $t[1]), '/');
    }

    // Textos compartidos
    $textos = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $r = new XMLReader();
        $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        // Ir al primer <si> y avanzar de hermano en hermano (read() + next() saltaría uno de cada dos)
        while ($r->read() && !($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si'));
        $hay = $r->nodeType === XMLReader::ELEMENT && $r->localName === 'si';
        while ($hay) {
            $si = new SimpleXMLElement($r->readOuterXml());
            $si->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $textos[] = implode('', array_map('strval', $si->xpath('.//x:t') ?: []));
            $hay = $r->next('si');
        }
    }

    $xml = $zip->getFromName($hoja);
    $zip->close();
    if ($xml === false) return [[], 'El Excel no tiene hojas con datos.'];

    $filas = [];
    $r = new XMLReader();
    $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    while ($r->read() && !($r->nodeType === XMLReader::ELEMENT && $r->localName === 'row'));
    $hay = $r->nodeType === XMLReader::ELEMENT && $r->localName === 'row';
    while ($hay) {
        $fila = new SimpleXMLElement($r->readOuterXml());
        $hay = $r->next('row');
        $valores = [];
        foreach ($fila->c as $c) {
            $col = wa_contactos_columna((string)$c['r']);
            $tipo = (string)$c['t'];
            if ($tipo === 's') $v = $textos[(int)$c->v] ?? '';
            elseif ($tipo === 'inlineStr') $v = (string)($c->is->t ?? '');
            else {
                $v = (string)$c->v;
                // Celulares y cédulas guardados como número (p. ej. 3001234567 o 3.001234567E9)
                if ($v !== '' && is_numeric($v) && (str_contains($v, 'E') || str_contains($v, '.'))) $v = sprintf('%.0f', (float)$v);
            }
            $valores[$col] = trim($v);
        }
        if ($valores) {
            $max = max(array_keys($valores));
            $filas[] = array_map(fn($i) => $valores[$i] ?? '', range(0, $max));
        }
    }
    return [$filas, null];
}

/** "AB12" → índice de columna 27 (A = 0). */
function wa_contactos_columna(string $ref): int
{
    $letras = preg_replace('/\d+/', '', strtoupper($ref));
    $n = 0;
    foreach (str_split($letras) as $l) $n = $n * 26 + (ord($l) - 64);
    return max(0, $n - 1);
}

function wa_contactos_leer_csv(string $ruta): array
{
    $texto = (string)file_get_contents($ruta);
    $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
    if (!mb_check_encoding($texto, 'UTF-8')) $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    $primera = strtok($texto, "\n");
    $sep = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : (substr_count($primera, "\t") > substr_count($primera, ',') ? "\t" : ',');
    $filas = [];
    $f = fopen('php://memory', 'r+');
    fwrite($f, $texto); rewind($f);
    while (($fila = fgetcsv($f, 0, $sep, '"', '')) !== false) $filas[] = array_map('trim', $fila);
    fclose($f);
    return $filas;
}

/** Texto en mayúsculas sin tildes ni signos, para comparar nombres de columnas y barrios. */
function wa_contactos_normal(string $t): string
{
    $t = mb_strtoupper(trim($t));
    $t = strtr($t, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9 ]+/', ' ', $t)));
}

/** Qué columna del archivo es cada dato, por el nombre del encabezado. */
function wa_contactos_mapa_columnas(array $encabezado): array
{
    $alias = [
        'nombre'    => ['NOMBRE', 'NOMBRES', 'NOMBRE COMPLETO', 'NOMBRES Y APELLIDOS'],
        'telefono'  => ['CELULAR', 'TELEFONO', 'WHATSAPP', 'MOVIL', 'NUMERO', 'NUMERO CELULAR', 'TELEFONO CELULAR'],
        'documento' => ['CEDULA', 'DOCUMENTO', 'CC', 'IDENTIFICACION', 'NUMERO DE DOCUMENTO'],
        'ubicacion' => ['UBICACION', 'BARRIO', 'VEREDA', 'BARRIO VEREDA', 'BARRIO O VEREDA', 'SECTOR'],
        'direccion' => ['DIRECCION'],
        'zona_tipo' => ['ZONA DE ORIGEN', 'ZONA', 'TIPO DE ZONA', 'AREA'],
        'ref'       => ['ID', 'CODIGO', 'CONSECUTIVO'],
    ];
    // Títulos en inglés: solo cuentan si el archivo no trae ese dato con su título en español
    $ingles = [
        'nombre'    => ['NAME', 'FULL NAME'],
        'telefono'  => ['PHONE', 'PHONE NUMBER', 'MOBILE', 'CELL PHONE'],
    ];
    $titulos = array_map(fn($h) => wa_contactos_normal((string)$h), $encabezado);
    $mapa = [];
    foreach ([$alias, $ingles] as $grupo) {
        foreach ($titulos as $i => $h) {
            foreach ($grupo as $campo => $nombres) {
                if (!isset($mapa[$campo]) && in_array($h, $nombres, true)) { $mapa[$campo] = $i; break; }
            }
        }
    }
    return $mapa;
}

/** Barrios y veredas por nombre normalizado (los nombres repetidos se descartan para no adivinar). */
function wa_contactos_zonas(PDO $db): array
{
    $mapa = $vistos = [];
    foreach ($db->query('SELECT id, nombre FROM zonas')->fetchAll(PDO::FETCH_ASSOC) as $z) {
        $k = wa_contactos_normal($z['nombre']);
        if (isset($vistos[$k])) { unset($mapa[$k]); continue; }
        $vistos[$k] = true;
        $mapa[$k] = (int)$z['id'];
    }
    return $mapa;
}

/** Los demás datos de una fila (texto tal como venía en el archivo) listos para guardar: columna de wa_contactos => valor. */
function wa_contactos_datos(array $d, array $zonas): array
{
    $ubic = mb_substr((string)($d['ubicacion'] ?? ''), 0, 120);
    $tipo = wa_contactos_normal((string)($d['zona_tipo'] ?? ''));
    $doc = normalizar_documento((string)($d['documento'] ?? ''));
    return [
        'ref_externa' => mb_substr((string)($d['ref'] ?? ''), 0, 30) ?: null,
        'documento'   => error_documento($doc) === null ? $doc : null,
        'ubicacion'   => $ubic ?: null,
        'zona_id'     => $ubic !== '' ? ($zonas[wa_contactos_normal($ubic)] ?? null) : null,
        'direccion'   => mb_substr((string)($d['direccion'] ?? ''), 0, 200) ?: null,
        'zona_tipo'   => str_starts_with($tipo, 'URB') ? 'urbana' : (str_starts_with($tipo, 'RUR') ? 'rural' : null),
    ];
}

/**
 * Importa las filas a wa_contactos. Un contacto por celular: los repetidos en el
 * archivo y los que ya existían se saltan, y quien ya está en la red no se importa.
 * El archivo queda anotado en Mis bases con las filas que no entraron y por qué.
 * Devuelve el conteo de lo que pasó con cada fila y el nombre con el que quedó la base.
 */
function wa_contactos_importar(PDO $db, array $filas, string $lista, string $archivo = '', ?int $usuarioId = null): array
{
    $r = ['filas' => 0, 'nuevos' => 0, 'repetidos' => 0, 'ya_existian' => 0, 'depurados' => 0, 'en_la_red' => 0, 'sin_celular' => 0, 'sin_nombre' => 0, 'con_barrio' => 0, 'error' => null];
    if (!$filas) { $r['error'] = 'El archivo está vacío.'; return $r; }
    $col = wa_contactos_mapa_columnas(array_shift($filas));
    if (!isset($col['nombre'], $col['telefono'])) {
        $r['error'] = 'No encontré las columnas "Nombre" y "Celular" (también sirven "Name" y "Phone") en la primera fila del archivo.';
        return $r;
    }
    $r['lista'] = $lista = wa_base_nombre($db, $lista);   // si ya hay una base con ese nombre, se suman a ella
    $anotar = wa_bases_listo($db);
    $zonas = wa_contactos_zonas($db);
    $red = array_flip($db->query('SELECT telefono FROM simpatizantes')->fetchAll(PDO::FETCH_COLUMN));
    // Celulares que ya se tienen, con 1 si se apartaron al depurar: esos no vuelven a entrar
    $existentes = $db->query('SELECT telefono, ' . ($anotar ? 'depurado_at IS NOT NULL' : '0') . ' FROM wa_contactos')->fetchAll(PDO::FETCH_KEY_PAIR);
    $ins = $db->prepare('INSERT IGNORE INTO wa_contactos (lista, nombre, telefono, ref_externa, documento, ubicacion, zona_id, direccion, zona_tipo)
                         VALUES (:lista, :nombre, :telefono, :ref_externa, :documento, :ubicacion, :zona_id, :direccion, :zona_tipo)');
    $vistos = $fuera = [];
    $db->beginTransaction();
    try {
        foreach ($filas as $f) {
            // (sin el apóstrofo que llevan los textos que parecen fórmula cuando se descarga una base)
            $dato = fn(string $c) => isset($col[$c]) ? preg_replace("/^'(?=[=+\\-@])/", '', trim((string)($f[$col[$c]] ?? ''))) : '';
            if (implode('', $f) === '') continue;
            $r['filas']++;
            $tel = normalizar_celular($dato('telefono'));
            $nombre = normalizar_nombre($dato('nombre'));
            $otros = array_filter(array_combine(['ref', 'documento', 'ubicacion', 'direccion', 'zona_tipo'], array_map($dato, ['ref', 'documento', 'ubicacion', 'direccion', 'zona_tipo'])), fn($v) => $v !== '');
            // Lo que se puede corregir se guarda tal como venía, con sus demás datos
            if (!preg_match('/^3\d{9}$/', $tel)) { $r['sin_celular']++; $fuera[] = [$nombre, $dato('telefono'), 'celular', $otros]; continue; }
            if (mb_strlen($nombre) < 2) { $r['sin_nombre']++; $fuera[] = [$nombre, $tel, 'nombre', $otros]; continue; }
            if (isset($vistos[$tel])) { $r['repetidos']++; $fuera[] = [$nombre, $tel, 'repetido', null]; continue; }
            $vistos[$tel] = true;
            if (isset($red[$tel])) { $r['en_la_red']++; $fuera[] = [$nombre, $tel, 'red', null]; continue; }
            if (isset($existentes[$tel])) {
                $r[$existentes[$tel] ? 'depurados' : 'ya_existian']++;
                $fuera[] = [$nombre, $tel, $existentes[$tel] ? 'depurado' : 'otra_base', null];
                continue;
            }
            $datos = wa_contactos_datos($otros, $zonas);
            if ($datos['zona_id']) $r['con_barrio']++;
            $ins->execute(['lista' => $lista, 'nombre' => mb_substr($nombre, 0, 150), 'telefono' => $tel] + $datos);
            $r['nuevos'] += $ins->rowCount();
        }
        if ($anotar && $r['filas']) wa_carga_anotar($db, $lista, array_diff_key($r, ['error' => 1, 'lista' => 1]), $fuera, $archivo, $usuarioId);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return $r;
}

/**
 * Agrega un contacto escrito a mano en el admin. $d = nombre, telefono, documento,
 * zona_id, direccion, lista. Devuelve [id del contacto o null, error o null].
 */
function wa_contactos_agregar(PDO $db, array $d): array
{
    $nombre = normalizar_nombre((string)($d['nombre'] ?? ''));
    if ($e = error_nombre_persona($nombre, 'su')) return [null, $e];
    $tel = normalizar_celular((string)($d['telefono'] ?? ''));
    if ($e = error_celular($tel)) return [null, $e];
    $doc = normalizar_documento((string)($d['documento'] ?? ''));
    if ($doc !== '' && ($e = error_documento($doc))) return [null, $e];

    $st = $db->prepare('SELECT nombre FROM simpatizantes WHERE telefono = :t' . ($doc !== '' ? ' OR documento = :d' : '') . ' LIMIT 1');
    $st->execute(['t' => $tel] + ($doc !== '' ? ['d' => $doc] : []));
    if (($ya = $st->fetchColumn()) !== false) return [null, 'Esa persona ya es parte de la red (' . $ya . '): no hace falta invitarla.'];
    $st = $db->prepare('SELECT * FROM wa_contactos WHERE telefono = :t LIMIT 1');
    $st->execute(['t' => $tel]);
    if (($ya = $st->fetch(PDO::FETCH_ASSOC)) && ($ya['depurado_motivo'] ?? '') !== 'corregido') {
        return [null, empty($ya['depurado_at']) ? 'Ese celular ya está en la base «' . $ya['lista'] . '».'
                                                : 'Ese celular lo apartaste de la base «' . $ya['lista'] . '». Restáuralo en Mis bases › Depurados.'];
    }

    $zona = null;
    if ((int)($d['zona_id'] ?? 0) > 0) {
        $st = $db->prepare('SELECT id, nombre, tipo FROM zonas WHERE id = :id');
        $st->execute(['id' => (int)$d['zona_id']]);
        if (!($zona = $st->fetch(PDO::FETCH_ASSOC))) return [null, 'Elige un barrio o vereda de la lista.'];
    }
    $dir = trim(preg_replace('/\s+/u', ' ', (string)($d['direccion'] ?? '')));
    if (mb_strlen($dir) > 200) return [null, 'La dirección es muy larga (máximo 200 caracteres).'];
    return [wa_contacto_guardar($db, $tel, [
        'lista' => wa_base_nombre($db, trim((string)($d['lista'] ?? '')) ?: 'Agregados a mano'), 'nombre' => mb_substr($nombre, 0, 150),
        'documento' => $doc ?: null, 'ubicacion' => $zona['nombre'] ?? null, 'zona_id' => $zona['id'] ?? null, 'direccion' => $dir ?: null,
        'zona_tipo' => $zona ? ($zona['tipo'] === 'rural' ? 'rural' : 'urbana') : null,
    ]), null];
}

/** Pone en cola la invitación de un solo contacto. */
function wa_contactos_encolar_uno(PDO $db, int $id, array $plantilla): bool
{
    $st = $db->prepare("UPDATE wa_contactos SET envio_estado = 'en_cola', plantilla = :pl, idioma = :i, encolado_at = NOW(), intentos = 0, error_detalle = NULL
                        WHERE id = :id AND envio_estado = 'pendiente' AND baja_at IS NULL AND simpatizante_id IS NULL" . wa_sql_sin_depurar($db, 'wa_contactos'));
    $st->execute(['pl' => $plantilla['nombre'], 'i' => $plantilla['idioma'] ?: 'es', 'id' => $id]);
    return $st->rowCount() > 0;
}

/* ======================= Envío ======================= */

/**
 * Plantillas aprobadas que se pueden enviar a contactos (solo usan su nombre o su barrio).
 * Con $conSinArchivo también las que llevan imagen o video y aún no lo tienen
 * ('falta_archivo' => true): se muestran para subírselo, pero no se envían así.
 */
function wa_contactos_plantillas(PDO $db, bool $conSinArchivo = false): array
{
    $r = [];
    foreach ($db->query("SELECT * FROM wa_plantillas WHERE estado_meta = 'APPROVED' AND compatible = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC) as $p) {
        if (wa_contactos_motivo_no_sirve($p) !== null) continue;
        $p['falta_archivo'] = !wa_plantilla_con_archivo($p);
        if (!$p['falta_archivo'] || $conSinArchivo) $r[] = $p;
    }
    return $r;
}

/** Por qué una plantilla aprobada no sirve para invitar contactos (null si sirve). */
function wa_contactos_motivo_no_sirve(array $p): ?string
{
    $campos = array_values(array_filter(array_map('trim', explode(',', (string)$p['variables']))));
    if (count($campos) !== (int)$p['num_variables']) return 'falta decir qué dato va en cada {{número}} (en la pestaña Plantillas)';
    if (array_diff($campos, WA_CONTACTO_VARIABLES)) return 'usa datos que los contactos no tienen: solo sirven el nombre y el barrio';
    return null;
}

/**
 * Plantillas que no salen en la lista para invitar, agrupadas por el motivo: en
 * revisión de Meta, pausadas, sin variables asignadas o con datos que no sirven.
 * Devuelve [motivo => [nombres]].
 */
function wa_contactos_plantillas_ocultas(PDO $db): array
{
    $r = [];
    $filas = $db->query("SELECT * FROM wa_plantillas WHERE estado_meta IN ('APPROVED', 'PENDING', 'IN_APPEAL', 'PAUSED') ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($filas as $p) {
        $motivo = wa_plantilla_motivo_no_lista($p) ?? wa_contactos_motivo_no_sirve($p);
        if ($motivo !== null) $r[$motivo][] = $p['nombre'];
    }
    return $r;
}

/** Condición SQL de los contactos que se pueden invitar, con filtros opcionales (lista, zona_tipo). */
function wa_contactos_condicion(PDO $db, array $f): array
{
    $sql = " WHERE c.envio_estado = 'pendiente' AND c.baja_at IS NULL AND c.simpatizante_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM simpatizantes s WHERE s.telefono = c.telefono)" . wa_sql_sin_depurar($db);
    $p = [];
    if (($f['lista'] ?? '') !== '') { $sql .= ' AND c.lista = :lista'; $p['lista'] = $f['lista']; }
    if (in_array($f['zona_tipo'] ?? '', ['urbana', 'rural'], true)) { $sql .= ' AND c.zona_tipo = :zt'; $p['zt'] = $f['zona_tipo']; }
    return [$sql, $p];
}

function wa_contactos_contar_disponibles(PDO $db, array $f): int
{
    [$sql, $p] = wa_contactos_condicion($db, $f);
    $st = $db->prepare('SELECT COUNT(*) FROM wa_contactos c' . $sql);
    $st->execute($p);
    return (int)$st->fetchColumn();
}

/** Pone en cola hasta $max contactos con la plantilla elegida. Devuelve cuántos. */
function wa_contactos_encolar(PDO $db, array $plantilla, array $f, int $max): int
{
    [$sql, $p] = wa_contactos_condicion($db, $f);
    $st = $db->prepare("UPDATE wa_contactos c SET c.envio_estado = 'en_cola', c.plantilla = :pl, c.idioma = :id, c.encolado_at = NOW(),
                               c.intentos = 0, c.error_detalle = NULL" . $sql . ' ORDER BY c.id LIMIT ' . max(1, min($max, 50000)));
    $st->execute($p + ['pl' => $plantilla['nombre'], 'id' => $plantilla['idioma'] ?: 'es']);
    return $st->rowCount();
}

/** Saca de la cola lo que aún no ha salido. */
function wa_contactos_cancelar(PDO $db): int
{
    return $db->exec("UPDATE wa_contactos SET envio_estado = 'pendiente', encolado_at = NULL WHERE envio_estado = 'en_cola'");
}

/** Con qué plantilla va lo que está en cola: [['plantilla', 'idioma', 'n']…], la más usada primero. */
function wa_contactos_cola_plantillas(PDO $db): array
{
    return $db->query("SELECT plantilla, idioma, COUNT(*) AS n FROM wa_contactos WHERE envio_estado = 'en_cola'
                       GROUP BY plantilla, idioma ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Cambia la plantilla de todo lo que está en cola: lo que falta por salir sale con la
 * nueva, en el mismo orden. Espera a que termine la vuelta de envío en curso, para que
 * ningún mensaje quede registrado con una plantilla distinta de la que salió.
 * Devuelve cuántas invitaciones quedaron con la nueva plantilla.
 */
function wa_contactos_cambiar_plantilla(PDO $db, array $plantilla): int
{
    $bloqueo = (int)$db->query("SELECT GET_LOCK('wa_cola', 20)")->fetchColumn() === 1;
    try {
        $db->prepare("UPDATE wa_contactos SET plantilla = :pl, idioma = :i, intentos = 0, error_detalle = NULL WHERE envio_estado = 'en_cola'")
           ->execute(['pl' => $plantilla['nombre'], 'i' => $plantilla['idioma'] ?: 'es']);
        return (int)$db->query("SELECT COUNT(*) FROM wa_contactos WHERE envio_estado = 'en_cola'")->fetchColumn();
    } finally {
        if ($bloqueo) $db->query("SELECT RELEASE_LOCK('wa_cola')");
    }
}

/** Mensajes a contactos enviados hoy (cuentan para el tope diario). */
function wa_contactos_enviados_hoy(PDO $db): int
{
    return wa_contactos_listo($db) ? (int)$db->query('SELECT COUNT(*) FROM wa_contactos WHERE enviado_at >= CURDATE()')->fetchColumn() : 0;
}

/** Barrio de un contacto para las plantillas: el reconocido, el que traía el Excel o, sin dato, Garzón. */
function wa_zona_de_contacto(?string $zona, ?string $ubicacion): string
{
    if ((string)$zona !== '') return (string)$zona;
    $u = trim((string)$ubicacion);
    return $u !== '' ? mb_convert_case(mb_strtolower($u), MB_CASE_TITLE) : 'Garzón';
}

/** Valores de las variables de la plantilla para un contacto. */
function wa_contactos_valores(PDO $db, array $c, string $variables): array
{
    $vals = [];
    foreach (array_filter(array_map('trim', explode(',', $variables))) as $campo) {
        $vals[] = match ($campo) {
            // Sin dato, la variable va en blanco (wa_limpiar_parametro): nunca uno de ejemplo
            'primer_nombre' => mb_convert_case(mb_strtolower((string)strtok((string)$c['nombre'], ' ')), MB_CASE_TITLE),
            'nombre'        => (string)$c['nombre'],
            'zona'          => wa_zona_de_contacto($c['zona_nombre'] ?? null, $c['ubicacion'] ?? null),
            default         => '',
        };
    }
    return $vals;
}

/**
 * Envía hasta $max contactos de la cola, sin pasar del tope diario
 * (WA_LIMITE_DIARIO, compartido con la cola de la red).
 */
function wa_contactos_procesar(PDO $db, int $max = 50): array
{
    $r = ['enviados' => 0, 'errores' => 0, 'reintentos' => 0, 'omitidos' => 0, 'detenido' => null];
    if (!wa_contactos_listo($db) || !wa_configurado() || $max < 1) return $r;
    if ((int)$db->query("SELECT GET_LOCK('wa_cola', 0)")->fetchColumn() !== 1) { $r['detenido'] = 'Otro envío está en curso.'; return $r; }
    try {
        $hoy = (int)$db->query('SELECT COUNT(*) FROM wa_mensajes WHERE enviado_at >= CURDATE()')->fetchColumn() + wa_contactos_enviados_hoy($db);
        $cupo = max(0, wa_ritmo($db)['tope'] - $hoy);
        if ($cupo === 0) { $r['detenido'] = 'Se alcanzó el tope diario de envíos.'; return $r; }

        $lote = $db->query(
            "SELECT c.*, z.nombre AS zona_nombre, p.variables, p.extras AS pl_extras
             FROM wa_contactos c
             LEFT JOIN zonas z ON z.id = c.zona_id
             LEFT JOIN wa_plantillas p ON p.nombre = c.plantilla AND p.idioma = c.idioma
             WHERE c.envio_estado = 'en_cola' ORDER BY c.encolado_at, c.id LIMIT " . min($max, $cupo)
        )->fetchAll(PDO::FETCH_ASSOC);
        $enRed = $db->prepare('SELECT id FROM simpatizantes WHERE telefono = :t LIMIT 1');
        $conCodigo = esquema_tiene($db, 'wa_contactos', 'error_codigo');
        foreach ($lote as $c) {
            $enRed->execute(['t' => $c['telefono']]);
            if ($simp = $enRed->fetchColumn()) {   // se unió por otro medio mientras esperaba
                $db->prepare("UPDATE wa_contactos SET envio_estado = 'pendiente', simpatizante_id = :s WHERE id = :id")->execute(['s' => $simp, 'id' => $c['id']]);
                $r['omitidos']++; continue;
            }
            if ($c['baja_at']) {
                $db->prepare("UPDATE wa_contactos SET envio_estado = 'pendiente' WHERE id = :id")->execute(['id' => $c['id']]);
                $r['omitidos']++; continue;
            }
            $res = wa_enviar_plantilla($c['telefono'], $c['plantilla'], $c['idioma'] ?: 'es', wa_contactos_valores($db, $c, (string)$c['variables']), wa_media_de_plantilla($c['pl_extras']));
            if ($res['ok']) {
                $db->prepare("UPDATE wa_contactos SET envio_estado = 'enviado', wamid = :w, enviado_at = NOW(), intentos = intentos + 1, error_detalle = NULL" . ($conCodigo ? ', error_codigo = NULL' : '') . ' WHERE id = :id')
                   ->execute(['w' => $res['wamid'], 'id' => $c['id']]);
                $r['enviados']++;
                continue;
            }
            if ($res['credenciales']) { $r['detenido'] = 'Meta rechazó el token (' . $res['detalle'] . '). Revisa WA_TOKEN.'; break; }
            $definitivo = !$res['reintentar'] || (int)$c['intentos'] + 1 >= 3;
            $db->prepare('UPDATE wa_contactos SET envio_estado = :e, intentos = intentos + 1, error_detalle = :d' . ($conCodigo ? ', error_codigo = :c' : '') . ' WHERE id = :id')
               ->execute(['e' => $definitivo ? 'error' : 'en_cola', 'd' => mb_substr('(' . $res['codigo'] . ') ' . $res['detalle'], 0, 255), 'id' => $c['id']]
                         + ($conCodigo ? ['c' => mb_substr((string)$res['codigo'], 0, 20)] : []));
            $definitivo ? $r['errores']++ : $r['reintentos']++;
            if (!$definitivo && in_array($res['codigo'], ['80007', '130429'], true)) { $r['detenido'] = 'Límite de velocidad de Meta: se reanuda en el próximo ciclo.'; break; }
            if ($res['codigo'] === '131048') { $r['detenido'] = WA_FRENO_META; break; }   // el contacto sigue en cola
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('wa_cola')");
    }
    return $r;
}

/** Estado que avisa Meta (sent, delivered, read, failed) para un mensaje enviado a un contacto. Del error se guarda su código: dice si el número no recibe WhatsApp o si fue otra cosa. */
function wa_contactos_estado_webhook(PDO $db, string $tipo, string $wamid, int $ts, ?string $error = null, ?string $codigo = null): int
{
    if (!wa_contactos_listo($db)) return 0;
    $conCodigo = esquema_tiene($db, 'wa_contactos', 'error_codigo');
    $sql = [
        'sent'      => "UPDATE wa_contactos SET enviado_at = COALESCE(enviado_at, FROM_UNIXTIME(:ts)) WHERE wamid = :w",
        'delivered' => "UPDATE wa_contactos SET entregado_at = COALESCE(entregado_at, FROM_UNIXTIME(:ts)),
                               envio_estado = IF(envio_estado = 'enviado', 'entregado', envio_estado) WHERE wamid = :w",
        'read'      => "UPDATE wa_contactos SET leido_at = COALESCE(leido_at, FROM_UNIXTIME(:ts)), entregado_at = COALESCE(entregado_at, FROM_UNIXTIME(:ts2)),
                               envio_estado = IF(envio_estado IN ('enviado', 'entregado'), 'leido', envio_estado) WHERE wamid = :w",
        'failed'    => "UPDATE wa_contactos SET envio_estado = 'error', error_detalle = :d" . ($conCodigo ? ', error_codigo = :c' : '') . ' WHERE wamid = :w',
    ][$tipo] ?? null;
    if (!$sql) return 0;
    $p = ['ts' => $ts, 'w' => $wamid];
    if ($tipo === 'read') $p['ts2'] = $ts;
    if ($tipo === 'failed') { unset($p['ts']); $p['d'] = mb_substr((string)$error, 0, 255); if ($conCodigo) $p['c'] = mb_substr((string)$codigo, 0, 20) ?: null; }
    $st = $db->prepare($sql);
    $st->execute($p);
    return $st->rowCount();
}

/** Nombre para mostrar de un contacto: el de un número que se corrigió queda en blanco (Mis bases). */
function wa_contacto_rotulo(?string $nombre): string
{
    return (string)$nombre !== '' ? (string)$nombre : 'Número corregido';
}

/** Contacto por su celular (o null). */
function wa_contacto_por_telefono(PDO $db, string $telefono): ?array
{
    if (!wa_contactos_listo($db)) return null;
    $st = $db->prepare('SELECT c.*, z.nombre AS zona_nombre FROM wa_contactos c LEFT JOIN zonas z ON z.id = c.zona_id WHERE c.telefono = :t LIMIT 1');
    $st->execute(['t' => $telefono]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Cifras para el admin. Los depurados ya no cuentan como contactos, pero lo que se les envió sí. */
function wa_contactos_resumen(PDO $db): array
{
    $vigente = wa_sql_sin_depurar($db, 'wa_contactos');
    $f = $db->query("SELECT SUM(1$vigente) AS total,
                            SUM(envio_estado = 'pendiente' AND baja_at IS NULL AND simpatizante_id IS NULL$vigente) AS por_enviar,
                            SUM(envio_estado = 'en_cola') AS en_cola,
                            SUM(enviado_at IS NOT NULL) AS enviados,
                            SUM(entregado_at IS NOT NULL) AS entregados,
                            SUM(leido_at IS NOT NULL) AS leidos,
                            SUM(respuesta = 'si') AS si, SUM(respuesta = 'no') AS no,
                            SUM(registrado_at IS NOT NULL) AS registrados,
                            SUM(baja_at IS NOT NULL) AS bajas,
                            SUM(envio_estado = 'error'$vigente) AS errores
                     FROM wa_contactos")->fetch(PDO::FETCH_ASSOC);
    return array_map('intval', $f ?: []);
}
