<?php require __DIR__ . '/_tabs.php'; ?>

<?php
$porNombre = [];
foreach ($plantillas ?? [] as $p) $porNombre[$p['nombre']] = $p;
$estados = ['APPROVED' => ['Aprobada', 'tag-green'], 'PENDING' => ['En revisión', 'tag-grey'], 'REJECTED' => ['Rechazada', 'tag-red'],
            'PAUSED' => ['Pausada', 'tag-gold'], 'DISABLED' => ['Desactivada', 'tag-red'], 'IN_APPEAL' => ['En apelación', 'tag-grey']];
$puedeCrear = wa_cfg('WA_WABA_ID') && wa_cfg('WA_TOKEN');
$consejo = fn(string $t): string => $edita ? '<br><span class="small muted">' . $t . '</span>' : '';   // qué hacer: solo a quien lo puede hacer
$catTag = function (?string $cat, ?string $pedida = null): string {
    if (!$cat) return '';
    $html = '<span class="tag ' . ($cat === 'UTILITY' ? 'tag-blue' : 'tag-gold') . ' small">' . e(WA_CATEGORIAS[$cat] ?? $cat) . '</span>';
    if ($pedida && $pedida !== $cat) $html .= '<br><span class="small" style="color:var(--warn)">Meta la cambió (pediste ' . e(WA_CATEGORIAS[$pedida] ?? $pedida) . ')</span>';
    return $html;
};
?>

<?php if ($disponible): ?>
<div class="grid g2" style="margin-top:14px">
  <section class="card">
    <h3>Plantillas de la cuenta</h3>
    <p class="muted small" style="line-height:1.6"><?php if ($edita): ?>Créalas aquí abajo con un clic: se envían a Meta, quedan <b>en revisión</b> (suele tardar minutos u horas) y luego pulsas <b>Traer plantillas de Meta</b> para ver si quedaron aprobadas y en qué categoría.<?php else: ?>Son los mensajes que Meta deja enviarle primero a una persona. Cada una pasa por la <b>revisión</b> de Meta (suele tardar minutos u horas): abajo ves cuáles están aprobadas y en qué categoría.<?php endif; ?></p>
    <?php if ($edita): ?>
    <form method="post" action="<?= url('whatsapp/sincronizar') ?>" style="margin-top:12px">
      <?= \Core\Csrf::campo() ?>
      <button class="btn btn-primary" type="submit" <?= $puedeCrear ? '' : 'disabled title="Falta WA_WABA_ID o WA_TOKEN"' ?>>⟳ Traer plantillas de Meta</button>
    </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h3>¿Servicio o marketing?</h3>
    <p class="small" style="line-height:1.6">
      <span class="tag tag-blue small">Servicio (utilidad)</span> avisos sobre la cuenta de la persona: registro confirmado, tarea asignada, invitación que pidió. Es la categoría <b>más barata</b> y, si la persona te escribió en las últimas 24 horas, <b>gratis</b>. No puede llevar nada promocional.<br>
      <span class="tag tag-gold small">Marketing</span> saludos, felicitaciones, invitaciones a apoyar: <b>todos los saludos de fechas especiales son marketing</b> y cuestan más por mensaje.<br>
      <span class="muted">Meta decide la categoría final: si pides “servicio” y el texto le parece promocional, la cambia a marketing. Aquí verás cuál quedó.</span></p>
  </section>
</div>

<?php
[$otpNombre] = wa_plantilla_otp();
$necesarias = [$otpNombre => ['AUTHENTICATION', 'Código de acceso a la app móvil']];
foreach (WA_PLANTILLAS_SUGERIDAS as $n => [$cat]) $necesarias[$n] = [$cat, WA_PLANTILLAS_USO[$n] ?? ''];
$faltan = array_filter(array_keys($necesarias), fn($n) => !isset($porNombre[$n]));
$aprobadas = array_filter(array_keys($necesarias), fn($n) => ($porNombre[$n]['estado_meta'] ?? '') === 'APPROVED');
$marcaVieja = wa_con_marca_anterior($plantillas ?? []);
?>
<?php if ($marcaVieja && $edita): ?>
<section class="card" style="margin-top:16px;border-left:4px solid var(--warn)">
  <h3>Actualiza la marca en <?= count($marcaVieja) ?> plantilla<?= count($marcaVieja) === 1 ? '' : 's' ?></h3>
  <p class="small" style="line-height:1.6">Estas plantillas todavía dicen <b><?= e(WA_MARCA_ANTERIOR) ?></b>:
    <?= e(implode(', ', array_map(fn($p) => $p['nombre'], $marcaVieja))) ?>.
    Con el botón se cambian a <b><?= e(WA_MARCA) ?></b> en Meta. Lo demás del texto queda igual. Meta las vuelve a revisar, normalmente en minutos, y mientras tanto esos mensajes no salen.</p>
  <form method="post" action="<?= url('whatsapp/actualizarmarca') ?>" style="margin-top:10px"
        onsubmit="return confirm('Se editarán en Meta <?= count($marcaVieja) ?> plantillas y quedarán en revisión. ¿Continuar?')">
    <?= \Core\Csrf::campo() ?>
    <button class="btn btn-primary" type="submit" <?= $puedeCrear ? '' : 'disabled title="Falta WA_WABA_ID o WA_TOKEN"' ?>>✏️ Cambiar a "<?= e(WA_MARCA) ?>" en Meta</button>
  </form>
