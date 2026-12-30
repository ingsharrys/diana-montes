<?php
/**
 * Mensajes masivos de WhatsApp ("campañas"): una plantilla aprobada enviada a
 * todos los registros o a un grupo (zonas, líder, puesto de votación, nivel de
 * compromiso, género, profesión, edad, red de un promotor…).
 *
 * Cada campaña crea una ocasión interna (clave "campana_<id>", inactiva) para
 * reutilizar la cola, los reintentos, el webhook y las métricas de WhatsApp.
 * Sus mensajes no vencen y salen después de los saludos y avisos del día,
 * respetando el tope diario (WA_LIMITE_DIARIO) y el horario del cron.
 *
 * Solo se escribe a quien dio su consentimiento y no se ha dado de baja (wa_sql_contactable).
 *
 * Un envío puede ir a los registros de la red, a los contactos subidos en
 * "Contactos por invitar" (bases de Excel) o a los dos. A los contactos no les
 * llega si se dieron de baja, dijeron No, ya están en la red (les llega como
 * registro), su invitación no se pudo entregar, aún la esperan en la cola o se
 * apartaron al depurar su base (Mis bases).
 *
 * Un envío se puede pausar, cambiar de plantilla y reanudar: quien ya lo recibió
 * no lo recibe otra vez y los que faltan salen con la nueva. Se pausa solo si su
 * plantilla se elimina o Meta la rechaza, para no gastar en errores a los que faltan.
 */

/** Prefijo de la clave de las ocasiones internas de las campañas. */
const WA_CAMPANA_PREFIJO = 'campana_';

/** A qué base puede ir un envío masivo. */
const WA_CAMPANA_BASES = ['red' => 'Registros de la red', 'contactos' => 'Contactos subidos', 'ambos' => 'Los dos'];

/** Datos que una plantilla puede usar con los contactos subidos (no tienen panel, líder, puesto ni profesión). */
const WA_CAMPANA_VARIABLES_CONTACTO = ['primer_nombre', 'nombre', 'zona', 'texto_campana'];

/** Datos de un aviso concreto (quién se unió, el nivel, la tarea): en un envío masivo no tienen valor. */
const WA_VARIABLES_DE_AVISO = ['invitado', 'nivel_promotor', 'tarea', 'fecha_tarea', 'lugar_tarea'];

/** ¿Ya existe la tabla de campañas? */
function wa_campanas_disponible(PDO $db): bool
{
    return wa_disponible($db) && esquema_tiene($db, 'wa_campanas');
}

/** ¿Los envíos masivos ya pueden llegar a los contactos subidos? (hace falta "Actualizar plataforma") */
function wa_campana_contactos_listo(PDO $db): bool
{
    return wa_contactos_listo($db) && esquema_tiene($db, 'wa_mensajes', 'contacto_id');
}

/** ¿Ya se puede pausar un envío y cambiarle la plantilla? (hace falta "Actualizar plataforma") */
function wa_campana_pausa_lista(PDO $db): bool
{
    return wa_campanas_disponible($db) && esquema_tiene($db, 'wa_campanas', 'pausada_at');
}

/** Errores que son de la plantilla y no de la persona (les fallaría a todos): código => qué le pasa. */
const WA_ERRORES_PLANTILLA = [
    '132000'  => 'los datos que lleva no son los que pide en Meta',
    '132001'  => 'Meta no la encuentra o no está aprobada',
    '132015'  => 'Meta la pausó por bloqueos o reportes',
    '132016'  => 'Meta la desactivó por bloqueos o reportes',
    'archivo' => 'le falta la imagen o el video',
];

/** Rangos de edad rápidos del formulario. */
const WA_RANGOS_EDAD = ['18-25' => '18 a 25', '26-35' => '26 a 35', '36-50' => '36 a 50', '51-65' => '51 a 65', '66-120' => 'Más de 65'];

/**
 * Normaliza los filtros que llegan del formulario: solo valores válidos.
 * Claves: base (red, contactos o ambos), zonas[], zona_tipo, lideres[], puestos[],
 * niveles[], genero, profesiones[], edad_min, edad_max, red (id del promotor),
 * verificados, promotores y, si va solo a los contactos subidos, lista e invitacion.
 * Los filtros que no aplican a la base elegida se vacían: así nunca filtran a escondidas.
 */
