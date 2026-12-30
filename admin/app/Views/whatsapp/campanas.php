<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php if (!$campanasListas): ?>
  <div class="activar-red" style="margin-top:14px"><span class="ar-ico">📣</span><span class="ar-txt"><b>Los mensajes masivos aún no están activos</b>
    La dirección debe pulsar "Actualizar plataforma" en la Vista rápida.</span></div>
<?php return; endif; ?>

<?php
// Un envío se puede pausar, cambiar y cancelar mientras esté programado o le falte gente
$activo  = fn(array $c): bool => $c['estado'] === 'programada' || ($c['estado'] === 'enviando' && (int)$c['pendientes'] > 0);
$pausado = fn(array $c): bool => $activo($c) && !empty($c['pausada_at']);
$estadoTag = function (array $c) use ($activo, $pausado): string {
    if ($c['estado'] === 'cancelada') return '<span class="tag tag-grey small">Cancelado</span>';
    if (!$activo($c))                 return '<span class="tag tag-green small">Terminado</span>';
    $tag = $pausado($c) ? '<span class="tag tag-gold small">⏸ En pausa</span>'
                        : '<span class="tag tag-blue small">' . ($c['estado'] === 'programada' ? 'Programado' : 'Enviando') . '</span>';
    return $tag . ($c['estado'] === 'programada' && $c['programada_para'] ? '<br><span class="muted small">' . e(date('d/m/Y g:i a', strtotime((string)$c['programada_para']))) . '</span>' : '');
};
// Antes de reanudar se repasa a cuántos les llega y con qué plantilla
$confirmaReanudar = function (array $c): string {
    $n = $c['estado'] === 'programada' ? (int)$c['audiencia'] : (int)$c['pendientes'];
    $quienes = $n === 1 ? '1 persona' : num($n) . ' personas';
    if ($c['estado'] !== 'programada') return '¿Reanudar el envío? Les llegará «' . $c['plantilla'] . '» a ' . $quienes . ' que ' . ($n === 1 ? 'falta' : 'faltan') . '.';
    return '¿Reanudar el envío? ' . ((string)$c['programada_para'] > wa_campana_ahora()
        ? 'Saldrá a su hora con «' . $c['plantilla'] . '» para ' . $quienes . '.'
        : 'Su hora ya pasó: empezará a salir en los próximos minutos con «' . $c['plantilla'] . '» para ' . $quienes . '.');
};
$pct = fn($a, $b) => $b ? round($a * 100 / $b) : 0;
$diasCola = $cupo['tope'] ? (int)ceil($cupo['pendientes'] / $cupo['tope']) : 0;
$editaEnviados = $edita && $enviadosListo;   // «Enviados» se puede escribir a mano
?>

<div class="grid g4" style="margin-top:14px">
  <section class="card kpi"><span class="lbl">Tope diario de envíos</span><div class="kpi-num"><?= num($cupo['tope']) ?></div>
    <span class="muted small"><?= $edita ? '<a href="' . url('whatsapp/configuracion') . '#ritmo">Cambiar el ritmo de envío</a>' : ($esDireccion ? 'Mensajes al día como máximo' : 'Lo fija la dirección') ?></span></section>
  <section class="card kpi green"><span class="lbl">Enviados hoy</span><div class="kpi-num"><?= num($cupo['enviados_hoy']) ?></div>
    <span class="muted small">Quedan <?= num($cupo['disponible']) ?> por hoy</span></section>
  <section class="card kpi gold"><span class="lbl">En cola</span><div class="kpi-num"><?= num($cupo['pendientes']) ?></div>
    <span class="muted small"><?= $cupo['pendientes'] ? ($diasCola > 1 ? "Unos $diasCola días al ritmo actual" : 'Salen hoy') : 'Nada por salir' ?><?= $cupo['en_pausa'] ? ' · ' . num($cupo['en_pausa']) . ' en pausa' : '' ?></span></section>
  <?php if ($edita): ?>
  <section class="card" style="display:flex;flex-direction:column;justify-content:center;gap:8px">
    <a class="btn btn-primary" href="<?= url('whatsapp/nuevacampana') ?>">📣 Nuevo envío masivo</a>
    <span class="muted small">A la red, a los contactos subidos o a los dos, con filtros por barrio, líder, edad y más.</span>
  </section>
  <?php else: $sinTerminar = count(array_filter($campanas, $activo)); ?>
  <section class="card kpi violet"><span class="lbl">Envíos masivos</span><div class="kpi-num"><?= num(count($campanas)) ?></div>
    <span class="muted small"><?= !$campanas ? 'Aún no hay ninguno' : ($sinTerminar ? num($sinTerminar) . ' sin terminar' : 'Todos terminados') ?></span></section>
  <?php endif; ?>
