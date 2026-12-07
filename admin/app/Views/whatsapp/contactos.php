<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php if (!$listo): ?>
  <div class="activar-red" style="margin-top:14px"><span class="ar-ico">📇</span><span class="ar-txt"><b>Los contactos por invitar aún no están activos</b>
    La dirección debe pulsar "Actualizar plataforma" en la Vista rápida.</span></div>
<?php return; endif; ?>

<?php
$r = $resumen;
$pct = fn($a, $b) => $b ? round($a * 100 / $b) : 0;
$etiquetaEstado = function (array $c): string {
    if ($c['registrado_at']) return '<span class="tag tag-green small">Se unió a la red</span>';
    if ($c['baja_at']) return '<span class="tag tag-grey small">Se dio de baja</span>';
    if ($c['respuesta'] === 'si') return '<span class="tag tag-green small">Dijo Sí</span>' . ($c['registrado_at'] ? '' : '<br><span class="muted small">aún no completa el chat</span>');
    if ($c['respuesta'] === 'no') return '<span class="tag tag-grey small">Dijo No</span>';
    $color = ['pendiente' => 'tag-grey', 'en_cola' => 'tag-gold', 'enviado' => 'tag-blue', 'entregado' => 'tag-blue', 'leido' => 'tag-blue', 'error' => 'tag-red'][$c['envio_estado']] ?? 'tag-grey';
    return '<span class="tag ' . $color . ' small">' . e(WA_CONTACTO_ESTADOS[$c['envio_estado']] ?? $c['envio_estado']) . '</span>'
         . ($c['envio_estado'] === 'error' && $c['error_detalle'] ? '<br><span class="small" style="color:var(--bad)">' . e($c['error_detalle']) . '</span>' : '');
};
$filtrosEstado = ['' => 'Todos', 'por_enviar' => 'Por enviar', 'en_cola' => 'En cola', 'enviados' => 'Enviados', 'si' => 'Dijeron Sí',
                  'registrados' => 'Se unieron', 'no' => 'Dijeron No', 'bajas' => 'Bajas', 'errores' => 'Errores'];
?>

<div class="grid g4" style="margin-top:14px">
  <section class="card kpi"><span class="lbl">Contactos por invitar</span><div class="kpi-num"><?= num($r['total']) ?></div>
    <span class="muted small"><?= num($r['por_enviar']) ?> aún sin mensaje<?= $r['en_cola'] ? ' · ' . num($r['en_cola']) . ' en cola' : '' ?></span></section>
  <section class="card kpi"><span class="lbl">Invitaciones enviadas</span><div class="kpi-num"><?= num($r['enviados']) ?></div>
    <span class="muted small"><?= $pct($r['entregados'], $r['enviados']) ?> % entregadas · <?= $pct($r['leidos'], $r['enviados']) ?> % leídas</span></section>
  <section class="card kpi gold"><span class="lbl">Respondieron Sí</span><div class="kpi-num"><?= num($r['si']) ?></div>
    <span class="muted small"><?= $pct($r['si'], $r['enviados']) ?> % de los enviados · <?= num($r['no']) ?> dijeron No</span></section>
  <section class="card kpi green"><span class="lbl">Se unieron a la red</span><div class="kpi-num"><?= num($r['registrados']) ?></div>
    <span class="muted small"><?= $pct($r['registrados'], $r['si']) ?> % de quienes dijeron Sí · <?= num($r['bajas']) ?> bajas</span></section>
</div>

<p class="aviso-legal" style="margin-top:14px">⚖️ Estas personas <b>no son parte de la red</b>: solo entran cuando responden <b>Sí</b> y completan el chat de registro, donde autorizan el tratamiento de sus datos.
  Escríbeles solo si la campaña tiene cómo demostrar que aceptaron ser contactadas (Ley 1581 de 2012 y política de WhatsApp: Meta exige ese permiso).
  Envía por tandas: si muchos bloquean o reportan el número, Meta baja su calidad y limita los envíos. Quien responda <b>SALIR</b> no vuelve a recibir mensajes
  y quien escriba <b>ELIMINAR MIS DATOS</b> se borra de la lista.</p>

<?php if ($importe): $i = $importe; ?>
<section class="card" style="margin-top:14px;border-left:4px solid var(--ok)">
  <h3>Resultado de la importación · <?= e($i['lista']) ?></h3>
  <p class="small" style="line-height:1.8">
    <b><?= num($i['nuevos']) ?></b> contactos nuevos de <?= num($i['filas']) ?> filas
    (<?= num($i['con_barrio']) ?> con su barrio o vereda reconocido).<br>
    No se importaron: <?= num($i['repetidos']) ?> celulares repetidos en el archivo · <?= num($i['ya_existian']) ?> que ya estaban en otra lista ·
    <b><?= num($i['en_la_red']) ?> que ya son parte de la red</b> · <?= num($i['sin_celular']) ?> sin celular válido · <?= num($i['sin_nombre']) ?> sin nombre.
  </p>
