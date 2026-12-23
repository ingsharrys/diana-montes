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
 * registro), su invitación no se pudo entregar o aún la esperan en la cola.
 */

/** Prefijo de la clave de las ocasiones internas de las campañas. */
const WA_CAMPANA_PREFIJO = 'campana_';

/** A qué base puede ir un envío masivo. */
const WA_CAMPANA_BASES = ['red' => 'Registros de la red', 'contactos' => 'Contactos subidos', 'ambos' => 'Los dos'];

/** Datos que una plantilla puede usar con los contactos subidos (no tienen panel, líder, puesto ni profesión). */
const WA_CAMPANA_VARIABLES_CONTACTO = ['primer_nombre', 'nombre', 'zona', 'texto_campana'];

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
 * Va en orden: ya en la red (le llega como registro), baja, dijo No, su invitación
 * falló, la espera en la cola o el celular no sirve.
 */
function wa_sql_contacto_motivo(string $c = 'c'): string
{
    return "CASE WHEN $c.simpatizante_id IS NOT NULL OR EXISTS (SELECT 1 FROM simpatizantes sx WHERE sx.telefono = $c.telefono) THEN 'red'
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
    $filas = $db->query("SELECT c.lista, COUNT(*) AS n FROM wa_contactos c WHERE (" . wa_sql_contacto_motivo() . ") = 'ok'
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
                "SELECT COUNT(*) AS c_coinciden, COALESCE(SUM(motivo = 'ok'), 0) AS recibiran_contactos,
                        COALESCE(SUM(motivo = 'red'), 0) AS c_en_red, COALESCE(SUM(motivo = 'baja'), 0) AS c_bajas,
                        COALESCE(SUM(motivo = 'no'), 0) AS c_no, COALESCE(SUM(motivo = 'error'), 0) AS c_error,
                        COALESCE(SUM(motivo = 'cola'), 0) AS c_en_cola, COALESCE(SUM(motivo = 'celular'), 0) AS c_sin_celular
                 FROM (SELECT " . wa_sql_contacto_motivo() . " AS motivo FROM wa_contactos c WHERE 1=1$w) t"
            );
            $st->execute($p);
            $r = array_merge($r, array_map('intval', $st->fetch(PDO::FETCH_ASSOC) ?: []));
            $st = $db->prepare(
                "SELECT $deZona, IF(z.id IS NULL, c.ubicacion, NULL) AS texto, COUNT(*) AS n
                 FROM wa_contactos c LEFT JOIN zonas z ON z.id = c.zona_id
                 WHERE (" . wa_sql_contacto_motivo() . ") = 'ok'$w GROUP BY z.id, z.nombre, z.tipo, texto"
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
    if (($f['lista'] ?? '') !== '') $partes[] = 'Lista: ' . $f['lista'];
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

    // Ocasión interna (inactiva: solo la usa esta campaña) con la plantilla elegida
    $clave = WA_CAMPANA_PREFIJO . $c['id'];
    $db->prepare("INSERT INTO wa_ocasiones (clave, nombre, tipo, plantilla_id, activa) VALUES (:c, :n, 'evento', :p, 0)
                  ON DUPLICATE KEY UPDATE plantilla_id = VALUES(plantilla_id), nombre = VALUES(nombre)")
       ->execute(['c' => $clave, 'n' => mb_substr('Envío: ' . $c['nombre'], 0, 80), 'p' => $c['plantilla_id']]);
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
             SELECT NULL, c.id, :o, :clave FROM wa_contactos c WHERE (" . wa_sql_contacto_motivo() . ") = 'ok'" . $w
        );
        $ins->execute($p + ['o' => $ocasionId, 'clave' => 'campana:' . $c['id']]);
        $n += $ins->rowCount();
    }
    $db->prepare("UPDATE wa_campanas SET estado = 'enviando', ocasion_id = :o, encolados = :n, lanzada_at = NOW() WHERE id = :id")
       ->execute(['o' => $ocasionId, 'n' => $n, 'id' => $c['id']]);
    return $n;
}

/** Lanza las campañas programadas cuya hora ya llegó (lo llama el cron). Devuelve [nombre => encolados]. */
function wa_lanzar_programadas(PDO $db): array
{
    if (!wa_campanas_disponible($db)) return [];
    $r = [];
    $lista = $db->query("SELECT id, nombre FROM wa_campanas WHERE estado = 'programada' AND (programada_para IS NULL OR programada_para <= NOW())")
                ->fetchAll(PDO::FETCH_ASSOC);
    foreach ($lista as $c) $r[$c['nombre']] = wa_campana_lanzar($db, (int)$c['id']);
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

/** Texto libre de una campaña (variable texto_campana). */
function wa_campana_texto(PDO $db, int $id): string
{
    static $cache = [];
    if (!isset($cache[$id])) {
        $st = $db->prepare('SELECT texto FROM wa_campanas WHERE id = :id');
        $st->execute(['id' => $id]);
        $cache[$id] = (string)$st->fetchColumn();
    }
    return $cache[$id];
}

/** Plantillas que sirven para un envío masivo: aprobadas, compatibles y con sus variables asignadas. */
function wa_plantillas_para_envio(PDO $db): array
{
    $todas = $db->query("SELECT * FROM wa_plantillas WHERE estado_meta = 'APPROVED' AND compatible = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
    return array_values(array_filter($todas, function ($p) {
        $campos = array_filter(explode(',', (string)$p['variables']));
        if (count($campos) !== (int)$p['num_variables'] || !wa_plantilla_con_archivo($p)) return false;   // con imagen o video, hace falta el archivo
        // Variables que dependen de un evento concreto no tienen valor en un envío masivo
        return !array_intersect($campos, ['invitado', 'nivel_promotor', 'tarea', 'fecha_tarea', 'lugar_tarea']);
    }));
}