</section>
<?php endif; ?>
<?php
// Cambio de plantillas: en qué va cada una (las nuevas toman el lugar de las viejas apenas Meta las aprueba)
$reemplazos = $reemplazos ?? [];
$verCambio = array_filter($reemplazos, fn($f) => $f['estado'] !== 'hecho' || $f['vieja_existe']);
?>
<?php if ($verCambio): ?>
<section class="card" style="margin-top:16px;border-left:4px solid var(--violeta)" id="cambio-plantillas">
  <h3>Cambio de plantillas</h3>
  <p class="muted small" style="line-height:1.6;margin-bottom:8px">Los avisos pasan solos a la plantilla nueva apenas Meta la aprueba y tiene sus variables;
    mientras tanto siguen saliendo con la anterior. Las que se dejaron de usar ya no se envían.</p>
  <?php if (!empty($cambio)): ?><p class="small" style="line-height:1.6;margin-bottom:8px;background:#EAF7EF;color:#1D6B3C;border-radius:10px;padding:8px 11px">✅ <?= e($cambio) ?></p><?php endif; ?>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Antes</th><th>Ahora</th><th>En qué va</th><?php if ($edita && $puedeCrear): ?><th></th><?php endif; ?></tr>
    <?php foreach ($reemplazos as $f):
      $nueva = $f['nueva'];
      $estado = match ($f['estado']) {
          'hecho'        => $nueva ? '<span class="tag tag-green small">Ya se usa la nueva</span>' : '<span class="tag tag-grey small">Ya no se usa</span>',
          'quitar'       => '<span class="tag tag-gold small">Se quita en el próximo minuto</span>',
          'sin_crear'    => '<span class="tag tag-gold small">Falta crearla</span>' . $consejo('Créala con «Crear en Meta las plantillas que faltan» (aquí abajo) o en WhatsApp Manager con ese nombre y pulsa «Traer plantillas de Meta».'),
          'en_revision'  => '<span class="tag tag-grey small">Meta la está revisando</span>' . $consejo('Cuando la apruebe, pulsa «Traer plantillas de Meta»: el cambio se hace solo.'),
          'incompatible' => '<span class="tag tag-red small">No se puede enviar</span><br><span class="small muted">Tiene algo que la plataforma no envía (documento, ubicación, botones con datos o variables con nombre).</span>',
          'variables'    => '<span class="tag tag-gold small">Falta asignar sus variables</span>' . $consejo('En la tabla de abajo, elige qué dato va en cada {{número}} y guarda: ahí se hace el cambio.'),
          'listo'        => '<span class="tag tag-blue small">Lista: se cambia en el próximo minuto</span>',
          default        => e($f['estado']),
      };
      if (!$nueva && $f['estado'] === 'hecho' && !$f['vieja_existe']) continue;   // quitada y ya borrada: nada que mostrar
    ?>
    <tr>
      <td><b><?= e($f['vieja']) ?></b><?= $f['vieja_existe'] ? '' : '<br><span class="muted small">(ya no está en la plataforma)</span>' ?></td>
      <td><?= $nueva ? '<b>' . e($nueva) . '</b>' : '<span class="muted">— se elimina</span>' ?></td>
      <td><?= $estado ?></td>
      <?php if ($edita && $puedeCrear): ?>
      <td style="white-space:nowrap">
        <?php // La vieja se puede borrar de Meta cuando ya no hace falta (reemplazada o dejada de usar)
        if ($f['vieja_existe'] && ($f['estado'] === 'hecho' || !$nueva)): ?>
        <form method="post" action="<?= url('whatsapp/eliminarplantilla') ?>" onsubmit="return confirm('¿Eliminar «<?= e($f['vieja']) ?>» en Meta y en la plataforma? Meta no deja volver a usar ese nombre por unas semanas.')">
          <?= \Core\Csrf::campo() ?><input type="hidden" name="nombre" value="<?= e($f['vieja']) ?>">
          <button class="btn btn-ghost btn-mini txt-peligro" type="submit">🗑 Eliminar «<?= e($f['vieja']) ?>» en Meta</button></form>
        <?php endif; ?></td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>
<?php endif; ?>

