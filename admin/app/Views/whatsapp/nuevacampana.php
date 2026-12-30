<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php if (!$campanasListas): ?>
  <div class="activar-red" style="margin-top:14px"><span class="ar-ico">📣</span><span class="ar-txt"><b>Los mensajes masivos aún no están activos</b>
    La dirección debe pulsar "Actualizar plataforma" en la Vista rápida.</span></div>
<?php return; endif; ?>
<?php
$v = $previo ?? [];
$f = wa_campana_filtros($v['filtros'] ?? []);
if (!$contactosListos) $f['base'] = 'red';
$marcado = fn(array $lista, $id) => in_array((int)$id, $lista, true) ? 'checked' : '';
$nContactos = (int)$baseContactos['total'];
?>

<p style="margin-top:14px"><a class="btn btn-ghost btn-mini" href="<?= url('whatsapp/campanas') ?>">← Volver a los envíos</a></p>

<?php if (!$plantillas): ?>
<section class="card" style="margin-top:12px;border-left:4px solid var(--warn)">
  <h3>Primero necesitas una plantilla aprobada</h3>
  <p class="small" style="line-height:1.6">WhatsApp solo deja escribirle primero a alguien con una plantilla aprobada por Meta.
    Para escribir un texto distinto en cada envío, crea en la pestaña <a href="<?= url('whatsapp/plantillas') ?>">Plantillas</a> la sugerida
    <code>mensaje_campana</code> («Hola, {{1}}. Te compartimos un mensaje del equipo de Diana Montes: {{2}}…»). Cuando Meta la apruebe, vuelve aquí.</p>
</section>
<?php return; endif; ?>

