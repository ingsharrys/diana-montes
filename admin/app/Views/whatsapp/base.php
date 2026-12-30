<?php require __DIR__ . '/_tabs.php'; ?>
<?php
require __DIR__ . '/_bases_piezas.php';
$b = $base;
$nombre = $b['lista'];
$filas = $lista['filas'];
$fuera = array_sum($b['fuera']);
$unida = (bool)$b['origenes'];
$ir = fn(array $x = []) => e(url_con('whatsapp/base', ['b' => $nombre] + $x));
$accion = fn(string $ruta) => url('whatsapp/' . $ruta);
// Con esto cada botón vuelve a la misma vista (filtro, búsqueda y página)
$volver = \Core\Csrf::campo() . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . e((string)$v) . '">',
    ['b', 'f', 'm', 'q', 'p'], [$nombre, $filtro, $motivo, $q, $lista['pagina']]));
// La dirección ve el celular completo; el resto del equipo, oculto
$tel = fn(?string $t) => $esDireccion ? (string)$t : enmascarar(preg_replace('/\D/', '', (string)$t));
$personas = fn(int $n) => num($n) . ($n === 1 ? ' persona' : ' personas');

$vistas = [
    ''          => ['Todos', $b['total'], 'Todas las personas de esta base. Cada celular está una sola vez.'],
    'funciona'  => ['✓ Funcionan', $b['funciona'], 'Ya les llegó un mensaje de la campaña o respondieron.'],
    'comprobar' => ['? Por comprobar', $b['comprobar'], 'Están bien escritos. WhatsApp solo deja saber si un número recibe mensajes cuando se le envía uno.'],
    'error'     => ['✕ Con error', $b['con_error'], 'WhatsApp avisó que no pudo entregarles el mensaje, o el número parece inventado.' . ($edita ? ' Corrígelos o depúralos.' : '')],
    'depurados' => ['Depurados', $b['depurados'], 'No cuentan en la base ni reciben mensajes.' . ($edita ? ' Si alguno sí sirve, restáuralo.' : '')],
    'fuera'     => ['No entraron', $fuera, 'Filas de tus archivos que no entraron como contacto nuevo, y por qué.'],
];
$motivoDepurado = ['error' => ['No recibe WhatsApp', 'tag-red'], 'inventado' => ['Parece inventado', 'tag-red'], 'manual' => ['Lo quitó el equipo', 'tag-grey']];
?>

<p style="margin-top:14px"><a class="btn btn-ghost btn-mini" href="<?= url('whatsapp/bases') ?>">← Todas mis bases</a></p>

<section class="card base-cabeza">
  <div class="bases-cab">
    <div>
      <h2><?= e($nombre) ?></h2>
      <p class="muted small"><b class="base-total"><?= $nContactos($b['total']) ?></b> · <?= $b['cargas'] ? 'último archivo el ' . e(fecha_co($b['cargas'][0]['created_at'])) : 'desde el ' . e(fecha_co($b['desde'])) ?></p>
    </div>
    <?php if ($esDireccion): ?>
    <div class="base-acciones">
      <?php if ($edita): ?><button type="button" class="btn btn-ghost btn-mini" data-abrir="dlgNombre">Cambiar nombre</button><?php endif; ?>
      <?php if ($b['total']): ?><a class="btn btn-ghost btn-mini" href="<?= e(url_con('whatsapp/basecsv', ['b' => $nombre])) ?>">Descargar para Excel</a><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?= $barraNumeros($b) ?>
  <?php if ($b['en_red'] || $b['no_quieren']): ?>
  <p class="muted small base-nota"><?= implode(' ', array_filter([
      $b['en_red'] ? $personas($b['en_red']) . ($b['en_red'] === 1 ? ' ya está en la red.' : ' ya están en la red.') : '',
      $b['no_quieren'] ? $personas($b['no_quieren']) . ($b['no_quieren'] === 1 ? ' pidió no recibir mensajes: no se le escribe' : ' pidieron no recibir mensajes: no se les escribe') . ', aunque la base se una con otra.' : '',
  ])) ?></p>
  <?php endif; ?>
  <?php if ($edita && $b['total']): ?>
  <div class="base-escribir">
    <?php if ($b['por_invitar']): ?><a class="btn btn-primary" href="<?= e(url_con('whatsapp/contactos', ['base' => $nombre])) ?>#invitar"><?= $b['por_invitar'] === 1 ? 'Invitar a quien falta' : 'Invitar a los ' . num($b['por_invitar']) . ' que faltan' ?></a><?php endif; ?>
    <a class="btn btn-ghost" href="<?= e(url_con('whatsapp/nuevacampana', ['lista' => $nombre])) ?>">Enviar un mensaje masivo a esta base</a>
  </div>
  <?php endif; ?>
