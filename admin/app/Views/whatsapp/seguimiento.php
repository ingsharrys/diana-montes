<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php
$tz = new DateTimeZone((string)wa_cfg('WA_ZONA_HORARIA', 'America/Bogota'));
$hoy = new DateTimeImmutable('today', $tz);
$diaTxt = function (DateTimeImmutable $d) use ($hoy): string {
    $dif = (int)$hoy->diff($d)->format('%r%a');
    $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $base = $dias[(int)$d->format('w')] . ' ' . $d->format('j/m');
    return $dif === 0 ? 'Hoy · ' . $base : ($dif === 1 ? 'Mañana · ' . $base : ucfirst($base));
};
$estadoTag = [
    'pendiente' => ['En cola', 'tag-gold'], 'enviado' => ['Enviado', 'tag-blue'], 'entregado' => ['Entregado', 'tag-blue'],
    'leido' => ['Leído', 'tag-green'], 'error' => ['Error', 'tag-red'], 'omitido' => ['Omitido', 'tag-grey'],
];
$t = ['encolados' => 0, 'enviados' => 0, 'entregados' => 0, 'leidos' => 0, 'errores' => 0, 'omitidos' => 0, 'pendientes' => 0];
foreach ($porDia as $r) foreach ($t as $k => $_) $t[$k] += (int)$r[$k];
$pct = fn($a, $b) => $b ? round($a * 100 / $b) : 0;
$filtros = array_filter($f, fn($v) => $v !== '' && $v !== 0);

// ¿Está corriendo el proceso automático? (cada 5 minutos; anota una vuelta por hora aunque no haya nada)
$ultima = $cron[0]['inicio'] ?? null;
$minutos = $ultima ? (int)$cron[0]['hace_min'] : null;
?>

<?php if ($ultima === null): ?>
  <p class="alert alert-ok" style="margin-top:14px">ℹ️ El registro del proceso automático empieza con esta actualización: en la próxima hora aparecerá su primera vuelta abajo.</p>
<?php elseif ($minutos > 75): ?>
  <p class="alert alert-error" style="margin-top:14px">⚠️ El proceso automático no corre desde <b><?= e(fecha_co($ultima)) ?></b> (hace <?= num($minutos) ?> minutos).
    Sin él no se encolan los saludos ni salen los mensajes. Revisa la tarea programada (cron) en cPanel: <code>admin/cron/whatsapp.php</code> cada 5 minutos.</p>
<?php endif; ?>

<section class="card" style="margin-top:14px">
  <h3>Próximos saludos automáticos <span class="tag tag-grey small">14 días</span></h3>
  <p class="muted small" style="margin-bottom:10px">Cumpleaños, días de cada profesión y fechas especiales. Se encolan el mismo día desde las <?= e(wa_hora_texto((int)wa_cfg('WA_HORA_ENVIO', 9))) ?>; <?= e(lcfirst(wa_ritmo_texto(\Core\Database::conexion()))) ?>.
    Las fechas especiales se configuran en <a href="<?= e(url('fechas')) ?>">Fechas</a>; las demás, en <a href="<?= e(url('whatsapp/ocasiones')) ?>">Ocasiones</a>.</p>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Día</th><th>Saludo</th><th style="text-align:right">Personas</th><th>Plantilla</th><th>¿Listo?</th></tr>
    <?php if (!$proximos): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:22px">No hay saludos automáticos en los próximos 14 días.</td></tr><?php endif; ?>
    <?php $diaAnt = null; foreach ($proximos as $p): $dia = $p['fecha']->format('Y-m-d'); ?>
    <tr>
      <td class="small"><?= $dia !== $diaAnt ? '<b>' . e($diaTxt($p['fecha'])) . '</b>' : '' ?></td>
      <td><b><?= e($p['ocasion']) ?></b><?= $p['detalle'] ? '<br><span class="muted small">' . e($p['detalle']) . '</span>' : '' ?></td>
      <td style="text-align:right"><?= num($p['personas']) ?></td>
      <td class="small"><?= $p['plantilla'] ? '<code>' . e($p['plantilla']) . '</code>' : '<span class="muted">—</span>' ?></td>
      <td><?php if ($p['listo']): ?><span class="tag tag-green small">✅ Listo</span>
          <?php else: ?><span class="tag tag-red small">⚠ <?= e($p['falta']) ?></span>
            <?php if ($edita): ?><br><a class="small" href="<?= e($p['fecha_especial_id'] ? url_con('fechas', ['editar' => (int)$p['fecha_especial_id']]) . '#formulario' : url('whatsapp/ocasiones')) ?>">Arreglar</a><?php endif; ?><?php endif; ?>
          <?php if ($p['choque']): ?><br><span class="tag tag-gold small" title="Deja activo solo uno de los dos saludos">⚠ Coincide con «<?= e(implode('», «', $p['choque'])) ?>»: recibirían dos mensajes</span><?php endif; ?></td>
    </tr>
    <?php $diaAnt = $dia; endforeach; ?>
  </table>
  </div>