</section>
<?php endif; ?>

<?php if ($esDireccion): $b = $borrador; ?>
<section class="card card-form" style="margin-top:14px" id="agregar">
  <h3>Agregar un contacto</h3>
  <p class="muted small" style="margin-bottom:10px">Para sumar personas una por una. Solo el nombre y el celular son obligatorios; con la cédula, el chat no se la vuelve a pedir.</p>
  <form method="post" action="<?= url('whatsapp/agregarcontacto') ?>" autocomplete="off">
    <?= \Core\Csrf::campo() ?>
    <div class="form-grid g3-campos">
      <label class="field"><span>Nombre completo *</span><input name="nombre" maxlength="150" required value="<?= e($b['nombre'] ?? '') ?>" placeholder="Nombres y apellidos"></label>
      <label class="field"><span>Celular (WhatsApp) *</span><input name="telefono" type="tel" data-tipo="celular" inputmode="numeric" pattern="3[0-9]{9}" title="10 dígitos, empieza por 3" required value="<?= e($b['telefono'] ?? '') ?>" placeholder="3XX XXX XXXX"></label>
      <label class="field"><span>Cédula</span><input name="documento" inputmode="numeric" maxlength="12" value="<?= e($b['documento'] ?? '') ?>" placeholder="Opcional"></label>
      <label class="field"><span>Barrio o vereda</span><select name="zona_id"><option value="0">Sin especificar</option><?= zonas_opciones($zonas, $b['zona_id'] ?? null) ?></select></label>
      <label class="field"><span>Dirección</span><input name="direccion" maxlength="200" value="<?= e($b['direccion'] ?? '') ?>" placeholder="Opcional"></label>
      <label class="field"><span>Lista</span><input name="lista" maxlength="80" list="listas-contactos" value="<?= e($b['lista'] ?? 'Agregados a mano') ?>">
        <datalist id="listas-contactos"><?php foreach ($listas as $l): ?><option value="<?= e($l['lista']) ?>"><?php endforeach; ?></datalist></label>
      <label class="full small"><input type="checkbox" name="autorizacion" value="1" required> Confirmo que esta persona <b>autorizó que la campaña la contacte</b> por WhatsApp.</label>
      <?php if ($plantillas): ?>
      <label class="full small" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <input type="checkbox" name="invitar" value="1" <?= !$b || !empty($b['invitar']) ? 'checked' : '' ?>> Enviarle la invitación de una vez con
        <select name="plantilla_id" style="border:1.5px solid var(--line);border-radius:9px;padding:6px 8px"><?php foreach ($plantillas as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= $p['nombre'] === CONV_PLANTILLA ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?></select>
      </label>
      <?php endif; ?>
      <div class="full form-actions"><button class="btn btn-primary" type="submit">+ Agregar contacto</button></div>
    </div>
  </form>
</section>

<div class="grid g2" style="margin-top:14px">
  <section class="card card-form">
    <h3>1. Subir una base de contactos</h3>
    <p class="muted small" style="margin-bottom:10px;line-height:1.6">Excel (.xlsx) o CSV. La primera fila debe tener los títulos: <b>Nombre</b> y <b>Celular</b> son obligatorios;
      también se leen <b>Cédula</b>, <b>Ubicación</b> (barrio o vereda), <b>Dirección</b> y <b>Zona de origen</b> (urbana o rural). Un contacto por celular.</p>
    <form method="post" action="<?= url('whatsapp/importarcontactos') ?>" enctype="multipart/form-data">
      <?= \Core\Csrf::campo() ?>
      <div class="form-grid">
        <label class="field full"><span>Archivo</span><input type="file" name="archivo" accept=".xlsx,.csv" required></label>
        <label class="field full"><span>Nombre de la lista</span><input name="lista" maxlength="80" placeholder="ej. Base consolidada diciembre"></label>
        <label class="full small"><input type="checkbox" name="autorizacion" value="1" required>
          Confirmo que estas personas <b>autorizaron que la campaña las contacte</b> por WhatsApp.</label>
        <div class="full form-actions"><button class="btn btn-primary" type="submit">Importar contactos</button></div>
      </div>
    </form>
  </section>

  <section class="card card-form">
    <h3>2. Invitar por WhatsApp</h3>
    <?php if (!$plantillas): ?>
      <p class="small" style="line-height:1.6">No hay plantillas aprobadas que se puedan enviar a contactos. Deben usar solo el <b>nombre</b> o el <b>barrio</b>
        (por ejemplo <code><?= e(CONV_PLANTILLA) ?></code> con <code>{{1}}</code> = Primer nombre). Revísalo en la pestaña Plantillas.</p>
    <?php else: ?>
    <p class="muted small" style="margin-bottom:10px;line-height:1.6">Quien toque <b>Sí</b> recibe solo el botón <b>“Quiero conocerte”</b> al chat de registro, que ya trae su nombre y su barrio.</p>
    <p class="small" style="margin-bottom:10px;line-height:1.6;background:var(--violeta-soft);border-radius:10px;padding:8px 11px">⏱ <b><?= e(wa_ritmo_texto(\Core\Database::conexion())) ?></b>
      (compartido con la red; hoy quedan <?= num($cupo['disponible']) ?>).<?= $r['en_cola'] ? ' Ahora hay <b>' . num($r['en_cola']) . '</b> en cola.' : '' ?>
      <?php if ($esDireccion): ?><a href="#ritmo">Cambiar el ritmo</a><?php endif; ?></p>
    <form method="post" action="<?= url('whatsapp/invitarcontactos') ?>">
      <?= \Core\Csrf::campo() ?>
      <div class="form-grid">
        <label class="field full"><span>Plantilla</span>
          <select name="plantilla_id"><?php foreach ($plantillas as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $p['nombre'] === CONV_PLANTILLA ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Lista</span>
          <select name="lista"><option value="">Todas</option><?php foreach ($listas as $l): ?>
            <option value="<?= e($l['lista']) ?>"><?= e($l['lista']) ?> (<?= num((int)$l['por_enviar']) ?> por enviar)</option><?php endforeach; ?></select></label>
        <label class="field"><span>Zona</span>
          <select name="zona_tipo"><option value="">Urbana y rural</option><option value="urbana">Solo urbana</option><option value="rural">Solo rural</option></select></label>
        <label class="field"><span>Cuántos poner en cola</span><input type="number" name="cantidad" min="1" max="50000" value="<?= max(1, min(200, (int)$r['por_enviar'] ?: 200)) ?>">
          <small class="muted" style="display:block;margin-top:4px;line-height:1.4">No es un límite de envío: es cuántos contactos entran a la cola con este clic (hasta 50.000). Salen solos al ritmo de envío.</small></label>
        <div class="full form-actions">
          <button class="btn btn-primary" type="submit" <?= $configurado ? '' : 'disabled' ?>
            onclick="return confirm('¿Poner en cola esta tanda de invitaciones? Salen solas al ritmo de envío.')">📣 Poner en cola</button>
        </div>
      </div>
    </form>
    <?php if ($r['en_cola']): ?>
      <form method="post" action="<?= url('whatsapp/cancelarcontactos') ?>" style="margin-top:8px" onsubmit="return confirm('¿Sacar de la cola las <?= (int)$r['en_cola'] ?> invitaciones que no han salido?')">
        <?= \Core\Csrf::campo() ?><button class="btn btn-ghost btn-mini txt-peligro" type="submit">Cancelar las <?= num($r['en_cola']) ?> en cola</button></form>
    <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>

<?php if ($esDireccion) { $volver = 'whatsapp/contactos'; require __DIR__ . '/_ritmo.php'; } ?>

<section class="card" style="margin-top:16px">
  <h3>Contactos</h3>
  <form class="toolbar" method="get" action="<?= url('whatsapp/contactos') ?>" style="margin:8px 0 12px">
    <?php if (defined('USE_REWRITE') && USE_REWRITE === false): ?><input type="hidden" name="url" value="whatsapp/contactos"><?php endif; ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre o celular…">
    <select name="estado" onchange="this.form.submit()" aria-label="Estado">
      <?php foreach ($filtrosEstado as $k => $t): ?><option value="<?= $k ?>" <?= $estado === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-ghost btn-mini" type="submit">Buscar</button>
  </form>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Contacto</th><th>Barrio o vereda</th><th>Lista</th><th>Estado</th><th>Fechas</th></tr>
    <?php if (!$lista): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:24px">No hay contactos con esos filtros.</td></tr><?php endif; ?>
    <?php foreach ($lista as $c): ?>
    <tr>
      <td><b><?= e($c['nombre']) ?></b><br><span class="muted small"><?= e(enmascarar($c['telefono'])) ?></span></td>
      <td class="small"><?= e($c['zona_nombre'] ?: ($c['ubicacion'] ?: '—')) ?><?= $c['zona_tipo'] ? '<br><span class="muted">' . e($c['zona_tipo']) . '</span>' : '' ?></td>
      <td class="small"><?= e($c['lista']) ?></td>
      <td><?= $etiquetaEstado($c) ?></td>
      <td class="small muted"><?= $c['enviado_at'] ? 'Enviado ' . e(fecha_co($c['enviado_at'])) : 'Importado ' . e(fecha_co($c['created_at'])) ?>
        <?= $c['respondio_at'] ? '<br>Respondió ' . e(fecha_co($c['respondio_at'])) : '' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <p class="muted small nota">Se muestran los 100 más recientes. Los celulares salen ocultos.</p>
</section>