function wa_campana_filtros(array $in): array
{
    $ids = fn($v) => array_values(array_unique(array_filter(array_map('intval', (array)$v), fn($x) => $x > 0)));
    $f = [
        'base'        => is_string($in['base'] ?? null) && isset(WA_CAMPANA_BASES[$in['base']]) ? $in['base'] : 'red',
        'zonas'       => $ids($in['zonas'] ?? []),
        'zona_tipo'   => in_array($in['zona_tipo'] ?? '', ['urbano', 'rural'], true) ? $in['zona_tipo'] : '',
        'lideres'     => $ids($in['lideres'] ?? []),
        'puestos'     => $ids($in['puestos'] ?? []),
        'niveles'     => array_values(array_intersect(array_keys(COMPROMISOS), (array)($in['niveles'] ?? []))),
        'genero'      => in_array($in['genero'] ?? '', ['mujer', 'hombre'], true) ? $in['genero'] : '',
        'profesiones' => $ids($in['profesiones'] ?? []),
        'edad_min'    => max(0, min(120, (int)($in['edad_min'] ?? 0))),
        'edad_max'    => max(0, min(120, (int)($in['edad_max'] ?? 0))),
        'red'         => max(0, (int)($in['red'] ?? 0)),
        'verificados' => !empty($in['verificados']),
        'promotores'  => !empty($in['promotores']),
        'lista'       => mb_substr(trim((string)(is_string($in['lista'] ?? null) ? $in['lista'] : '')), 0, 80),
        'invitacion'  => in_array($in['invitacion'] ?? '', ['entregada', 'leida'], true) ? $in['invitacion'] : '',
    ];
    if ($f['edad_min'] && $f['edad_max'] && $f['edad_min'] > $f['edad_max']) [$f['edad_min'], $f['edad_max']] = [$f['edad_max'], $f['edad_min']];
    // Lista e invitación solo filtran cuando el envío va solo a los contactos subidos
    if ($f['base'] !== 'contactos') { $f['lista'] = ''; $f['invitacion'] = ''; }
    if ($f['base'] !== 'red') {
        // Los contactos no tienen líder, puesto, compromiso, género, profesión, edad ni red
        $f = array_merge($f, ['lideres' => [], 'puestos' => [], 'niveles' => [], 'genero' => '', 'profesiones' => [],
                              'edad_min' => 0, 'edad_max' => 0, 'red' => 0, 'verificados' => false, 'promotores' => false]);
    }
    return $f;
}

/** ¿Los filtros están vacíos (= toda la base elegida)? */
function wa_campana_es_todos(array $f): bool
{
    return !$f['zonas'] && !$f['zona_tipo'] && !$f['lideres'] && !$f['puestos'] && !$f['niveles'] && !$f['genero']
        && !$f['profesiones'] && !$f['edad_min'] && !$f['edad_max'] && !$f['red'] && !$f['verificados'] && !$f['promotores']
        && ($f['lista'] ?? '') === '' && ($f['invitacion'] ?? '') === '';
}

/**
 * Por qué a un contacto subido no le llega un envío masivo, en SQL ('ok' si le llega).
 * Va en orden: se apartó de las bases al depurar, ya en la red (le llega como registro),
 * baja, dijo No, su invitación falló, la espera en la cola o el celular no sirve.
 */
function wa_sql_contacto_motivo(PDO $db, string $c = 'c'): string
{
    $depurado = esquema_tiene($db, 'wa_contactos', 'depurado_at') ? "WHEN $c.depurado_at IS NOT NULL THEN 'depurado' " : '';
    return "CASE {$depurado}WHEN $c.simpatizante_id IS NOT NULL OR EXISTS (SELECT 1 FROM simpatizantes sx WHERE sx.telefono = $c.telefono) THEN 'red'
                 WHEN $c.baja_at IS NOT NULL THEN 'baja'
                 WHEN $c.respuesta = 'no' THEN 'no'
                 WHEN $c.envio_estado = 'error' THEN 'error'
                 WHEN $c.envio_estado = 'en_cola' THEN 'cola'
                 WHEN $c.telefono NOT REGEXP '^3[0-9]{9}$' THEN 'celular'
                 ELSE 'ok' END";
}

/** Condición SQL (sobre wa_contactos c) de los filtros que aplican a los contactos: barrios, zona, lista e invitación. */
function wa_campana_condicion_contactos(array $f): array
{
    $sql = ''; $p = [];
    if ($f['zonas']) {
        $marcas = [];
        foreach (array_values($f['zonas']) as $i => $z) { $marcas[] = ":cz$i"; $p["cz$i"] = $z; }
        $sql .= ' AND c.zona_id IN (' . implode(',', $marcas) . ')';
    }
    if ($f['zona_tipo'] !== '') {
        // La zona del Excel manda; si no la trae, la del barrio reconocido
        $sql .= ' AND (c.zona_tipo = :czt OR (c.zona_tipo IS NULL AND c.zona_id IN (SELECT id FROM zonas WHERE tipo = :cztb)))';
        $p['czt'] = $f['zona_tipo'] === 'urbano' ? 'urbana' : 'rural';
        $p['cztb'] = $f['zona_tipo'];
    }
    if ($f['lista'] !== '') { $sql .= ' AND c.lista = :clista'; $p['clista'] = $f['lista']; }
    if ($f['invitacion'] === 'leida') $sql .= ' AND c.leido_at IS NOT NULL';
    elseif ($f['invitacion'] === 'entregada') $sql .= ' AND c.entregado_at IS NOT NULL';
    return [$sql, $p];
}

/** Por qué una plantilla no sirve para los contactos subidos (null si sirve). */
function wa_campana_motivo_no_contactos(array $p): ?string
{
    $otros = array_diff(array_filter(array_map('trim', explode(',', (string)$p['variables']))), WA_CAMPANA_VARIABLES_CONTACTO);
    if (!$otros) return null;
    $nombres = array_map(fn($c) => mb_strtolower(preg_replace('/\s*\(.*$/u', '', WA_VARIABLES[$c] ?? $c)), array_values($otros));
    return 'usa datos que los contactos subidos no tienen (' . implode(', ', $nombres) . ')';
}

