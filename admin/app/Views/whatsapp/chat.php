<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php if (!$listo): ?>
  <div class="activar-red" style="margin-top:14px"><span class="ar-ico">✏️</span><span class="ar-txt"><b>Falta un paso para editar los textos del chat</b>
    La dirección debe pulsar "Actualizar plataforma" en la Vista rápida. Mientras tanto el chat usa los textos originales.</span></div>
<?php return; endif; ?>
<?php
$porGrupo = [];
foreach (CONV_TEXTOS as $k => $d) $porGrupo[$d[0]][$k] = $d;
// Si no se pudo guardar, se muestra lo que se había escrito
$valor = fn(string $k): string => isset($borrador[$k]) && is_string($borrador[$k]) ? $borrador[$k] : $textos[$k];
$personalizados = count(array_filter(array_keys(CONV_TEXTOS), fn($k) => $textos[$k] !== conv_texto_original($k)));
$tipoTxt = ['msg' => '💬 Mensaje', 'wa' => '💬 Mensaje de WhatsApp', 'btn' => '🔘 Botón', 'wabtn' => '🔘 Botón de WhatsApp', 'ayuda' => '✏️ Texto de ayuda'];
$sitio = conv_sitio_corto();
$descVar = fn(string $v): string => CONV_TEXTOS_VARIABLES[$v] . ($v === 'sitio' ? ' (' . $sitio . ')' : '');
$json = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<style>
.ce-intro{margin-top:14px;line-height:1.6}
.ce-intro code{background:var(--violeta-soft);color:var(--violeta-osc);padding:1px 5px;border-radius:5px}
.ce-layout{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:18px;align-items:start;margin-top:14px}
.ce-layout [hidden]{display:none!important}
.ce-indice{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
.ce-indice a{font-size:12px;padding:5px 10px;border-radius:99px;background:#fff;border:1px solid var(--line);text-decoration:none;color:var(--ink)}
.ce-indice a:hover{border-color:var(--violeta);color:var(--violeta)}
.ce-grupo{margin-bottom:14px;scroll-margin-top:12px}
.ce-grupo > h3{margin-bottom:2px}
.ce-grupo > p{margin:2px 0 6px;line-height:1.5}
.ce-campo{padding:12px 0 10px;border-top:1px solid var(--line);scroll-margin:90px 0}
.ce-grupo > p + .ce-campo,.ce-grupo > h3 + .ce-campo,.ce-aviso + .ce-campo{border-top:0}
.ce-cab{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px;margin-bottom:6px}
.ce-cab label{font-weight:600}
.ce-meta{font-size:11.5px;color:var(--muted)}
.ce-campo textarea,.ce-campo input{width:100%;border:1.5px solid var(--line);border-radius:10px;padding:9px 11px;font:inherit;font-size:14px;line-height:1.45;background:#fff;color:var(--ink)}
.ce-campo textarea{min-height:44px;overflow:hidden;resize:none}
.ce-campo.sucio textarea,.ce-campo.sucio input{border-color:var(--warn);background:#FFFCF3}
.ce-campo.con-error textarea,.ce-campo.con-error input{border-color:var(--bad);background:#FFF6F5}
.ce-campo [readonly]{background:#FBFAFE}
.ce-campo textarea:focus,.ce-campo input:focus{outline:none;border-color:var(--violeta);box-shadow:0 0 0 3px var(--violeta-soft)}
.ce-error{color:var(--bad);font-size:12.5px;margin-top:5px;line-height:1.45}
.ce-pie{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin-top:6px;font-size:12px;color:var(--muted)}
.ce-var{border:1px solid #DDD0FB;background:var(--violeta-soft);color:var(--violeta-osc);border-radius:7px;padding:2px 7px;font:inherit;font-size:12px;cursor:pointer}
.ce-restaurar{border:0;background:none;color:var(--violeta);font:inherit;font-size:12px;cursor:pointer;padding:0;text-decoration:underline}
.ce-cuenta{margin-left:auto;font-variant-numeric:tabular-nums}
.ce-cuenta.pasado{color:var(--bad);font-weight:700}
.ce-quien{font-size:11.5px;margin-top:4px}
.ce-aviso{background:#FFF8E6;border:1px solid #F3DDA4;border-radius:10px;padding:8px 11px;font-size:12.5px;margin:6px 0 8px;line-height:1.55}
.ce-barra{position:sticky;bottom:0;z-index:5;display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:14px;padding:10px 12px;box-shadow:0 -4px 18px rgba(42,27,84,.08)}
.ce-pend{flex:1;min-width:150px;font-size:13px}
.ce-pend.hay{color:#9A6A00;font-weight:700}
.ce-ver-previa,.ce-barra.ce-solo-previa{display:none}
.ce-previa{position:sticky;top:12px;min-width:0}
.pv-cab{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
.pv-cerrar{display:none;border:0;background:#fff;border-radius:50%;width:34px;height:34px;font-size:16px;cursor:pointer;box-shadow:var(--shadow)}
.pv-tabs{display:flex;flex-wrap:wrap;gap:4px;margin-bottom:6px}
.pv-tabs button{border:1px solid var(--line);background:#fff;border-radius:99px;padding:5px 10px;font:inherit;font-size:12px;cursor:pointer;color:var(--ink)}
.pv-tabs button[aria-selected="true"]{background:var(--violeta);border-color:var(--violeta);color:#fff}
.pv-desc{font-size:12px;color:var(--muted);margin-bottom:8px;line-height:1.45}
.pv-tel{border-radius:18px;overflow:hidden;border:1px solid #D9D3E6;display:flex;flex-direction:column;height:min(620px,calc(100vh - 210px));min-height:360px;box-shadow:var(--shadow)}
.pv-barra{background:#008069;color:#fff;display:flex;align-items:center;gap:10px;padding:8px 12px;flex:none}
.pv-barra img{width:34px;height:34px;border-radius:50%;object-fit:cover;background:#fff}
.pv-barra b{display:block;font-size:14px}
.pv-barra small{display:block;font-size:11.5px;opacity:.85}
.pv-chat{flex:1;overflow-y:auto;padding:10px 12px 18px;font:13.5px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#111B21;
  background-color:#EFEAE2;background-image:radial-gradient(rgba(0,0,0,.045) 1px,transparent 1px);background-size:14px 14px}
.pv-fila{display:flex;margin:2px 0}
.pv-fila.sale{justify-content:flex-end}
.pv-fila.primera{margin-top:8px}
.pv-burbuja{position:relative;max-width:86%;padding:6px 8px 7px 9px;border-radius:8px;box-shadow:0 1px .5px rgba(11,20,26,.13);white-space:pre-wrap;overflow-wrap:anywhere;background:#fff}
.sale .pv-burbuja{background:#D9FDD3}
.entra.primera .pv-burbuja{border-top-left-radius:0}
.sale.primera .pv-burbuja{border-top-right-radius:0}
.pv-hora{float:right;margin:6px 0 -4px 10px;font-size:10.5px;color:#667781;white-space:nowrap}
.pv-check{font-style:normal;color:#53BDEB;letter-spacing:-3px}
.pv-botones{display:flex;flex-direction:column;gap:2px;margin:2px 0 4px;max-width:86%}
.pv-boton{background:#fff;color:#008069;border-radius:8px;box-shadow:0 1px .5px rgba(11,20,26,.13);padding:8px 10px;text-align:center;font-weight:500}
.pv-boton.elegido{font-weight:700}
.pv-boton.apagado{opacity:.55}
.pv-ayuda{margin:4px 0 6px auto;width:max-content;max-width:86%;background:#fff;border-radius:18px;padding:6px 12px;color:#667781;font-size:12.5px;border:1px dashed #BDB5CC}
.pv-nota{margin:14px auto 8px;background:#FFEECD;color:#54656F;font-size:12px;text-align:center;padding:5px 10px;border-radius:8px;width:max-content;max-width:92%;line-height:1.4}
.pv-wapie{display:block;font-size:11.5px;color:#667781;margin-top:4px}
.pv-wabtn{display:block;clear:both;border-top:1px solid #E9EDEF;margin:8px -8px -7px -9px;padding:8px;text-align:center;color:#027EB5;font-weight:500}
.pv-chat [data-k]{cursor:pointer}
.pv-chat .pv-foco{outline:2px solid var(--violeta);outline-offset:2px}
.pv-pie{font-size:11.5px;color:var(--muted);margin-top:8px;line-height:1.45}
@media (max-width:980px){
  .ce-layout{grid-template-columns:1fr}
  .ce-ver-previa{display:inline-block}
  .ce-barra.ce-solo-previa{display:flex}
  .ce-previa{position:fixed;left:0;right:0;bottom:0;top:auto;z-index:60;background:var(--paper);border-radius:18px 18px 0 0;box-shadow:0 -10px 40px rgba(0,0,0,.25);
    padding:12px 12px 16px;transform:translateY(105%);visibility:hidden;transition:transform .25s,visibility .25s;max-height:88vh;display:flex;flex-direction:column}
  .ce-previa.abierta{transform:none;visibility:visible}
  .pv-cerrar{display:inline-block}
  .pv-tel{height:auto;flex:1;min-height:0}
}
</style>

<section class="card ce-intro">
  <?php if ($edita): ?>
  <p>✏️ Aquí cambias <b>lo que dice Diana</b> en el chat tipo WhatsApp y en las respuestas automáticas por WhatsApp.
    Lo que guardes lo ve de inmediato quien abra el chat; no hay que tocar el código ni esperar a Meta.</p>
  <?php else: ?>
  <p>💬 Esto es <b>lo que dice Diana</b> en el chat tipo WhatsApp y en las respuestas automáticas por WhatsApp.</p>
  <?php endif; ?>
  <p class="muted small" style="margin-top:4px"><?= $edita ? 'Usa <code>*así*</code> para poner negrita (como en WhatsApp)' : 'Lo que va <code>*así*</code> sale en negrita' ?>. Las palabras entre llaves, como <code>{primer}</code>, se cambian por los datos de cada persona.
    <?= $personalizados ? 'Hay <b>' . num($personalizados) . '</b> ' . ($personalizados === 1 ? 'texto cambiado' : 'textos cambiados') . ' respecto a los originales.' : '' ?></p>
</section>

<<?= $edita ? 'form method="post" action="' . url('whatsapp/guardarchat') . '" novalidate' : 'div' ?> id="ce-form" class="ce-layout">
  <div class="ce-campos">
    <?= $edita ? \Core\Csrf::campo() : '' ?>
    <nav class="ce-indice" aria-label="Partes de la conversación">
      <?php foreach (CONV_TEXTOS_GRUPOS as $g => [$gTitulo]): ?><a href="#g-<?= e($g) ?>"><?= e($gTitulo) ?></a><?php endforeach; ?>
    </nav>

    <?php /* ojo: no usar $titulo aquí, el layout lo necesita para el encabezado */
    foreach (CONV_TEXTOS_GRUPOS as $g => [$gTitulo, $gAyuda]): ?>
    <section class="card ce-grupo" id="g-<?= e($g) ?>">
      <h3><?= e($gTitulo) ?></h3>
      <?php if ($gAyuda): ?><p class="muted small"><?= e($gAyuda) ?></p><?php endif; ?>
      <?php if ($g === 'whatsapp'): ?>
        <p class="ce-aviso">El primer mensaje, «¿Conversamos?» (con los botones Sí / No), es una plantilla de Meta: se cambia en la pestaña <a href="<?= url('whatsapp/plantillas') ?>">Plantillas</a>.
          <?php if ($plantillaDatos): ?><br><b>Ojo:</b> la plantilla <code><?= e($plantillaDatos['nombre']) ?></code> está aprobada, así que a quien ya está en la red le llega esa plantilla
          (su texto se cambia en Meta). La «Respuesta al Sí de quien ya está en la red» de aquí solo se usa si la plantilla falla.<?php endif; ?></p>
      <?php endif; ?>
      <?php foreach ($porGrupo[$g] ?? [] as $k => [, $tipo, $etiqueta, $original, $donde]):
        $vars = conv_texto_variables($k); $id = 'ce-' . $k; ?>
      <div class="ce-campo<?= isset($errores[$k]) ? ' con-error' : '' ?>" data-clave="<?= e($k) ?>" data-max="<?= conv_texto_max($k) ?>" data-vars="<?= e(implode(',', $vars)) ?>">
        <div class="ce-cab">
          <label for="<?= e($id) ?>"><?= e($etiqueta) ?></label>
          <span class="ce-meta"><?= e($tipoTxt[$tipo]) ?><?= $donde ? ' · ' . e(CONV_TEXTOS_DONDE[$donde]) : '' ?></span>
          <span class="ce-estado tag small" hidden></span>
        </div>
        <?php if (in_array($tipo, ['msg', 'wa'], true)): ?>
          <textarea id="<?= e($id) ?>" name="textos[<?= e($k) ?>]" rows="1" <?= $edita ? '' : 'readonly' ?> data-original="<?= e($original) ?>" data-guardado="<?= e($textos[$k]) ?>"><?= e($valor($k)) ?></textarea>
        <?php else: ?>
          <input id="<?= e($id) ?>" name="textos[<?= e($k) ?>]" type="text" autocomplete="off" <?= $edita ? '' : 'readonly' ?> data-original="<?= e($original) ?>" data-guardado="<?= e($textos[$k]) ?>" value="<?= e($valor($k)) ?>">
        <?php endif; ?>
        <p class="ce-error" role="alert"<?= isset($errores[$k]) ? '' : ' hidden' ?>><?= isset($errores[$k]) ? '⚠ ' . e($errores[$k]) : '' ?></p>
        <?php if ($edita): ?>
        <div class="ce-pie">
          <?php if ($vars): ?><span>Insertar:</span>
            <?php foreach ($vars as $v): ?><button type="button" class="ce-var" data-v="{<?= e($v) ?>}" title="<?= e($descVar($v)) ?>">{<?= e($v) ?>}</button><?php endforeach; ?>
          <?php endif; ?>
          <button type="button" class="ce-restaurar" hidden>↺ Restaurar el original</button>
          <span class="ce-cuenta"></span>
        </div>
        <?php endif; ?>
        <?php if (isset($cambios[$k])): ?><p class="ce-quien muted">Cambiado el <?= e(fecha_co((string)$cambios[$k]['fecha'])) ?><?= $cambios[$k]['autor'] ? ' por ' . e($cambios[$k]['autor']) : '' ?></p><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </section>
    <?php endforeach; ?>

    <div class="ce-barra<?= $edita ? '' : ' ce-solo-previa' ?>">
      <?php if ($edita): ?><span class="ce-pend" id="ce-pend" aria-live="polite">Sin cambios por guardar</span><?php endif; ?>
      <button type="button" class="btn btn-ghost btn-mini ce-ver-previa" id="ce-ver-previa">👁 Vista previa</button>
      <?php if ($edita): ?>
      <button type="button" class="btn btn-ghost btn-mini" id="ce-deshacer" disabled>Deshacer</button>
      <button type="submit" class="btn btn-primary btn-mini" id="ce-guardar">Guardar cambios</button>
      <?php endif; ?>
    </div>
  </div>

  <aside class="ce-previa" id="ce-previa" aria-label="Vista previa del chat">
    <div class="pv-cab"><b>Vista previa</b><button type="button" class="pv-cerrar" id="pv-cerrar" aria-label="Cerrar la vista previa">✕</button></div>
    <div class="pv-tabs" role="tablist">
      <?php foreach (conv_textos_flujos() as $f => [$tituloFlujo]): ?>
        <button type="button" role="tab" data-flujo="<?= e($f) ?>" aria-selected="false"><?= e($tituloFlujo) ?></button>
      <?php endforeach; ?>
    </div>
    <p class="pv-desc" id="pv-desc"></p>
    <div class="pv-tel">
      <div class="pv-barra"><img src="/img/diana-perfil.jpg?v=<?= (int)@filemtime(dirname(__DIR__, 4) . '/img/diana-perfil.jpg') ?>" alt="" width="34" height="34"><div><b>Diana Montes</b><small>en línea</small></div></div>
      <div class="pv-chat" id="pv-chat"></div>
    </div>
    <p class="pv-pie">Con datos de ejemplo (Ana María Pérez, barrio Centro). <?= $edita ? 'Se actualiza mientras escribes; toca un mensaje para editarlo.' : 'Toca un mensaje para ver su texto.' ?></p>
  </aside>
</<?= $edita ? 'form' : 'div' ?>>

<script>
(() => {
  const EDITA = <?= $json($edita) ?>, FLUJOS = <?= $json(conv_textos_flujos()) ?>;
  const PARES = <?= $json(CONV_TEXTOS_PARES) ?>;
  const EJEMPLO = { primer: 'Ana', nombre: 'Ana María Pérez', zona: 'Centro', bienvenida: 'Bienvenida', sitio: <?= $json($sitio) ?> };
  const form = document.getElementById('ce-form');
  const chat = document.getElementById('pv-chat');
  const previa = document.getElementById('ce-previa');
  const campos = [...form.querySelectorAll('.ce-campo')];
  const caja = k => document.getElementById('ce-' + k);
  const val = k => (caja(k) ? caja(k).value : '');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = s => esc(s).replace(/\*([^*\n]+)\*/g, '<b>$1</b>');
  const llenar = s => s.replace(/\{(\w+)\}/g, (m, v) => (v in EJEMPLO ? EJEMPLO[v] : m));
  const largo = s => [...s].length;

  // En qué vista previa sale cada texto
  const claves = p => p[0] === 'botones' ? p[1] : p[0] === 'wa' ? [p[1], p[2]] : p[0] === 'u' ? (p[1][0] === '@' ? [p[1].slice(1)] : [])
                    : ['b', 'ayuda', 'enlace'].includes(p[0]) ? [p[1]] : [];
  const enFlujo = {};
  for (const [f, [, , pasos]] of Object.entries(FLUJOS)) enFlujo[f] = new Set(pasos.flatMap(claves).filter(Boolean));

  let actual = 'registro', foco = null;

  function pintar() {
    const [, desc, pasos] = FLUJOS[actual];
    document.getElementById('pv-desc').textContent = desc;
    document.querySelectorAll('.pv-tabs button').forEach(b => b.setAttribute('aria-selected', String(b.dataset.flujo === actual)));
    let html = '', ultimo = null;
    const fila = (lado, interior) => { const primera = ultimo !== lado; ultimo = lado; return `<div class="pv-fila ${lado}${primera ? ' primera' : ''}">${interior}</div>`; };
    const hora = lado => `<span class="pv-hora">9:41${lado === 'sale' ? ' <i class="pv-check">✓✓</i>' : ''}</span>`;
    for (const [tipo, a, b] of pasos) {
      if (tipo === 'b') {
        html += fila('entra', `<div class="pv-burbuja" data-k="${a}">${fmt(llenar(val(a)))}${hora('entra')}</div>`);
      } else if (tipo === 'u') {
        const k = a[0] === '@' ? a.slice(1) : null;
        html += fila('sale', `<div class="pv-burbuja"${k ? ` data-k="${k}"` : ''}>${fmt(k ? val(k) : a)}${hora('sale')}</div>`);
      } else if (tipo === 'ayuda') {
        html += `<div class="pv-ayuda" data-k="${a}" title="Texto gris donde la persona escribe">✏️ ${esc(val(a))}</div>`;
      } else if (tipo === 'botones' || tipo === 'opciones') {
        html += '<div class="pv-botones">' + a.map((x, i) => `<span class="pv-boton${i === b ? ' elegido' : ''}${b >= 0 && i !== b ? ' apagado' : ''}"`
              + (tipo === 'botones' ? ` data-k="${x}">${esc(val(x))}` : `>${esc(x)}`) + '</span>').join('') + '</div>';
        ultimo = null;
      } else if (tipo === 'enlace') {
        html += `<div class="pv-botones"><span class="pv-boton" data-k="${a}">${esc(val(a))} ↗</span></div>`;
        ultimo = null;
      } else if (tipo === 'wa') {
        html += fila('entra', `<div class="pv-burbuja" data-k="${a}">${fmt(llenar(val(a)))}${b ? '<span class="pv-wapie">Diana Montes</span>' : ''}${hora('entra')}`
              + (b ? `<span class="pv-wabtn" data-k="${b}">↗ ${esc(val(b))}</span>` : '') + '</div>');
      } else if (tipo === 'nota') {
        html += `<div class="pv-nota">${esc(a)}</div>`;
        ultimo = null;
      }
    }
    chat.innerHTML = html;
    if (foco) resaltar(foco, false);
  }

  function resaltar(k, mover = true) {
    chat.querySelectorAll('.pv-foco').forEach(x => x.classList.remove('pv-foco'));
    const els = chat.querySelectorAll(`[data-k="${k}"]`);
    els.forEach(x => x.classList.add('pv-foco'));
    if (mover && els[0]) {
      const r = els[0].getBoundingClientRect(), c = chat.getBoundingClientRect();
      if (r.top < c.top + 8 || r.bottom > c.bottom - 8) chat.scrollTop += r.top - c.top - c.height / 3;
    }
  }

  /** Lo que ya se ve mal (el servidor revisa todo otra vez al guardar). */
  function problema(c) {
    const v = c.querySelector('textarea, input').value.trim(), max = +c.dataset.max;
    const vars = c.dataset.vars ? c.dataset.vars.split(',') : [];
    if (!v) return 'No puede quedar vacío. Si quieres volver al texto de antes, usa «Restaurar el original».';
    if (largo(v) > max) return `Puede tener máximo ${max} caracteres (tiene ${largo(v)}).`;
    const mala = [...v.matchAll(/\{([^{}]*)\}/g)].map(m => m[1]).find(x => !vars.includes(x));
    if (mala !== undefined) return vars.length ? `{${mala}} no se puede usar aquí. Puedes usar: ${vars.map(x => `{${x}}`).join(', ')}.` : `Aquí no se pueden usar variables como {${mala}}.`;
    const par = PARES.find(p => p[1] === c.dataset.clave);
    if (par && val(par[0]).trim().toLowerCase() === v.toLowerCase()) return `Tiene que ser distinto del otro botón de la misma pregunta («${val(par[0]).trim()}»).`;
    return '';
  }

  function revisar(c, validar = true) {
    const i = c.querySelector('textarea, input');
    if (i.tagName === 'TEXTAREA') { i.style.height = 'auto'; i.style.height = (i.scrollHeight + 3) + 'px'; }
    if (EDITA) {
      const n = largo(i.value.trim()), max = +c.dataset.max, cuenta = c.querySelector('.ce-cuenta');
      cuenta.textContent = `${n}/${max}`;
      cuenta.classList.toggle('pasado', n > max);
      c.querySelector('.ce-restaurar').hidden = i.value.trim() === i.dataset.original;
    }
    if (validar) {
      const err = problema(c), p = c.querySelector('.ce-error');
      p.hidden = !err; p.textContent = err ? '⚠ ' + err : '';
      c.classList.toggle('con-error', !!err);
    }
    const sucio = i.value !== i.dataset.guardado;
    c.classList.toggle('sucio', sucio);
    const est = c.querySelector('.ce-estado');
    est.textContent = sucio ? 'Sin guardar' : (i.dataset.guardado !== i.dataset.original ? 'Cambiado' : '');
    est.className = 'ce-estado tag small ' + (sucio ? 'tag-gold' : 'tag-blue');
    est.hidden = !est.textContent;
  }

  let pendientes = 0;
  function contar() {
    if (!EDITA) return;
    pendientes = campos.filter(c => c.classList.contains('sucio')).length;
    const p = document.getElementById('ce-pend');
    p.textContent = pendientes ? (pendientes === 1 ? '1 cambio sin guardar' : `${pendientes} cambios sin guardar`) : 'Sin cambios por guardar';
    p.classList.toggle('hay', pendientes > 0);
    document.getElementById('ce-deshacer').disabled = !pendientes;
  }

  form.addEventListener('input', e => {
    const c = e.target.closest('.ce-campo');
    if (!c) return;
    revisar(c);
    // el otro botón de la pareja también puede cambiar de estado
    const par = PARES.find(p => p.includes(c.dataset.clave));
    if (par) par.forEach(k => k !== c.dataset.clave && revisar(caja(k).closest('.ce-campo')));
    contar();
    pintar();
  });

  form.addEventListener('focusin', e => {
    const c = e.target.closest('.ce-campo');
    if (!c) return;
    foco = c.dataset.clave;
    if (!enFlujo[actual].has(foco)) {
      const f = Object.keys(enFlujo).find(x => enFlujo[x].has(foco));
      if (f) { actual = f; pintar(); }
    }
    resaltar(foco);
  });

  form.addEventListener('click', e => {
    const v = e.target.closest('.ce-var'), r = e.target.closest('.ce-restaurar');
    if (!v && !r) return;
    const i = e.target.closest('.ce-campo').querySelector('textarea, input');
    if (v) {
      const ini = i.selectionStart ?? i.value.length, fin = i.selectionEnd ?? ini;
      i.setRangeText(v.dataset.v, ini, fin, 'end');
    } else {
      i.value = i.dataset.original;
    }
    i.focus();
    i.dispatchEvent(new Event('input', { bubbles: true }));
  });

  document.querySelectorAll('.pv-tabs button').forEach(b => b.addEventListener('click', () => { actual = b.dataset.flujo; pintar(); chat.scrollTop = 0; }));

  chat.addEventListener('click', e => {
    const x = e.target.closest('[data-k]');
    const i = x && caja(x.dataset.k);
    if (!i) return;
    previa.classList.remove('abierta');
    i.scrollIntoView({ block: 'center', behavior: 'smooth' });
    i.focus({ preventScroll: true });
  });

  document.getElementById('ce-ver-previa').addEventListener('click', () => { previa.classList.add('abierta'); pintar(); if (foco) resaltar(foco); });
  document.getElementById('pv-cerrar').addEventListener('click', () => previa.classList.remove('abierta'));

  if (EDITA) document.getElementById('ce-deshacer').addEventListener('click', () => {
    campos.forEach(c => { const i = c.querySelector('textarea, input'); if (i.value !== i.dataset.guardado) { i.value = i.dataset.guardado; revisar(c); } });
    contar(); pintar();
  });

  let enviando = false;
  form.addEventListener('submit', e => {
    campos.forEach(c => revisar(c));
    const malo = campos.find(c => c.classList.contains('con-error'));
    if (malo) {
      e.preventDefault();
      malo.scrollIntoView({ block: 'center', behavior: 'smooth' });
      malo.querySelector('textarea, input').focus({ preventScroll: true });
      return;
    }
    if (!pendientes) { e.preventDefault(); return; }
    // Solo viajan los que cambiaron: así no se pisa lo que otra persona guardó mientras tanto
    campos.forEach(c => { if (!c.classList.contains('sucio')) c.querySelector('textarea, input').disabled = true; });
    enviando = true;
  });
  window.addEventListener('beforeunload', e => { if (pendientes && !enviando) { e.preventDefault(); e.returnValue = ''; } });

  campos.forEach(c => revisar(c, false));
  contar();
  pintar();
})();
</script>
