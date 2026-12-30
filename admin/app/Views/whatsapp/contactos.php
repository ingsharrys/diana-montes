<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php if (!$listo): ?>
  <div class="activar-red" style="margin-top:14px"><span class="ar-ico">📇</span><span class="ar-txt"><b>Los contactos por invitar aún no están activos</b>
    La dirección debe pulsar "Actualizar plataforma" en la Vista rápida.</span></div>
<?php return; endif; ?>

<?php
require __DIR__ . '/_bases_piezas.php';
$r = $resumen;
$pct = fn($a, $b) => $b ? round($a * 100 / $b) : 0;
$etiquetaEstado = function (array $c): string {
    if ($c['registrado_at']) return '<span class="tag tag-green small">Se unió a la red</span>';
    if ($c['baja_at']) return '<span class="tag tag-grey small">Se dio de baja</span>';
    if ($c['respuesta'] === 'si') return '<span class="tag tag-green small">Dijo Sí</span>' . ($c['registrado_at'] ? '' : '<br><span class="muted small">aún no completa el chat</span>');
    if ($c['respuesta'] === 'no') return '<span class="tag tag-grey small">Dijo No</span>';
    $color = ['pendiente' => 'tag-grey', 'en_cola' => 'tag-gold', 'enviado' => 'tag-blue', 'entregado' => 'tag-blue', 'leido' => 'tag-blue', 'error' => 'tag-red'][$c['envio_estado']] ?? 'tag-grey';
    return '<span class="tag ' . $color . ' small">' . e(WA_CONTACTO_ESTADOS[$c['envio_estado']] ?? $c['envio_estado']) . '</span>'
         . ($c['envio_estado'] === 'error' && $c['error_detalle'] ? '<br><span class="small" style="color:var(--bad)">' . e(wa_error_en_corto($c['error_codigo'] ?? null, $c['error_detalle'])) . '</span>' : '');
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

<?php /* ---------- Envíos en vivo: se actualiza solo cada 5 segundos ---------- */ ?>
<section class="card vivo" id="envivo" style="margin-top:14px">
  <div class="vivo-cab">
    <h3>📡 Envíos en vivo <span class="vivo-punto" aria-hidden="true"></span></h3>
    <span class="muted small" id="vHora">Cargando…</span>
  </div>
  <p class="vivo-estado" id="vEstado" role="status">Leyendo el estado de los envíos…</p>
  <div class="vivo-kpis">
    <div><b id="vEnviados">–</b><span>enviados hoy</span></div>
    <div><b id="vEntregados">–</b><span>entregados hoy</span></div>
    <div><b id="vErrores">–</b><span>con error hoy</span></div>
    <div><b id="vCola">–</b><span>en cola</span></div>
    <div><b id="vQuedan">–</b><span>quedan hoy por el tope</span></div>
  </div>
  <div class="progreso" title="Invitaciones enviadas de todas las que se pusieron en cola"><i id="vBarra" style="width:0"></i></div>
  <p class="small muted" id="vEta"></p>
  <?php if ($edita): ?>
  <label class="vivo-auto"><input type="checkbox" id="vAuto">
    <span><b>Enviar desde esta página</b> mientras esté abierta: una vuelta cada minuto, al mismo ritmo. Úsalo si el cron de cPanel no está corriendo cada minuto.</span></label>
  <?php endif; ?>
  <div class="tbl-wrap" style="margin-top:10px">
    <table class="cola vivo-tabla">
      <thead><tr><th>Hora</th><th>Para</th><th>Estado</th></tr></thead>
      <tbody id="vFeed"><tr><td colspan="3" class="muted small">Cargando…</td></tr></tbody>
    </table>
  </div>
</section>
<style>
.vivo-cab{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.vivo-punto{display:inline-block;width:9px;height:9px;border-radius:50%;background:var(--ok);margin-left:4px;vertical-align:middle;animation:vivoLatido 1.6s infinite}
@keyframes vivoLatido{0%{box-shadow:0 0 0 0 rgba(46,158,91,.5)}70%{box-shadow:0 0 0 8px rgba(46,158,91,0)}100%{box-shadow:0 0 0 0 rgba(46,158,91,0)}}
.vivo-estado{margin:10px 0;padding:9px 12px;border-radius:10px;font-size:13.5px;line-height:1.5;background:#F4F2FA}
.vivo-estado.bien{background:#EAF7EF;color:#1D6B3C}.vivo-estado.medio{background:#FFF6E0;color:#8A5A00}.vivo-estado.mal{background:#FDECEB;color:#A2302A}
.vivo-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin:6px 0 10px}
.vivo-kpis div{background:#FAF9FD;border:1px solid var(--line);border-radius:12px;padding:10px 12px;min-width:0}
.vivo-kpis b{display:block;font-family:var(--head);font-size:22px;line-height:1.1}
.vivo-kpis span{font-size:11.5px;color:var(--muted)}
.vivo-auto{display:flex;gap:9px;align-items:flex-start;margin-top:8px;padding:10px 12px;border:1.5px dashed #D9CCF8;border-radius:12px;font-size:13px;line-height:1.45;cursor:pointer}
.vivo-auto input{margin-top:3px;width:18px;height:18px;flex:none}
.vivo-auto.activo{border-style:solid;border-color:var(--violeta);background:var(--violeta-soft)}
.vivo-tabla td{vertical-align:top}
.vivo-fila{cursor:pointer}.vivo-fila:hover td{background:#FAF8FF}
.vivo-extracto{display:block;font-size:12px;color:#5B5670;font-style:italic;margin-top:3px;line-height:1.4}
.vivo-ver{color:var(--violeta);font-weight:600}
.vivo-tabla tr.nuevo td{animation:vivoNuevo 2.5s ease-out}
@keyframes vivoNuevo{from{background:#FFF3C4}to{background:transparent}}
@media (max-width:760px){.vivo-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.vivo-kpis div:last-child{grid-column:1/-1}}
</style>
<script>
(function () {
  const URL_P = <?= json_encode(url('whatsapp/progreso')) ?>, URL_V = <?= json_encode(url('whatsapp/enviarvuelta')) ?>;
  const CSRF = <?= json_encode(\Core\Csrf::token()) ?>;
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n || 0).toLocaleString('es-CO');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const hace = s => s < 60 ? `hace ${s} s` : s < 3600 ? `hace ${Math.round(s / 60)} min` : `hace ${Math.floor(s / 3600)} h ${Math.round((s % 3600) / 60)} min`;
  const ESTADOS = { en_cola: ['En cola', 'tag-gold'], pendiente: ['En cola', 'tag-gold'], enviado: ['Enviado', 'tag-blue'], entregado: ['Entregado', 'tag-blue'],
                    leido: ['Leído', 'tag-green'], error: ['Con error', 'tag-red'], omitido: ['Omitido', 'tag-grey'] };
  const consejo = t => <?= json_encode($edita) ?> ? ' ' + t : '';   // qué hacer: solo a quien lo puede hacer
  let vistos = null, aviso = '';

  function estado(texto, clase) { const e = $('vEstado'); e.textContent = texto; e.className = 'vivo-estado ' + (clase || ''); }

  function pintar(r) {
    $('vHora').textContent = 'Actualizado a las ' + r.hora;
    $('vEnviados').textContent = fmt(r.enviados_hoy);
    $('vEntregados').textContent = fmt(r.contactos.entregados_hoy);
    $('vErrores').textContent = fmt(r.errores_hoy);
    $('vCola').textContent = fmt(r.en_cola);
    $('vQuedan').textContent = fmt(r.quedan_hoy);
    const total = r.contactos.enviados_total + r.contactos.en_cola;
    $('vBarra').style.width = (total ? Math.round(r.contactos.enviados_total * 100 / total) : 0) + '%';
    const pm = r.ritmo.por_minuto;
    if (r.en_cola) {
      const min = r.minutos_restantes, h = Math.floor(min / 60), m = min % 60;
      $('vEta').textContent = `Faltan ${fmt(r.en_cola)}: a ${pm} por minuto son unas ${h ? h + ' h ' : ''}${m} min de envío`
        + (r.dias_restantes > 1 ? ` (≈ ${r.dias_restantes} días con el horario y el tope actuales).` : '.') + ' ' + r.texto_ritmo + '.';
    } else $('vEta').textContent = r.texto_ritmo + '.';
    if (r.en_pausa) $('vEta').textContent += ` ⏸ ${fmt(r.en_pausa)} ${r.en_pausa === 1 ? 'mensaje' : 'mensajes'} de envíos masivos en pausa: se reanudan en la pestaña Mensajes masivos.`;

    // ¿Está saliendo? (la última vuelta que envió algo)
    const s = r.hace_vuelta;
    if (r.detenido) estado('⛔ Se detuvo: ' + r.detenido, 'mal');
    else if (!r.en_horario) estado('⏸ Fuera del horario de envío. ' + r.texto_ritmo + '.', '');
    else if (!r.en_cola && r.en_pausa) estado('⏸ No está saliendo nada: lo que falta es de envíos masivos en pausa.', '');
    else if (!r.en_cola) estado('✅ No hay mensajes en cola: todo lo que se puso en cola ya salió.', 'bien');
    else if (!r.quedan_hoy) estado('⛔ Se alcanzó el tope diario: lo que falta sale mañana.' + consejo('Puedes subir el tope en Ritmo de envío.'), 'mal');
    else if (s === null) estado('🔴 Todavía no ha corrido ninguna vuelta de envío.' + consejo('Pon el cron de cPanel a correr cada minuto, o activa «Enviar desde esta página».'), 'mal');
    else if (s <= 90) estado(`🟢 Enviando: la última vuelta fue ${hace(s)}` + (r.ultima_vuelta ? ` (${r.ultima_vuelta.enviados} enviados${r.ultima_vuelta.errores ? ', ' + r.ultima_vuelta.errores + ' con error' : ''})` : '') + `. Salen ${pm} por minuto.`, 'bien');
    else if (s <= 330) estado(`🟡 La última vuelta fue ${hace(s)}: parece que el cron corre cada 5 minutos (salen de a ${pm * 5}).` + consejo('Ponlo cada minuto para que salgan parejos, o activa «Enviar desde esta página».'), 'medio');
    else estado(`🔴 No ha salido nada ${hace(s)}: el cron no está corriendo.` + consejo('En cPanel › Trabajos de cron ponlo «Una vez por minuto», o activa «Enviar desde esta página».'), 'mal');
    if (aviso) $('vEstado').textContent += ' · ' + aviso;

    // Últimos mensajes (los nuevos se iluminan un momento)
    const clave = f => f.tipo + f.tel + f.hora + f.estado;
    $('vFeed').innerHTML = r.feed.length ? r.feed.map(f => {
      const [txt, color] = ESTADOS[f.estado] || [f.estado, 'tag-grey'];
      const nuevo = vistos && !vistos.has(clave(f));
      return `<tr class="vivo-fila${nuevo ? ' nuevo' : ''}" data-ver-tipo="${esc(f.clave)}" data-ver-id="${f.id}" title="Ver cómo le llegó"><td class="small">${esc(f.hora)}<br><span class="muted">${hace(f.hace)}</span></td>`
        + `<td><b>${esc(f.nombre)}</b><br><span class="muted small">${esc(f.tel)} · ${esc(f.tipo)}</span>`
        + `${f.extracto ? `<span class="vivo-extracto">«${esc(f.extracto)}»</span>` : ''}</td>`
        + `<td><span class="tag ${color} small">${txt}</span>${f.estado === 'error' && f.detalle ? `<br><span class="small" style="color:var(--bad)">${esc(f.detalle)}</span>` : ''}`
        + `<br><span class="small vivo-ver">👁 Ver mensaje</span></td></tr>`;
    }).join('') : '<tr><td colspan="3" class="muted small">Aún no ha salido ningún mensaje.</td></tr>';
    vistos = new Set(r.feed.map(clave));
  }

  async function actualizar() {
    if (document.hidden) return;
    try {
      const r = await (await fetch(URL_P, { credentials: 'same-origin', cache: 'no-store' })).json();
      if (r.ok) pintar(r); else estado('WhatsApp no está activo todavía.', 'mal');
    } catch (e) { estado('No pude leer el estado (¿sin conexión?). Lo intento de nuevo en unos segundos.', 'medio'); }
  }
  actualizar();
  setInterval(actualizar, 5000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) actualizar(); });

  // "Enviar desde esta página": una vuelta cada minuto mientras la casilla esté marcada
  const auto = $('vAuto');
  if (!auto) return;
  let reloj = null;
  async function vuelta() {
    try {
      const fd = new URLSearchParams({ _csrf: CSRF });
      const r = await (await fetch(URL_V, { method: 'POST', body: fd, credentials: 'same-origin' })).json();
      aviso = r.ok ? `Desde esta página: ${r.enviados} enviados${r.errores ? ', ' + r.errores + ' con error' : ''}` + (r.detenido ? ' (' + r.detenido + ')' : '') : r.msg;
    } catch (e) { aviso = 'No se pudo enviar desde la página (¿sin conexión?).'; }
    actualizar();
  }
  auto.addEventListener('change', () => {
    auto.closest('.vivo-auto').classList.toggle('activo', auto.checked);
    clearInterval(reloj);
    if (auto.checked) { vuelta(); reloj = setInterval(vuelta, 60000); } else { aviso = ''; actualizar(); }
  });
  window.addEventListener('beforeunload', e => { if (auto.checked) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>

<p class="aviso-legal" style="margin-top:14px">⚖️ Estas personas <b>no son parte de la red</b>: solo entran cuando responden <b>Sí</b> y completan el chat de registro, donde autorizan el tratamiento de sus datos.
  Escríbeles solo si la campaña tiene cómo demostrar que aceptaron ser contactadas (Ley 1581 de 2012 y política de WhatsApp: Meta exige ese permiso).
  Envía por tandas: si muchos bloquean o reportan el número, Meta baja su calidad y limita los envíos. Quien responda <b>SALIR</b> no vuelve a recibir mensajes
  y quien escriba <b>ELIMINAR MIS DATOS</b> se borra de la lista.</p>

<?php if ($importe): $i = $importe; ?>
<section class="card" style="margin-top:14px;border-left:4px solid var(<?= $i['nuevos'] ? '--ok' : '--warn' ?>)" id="resultado">
  <h3>Qué pasó con tu archivo · base «<?= e($i['lista']) ?>»</h3>
  <p style="line-height:1.7"><?= e($textoCarga($i)) ?>.<?php if ($i['con_barrio']): ?> <span class="muted small">A <?= num($i['con_barrio']) ?> se les reconoció el barrio o la vereda.</span><?php endif; ?></p>
  <?php if ($basesListo): $noEntraron = $i['filas'] - $i['nuevos']; ?>
  <div class="base-escribir">
    <a class="btn btn-primary btn-mini" href="<?= e(url_con('whatsapp/base', ['b' => $i['lista']])) ?>">Ver esta base</a>
    <?php if ($noEntraron > 0): ?><a class="btn btn-ghost btn-mini" href="<?= e(url_con('whatsapp/base', ['b' => $i['lista'], 'f' => 'fuera'])) ?>#lista"><?= $noEntraron === 1 ? 'Ver la fila que no entró' : 'Ver las ' . num($noEntraron) . ' filas que no entraron' ?></a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($edita):
  $b = $borrador;
  $plListas = array_values(array_filter($plantillas, fn($p) => !$p['falta_archivo']));   // las que ya se pueden enviar
  // Plantilla que sale elegida: la que se acaba de usar o de subirle archivo; si no, la de "Conversemos"
  $elegidaId = 0;
  foreach ($plantillas as $p) if ((int)$p['id'] === $elegida) $elegidaId = $elegida;
  if (!$elegidaId) foreach ($plListas as $p) if ($p['nombre'] === CONV_PLANTILLA) $elegidaId = (int)$p['id'];
  // Datos de cada plantilla para la vista previa
  $mapaPl = [];
  foreach ($plantillas as $p) {
      $x = json_decode((string)($p['extras'] ?? ''), true) ?: [];
      $campos = array_values(array_filter(array_map('trim', explode(',', (string)$p['variables']))));
      $mapaPl[(int)$p['id']] = [
          'nombre'     => $p['nombre'],
          'cuerpo'     => (string)$p['cuerpo'],
          'vars'       => array_map(fn($c) => WA_VARIABLES[$c] ?? $c, $campos),
          'encabezado' => (string)($x['encabezado'] ?? ''),
          'pie'        => (string)($x['pie'] ?? ''),
          'botones'    => array_values(array_map(fn($bt) => ['tipo' => (string)($bt['tipo'] ?? ''), 'texto' => (string)($bt['texto'] ?? '')], (array)($x['botones'] ?? []))),
          'media'      => wa_media_de_plantilla($x),
          'subir'      => url('whatsapp/mediaplantilla/' . (int)$p['id']),
      ];
  }
  $colaUna = count($colaPl) === 1 ? (string)$colaPl[0]['plantilla'] : null;   // la cola entera va con una sola plantilla
  // Desde Mis bases se llega con una base ya elegida: si ya no está, hay que elegir otra (nunca queda "Todas" sin querer)
  $porBase = array_column($listas, 'por_enviar', 'lista');
  $invitarFalta = $invitarA !== '' && !isset($porBase[$invitarA]);
  $deEsaBase = min(50000, (int)($porBase[$invitarA] ?? 0));
?>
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
      <label class="field"><span>Base</span><input name="lista" maxlength="80" list="listas-contactos" value="<?= e($b['lista'] ?? 'Agregados a mano') ?>">
        <datalist id="listas-contactos"><?php foreach ($listas as $l): ?><option value="<?= e($l['lista']) ?>"><?php endforeach; ?></datalist></label>
      <label class="full small"><input type="checkbox" name="autorizacion" value="1" required> Confirmo que esta persona <b>autorizó que la campaña la contacte</b> por WhatsApp.</label>
      <?php if ($plListas): ?>
      <label class="full small" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <input type="checkbox" name="invitar" value="1" <?= !$b || !empty($b['invitar']) ? 'checked' : '' ?>> Enviarle la invitación de una vez con
        <select name="plantilla_id" style="border:1.5px solid var(--line);border-radius:9px;padding:6px 8px"><?php foreach ($plListas as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= $p['nombre'] === CONV_PLANTILLA ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?></select>
      </label>
      <?php endif; ?>
      <div class="full form-actions"><button class="btn btn-primary" type="submit">+ Agregar contacto</button></div>
    </div>
  </form>
</section>

<div class="grid g2" style="margin-top:14px">
  <section class="card card-form" id="subir">
    <h3>1. Subir una base de contactos</h3>
    <p class="muted small" style="margin-bottom:10px;line-height:1.6">Excel (.xlsx) o CSV. La primera fila debe tener los títulos: <b>Nombre</b> y <b>Celular</b> son obligatorios
      (también sirven en inglés: <b>Name</b> y <b>Phone</b>); además se leen <b>Cédula</b>, <b>Ubicación</b> (barrio o vereda), <b>Dirección</b> y <b>Zona de origen</b> (urbana o rural). Un contacto por celular.</p>
    <form method="post" action="<?= url('whatsapp/importarcontactos') ?>" enctype="multipart/form-data">
      <?= \Core\Csrf::campo() ?>
      <div class="form-grid">
        <label class="field full"><span>Archivo</span><input type="file" name="archivo" accept=".xlsx,.csv" required></label>
        <label class="field full"><span>Nombre de la base</span><input name="lista" maxlength="80" list="listas-contactos" placeholder="ej. Garzón diciembre" autocomplete="off">
          <small class="muted" style="display:block;margin-top:4px;line-height:1.4">Si escribes el nombre de una base que ya tienes, los contactos nuevos se suman a ella.</small></label>
        <label class="full small"><input type="checkbox" name="autorizacion" value="1" required>
          Confirmo que estas personas <b>autorizaron que la campaña las contacte</b> por WhatsApp.</label>
        <div class="full form-actions"><button class="btn btn-primary" type="submit">Importar contactos</button></div>
      </div>
    </form>
    <?php if ($listas && $basesListo): ?>
    <div class="bases-mini">
      <div class="bases-cab"><h3>Tus bases</h3><a class="btn btn-ghost btn-mini" href="<?= url('whatsapp/bases') ?>"><?= count($listas) > 1 ? 'Verlas, unirlas y depurarlas' : 'Ver y depurar' ?></a></div>
      <ul>
        <?php foreach (array_slice($listas, 0, 6) as $l): ?>
        <li><a href="<?= e(url_con('whatsapp/base', ['b' => $l['lista']])) ?>"><?= e($l['lista']) ?></a>
          <span class="muted small"><?= $nContactos((int)$l['total']) ?><?= (int)$l['por_enviar'] ? ' · ' . num((int)$l['por_enviar']) . ' por invitar' : '' ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if (count($listas) > 6): ?><p class="small"><a href="<?= url('whatsapp/bases') ?>">Ver las <?= count($listas) ?> bases</a></p><?php endif; ?>
    </div>
    <?php endif; ?>
  </section>

  <section class="card card-form" id="invitar">
    <h3>2. Invitar por WhatsApp</h3>
    <?php if (!$plantillas): ?>
      <p class="small" style="line-height:1.6">No hay plantillas aprobadas que se puedan enviar a contactos. Deben usar solo el <b>nombre</b> o el <b>barrio</b>
        (por ejemplo <code><?= e(CONV_PLANTILLA) ?></code> con <code>{{1}}</code> = Primer nombre). Revísalo en la pestaña Plantillas.</p>
    <?php else: ?>
    <p class="muted small" style="margin-bottom:10px;line-height:1.6">Quien toque <b>Sí</b> recibe solo el botón <b>“Quiero conocerte”</b> al chat de registro, que ya trae su nombre y su barrio.</p>
    <p class="small" style="margin-bottom:10px;line-height:1.6;background:var(--violeta-soft);border-radius:10px;padding:8px 11px">⏱ <b><?= e(wa_ritmo_texto(\Core\Database::conexion())) ?></b>
      (compartido con la red; hoy quedan <?= num($cupo['disponible']) ?>).<?= $r['en_cola'] ? ' Ahora hay <b>' . num($r['en_cola']) . '</b> en cola.' : '' ?>
      <a href="#ritmo">Cambiar el ritmo</a></p>
    <?php if ($r['en_cola']): ?>
    <div class="inv-cola">
      <span>📬 <b><?= num($r['en_cola']) ?></b> <?= $r['en_cola'] === 1 ? 'invitación en cola sale' : 'invitaciones en cola salen' ?> con
        <?= implode(', ', array_map(fn($c) => '<b>«' . e((string)$c['plantilla']) . '»</b>' . (count($colaPl) > 1 ? ' (' . num((int)$c['n']) . ')' : ''), $colaPl)) ?>.</span>
      <span class="muted">Para que las que faltan lleguen con otra (por ejemplo, una con imagen), elígela abajo en <b>Plantilla</b> y pulsa <b>🔁 Cambiar la cola a esta plantilla</b>.</span>
    </div>
    <?php endif; ?>
    <form method="post" action="<?= url('whatsapp/invitarcontactos') ?>" id="formInvitar">
      <?= \Core\Csrf::campo() ?>
      <div class="form-grid">
        <label class="field full"><span>Plantilla</span>
          <select name="plantilla_id" id="invPlantilla"><?php foreach ($plantillas as $p): $md = wa_media_de_plantilla($p['extras'] ?? null); ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $elegidaId ? 'selected' : '' ?>><?= e($p['nombre']) ?><?= $md ? ($md['formato'] === 'VIDEO' ? ' · 🎬 con video' : ' · 🖼 con imagen') : '' ?><?= $p['falta_archivo'] ? ' (falta subir ' . ($md['formato'] === 'VIDEO' ? 'el video' : 'la imagen') . ')' : '' ?></option><?php endforeach; ?></select></label>
        <div class="full inv-previa">
          <span class="field-titulo">Así le llega <span class="muted small">(lo resaltado es el dato de cada persona)</span></span>
          <div class="wa-chat"><div class="wa-burbuja" id="invPrevia"></div></div>
          <div class="inv-archivo" id="invArchivo" hidden>
            <label class="btn btn-ghost btn-mini" style="cursor:pointer">📎 <span id="invArchivoTxt">Subir la imagen</span>
              <input type="file" name="archivo" form="formArchivoPl" id="invArchivoInput" hidden></label>
            <span class="small muted" id="invArchivoNota"></span>
          </div>
        </div>
        <label class="field"><span>Base</span>
          <select name="lista" <?= $invitarFalta ? 'required' : '' ?>><?php if ($invitarFalta): ?><option value="" selected disabled>Elige la base…</option><?php else: ?><option value="">Todas tus bases</option><?php endif; ?><?php foreach ($listas as $l): ?>
            <option value="<?= e($l['lista']) ?>" <?= $l['lista'] === $invitarA ? 'selected' : '' ?>><?= e($l['lista']) ?> (<?= num((int)$l['por_enviar']) ?> por invitar)</option><?php endforeach; ?></select></label>
        <label class="field"><span>Zona</span>
          <select name="zona_tipo"><option value="">Urbana y rural</option><option value="urbana">Solo urbana</option><option value="rural">Solo rural</option></select></label>
        <label class="field"><span>Cuántos poner en cola</span><input type="number" name="cantidad" min="1" max="50000" value="<?= $deEsaBase ?: max(1, min(200, (int)$r['por_enviar'] ?: 200)) ?>">
          <small class="muted" style="display:block;margin-top:4px;line-height:1.4">No es un límite de envío: es cuántos contactos entran a la cola con este clic (hasta 50.000). Salen solos al ritmo de envío.</small></label>
        <p class="full small inv-aviso" id="invAviso" hidden></p>
        <div class="full form-actions inv-acciones">
          <?php if ($r['en_cola']): ?>
          <button class="btn btn-ghost" type="submit" id="invCambiar" formaction="<?= url('whatsapp/cambiarplantillacola') ?>" formnovalidate>🔁 Cambiar la cola a esta plantilla</button>
          <?php endif; ?>
          <button class="btn btn-primary" type="submit" id="invPoner" <?= $configurado ? '' : 'disabled' ?>>📣 Poner en cola</button>
        </div>
      </div>
    </form>
    <?php /* La imagen o el video se sube en su propio formulario (el input de arriba está atado a este con form="…") */ ?>
    <form method="post" id="formArchivoPl" enctype="multipart/form-data" hidden>
      <?= \Core\Csrf::campo() ?><input type="hidden" name="volver" value="contactos">
    </form>
    <?php if ($r['en_cola']): ?>
      <form method="post" action="<?= url('whatsapp/cancelarcontactos') ?>" style="margin-top:8px" onsubmit="return confirm('¿Sacar de la cola las <?= (int)$r['en_cola'] ?> invitaciones que no han salido?')">
        <?= \Core\Csrf::campo() ?><button class="btn btn-ghost btn-mini txt-peligro" type="submit">Cancelar las <?= num($r['en_cola']) ?> en cola</button></form>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($ocultas): ?>
    <details class="inv-ocultas">
      <summary>¿No ves una plantilla en la lista?</summary>
      <ul>
        <?php foreach ($ocultas as $motivo => $nombres): ?>
        <li><b><?= e(implode(', ', $nombres)) ?></b>: <?= e($motivo) ?>.</li>
        <?php endforeach; ?>
      </ul>
      <p class="muted small">Aquí salen las plantillas aprobadas que usan el nombre o el barrio de la persona (o ningún dato). Una con imagen o video sale aunque le falte el archivo, para que lo subas aquí mismo.</p>
    </details>
    <?php endif; ?>
  </section>
</div>
<style>
.inv-cola{display:flex;flex-direction:column;gap:4px;margin:0 0 12px;padding:10px 12px;border:1.5px solid #F1D58A;background:#FFF8E6;border-radius:12px;font-size:13.5px;line-height:1.5}
.inv-previa .wa-chat{margin-top:4px}
.inv-previa .wa-media{display:block;width:100%;max-height:220px;object-fit:cover;border-radius:6px;margin:-2px 0 6px;background:#E3DED6}
.inv-previa .wa-media-vacia{display:grid;place-items:center;height:110px;color:#8A5A00;font-size:13px;background:#FFF3D6;border:1.5px dashed #E8C66A}
.inv-archivo{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:8px}
.inv-aviso{margin:0;padding:8px 11px;border-radius:10px;background:#FFF3D6;color:#8A5A00;line-height:1.5}
.inv-aviso.suave{padding:0;background:none;color:var(--muted)}
.inv-acciones{gap:8px;flex-wrap:wrap}
.inv-ocultas{margin-top:12px;font-size:13px;line-height:1.55}
.inv-ocultas summary{cursor:pointer;color:var(--violeta);font-weight:600}
.inv-ocultas ul{margin:8px 0 6px 18px;padding:0}
.inv-ocultas li{margin-bottom:4px}
</style>
<?php if ($plantillas): ?>
<script>
(function () {
  const PL = <?= json_encode($mapaPl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}' ?>;
  const COLA = <?= json_encode($colaUna, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?: 'null' ?>, EN_COLA = <?= (int)$r['en_cola'] ?>, CONFIGURADO = <?= $configurado ? 'true' : 'false' ?>;
  const LIMITE = <?= (int)wa_limite_subida() ?>;   // lo que deja subir el servidor (bytes)
  const MEDIA = <?= json_encode(array_map(fn($m) => ['mb' => $m[2], 'tipos' => implode(',', array_keys($m[1]))], WA_MEDIA)) ?>;
  const $ = id => document.getElementById(id);
  const sel = $('invPlantilla'), poner = $('invPoner'), cambiar = $('invCambiar'), aviso = $('invAviso');
  const input = $('invArchivoInput'), formArchivo = $('formArchivoPl');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // *negrita*, _cursiva_ y ~tachado~ como en WhatsApp
  const wa = s => s.replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/(^|[\s(])_([^_\n]+)_/g, '$1<i>$2</i>').replace(/~([^~\n]+)~/g, '<s>$1</s>');
  const ICONO = { URL: '↗ ', PHONE_NUMBER: '☎ ' };
  const mb = b => (b / 1048576).toLocaleString('es-CO', { maximumFractionDigits: 1 });

  function pintar() {
    const p = PL[sel.value];
    if (!p) return;
    const m = p.media, video = m && m.formato === 'VIDEO';
    const medio = !m ? '' : !m.link ? `<span class="wa-media wa-media-vacia">${video ? '🎬 Falta subir el video' : '🖼 Falta subir la imagen'}</span>`
      : video ? `<video class="wa-media" src="${esc(m.link)}" controls playsinline preload="metadata"></video>` : `<img class="wa-media" src="${esc(m.link)}" alt="Imagen de la plantilla">`;
    const cuerpo = wa(esc(p.cuerpo).replace(/\{\{\s*(\d+)\s*\}\}/g, (x, n) => `<mark>${esc(p.vars[n - 1] || 'dato ' + n)}</mark>`));
    $('invPrevia').innerHTML = medio + (p.encabezado ? `<b class="wa-cab">${esc(p.encabezado)}</b>` : '') + `<div class="wa-cuerpo">${cuerpo}</div>`
      + (p.pie ? `<div class="wa-pie">${esc(p.pie)}</div>` : '')
      + (p.botones.length ? '<div class="wa-botones">' + p.botones.map(b => `<span>${ICONO[b.tipo] || '↩ '}${esc(b.texto)}</span>`).join('') + '</div>' : '');

    // Subir o cambiar la imagen o el video de esta plantilla, aquí mismo
    $('invArchivo').hidden = !m;
    if (m) {
      const cual = video ? 'el video' : 'la imagen';
      $('invArchivoTxt').textContent = (m.link ? 'Cambiar ' : 'Subir ') + cual;
      input.accept = MEDIA[m.formato].tipos;
      $('invArchivoNota').textContent = (video ? 'MP4 (H.264 con audio AAC)' : 'JPG o PNG') + ' de máximo ' + MEDIA[m.formato].mb + ' MB'
        + (LIMITE && LIMITE < MEDIA[m.formato].mb * 1048576 ? ` (tu servidor deja subir hasta ${mb(LIMITE)} MB)` : '')
        + (m.link ? '. Le llega a cada persona encima del texto.' : '.');
      formArchivo.action = p.subir;
    }

    // Sin su archivo no se puede enviar; y la cola no se "cambia" a la misma plantilla
    const falta = m && !m.link;
    poner.disabled = falta || !CONFIGURADO;
    if (cambiar) cambiar.disabled = falta || COLA === p.nombre;
    aviso.hidden = !falta && !(cambiar && COLA === p.nombre);
    aviso.classList.toggle('suave', !falta);
    aviso.textContent = falta ? `Primero sube ${video ? 'el video' : 'la imagen'} con el botón 📎: sin ${video ? 'él' : 'ella'} esta plantilla no se puede enviar.`
      : cambiar && COLA === p.nombre ? 'La cola ya sale con esta plantilla: para cambiarla, elige otra arriba.' : '';
  }

  sel.addEventListener('change', pintar);
  pintar();

  poner.addEventListener('click', e => {
    if (!confirm(`¿Poner en cola esta tanda de invitaciones con «${PL[sel.value].nombre}»? Salen solas al ritmo de envío.`)) e.preventDefault();
  });
  if (cambiar) cambiar.addEventListener('click', e => {
    const n = EN_COLA.toLocaleString('es-CO');
    if (!confirm(`¿Cambiar la plantilla de ${EN_COLA === 1 ? 'la invitación' : 'las ' + n + ' invitaciones'} en cola a «${PL[sel.value].nombre}»?\n\nLas que faltan saldrán con esta, al mismo ritmo. Las que ya salieron no cambian.`)) e.preventDefault();
  });
  input.addEventListener('change', () => {
    const f = input.files[0], p = PL[sel.value];
    if (!f || !p || !p.media) return;
    const max = MEDIA[p.media.formato].mb * 1048576;
    if (f.size > max) { alert(`WhatsApp acepta ${p.media.formato === 'VIDEO' ? 'videos' : 'imágenes'} de máximo ${MEDIA[p.media.formato].mb} MB y este archivo pesa ${mb(f.size)} MB.`); input.value = ''; return; }
    if (LIMITE && f.size > LIMITE) { alert(`Tu servidor solo deja subir archivos de hasta ${mb(LIMITE)} MB. Súbelo en cPanel › Seleccionar versión de PHP › Opciones (upload_max_filesize y post_max_size).`); input.value = ''; return; }
    $('invArchivoTxt').textContent = 'Subiendo…';
    formArchivo.submit();
  });
})();
</script>
<?php endif; ?>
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
    <tr><th>Contacto</th><th>Barrio o vereda</th><th>Base</th><th>Estado</th><th>Fechas</th></tr>
    <?php if (!$lista): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:24px">No hay contactos con esos filtros.</td></tr><?php endif; ?>
    <?php foreach ($lista as $c): ?>
    <tr>
      <td><b><?= e($c['nombre']) ?></b><br><span class="muted small"><?= e(enmascarar($c['telefono'])) ?></span></td>
      <td class="small"><?= e($c['zona_nombre'] ?: ($c['ubicacion'] ?: '—')) ?><?= $c['zona_tipo'] ? '<br><span class="muted">' . e($c['zona_tipo']) . '</span>' : '' ?></td>
      <td class="small"><?php if ($basesListo): ?><a href="<?= e(url_con('whatsapp/base', ['b' => $c['lista']])) ?>"><?= e($c['lista']) ?></a><?php else: ?><?= e($c['lista']) ?><?php endif; ?></td>
      <td><?= $etiquetaEstado($c) ?>
        <?php if ($c['plantilla'] && $c['envio_estado'] !== 'pendiente'): ?><br><button type="button" class="btn btn-ghost btn-mini ver-msg" style="margin-top:5px" data-ver-tipo="contacto" data-ver-id="<?= (int)$c['id'] ?>">👁 Ver mensaje</button><?php endif; ?></td>
      <td class="small muted"><?= $c['enviado_at'] ? 'Enviado ' . e(fecha_co($c['enviado_at'])) : 'Importado ' . e(fecha_co($c['created_at'])) ?>
        <?= $c['respondio_at'] ? '<br>Respondió ' . e(fecha_co($c['respondio_at'])) : '' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <p class="muted small nota">Se muestran los 100 más recientes. Los celulares salen ocultos.<?php if ($basesListo): ?> Para ver una base completa, entra a <a href="<?= url('whatsapp/bases') ?>">Mis bases</a>.<?php endif; ?></p>
</section>

<?php /* ---------- Cómo le llegó el mensaje a una persona (se abre desde Envíos en vivo o la lista) ---------- */ ?>
<dialog id="wmDialogo" class="wm-dialogo" aria-labelledby="wmTitulo">
  <div class="wm-cab">
    <div><b id="wmTitulo">Así le llegó</b><span class="muted small" id="wmSub"></span></div>
    <button type="button" class="wm-cerrar" aria-label="Cerrar" onclick="this.closest('dialog').close()">✕</button>
  </div>
  <div class="wm-tel">
    <div class="wm-barra"><img src="/img/diana-avatar.jpg" alt="" width="34" height="34"><div><b>Diana Montes</b><small>Cuenta de empresa</small></div></div>
    <div class="wm-chat" id="wmChat"></div>
  </div>
  <div class="wm-estado" id="wmEstado"></div>
</dialog>
<style>
.wm-dialogo{border:0;border-radius:18px;padding:14px;width:min(420px,calc(100vw - 24px));max-height:calc(100vh - 24px);box-shadow:0 24px 60px rgba(16,18,38,.35);background:var(--paper,#F6F4FB)}
.wm-dialogo::backdrop{background:rgba(20,16,40,.45)}
.wm-cab{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px}
.wm-cab b{display:block;font-size:15px}
.wm-cerrar{border:0;background:#fff;border-radius:50%;width:34px;height:34px;font-size:16px;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.12);flex:none}
.wm-tel{border-radius:16px;overflow:hidden;border:1px solid #D9D3E6}
.wm-barra{background:#008069;color:#fff;display:flex;align-items:center;gap:10px;padding:8px 12px}
.wm-barra img{width:34px;height:34px;border-radius:50%;object-fit:cover;background:#fff}
.wm-barra b{display:block;font-size:14px}.wm-barra small{display:block;font-size:11.5px;opacity:.85}
.wm-chat{padding:12px 12px 16px;min-height:160px;max-height:min(56vh,520px);overflow-y:auto;font:14px/1.42 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#111B21;
  background-color:#EFEAE2;background-image:radial-gradient(rgba(0,0,0,.045) 1px,transparent 1px);background-size:14px 14px}
.wm-fila{display:flex;margin:3px 0}.wm-fila.sale{justify-content:flex-end}
.wm-burbuja{position:relative;max-width:88%;padding:6px 8px 7px 9px;border-radius:8px;background:#fff;box-shadow:0 1px .5px rgba(11,20,26,.13);white-space:pre-wrap;overflow-wrap:anywhere}
.wm-fila.entra .wm-burbuja{border-top-left-radius:0}
.sale .wm-burbuja{background:#D9FDD3;border-top-right-radius:0}
.wm-encabezado{display:block;font-weight:700;margin-bottom:4px}
.wm-media{display:block;width:100%;max-height:260px;object-fit:cover;border-radius:6px;margin:-2px 0 6px;background:#E3DED6}
.wm-media-vacia{display:grid;place-items:center;height:110px;color:#667781;font-size:13px}
.wm-pie{display:block;font-size:12.5px;color:#667781;margin-top:5px}
.wm-hora{float:right;margin:6px 0 -4px 10px;font-size:11px;color:#667781;white-space:nowrap}
.wm-check{color:#53BDEB;letter-spacing:-3px;font-style:normal}
.wm-botones{display:flex;flex-direction:column;gap:2px;margin:2px 0 4px;max-width:88%}
.wm-botones span{background:#fff;color:#027EB5;border-radius:8px;box-shadow:0 1px .5px rgba(11,20,26,.13);padding:8px 10px;text-align:center;font-weight:500}
.wm-nota{margin:10px auto 4px;background:#FFEECD;color:#54656F;font-size:12px;text-align:center;padding:5px 10px;border-radius:8px;width:max-content;max-width:94%}
.wm-estado{margin-top:10px;font-size:13px;line-height:1.6}
.wm-estado .paso{display:inline-flex;align-items:center;gap:4px;margin-right:10px;white-space:nowrap}
.wm-estado .apagado{color:#A9A3B8}
.wm-estado .error{display:block;color:var(--bad,#D6453D);font-weight:600}
.ver-msg{white-space:nowrap}
</style>
<script>
(function () {
  const URL_M = <?= json_encode(url('whatsapp/mensaje')) ?>;
  const dlg = document.getElementById('wmDialogo');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // *negrita*, _cursiva_ y ~tachado~ como en WhatsApp
  const fmt = s => esc(s).replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/(^|[\s(])_([^_\n]+)_/g, '$1<i>$2</i>').replace(/~([^~\n]+)~/g, '<s>$1</s>');
  const ICONO = { QUICK_REPLY: '↩ ', URL: '↗ ', PHONE_NUMBER: '☎ ' };

  window.verMensaje = async function (tipo, id) {
    document.getElementById('wmTitulo').textContent = 'Cargando…';
    document.getElementById('wmSub').textContent = '';
    document.getElementById('wmChat').innerHTML = '';
    document.getElementById('wmEstado').innerHTML = '';
    if (!dlg.open) dlg.showModal();
    let r;
    try { r = await (await fetch(URL_M + (URL_M.includes('?') ? '&' : '?') + 'tipo=' + encodeURIComponent(tipo) + '&id=' + encodeURIComponent(id), { credentials: 'same-origin', cache: 'no-store' })).json(); }
    catch (e) { r = { ok: false, msg: 'No pude cargar el mensaje (¿sin conexión?).' }; }
    if (!r.ok) { document.getElementById('wmTitulo').textContent = r.msg || 'No encontré ese mensaje.'; return; }
    const enCola = r.estado === 'en_cola' || r.estado === 'pendiente';
    document.getElementById('wmTitulo').textContent = (enCola ? 'Así le va a llegar a ' : 'Así le llegó a ') + r.nombre;
    document.getElementById('wmSub').textContent = r.tel + ' · plantilla ' + r.plantilla;
    const m = r.mensaje, t = r.tiempos;
    const hora = (t.enviado || '').split(' ').slice(1).join(' ') || '';
    const medio = !m.media ? '' : !m.media.link ? `<span class="wm-media wm-media-vacia">${m.media.formato === 'VIDEO' ? '🎬 Falta el video' : '🖼 Falta la imagen'}</span>`
      : m.media.formato === 'VIDEO' ? `<video class="wm-media" src="${esc(m.media.link)}" controls playsinline preload="metadata"></video>` : `<img class="wm-media" src="${esc(m.media.link)}" alt="">`;
    let html = `<div class="wm-fila entra"><div class="wm-burbuja">${medio}${m.encabezado ? `<span class="wm-encabezado">${fmt(m.encabezado)}</span>` : ''}${fmt(m.texto)}`
      + `${m.pie ? `<span class="wm-pie">${esc(m.pie)}</span>` : ''}<span class="wm-hora">${esc(hora)}</span></div></div>`;
    if (m.botones.length) html += '<div class="wm-botones">' + m.botones.map(b => `<span>${ICONO[b.tipo] || ''}${esc(b.texto)}</span>`).join('') + '</div>';
    if (r.respuesta) html += `<div class="wm-fila sale"><div class="wm-burbuja">${esc(r.respuesta.texto)}<span class="wm-hora">${esc((r.respuesta.hora || '').split(' ').slice(1).join(' '))} <i class="wm-check">✓✓</i></span></div></div>`;
    if (r.nota) html += `<div class="wm-nota">${esc(r.nota)}</div>`;
    document.getElementById('wmChat').innerHTML = html;
    // En qué va: enviado, entregado, leído (o el error)
    const paso = (ok, icono, txt, cuando) => `<span class="paso${ok ? '' : ' apagado'}">${icono} ${txt}${cuando ? ' ' + esc(cuando) : ''}</span>`;
    document.getElementById('wmEstado').innerHTML = enCola
      ? '⏳ <b>En cola</b>: todavía no ha salido. Así se verá cuando le llegue.'
      : paso(!!t.enviado, '✓', 'Enviado', t.enviado) + paso(!!t.entregado, '✓✓', 'Entregado', t.entregado)
        + paso(!!t.leido, '<span style="color:#53BDEB">✓✓</span>', 'Leído', t.leido)
        + (r.error ? `<span class="error">⚠ No le llegó: ${esc(r.error)}</span>` : '');
  };
  document.addEventListener('click', e => {
    const x = e.target.closest('[data-ver-id]');
    if (x) { e.preventDefault(); window.verMensaje(x.dataset.verTipo, x.dataset.verId); }
  });
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });   // tocar fuera la cierra
})();
</script>
