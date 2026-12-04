<?php
/**
 * Fechas especiales (Admin › Fechas) ↔ saludos automáticos de WhatsApp, y el
 * seguimiento de esos saludos (Admin › WhatsApp › Seguimiento).
 *
 * Cada fecha especial puede llevar un saludo por WhatsApp: plantilla y público
 * (todos, solo mujeres o solo hombres). Se guarda como una ocasión de tipo
 * "fecha" enlazada (wa_ocasiones.fecha_especial_id), así que la cola, el tope
 * diario, las bajas y las métricas son las mismas de los demás saludos. El
 * saludo sale el primer día de la fecha y solo si está Publicada.
 */

/** Públicos posibles de un saludo de fecha especial. */
const WA_FECHA_PUBLICOS = ['' => 'Todos los registros', 'mujer' => 'Solo mujeres', 'hombre' => 'Solo hombres'];

/** Tipos de saludo automático (para filtros y textos del seguimiento). */
const WA_TIPOS_SALUDO = ['cumpleanos' => 'Cumpleaños', 'profesion' => 'Día de su profesión', 'fecha' => 'Fechas especiales', 'evento' => 'Avisos (bienvenida, tareas…)'];

function wa_fechas_listo(PDO $db): bool
{
    return wa_disponible($db) && esquema_tiene($db, 'wa_ocasiones', 'fecha_especial_id');
}

/** Regla de la ocasión según la fecha: 'MM-DD' si es anual, 'AAAA-MM-DD' si es puntual (primer día). */
function wa_fecha_regla(array $f): ?string
{
    if (($f['periodicidad'] ?? '') === 'anual') {
        return $f['mes'] && $f['dia'] ? sprintf('%02d-%02d', (int)$f['mes'], (int)$f['dia']) : null;
    }
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['fecha_inicio'] ?? '')) ? (string)$f['fecha_inicio'] : null;
}

