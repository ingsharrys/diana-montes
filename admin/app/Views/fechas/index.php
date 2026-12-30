<?php
use Models\FechaEspecial;

if (!$listo): ?>
    <p class="alert alert-error">La tabla <code>fechas_especiales</code> todavía no existe. Ejecuta el SQL de instalación antes de activar este módulo.</p>
<?php return; endif;

$meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$diasSemana = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
$colorEstado = ['borrador' => 'tag-grey', 'publicado' => 'tag-green'];
$total = array_sum(array_map('intval', $conteo));
$filtros = ['q' => $q, 'ambito' => $ambito, 'estado' => $estado, 'anio' => $anio, 'mes' => $mes];
$enlace = fn(array $extra = []) => url_con('fechas', array_merge($filtros, $extra));
$ocultos = function () use ($q, $ambito, $estado, $anio, $mes, $listado): string {
    return '<input type="hidden" name="q" value="' . e($q) . '">'
         . '<input type="hidden" name="filtro_ambito" value="' . e($ambito) . '">'
         . '<input type="hidden" name="filtro_estado" value="' . e($estado) . '">'
         . '<input type="hidden" name="anio" value="' . (int) $anio . '">'
         . '<input type="hidden" name="vista_mes" value="' . (int) $mes . '">'
         . '<input type="hidden" name="pagina" value="' . (int) $listado['pagina'] . '">';
};
$form = $edita ? ($editar ?: ($nuevo ? [
    'id' => 0,
    'ambito' => 'garzon',
    'categoria' => 'conmemoracion',
    'periodicidad' => 'anual',
    'duracion_dias' => 1,
    'destacada' => 0,
] : null)) : null;
if ($form !== null && $borrador && (int) ($borrador['id'] ?? 0) === (int) ($form['id'] ?? 0)) {
    $permitidos = array_flip(['titulo', 'descripcion', 'ambito', 'categoria', 'periodicidad', 'mes', 'dia', 'duracion_dias', 'fecha_inicio', 'fecha_fin', 'fuente_url', 'destacada', 'wa_enviar', 'wa_plantilla_id', 'wa_genero']);
    $form = array_merge($form, array_intersect_key($borrador, $permitidos));
}
// Saludo por WhatsApp de cada fecha: activo, pedido pero sin salir (borrador o sin plantilla) o sin saludo
$waOc = $wa['ocasiones'] ?? [];
$waIcono = function (int $id) use ($waOc): string {
    $o = $waOc[$id] ?? null;
    if (!$o || !$o['plantilla_id']) return '';
    return $o['activa'] ? ' <span title="Saludo por WhatsApp activo">💬</span>' : ' <span title="Saludo por WhatsApp listo; sale cuando la fecha esté publicada" style="opacity:.5">💬</span>';
};
$mesActual = new DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes));
$mesAnterior = $mesActual->modify('-1 month');
$mesSiguiente = $mesActual->modify('+1 month');
$inicioSemana = (int) $mesActual->format('N') - 1;
$cantidadDias = (int) $mesActual->format('t');
$eventosDelMes = [];
foreach ($calendario as $dia => $items) foreach ($items as $item) $eventosDelMes[(int) $item['id']] = true;
?>