</section>

<?php if ($edita && $b['con_error']): ?>
<section class="card base-depurar">
  <h3>✕ <?= $b['con_error'] === 1 ? '1 número con error' : num($b['con_error']) . ' números con error' ?></h3>
  <form method="post" action="<?= $accion('depurarbase') ?>" id="formDepurar">
    <?= \Core\Csrf::campo() ?><input type="hidden" name="b" value="<?= e($nombre) ?>">
    <?php if ($b['error']): ?>
    <label class="base-tipo"><input type="checkbox" name="tipos[]" value="error" data-n="<?= $b['error'] ?>" checked>
      <span><b><?= num($b['error']) ?> <?= $b['error'] === 1 ? 'no recibe' : 'no reciben' ?> WhatsApp.</b> <?= $b['error'] === 1 ? 'Meta no pudo entregarle el mensaje: no tiene WhatsApp o lo tiene sin actualizar.' : 'Meta no pudo entregarles el mensaje: no tienen WhatsApp o lo tienen sin actualizar.' ?></span></label>
    <?php endif; ?>
    <?php if ($b['inventado']): ?>
    <label class="base-tipo"><input type="checkbox" name="tipos[]" value="inventado" data-n="<?= $b['inventado'] ?>" checked>
      <span><b><?= num($b['inventado']) ?> <?= $b['inventado'] === 1 ? 'parece inventado' : 'parecen inventados' ?>.</b> <?= $b['inventado'] === 1 ? 'Termina' : 'Terminan' ?> en siete cifras iguales o en escalera, como 1234567.</span></label>
    <?php endif; ?>
    <div class="base-escribir">
      <button class="btn btn-primary" type="submit" id="btnDepurar">Depurar</button>
      <?php if ($filtro !== 'error'): ?><a class="btn btn-ghost" href="<?= $ir(['f' => 'error']) ?>#lista">Verlos primero</a><?php endif; ?>
    </div>
    <p class="muted small">No se borran: pasan a «Depurados», dejan de recibir mensajes y los puedes restaurar.</p>
  </form>
</section>
<?php endif; ?>

<?php if ($edita && $b['reintentar']): ?>
<section class="card base-reintentar">
  <h3><?= $b['reintentar'] === 1 ? 'A 1 persona no le llegó, y no fue por su número' : 'A ' . num($b['reintentar']) . ' personas no les llegó, y no fue por su número' ?></h3>
  <p class="small">Meta lo frenó por otra razón: el límite de mensajes de publicidad por persona, la plantilla o la cuenta. Déjalas otra vez «por invitar» cuando lo hayas resuelto; si fue el límite por persona, espera al menos un día.</p>
  <form method="post" action="<?= $accion('reintentarbase') ?>"><?= $volver ?><button class="btn btn-ghost" type="submit">Volver a dejarlas por invitar</button></form>
</section>
<?php endif; ?>