<section class="card" style="margin-top:16px">
  <h3>Plantillas que necesita la plataforma
    <span class="tag tag-green small"><?= count($aprobadas) ?> de <?= count($necesarias) ?> aprobadas</span>
    <?php if ($faltan): ?><span class="tag tag-gold small"><?= count($faltan) ?> sin crear</span><?php endif; ?></h3>
  <p class="muted small" style="line-height:1.6;margin-bottom:10px">Cada aviso y saludo automático necesita su plantilla aprobada por Meta.
    <?php if ($edita && $faltan): ?>Con el botón se envían a Meta todas las que faltan, con su texto, categoría y variables, y quedan asignadas a su ocasión. Puedes revisar o ajustar cada texto más abajo antes de enviarla.<?php endif; ?></p>
  <?php if ($edita && $faltan): ?>
  <form method="post" action="<?= url('whatsapp/creartodas') ?>" style="margin-bottom:12px"
        onsubmit="return confirm('Se enviarán a Meta <?= count($faltan) ?> plantillas para revisión. ¿Continuar?')">
    <?= \Core\Csrf::campo() ?>
    <button class="btn btn-primary" type="submit" <?= $puedeCrear ? '' : 'disabled title="Falta WA_WABA_ID o WA_TOKEN"' ?>>✨ <?= count($faltan) === 1 ? 'Crear en Meta la plantilla que falta' : 'Crear en Meta las ' . count($faltan) . ' plantillas que faltan' ?></button>
    <?php if (!$puedeCrear): ?><span class="small" style="color:var(--bad);margin-left:8px">Primero configura WA_WABA_ID y WA_TOKEN (pestaña Configuración).</span><?php endif; ?>
  </form>
  <?php endif; ?>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Plantilla</th><th>Para qué</th><th>Categoría</th><th>Estado en Meta</th></tr>
    <?php foreach ($necesarias as $n => [$cat, $uso]): $ya = $porNombre[$n] ?? null; $est = $ya ? ($estados[$ya['estado_meta'] ?? ''] ?? null) : null; ?>
    <tr>
      <td><b><?= e($n) ?></b></td>
      <td class="small"><?= e($uso) ?></td>
      <td><?= $ya ? $catTag($ya['categoria'], $ya['categoria_solicitada'] ?? $cat) : '<span class="tag ' . ($cat === 'UTILITY' ? 'tag-blue' : ($cat === 'AUTHENTICATION' ? 'tag-grey' : 'tag-gold')) . ' small">' . e(WA_CATEGORIAS[$cat] ?? $cat) . '</span>' ?></td>
      <td><?= $est ? '<span class="tag ' . $est[1] . ' small">' . e($est[0]) . '</span>' : ($ya ? '<span class="tag tag-grey small">' . e((string)$ya['estado_meta']) . '</span>' : '<span class="tag tag-gold small">Sin crear</span>') ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>

<?php if ($edita || ($esDireccion && $pruebas)): ?>
<section class="card" id="prueba">
  <h3><?= $edita ? 'Enviar una prueba' : 'Últimas pruebas' ?></h3>
  <?php if ($edita): ?>
  <form method="post" action="<?= url('whatsapp/prueba') ?>" class="editar-meta" id="fPrueba" style="margin-top:0;flex-wrap:wrap">
    <?= \Core\Csrf::campo() ?>
    <select name="plantilla_id" style="flex:1;min-width:160px;border:1.5px solid var(--line);border-radius:9px;padding:8px" aria-label="Plantilla">
      <?php foreach ($plantillas as $p): if (!$p['compatible'] || $p['estado_meta'] !== 'APPROVED') continue; ?><option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === ($ultima['plantilla_id'] ?? 0) ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?>
    </select>
    <input type="tel" name="telefono" value="<?= e($ultima['telefono'] ?? '') ?>" data-tipo="celular" pattern="3[0-9]{9}" title="10 dígitos, empieza por 3" placeholder="Tu celular: 3XX XXX XXXX" aria-label="Celular de prueba" required>
    <input type="text" name="nombre_prueba" value="<?= e($ultima['nombre'] ?? '') ?>" maxlength="80" placeholder="Nombre para la prueba (opcional)" aria-label="Nombre para la prueba" style="min-width:180px">
    <button class="btn btn-gold btn-mini" type="submit" <?= $configurado ? '' : 'disabled' ?>>Enviar prueba</button>
  </form>
  <?php endif; ?>
  <div id="pruebas" aria-live="polite"><?php require __DIR__ . '/_pruebas.php'; ?></div>
  <?php if ($edita): ?>
  <?php if (!$pruebasListo): ?><p class="small nota-base">Para ver aquí si cada prueba llegó al celular o por qué no, pulsa <b>Actualizar plataforma</b> en la Vista rápida.</p><?php endif; ?>
  <p class="muted small nota">Solo plantillas aprobadas. Se usan los datos reales de ese celular (si está en la red o en los contactos) y el nombre que escribas manda.
    Si no hay nombre, esa parte llega en blanco: nunca se inventa uno. Solo el texto de un envío masivo, la tarea y el nivel van de ejemplo.</p>
  <?php endif; ?>
  <script>
  (function () {
    const caja = document.getElementById('pruebas');
    <?php if ($edita): ?>
    const form = document.getElementById('fPrueba'), boton = form.querySelector('button');
    // Un solo envío por clic: cada prueba cuenta para el límite de marketing de Meta
    form.addEventListener('submit', () => { boton.textContent = 'Enviando…'; setTimeout(() => { boton.disabled = true; }, 0); });
    window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });   // al volver con «atrás»
    <?php endif; ?>

    // Meta avisa si llegó unos segundos después: se mira cada 3 segundos el primer minuto y luego cada 10
    const URL_P = <?= json_encode(url('whatsapp/pruebas')) ?>;
    let html = '', vueltas = 0, fallos = 0;
    async function mirar() {
      let sigue = true;
      if (!document.hidden) {
        try {
          const r = await (await fetch(URL_P, { credentials: 'same-origin', cache: 'no-store' })).json();
          if (r.html !== html) { html = r.html; caja.innerHTML = html; }
          sigue = r.vivo; fallos = 0;
        } catch (e) { sigue = ++fallos < 5; }   // sin internet o la sesión se cerró
      }
      if (sigue) setTimeout(mirar, ++vueltas < 20 ? 3000 : 10000);
    }
    if (<?= json_encode(wa_pruebas_en_vivo($pruebas)) ?>) setTimeout(mirar, 2000);
  })();
  </script>
