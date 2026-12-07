<?php
/**
 * Proceso programado de WhatsApp: encola los saludos del día y envía la cola.
 *
 * En cPanel → Cron Jobs, cada minuto (también sirve cada 5 minutos):
 *   * * * * * /usr/local/bin/php /home/dianamontes/public_html/admin/cron/whatsapp.php >> /home/dianamontes/logs/whatsapp.log 2>&1
 *
 * - Los saludos del día (cumpleaños, profesiones, fechas especiales) se
 *   encolan a partir de WA_HORA_ENVIO (9 a. m. por defecto).
 * - El ritmo se cambia en Admin › WhatsApp › Configuración: los envíos salen
 *   entre la hora de inicio y la de fin, N por minuto (cada vuelta envía N por
 *   cada minuto que pasó desde la anterior) y sin pasar del tope diario.
 * - "--forzar" ignora el horario (para pruebas).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require_once __DIR__ . '/../bootstrap.php';
date_default_timezone_set((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota'));

$t0     = microtime(true);
$db     = Core\Database::conexion();
$ahora  = new DateTimeImmutable('now');
$hora   = (int)$ahora->format('G');
$forzar = in_array('--forzar', $argv ?? [], true);
$salida = [];

if (!wa_disponible($db)) {
    echo $ahora->format('Y-m-d H:i') . " WhatsApp aún no está activo: falta \"Actualizar plataforma\" en el admin.\n";
    exit;
}

if ($forzar || $hora >= (int)wa_cfg('WA_HORA_ENVIO', 9)) {
    $salida['encolados_hoy'] = wa_generar_del_dia($db, $ahora->setTime(0, 0));
}

// Envíos masivos programados cuya hora ya llegó: entran a la cola
$lanzadas = wa_lanzar_programadas($db);
if ($lanzadas) $salida['envios_masivos'] = $lanzadas;

if ($forzar || wa_en_horario($db, $ahora)) {
    // Cuántos salen en esta vuelta: N por minuto desde la vuelta anterior (Configuración)
    $lote = wa_cupo_vuelta($db);
    $salida['lote'] = $lote;
    $salida['envio'] = wa_procesar_cola($db, $lote);
    // Invitaciones a contactos de bases externas, con lo que quede del lote y del tope diario
    $resto = $lote - (int)($salida['envio']['enviados'] ?? 0);
    if ($resto > 0 && wa_contactos_listo($db) && empty($salida['envio']['detenido'])) $salida['contactos'] = wa_contactos_procesar($db, $resto);
} else {
    $salida['envio'] = 'fuera del horario de envío';
}

// Queda en Admin › WhatsApp › Seguimiento (las vueltas que hicieron algo y una por hora)
try { wa_cron_registrar($db, $salida, (int)round((microtime(true) - $t0) * 1000)); } catch (Throwable $e) { /* el registro nunca frena el envío */ }

echo $ahora->format('Y-m-d H:i') . ' ' . json_encode($salida, JSON_UNESCAPED_UNICODE) . PHP_EOL;