<section class="card" id="lista" style="margin-top:14px">
  <nav class="cola-tabs base-vistas" aria-label="Qué contactos ver">
    <?php foreach ($vistas as $k => [$t, $n]): if (!$n && $k !== '' && $k !== $filtro && !in_array($k, ['funciona', 'comprobar', 'error'], true)) continue; ?>
    <a class="cola-tab <?= $filtro === $k ? 'activo' : '' ?>" href="<?= $ir(['f' => $k]) ?>#lista" <?= $filtro === $k ? 'aria-current="page"' : '' ?>><?= $t ?> <b><?= num($n) ?></b></a>
    <?php endforeach; ?>
  </nav>
  <p class="muted small base-que"><?= $vistas[$filtro][2] ?></p>

  <?php if ($filtro === 'fuera' && count($b['fuera']) > 1): ?>
  <nav class="base-motivos" aria-label="Por qué no entraron">
    <a class="<?= $motivo === '' ? 'activo' : '' ?>" href="<?= $ir(['f' => 'fuera']) ?>#lista">Todos <?= num($fuera) ?></a>
    <?php foreach (WA_FUERA as $k => [$t]): if (empty($b['fuera'][$k])) continue; ?>
    <a class="<?= $motivo === $k ? 'activo' : '' ?>" href="<?= $ir(['f' => 'fuera', 'm' => $k]) ?>#lista"><?= $t ?> <?= num($b['fuera'][$k]) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <div class="base-buscar">
    <form class="toolbar" method="get" action="<?= url('whatsapp/base') ?>#lista">
      <?php if (defined('USE_REWRITE') && USE_REWRITE === false): ?><input type="hidden" name="url" value="whatsapp/base"><?php endif; ?>
      <input type="hidden" name="b" value="<?= e($nombre) ?>">
      <?php if ($filtro): ?><input type="hidden" name="f" value="<?= e($filtro) ?>"><?php endif; ?>
      <?php if ($motivo): ?><input type="hidden" name="m" value="<?= e($motivo) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= $esDireccion ? 'Buscar por nombre o celular…' : 'Buscar por nombre o celular completo…' ?>" aria-label="Buscar en esta base">
      <button class="btn btn-ghost btn-mini" type="submit">Buscar</button>
      <?php if ($q !== ''): ?><a class="small" href="<?= $ir(['f' => $filtro, 'm' => $motivo]) ?>#lista">Quitar la búsqueda</a><?php endif; ?>
    </form>
    <?php if ($esDireccion): ?>
    <div class="base-acciones">
      <?php if ($filtro !== '' && $lista['total']): ?><a class="btn btn-ghost btn-mini" href="<?= e(url_con('whatsapp/basecsv', ['b' => $nombre, 'f' => $filtro, 'm' => $motivo, 'q' => $q])) ?>">Descargar estos <?= num($lista['total']) ?></a><?php endif; ?>
      <?php if ($edita && $filtro === 'depurados' && $b['depurados']): ?>
      <form method="post" action="<?= $accion('restaurarbase') ?>" data-confirma="¿Devolver a la base <?= $b['depurados'] === 1 ? 'el número depurado' : 'los ' . num($b['depurados']) . ' depurados' ?>?"><?= \Core\Csrf::campo() ?><input type="hidden" name="b" value="<?= e($nombre) ?>">
        <button class="btn btn-ghost btn-mini" type="submit">Restaurar todos</button></form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($edita): ?><form method="post" id="formFila"><?= $volver ?></form><?php endif; ?>

  <?php if (!$filas): ?>
  <p class="base-vacia"><?= $q !== '' ? 'Nadie coincide con «' . e($q) . '» en esta vista.' : ($filtro === '' ? ($b['depurados'] ? 'No queda nadie en esta base: todos están en «Depurados».' : 'De estos archivos no entró nadie nuevo: en «No entraron» ves dónde está cada persona.') : ($filtro === 'error' ? '✓ Ningún número con error.' : ($filtro === 'funciona' ? 'Todavía no hay mensajes entregados en esta base.' . ($edita ? ' Escríbeles y aquí verás los números que funcionan.' : '') : 'No hay nadie en esta vista.'))) ?></p>

  <?php elseif ($filtro === 'fuera'): ?>
  <div class="tbl-wrap">
  <table class="cola tabla-base">
    <thead><tr><th>Nombre</th><th>Celular en el archivo</th><th>Por qué no entró</th><th>Archivo</th><?= $edita ? '<th></th>' : '' ?></tr></thead>
    <tbody>
    <?php foreach ($filas as $f): $seCorrige = WA_FUERA[$f['motivo']][1] ?? false; ?>
    <tr>
      <td><b><?= $f['nombre'] !== null && $f['nombre'] !== '' ? e($f['nombre']) : '<span class="muted">Sin nombre</span>' ?></b></td>
      <td data-col="Celular en el archivo" class="num-tel"><?= $tel($f['telefono']) !== '' ? e($tel($f['telefono'])) : '<span class="muted">—</span>' ?></td>
      <td data-col="Por qué no entró"><?= e($f['porque']) ?></td>
      <td data-col="Archivo" class="small muted"><?= e((string)$f['archivo']) ?></td>
      <?php if ($edita): ?>
      <td class="base-botones"><?php if ($seCorrige): ?>
        <button type="button" class="btn btn-ghost btn-mini" data-corregir="filafuera/<?= (int)$f['id'] ?>" data-nombre="<?= e((string)$f['nombre']) ?>" data-telefono="<?= e((string)$f['telefono']) ?>" data-nota="<?= e($f['porque']) ?>">Corregir y agregar</button>
        <button class="btn-enlace small" type="submit" form="formFila" formaction="<?= $accion('filafuera/' . (int)$f['id']) ?>" name="que" value="descartar">Descartar</button><?php endif; ?></td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <?php else: ?>
  <div class="tbl-wrap">
  <table class="cola tabla-base">
    <thead><tr><th>Contacto</th><th><?= $filtro === 'depurados' ? 'Por qué se depuró' : 'Su número' ?></th><th>Invitación</th><th>Barrio o vereda</th><?= $unida ? '<th>Vino de</th>' : '' ?><?= $edita ? '<th></th>' : '' ?></tr></thead>
    <tbody>
    <?php foreach ($filas as $c): [$situacion, $color] = wa_contacto_situacion($c); [$etiqueta, $tono, $explica] = $filtro === 'depurados' ? [...($motivoDepurado[$c['depurado_motivo']] ?? ['Depurado', 'tag-grey']), ''] : WA_NUMEROS[$c['numero']]; ?>
    <tr>
      <td><b><?= e($c['nombre']) ?></b><br><span class="muted num-tel"><?= e($tel($c['telefono'])) ?></span></td>
      <td data-col="<?= $filtro === 'depurados' ? 'Por qué se depuró' : 'Su número' ?>"><span class="tag <?= $tono ?>" <?= $explica ? 'data-tip="' . e($explica) . '" tabindex="0"' : '' ?>><?= $etiqueta ?></span><?= $filtro === 'depurados' ? '<br><span class="muted small">' . e(fecha_co($c['depurado_at'])) . '</span>' : '' ?></td>
      <td data-col="Invitación"><?php if (mb_strlen($situacion) > 32): ?><span class="small"><?= e($situacion) ?></span><?php else: ?><span class="tag <?= $color ?>"><?= e($situacion) ?></span><?php endif; ?></td>
      <td data-col="Barrio o vereda" class="small"><?= e($c['zona_nombre'] ?: ($c['ubicacion'] ?: '—')) ?></td>
      <?php if ($unida): ?><td data-col="Vino de" class="small muted"><?= e($c['lista_origen'] ?: $nombre) ?></td><?php endif; ?>
      <?php if ($edita): ?>
      <td class="base-botones">
        <?php if ($filtro === 'depurados'): ?><button class="btn btn-ghost btn-mini" type="submit" form="formFila" formaction="<?= $accion('contactobase/' . (int)$c['id']) ?>" name="que" value="restaurar">Restaurar</button><?php endif; ?>
        <button type="button" class="btn btn-ghost btn-mini" data-corregir="contactobase/<?= (int)$c['id'] ?>" data-nombre="<?= e($c['nombre']) ?>" data-telefono="<?= e($c['telefono']) ?>">Corregir</button>
        <?php if ($filtro !== 'depurados'): ?><button class="btn-enlace small" type="submit" form="formFila" formaction="<?= $accion('contactobase/' . (int)$c['id']) ?>" name="que" value="quitar" data-confirma="¿Quitar a <?= e($c['nombre']) ?> de la base? Queda en «Depurados» y lo puedes restaurar.">Quitar</button><?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>

  <?php if ($lista['paginas'] > 1): $pag = fn(int $n) => $ir(['f' => $filtro, 'm' => $motivo, 'q' => $q, 'p' => $n]) . '#lista'; ?>
  <div class="paginacion">
    <?php if ($lista['pagina'] > 1): ?><a class="btn btn-ghost btn-mini" href="<?= $pag($lista['pagina'] - 1) ?>">← Anterior</a><?php endif; ?>
    <span class="muted small">Página <?= num($lista['pagina']) ?> de <?= num($lista['paginas']) ?></span>
    <?php if ($lista['pagina'] < $lista['paginas']): ?><a class="btn btn-ghost btn-mini" href="<?= $pag($lista['pagina'] + 1) ?>">Siguiente →</a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php if ($unida): ?>