</div>

<p class="aviso-legal" style="margin-top:14px">⚖️ <b>De la red solo reciben quienes aceptaron el tratamiento de datos y no se han dado de baja.</b> A los contactos subidos
  no les llega si respondieron No o se dieron de baja, y la Ley 1581 de 2012 pide contar con su autorización para escribirles: sube solo bases que la tengan. WhatsApp exige
  una <b>plantilla aprobada por Meta</b> para escribirle primero a alguien; la del texto libre es <code>mensaje_campana</code> (pestaña Plantillas).
  Los mensajes que piden el voto son propaganda electoral: solo en los 3 meses antes de la votación (Ley 1475 de 2011, art. 35).
  Envía solo lo que la gente espera recibir: si muchos bloquean o reportan el número, Meta baja su calidad y limita los envíos.</p>

<section class="card" style="margin-top:16px">
  <h3>Envíos <span class="tag tag-grey small"><?= num(count($campanas)) ?></span></h3>
  <?php if (!$campanas): ?>
    <p class="muted vacio">Aún no hay envíos masivos. <?= $edita ? 'Crea el primero con el botón de arriba.' : '' ?></p>
  <?php else: ?>
  <?php if ($edita && $pausaLista): ?>
  <p class="muted small nota" style="margin:4px 0 10px">Mientras un envío está saliendo o programado, debajo de su nombre aparecen los botones para <b>pausarlo</b>, <b>cambiarle la plantilla</b> y <b>reanudarlo</b>.
    Quien ya lo recibió no lo recibe otra vez.</p>
  <?php elseif ($edita): ?>
  <p class="nota-base small" style="margin:4px 0 10px">⏸ Ya puedes pausar un envío, cambiarle la plantilla y seguir con los que faltan. Para activarlo, pulsa <b>«Actualizar plataforma»</b> en la
    <a href="<?= url('dashboard') ?>">Vista rápida</a>.</p>
  <?php endif; ?>
  <?php if ($edita && !$enviadosListo): ?>
  <p class="nota-base small" style="margin:4px 0 10px">✏️ Para poder escribir a mano los <b>Enviados</b>, pulsa <b>«Actualizar plataforma»</b> en la <a href="<?= url('dashboard') ?>">Vista rápida</a>.</p>
  <?php endif; ?>
  <div class="tbl-wrap">
  <table class="cola envios">
    <tr><th>Envío</th><th>Estado</th><th style="text-align:right">Personas</th><th style="min-width:150px">Avance</th>
        <th style="text-align:right">Enviados</th><th style="text-align:right">Entregados</th><th style="text-align:right">Leídos</th><th style="text-align:right">Errores</th><th style="text-align:right">Respuestas</th></tr>
    <?php foreach ($campanas as $c):
      $total = (int)$c['total']; $env = (int)$c['enviados']; $cuenta = $total ?: (int)$c['audiencia'];
      $aMano = isset($c['enviados_manual']); $muestra = $aMano ? (int)$c['enviados_manual'] : $env; $recien = $envioCambiado === (int)$c['id']; ?>
    <tr id="envio-<?= (int)$c['id'] ?>">
      <td><b><?= e($c['nombre']) ?></b><br><span class="small"><?= e((string)$c['resumen']) ?></span>
        <br><span class="muted small">Plantilla <?= e((string)($c['plantilla'] ?? '(eliminada)')) ?> · <?= e(date('d/m/Y', strtotime($c['created_at']))) ?><?= $c['autor'] ? ' · ' . e($c['autor']) : '' ?></span>
        <?php foreach (wa_campana_etapas($c['cambios'] ?? null) as $x): if (!$x['enviados']) continue; ?>
          <br><span class="muted small">Antes <?= (int)$x['enviados'] === 1 ? 'salió 1' : 'salieron ' . num((int)$x['enviados']) ?> con <?= e($x['plantilla']) ?></span>
        <?php endforeach; ?>
        <?php if ($c['texto']): ?><details class="small"><summary>Ver el mensaje</summary><p style="white-space:pre-line;margin:6px 0"><?= e($c['texto']) ?></p></details><?php endif; ?>
        <?php if ($pausado($c) && $c['pausa_motivo']): ?><div class="envio-pausado small">⚠ Se pausó solo: <?= e($c['pausa_motivo']) ?></div><?php endif; ?>
        <?php if ($edita && $activo($c)): ?>
        <div class="envio-acciones">
          <?php if ($pausaLista):
            // Si se pausó solo por su plantilla, lo primero es cambiarla (y sin plantilla no se puede reanudar)
            $porPlantilla = $pausado($c) && (!$c['plantilla'] || $c['pausa_motivo']); ?>
            <?php if (!$pausado($c)): ?>
            <form method="post" action="<?= url('whatsapp/pausarcampana/' . (int)$c['id']) ?>">
              <?= \Core\Csrf::campo() ?><button class="btn btn-gold btn-mini" type="submit">⏸ Pausar</button></form>
            <?php elseif ($c['plantilla']): ?>
            <form method="post" action="<?= url('whatsapp/reanudarcampana/' . (int)$c['id']) ?>" onsubmit="return confirm(<?= e(json_encode($confirmaReanudar($c), JSON_UNESCAPED_UNICODE)) ?>)">
              <?= \Core\Csrf::campo() ?><button class="btn <?= $porPlantilla ? 'btn-ghost' : 'btn-primary' ?> btn-mini" type="submit">▶ Reanudar</button></form>
            <?php endif; ?>
            <a class="btn <?= $porPlantilla ? 'btn-primary' : 'btn-ghost' ?> btn-mini" href="<?= url('whatsapp/plantillacampana/' . (int)$c['id']) ?>">🔁 Cambiar plantilla</a>
          <?php endif; ?>
          <form method="post" action="<?= url('whatsapp/cancelarcampana/' . (int)$c['id']) ?>" onsubmit="return confirm('¿Cancelar este envío para siempre? A los que faltan ya no les llegará.<?= !$pausaLista ? '' : ($pausado($c) ? ' Si vas a seguir después, déjalo en pausa.' : ' Si solo quieres detenerlo un rato, usa Pausar.') ?>')">
            <?= \Core\Csrf::campo() ?><button class="btn btn-ghost btn-mini txt-peligro" type="submit">Cancelar</button></form>
        </div>
        <?php endif; ?></td>
      <td><?= $estadoTag($c) ?></td>
      <td style="text-align:right"><b><?= num($cuenta) ?></b></td>
      <td><?php if ($total): ?><div class="progreso mini<?= $pausado($c) ? ' en-pausa' : '' ?>"><i style="width:<?= $pct($env, $total) ?>%"></i></div>
          <span class="muted small"><?= num($env) ?> enviados<?= (int)$c['pendientes'] ? ' · ' . num((int)$c['pendientes']) . ($pausado($c) ? ' en pausa' : ' en cola') : '' ?><?= (int)$c['omitidos'] ? ' · ' . num((int)$c['omitidos']) . ' omitidos' : '' ?></span>
          <?php else: ?><span class="muted small">—</span><?php endif; ?></td>
      <td style="text-align:right"<?= $recien ? ' class="env-recien"' : '' ?>><?= num($muestra) ?>
        <?php if ($recien): ?><br><span class="small env-ok" role="status">✔ Guardado</span><?php endif; ?>
        <?php if ($aMano): ?><br><span class="muted small" title="La plataforma cuenta <?= num($env) ?>">a mano</span><?php endif; ?>
        <?php if ($editaEnviados): ?><br><button type="button" class="btn-enlace small env-cambiar" aria-label="Cambiar los enviados de <?= e($c['nombre']) ?>"
          data-enviados="<?= (int)$c['id'] ?>" data-nombre="<?= e($c['nombre']) ?>" data-mostrado="<?= $muestra ?>" data-sistema="<?= num($env) ?>"<?= $aMano ? ' data-amano' : '' ?>>✏️ Cambiar</button><?php endif; ?></td>
      <td style="text-align:right"><?= $env ? num((int)$c['entregados']) . '<br><span class="muted small">' . $pct((int)$c['entregados'], $env) . ' %</span>' : '—' ?></td>
      <td style="text-align:right"><?= $env ? num((int)$c['leidos']) . '<br><span class="muted small">' . $pct((int)$c['leidos'], $env) . ' %</span>' : '—' ?></td>
      <td style="text-align:right"><?= (int)$c['errores'] ? '<span style="color:var(--bad)">' . num((int)$c['errores']) . '</span>' : '0' ?></td>
      <td style="text-align:right"><?= num((int)($respuestas[$c['id']] ?? 0)) ?>
        <?php if ($cv = $conversemos[$c['id']] ?? null): ?>
          <br><span class="small" title="Sí / No / completaron el chat de datos">👍 <?= num((int)$cv['si']) ?> · 👎 <?= num((int)$cv['no']) ?><br>📝 <?= num((int)$cv['datos']) ?> con datos</span>
        <?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <p class="muted small nota"><b>Enviados:</b> los mensajes que salieron<?= $editaEnviados ? '; con «Cambiar» puedes escribir otra cifra' : (array_filter(array_column($campanas, 'enviados_manual'), 'is_numeric') ? '; donde dice «a mano», es la cifra que escribió la dirección' : '') ?>. <b>Entregados:</b> los que llegaron al celular.
    <b>Respuestas:</b> mensajes que escribieron quienes recibieron el envío, en los 3 días siguientes. Se leen en el Resumen de WhatsApp.</p>
  <?php endif; ?>
