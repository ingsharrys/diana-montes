<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$disponible) return; ?>
<?php if (!$listo): ?>
  <div class="activar-red" style="margin-top:14px"><span class="ar-ico">🗂️</span><span class="ar-txt"><b>Mis bases aún no está activo</b>
    <?= $edita ? 'Pulsa «Actualizar plataforma» en la Vista rápida y vuelve aquí. Tus contactos no se tocan.' : 'La dirección debe pulsar «Actualizar plataforma» en la Vista rápida.' ?></span>
    <?php if ($edita): ?><a class="btn btn-primary btn-mini" href="<?= url('dashboard') ?>">Ir a la Vista rápida</a><?php endif; ?></div>
<?php return; endif; ?>
<?php
require __DIR__ . '/_bases_piezas.php';
$suma = fn(string $k) => array_sum(array_column($bases, $k));
$total = $suma('total');
$puedeUnir = $edita && count($bases) > 1;
$marcadas = (array)($previo['bases'] ?? []);
?>

<?php if (!$bases): ?>
<section class="card" style="margin-top:14px;text-align:center;padding:34px 20px">
  <h3>Aún no has subido bases</h3>
  <?php if ($edita): ?>
  <p class="muted small" style="margin:6px 0 14px">Sube un Excel o CSV con nombre y celular. Aquí podrás ver sus contactos, unir varias bases y depurar los números con error.</p>
  <a class="btn btn-primary" href="<?= url('whatsapp/contactos') ?>#subir">Subir una base</a>
  <?php else: ?>
  <p class="muted small" style="margin:6px 0 0">Cuando la dirección suba una, aquí verás sus contactos y cuáles números funcionan.</p>
  <?php endif; ?>
</section>
<?php return; endif; ?>

<div class="grid g4 bases-kpis" style="margin-top:14px">
  <section class="card kpi"><span class="lbl">Contactos en tus bases</span><div class="kpi-num"><?= num($total) ?></div>
    <span class="muted small"><?= count($bases) === 1 ? 'en 1 base' : 'en ' . count($bases) . ' bases' ?> · ningún número repetido</span></section>
  <section class="card kpi green"><span class="lbl">✓ Números que funcionan</span><div class="kpi-num"><?= num($suma('funciona')) ?></div>
    <span class="muted small">ya les llegó un mensaje o respondieron</span></section>
  <section class="card kpi"><span class="lbl">? Por comprobar</span><div class="kpi-num"><?= num($suma('comprobar')) ?></div>
    <span class="muted small">bien escritos, sin mensaje entregado todavía</span></section>
  <section class="card kpi <?= $suma('con_error') ? 'gold' : '' ?>"><span class="lbl">✕ Números con error</span><div class="kpi-num"><?= num($suma('con_error')) ?></div>
    <span class="muted small"><?= !$suma('con_error') ? 'nada por depurar' : ($edita ? 'entra a la base para depurarlos' : 'no reciben WhatsApp o parecen inventados') ?><?= $suma('depurados') ? ' · ' . num($suma('depurados')) . ' ya depurados' : '' ?></span></section>
</div>