<section class="card" style="margin-top:14px">
  <h3>De dónde viene esta base</h3>
  <ul class="base-origenes">
    <?php foreach ($b['origenes'] as $o => $n): ?><li><b><?= e((string)$o) ?></b> <span class="muted"><?= $nContactos($n) ?></span></li><?php endforeach; ?>
  </ul>
  <?php if ($edita): ?>
  <form method="post" action="<?= $accion('separarbase') ?>" data-confirma="¿Separar esta base? Cada contacto vuelve a la base de donde vino. Los que agregaste después de unirlas se quedan aquí.">
    <?= $volver ?><button class="btn btn-ghost btn-mini" type="submit">Volver a separarlas</button></form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($b['cargas']): ?>
<section class="card" style="margin-top:14px">
  <h3>Archivos subidos a esta base</h3>
  <ul class="base-archivos">
    <?php foreach ($b['cargas'] as $g): ?>
    <li>
      <div><b><?= e((string)$g['archivo'] ?: 'Archivo sin nombre') ?></b> <span class="muted small"><?= e(fecha_co($g['created_at'])) ?><?= $g['usuario'] ? ' · ' . e($g['usuario']) : '' ?></span>
        <p class="small"><?= e($textoCarga($g['resumen'])) ?></p></div>
      <?php if ($edita): ?>
      <form method="post" action="<?= $accion('borrarcarga/' . (int)$g['id']) ?>" data-confirma="¿Borrar el historial de este archivo? Se borra su lista de «No entraron». Los contactos de la base siguen igual."><?= $volver ?><button class="btn-enlace small" type="submit">Borrar historial</button></form>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($edita): ?>
