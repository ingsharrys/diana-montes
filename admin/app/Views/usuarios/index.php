<?php if ($edita): ?>
<div class="toolbar">
  <span class="muted">Los líderes entran solo por invitación: crea aquí su acceso y comparte su enlace de panel.</span>
  <span class="spacer"></span>
  <a class="btn btn-gold" href="<?= url('usuarios/crear') ?>">＋ Invitar al equipo</a>
</div>
<?php endif; ?>

<div class="card">
  <h3>Equipo de campaña <span class="tag tag-grey"><?= count($lista) ?> usuarios</span></h3>
  <div class="tbl-wrap">
  <table>
    <tr><th>Nombre</th><th>Rol</th><th>Zona</th><th>Panel / enlace de invitación</th><th>Vinculados</th><th>Meta</th><th>Estado</th><?php if ($edita): ?><th>Acciones</th><?php endif; ?></tr>
    <?php foreach ($lista as $u): ?>
    <tr>
      <td><b><?= e($u['nombre']) ?></b><br><span class="muted small"><?= e($u['email']) ?></span></td>
      <td><span class="tag <?= $u['rol']==='direccion'?'tag-gold':($u['rol']==='coordinador'?'tag-blue':'tag-grey') ?>"><?= e($u['rol']) ?></span><?php if ($u['solo_ver']): ?><br><span class="tag tag-blue" style="margin-top:4px">👁 solo ver</span><?php endif; ?></td>
      <td><?= e($u['zona'] ?? '—') ?></td>
      <td>
        <?php if ($u['codigo_ref']): ?>
          <code class="ref-code"><?= e($u['codigo_ref']) ?></code>
          <button type="button" class="reveal" onclick="copiarRef(this,'<?= e(LANDING_URL . '/?ref=' . $u['codigo_ref'] . '#sumate') ?>')">copiar enlace</button>
        <?php else: ?><span class="muted">—</span><?php endif; ?>
      </td>
      <td style="text-align:center"><b><?= (int)$u['vinculados'] ?></b></td>
      <td style="text-align:center"><?= $u['meta'] ? (int)$u['meta'] : '—' ?></td>
      <td><span class="tag <?= $u['activo'] ? 'tag-green' : 'tag-grey' ?>"><?= $u['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
      <?php if ($edita): ?>
      <td>
        <?php if ($conSoloVer && (int)$u['id'] !== \Core\Auth::id()): $solo = (bool)$u['solo_ver']; ?>
        <form method="post" action="<?= url('usuarios/solover/' . (int)$u['id']) ?>" style="display:inline"
              onsubmit="return confirm(<?= e(json_encode($solo ? '¿Permitir que ' . $u['nombre'] . ' vuelva a hacer cambios?' : '¿Dejar a ' . $u['nombre'] . ' en «solo ver»? Podrá entrar y mirar todo, pero no cambiar nada. Vale de inmediato y lo puedes quitar cuando quieras.', JSON_UNESCAPED_UNICODE)) ?>)">
          <?= \Core\Csrf::campo() ?><input type="hidden" name="solo" value="<?= $solo ? 0 : 1 ?>">
          <button class="btn btn-ghost btn-mini" type="submit"><?= $solo ? '✏️ Permitir cambios' : '👁 Solo ver' ?></button>
        </form>
        <?php endif; ?>
        <form method="post" action="<?= url('usuarios/estado/' . (int)$u['id']) ?>" style="display:inline">
          <?= \Core\Csrf::campo() ?>
          <button class="btn btn-ghost btn-mini" type="submit"><?= $u['activo'] ? 'Desactivar' : 'Activar' ?></button>
        </form>
        <form method="post" action="<?= url('usuarios/resetclave/' . (int)$u['id']) ?>" style="display:inline"
              onsubmit="return confirm('¿Generar una nueva contraseña temporal para <?= e($u['nombre']) ?>?')">
          <?= \Core\Csrf::campo() ?>
          <button class="btn btn-ghost btn-mini" type="submit">Nueva clave</button>
        </form>
      </td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <?php if ($edita): ?>
  <p class="muted small" style="margin-top:12px">👁 <b>Solo ver:</b> <?= $conSoloVer ? 'la persona entra y mira todo lo de su rol, pero no puede cambiar nada.' : 'para que alguien pueda mirar el panel sin cambiar nada, primero pulsa «Actualizar plataforma» en la <a href="' . url('dashboard') . '">Vista rápida</a>.' ?></p>
  <?php endif; ?>
  <p class="muted small">🔒 Las contraseñas temporales se muestran una sola vez al crearlas. El enlace de invitación registra simpatizantes directamente en el panel de cada líder.</p>
</div>

<script>
function copiarRef(btn, url){
  navigator.clipboard.writeText(url).then(()=>{ btn.textContent='¡copiado!'; setTimeout(()=>btn.textContent='copiar enlace',1600); });
}
</script>