/** Ocasión de WhatsApp enlazada a cada fecha especial: [fecha_id => ocasión con su plantilla]. */
function wa_fechas_ocasiones(PDO $db): array
{
    if (!wa_fechas_listo($db)) return [];
    $filas = $db->query("SELECT o.*, p.nombre AS plantilla, p.estado_meta FROM wa_ocasiones o
                         LEFT JOIN wa_plantillas p ON p.id = o.plantilla_id WHERE o.fecha_especial_id IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
    return array_column($filas, null, 'fecha_especial_id');
}

/** Plantillas que sirven para un saludo de fecha (aprobadas y sin datos de un evento o de un envío masivo). */
function wa_fechas_plantillas(PDO $db): array
{
    return array_values(array_filter(wa_plantillas_para_envio($db),
        fn($p) => !in_array('texto_campana', explode(',', (string)$p['variables']), true)));
}

/** Cuántas personas recibirían un saludo según el público (registros contactables). */
function wa_fechas_audiencias(PDO $db): array
{
    if (!wa_disponible($db)) return [];
    $r = ['' => (int)$db->query('SELECT COUNT(*) FROM simpatizantes s WHERE ' . wa_sql_contactable())->fetchColumn()];
    if (esquema_tiene($db, 'simpatizantes', 'genero')) {
        foreach (['mujer', 'hombre'] as $g) {
            $st = $db->prepare('SELECT COUNT(*) FROM simpatizantes s WHERE s.genero = :g AND ' . wa_sql_contactable());
            $st->execute(['g' => $g]);
            $r[$g] = (int)$st->fetchColumn();
        }
    }
    return $r;
}

/**
 * Crea o actualiza la ocasión de WhatsApp de una fecha especial.
 * $cfg = ['enviar' => bool, 'plantilla_id' => ?int, 'genero' => ?string]; null = conservar la
 * configuración actual (p. ej. al publicar o pasar a borrador). Queda activa solo si se pidió
 * enviar, tiene plantilla y la fecha está publicada.
 */
function wa_fecha_sincronizar(PDO $db, array $fecha, ?array $cfg = null): void
{
    if (!wa_fechas_listo($db)) return;
    $st = $db->prepare('SELECT * FROM wa_ocasiones WHERE fecha_especial_id = :f');
    $st->execute(['f' => $fecha['id']]);
    $o = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($cfg === null) {
        // Publicar / pasar a borrador: se conserva lo configurado (la plantilla solo queda puesta si se pidió el saludo)
        if (!$o) return;
        $cfg = ['enviar' => $o['plantilla_id'] !== null, 'plantilla_id' => $o['plantilla_id'], 'genero' => $o['genero']];
    }
    $enviar = !empty($cfg['enviar']);
    if (!$o && !$enviar) return;     // nunca tuvo saludo: no se crea nada
    $genero = in_array($cfg['genero'] ?? '', ['mujer', 'hombre'], true) ? $cfg['genero'] : null;
    $plantilla = (int)($cfg['plantilla_id'] ?? 0) ?: null;
    $regla = wa_fecha_regla($fecha);
    $activa = $enviar && $plantilla && $regla && ($fecha['estado'] ?? '') === 'publicado' ? 1 : 0;
    $datos = ['n' => mb_substr((string)$fecha['titulo'], 0, 80), 'r' => $regla, 'g' => $genero, 'p' => $enviar ? $plantilla : null, 'a' => $activa];
    if ($o) {
        $db->prepare('UPDATE wa_ocasiones SET nombre = :n, regla = :r, genero = :g, plantilla_id = :p, activa = :a WHERE id = :id')
           ->execute($datos + ['id' => $o['id']]);
    } else {
        $db->prepare("INSERT INTO wa_ocasiones (clave, nombre, tipo, regla, genero, plantilla_id, activa, fecha_especial_id)
                      VALUES (:c, :n, 'fecha', :r, :g, :p, :a, :f)")
           ->execute($datos + ['c' => 'fecha_esp_' . (int)$fecha['id'], 'f' => $fecha['id']]);
    }
}

/** Al borrar una fecha especial su saludo se apaga (el historial de envíos se conserva). */
function wa_fecha_desenlazar(PDO $db, int $fechaId): void
{
    if (!wa_fechas_listo($db)) return;
    $db->prepare("UPDATE wa_ocasiones SET activa = 0, fecha_especial_id = NULL, nombre = CONCAT(LEFT(nombre, 66), ' (eliminada)')
                  WHERE fecha_especial_id = :f")->execute(['f' => $fechaId]);
}

/** Próximo día (desde hoy, hasta un año adelante) en que se cumple una regla de ocasión. */
function wa_regla_proximo_dia(?string $regla): ?DateTimeImmutable
{
    if (!$regla) return null;
    $hoy = new DateTimeImmutable('today', new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota')));
    for ($i = 0; $i <= 366; $i++) {
        $d = $hoy->modify("+$i day");
        if (wa_regla_hoy($regla, $d)) return $d;
    }
    return null;
}

/** ¿Dos públicos se cruzan? (vacío = todos los registros) */
function wa_publicos_se_cruzan(?string $a, ?string $b): bool
{
    return !$a || !$b || $a === $b;
}

/**
 * Si un saludo de fecha activo sale el mismo día y al mismo público que otro saludo de
 * fecha activo, esas personas recibirían dos mensajes: devuelve el aviso ('' si no choca).
 */
function wa_ocasion_aviso_choque(PDO $db, int $ocasionId): string
{
    $st = $db->prepare("SELECT * FROM wa_ocasiones WHERE id = :id AND tipo = 'fecha' AND activa = 1 AND plantilla_id IS NOT NULL");
    $st->execute(['id' => $ocasionId]);
    if (!($o = $st->fetch(PDO::FETCH_ASSOC)) || !($dia = wa_regla_proximo_dia($o['regla']))) return '';
    $st = $db->prepare("SELECT * FROM wa_ocasiones WHERE tipo = 'fecha' AND activa = 1 AND plantilla_id IS NOT NULL
                        AND id <> :id AND regla IS NOT NULL AND clave NOT LIKE '" . WA_CAMPANA_PREFIJO . "%'");
    $st->execute(['id' => $ocasionId]);
    $otros = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
        if (wa_publicos_se_cruzan($o['genero'], $x['genero']) && wa_regla_hoy($x['regla'], $dia)) {
            $otros[] = '«' . $x['nombre'] . '» (' . (!empty($x['fecha_especial_id']) ? 'en Fechas' : 'en WhatsApp › Ocasiones') . ')';
        }
    }
    if (!$otros) return '';
    return 'Ojo: el ' . wa_regla_texto($dia->format('m-d')) . ' también sale el saludo ' . implode(' y ', $otros)
         . ' para el mismo público, así que esas personas recibirían dos mensajes. Deja activo solo uno.';
}

/* ======================= Seguimiento ======================= */

/** Anota una vuelta del proceso automático (solo las que hicieron algo, y la primera de cada hora). */
function wa_cron_registrar(PDO $db, array $salida, int $ms): void
{
    if (!esquema_tiene($db, 'wa_cron_log')) return;
    $enc = array_sum(array_map('intval', (array)($salida['encolados_hoy'] ?? []))) + (int)array_sum(array_map('intval', (array)($salida['envios_masivos'] ?? [])));
    $env = (int)($salida['envio']['enviados'] ?? 0) + (int)($salida['contactos']['enviados'] ?? 0);
    $err = (int)($salida['envio']['errores'] ?? 0) + (int)($salida['contactos']['errores'] ?? 0);
    $hayAlgo = $enc || $env || $err || !empty($salida['envio']['detenido']);
    // Sin novedades basta una vuelta por hora (en hora de la base de datos, la misma de NOW() abajo)
    if (!$hayAlgo && $db->query('SELECT 1 FROM wa_cron_log WHERE inicio > NOW() - INTERVAL 55 MINUTE LIMIT 1')->fetchColumn()) return;
    $db->prepare('INSERT INTO wa_cron_log (inicio, encolados, enviados, errores, detalle, duracion_ms) VALUES (NOW(), :e, :s, :x, :d, :ms)')
       ->execute(['e' => $enc, 's' => $env, 'x' => $err, 'd' => json_encode($salida, JSON_UNESCAPED_UNICODE), 'ms' => $ms]);
    if (random_int(1, 50) === 1) $db->exec('DELETE FROM wa_cron_log WHERE inicio < NOW() - INTERVAL 90 DAY');
}

/**
 * Saludos automáticos de los próximos $dias días: qué sale cada día, a cuántas
 * personas y si está listo (activo, con plantilla aprobada) o qué le falta.
 */
function wa_seguimiento_proximos(PDO $db, int $dias = 14): array
{
    $tz = new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota'));
    $hoy = new DateTimeImmutable('today', $tz);
    $ocasiones = $db->query("SELECT o.*, p.nombre AS plantilla, p.estado_meta FROM wa_ocasiones o
                             LEFT JOIN wa_plantillas p ON p.id = o.plantilla_id
                             WHERE o.tipo IN ('cumpleanos', 'profesion', 'fecha') AND o.clave NOT LIKE '" . WA_CAMPANA_PREFIJO . "%'")->fetchAll(PDO::FETCH_ASSOC);
    $contactable = wa_sql_contactable();
    $cumple = $db->prepare("SELECT COUNT(*) FROM simpatizantes s WHERE DATE_FORMAT(s.fecha_nacimiento, '%m-%d') IN (:a, :b) AND $contactable");
    $prof = $db->prepare("SELECT pr.nombre, COUNT(*) AS n FROM simpatizantes s JOIN profesiones pr ON pr.id = s.profesion_id
                          WHERE DATE_FORMAT(pr.dia_celebracion, '%m-%d') = :md AND $contactable GROUP BY pr.nombre ORDER BY n DESC");
    $conGenero = esquema_tiene($db, 'simpatizantes', 'genero');
    $porGenero = [];
    foreach (['', 'mujer', 'hombre'] as $g) {
        if ($g !== '' && !$conGenero) continue;
        $st = $db->prepare('SELECT COUNT(*) FROM simpatizantes s WHERE ' . $contactable . ($g ? ' AND s.genero = :g' : ''));
        $st->execute($g ? ['g' => $g] : []);
        $porGenero[$g] = (int)$st->fetchColumn();
    }
    $filas = [];
    for ($i = 0; $i < $dias; $i++) {
        $d = $hoy->modify("+$i day");
        $md = $d->format('m-d');
        foreach ($ocasiones as $o) {
            $personas = 0; $detalle = '';
            if ($o['tipo'] === 'cumpleanos') {
                $b = ($md === '02-28' && $d->format('L') === '0') ? '02-29' : $md;
                $cumple->execute(['a' => $md, 'b' => $b]);
                $personas = (int)$cumple->fetchColumn();
            } elseif ($o['tipo'] === 'profesion') {
                $prof->execute(['md' => $md]);
                $ps = $prof->fetchAll(PDO::FETCH_ASSOC);
                $personas = array_sum(array_column($ps, 'n'));
                $detalle = implode(', ', array_map(fn($p) => $p['nombre'] . ' (' . $p['n'] . ')', array_slice($ps, 0, 4)));
            } elseif ($o['regla'] && wa_regla_hoy($o['regla'], $d)) {
                $personas = $porGenero[$o['genero'] ?? ''] ?? 0;
                $detalle = WA_FECHA_PUBLICOS[$o['genero'] ?? ''] ?? '';
            } else {
                continue;
            }
            if (!$personas && $o['tipo'] !== 'fecha') continue;
            $listo = $o['activa'] && $o['plantilla_id'] && $o['estado_meta'] === 'APPROVED';
            // Qué le falta para salir (el primer problema que encuentre)
            if (!$o['plantilla_id'])                 $falta = 'Sin plantilla';
            elseif (!$o['plantilla'])                $falta = 'La plantilla ya no existe';
            elseif ($o['estado_meta'] !== 'APPROVED') $falta = 'Plantilla no aprobada';
            elseif (!$o['activa'])                   $falta = !empty($o['fecha_especial_id']) ? 'Fecha en borrador' : 'Ocasión apagada';
            else                                     $falta = '';
            $filas[] = ['fecha' => $d, 'ocasion' => $o['nombre'], 'tipo' => $o['tipo'], 'personas' => $personas, 'detalle' => $detalle,
                        'plantilla' => $o['plantilla'], 'listo' => $listo, 'falta' => $falta, 'fecha_especial_id' => $o['fecha_especial_id'] ?? null,
                        'genero' => $o['genero'] ?? null, 'choque' => []];
        }
    }
    // Dos saludos de fecha listos el mismo día y al mismo público: esas personas recibirían dos mensajes
    foreach ($filas as $i => $a) {
        if ($a['tipo'] !== 'fecha' || !$a['listo']) continue;
        foreach ($filas as $j => $b) {
            if ($i !== $j && $b['tipo'] === 'fecha' && $b['listo'] && $b['fecha'] == $a['fecha']
                && wa_publicos_se_cruzan($a['genero'], $b['genero'])) {
                $filas[$i]['choque'][] = $b['ocasion'];
            }
        }
    }
    return $filas;
}

/** Condición SQL del historial de saludos automáticos según los filtros. */
function wa_seguimiento_condicion(array $f): array
{
    $w = ["o.clave NOT LIKE '" . WA_CAMPANA_PREFIJO . "%'", 'm.creado_at >= :desde', 'm.creado_at < :hasta + INTERVAL 1 DAY'];
    $p = ['desde' => $f['desde'], 'hasta' => $f['hasta']];
    if (isset(WA_TIPOS_SALUDO[$f['tipo'] ?? ''])) { $w[] = 'o.tipo = :tipo'; $p['tipo'] = $f['tipo']; }
    if ((int)($f['ocasion'] ?? 0) > 0) { $w[] = 'o.id = :oc'; $p['oc'] = (int)$f['ocasion']; }
    $estados = ['pendiente', 'enviado', 'entregado', 'leido', 'error', 'omitido'];
    if (in_array($f['estado'] ?? '', $estados, true)) { $w[] = 'm.estado = :e'; $p['e'] = $f['estado']; }
    if (($f['q'] ?? '') !== '') { $w[] = '(s.nombre LIKE :q OR s.telefono LIKE :q2)'; $p['q'] = $p['q2'] = '%' . $f['q'] . '%'; }
    return [' WHERE ' . implode(' AND ', $w), $p];
}

/** Mensajes automáticos con quién, qué y cuándo (los más recientes primero). */
function wa_seguimiento_historial(PDO $db, array $f, int $limite = 300): array
{
    [$where, $p] = wa_seguimiento_condicion($f);
    $base = ' FROM wa_mensajes m JOIN wa_ocasiones o ON o.id = m.ocasion_id JOIN simpatizantes s ON s.id = m.simpatizante_id' . $where;
    $st = $db->prepare('SELECT COUNT(*)' . $base);
    $st->execute($p);
    $total = (int)$st->fetchColumn();
    $st = $db->prepare('SELECT m.*, o.nombre AS ocasion, o.tipo, s.nombre, s.telefono AS tel_registro, s.documento' . $base
                       . ' ORDER BY m.creado_at DESC, m.id DESC' . ($limite ? ' LIMIT ' . (int)$limite : ''));
    $st->execute($p);
    return ['total' => $total, 'filas' => $st->fetchAll(PDO::FETCH_ASSOC)];
}

/** Totales por día y ocasión en el rango. */
function wa_seguimiento_por_dia(PDO $db, array $f): array
{
    [$where, $p] = wa_seguimiento_condicion($f);
    $st = $db->prepare("SELECT DATE(m.creado_at) AS dia, o.nombre AS ocasion, COUNT(*) AS encolados,
                               SUM(m.enviado_at IS NOT NULL) AS enviados, SUM(m.entregado_at IS NOT NULL) AS entregados,
                               SUM(m.leido_at IS NOT NULL) AS leidos, SUM(m.estado = 'error') AS errores,
                               SUM(m.estado = 'omitido') AS omitidos, SUM(m.estado = 'pendiente') AS pendientes
                        FROM wa_mensajes m JOIN wa_ocasiones o ON o.id = m.ocasion_id JOIN simpatizantes s ON s.id = m.simpatizante_id"
                       . $where . ' GROUP BY dia, o.id ORDER BY dia DESC, encolados DESC');
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Últimas vueltas del proceso automático. */
function wa_seguimiento_cron(PDO $db, int $limite = 15): array
{
    if (!esquema_tiene($db, 'wa_cron_log')) return [];
    // hace_min se calcula en la base de datos: PHP y MySQL pueden estar en zonas horarias distintas
    return $db->query('SELECT *, TIMESTAMPDIFF(MINUTE, inicio, NOW()) AS hace_min FROM wa_cron_log
                       ORDER BY inicio DESC LIMIT ' . (int)$limite)->fetchAll(PDO::FETCH_ASSOC);
}