<form method="post" action="<?= url('whatsapp/crearcampana') ?>" id="formCampana" class="campana-grid" style="margin-top:12px">
  <?= \Core\Csrf::campo() ?>
  <input type="hidden" name="confirmar_total" id="confirmarTotal" value="-1">
  <div class="campana-pasos">

    <section class="card">
      <h3><span class="paso-n">1</span> ¿A quién le llega?</h3>

      <div class="base-envio" role="radiogroup" aria-label="Base a la que le llega">
        <label><input type="radio" name="base" value="red" <?= $f['base'] === 'red' ? 'checked' : '' ?>>
          <span class="be-ico" aria-hidden="true">👥</span><b>Registros de la red</b><small><?= num((int)$baseRed) ?> aceptaron mensajes</small></label>
        <label <?= $contactosListos ? '' : 'class="be-off"' ?>><input type="radio" name="base" value="contactos" <?= $f['base'] === 'contactos' ? 'checked' : '' ?> <?= $contactosListos ? '' : 'disabled' ?>>
          <span class="be-ico" aria-hidden="true">📇</span><b>Contactos subidos</b><small><?= $contactosListos ? num($nContactos) . ' pueden recibirlo' : 'Falta actualizar' ?></small></label>
        <label <?= $contactosListos ? '' : 'class="be-off"' ?>><input type="radio" name="base" value="ambos" <?= $f['base'] === 'ambos' ? 'checked' : '' ?> <?= $contactosListos ? '' : 'disabled' ?>>
          <span class="be-ico" aria-hidden="true">✚</span><b>Los dos</b><small><?= $contactosListos ? num((int)$baseRed + $nContactos) . ' personas' : 'Falta actualizar' ?></small></label>
      </div>
      <?php if (!$contactosListos): ?>
        <p class="small nota-base">Para enviar también a los contactos que subiste en «Contactos por invitar», la dirección debe pulsar <b>Actualizar plataforma</b> en la Vista rápida.</p>
      <?php endif; ?>
      <p class="muted small" id="introBase" style="margin:10px 0"></p>
      <p class="small nota-base" id="notaContactos" hidden>No les llega a los contactos que respondieron <b>No</b>, se dieron de baja, pidieron borrar sus datos o cuya invitación no se pudo entregar.
        Escríbeles solo lo importante: si muchos bloquean o reportan el número, Meta baja la calidad y el límite de envíos.</p>

      <div class="filtro-bloque">
        <span class="field-titulo">Barrios, veredas y corregimientos</span>
        <div class="seg">
          <label><input type="radio" name="zona_tipo" value="" <?= $f['zona_tipo'] === '' ? 'checked' : '' ?>> Todo el municipio</label>
          <label><input type="radio" name="zona_tipo" value="urbano" <?= $f['zona_tipo'] === 'urbano' ? 'checked' : '' ?>> Casco urbano</label>
          <label><input type="radio" name="zona_tipo" value="rural" <?= $f['zona_tipo'] === 'rural' ? 'checked' : '' ?>> Zona rural</label>
        </div>
        <details class="lista-filtro" <?= $f['zonas'] ? 'open' : '' ?>>
          <summary>Elegir barrios o veredas <span class="cuenta-sel" data-de="zonas[]"></span></summary>
          <input type="search" class="buscar-lista" placeholder="Buscar barrio o vereda…" aria-label="Buscar barrio o vereda">
          <div class="checks">
            <?php foreach ($zonas as $z): ?>
              <label><input type="checkbox" name="zonas[]" value="<?= (int)$z['id'] ?>" <?= $marcado($f['zonas'], $z['id']) ?>> <?= e(zona_etiqueta($z)) ?></label>
            <?php endforeach; ?>
          </div>
        </details>
      </div>

      <div id="filtrosContactos" <?= $f['base'] === 'contactos' ? '' : 'hidden' ?>>
        <?php
        // La base elegida sale siempre, aunque nadie pueda recibirlo: si faltara, el envío quedaría para todas
        if ($f['lista'] !== '' && !in_array($f['lista'], array_column($baseContactos['listas'], 0), true)) $baseContactos['listas'][] = [$f['lista'], 0];
        if (count($baseContactos['listas']) > 1 || $f['lista'] !== ''): ?>
        <div class="filtro-bloque">
          <label class="field"><span>Base</span>
            <select name="lista">
              <option value="">Todas tus bases</option>
              <?php foreach ($baseContactos['listas'] as [$lista, $n]): ?>
                <option value="<?= e($lista) ?>" <?= $f['lista'] === $lista ? 'selected' : '' ?>><?= e($lista) ?> (<?= num($n) ?>)</option>
              <?php endforeach; ?>
            </select></label>
        </div>
        <?php endif; ?>
        <div class="filtro-bloque">
          <span class="field-titulo">Invitación</span>
          <div class="seg">
            <label><input type="radio" name="invitacion" value="" <?= $f['invitacion'] === '' ? 'checked' : '' ?>> Todos</label>
            <label><input type="radio" name="invitacion" value="entregada" <?= $f['invitacion'] === 'entregada' ? 'checked' : '' ?>> Les llegó la invitación</label>
            <label><input type="radio" name="invitacion" value="leida" <?= $f['invitacion'] === 'leida' ? 'checked' : '' ?>> La leyeron</label>
          </div>
        </div>
      </div>

      <div id="filtrosRed" <?= $f['base'] === 'red' ? '' : 'hidden' ?>>
      <div class="filtro-bloque">
        <details class="lista-filtro" <?= $f['lideres'] ? 'open' : '' ?>>
          <summary>Por líder o coordinador <span class="cuenta-sel" data-de="lideres[]"></span></summary>
          <input type="search" class="buscar-lista" placeholder="Buscar líder…" aria-label="Buscar líder">
          <div class="checks">
            <?php foreach ($lideres as $l): ?>
              <label><input type="checkbox" name="lideres[]" value="<?= (int)$l['id'] ?>" <?= $marcado($f['lideres'], $l['id']) ?>> <?= e($l['nombre']) ?></label>
            <?php endforeach; ?>
            <?php if (!$lideres): ?><span class="muted small">No hay líderes activos.</span><?php endif; ?>
          </div>
        </details>
      </div>

      <div class="filtro-bloque">
        <details class="lista-filtro" <?= $f['puestos'] ? 'open' : '' ?>>
          <summary>Por puesto de votación <span class="cuenta-sel" data-de="puestos[]"></span></summary>
          <input type="search" class="buscar-lista" placeholder="Buscar puesto…" aria-label="Buscar puesto">
          <div class="checks">
            <?php foreach ($puestos as $p): ?>
              <label><input type="checkbox" name="puestos[]" value="<?= (int)$p['id'] ?>" <?= $marcado($f['puestos'], $p['id']) ?>> <?= e($p['nombre']) ?></label>
            <?php endforeach; ?>
          </div>
        </details>
      </div>

      <div class="filtro-bloque">
        <span class="field-titulo">Nivel de compromiso</span>
        <div class="chips-check">
          <?php foreach (COMPROMISOS as $k => $t): ?>
            <label><input type="checkbox" name="niveles[]" value="<?= $k ?>" <?= in_array($k, $f['niveles'], true) ? 'checked' : '' ?>><span><?= e($t) ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>

      <details class="filtro-mas" <?= ($f['genero'] || $f['edad_min'] || $f['edad_max'] || $f['profesiones'] || $f['red'] || $f['verificados'] || $f['promotores']) ? 'open' : '' ?>>
        <summary>Más filtros: género, edad, profesión, red de un promotor</summary>
        <div class="filtro-bloque">
          <span class="field-titulo">Género</span>
          <div class="seg">
            <label><input type="radio" name="genero" value="" <?= $f['genero'] === '' ? 'checked' : '' ?>> Todos</label>
            <label><input type="radio" name="genero" value="mujer" <?= $f['genero'] === 'mujer' ? 'checked' : '' ?>> Mujeres</label>
            <label><input type="radio" name="genero" value="hombre" <?= $f['genero'] === 'hombre' ? 'checked' : '' ?>> Hombres</label>
          </div>
        </div>
        <div class="filtro-bloque">
          <span class="field-titulo">Edad</span>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <input type="number" name="edad_min" id="edadMin" min="14" max="120" placeholder="Desde" value="<?= $f['edad_min'] ?: '' ?>" style="width:90px" aria-label="Edad desde">
            <span class="muted">a</span>
            <input type="number" name="edad_max" id="edadMax" min="14" max="120" placeholder="Hasta" value="<?= $f['edad_max'] ?: '' ?>" style="width:90px" aria-label="Edad hasta">
            <span class="muted small">años</span>
            <?php foreach (WA_RANGOS_EDAD as $r => $t): [$a, $b] = explode('-', $r); ?>
              <button type="button" class="btn btn-ghost btn-mini" data-edad="<?= $a ?>,<?= $b ?>"><?= e($t) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="filtro-bloque">
          <details class="lista-filtro" <?= $f['profesiones'] ? 'open' : '' ?>>
            <summary>Por profesión u oficio <span class="cuenta-sel" data-de="profesiones[]"></span></summary>
            <input type="search" class="buscar-lista" placeholder="Buscar profesión…" aria-label="Buscar profesión">
            <div class="checks">
              <?php foreach ($profesiones as $p): ?>
                <label><input type="checkbox" name="profesiones[]" value="<?= (int)$p['id'] ?>" <?= $marcado($f['profesiones'], $p['id']) ?>> <?= e($p['nombre']) ?></label>
              <?php endforeach; ?>
            </div>
          </details>
        </div>
        <div class="filtro-bloque">
          <label class="field"><span>Red de un promotor (él y todos los que invitó, en cadena)</span>
            <select name="red">
              <option value="0">— Ninguno —</option>
              <?php foreach ($promotores as $p): ?>
                <option value="<?= (int)$p['id'] ?>" <?= $f['red'] === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['nombre']) ?> (<?= num((int)$p['invitados']) ?> invitados directos)</option>
              <?php endforeach; ?>
            </select></label>
        </div>
        <div class="filtro-bloque chips-check">
          <label><input type="checkbox" name="verificados" value="1" <?= $f['verificados'] ? 'checked' : '' ?>><span>Solo verificados por llamada</span></label>
          <label><input type="checkbox" name="promotores" value="1" <?= $f['promotores'] ? 'checked' : '' ?>><span>Solo promotores (han invitado a alguien)</span></label>
        </div>
      </details>
      </div>
    </section>

    <section class="card" style="margin-top:16px">
      <h3><span class="paso-n">2</span> ¿Qué mensaje?</h3>
      <div class="form-grid">
        <label class="field full"><span>Nombre del envío (solo para ti) *</span>
          <input name="nombre" maxlength="120" required value="<?= e($v['nombre'] ?? '') ?>" placeholder="Ej: Invitación jornada de limpieza quebrada Garzón"></label>
      </div>
      <div style="margin-top:13px">
        <?php $plantillaElegida = (int)($v['plantilla_id'] ?? 0); $textoCampana = (string)($v['texto'] ?? ''); $baseEnvio = $f['base'];
              require __DIR__ . '/_mensaje_campana.php'; ?>
      </div>
    </section>

    <section class="card" style="margin-top:16px">
      <h3><span class="paso-n">3</span> ¿Cuándo?</h3>
      <div class="seg">
        <label><input type="radio" name="cuando" value="ahora" <?= ($v['cuando'] ?? 'ahora') !== 'programar' ? 'checked' : '' ?>> Enviar ya</label>
        <label><input type="radio" name="cuando" value="programar" <?= ($v['cuando'] ?? '') === 'programar' ? 'checked' : '' ?>> Programar</label>
      </div>
      <label class="field" id="campoFecha" style="margin-top:10px;max-width:280px;<?= ($v['cuando'] ?? '') === 'programar' ? '' : 'display:none' ?>"><span>Fecha y hora</span>
        <input type="datetime-local" name="programada_para" value="<?= e($v['programada_para'] ?? '') ?>" min="<?= e(str_replace(' ', 'T', substr(wa_campana_ahora(), 0, 16))) ?>"></label>
      <p class="muted small nota"><?= e(wa_ritmo_texto(\Core\Database::conexion())) ?>. Los saludos y avisos del día salen primero.</p>
    </section>
  </div>

  <aside class="campana-resumen">
    <section class="card">
      <span class="lbl">Lo recibirán</span>
      <div class="kpi-num" id="totalRecibiran">…</div>
      <span class="small desglose" id="desglose"></span>
      <span class="muted small" id="resumenFiltros">Calculando…</span>
      <ul class="excluidos small" id="excluidos"></ul>
      <div id="porZona" class="small"></div>
      <p class="small" id="estimado" style="margin-top:8px"></p>
      <button class="btn btn-primary btn-block" type="submit" id="btnEnviar" style="margin-top:12px">Enviar</button>
      <p class="muted small solo-escritorio" style="margin-top:8px">Después del envío verás cuántos se entregaron, leyeron y respondieron.</p>
    </section>
  </aside>
