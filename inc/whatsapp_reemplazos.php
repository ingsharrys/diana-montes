<?php
/**
 * Plantillas que se cambiaron por otra o se dejaron de usar.
 *
 * - Vieja => nueva: las ocasiones (y lo que esté en cola) siguen saliendo con la
 *   vieja hasta que Meta aprueba la nueva y esta tiene sus variables. Entonces pasan
 *   solas a la nueva, sin cambiar si estaban activas o pausadas. Si a la nueva le
 *   faltan las variables y tiene las mismas que la vieja, se le copian las de la
 *   vieja (o las sugeridas para ese nombre).
 * - Vieja => null: se deja de usar. Sus ocasiones quedan sin plantilla y pausadas,
 *   lo que estaba en cola con ella no sale y deja de aparecer entre las sugeridas.
 *
 * Cada cambio se hace una sola vez (queda anotado en configuracion: wa_reemplazos),
 * así que si después la dirección vuelve a asignar a mano una plantilla vieja, se
 * respeta. Lo revisan el cron (cada minuto), «Traer plantillas de Meta» y guardar
 * las variables de una plantilla.
 */

const WA_PLANTILLAS_REEMPLAZADAS = [
    'nuevo_invitado_red'  => 'nuevo_invitado_equipo',
    'subiste_nivel'       => 'nuevo_nivel',
    'tarea_asignada'      => 'nueva_tarea_asignada',
    'saludo_amor_amistad' => null,
    'saludo_navidad'      => null,
];

/** Cambios ya hechos (nombres de las plantillas viejas). */
function wa_reemplazos_hechos(PDO $db): array
{
    if (!esquema_tiene($db, 'configuracion')) return [];
    $v = $db->query("SELECT valor FROM configuracion WHERE clave = 'wa_reemplazos'")->fetchColumn();
    return array_values(array_filter(explode(',', (string)$v)));
}

function wa_reemplazo_anotar(PDO $db, string $vieja): void
{
    $hechos = array_values(array_unique(array_merge(wa_reemplazos_hechos($db), [$vieja])));
    $db->prepare("INSERT INTO configuracion (clave, valor) VALUES ('wa_reemplazos', :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)")
       ->execute(['v' => mb_substr(implode(',', $hechos), 0, 255)]);
}