<section class="card" style="margin-top:14px">
  <div class="bases-cab">
    <div><h3>Tus bases</h3>
      <p class="muted small">Cada celular está una sola vez: si venía en dos archivos, quedó en la base que subiste primero.</p></div>
    <?php if ($edita): ?><a class="btn btn-ghost btn-mini" href="<?= url('whatsapp/contactos') ?>#subir">+ Subir otra base</a><?php endif; ?>
  </div>

  <?php if ($puedeUnir): ?><form method="post" action="<?= url('whatsapp/unirbases') ?>" id="formUnir"><?= \Core\Csrf::campo() ?><?php endif; ?>
    <ul class="bases-lista">
      <?php foreach ($bases as $i => $b):
        $ver = url_con('whatsapp/base', ['b' => $b['lista']]);
        $fuera = array_sum($b['fuera']);
        $corregir = ($b['fuera']['celular'] ?? 0) + ($b['fuera']['nombre'] ?? 0);
        $ultima = $b['cargas'][0] ?? null; ?>
      <li class="base-fila">
        <?php if ($puedeUnir): ?>
        <input type="checkbox" class="base-marca" name="bases[]" value="<?= e($b['lista']) ?>" id="base<?= $i ?>" data-n="<?= $b['total'] ?>" aria-label="Marcar «<?= e($b['lista']) ?>» para unirla" <?= in_array($b['lista'], $marcadas, true) ? 'checked' : '' ?>>
        <?php endif; ?>
        <div class="base-cuerpo">
          <div class="base-titulo"><a href="<?= e($ver) ?>"><?= e($b['lista']) ?></a><span><?= $nContactos($b['total']) ?></span></div>
          <?= $barraNumeros($b) ?>
          <p class="muted small base-pie">
            <?= $ultima ? 'Subida el ' . e(fecha_co($ultima['created_at'])) . ' · ' . e((string)$ultima['archivo']) . (count($b['cargas']) > 1 ? ' y ' . (count($b['cargas']) - 1) . ' más' : '') : 'Desde el ' . e(fecha_co($b['desde'])) ?>
            <?php if (count($b['origenes']) > 1): ?> · une <?= count($b['origenes']) ?> bases<?php endif; ?>
            <?php if ($fuera): ?> · <a href="<?= e(url_con('whatsapp/base', ['b' => $b['lista'], 'f' => 'fuera'])) ?>"><?= $fuera === 1 ? '1 fila no entró' : num($fuera) . ' filas no entraron' ?></a><?= $corregir ? ' (' . num($corregir) . ' por corregir)' : '' ?><?php endif; ?>
          </p>
        </div>
        <a class="btn btn-ghost btn-mini base-ver" href="<?= e($ver) ?>">Ver contactos</a>
      </li>
      <?php endforeach; ?>
    </ul>

    <?php if ($puedeUnir): ?>
    <div class="bases-unir" id="unir">
      <div class="bases-unir-txt">
        <b>Unir en una sola base</b>
        <span class="small" id="unirTexto" role="status">Marca arriba las bases que quieres juntar.</span>
        <button type="button" class="btn-enlace small" id="unirTodas">Marcar todas</button>
      </div>
      <label class="field"><span>Nombre de la base unida</span><input name="nombre" maxlength="80" required value="<?= e($previo['nombre'] ?? '') ?>" placeholder="ej. Garzón completa" autocomplete="off"></label>
      <button class="btn btn-primary" type="submit" id="unirBtn">Unir</button>
    </div>
  </form>
    <?php endif; ?>
</section>

<?php if ($edita): ?>
<section class="card" style="margin-top:14px">
  <h3>Cómo dejar una sola base limpia</h3>
  <ol class="bases-pasos">
    <li><b>Une tus bases</b>Márcalas arriba y ponle nombre a la base unida. Ningún celular queda repetido y, si te equivocas, las puedes volver a separar.</li>
    <li><b>Escríbeles</b>WhatsApp solo deja saber si un número lo usa cuando se le envía un mensaje. Cada número pasa solo a «Funcionan» o a «Con error».</li>
    <li><b>Depura</b>Entra a la base y pulsa «Depurar». Los números con error salen de la base, no reciben más mensajes y quedan guardados aparte.</li>
  </ol>
</section>
<?php endif; ?>

<?php if ($puedeUnir): ?>
<script>
(() => {
  const form = document.getElementById('formUnir'), marcas = [...form.querySelectorAll('.base-marca')], boton = document.getElementById('unirBtn'), todas = document.getElementById('unirTodas');
  const n = x => x.toLocaleString('es-CO');
  const contar = () => {
    const van = marcas.filter(m => m.checked), suma = van.reduce((t, m) => t + Number(m.dataset.n), 0);
    marcas.forEach(m => m.closest('.base-fila').classList.toggle('marcada', m.checked));
    document.getElementById('unirTexto').textContent = van.length > 1 ? `${van.length} bases marcadas: quedan ${n(suma)} contactos en una sola, sin números repetidos.` : van.length ? 'Marca al menos otra base.' : 'Marca arriba las bases que quieres juntar.';
    boton.disabled = van.length < 2; boton.textContent = van.length > 1 ? `Unir ${van.length} bases` : 'Unir';
    todas.textContent = van.length === marcas.length ? 'Desmarcar todas' : 'Marcar todas';
    return [van.length, suma];
  };
  marcas.forEach(m => m.addEventListener('change', contar));
  todas.addEventListener('click', () => { const poner = marcas.some(m => !m.checked); marcas.forEach(m => m.checked = poner); contar(); });
  form.addEventListener('submit', e => {
    const [van, suma] = contar();
    if (van < 2 || !confirm(`¿Unir ${van} bases en «${form.nombre.value.trim()}»?\n\nQuedan ${n(suma)} contactos en una sola base. Si te equivocas, las puedes volver a separar.`)) e.preventDefault();
  });
  contar();
})();
</script>
<?php endif; ?>