</section>
<?php endif; ?>

<section class="card" style="margin-top:16px">
  <h3>Plantillas en la plataforma</h3>
  <?php if (!$plantillas): ?>
    <p class="muted vacio">Aún no hay plantillas. <?= $edita ? 'Créalas abajo con un clic.' : '' ?></p>
  <?php else: ?>
  <div class="tbl-wrap">
  <table class="cola">
    <tr><th>Plantilla</th><th>Categoría</th><th>Texto</th><th>Variables</th><?php if ($edita): ?><th></th><?php endif; ?></tr>
    <?php foreach ($plantillas as $p): $fid = 'fpl' . (int)$p['id']; $asignadas = array_filter(explode(',', (string)$p['variables'])); $est = $estados[$p['estado_meta'] ?? ''] ?? null; ?>
    <tr>
      <td><b><?= e($p['nombre']) ?></b> <span class="muted small"><?= e($p['idioma']) ?></span><br>
        <?php if ($est): ?><span class="tag <?= $est[1] ?> small"><?= e($est[0]) ?></span><?php elseif ($p['estado_meta']): ?><span class="tag tag-grey small"><?= e($p['estado_meta']) ?></span><?php endif; ?>
        <?php if (!$p['compatible']): ?><br><span class="small" style="color:var(--bad)">No se puede enviar automáticamente (documento o ubicación en el encabezado, botones dinámicos o variables con nombre).</span><?php endif; ?>
        <?php if ($p['estado_meta'] === 'REJECTED' && !empty($p['motivo_rechazo'])): ?><br><span class="small" style="color:var(--bad)"><b>Motivo:</b> <?= e(WA_MOTIVOS_RECHAZO[$p['motivo_rechazo']] ?? $p['motivo_rechazo']) ?></span><?php endif; ?>
        <?php if ($edita): ?><form id="<?= $fid ?>" method="post" action="<?= url('whatsapp/guardarplantilla/' . (int)$p['id']) ?>"><?= \Core\Csrf::campo() ?></form><?php endif; ?></td>
      <td><?= $catTag($p['categoria'], $p['categoria_solicitada'] ?? null) ?: '<span class="muted">—</span>' ?></td>
      <?php $x = json_decode((string)($p['extras'] ?? ''), true) ?: []; ?>
      <td class="small" style="max-width:340px">
        <?php if ($md = wa_media_de_plantilla($x)): ?>
        <div class="pl-media">
          <?php if ($md['link'] && $md['formato'] === 'IMAGE'): ?><a href="<?= e($md['link']) ?>" target="_blank" rel="noopener"><img src="<?= e($md['link']) ?>" alt="Imagen de la plantilla" loading="lazy"></a>
          <?php elseif ($md['link']): ?><video src="<?= e($md['link']) ?>" controls preload="metadata" playsinline></video>
          <?php else: ?><span style="color:var(--bad)">⚠ Falta <?= e(WA_MEDIA[$md['formato']][3]) ?> que se envía<?= $edita ? ': ' . ($md['formato'] === 'VIDEO' ? 'súbelo' : 'súbela') . ' para poder usarla' : ' y así no se puede usar' ?>.</span><?php endif; ?>
          <?php if ($edita): ?>
          <form method="post" action="<?= url('whatsapp/mediaplantilla/' . (int)$p['id']) ?>" enctype="multipart/form-data">
            <?= \Core\Csrf::campo() ?>
            <label class="btn btn-ghost btn-mini" style="margin-top:4px;cursor:pointer">📎 <?= $md['link'] ? 'Cambiar' : 'Subir' ?> <?= $md['formato'] === 'IMAGE' ? 'imagen' : 'video' ?>
              <input type="file" name="archivo" accept="<?= $md['formato'] === 'VIDEO' ? 'video/mp4' : 'image/jpeg,image/png' ?>" hidden onchange="this.form.submit()"></label>
          </form>
          <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if (!empty($x['encabezado'])): ?><b><?= e($x['encabezado']) ?></b><br><?php endif; ?>
        <span style="white-space:pre-line"><?= $p['cuerpo'] ? e($p['cuerpo']) : '<span class="muted">—</span>' ?></span>
        <?php if (!empty($x['pie'])): ?><br><span class="muted"><?= e($x['pie']) ?></span><?php endif; ?>
        <?php if (!empty($x['botones'])): ?><div class="mini-botones"><?php foreach ($x['botones'] as $bt): ?><span><?= e($bt['texto']) ?></span><?php endforeach; ?></div><?php endif; ?></td>
      <td>
        <?php if (!(int)$p['num_variables']): ?><span class="muted small">Sin variables</span><?php endif; ?>
        <?php for ($i = 1; $i <= (int)$p['num_variables']; $i++): ?>
          <div class="var-fila"><b>{{<?= $i ?>}}</b>
            <?php if ($edita && $p['compatible']): ?>
            <select name="var<?= $i ?>" form="<?= $fid ?>" aria-label="Dato para la variable <?= $i ?>">
              <option value="">Elige el dato…</option>
              <?php foreach (WA_VARIABLES as $campo => $etiqueta): ?>
                <option value="<?= $campo ?>" <?= ($asignadas[$i - 1] ?? '') === $campo ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
              <?php endforeach; ?>
            </select>
            <?php else: ?><span class="small"><?= e(WA_VARIABLES[$asignadas[$i - 1] ?? ''] ?? 'sin asignar') ?></span><?php endif; ?>
          </div>
        <?php endfor; ?>
      </td>
      <?php if ($edita): ?><td style="white-space:nowrap"><?php if ((int)$p['num_variables'] && $p['compatible']): ?><button class="btn btn-primary btn-mini" type="submit" form="<?= $fid ?>">Guardar</button><?php endif; ?>
        <?php if ($puedeCrear && $p['categoria'] !== 'AUTHENTICATION'): ?>
        <form method="post" action="<?= url('whatsapp/eliminarplantilla') ?>" style="display:inline" onsubmit="return confirm('¿Eliminar la plantilla «<?= e($p['nombre']) ?>» en Meta y aquí? Las ocasiones que la usan quedan pausadas.')">
          <?= \Core\Csrf::campo() ?><input type="hidden" name="nombre" value="<?= e($p['nombre']) ?>"><button class="btn btn-ghost btn-mini txt-peligro" type="submit" aria-label="Eliminar plantilla">Eliminar</button></form>
        <?php endif; ?></td><?php endif; ?>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <?php endif; ?>