/** Cuántos contactos subidos hay para envíos masivos y en qué listas: ['total', 'listas' => [[lista, n]…]]. */
function wa_campana_bases_contactos(PDO $db): array
{
    if (!wa_campana_contactos_listo($db)) return ['total' => 0, 'listas' => []];
    $filas = $db->query("SELECT c.lista, COUNT(*) AS n FROM wa_contactos c WHERE (" . wa_sql_contacto_motivo($db) . ") = 'ok'
                         GROUP BY c.lista ORDER BY n DESC, c.lista")->fetchAll(PDO::FETCH_ASSOC);
    return ['total' => array_sum(array_column($filas, 'n')), 'listas' => array_map(fn($x) => [(string)$x['lista'], (int)$x['n']], $filas)];
}

/**
 * Condición SQL (sobre simpatizantes s) de los filtros, sin la de contactable.
 * Devuelve [sql que empieza por " AND …" o '', parámetros].
 */
function wa_campana_condicion(PDO $db, array $f): array
{
    $sql = ''; $p = []; $n = 0;
    $lista = function (string $col, array $valores) use (&$sql, &$p, &$n) {
        if (!$valores) return;
        $marcas = [];
        foreach ($valores as $v) { $k = 'f' . (++$n); $marcas[] = ":$k"; $p[$k] = $v; }
        $sql .= " AND $col IN (" . implode(',', $marcas) . ')';
    };
    $lista('s.zona_id', $f['zonas']);
    if ($f['zona_tipo'] !== '') { $sql .= ' AND s.zona_id IN (SELECT id FROM zonas WHERE tipo = :ztipo)'; $p['ztipo'] = $f['zona_tipo']; }
    $lista('s.lider_id', $f['lideres']);
    $lista('s.puesto_id', $f['puestos']);
    $lista('s.nivel', $f['niveles']);
    if ($f['genero'] !== '') { $sql .= ' AND s.genero = :gen'; $p['gen'] = $f['genero']; }
    $lista('s.profesion_id', $f['profesiones']);
    if ($f['edad_min']) { $sql .= ' AND s.fecha_nacimiento <= DATE_SUB(CURDATE(), INTERVAL :emin YEAR)'; $p['emin'] = $f['edad_min']; }
    if ($f['edad_max']) { $sql .= ' AND s.fecha_nacimiento > DATE_SUB(CURDATE(), INTERVAL :emax YEAR)'; $p['emax'] = $f['edad_max'] + 1; }
    if ($f['red'] && esquema_tiene($db, 'simpatizantes', 'referido_por')) {
        // El promotor y toda su red (invitados, invitados de sus invitados…)
        $sql .= ' AND s.id IN (WITH RECURSIVE red_c (id, prof) AS (
                     SELECT id, 0 FROM simpatizantes WHERE id = :red
                     UNION ALL SELECT x.id, red_c.prof + 1 FROM simpatizantes x JOIN red_c ON x.referido_por = red_c.id WHERE red_c.prof < 30
                   ) SELECT id FROM red_c)';
        $p['red'] = $f['red'];
    }
    if ($f['verificados'] && esquema_tiene($db, 'simpatizantes', 'verificado_at')) $sql .= ' AND s.verificado_at IS NOT NULL';
    if ($f['promotores'] && esquema_tiene($db, 'simpatizantes', 'referido_por')) $sql .= ' AND EXISTS (SELECT 1 FROM simpatizantes i WHERE i.referido_por = s.id)';
    return [$sql, $p];
}

/**
 * Cuántos coinciden con los filtros y cuántos recibirían el mensaje, en la red y en los contactos subidos.
 * Devuelve ['recibiran' (total), 'recibiran_red', 'recibiran_contactos',
 *           registros: 'coinciden', 'sin_consentimiento', 'bajas', 'sin_celular',
 *           contactos: 'c_coinciden', 'c_en_red', 'c_bajas', 'c_no', 'c_error', 'c_en_cola', 'c_sin_celular',
 *           'por_zona' => [[zona, n]…] (las 6 con más personas), 'aviso' (o null)].
 */
