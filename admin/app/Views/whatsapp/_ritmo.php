<?php
/**
 * Tarjeta "Ritmo de envío" (mensajes por minuto, tope diario y horario). La usan
 * Configuración y Contactos. Espera $ritmo, $cupo (o null) y $volver (a dónde regresar).
 * Sin permiso de cambiarlo ($edita) solo dice cuál es.
 */
?>
<section class="card" style="margin-top:14px" id="ritmo">
  <h3>Ritmo de envío</h3>
  <p class="muted small" style="margin-bottom:10px">Cuántos mensajes salen y a qué horas. Vale para todo: saludos, envíos masivos e invitaciones a contactos (comparten el mismo tope diario).
    <?php if ($cupo): ?>Hoy van <b><?= num($cupo['enviados_hoy']) ?></b> enviados; quedan <b><?= num($cupo['disponible']) ?></b> antes del tope.<?php endif; ?></p>
  <?php if (!$edita): ?>
  <p><b><?= e(wa_ritmo_texto(\Core\Database::conexion())) ?>.</b></p>
  <?php else: ?>
  <form method="post" action="<?= url('whatsapp/guardarritmo') ?>" class="form-grid" id="formRitmo">
    <?= \Core\Csrf::campo() ?>
    <input type="hidden" name="volver" value="<?= e($volver ?? 'whatsapp/configuracion') ?>">
    <label class="field"><span>Mensajes por minuto</span>
      <input type="number" name="por_minuto" min="1" max="60" required value="<?= (int)$ritmo['por_minuto'] ?>"></label>
    <label class="field"><span>Tope diario (mensajes por día)</span>
      <input type="number" name="tope" min="1" max="100000" required value="<?= (int)$ritmo['tope'] ?>"></label>
    <label class="field"><span>Desde</span>
      <select name="inicio"><?php for ($h = 0; $h <= 23; $h++): ?><option value="<?= $h ?>" <?= $h === (int)$ritmo['inicio'] ? 'selected' : '' ?>><?= e(wa_hora_texto($h)) ?></option><?php endfor; ?></select></label>
    <label class="field"><span>Hasta</span>
      <select name="fin"><?php for ($h = 1; $h <= 24; $h++): ?><option value="<?= $h ?>" <?= $h === (int)$ritmo['fin'] ? 'selected' : '' ?>><?= e(wa_hora_texto($h)) ?></option><?php endfor; ?></select></label>
    <div class="full form-actions" style="justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
      <span class="small" id="ritmoCalculo"></span>
      <button class="btn btn-primary" type="submit">Guardar ritmo</button>
    </div>
  </form>
  <p class="aviso-legal small" style="margin-top:12px">⚠️ <b>Meta también pone un límite:</b> a cuántas personas distintas le puede escribir tu número en 24 horas
    (TIER_250 = 250, TIER_1K = 1.000, TIER_2K = 2.000, TIER_10K = 10.000). Lo que pase de ese límite, Meta lo rechaza; míralo con <b>Probar conexión con Meta</b>.
    Para que salgan parejos (por ejemplo, de a 4 cada minuto), el cron de cPanel debe correr <b>cada minuto</b>; si corre cada 5 minutos, salen de a 20 cada 5 minutos.</p>
  <?php endif; ?>
</section>
<?php if ($edita): ?>
<script>
(function () {
  const f = document.getElementById('formRitmo'), out = document.getElementById('ritmoCalculo');
  const fmt = n => Number(n).toLocaleString('es-CO');
  function calcular() {
    const pm = +f.por_minuto.value || 0, tope = +f.tope.value || 0, horas = Math.max(0, (+f.fin.value) - (+f.inicio.value));
    const posibles = pm * 60 * horas;
    out.innerHTML = `Con ${fmt(pm)} por minuto salen <b>${fmt(pm * 60)} por hora</b>: hasta <b>${fmt(Math.min(posibles, tope))} al día</b>`
      + (posibles > tope ? ` (llega al tope de ${fmt(tope)} hacia las ${Math.min(24, +f.inicio.value + Math.ceil(tope / Math.max(1, pm * 60)))}:00)` : ` en ${horas} horas`) + '.';
  }
  f.addEventListener('input', calcular); f.addEventListener('change', calcular); calcular();
})();
</script>
<?php endif; ?>
