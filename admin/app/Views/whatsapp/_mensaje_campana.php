<?php
/**
 * El mensaje de un envío masivo: la plantilla, el texto que lleva dentro y cómo le llega a cada persona.
 * Lo usan «Nuevo envío masivo» y «Cambiar la plantilla».
 *
 * Espera $plantillas (wa_plantillas_para_envio), $ocultas (wa_campana_plantillas_ocultas), $plantillaElegida (id),
 * $textoCampana, $baseEnvio (red, contactos o ambos) y, si se está cambiando, $plantillaActual (id).
 * Deja en JS window.mensajeCampana(base, avisar): desactiva las plantillas que no sirven para esa base.
 */
$plantillaActual = $plantillaActual ?? 0;
// Datos de cada plantilla para la vista previa (y si sirve para los contactos subidos)
$infoPlantillas = [];
foreach ($plantillas as $p) {
    $infoPlantillas[(int)$p['id']] = [
        'cuerpo' => (string)$p['cuerpo'],
        'campos' => array_values(array_filter(explode(',', (string)$p['variables']))),
        'extras' => json_decode((string)($p['extras'] ?? ''), true) ?: null,
        'categoria' => $p['categoria'],
        'contactos' => wa_campana_motivo_no_contactos($p),
    ];
}
?>
<label class="field"><span><?= $plantillaActual ? 'Plantilla nueva *' : 'Plantilla aprobada *' ?></span>
  <select name="plantilla_id" id="plantillaSel" required>
    <option value="">Elige la plantilla…</option>
    <?php foreach ($plantillas as $p): ?>
      <option value="<?= (int)$p['id'] ?>" <?= (int)$plantillaElegida === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['nombre']) ?> · <?= e(WA_CATEGORIAS[$p['categoria']] ?? (string)$p['categoria']) ?><?= (int)$p['id'] === $plantillaActual ? ' (la de ahora)' : '' ?></option>
    <?php endforeach; ?>
  </select></label>
<p class="small nota-base" id="notaPlantilla" hidden></p>
<?php if ($ocultas): ?>
<details class="pl-ocultas small">
  <summary>¿No ves tu plantilla en la lista?</summary>
  <ul>
    <?php foreach ($ocultas as $motivo => $nombres): ?><li><b><?= e(implode(', ', $nombres)) ?></b>: <?= e($motivo) ?>.</li><?php endforeach; ?>
  </ul>
</details>
<?php endif; ?>
<label class="field" id="campoTexto" style="margin-top:10px;display:none"><span>Tu mensaje (va dentro de la plantilla, máximo 700 caracteres, en un solo párrafo)</span>
  <textarea name="texto" id="textoCampana" rows="4" maxlength="700" style="width:100%;border:1.5px solid var(--line);border-radius:10px;padding:10px;font:inherit"
    placeholder="Ej: este sábado a las 8 a. m. hacemos una jornada de limpieza en la quebrada Garzón. ¡Te esperamos con tu familia!"><?= e($textoCampana) ?></textarea>
  <small class="muted"><b id="textoCuenta">0</b>/700 · WhatsApp no permite saltos de línea dentro del texto variable.</small></label>
<span class="field-titulo" style="margin-top:12px;display:block">Así se verá (con el nombre de cada persona)</span>
<div class="wa-chat"><div class="wa-burbuja" id="vistaPrevia"><span class="muted">Elige una plantilla para ver el mensaje.</span></div></div>
<p class="muted small" style="margin-top:6px">Lo resaltado se cambia por el dato de cada persona. Si a alguien le falta, esa parte llega en blanco.</p>
<script>
(function () {
  const info = <?= json_encode($infoPlantillas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  // Lo resaltado es el dato de cada persona: se muestra qué dato va, nunca un nombre de ejemplo
  const datos = <?= json_encode(array_map(fn($t) => '‹' . preg_replace('/\s*\(.*$/u', '', $t) . '›', WA_VARIABLES), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const sel = document.getElementById('plantillaSel'), texto = document.getElementById('textoCampana');
  const campoTexto = document.getElementById('campoTexto'), vista = document.getElementById('vistaPrevia');
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const opciones = [...sel.options].filter(o => o.value);
  opciones.forEach(o => { o.dataset.texto = o.textContent; });

  // A los contactos subidos solo les sirven plantillas con su nombre, su barrio o tu mensaje
  window.mensajeCampana = function (base, avisar) {
    let quitada = '';
    opciones.forEach(o => {
      const no = base !== 'red' && !!(info[o.value] && info[o.value].contactos);
      o.disabled = no;
      o.textContent = o.dataset.texto + (no ? ' — no sirve para contactos' : '');
      if (no && o.selected) quitada = o.dataset.texto;
    });
    if (quitada) sel.value = '';
    const nota = document.getElementById('notaPlantilla');
    const hayNo = opciones.some(o => o.disabled);
    nota.hidden = !hayNo;
    nota.innerHTML = hayNo ? (quitada && avisar ? 'Quitamos <b>' + esc(quitada.split(' · ')[0]) + '</b>. ' : '')
      + 'Las plantillas en gris usan datos que los contactos subidos no tienen (enlace del panel, líder, puesto…). Con los contactos sirven las que solo usan el nombre, el barrio o tu mensaje.' : '';
    if (!opciones.some(o => !o.disabled)) nota.innerHTML += ' <b>Ninguna de tus plantillas sirve:</b> crea una en la pestaña Plantillas, por ejemplo <code>mensaje_campana</code>.';
    previa();
  };

  // Vista previa del mensaje
  function previa() {
    const p = info[sel.value];
    campoTexto.style.display = p && p.campos.includes('texto_campana') ? '' : 'none';
    document.getElementById('textoCuenta').textContent = texto.value.length;
    if (!p) { vista.innerHTML = '<span class="muted">Elige una plantilla para ver el mensaje.</span>'; return; }
    let cuerpo = esc(p.cuerpo).replace(/\{\{\s*(\d+)\s*\}\}/g, (m, n) => {
      const campo = p.campos[n - 1];
      const val = campo === 'texto_campana' ? (texto.value.trim() || '[tu mensaje]') : (datos[campo] || '…');
      return '<mark>' + esc(val) + '</mark>';
    });
    const x = p.extras || {};
    const medio = x.formato === 'IMAGE' && x.media ? `<img class="wa-media" src="${esc(x.media)}" alt="">`
      : x.formato === 'VIDEO' && x.media ? `<video class="wa-media" src="${esc(x.media)}" controls muted playsinline></video>` : '';
    vista.innerHTML = medio + (x.encabezado ? '<b class="wa-cab">' + esc(x.encabezado) + '</b>' : '')
      + '<div class="wa-cuerpo">' + cuerpo + '</div>'
      + (x.pie ? '<div class="wa-pie">' + esc(x.pie) + '</div>' : '')
      + (x.botones && x.botones.length ? '<div class="wa-botones">' + x.botones.map(b => '<span>' + (b.tipo === 'URL' ? '↗ ' : b.tipo === 'PHONE_NUMBER' ? '☎ ' : '↩ ') + esc(b.texto) + '</span>').join('') + '</div>' : '');
  }
  sel.addEventListener('change', previa); texto.addEventListener('input', previa);
  window.mensajeCampana(<?= json_encode($baseEnvio) ?>, false);
})();
</script>