function wa_campana_contar(PDO $db, array $f): array
{
    $r = ['recibiran' => 0, 'recibiran_red' => 0, 'recibiran_contactos' => 0,
          'coinciden' => 0, 'sin_consentimiento' => 0, 'bajas' => 0, 'sin_celular' => 0,
          'c_coinciden' => 0, 'c_en_red' => 0, 'c_bajas' => 0, 'c_no' => 0, 'c_error' => 0, 'c_en_cola' => 0, 'c_sin_celular' => 0,
          'por_zona' => [], 'aviso' => null];
    // Por zona del catálogo (hay barrios y veredas con el mismo nombre) o, si no se reconoció, por el texto del Excel
    $zonas = [];
    $sumarZona = function (?int $id, string $nombre, int $n) use (&$zonas) {
        $k = $id ? "z$id" : 't' . wa_contactos_normal($nombre);
        $zonas[$k] = [$zonas[$k][0] ?? $nombre, ($zonas[$k][1] ?? 0) + $n];
    };
    $deZona = "z.id AS zona_id, IF((SELECT COUNT(*) FROM zonas z2 WHERE z2.nombre = z.nombre) > 1, CONCAT(z.nombre, IF(z.tipo = 'rural', ' (rural)', ' (urbano)')), z.nombre) AS zona";

    if ($f['base'] !== 'contactos') {
        [$w, $p] = wa_campana_condicion($db, $f);
        $st = $db->prepare(
            "SELECT COUNT(*) AS coinciden,
                    COALESCE(SUM(" . wa_sql_contactable() . "), 0) AS recibiran_red,
                    COALESCE(SUM(s.consentimiento_datos <> 1 OR s.consentimiento_datos IS NULL), 0) AS sin_consentimiento,
                    COALESCE(SUM(s.consentimiento_datos = 1 AND s.wa_baja_at IS NOT NULL), 0) AS bajas,
                    COALESCE(SUM(s.consentimiento_datos = 1 AND s.wa_baja_at IS NULL AND (s.telefono IS NULL OR s.telefono NOT REGEXP '^3[0-9]{9}$')), 0) AS sin_celular
             FROM simpatizantes s WHERE 1=1$w"
        );
        $st->execute($p);
        $r = array_merge($r, array_map('intval', $st->fetch(PDO::FETCH_ASSOC) ?: []));
        $st = $db->prepare(
            "SELECT $deZona, COUNT(*) AS n
             FROM simpatizantes s LEFT JOIN zonas z ON z.id = s.zona_id
             WHERE " . wa_sql_contactable() . "$w GROUP BY z.id, z.nombre, z.tipo"
        );
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) $sumarZona((int)$x['zona_id'], $x['zona'] ?? 'Sin barrio o vereda', (int)$x['n']);
    }

    if ($f['base'] !== 'red') {
        if (!wa_campana_contactos_listo($db)) {
            $r['aviso'] = 'Para enviar a los contactos subidos, primero pulsa «Actualizar plataforma» en la Vista rápida.';
        } else {
            [$w, $p] = wa_campana_condicion_contactos($f);
            $st = $db->prepare(
                "SELECT COALESCE(SUM(motivo <> 'depurado'), 0) AS c_coinciden, COALESCE(SUM(motivo = 'ok'), 0) AS recibiran_contactos,
                        COALESCE(SUM(motivo = 'red'), 0) AS c_en_red, COALESCE(SUM(motivo = 'baja'), 0) AS c_bajas,
                        COALESCE(SUM(motivo = 'no'), 0) AS c_no, COALESCE(SUM(motivo = 'error'), 0) AS c_error,
                        COALESCE(SUM(motivo = 'cola'), 0) AS c_en_cola, COALESCE(SUM(motivo = 'celular'), 0) AS c_sin_celular
                 FROM (SELECT " . wa_sql_contacto_motivo($db) . " AS motivo FROM wa_contactos c WHERE 1=1$w) t"
            );
            $st->execute($p);
            $r = array_merge($r, array_map('intval', $st->fetch(PDO::FETCH_ASSOC) ?: []));
            $st = $db->prepare(
                "SELECT $deZona, IF(z.id IS NULL, c.ubicacion, NULL) AS texto, COUNT(*) AS n
                 FROM wa_contactos c LEFT JOIN zonas z ON z.id = c.zona_id
                 WHERE (" . wa_sql_contacto_motivo($db) . ") = 'ok'$w GROUP BY z.id, z.nombre, z.tipo, texto"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
                // Sin barrio reconocido, el que traía el Excel (en mayúsculas en la mayoría de bases)
                $texto = trim((string)$x['texto']);
                $sumarZona((int)$x['zona_id'], $x['zona'] ?? ($texto !== '' ? mb_convert_case(mb_strtolower($texto), MB_CASE_TITLE) : 'Sin barrio o vereda'), (int)$x['n']);
            }
        }
    }

    $r['recibiran'] = $r['recibiran_red'] + $r['recibiran_contactos'];
    usort($zonas, fn($a, $b) => $b[1] <=> $a[1] ?: strcmp($a[0], $b[0]));
    $r['por_zona'] = array_slice(array_values($zonas), 0, 6);
    return $r;
}