<dialog class="dlg" id="dlgNombre" aria-labelledby="dlgNombreT">
  <form method="post" action="<?= $accion('renombrarbase') ?>">
    <?= $volver ?>
    <h3 id="dlgNombreT">Cambiar el nombre de la base</h3>
    <label class="field"><span>Nombre</span><input name="nombre" maxlength="80" required value="<?= e($nombre) ?>" autocomplete="off"></label>
    <div class="dlg-pie"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button class="btn btn-primary" type="submit">Guardar nombre</button></div>
  </form>
</dialog>

<dialog class="dlg" id="dlgCorregir" aria-labelledby="dlgCorregirT">
  <form method="post">
    <?= $volver ?><input type="hidden" name="que" value="corregir">
    <h3 id="dlgCorregirT">Corregir contacto</h3>
    <p class="small nota-base" data-nota hidden></p>
    <p class="small base-error" data-error role="alert" hidden></p>
    <label class="field"><span>Nombre</span><input name="nombre" maxlength="150" required autocomplete="off"></label>
    <label class="field"><span>Celular (WhatsApp)</span><input name="telefono" type="tel" inputmode="numeric" data-tipo="celular" required autocomplete="off" placeholder="3XX XXX XXXX"></label>
    <div class="dlg-pie"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button class="btn btn-primary" type="submit">Guardar</button></div>
  </form>
</dialog>

<script>
(() => {
  const RUTA = <?= json_encode(url('whatsapp/')) ?>, BORRADOR = <?= json_encode($borrador ?: null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?: 'null' ?>;
  const corregir = document.getElementById('dlgCorregir'), form = corregir.querySelector('form');

  function abrirCorregir(x) {
    form.action = RUTA + x.ruta;
    form.nombre.value = x.nombre || ''; form.telefono.value = x.telefono || '';
    const nuevo = x.ruta.startsWith('filafuera'), nota = form.querySelector('[data-nota]'), error = form.querySelector('[data-error]');
    document.getElementById('dlgCorregirT').textContent = nuevo ? 'Corregir y agregar a la base' : 'Corregir contacto';
    form.querySelector('.btn-primary').textContent = nuevo ? 'Agregar a la base' : 'Guardar';
    nota.hidden = !x.nota; nota.textContent = x.nota ? (x.telefono ? `En el archivo venía «${x.telefono}». ` : '') + x.nota + '.' : '';
    error.hidden = !x.error; error.textContent = x.error || '';
    corregir.showModal();
    (nuevo && !x.nombre ? form.nombre : form.telefono).focus();
  }

  document.addEventListener('click', e => {
    const c = e.target.closest('[data-corregir]'), a = e.target.closest('[data-abrir]');
    if (c) abrirCorregir({ ruta: c.dataset.corregir, nombre: c.dataset.nombre, telefono: c.dataset.telefono, nota: c.dataset.nota });
    else if (a) document.getElementById(a.dataset.abrir).showModal();
    else if (e.target.closest('[data-cerrar]') || e.target.matches('dialog')) e.target.closest('dialog').close();
  });
  document.addEventListener('submit', e => {
    const texto = (e.submitter && e.submitter.dataset.confirma) || e.target.dataset.confirma;
    if (texto && !confirm(texto)) e.preventDefault();
  });
  if (BORRADOR) abrirCorregir(BORRADOR);

  // Cuántos se van a depurar según lo marcado
  const depurar = document.getElementById('formDepurar');
  if (depurar) {
    const tipos = [...depurar.querySelectorAll('[data-n]')], boton = document.getElementById('btnDepurar');
    const contar = () => {
      const n = tipos.filter(t => t.checked).reduce((s, t) => s + Number(t.dataset.n), 0);
      boton.disabled = !n; boton.textContent = n ? `Depurar ${n.toLocaleString('es-CO')} ${n === 1 ? 'número' : 'números'}` : 'Marca qué depurar';
    };
    tipos.forEach(t => t.addEventListener('change', contar)); contar();
  }
})();
</script>
<?php endif; ?>
