<?php
/** Últimas pruebas y lo que Meta ha avisado de cada una. Recibe $pruebas (wa_pruebas_recientes); la más nueva va explicada. */
$hace = fn(int $s): string => match (true) {
    $s < 60    => 'hace unos segundos',
    $s < 3600  => 'hace ' . intdiv($s, 60) . ' min',
    $s < 86400 => 'hace ' . intdiv($s, 3600) . ' h',
    default    => 'hace ' . intdiv($s, 86400) . (intdiv($s, 86400) === 1 ? ' día' : ' días'),
};
// En qué va: [etiqueta, color, explicación]. Pasado un minuto sin novedades, se dice qué revisar.
$enQueVa = function (array $p): array {
    $tarda = $p['hace'] >= 60;
    return match ($p['estado']) {
        'enviando'  => $tarda ? ['No se sabe si salió', 'tag-gold', 'El envío se cortó antes de que Meta respondiera. Envía la prueba otra vez.']
                              : ['Enviando', 'tag-grey', 'Se la estamos pasando a Meta.'],
        'aceptado'  => $tarda ? ['Meta no ha avisado', 'tag-gold', 'Meta la aceptó, pero no ha dicho si llegó. Si sigue así, entra a Configuración y pulsa «Probar conexión con Meta»: ahí se ve si sus avisos están conectados.']
                              : ['Esperando a Meta', 'tag-grey', 'Meta la aceptó. En unos segundos avisa si llegó al celular: esto se actualiza solo.'],
        'retenido'  => ['Retenida por Meta', 'tag-gold', 'Meta la tiene en espera mientras revisa la calidad de la plantilla. Si todo va bien la entrega sola; si no, la descarta.'],
        'enviado'   => $tarda ? ['El celular no la ha recibido', 'tag-gold', 'Ya salió de Meta. Revisa que el número sea ese y que el celular esté prendido, con internet y con WhatsApp actualizado.']
                              : ['En camino', 'tag-blue', 'Ya salió de Meta. Falta que el celular la reciba.'],
        'entregado' => ['Llegó al celular', 'tag-green', '¿No la ves? Busca el chat de la campaña en WhatsApp: puede estar en Archivados.'],
        'leido'     => ['Llegó y la abrieron', 'tag-green', ''],
        default     => ['No llegó', 'tag-red', is_numeric($p['error_codigo']) ? 'Meta no la entregó. Abajo está el motivo que dio.' : (string)$p['error_detalle']],
    };
};
?>
<?php if ($pruebas): ?>
<ul class="pruebas" aria-label="Últimas pruebas">
  <?php foreach ($pruebas as $i => $p): [$etiqueta, $color, $texto] = $enQueVa($p); $motivo = $p['motivo'];
    $corto = $motivo['titulo'] ?? (is_numeric($p['error_codigo']) ? 'código ' . $p['error_codigo'] : ''); ?>
  <li>
    <div class="prueba-cab"><span class="tag <?= $color ?>"><?= e($etiqueta) ?></span> <b><?= e($p['plantilla']) ?></b>
      <span class="muted small"><?= e(enmascarar($p['telefono'])) ?> · <?= e($hace($p['hace'])) ?><?= $i > 0 && $corto !== '' ? ' · ' . e($corto) : '' ?></span></div>
    <?php if ($i === 0): ?>
      <?php if ($motivo): ?>
        <p><b><?= e($motivo['titulo']) ?>.</b> <?= e($motivo['que']) ?></p>
        <?php if ($p['escribio']): ?><p class="alert alert-ok">✔ Ya llegó el mensaje de ese celular a la campaña. Pulsa «Enviar prueba» otra vez.</p>
        <?php else: ?><p class="nota-base"><b>Qué hacer:</b> <?= e($motivo['hacer']) ?></p><?php endif; ?>
      <?php elseif ($texto !== ''): ?><p><?= e($texto) ?></p><?php endif; ?>
      <?php if (is_numeric($p['error_codigo'])): ?><p class="muted small">Respuesta de Meta: (<?= e($p['error_codigo']) ?>) <?= e($p['error_detalle']) ?></p><?php endif; ?>
    <?php endif; ?>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