</form>

<script>
(function () {
  const form = document.getElementById('formCampana');
  const porDia = <?= max(1, (int)$porDia) ?>;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const fmt = n => Number(n).toLocaleString('es-CO');
  const base = () => (form.querySelector('input[name=base]:checked') || {}).value || 'red';

  // Base: registros de la red, contactos subidos o los dos. Cada una muestra solo los filtros que tiene.
  const intros = {
    red: 'Sin filtros le llega a todos los registros que aceptaron recibir mensajes. Cada filtro que marques reduce el grupo.',
    contactos: 'Sin filtros le llega a todos los contactos que subiste en «Contactos por invitar» y que pueden recibirlo. Cada filtro que marques reduce el grupo.',
    ambos: 'Le llega a los registros que aceptaron recibir mensajes y a los contactos subidos. Quien está en las dos bases recibe un solo mensaje. Con las dos bases se filtra solo por barrio o zona.'
  };
  function segunBase(cambio) {
    const b = base();
    document.getElementById('introBase').textContent = intros[b];
    document.getElementById('notaContactos').hidden = b === 'red';
    document.getElementById('filtrosRed').hidden = b !== 'red';
    document.getElementById('filtrosContactos').hidden = b !== 'contactos';
    window.mensajeCampana(b, cambio);   // qué plantillas sirven para esa base
  }

  form.querySelectorAll('input[name=base]').forEach(r => r.addEventListener('change', () => segunBase(true)));
  segunBase(false);

  // Programar
  form.querySelectorAll('input[name=cuando]').forEach(r => r.addEventListener('change', () => {
    document.getElementById('campoFecha').style.display = form.cuando.value === 'programar' ? '' : 'none';
  }));

  // Buscar dentro de las listas y contar lo marcado
  form.querySelectorAll('.lista-filtro').forEach(d => {
    const q = d.querySelector('.buscar-lista');
    q && q.addEventListener('input', () => {
      const t = q.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
      d.querySelectorAll('.checks label').forEach(l => {
        l.style.display = l.textContent.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').includes(t) ? '' : 'none';
      });
    });
  });
  function cuentas() {
    form.querySelectorAll('.cuenta-sel').forEach(s => {
      const n = form.querySelectorAll('input[name="' + s.dataset.de + '"]:checked').length;
      s.textContent = n ? '· ' + n + ' elegido' + (n === 1 ? '' : 's') : '';
    });
  }
  form.querySelectorAll('[data-edad]').forEach(b => b.addEventListener('click', () => {
    const [a, c] = b.dataset.edad.split(',');
    document.getElementById('edadMin').value = a; document.getElementById('edadMax').value = c < 120 ? c : '';
    contar();
  }));

  // Conteo en vivo
  let timer, ultima = 0;
  function contar() {
    clearTimeout(timer); cuentas();
    timer = setTimeout(async () => {
      const id = ++ultima;
      const datos = new FormData(form); datos.delete('texto'); datos.delete('nombre');
      try {
        const r = await fetch(<?= json_encode(url('whatsapp/audiencia')) ?>, {method: 'POST', body: datos, credentials: 'same-origin'});
        const j = await r.json();
        if (id !== ultima) return;
        if (j.error) { document.getElementById('resumenFiltros').textContent = j.error; return; }
        const b = base();
        document.getElementById('totalRecibiran').textContent = fmt(j.recibiran) + (j.recibiran === 1 ? ' persona' : ' personas');
        document.getElementById('desglose').textContent = b === 'ambos' ? fmt(j.recibiran_red) + ' de la red · ' + fmt(j.recibiran_contactos) + ' contactos subidos' : '';
        document.getElementById('resumenFiltros').textContent = j.aviso || j.resumen;
        document.getElementById('confirmarTotal').value = j.recibiran;
        // Quiénes no lo reciben y por qué, por base
        const grupo = (total, uno, varios, motivos) => {
          const li = motivos.filter(m => m[0]).map(m => '<li>' + fmt(m[0]) + ' ' + (m[0] === 1 ? m[1] : m[2] || m[1]) + '</li>');
          return li.length ? '<li class="muted">De ' + (total === 1 ? '1 ' + uno + ' que coincide, no recibe:' : fmt(total) + ' ' + varios + ' que coinciden, no reciben:') + '</li>' + li.join('') : '';
        };
        let ex = '';
        if (b !== 'contactos') ex += grupo(j.coinciden, 'registro', 'registros', [
          [j.sin_consentimiento, 'sin autorización de datos'], [j.bajas, 'se dio de baja', 'se dieron de baja'], [j.sin_celular, 'sin celular válido']]);
        if (b !== 'red') ex += grupo(j.c_coinciden, 'contacto subido', 'contactos subidos', [
          b === 'ambos' ? [j.c_en_red, 'ya está en la red (cuenta como registro)', 'ya están en la red (cuentan como registros)']
                        : [j.c_en_red, 'ya se registró en la red (elige «Los dos» para incluirlo)', 'ya se registraron en la red (elige «Los dos» para incluirlos)'],
          [j.c_bajas, 'se dio de baja', 'se dieron de baja'], [j.c_no, 'respondió No', 'respondieron No'], [j.c_error, 'con error al entregar su invitación'],
          [j.c_en_cola, 'con su invitación aún en la cola'], [j.c_sin_celular, 'sin celular válido']]);
        document.getElementById('excluidos').innerHTML = ex;
        document.getElementById('porZona').innerHTML = j.por_zona.length && j.recibiran ? '<span class="field-titulo">Dónde están</span>' + j.por_zona.map(z => '<div class="zona-fila"><span>' + esc(z[0]) + '</span><b>' + fmt(z[1]) + '</b></div>').join('') : '';
        const dias = Math.ceil(j.recibiran / porDia);
        document.getElementById('estimado').innerHTML = j.recibiran ? (dias > 1 ? '⏱️ Al ritmo de envío (hasta ' + fmt(porDia) + ' al día), el envío completo tarda unos <b>' + dias + ' días</b>.' : '⏱️ Sale completo hoy.') : '';
        document.getElementById('btnEnviar').disabled = !j.recibiran;
        document.getElementById('btnEnviar').textContent = j.recibiran ? 'Enviar a ' + fmt(j.recibiran) + (j.recibiran === 1 ? ' persona' : ' personas') : 'Nadie recibe con estos filtros';
      } catch (e) { document.getElementById('resumenFiltros').textContent = 'No se pudo calcular. Revisa tu conexión.'; }
    }, 250);
  }
  form.addEventListener('change', e => { if (!['texto', 'nombre', 'plantilla_id', 'cuando', 'programada_para'].includes(e.target.name)) contar(); });
  form.querySelectorAll('input[type=number]').forEach(i => i.addEventListener('input', contar));
  contar();

  form.addEventListener('submit', e => {
    const n = document.getElementById('confirmarTotal').value;
    const prog = form.cuando.value === 'programar';
    const desglose = document.getElementById('desglose').textContent;
    if (!confirm((prog ? '¿Programar' : '¿Enviar ya') + ' este mensaje a ' + fmt(n) + ' personas' + (desglose ? ' (' + desglose + ')' : '')
                 + (base() === 'contactos' ? ' de tus contactos subidos' : '') + '?')) e.preventDefault();
  });
})();
</script>
<style>
/* Base del envío: tres tarjetas para elegir */
.base-envio{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:10px}
.base-envio label{position:relative;display:flex;flex-direction:column;gap:2px;border:1.5px solid var(--line);border-radius:14px;padding:12px 14px 11px;background:#fff;cursor:pointer;transition:border-color .15s,background-color .15s,box-shadow .15s}
.base-envio label:hover{border-color:var(--violeta)}
.base-envio input{position:absolute;opacity:0;pointer-events:none}
.base-envio .be-ico{font-size:18px;line-height:1;margin-bottom:4px}
.base-envio b{font-size:14px}
.base-envio small{color:var(--muted);font-size:12.5px}
.base-envio label:has(input:checked){border-color:var(--violeta);background:var(--violeta-soft);box-shadow:0 0 0 3px rgba(124,58,237,.12)}
.base-envio label:has(input:checked) b{color:var(--violeta)}
.base-envio label:has(input:focus-visible){outline:2px solid var(--violeta);outline-offset:2px}
.base-envio label.be-off{cursor:not-allowed;opacity:.55}
.base-envio label.be-off:hover{border-color:var(--line)}
.desglose{display:block;font-weight:600;color:var(--violeta);margin-bottom:2px}
.desglose:empty{display:none}
@media (max-width:560px){.base-envio{grid-template-columns:1fr}.base-envio label{flex-direction:row;flex-wrap:wrap;align-items:center;column-gap:8px}.base-envio .be-ico{margin:0}.base-envio small{flex-basis:100%;padding-left:26px}}
</style>