</section>

<?php if ($edita): ?>
<section class="card" style="margin-top:16px">
  <h3>Crear las plantillas de la campaña en Meta</h3>
  <p class="muted small" style="margin-bottom:10px;line-height:1.6">Ya traen el texto, la categoría y qué dato va en cada variable, y quedan asignadas a su ocasión.
    Puedes ajustar el texto antes de enviarla. Todas incluyen la opción de darse de baja (SALIR), que el sistema procesa solo.
    <?php if (!$puedeCrear): ?><br><b style="color:var(--bad)">Para crearlas faltan WA_WABA_ID y WA_TOKEN en config.php (ver Configuración).</b><?php endif; ?></p>
  <?php foreach (WA_PLANTILLAS_SUGERIDAS as $nombre => [$cat, $ocasiones, $vars, $texto]):
    $ya = $porNombre[$nombre] ?? null; $campos = array_values(array_filter(array_map('trim', explode(',', $vars)))); $est = $ya ? ($estados[$ya['estado_meta'] ?? ''] ?? null) : null;
    $sx = wa_extras_sugerida($nombre); ?>
  <details class="sugerida">
    <summary>
      <b><?= e($nombre) ?></b>
      <span class="tag <?= $cat === 'UTILITY' ? 'tag-blue' : 'tag-gold' ?> small">pedir como <?= e(WA_CATEGORIAS[$cat]) ?></span>
      <span class="muted small">· para: <?= e($ocasiones ? implode(', ', $ocasiones) : (WA_PLANTILLAS_USO[$nombre] ?? '')) ?></span>
      <?php if ($ya): ?> · <?= $est ? '<span class="tag ' . $est[1] . ' small">' . e($est[0]) . '</span>' : '' ?> <?= $catTag($ya['categoria'], $ya['categoria_solicitada'] ?? null) ?><?php endif; ?>
    </summary>
    <?php if ($ya && in_array($ya['estado_meta'], ['APPROVED', 'PENDING', 'IN_APPEAL'], true)): ?>
      <p class="small muted" style="margin:8px 0">Ya está creada en Meta. <?= $ya['estado_meta'] === 'APPROVED' ? 'Actívala en la pestaña Ocasiones.' : 'Espera la revisión y pulsa “Traer plantillas de Meta”.' ?></p>
      <pre><?= e((string)$ya['cuerpo']) ?></pre>
    <?php else: ?>
    <form method="post" action="<?= url('whatsapp/crearenmeta') ?>" class="form-sugerida">
      <?= \Core\Csrf::campo() ?>
      <input type="hidden" name="nombre" value="<?= e($nombre) ?>">
      <?php foreach ($campos as $c): ?><input type="hidden" name="campos[]" value="<?= e($c) ?>"><?php endforeach; ?>
      <?php if ($sx['pie'] !== '' || $sx['botones']): ?>
        <input type="hidden" name="encabezado" value="<?= e($sx['encabezado']) ?>"><input type="hidden" name="pie" value="<?= e($sx['pie']) ?>">
        <?php foreach ($sx['botones'] as $b): ?>
          <input type="hidden" name="boton_tipo[]" value="<?= e($b['tipo']) ?>"><input type="hidden" name="boton_texto[]" value="<?= e($b['texto']) ?>"><input type="hidden" name="boton_valor[]" value="<?= e($b['valor'] ?? '') ?>">
        <?php endforeach; ?>
        <p class="small muted" style="margin:6px 0">Pie: <i><?= e($sx['pie']) ?></i> · Botones:
          <?= implode(' ', array_map(fn($b) => '<span class="tag tag-grey small">' . e($b['texto']) . ($b['tipo'] === 'URL' ? ' ↗' : '') . '</span>', $sx['botones'])) ?>
          <?php if (array_filter($sx['botones'], fn($b) => str_contains($b['valor'] ?? '', '{{1}}'))): ?><br>El botón abre el enlace personal de cada persona al chat de datos (<?= e(wa_sitio()) ?>/conversemos/…).<?php endif; ?></p>
      <?php endif; ?>
      <label class="field"><span><?= $campos ? 'Texto (variables: ' . e(implode(' · ', array_map(fn($c, $i) => '{{' . ($i + 1) . '}} ' . (WA_VARIABLES[$c] ?? $c), $campos, array_keys($campos)))) . ')' : 'Texto' ?></span>
        <textarea name="cuerpo" rows="5" maxlength="1024" style="width:100%;border:1.5px solid var(--line);border-radius:10px;padding:10px;font:inherit"><?= e($texto) ?></textarea></label>
      <div class="form-grid" style="margin-top:8px">
        <label class="field"><span>Categoría que pides</span>
          <select name="categoria"><?php foreach (['UTILITY', 'MARKETING'] as $k): ?><option value="<?= $k ?>" <?= $k === $cat ? 'selected' : '' ?>><?= e(WA_CATEGORIAS[$k]) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Idioma</span>
          <select name="idioma"><?php foreach (WA_IDIOMAS as $k => $t): ?><option value="<?= $k ?>"><?= e($t) ?></option><?php endforeach; ?></select></label>
      </div>
      <?php if ($ya && $ya['estado_meta'] === 'REJECTED'): ?><p class="small" style="color:var(--bad);margin-top:6px">Meta la rechazó. Ajusta el texto y envíala de nuevo con otro nombre si Meta no permite reutilizarlo.</p><?php endif; ?>
      <div class="form-actions"><button class="btn btn-primary" type="submit" <?= $puedeCrear ? '' : 'disabled' ?>>Enviar a Meta para aprobación</button></div>
    </form>
    <?php endif; ?>
  </details>
  <?php endforeach; ?>