<style>
/* Aislado de los estilos generales del administrador */
.fec-agenda-bar{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:14px}
.fec-agenda-bar h3{margin:0}
.fec-cal-scroll{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}
.fec-matrix{display:grid;grid-template-columns:repeat(7,minmax(102px,1fr));gap:5px;min-width:750px}
.fec-weekday{text-align:center;font-weight:700;font-size:12px;color:var(--muted,#6f7277);padding:8px}
.fec-empty{background:#f5f3f4;min-height:105px;border-radius:9px}
.fec-day{min-height:105px;background:#fff;border:1px solid var(--line,#e7dfe3);border-radius:9px;padding:7px;min-width:0}
.fec-today{border:2px solid #B42D69}
.fec-day-num{display:inline-block;font-size:12px;font-weight:700;color:#1F2328;margin-bottom:7px}
.fec-day-link{display:block;white-space:normal;font-size:11px;line-height:1.35;padding:5px 6px;margin-bottom:5px;border-radius:6px;background:#f9e7ef;color:#8f214d;text-decoration:none;overflow-wrap:anywhere}
.fec-day-link:hover{background:#efd2df;color:#791a41}
.fec-day-link.is-draft{background:#f0f0f0;color:#555}
.fec-day-link:focus-visible{outline:2px solid #B42D69;outline-offset:2px}
.fec-day-note{font-size:10px;color:#777;display:block;margin-top:3px}
.fec-form-help{font-size:12px;color:var(--muted,#676970);line-height:1.65}
.fec-optional{font-size:11px;color:var(--muted,#777)}
.fec-metadata{font-size:12px;color:var(--muted,#777)}
.fec-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.fec-category{font-size:11px;color:#777}
.fec-status{white-space:nowrap}
.fec-form-group[hidden]{display:none!important}
.fec-wa{border:1.5px solid var(--line);border-radius:12px;padding:12px 14px}
.fec-wa legend{font-weight:700;padding:0 6px}
#fec-wa-campos[hidden]{display:none!important}
.fec-month-nav{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.fec-month-title{font-weight:700;min-width:170px;text-align:center}
.fec-filter-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.fec-filter-row input,.fec-filter-row select{max-width:240px}
@media(max-width:700px){.fec-matrix{min-width:740px}.fec-cal-scroll{border-radius:10px}.fec-agenda-bar h3{font-size:16px}}
@media(prefers-reduced-motion:reduce){.fec-day-link{scroll-behavior:auto}}
</style>

<div class="toolbar">
  <a class="btn <?= $estado === '' ? 'btn-primary' : 'btn-ghost' ?> btn-mini" href="<?= e($enlace(['estado' => '', 'pagina' => 1])) ?>">Todas (<?= num($total) ?>)</a>
  <?php foreach (FechaEspecial::ESTADOS as $k => $etiqueta): ?>
    <a class="btn <?= $estado === $k ? 'btn-primary' : 'btn-ghost' ?> btn-mini" href="<?= e($enlace(['estado' => $k, 'pagina' => 1])) ?>">
      <?= e($etiqueta) ?> (<?= num((int) ($conteo[$k] ?? 0)) ?>)
    </a>
  <?php endforeach; ?>
  <?php if ($edita): ?><a class="btn btn-primary btn-mini" style="margin-left:auto" href="<?= e($enlace(['nuevo' => 1])) ?>#formulario">+ Nueva fecha especial</a><?php endif; ?>
</div>

<form class="toolbar fec-filter-row" method="get" action="<?= e(url('fechas')) ?>">
  <?php if (defined('USE_REWRITE') && USE_REWRITE === false): ?><input type="hidden" name="url" value="fechas"><?php endif; ?>
  <input type="hidden" name="estado" value="<?= e($estado) ?>">
  <input type="hidden" name="anio" value="<?= (int) $anio ?>">
  <input type="hidden" name="mes" value="<?= (int) $mes ?>">
  <input type="search" name="q" maxlength="100" placeholder="Buscar fecha o celebración…" value="<?= e($q) ?>">
  <select name="ambito" aria-label="Filtrar por ámbito">
    <option value="">Todos los ámbitos</option>
    <?php foreach (FechaEspecial::AMBITOS as $k => $texto): ?>
      <option value="<?= e($k) ?>" <?= $ambito === $k ? 'selected' : '' ?>><?= e($texto) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-ghost btn-mini" type="submit">Buscar / filtrar</button>
  <a class="btn btn-ghost btn-mini" href="<?= e(url('fechas')) ?>">Limpiar</a>
</form>

<section class="card" style="margin-bottom:14px">
  <div class="fec-agenda-bar">
    <div>
      <h3>Calendario de fechas especiales</h3>
      <p class="muted small"><?= count($eventosDelMes) ?> conmemoraciones en el mes · Colombia, Huila y Garzón</p>
    </div>
    <div class="fec-month-nav">
      <a class="btn btn-ghost btn-mini" aria-label="Mes anterior" href="<?= e($enlace(['anio' => $mesAnterior->format('Y'), 'mes' => $mesAnterior->format('n'), 'pagina' => 1])) ?>">←</a>
      <span class="fec-month-title"><?= e($meses[$mes]) ?> <?= (int) $anio ?></span>
      <a class="btn btn-ghost btn-mini" aria-label="Mes siguiente" href="<?= e($enlace(['anio' => $mesSiguiente->format('Y'), 'mes' => $mesSiguiente->format('n'), 'pagina' => 1])) ?>">→</a>
      <a class="btn btn-ghost btn-mini" href="<?= e($enlace(['anio' => date('Y'), 'mes' => date('n')])) ?>">Hoy</a>
    </div>
  </div>
  <div class="fec-cal-scroll" role="region" aria-label="Calendario mensual; desplázate horizontalmente en pantallas pequeñas" tabindex="0">
    <div class="fec-matrix">
      <?php foreach ($diasSemana as $nombreDia): ?><div class="fec-weekday"><?= e($nombreDia) ?></div><?php endforeach; ?>
      <?php for ($i = 0; $i < $inicioSemana; $i++): ?><div class="fec-empty" aria-hidden="true"></div><?php endfor; ?>
      <?php for ($n = 1; $n <= $cantidadDias; $n++):
        $clave = sprintf('%04d-%02d-%02d', $anio, $mes, $n);
        $items = $calendario[$clave] ?? [];
        $hoy = $clave === date('Y-m-d'); ?>
        <div class="fec-day <?= $hoy ? 'fec-today' : '' ?>">
          <span class="fec-day-num" <?= $hoy ? 'aria-current="date"' : '' ?>><?= $n ?></span>
          <?php foreach ($items as $item): ?>
            <<?= $edita ? 'a href="' . e($enlace(['editar' => (int) $item['id']])) . '#formulario"' : 'span' ?> class="fec-day-link <?= $item['estado'] !== 'publicado' ? 'is-draft' : '' ?>"
               title="<?= e(FechaEspecial::AMBITOS[$item['ambito']] . ' · ' . FechaEspecial::ESTADOS[$item['estado']]) ?>">
              <?= $item['destacada'] ? '★ ' : '' ?><?= e($item['titulo']) ?><?= $item['es_inicio'] ? $waIcono((int) $item['id']) : '' ?>
              <?php if ($item['estado'] !== 'publicado'): ?><span class="fec-day-note">Borrador</span><?php endif; ?>
            </<?= $edita ? 'a' : 'span' ?>>
          <?php endforeach; ?>
        </div>
      <?php endfor; ?>
    </div>
  </div>
  <p class="fec-form-help" style="margin-top:10px">En gris: borradores. En rosa: publicadas. Este calendario incluye ambos estados; el campo «ámbito» y los botones de estado permiten filtrarlos.</p>
</section>

<?php if ($form !== null): $esNueva = empty($form['id']); $repite = ($form['periodicidad'] ?? 'anual') === 'anual'; ?>
<section class="card card-form" id="formulario" style="margin-bottom:14px">
  <h3><?= $esNueva ? 'Registrar fecha especial' : 'Editar fecha especial #' . (int) $form['id'] ?></h3>
  <p class="fec-form-help" style="margin-bottom:12px">Las fechas fijas se repiten automáticamente todos los años. Para festivales con programación variable, utiliza «Fecha específica» y registra cada edición.</p>
  <form method="post" action="<?= e(url('fechas/guardar')) ?>" novalidate>
    <?= \Core\Csrf::campo() ?>
    <input type="hidden" name="id" value="<?= (int) ($form['id'] ?? 0) ?>">
    <div class="form-grid">
      <label class="field full"><span>Título *</span>
        <input name="titulo" required minlength="3" maxlength="180" placeholder="Ej. Día de San José" value="<?= e($form['titulo'] ?? '') ?>">
      </label>
      <label class="field"><span>Ámbito *</span>
        <select name="ambito">
          <?php foreach (FechaEspecial::AMBITOS as $k => $texto): ?>
            <option value="<?= e($k) ?>" <?= ($form['ambito'] ?? '') === $k ? 'selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>Categoría *</span>
        <select name="categoria">
          <?php foreach (FechaEspecial::CATEGORIAS as $k => $texto): ?>
            <option value="<?= e($k) ?>" <?= ($form['categoria'] ?? '') === $k ? 'selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>Tipo de fecha *</span>
        <select name="periodicidad" id="fec-periodicidad">
          <?php foreach (FechaEspecial::PERIODICIDADES as $k => $texto): ?>
            <option value="<?= e($k) ?>" <?= ($form['periodicidad'] ?? 'anual') === $k ? 'selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="field fec-form-group" data-modo="anual" <?= !$repite ? 'hidden' : '' ?>>
        <span>Fecha anual y duración</span>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <label style="flex:1;min-width:95px"><span class="fec-optional">Mes</span>
            <select name="mes">
              <option value="">Elegir mes</option>
              <?php foreach ($meses as $numero => $nombre): ?>
                <option value="<?= $numero ?>" <?= (int) ($form['mes'] ?? 0) === $numero ? 'selected' : '' ?>><?= e($nombre) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label style="flex:1;min-width:70px"><span class="fec-optional">Día</span>
            <input type="number" name="dia" min="1" max="31" value="<?= e((string) ($form['dia'] ?? '')) ?>">
          </label>
          <label style="flex:1;min-width:84px"><span class="fec-optional">Días de duración</span>
            <input type="number" name="duracion_dias" min="1" max="31" value="<?= e((string) ($form['duracion_dias'] ?? 1)) ?>">
          </label>
        </div>
      </div>
      <div class="field fec-form-group" data-modo="puntual" <?= $repite ? 'hidden' : '' ?>>
        <span>Fecha específica (hasta 90 días)</span>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <label style="flex:1;min-width:120px"><span class="fec-optional">Inicio</span>
            <input type="date" name="fecha_inicio" value="<?= e($form['fecha_inicio'] ?? '') ?>">
          </label>
          <label style="flex:1;min-width:120px"><span class="fec-optional">Fin (opcional)</span>
            <input type="date" name="fecha_fin" value="<?= e($form['fecha_fin'] ?? '') ?>">
          </label>
        </div>
      </div>
      <label class="field full"><span>Descripción o notas</span>
        <textarea name="descripcion" rows="3" maxlength="4000" style="width:100%;border:1.5px solid var(--line);border-radius:10px;padding:10px;font:inherit" placeholder="Qué se conmemora, ideas de contenido y contexto…"><?= e($form['descripcion'] ?? '') ?></textarea>
      </label>
      <label class="field full"><span>Fuente para verificar la fecha <span class="fec-optional">(opcional, HTTPS)</span></span>
        <input name="fuente_url" type="url" maxlength="700" placeholder="https://sitio-oficial.gov.co/..." value="<?= e($form['fuente_url'] ?? '') ?>">
      </label>
      <label class="full small"><input type="checkbox" name="destacada" value="1" <?= !empty($form['destacada']) ? 'checked' : '' ?>> Destacar esta fecha en el calendario</label>
      <?php if ($wa):
        $oc = $waOc[(int) ($form['id'] ?? 0)] ?? null;
        $waEnviar = array_key_exists('wa_enviar', $form) ? ($form['wa_enviar'] ?? '') === '1' : (bool) ($oc['plantilla_id'] ?? false);
        $waPlantilla = (int) ($form['wa_plantilla_id'] ?? ($oc['plantilla_id'] ?? 0));
        $waGenero = (string) ($form['wa_genero'] ?? ($oc['genero'] ?? ''));
        $aud = $wa['audiencias']; ?>
      <fieldset class="full fec-wa">
        <legend>💬 Saludo por WhatsApp</legend>
        <input type="hidden" name="wa_form" value="1">
        <label class="small"><input type="checkbox" name="wa_enviar" value="1" id="fec-wa-enviar" <?= $waEnviar ? 'checked' : '' ?>>
          Enviar un saludo por WhatsApp ese día a los registros de la panel</label>
        <div class="form-grid" id="fec-wa-campos" style="margin-top:10px" <?= $waEnviar ? '' : 'hidden' ?>>
          <label class="field"><span>Plantilla</span>
            <select name="wa_plantilla_id"><option value="0">Elige una plantilla aprobada…</option>
              <?php foreach ($wa['plantillas'] as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $waPlantilla === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?>
            </select></label>
          <label class="field"><span>A quién</span>
            <select name="wa_genero">
              <?php foreach (WA_FECHA_PUBLICOS as $k => $t): if ($k !== '' && !isset($aud[$k])) continue; ?>
                <option value="<?= e($k) ?>" <?= $waGenero === $k ? 'selected' : '' ?>><?= e($t) ?> (<?= num((int) ($aud[$k] ?? 0)) ?>)</option>
              <?php endforeach; ?>
            </select></label>
          <p class="full fec-form-help">Sale el <b>primer día</b> de la fecha, desde las 9 a. m., y <b>solo si la fecha está Publicada</b>. Solo lo reciben quienes aceptaron el tratamiento de datos y no se han dado de baja; el número entre paréntesis es cuántos son hoy.
            Por ejemplo, el Día del Hombre: “Solo hombres”. <?php if (!$wa['plantillas']): ?><b style="color:var(--bad)">No hay plantillas aprobadas: créalas en WhatsApp › Plantillas (por ejemplo saludo_fecha_especial).</b><?php endif; ?>
            El seguimiento de lo enviado está en <a href="<?= e(url('whatsapp/seguimiento')) ?>">WhatsApp › Seguimiento</a>.</p>
          <?php if ($oc && $oc['plantilla_id'] && !$oc['activa']): ?><p class="full small" style="color:var(--warn)">⏸ El saludo está configurado pero no saldrá mientras la fecha siga en borrador.</p><?php endif; ?>
        </div>
      </fieldset>
      <?php endif; ?>
      <div class="full form-actions">
        <button class="btn btn-primary" type="submit"><?= $esNueva ? 'Guardar borrador' : 'Guardar cambios' ?></button>
        <a class="btn btn-ghost" href="<?= e($enlace()) ?>">Cancelar</a>
      </div>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <h3>Fechas registradas <span class="tag tag-grey small"><?= num($listado['total']) ?></span></h3>
  <p class="muted small" style="margin-bottom:12px">Una fecha especial no es necesariamente un festivo oficial. Los borradores permanecen visibles para el administrador y no se consideran publicados.</p>
  <div class="tbl-wrap">
    <table class="cola">
      <tr>
        <th>Fecha y celebración</th><th>Ámbito / categoría</th><th>Periodicidad</th><th>Estado</th><?php if ($edita): ?><th style="min-width:210px">Acciones</th><?php endif; ?>
      </tr>
      <?php if (!$listado['registros']): ?>
        <tr><td colspan="5" class="muted" style="padding:28px;text-align:center">No hay fechas especiales para los filtros seleccionados.</td></tr>
      <?php endif; ?>
      <?php foreach ($listado['registros'] as $f):
        $anual = $f['periodicidad'] === 'anual';
        $cuando = $anual
          ? sprintf('%02d/%02d (cada año)', (int) $f['dia'], (int) $f['mes'])
          : date('d/m/Y', strtotime((string) $f['fecha_inicio'])) . (
              $f['fecha_fin'] && $f['fecha_fin'] !== $f['fecha_inicio']
              ? ' - ' . date('d/m/Y', strtotime((string) $f['fecha_fin'])) : ''); ?>
        <tr>
          <td style="max-width:380px">
            <strong><?= e($f['titulo']) ?></strong><?= !empty($f['destacada']) ? ' ★' : '' ?><?= $waIcono((int) $f['id']) ?>
            <div class="muted small"><?= e($cuando) ?> · #<?= (int) $f['id'] ?></div>
            <?php if (!empty($f['descripcion'])): ?><p class="small" style="margin:5px 0;white-space:pre-line;overflow-wrap:anywhere"><?= e(mb_strimwidth((string) $f['descripcion'], 0, 180, '…', 'UTF-8')) ?></p><?php endif; ?>
          </td>
          <td class="small">
            <?= e(FechaEspecial::AMBITOS[$f['ambito']] ?? $f['ambito']) ?><br>
            <span class="fec-category"><?= e(FechaEspecial::CATEGORIAS[$f['categoria']] ?? $f['categoria']) ?></span>
          </td>
          <td class="small"><?= e(FechaEspecial::PERIODICIDADES[$f['periodicidad']] ?? $f['periodicidad']) ?></td>
          <td class="fec-status"><span class="tag <?= $colorEstado[$f['estado']] ?? 'tag-grey' ?> small"><?= e(FechaEspecial::ESTADOS[$f['estado']] ?? $f['estado']) ?></span></td>
          <?php if ($edita): ?>
          <td>
            <div class="fec-actions">
              <a class="btn btn-ghost btn-mini" href="<?= e($enlace(['editar' => (int) $f['id']])) ?>#formulario">Editar</a>
              <?php $siguienteEstado = $f['estado'] === 'publicado' ? 'borrador' : 'publicado'; ?>
              <form method="post" action="<?= e(url('fechas/estado')) ?>">
                <?= \Core\Csrf::campo() ?><?= $ocultos() ?>
                <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                <input type="hidden" name="estado" value="<?= e($siguienteEstado) ?>">
                <button class="btn <?= $siguienteEstado === 'publicado' ? 'btn-primary' : 'btn-ghost' ?> btn-mini" type="submit"><?= $siguienteEstado === 'publicado' ? 'Publicar' : 'Ocultar' ?></button>
              </form>
              <form method="post" action="<?= e(url('fechas/eliminar')) ?>" onsubmit="return confirm('¿Eliminar definitivamente esta fecha especial?')">
                <?= \Core\Csrf::campo() ?><?= $ocultos() ?>
                <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                <button class="btn btn-ghost btn-mini txt-peligro" type="submit">Eliminar</button>
              </form>
            </div>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <?php if ($listado['paginas'] > 1): ?>
    <div class="paginacion">
      <?php if ($listado['pagina'] > 1): ?><a class="btn btn-ghost btn-mini" href="<?= e($enlace(['pagina' => $listado['pagina'] - 1])) ?>">← Anterior</a><?php endif; ?>
      <span class="muted small">Página <?= (int) $listado['pagina'] ?> de <?= (int) $listado['paginas'] ?></span>
      <?php if ($listado['pagina'] < $listado['paginas']): ?><a class="btn btn-ghost btn-mini" href="<?= e($enlace(['pagina' => $listado['pagina'] + 1])) ?>">Siguiente →</a><?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<script>
(function () {
    const selector = document.getElementById('fec-periodicidad');
    if (!selector) return;
    function actualizarCampos() {
        document.querySelectorAll('.fec-form-group').forEach(function (grupo) {
            const visible = grupo.dataset.modo === selector.value;
            grupo.hidden = !visible;
            grupo.querySelectorAll('input,select').forEach(function (control) {
                control.disabled = !visible;
            });
        });
    }
    selector.addEventListener('change', actualizarCampos);
    actualizarCampos();
})();
  // Saludo por WhatsApp: mostrar plantilla y público solo si se marca enviar
  (function () {
    var c = document.getElementById('fec-wa-enviar'), campos = document.getElementById('fec-wa-campos');
    if (c && campos) c.addEventListener('change', function () { campos.hidden = !c.checked; });
  })();
</script>
