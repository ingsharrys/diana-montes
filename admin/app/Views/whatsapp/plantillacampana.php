<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/** Cambiar la plantilla de un envío masivo que aún no termina: quien ya lo recibió queda igual y los que faltan lo reciben con la nueva. */
$pausado    = $c['pausada_at'] !== null;
$programado = $c['estado'] === 'programada';
$faltan     = (int)$c['faltan'];
$enviados   = (int)$c['enviados'];
$actual     = (string)($c['plantilla'] ?? '');
$personas   = fn(int $n) => num($n) . ($n === 1 ? ' persona' : ' personas');
?>
<p style="margin-top:14px"><a class="btn btn-ghost btn-mini" href="<?= url('whatsapp/campanas') ?>">← Volver a los envíos</a></p>

<section class="card card-form" style="margin-top:12px">
  <h3>🔁 Cambiar la plantilla
    <?= $pausado ? '<span class="tag tag-gold small">⏸ En pausa</span>' : ($programado ? '<span class="tag tag-blue small">Programado</span>' : '<span class="tag tag-blue small">Enviando</span>') ?></h3>
  <p style="line-height:1.6;margin-top:6px"><b><?= e($c['nombre']) ?></b><br><span class="small muted"><?= e((string)$c['resumen']) ?></span></p>

  <?php if ($programado): ?>
  <p class="small" style="margin-top:8px;line-height:1.6"><?= $c['programada_para'] ? 'Está programado para el <b>' . e(date('d/m/Y \a \l\a\s g:i a', strtotime($c['programada_para']))) . '</b>, para ' : 'Está por salir a ' ?><?= $personas($faltan) ?>. Todavía no le ha llegado a nadie.</p>
  <?php else: ?>
  <div class="progreso" style="margin-top:10px"><i style="width:<?= round($enviados * 100 / max(1, $enviados + $faltan)) ?>%"></i></div>
  <ul class="cambio-quienes small">
    <?php if ($enviados): ?><li>✅ <b><?= $personas($enviados) ?></b> ya lo <?= $enviados === 1 ? 'recibió' : 'recibieron' ?>: no <?= $enviados === 1 ? 'le' : 'les' ?> cambia nada ni <?= $enviados === 1 ? 'le' : 'les' ?> llega otra vez.</li><?php endif; ?>
    <li>📨 <b><?= $personas($faltan) ?></b> <?= $faltan === 1 ? 'falta' : 'faltan' ?>: <?= $faltan === 1 ? 'le' : 'les' ?> llega con la plantilla que elijas aquí.</li>
  </ul>
  <?php endif; ?>

  <?php if ($pausado && $c['pausa_motivo']): ?>
    <p class="nota-base small">⚠ Se pausó solo: <?= e($c['pausa_motivo']) ?></p>
  <?php elseif (!$pausado && !$programado): ?>
  <form method="post" action="<?= url('whatsapp/pausarcampana/' . (int)$c['id']) ?>" class="nota-base small cambio-pausar">
    <?= \Core\Csrf::campo() ?><input type="hidden" name="volver" value="plantilla">
    <span>Mientras eliges, sigue saliendo con <b>«<?= e($actual) ?>»</b>.</span>
    <button class="btn btn-ghost btn-mini" type="submit">⏸ Pausar mientras elijo</button>
  </form>
  <?php endif; ?>
</section>

<?php if (!$plantillas): ?>
<section class="card card-form" style="margin-top:16px;border-left:4px solid var(--warn)">
  <h3>No tienes otra plantilla lista</h3>
  <p class="small" style="line-height:1.6">Crea la nueva en la pestaña <a href="<?= url('whatsapp/plantillas') ?>">Plantillas</a>. Cuando Meta la apruebe, vuelve aquí para elegirla<?= $pausado ? '; el envío te espera en pausa' : '' ?>.</p>
</section>
<?php return; endif; ?>

<form method="post" action="<?= url('whatsapp/cambiarplantillacampana/' . (int)$c['id']) ?>" id="formPlantilla" style="margin-top:16px">
  <?= \Core\Csrf::campo() ?>
  <section class="card card-form">
    <?php $plantillaElegida = (int)($previo['plantilla_id'] ?? 0); $textoCampana = (string)($previo['texto'] ?? $c['texto']);
          $baseEnvio = wa_campana_filtros(json_decode((string)$c['filtros'], true) ?: [])['base']; $plantillaActual = (int)$c['plantilla_id'];
          require __DIR__ . '/_mensaje_campana.php'; ?>
    <p class="small nota-base" id="notaIgual" hidden></p>
    <div class="form-actions cambio-acciones">
      <?php if ($pausado || !$programado): ?>
      <button class="btn btn-ghost" type="submit" name="seguir" value="0"><?= $pausado ? 'Cambiar y dejar en pausa' : 'Cambiar y pausar' ?></button>
      <?php endif; ?>
      <button class="btn btn-primary" type="submit" name="seguir" value="1"><?= $pausado ? '▶ Cambiar y reanudar' : ($programado ? 'Cambiar la plantilla' : 'Cambiar y seguir enviando') ?></button>
    </div>
  </section>
</form>

<script>
(function () {
  const form = document.getElementById('formPlantilla'), sel = document.getElementById('plantillaSel'), texto = document.getElementById('textoCampana');
  const ACTUAL = <?= (int)$c['plantilla_id'] ?>, TEXTO = <?= json_encode((string)$c['texto'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const FALTAN = <?= json_encode($personas($faltan), JSON_UNESCAPED_UNICODE) ?>, UNA = <?= $faltan === 1 ? 'true' : 'false' ?>, PROGRAMADO = <?= $programado ? 'true' : 'false' ?>;
  const botones = [...form.querySelectorAll('button[name=seguir]')], nota = document.getElementById('notaIgual');
  const usaTexto = () => document.getElementById('campoTexto').style.display !== 'none';

  // La misma plantilla con el mismo texto no cambia nada
  function revisar() {
    const igual = Number(sel.value) === ACTUAL && (!usaTexto() || texto.value.trim().replace(/\s+/g, ' ') === TEXTO);
    nota.hidden = !igual;
    nota.textContent = igual ? 'Es la plantilla que ya tiene este envío: elige otra' + (usaTexto() ? ' o cambia el texto.' : '.') : '';
    botones.forEach(b => { b.disabled = igual || !sel.value; });
  }
  sel.addEventListener('change', revisar); texto.addEventListener('input', revisar);
  revisar();

  form.addEventListener('submit', e => {
    const nombre = sel.options[sel.selectedIndex].textContent.split(' · ')[0];
    if (e.submitter && e.submitter.value === '1' && !PROGRAMADO
        && !confirm(`¿Enviar «${nombre}» a ${UNA ? 'la persona que falta' : 'las ' + FALTAN + ' que faltan'}?`)) { e.preventDefault(); return; }
    // Guardar puede tardar unos segundos (espera a que termine el mensaje que va saliendo)
    if (e.submitter) { e.submitter.textContent = 'Cambiando…'; setTimeout(() => botones.forEach(b => { b.disabled = true; }), 0); }
  });
  window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });   // al volver con «atrás»
})();
</script>
<style>
.cambio-quienes{list-style:none;margin:8px 0 0;padding:0;line-height:1.7}
.cambio-pausar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.cambio-acciones{margin-top:16px;flex-wrap:wrap}
@media (max-width:560px){.cambio-acciones .btn{width:100%;text-align:center}}
</style>