</section>

<?php [$otpNombre] = wa_plantilla_otp(); $otp = $porNombre[$otpNombre] ?? null; $otpEst = $otp ? ($estados[$otp['estado_meta'] ?? ''] ?? null) : null; ?>
<section class="card" style="margin-top:16px">
  <h3>📱 Código de acceso de la app móvil <span class="tag tag-grey small">Autenticación</span>
    <?php if ($otpEst): ?><span class="tag <?= $otpEst[1] ?> small"><?= e($otpEst[0]) ?></span><?php endif; ?></h3>
  <p class="muted small" style="line-height:1.6">Los simpatizantes entran a la app con su número de WhatsApp: les llega un código de 6 números con un botón “Copiar código”.
    Meta exige una plantilla de categoría <b>Autenticación</b> (texto fijo de Meta: “<i>123456 es tu código de verificación. Por tu seguridad, no lo compartas.</i>”).
    Nombre: <code><?= e($otpNombre) ?></code>.</p>
  <?php if (!$otp || in_array($otp['estado_meta'], ['REJECTED', null], true)): ?>
  <form method="post" action="<?= url('whatsapp/crearotp') ?>" style="margin-top:10px">
    <?= \Core\Csrf::campo() ?>
    <button class="btn btn-primary" type="submit" <?= $puedeCrear ? '' : 'disabled' ?>>Crear plantilla del código en Meta</button>
  </form>
  <?php else: ?>
  <p class="small" style="margin-top:8px"><?= $otp['estado_meta'] === 'APPROVED' ? '✅ Lista: la app ya puede enviar códigos.' : 'En revisión: pulsa “Traer plantillas de Meta” en unos minutos.' ?></p>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:16px">
  <h3>Crear otra plantilla</h3>
  <?php $b = $borrador ?? []; ?>
  <form method="post" action="<?= url('whatsapp/crearenmeta') ?>" id="formNueva" data-validar enctype="multipart/form-data">
    <?= \Core\Csrf::campo() ?>
    <div class="form-grid">
      <label class="field"><span>Nombre (minúsculas, números y _)</span>
        <input name="nombre" data-tipo="plantilla" maxlength="512" pattern="[a-z0-9_]+" placeholder="ej. invitacion_cierre_campana" value="<?= e(isset(WA_PLANTILLAS_SUGERIDAS[$b['nombre'] ?? '']) ? '' : ($b['nombre'] ?? '')) ?>" required data-msg="Escribe el nombre de la plantilla."></label>
      <label class="field"><span>Categoría que pides</span>
        <select name="categoria"><?php foreach (['MARKETING', 'UTILITY'] as $k): ?><option value="<?= $k ?>" <?= ($b['categoria'] ?? '') === $k ? 'selected' : '' ?>><?= e(WA_CATEGORIAS[$k]) ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>Idioma</span>
        <select name="idioma"><?php foreach (WA_IDIOMAS as $k => $t): ?><option value="<?= $k ?>" <?= ($b['idioma'] ?? 'es') === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
    </div>
    <label class="field" style="margin-top:8px"><span>Texto: escribe {{1}}, {{2}}… donde va cada dato. No empieces ni termines con una variable.</span>
      <textarea name="cuerpo" id="nuevaCuerpo" rows="5" maxlength="1024" required data-msg="Escribe el texto." style="width:100%;border:1.5px solid var(--line);border-radius:10px;padding:10px;font:inherit"
        placeholder="Hola, {{1}}. Te esperamos este sábado en el cierre de campaña de Diana en {{2}}. ¡Trae a tu familia!&#10;&#10;Si no deseas recibir más mensajes, responde SALIR."><?= e(isset(WA_PLANTILLAS_SUGERIDAS[$b['nombre'] ?? '']) ? '' : ($b['cuerpo'] ?? '')) ?></textarea></label>
    <div id="nuevaVars" style="margin-top:8px"></div>
    <?php $limiteMb = wa_limite_subida() ? round(wa_limite_subida() / 1048576, 1) : null; ?>
    <details class="filtro-mas" style="margin-top:10px" <?= !empty($b['encabezado']) || !empty($b['pie']) || !empty($b['encabezado_tipo']) || array_filter(array_column($b['botones'] ?? [], 'texto')) ? 'open' : '' ?>>
      <summary>Imagen o video, encabezado, pie de página y botones (opcional)</summary>
      <div class="form-grid" style="margin-top:8px">
        <label class="field"><span>Encabezado</span>
          <select name="encabezado_tipo" id="nuevaCabTipo">
            <option value="">Texto (o ninguno)</option>
            <?php foreach (WA_MEDIA as $fmt => $m): ?><option value="<?= $fmt ?>" <?= ($b['encabezado_tipo'] ?? '') === $fmt ? 'selected' : '' ?>><?= $fmt === 'IMAGE' ? '🖼 ' : '🎬 ' ?><?= e($m[0]) ?></option><?php endforeach; ?>
          </select></label>
        <label class="field" id="cabTexto"><span>Texto del encabezado (máx. 60, sin variables)</span>
          <input name="encabezado" id="nuevaCab" maxlength="60" value="<?= e($b['encabezado'] ?? '') ?>" placeholder="Ej: Invitación especial"></label>
        <label class="field" id="cabArchivo" hidden><span id="cabArchivoTxt">Imagen</span>
          <input type="file" name="encabezado_archivo" id="nuevaArchivo"></label>
        <label class="field"><span>Pie de página (máx. 60)</span>
          <input name="pie" id="nuevaPie" maxlength="60" value="<?= e($b['pie'] ?? '') ?>" placeholder="Ej: Responde SALIR para no recibir más"></label>
      </div>
      <p class="muted small nota" id="cabArchivoNota" hidden>La imagen o el video llega tal cual a cada persona, encima del texto, y va a Meta como ejemplo para la revisión.
        Imagen: JPG o PNG de máximo 5 MB. Video: MP4 (H.264 con audio AAC) de máximo 16 MB.
        <?php if ($limiteMb): ?>Tu servidor deja subir archivos de hasta <b><?= e((string)$limiteMb) ?> MB</b><?= $limiteMb < 16 ? ' (para videos más pesados, sube ese límite en cPanel › Seleccionar versión de PHP › Opciones: upload_max_filesize y post_max_size)' : '' ?>.<?php endif; ?></p>
      <span class="field-titulo" style="margin-top:10px;display:block">Botones</span>
      <?php for ($i = 0; $i < 3; $i++): $bt = $b['botones'][$i] ?? []; ?>
      <div class="boton-fila">
        <select name="boton_tipo[]" aria-label="Tipo del botón <?= $i + 1 ?>">
          <?php foreach (WA_TIPOS_BOTON as $k => $t): ?><option value="<?= $k ?>" <?= ($bt['tipo'] ?? '') === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
        </select>
        <input name="boton_texto[]" maxlength="25" placeholder="Texto del botón (máx. 25)" value="<?= e($bt['texto'] ?? '') ?>" aria-label="Texto del botón <?= $i + 1 ?>">
        <input name="boton_valor[]" placeholder="https://… o celular" value="<?= e($bt['valor'] ?? '') ?>" aria-label="Enlace o teléfono del botón <?= $i + 1 ?>">
      </div>
      <?php endfor; ?>
      <p class="muted small nota">Respuesta rápida: la persona toca y te responde ese texto (un botón «SALIR» la da de baja sola). Enlace: abre una página, por ejemplo <?= e(wa_sitio()) ?>. Llamar: marca un número.</p>
    </details>
    <span class="field-titulo" style="margin-top:12px;display:block">Vista previa</span>
    <label class="small" style="display:inline-flex;gap:6px;align-items:center;margin:2px 0 2px;cursor:pointer"><input type="checkbox" id="nuevaSinDatos"> Ver cómo le llega a quien le falta ese dato</label>
    <div class="wa-chat"><div class="wa-burbuja" id="nuevaPrevia"><span class="muted">Escribe el texto para ver la vista previa.</span></div></div>
    <p class="muted small nota">Lo resaltado se cambia por el dato de cada persona. Si a alguien le falta (por ejemplo, el nombre), esa parte llega en blanco: nunca se pone un nombre o dato de ejemplo.</p>
    <div class="form-actions"><button class="btn btn-primary" type="submit" <?= $puedeCrear ? '' : 'disabled' ?>>Enviar a Meta para aprobación</button></div>
  </form>
