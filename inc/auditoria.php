<?php
/**
 * Historial de cambios (tabla auditoria): qué se hizo, quién y desde dónde.
 * Compartido por el panel, la app móvil, el registro público y el chat.
 */

/**
 * Anota una acción sin interrumpir nunca lo que la persona estaba haciendo.
 * Las tablas antiguas (latin1) no guardan signos como → ni emojis: si la base
 * rechaza el texto se anota con signos sencillos, y si tampoco se puede, queda
 * en el registro de errores del servidor.
 */
function auditoria_anotar(PDO $db, ?int $usuarioId, string $accion, string $detalle = ''): void
{
    $fallo = '';
    foreach ([$detalle, auditoria_texto_sencillo($detalle)] as $texto) {
        try {
            $db->prepare('INSERT INTO auditoria (usuario_id, accion, detalle, ip) VALUES (:u, :a, :d, :ip)')
               ->execute(['u' => $usuarioId, 'a' => $accion, 'd' => $texto,
                          'ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
            return;
        } catch (Throwable $e) {
            $fallo = $e->getMessage();
        }
    }
    error_log("[auditoria] no se pudo anotar $accion: $fallo");
}

/** El texto con signos que guarda cualquier tabla: «→» pasa a «->» y lo demás (emojis…) a «?». Máximo 255 letras. */
function auditoria_texto_sencillo(string $texto): string
{
    $texto = strtr(mb_scrub($texto, 'UTF-8'), ['→' => '->', '←' => '<-']);
    // Latin-1 más los signos de Windows-1252 (€ – — ‘ ’ ‚ “ ” „ • …), que es lo que MySQL llama «latin1»
    $texto = (string)preg_replace('/[^\x{00}-\x{7F}\x{A0}-\x{FF}\x{20AC}\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2022}\x{2026}]+/u', '?', $texto);
    return mb_substr($texto, 0, 255);
}