</section>

<?php if ($editaEnviados && $campanas): ?>
<dialog class="dlg" id="dlgEnviados" aria-labelledby="dlgEnviadosT">
  <form method="post">
    <?= \Core\Csrf::campo() ?><input type="hidden" name="mostrado"><input type="hidden" name="automatico">
    <h3 id="dlgEnviadosT">Cambiar los enviados</h3>
    <p class="small"><b data-nombre></b>: la plataforma cuenta <b data-sistema></b>.</p>
    <label class="field"><span>Enviados que quieres mostrar</span><input class="env-numero" name="enviados" inputmode="numeric" maxlength="11" required autocomplete="off"
      pattern="\d{1,9}|\d{1,3}([., ]\d{3}){1,2}" title="Escribe solo el número, por ejemplo 4738"></label>
    <p class="muted small">El número que escribas queda fijo. Solo cambia esta columna: el avance y los porcentajes siguen con la cuenta de la plataforma.</p>
    <div class="dlg-pie"><button type="button" class="btn btn-ghost env-auto" data-auto hidden>Volver al automático</button>
      <button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button class="btn btn-primary" type="submit">Guardar</button></div>
  </form>
</dialog>
<script>
(() => {
  const RUTA = <?= json_encode(url('whatsapp/enviadoscampana/')) ?>, dlg = document.getElementById('dlgEnviados'), form = dlg.querySelector('form'), auto = dlg.querySelector('[data-auto]');
  document.querySelectorAll('[data-enviados]').forEach(b => b.addEventListener('click', () => {
    const d = b.dataset;
    form.action = RUTA + d.enviados; form.mostrado.value = form.enviados.value = d.mostrado; form.automatico.value = '';
    dlg.querySelector('[data-nombre]').textContent = d.nombre; dlg.querySelector('[data-sistema]').textContent = d.sistema;
    auto.hidden = !('amano' in d);
    dlg.showModal(); form.enviados.select();
  }));
  auto.addEventListener('click', () => { form.automatico.value = '1'; form.submit(); });
  dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-cerrar]')) dlg.close(); });
  // En el celular la tabla se desliza: al guardar, que se vea la cifra que se cambió
  const recien = document.querySelector('.env-recien'); if (recien) recien.scrollIntoView({ block: 'nearest', inline: 'center' });
})();
</script>
<?php endif; ?>