/** La versión de una plantilla que se usaría: la aprobada y en español primero. */
function wa_reemplazo_fila(PDO $db, string $nombre): ?array
{
    $st = $db->prepare("SELECT * FROM wa_plantillas WHERE nombre = :n ORDER BY (estado_meta = 'APPROVED') DESC, (idioma = 'es') DESC, id DESC LIMIT 1");
    $st->execute(['n' => $nombre]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Los datos asignados a las variables, si están todos (lista de campos) o null. */
function wa_reemplazo_variables(?array $p): ?array
{
    if (!$p) return null;
    $campos = array_values(array_filter(array_map('trim', explode(',', (string)$p['variables']))));
    return count($campos) === (int)$p['num_variables'] && !array_diff($campos, array_keys(WA_VARIABLES)) ? $campos : null;
}

/**
 * Revisa los cambios pendientes y, con $aplicar, hace los que ya se pueden.
 * Devuelve una fila por plantilla vieja: ['vieja', 'nueva', 'estado', 'vieja_existe',
 * 'ocasiones' (las que pasaron), 'copiadas' (variables que se le copiaron a la nueva) o null].
 * Estados: hecho · sin_crear · en_revision · incompatible · variables · listo · quitar.
 */
function wa_reemplazar_plantillas(PDO $db, bool $aplicar = true): array
{
    if (!wa_disponible($db) || !esquema_tiene($db, 'configuracion')) return [];
    $hechos = wa_reemplazos_hechos($db);
    $r = [];
    foreach (WA_PLANTILLAS_REEMPLAZADAS as $vieja => $nueva) {
        $v = wa_reemplazo_fila($db, $vieja);
        $fila = ['vieja' => $vieja, 'nueva' => $nueva, 'estado' => 'hecho', 'vieja_existe' => (bool)$v, 'ocasiones' => 0, 'copiadas' => null, 'ahora' => false];
        if (in_array($vieja, $hechos, true)) { $r[] = $fila; continue; }
        $ids = $db->prepare('SELECT id FROM wa_plantillas WHERE nombre = :n');
        $ids->execute(['n' => $vieja]);
        $viejas = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
        $enLista = $viejas ? implode(',', $viejas) : '0';

        // Se deja de usar: sus ocasiones quedan sin plantilla y pausadas
        if ($nueva === null) {
            $fila['estado'] = 'quitar';
            if ($aplicar) {
                $fila['ocasiones'] = $db->exec("UPDATE wa_ocasiones SET plantilla_id = NULL, activa = 0 WHERE plantilla_id IN ($enLista)");
                if (wa_contactos_listo($db)) {   // invitaciones en cola con ella: vuelven a "por enviar"
                    $db->prepare("UPDATE wa_contactos SET envio_estado = 'pendiente', encolado_at = NULL WHERE envio_estado = 'en_cola' AND plantilla = :n")
                       ->execute(['n' => $vieja]);
                }
                wa_reemplazo_anotar($db, $vieja);
                $fila['estado'] = 'hecho';
                $fila['ahora'] = true;
            }
            $r[] = $fila;
            continue;
        }

        // Se cambia por otra: solo cuando la nueva ya se puede enviar
        $n = wa_reemplazo_fila($db, $nueva);
        $campos = wa_reemplazo_variables($n);
        $copiar = null;
        if ($n && $campos === null) {
            // A la nueva le faltan las variables: las de la vieja o las sugeridas, si son tantas como las suyas
            foreach ([wa_reemplazo_variables($v), array_values(array_filter(array_map('trim', explode(',', (string)(WA_PLANTILLAS_SUGERIDAS[$nueva][2] ?? '')))))] as $c) {
                if ($c !== null && count($c) === (int)$n['num_variables'] && !array_diff($c, array_keys(WA_VARIABLES))) { $copiar = $c; break; }
            }
        }
        $fila['estado'] = !$n ? 'sin_crear' : ($n['estado_meta'] !== 'APPROVED' ? 'en_revision'
                        : (!(int)$n['compatible'] ? 'incompatible' : ($campos === null && $copiar === null ? 'variables' : 'listo')));
        if ($fila['estado'] !== 'listo' || !$aplicar) { $r[] = $fila; continue; }

        if ($copiar !== null) {
            $db->prepare('UPDATE wa_plantillas SET variables = :v WHERE id = :id')->execute(['v' => implode(',', $copiar), 'id' => $n['id']]);
            $fila['copiadas'] = $copiar;
        }
        // Ocasiones (también las internas de los envíos masivos) y lo que está en cola
        $fila['ocasiones'] = $db->exec('UPDATE wa_ocasiones SET plantilla_id = ' . (int)$n['id'] . " WHERE plantilla_id IN ($enLista)");
        if (esquema_tiene($db, 'wa_campanas')) $db->exec('UPDATE wa_campanas SET plantilla_id = ' . (int)$n['id'] . " WHERE plantilla_id IN ($enLista)");
        if (wa_contactos_listo($db)) {
            $db->prepare("UPDATE wa_contactos SET plantilla = :n, idioma = :i WHERE envio_estado = 'en_cola' AND plantilla = :v")
               ->execute(['n' => $n['nombre'], 'i' => $n['idioma'] ?: 'es', 'v' => $vieja]);
        }
        // Sus ocasiones sugeridas que no tenían plantilla también quedan con la nueva (sin activarlas)
        $fila['ocasiones'] += wa_vincular_ocasiones($db, $nueva, (string)$n['idioma'], WA_PLANTILLAS_SUGERIDAS[$nueva][1] ?? []);
        wa_reemplazo_anotar($db, $vieja);
        $fila['estado'] = 'hecho';
        $fila['ahora'] = true;
        $r[] = $fila;
    }
    return $r;
}

/** Lo que se acaba de cambiar (filas de wa_reemplazar_plantillas), en una frase para el aviso del admin ('' si nada). */
function wa_reemplazos_texto(array $filas): string
{
    $partes = [];
    foreach ($filas as $f) {
        if (empty($f['ahora'])) continue;
        if ($f['nueva'] === null) { $partes[] = '«' . $f['vieja'] . '» ya no se usa'; continue; }
        $partes[] = '«' . $f['nueva'] . '» reemplazó a «' . $f['vieja'] . '»'
            . ($f['copiadas'] ? ' (con los mismos datos: ' . implode(', ', array_map(fn($c, $i) => '{{' . ($i + 1) . '}} ' . (WA_VARIABLES[$c] ?? $c), $f['copiadas'], array_keys($f['copiadas']))) . ')' : '');
    }
    return $partes ? implode(' · ', $partes) . '.' : '';
}