/** Los filtros en palabras ("Zonas: Centro, Las Mercedes · Líder: Ana · 18 a 30 años"). */
function wa_campana_resumen(PDO $db, array $f): string
{
    $base = $f['base'] ?? 'red';
    if (wa_campana_es_todos($f)) {
        return ['red' => 'Todos los registros', 'contactos' => 'Todos los contactos subidos', 'ambos' => 'Todos los registros y contactos subidos'][$base];
    }
    $nombres = function (string $tabla, array $ids) use ($db): string {
        if (!$ids) return '';
        $st = $db->prepare("SELECT nombre FROM $tabla WHERE id IN (" . implode(',', array_map('intval', $ids)) . ') ORDER BY nombre');
        $st->execute();
        $n = $st->fetchAll(PDO::FETCH_COLUMN);
        return count($n) > 4 ? implode(', ', array_slice($n, 0, 4)) . ' y ' . (count($n) - 4) . ' más' : implode(', ', $n);
    };
    $partes = [];
    if ($base === 'contactos') $partes[] = 'Contactos subidos';
    if ($base === 'ambos')     $partes[] = 'Registros y contactos subidos';
    if ($f['zonas'])       $partes[] = 'Zonas: ' . $nombres('zonas', $f['zonas']);
    if ($f['zona_tipo'])   $partes[] = $f['zona_tipo'] === 'urbano' ? 'Casco urbano' : 'Zona rural';
    if ($f['lideres'])     $partes[] = 'Líder: ' . $nombres('usuarios', $f['lideres']);
    if ($f['puestos'])     $partes[] = 'Puesto: ' . $nombres('puestos_votacion', $f['puestos']);
    if ($f['niveles'])     $partes[] = 'Compromiso: ' . implode(', ', array_map(fn($k) => COMPROMISOS[$k], $f['niveles']));
    if ($f['genero'])      $partes[] = $f['genero'] === 'mujer' ? 'Mujeres' : 'Hombres';
    if ($f['profesiones']) $partes[] = 'Profesión: ' . $nombres('profesiones', $f['profesiones']);
    if ($f['edad_min'] || $f['edad_max']) $partes[] = 'Edad: ' . ($f['edad_min'] ?: '…') . ' a ' . ($f['edad_max'] ?: '…') . ' años';
    if ($f['red']) {
        $st = $db->prepare('SELECT nombre FROM simpatizantes WHERE id = :id');
        $st->execute(['id' => $f['red']]);
        $partes[] = 'Red de ' . (promotor_nombre_corto((string)$st->fetchColumn()) ?: 'un promotor');
    }
    if ($f['verificados']) $partes[] = 'Solo verificados';
    if ($f['promotores'])  $partes[] = 'Solo promotores';
    if (($f['lista'] ?? '') !== '') $partes[] = 'Base: ' . $f['lista'];
    if (($f['invitacion'] ?? '') !== '') $partes[] = $f['invitacion'] === 'leida' ? 'Leyeron la invitación' : 'Les llegó la invitación';
    return mb_substr(implode(' · ', $partes), 0, 255);
}

/**
 * Pone en cola los mensajes de una campaña (al crearla o al llegar su hora).
 * Devuelve cuántos quedaron en cola.
 */