</section>

<section class="card" style="margin-top:16px">
  <h3>Historial de saludos enviados</h3>
  <form class="toolbar" method="get" action="<?= url('whatsapp/seguimiento') ?>" style="margin:10px 0 14px;flex-wrap:wrap">
    <?php if (defined('USE_REWRITE') && USE_REWRITE === false): ?><input type="hidden" name="url" value="whatsapp/seguimiento"><?php endif; ?>
    <label class="small">Desde <input type="date" name="desde" value="<?= e($f['desde']) ?>"></label>
    <label class="small">Hasta <input type="date" name="hasta" value="<?= e($f['hasta']) ?>"></label>
    <select name="tipo" aria-label="Tipo de saludo"><option value="">Todos los tipos</option>
      <?php foreach (WA_TIPOS_SALUDO as $k => $v): ?><option value="<?= $k ?>" <?= $f['tipo'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
    <select name="ocasion" aria-label="Ocasión"><option value="0">Todas las ocasiones</option>
      <?php foreach ($ocasiones as $o): ?><option value="<?= (int)$o['id'] ?>" <?= $f['ocasion'] === (int)$o['id'] ? 'selected' : '' ?>><?= e($o['nombre']) ?></option><?php endforeach; ?></select>
    <select name="estado" aria-label="Estado"><option value="">Todos los estados</option>
      <?php foreach ($estadoTag as $k => [$v]): ?><option value="<?= $k ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Nombre o celular…">
    <button class="btn btn-ghost btn-mini" type="submit">Filtrar</button>
    <?php if ($esDireccion): ?><a class="btn btn-ghost btn-mini" href="<?= e(url_con('whatsapp/seguimientocsv', $filtros)) ?>">⬇ Descargar CSV</a><?php endif; ?>
  </form>

  <div class="grid g4" style="margin-bottom:14px">
    <div class="card kpi"><span class="lbl">Saludos encolados</span><div class="kpi-num"><?= num($t['encolados']) ?></div>
      <span class="muted small"><?= num($t['pendientes']) ?> aún en cola</span></div>
    <div class="card kpi"><span class="lbl">Enviados</span><div class="kpi-num"><?= num($t['enviados']) ?></div>
      <span class="muted small"><?= $pct($t['entregados'], $t['enviados']) ?> % entregados</span></div>
    <div class="card kpi green"><span class="lbl">Leídos</span><div class="kpi-num"><?= num($t['leidos']) ?></div>
      <span class="muted small"><?= $pct($t['leidos'], $t['enviados']) ?> % de los enviados</span></div>
    <div class="card kpi" style="border-top-color:var(--bad)"><span class="lbl">Con error / omitidos</span><div class="kpi-num"><?= num($t['errores']) ?> / <?= num($t['omitidos']) ?></div>
      <span class="muted small">Omitidos: bajas, vencidos o sin plantilla</span></div>
  </div>

  <?php if ($porDia): ?>
  <details style="margin-bottom:14px" <?= count($porDia) <= 12 ? 'open' : '' ?>>
    <summary class="small"><b>Por día y ocasión</b> (<?= num(count($porDia)) ?> filas)</summary>
    <div class="tbl-wrap" style="margin-top:8px">
    <table class="cola">
      <tr><th>Día</th><th>Ocasión</th><th style="text-align:right">Encolados</th><th style="text-align:right">Enviados</th><th style="text-align:right">Entregados</th>
          <th style="text-align:right">Leídos</th><th style="text-align:right">Errores</th><th style="text-align:right">Omitidos</th></tr>
      <?php foreach ($porDia as $r): ?>
      <tr><td class="small"><?= e(date('d/m/Y', strtotime($r['dia']))) ?></td><td><?= e($r['ocasion']) ?></td>
        <td style="text-align:right"><?= num((int)$r['encolados']) ?></td><td style="text-align:right"><?= num((int)$r['enviados']) ?></td>
        <td style="text-align:right"><?= num((int)$r['entregados']) ?></td><td style="text-align:right"><?= num((int)$r['leidos']) ?></td>
        <td style="text-align:right"><?= (int)$r['errores'] ? '<span style="color:var(--bad)">' . num((int)$r['errores']) . '</span>' : '0' ?></td>
        <td style="text-align:right"><?= num((int)$r['omitidos']) ?></td></tr>
      <?php endforeach; ?>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Persona</th><th>Saludo</th><th>Encolado</th><th>Recorrido</th><th>Estado</th></tr>
    <?php if (!$historial['filas']): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:22px">No hay saludos con esos filtros.</td></tr><?php endif; ?>
    <?php foreach ($historial['filas'] as $m): [$et, $ec] = $estadoTag[$m['estado']] ?? [$m['estado'], 'tag-grey']; ?>
    <tr>
      <td><b><?= e($m['nombre']) ?></b><br><span class="muted small"><?= e(enmascarar($m['telefono'] ?: $m['tel_registro'])) ?></span></td>
      <td class="small"><?= e($m['ocasion']) ?><?= $m['plantilla'] ? '<br><span class="muted">' . e($m['plantilla']) . '</span>' : '' ?></td>
      <td class="small"><?= e(fecha_co($m['creado_at'])) ?></td>
      <td class="small muted"><?= $m['enviado_at'] ? 'Enviado ' . e(date('d/m g:i a', strtotime($m['enviado_at']))) : 'Sin enviar' ?>
        <?= $m['entregado_at'] ? '<br>Entregado ' . e(date('d/m g:i a', strtotime($m['entregado_at']))) : '' ?>
        <?= $m['leido_at'] ? '<br>Leído ' . e(date('d/m g:i a', strtotime($m['leido_at']))) : '' ?></td>
      <td><span class="tag <?= $ec ?> small"><?= e($et) ?></span>
        <?= $m['error_detalle'] ? '<br><span class="small" style="color:' . ($m['estado'] === 'error' ? 'var(--bad)' : 'var(--muted)') . '">' . e(($m['error_codigo'] ? '(' . $m['error_codigo'] . ') ' : '') . $m['error_detalle']) . '</span>' : '' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <p class="muted small nota"><?= $historial['total'] > count($historial['filas']) ? 'Se muestran los ' . num(count($historial['filas'])) . ' más recientes de ' . num($historial['total']) . '. Descarga el CSV para verlos todos.' : num($historial['total']) . ' saludos.' ?>
    Los celulares salen ocultos.</p>
</section>

<section class="card" style="margin-top:16px">
  <h3>Proceso automático <span class="tag tag-grey small">cada 5 minutos</span></h3>
  <p class="muted small" style="margin-bottom:10px">Se anota cada vuelta que encola o envía algo, y una por hora aunque no haya nada (así se sabe que está vivo).</p>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Hora</th><th style="text-align:right">Saludos encolados</th><th style="text-align:right">Enviados</th><th style="text-align:right">Errores</th><th>Detalle</th></tr>
    <?php if (!$cron): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:18px">Todavía no hay vueltas registradas.</td></tr><?php endif; ?>
    <?php foreach ($cron as $c): $d = json_decode((string)$c['detalle'], true) ?: [];
      $notas = array_filter([
        !empty($d['encolados_hoy']) ? implode(', ', array_map(fn($k, $v) => "$k: $v", array_keys($d['encolados_hoy']), $d['encolados_hoy'])) : '',
        is_string($d['envio'] ?? null) ? $d['envio'] : ($d['envio']['detenido'] ?? ''),
        !empty($d['contactos']['enviados']) ? 'Invitaciones a contactos: ' . $d['contactos']['enviados'] : '',
      ]); ?>
    <tr><td class="small"><?= e(fecha_co($c['inicio'])) ?></td><td style="text-align:right"><?= num((int)$c['encolados']) ?></td>
      <td style="text-align:right"><?= num((int)$c['enviados']) ?></td>
      <td style="text-align:right"><?= (int)$c['errores'] ? '<span style="color:var(--bad)">' . num((int)$c['errores']) . '</span>' : '0' ?></td>
      <td class="small muted"><?= e(implode(' · ', $notas) ?: '—') ?></td></tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>