</section>
<script>
(function () {
  const area = document.getElementById('nuevaCuerpo'), caja = document.getElementById('nuevaVars');
  const opciones = <?= json_encode(WA_VARIABLES, JSON_UNESCAPED_UNICODE) ?>;
  const previos = <?= json_encode(array_values($b['campos'] ?? []), JSON_UNESCAPED_UNICODE) ?>;
  function pintar() {
    const nums = [...new Set([...area.value.matchAll(/\{\{\s*(\d+)\s*\}\}/g)].map(m => +m[1]))].sort((a, b) => a - b);
    const actuales = [...caja.querySelectorAll('select')].map(s => s.value);
    caja.innerHTML = nums.length ? '<span class="field-titulo">¿Qué dato va en cada variable?</span>' : '';
    nums.forEach((n, i) => {
      const fila = document.createElement('div'); fila.className = 'var-fila';
      const sel = document.createElement('select'); sel.name = 'campos[]'; sel.required = true;
      sel.innerHTML = '<option value="">Elige el dato…</option>' + Object.entries(opciones).map(([k, t]) => '<option value="' + k + '">' + t.replace(/</g, '&lt;') + '</option>').join('');
      sel.value = actuales[i] || previos[i] || '';
      fila.innerHTML = '<b>{{' + n + '}}</b> '; fila.appendChild(sel); caja.appendChild(fila);
    });
  }
  area.addEventListener('input', pintar); pintar();

  // Vista previa tipo WhatsApp: lo resaltado es el dato de cada persona (nunca un nombre de ejemplo)
  const form = document.getElementById('formNueva'), vista = document.getElementById('nuevaPrevia');
  const sinDatos = document.getElementById('nuevaSinDatos');
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const dato = c => opciones[c] ? '‹' + opciones[c].replace(/\s*\(.*$/, '') + '›' : '';
  // Encabezado de texto o con imagen/video
  const cabTipo = document.getElementById('nuevaCabTipo'), archivo = document.getElementById('nuevaArchivo');
  let urlArchivo = null;
  function tipoEncabezado() {
    const t = cabTipo.value;
    document.getElementById('cabTexto').hidden = !!t;
    document.getElementById('cabArchivo').hidden = !t;
    document.getElementById('cabArchivoNota').hidden = !t;
    archivo.required = !!t;
    archivo.accept = t === 'VIDEO' ? 'video/mp4' : 'image/jpeg,image/png';
    document.getElementById('cabArchivoTxt').textContent = t === 'VIDEO' ? 'Video (MP4, máx. 16 MB)' : 'Imagen (JPG o PNG, máx. 5 MB)';
  }
  cabTipo.addEventListener('change', () => { archivo.value = ''; tipoEncabezado(); previa(); });
  archivo.addEventListener('change', () => { if (urlArchivo) URL.revokeObjectURL(urlArchivo); urlArchivo = archivo.files[0] ? URL.createObjectURL(archivo.files[0]) : null; previa(); });
  function medioPrevia() {
    const t = cabTipo.value;
    if (!t) return '';
    if (!urlArchivo) return `<div class="wa-media wa-media-vacia">${t === 'VIDEO' ? '🎬 Aquí va el video' : '🖼 Aquí va la imagen'}</div>`;
    return t === 'VIDEO' ? `<video class="wa-media" src="${urlArchivo}" controls muted playsinline></video>` : `<img class="wa-media" src="${urlArchivo}" alt="">`;
  }
  function previa() {
    const campos = [...caja.querySelectorAll('select')].map(s => s.value);
    const cuerpo = esc(area.value).replace(/\{\{\s*(\d+)\s*\}\}/g, (m, n) => sinDatos.checked ? ''
      : '<mark>' + esc(dato(campos[n - 1]) || '{{' + n + '}}') + '</mark>');
    const cab = cabTipo.value ? '' : document.getElementById('nuevaCab').value.trim(), pie = document.getElementById('nuevaPie').value.trim();
    const tipos = [...form.querySelectorAll('select[name="boton_tipo[]"]')].map(s => s.value);
    const botones = [...form.querySelectorAll('input[name="boton_texto[]"]')].map((i, k) => [tipos[k], i.value.trim()]).filter(b => b[1]);
    vista.innerHTML = !area.value.trim() ? '<span class="muted">Escribe el texto para ver la vista previa.</span>'
      : medioPrevia() + (cab ? '<b class="wa-cab">' + esc(cab) + '</b>' : '') + '<div class="wa-cuerpo">' + cuerpo + '</div>'
        + (pie ? '<div class="wa-pie">' + esc(pie) + '</div>' : '')
        + (botones.length ? '<div class="wa-botones">' + botones.map(b => '<span>' + (b[0] === 'URL' ? '↗ ' : b[0] === 'PHONE_NUMBER' ? '☎ ' : '↩ ') + esc(b[1]) + '</span>').join('') + '</div>' : '');
  }
  form.addEventListener('input', previa); form.addEventListener('change', previa); tipoEncabezado(); previa();
})();
</script>
<?php endif; ?>
<?php endif; ?>
<style>
.wa-media{display:block;width:100%;max-height:240px;object-fit:cover;border-radius:6px;margin:-2px 0 6px;background:#E3DED6}
.wa-media-vacia{display:grid;place-items:center;height:130px;color:#667781;font-size:13px}
.pl-media img,.pl-media video{display:block;max-width:220px;max-height:150px;border-radius:8px;border:1px solid var(--line);object-fit:cover;background:#f2f0f7}
.pl-media{margin-bottom:6px}
</style>