<?php if ($conversaciones): ?>
<section class="card" style="margin-top:16px">
  <h3>Conversemos: respuestas al "¿Conversamos?" <span class="tag tag-grey small"><?= num(count($conversaciones)) ?></span></h3>
  <p class="muted small" style="margin-bottom:10px;line-height:1.6">Quienes tocaron <b>Sí</b> recibieron solos su enlace al chat de datos; quienes tocaron <b>No</b>, un agradecimiento.
    Los datos que confirman en el chat se guardan de una vez en su registro.
    <?php if ($edita): ?><a href="<?= url('whatsapp/chat') ?>">✏️ Cambiar lo que dice Diana en el chat</a><?php endif; ?></p>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Persona</th><th>Respondió</th><th>Enlace</th><th>Datos que confirmó</th><th>Qué sueña para Garzón</th></tr>
    <?php foreach ($conversaciones as $v): ?>
    <tr>
      <td><b><?= e($v['nombre']) ?></b><br><span class="muted small"><?= e($v['telefono']) ?><?= $v['zona'] ? ' · ' . e($v['zona']) : '' ?></span></td>
      <td><?= $v['respuesta'] === 'si' ? '<span class="tag tag-green small">Sí</span>' : '<span class="tag tag-grey small">No</span>' ?>
        <br><span class="muted small"><?= e(fecha_co((string)$v['respondio_at'])) ?></span></td>
      <td class="small"><?php if ($v['respuesta'] !== 'si'): ?>—<?php elseif ($v['enlace_estado'] === 'error'): ?><span style="color:var(--bad)" title="<?= e((string)$v['enlace_error']) ?>">No se pudo enviar</span>
        <?php else: ?><?= $v['completado_at'] ? '✅ Completó' : ($v['abierto_at'] ? '👀 Lo abrió' : 'Enviado') ?><?php endif; ?></td>
      <td class="small"><?= e((string)($v['campos'] ?: ($v['completado_at'] ? 'confirmó que todo está bien' : '—'))) ?></td>
      <td class="small" style="max-width:360px;white-space:pre-line"><?= e((string)($v['sueno'] ?? '')) ?: '<span class="muted">—</span>' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>
<?php endif; ?>