function wa_campana_lanzar(PDO $db, int $id): int
{
    $st = $db->prepare("SELECT * FROM wa_campanas WHERE id = :id AND estado = 'programada'");
    $st->execute(['id' => $id]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return 0;

    // Ocasión interna (inactiva: solo la usa esta campaña). La plantilla se lee al final: si la acaban de cambiar, va la nueva
    $clave = WA_CAMPANA_PREFIJO . $c['id'];
    $db->prepare("INSERT INTO wa_ocasiones (clave, nombre, tipo, activa) VALUES (:c, :n, 'evento', 0) ON DUPLICATE KEY UPDATE nombre = VALUES(nombre)")
       ->execute(['c' => $clave, 'n' => mb_substr('Envío: ' . $c['nombre'], 0, 80)]);
    $db->prepare('UPDATE wa_ocasiones SET plantilla_id = (SELECT plantilla_id FROM wa_campanas WHERE id = :id) WHERE clave = :c')
       ->execute(['id' => $c['id'], 'c' => $clave]);
    $st = $db->prepare('SELECT id FROM wa_ocasiones WHERE clave = :c');
    $st->execute(['c' => $clave]);
    $ocasionId = (int)$st->fetchColumn();

    $f = wa_campana_filtros(json_decode((string)$c['filtros'], true) ?: []);
    $n = 0;
    if ($f['base'] !== 'contactos') {
        [$w, $p] = wa_campana_condicion($db, $f);
        $ins = $db->prepare(
            "INSERT IGNORE INTO wa_mensajes (simpatizante_id, ocasion_id, clave)
             SELECT s.id, :o, :clave FROM simpatizantes s WHERE " . wa_sql_contactable() . $w
        );
        $ins->execute($p + ['o' => $ocasionId, 'clave' => 'campana:' . $c['id']]);
        $n += $ins->rowCount();
    }
    // Contactos subidos: los que ya están en la red no se repiten (les llega como registro si la base los incluye)
    if ($f['base'] !== 'red' && wa_campana_contactos_listo($db)) {
        [$w, $p] = wa_campana_condicion_contactos($f);
        $ins = $db->prepare(
            "INSERT IGNORE INTO wa_mensajes (simpatizante_id, contacto_id, ocasion_id, clave)
             SELECT NULL, c.id, :o, :clave FROM wa_contactos c WHERE (" . wa_sql_contacto_motivo($db) . ") = 'ok'" . $w
        );
        $ins->execute($p + ['o' => $ocasionId, 'clave' => 'campana:' . $c['id']]);
        $n += $ins->rowCount();
    }
    $db->prepare("UPDATE wa_campanas SET estado = 'enviando', ocasion_id = :o, encolados = :n, lanzada_at = NOW() WHERE id = :id")
       ->execute(['o' => $ocasionId, 'n' => $n, 'id' => $c['id']]);
    return $n;
}

/** Fecha y hora de ahora en la campaña: la de un envío programado se escribe en esta hora, aunque el reloj del servidor tenga otra. */
function wa_campana_ahora(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota'))))->format('Y-m-d H:i:s');
}

/** Lanza las campañas programadas cuya hora ya llegó y no están en pausa (lo llama el cron). Devuelve [nombre => encolados]. */
function wa_lanzar_programadas(PDO $db): array
{
    if (!wa_campanas_disponible($db)) return [];
    $r = [];
    $st = $db->prepare("SELECT id, nombre FROM wa_campanas WHERE estado = 'programada' AND (programada_para IS NULL OR programada_para <= :ahora)"
                       . (wa_campana_pausa_lista($db) ? ' AND pausada_at IS NULL' : ''));
    $st->execute(['ahora' => wa_campana_ahora()]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) $r[$c['nombre']] = wa_campana_lanzar($db, (int)$c['id']);
    return $r;
}

/** Cancela una campaña: lo que no ha salido ya no sale. Devuelve cuántos mensajes se frenaron. */
function wa_campana_cancelar(PDO $db, int $id): int
{
    $st = $db->prepare("SELECT ocasion_id FROM wa_campanas WHERE id = :id AND estado <> 'cancelada'");
    $st->execute(['id' => $id]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return 0;
    $n = 0;
    if ($c['ocasion_id']) {
        $up = $db->prepare("UPDATE wa_mensajes SET estado = 'omitido', error_detalle = 'Envío cancelado' WHERE ocasion_id = :o AND estado = 'pendiente'");
        $up->execute(['o' => $c['ocasion_id']]);
        $n = $up->rowCount();
    }
    $db->prepare("UPDATE wa_campanas SET estado = 'cancelada', cancelada_at = NOW() WHERE id = :id")->execute(['id' => $id]);
    return $n;
}

/* ======================= Pausar, cambiar la plantilla y seguir ======================= */

/**
 * Ocasiones internas de los envíos en pausa, listas para un IN (…) de SQL ('0' si no hay).
 * Sus mensajes se quedan en la cola, sin salir, hasta que se reanude el envío.
 */
function wa_campanas_en_pausa(PDO $db): string
{
    if (!wa_campana_pausa_lista($db)) return '0';
    $ids = $db->query('SELECT ocasion_id FROM wa_campanas WHERE pausada_at IS NOT NULL AND ocasion_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
    return $ids ? implode(',', array_map('intval', $ids)) : '0';
}

/**
 * Un envío que todavía no termina: programado, o con personas por recibirlo. Trae su plantilla,
 * los 'enviados' y cuántas personas 'faltan'. Devuelve null si ya terminó, se canceló o no existe.
 */
function wa_campana_activa(PDO $db, int $id): ?array
{
    $st = $db->prepare("SELECT c.*, p.nombre AS plantilla,
                               (SELECT COUNT(*) FROM wa_mensajes m WHERE m.ocasion_id = c.ocasion_id AND m.estado = 'pendiente') AS pendientes,
                               (SELECT COUNT(*) FROM wa_mensajes m WHERE m.ocasion_id = c.ocasion_id AND m.enviado_at IS NOT NULL) AS enviados
                        FROM wa_campanas c LEFT JOIN wa_plantillas p ON p.id = c.plantilla_id
                        WHERE c.id = :id AND c.estado <> 'cancelada'");
    $st->execute(['id' => $id]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return null;
    $c['faltan'] = $c['estado'] === 'programada' ? (int)$c['audiencia'] : (int)$c['pendientes'];
    return $c['estado'] === 'programada' || $c['faltan'] > 0 ? $c : null;
}

/**
 * Pausa un envío: los que faltan se quedan en la cola y, si estaba programado, no sale a su hora.
 * Tiene efecto de una vez, también en la vuelta que esté corriendo (wa_campana_sigue).
 * $motivo dice por qué, cuando se pausa solo. Devuelve false si falta "Actualizar plataforma".
 */
function wa_campana_pausar(PDO $db, int $id, ?string $motivo = null): bool
{
    if (!wa_campana_pausa_lista($db)) return false;
    $db->prepare("UPDATE wa_campanas SET pausada_at = COALESCE(pausada_at, NOW()), pausa_motivo = COALESCE(:m, pausa_motivo) WHERE id = :id AND estado <> 'cancelada'")
       ->execute(['m' => $motivo === null ? null : mb_substr($motivo, 0, 255), 'id' => $id]);
    return true;
}

/**
 * Reanuda un envío en pausa: los que faltan salen al ritmo de siempre, con la plantilla que tenga ahora.
 * Devuelve false (y sigue en pausa) si esa plantilla ya no se puede enviar: primero hay que elegir otra.
 */
function wa_campana_reanudar(PDO $db, int $id): bool
{
    $st = $db->prepare('SELECT plantilla_id FROM wa_campanas WHERE id = :id');
    $st->execute(['id' => $id]);
    if (!in_array((int)$st->fetchColumn(), array_map('intval', array_column(wa_plantillas_para_envio($db), 'id')), true)) return false;
    $db->prepare('UPDATE wa_campanas SET pausada_at = NULL, pausa_motivo = NULL WHERE id = :id')->execute(['id' => $id]);
    return true;
}

/**
 * Cambia la plantilla (y el texto libre) de un envío: quien ya lo recibió se queda con el que le llegó y
 * los que faltan lo reciben con la nueva. $seguir = false lo deja en pausa.
 *
 * Mientras se cambia, el envío queda en pausa y se espera a que termine la vuelta que esté corriendo: así
 * ningún mensaje queda guardado con una plantilla o un texto distinto del que salió.
 * Devuelve false si el envío terminó o se canceló antes de alcanzar a cambiarlo.
 */
function wa_campana_cambiar_plantilla(PDO $db, int $id, array $plantilla, ?string $texto, bool $seguir): bool
{
    if (!wa_campana_pausar($db, $id)) return false;
    $bloqueo = (int)$db->query("SELECT GET_LOCK('wa_cola', 20)")->fetchColumn() === 1;
    try {
        $c = wa_campana_activa($db, $id);
        if (!$c) {
            $db->prepare('UPDATE wa_campanas SET pausada_at = NULL WHERE id = :id')->execute(['id' => $id]);
            return false;
        }
        // Lo que ya salió con la plantilla de antes: cuál era, con qué texto y hasta cuándo
        $etapas = wa_campana_etapas($c['cambios']);
        $st = $db->prepare('SELECT COUNT(*) AS intentos, COALESCE(SUM(enviado_at IS NOT NULL), 0) AS enviados, MAX(plantilla) AS plantilla, NOW() AS ahora
                            FROM wa_mensajes WHERE ocasion_id = :o AND COALESCE(enviado_at, error_at) > :d');
        $st->execute(['o' => (int)$c['ocasion_id'], 'd' => $etapas ? end($etapas)['hasta'] : '1970-01-01 00:00:00']);
        $antes = $st->fetch(PDO::FETCH_ASSOC);
        if ((int)$antes['intentos']) {
            $etapas[] = ['plantilla' => (string)($antes['plantilla'] ?? $c['plantilla']), 'texto' => $c['texto'], 'hasta' => $antes['ahora'], 'enviados' => (int)$antes['enviados']];
        }

        $db->beginTransaction();
        try {
            $db->prepare('UPDATE wa_campanas SET plantilla_id = :p, texto = :t, cambios = :c, pausa_motivo = NULL WHERE id = :id')
               ->execute(['p' => (int)$plantilla['id'], 't' => $texto, 'c' => $etapas ? json_encode($etapas, JSON_UNESCAPED_UNICODE) : null, 'id' => $id]);
            $db->prepare('UPDATE wa_ocasiones SET plantilla_id = :p WHERE clave = :c')->execute(['p' => (int)$plantilla['id'], 'c' => WA_CAMPANA_PREFIJO . $id]);
            // Los que esperaban un reintento empiezan de cero con la nueva
            $db->prepare("UPDATE wa_mensajes SET plantilla = NULL, intentos = 0, error_codigo = NULL, error_detalle = NULL
                          WHERE ocasion_id = :o AND estado = 'pendiente' AND intentos > 0")->execute(['o' => (int)$c['ocasion_id']]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();   // el envío queda en pausa con la plantilla que tenía
            throw $e;
        }
        // El segundo del cambio es todavía de la plantilla anterior: lo próximo sale en el siguiente
        if ((int)$antes['intentos']) $db->query('SELECT SLEEP(1)')->fetchColumn();
        if ($seguir) $db->prepare('UPDATE wa_campanas SET pausada_at = NULL WHERE id = :id')->execute(['id' => $id]);
        return true;
    } finally {
        if ($bloqueo) $db->query("SELECT RELEASE_LOCK('wa_cola')");
    }
}

/**
 * ¿Un mensaje de la vuelta que está corriendo todavía puede salir como se cargó? No, si entre tanto pausaron o
 * cancelaron el envío, le cambiaron la plantilla o la persona se dio de baja: se queda para la próxima vuelta.
 */
function wa_campana_sigue(PDO $db, int $id, array $m): bool
{
    $st = $db->prepare("SELECT 1 FROM wa_mensajes m JOIN wa_ocasiones o ON o.id = m.ocasion_id JOIN wa_campanas c ON c.id = :c
                        WHERE m.id = :m AND m.estado = 'pendiente' AND c.estado = 'enviando' AND o.plantilla_id <=> :p"
                       . (wa_campana_pausa_lista($db) ? ' AND c.pausada_at IS NULL' : ''));
    $st->execute(['c' => $id, 'm' => $m['id'], 'p' => $m['plantilla_id']]);
    return (bool)$st->fetchColumn();
}

/** Plantillas que tuvo un envío antes de la actual, en orden: [['plantilla', 'texto', 'hasta', 'enviados']…]. */
function wa_campana_etapas(?string $cambios): array
{
    $e = json_decode((string)$cambios, true);
    return is_array($e) ? array_values(array_filter($e, fn($x) => is_array($x) && !empty($x['hasta']))) : [];
}

/** ¿Ya se puede escribir a mano la cifra de «Enviados» de un envío? (hace falta "Actualizar plataforma") */
function wa_campana_enviados_listo(PDO $db): bool
{
    return wa_campanas_disponible($db) && esquema_tiene($db, 'wa_campanas', 'enviados_manual');
}

/** Un envío con los enviados que cuenta la plataforma ('sistema') y la cifra escrita a mano, si tiene. null si no existe. */
function wa_campana_enviados(PDO $db, int $id): ?array
{
    $st = $db->prepare('SELECT c.id, c.nombre, c.enviados_manual,
                               (SELECT COUNT(*) FROM wa_mensajes m WHERE m.ocasion_id = c.ocasion_id AND m.enviado_at IS NOT NULL) AS sistema
                        FROM wa_campanas c WHERE c.id = :id');
    $st->execute(['id' => $id]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return null;
    $c['sistema'] = (int)$c['sistema'];
    $c['enviados_manual'] = $c['enviados_manual'] === null ? null : (int)$c['enviados_manual'];
    return $c;
}

/**
 * Escribe a mano la cifra de «Enviados» de un envío; con null vuelve a la que cuenta la plataforma.
 * Solo cambia lo que muestra esa columna: la cola, el avance y los porcentajes siguen con lo que salió de verdad.
 */
function wa_campana_enviados_poner(PDO $db, int $id, ?int $n): void
{
    $db->prepare('UPDATE wa_campanas SET enviados_manual = :n WHERE id = :id')->execute(['n' => $n, 'id' => $id]);
}

/** Una cantidad escrita por una persona: "4738", "4.738", "4,738" o "4 738". null si no es un número entero de hasta 9 cifras. */
function wa_cantidad(string $texto): ?int
{
    $texto = trim((string)preg_replace('/\s+/u', ' ', $texto));
    if (!preg_match('/^(?:\d{1,9}|\d{1,3}(?:[., ]\d{3}){1,2})$/D', $texto)) return null;
    return (int)preg_replace('/\D/', '', $texto);
}

/** Texto libre de un envío (variable texto_campana): el de ahora o, si el mensaje ya salió, el que llevaba en ese momento. */
function wa_campana_texto(PDO $db, int $id, ?string $salio = null): string
{
    $st = $db->prepare('SELECT texto, ' . (wa_campana_pausa_lista($db) ? 'cambios' : 'NULL AS cambios') . ' FROM wa_campanas WHERE id = :id');
    $st->execute(['id' => $id]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return '';
    if ($salio !== null) {
        foreach (wa_campana_etapas($c['cambios']) as $e) if ($salio <= $e['hasta']) return (string)($e['texto'] ?? '');
    }
    return (string)$c['texto'];
}

/** Plantillas que sirven para un envío masivo: aprobadas, compatibles y con sus variables asignadas. */
function wa_plantillas_para_envio(PDO $db): array
{
    $todas = $db->query("SELECT * FROM wa_plantillas WHERE estado_meta = 'APPROVED' AND compatible = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
    return array_values(array_filter($todas, function ($p) {
        $campos = array_filter(explode(',', (string)$p['variables']));
        if (count($campos) !== (int)$p['num_variables'] || !wa_plantilla_con_archivo($p)) return false;   // con imagen o video, hace falta el archivo
        return !array_intersect($campos, WA_VARIABLES_DE_AVISO);
    }));
}

/** Por qué una plantilla todavía no se le puede enviar a nadie (null si ya se puede): Meta, su contenido o sus variables. */
function wa_plantilla_motivo_no_lista(array $p): ?string
{
    return match (true) {
        $p['estado_meta'] === 'PAUSED'   => 'Meta la pausó (por bloqueos o reportes)',
        $p['estado_meta'] !== 'APPROVED' => 'Meta aún la está revisando: en un rato pulsa «Traer plantillas de Meta» en la pestaña Plantillas',
        !$p['compatible']                => 'tiene algo que la plataforma no puede enviar (documento, ubicación, botones con datos o variables con nombre)',
        count(array_filter(explode(',', (string)$p['variables']))) !== (int)$p['num_variables']
                                         => 'falta decir qué dato va en cada {{número}} (en la pestaña Plantillas)',
        default                          => null,
    };
}

/** Plantillas que no salen en la lista de un envío masivo, agrupadas por el motivo: [motivo => [nombres]]. */
function wa_campana_plantillas_ocultas(PDO $db): array
{
    $r = [];
    $filas = $db->query("SELECT * FROM wa_plantillas WHERE estado_meta IN ('APPROVED', 'PENDING', 'IN_APPEAL', 'PAUSED')
                         AND COALESCE(categoria, '') <> 'AUTHENTICATION' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($filas as $p) {
        $motivo = wa_plantilla_motivo_no_lista($p)
            ?? (!wa_plantilla_con_archivo($p) ? 'le falta la imagen o el video: súbelo en la pestaña Plantillas' : null)
            ?? (array_intersect(explode(',', (string)$p['variables']), WA_VARIABLES_DE_AVISO) ? 'usa datos de un aviso concreto (quién se unió, el nivel o la tarea)' : null);
        if ($motivo !== null) $r[$motivo][] = $p['nombre'];
    }
    return $r;
}
