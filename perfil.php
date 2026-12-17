<?php
require_once __DIR__ . '/includes/check_auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/ldap.php';
require_once __DIR__.'/recursos_humanos/modulos/certificaciones/accesos.php';
header('Cache-Control: private, no-store');

// Asegurar columnas opcionales en usuarios
function ensure_user_columns($conn) {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM usuarios");
    if ($res) {
        while ($r = $res->fetch_assoc()) { $cols[$r['Field']] = true; }
    }
    if (!isset($cols['telefono'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN telefono VARCHAR(30) NULL");
    }
    if (!isset($cols['avatar_path'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN avatar_path VARCHAR(255) NULL");
    }
    if (!isset($cols['notifica_email'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN notifica_email TINYINT(1) NOT NULL DEFAULT 1");
    }
    // Columnas para integración con dominio (AD/LDAP)
    if (!isset($cols['auth_source'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN auth_source ENUM('ad','local') NOT NULL DEFAULT 'local'");
    }
    if (!isset($cols['ad_username'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN ad_username VARCHAR(150) NULL");
    }
    if (!isset($cols['last_ad_sync'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN last_ad_sync DATETIME NULL");
    }
    if (!isset($cols['activo'])) {
        @$conn->query("ALTER TABLE usuarios ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1");
    }
}
ensure_user_columns($conn);

$uid = (int)($_SESSION['usuario_id'] ?? 0);
if ($uid <= 0) { header('Location: login.php'); exit; }

// Cargar datos usuario
$stmt = $conn->prepare("SELECT id, nombre, email, telefono, avatar_path, notifica_email, password, auth_source FROM usuarios WHERE id=? LIMIT 1");
$stmt->bind_param('i', $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
$actor=cert_actor($conn);
$institutional=in_array($_SESSION['cert_auth_source']??'',['institutional_token','rrhh2029'],true)||!empty($actor['employee_id']);

function flash($t,$m){ $_SESSION['flash']=['t'=>$t,'m'=>$m]; }
function show_flash(){ if(!empty($_SESSION['flash'])){ $f=$_SESSION['flash']; unset($_SESSION['flash']); $cls=$f['t']==='ok'?'success':'danger'; echo '<div class="alert alert-'.$cls.'">'.htmlspecialchars($f['m']).'</div>'; } }

// Manejo POST
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? '')) { flash('err','Sesión expirada.'); header('Location: perfil.php'); exit; }
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'actualizar_datos') {
        $nombre = trim($_POST['nombre'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $tel    = trim($_POST['telefono'] ?? '');
        $notif  = isset($_POST['notifica_email']) ? 1 : 0;
        if ($nombre === '' || $email === '') { flash('err','Nombre y Email son obligatorios'); header('Location: perfil.php'); exit; }
        $stmt = $conn->prepare("UPDATE usuarios SET nombre=?, email=?, telefono=?, notifica_email=? WHERE id=?");
        $stmt->bind_param('sssii', $nombre, $email, $tel, $notif, $uid);
        $stmt->execute();
        $_SESSION['usuario_nombre'] = $nombre;
        flash($stmt->affected_rows ? 'ok':'ok','Datos actualizados');
        header('Location: perfil.php'); exit;
    }

    if ($accion === 'cambiar_password') {
        if (($user['auth_source'] ?? 'local') === 'ad') { flash('err','La contraseña se gestiona en el dominio'); header('Location: perfil.php'); exit; }
        $actual = $_POST['password_actual'] ?? '';
        $nueva  = $_POST['password_nueva'] ?? '';
        $conf   = $_POST['password_confirmar'] ?? '';
        if ($nueva === '' || $conf === '' || strlen($nueva) < 8) { flash('err','La nueva contraseña debe tener al menos 8 caracteres'); header('Location: perfil.php'); exit; }
        if ($nueva !== $conf) { flash('err','La confirmación no coincide'); header('Location: perfil.php'); exit; }
        // Verificar actual
        $stmt = $conn->prepare("SELECT password FROM usuarios WHERE id=? LIMIT 1");
        $stmt->bind_param('i', $uid);
        $stmt->execute(); $pwdrow = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$pwdrow || !password_verify($actual, $pwdrow['password'])) { flash('err','La contraseña actual es incorrecta'); header('Location: perfil.php'); exit; }
        $hash = password_hash($nueva, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE usuarios SET password=? WHERE id=?");
        $stmt->bind_param('si', $hash, $uid);
        $stmt->execute();
        session_regenerate_id(true);
        flash('ok','Contraseña actualizada'); header('Location: perfil.php'); exit;
    }

    if ($accion === 'subir_avatar') {
        if($institutional){flash('err','La fotografía institucional se administra en RRHH2029.');header('Location: perfil.php');exit;}
        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) { flash('err','Archivo no válido'); header('Location: perfil.php'); exit; }
        if ($_FILES['avatar']['size'] > 2 * 1024 * 1024) { flash('err','Máximo 2MB'); header('Location: perfil.php'); exit; }
        $finfo = pathinfo($_FILES['avatar']['name']); $ext = strtolower($finfo['extension'] ?? '');
        if (!in_array($ext, ['jpg','jpeg','png'])) { flash('err','Solo JPG/PNG'); header('Location: perfil.php'); exit; }
        $fdir = __DIR__ . '/uploads/avatars'; if (!is_dir($fdir)) { @mkdir($fdir, 0775, true); }
        $name = 'avatar_'.$uid.'_'.date('Ymd_His').'.'.$ext;
        $dest = $fdir . '/' . $name; $rel = 'uploads/avatars/'.$name;
        $ok = move_uploaded_file($_FILES['avatar']['tmp_name'], $dest);
        if (!$ok) { flash('err','No se pudo guardar'); header('Location: perfil.php'); exit; }
        $stmt = $conn->prepare("UPDATE usuarios SET avatar_path=? WHERE id=?");
        $stmt->bind_param('si', $rel, $uid); $stmt->execute();
        flash('ok','Avatar actualizado'); header('Location: perfil.php'); exit;
    }
}

include __DIR__ . '/header.php';
?>
<div class="container">
  <h4 class="mb-3">Mi Perfil</h4>
  <?php show_flash(); ?>
  <?php $isAd = (($user['auth_source'] ?? 'local') === 'ad'); ?>
  <?php $isAdmin = (($_SESSION['usuario_rol'] ?? '') === 'admin'); ?>
  <ul class="nav nav-tabs" id="perfilTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-datos" type="button">Datos personales</button></li>
    <?php if (!$isAd): ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-seguridad" type="button">Seguridad</button></li>
    <?php endif; ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-notif" type="button">Notificaciones</button></li>
    <?php if ($isAdmin): ?>
    <?php endif; ?>
  </ul>
  <div class="tab-content border border-top-0 p-3 bg-white">
    <div class="tab-pane fade show active" id="tab-datos">
      <div class="row g-3 align-items-center">
        <div class="col-md-8">
          <form method="post" class="mb-3">
            <?= csrf_input(); ?>
            <input type="hidden" name="accion" value="actualizar_datos">
            <div class="mb-2">
              <label class="form-label">Nombre</label>
              <input type="text" name="nombre" class="form-control" value="<?= htmlspecialchars($user['nombre'] ?? '') ?>" required>
            </div>
            <div class="mb-2">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
            </div>
            <div class="mb-2">
              <label class="form-label">Teléfono</label>
              <input type="text" name="telefono" class="form-control" value="<?= htmlspecialchars($user['telefono'] ?? '') ?>">
            </div>
            <button class="btn btn-primary">Guardar cambios</button>
          </form>
        </div>
        <div class="col-md-4">
          <div class="text-center">
            <?php if($institutional):?>
            <img src="foto_perfil_rrhh.php" alt="Fotografía institucional" class="rounded-circle border mb-2" style="width:120px;height:120px;object-fit:cover;">
            <p class="small text-muted mb-0">Fotografía oficial de RRHH2029</p>
            <small class="text-muted">Se actualiza desde Recursos Humanos.</small>
            <?php else:?>
            <img src="<?= !empty($user['avatar_path']) ? '/rendicion_cuentas/'.htmlspecialchars($user['avatar_path'],ENT_QUOTES,'UTF-8') : 'assets/img/profile_placeholder.svg' ?>" alt="Avatar" class="rounded-circle mb-2" style="width:120px;height:120px;object-fit:cover;">
            <form method="post" enctype="multipart/form-data">
              <?= csrf_input(); ?>
              <input type="hidden" name="accion" value="subir_avatar">
              <input type="file" name="avatar" accept="image/png,image/jpeg" class="form-control form-control-sm mb-2" required>
              <button class="btn btn-outline-secondary btn-sm">Actualizar foto</button>
            </form>
            <?php endif;?>
          </div>
        </div>
      </div>
    </div>
    <?php if (!$isAd): ?>
    <div class="tab-pane fade" id="tab-seguridad">
      <form method="post" class="col-md-6">
        <?= csrf_input(); ?>
        <input type="hidden" name="accion" value="cambiar_password">
        <div class="mb-2">
          <label class="form-label">Contraseña actual</label>
          <input type="password" name="password_actual" class="form-control" required>
        </div>
        <div class="mb-2">
          <label class="form-label">Nueva contraseña</label>
          <input type="password" name="password_nueva" class="form-control" minlength="8" required>
          <div class="form-text">Mínimo 8 caracteres.</div>
        </div>
        <div class="mb-3">
          <label class="form-label">Confirmar nueva contraseña</label>
          <input type="password" name="password_confirmar" class="form-control" minlength="8" required>
        </div>
        <button class="btn btn-primary">Actualizar contraseña</button>
      </form>
    </div>
    <?php endif; ?>
    <div class="tab-pane fade" id="tab-notif">
      <form method="post" class="col-md-6">
        <?= csrf_input(); ?>
        <input type="hidden" name="accion" value="actualizar_datos">
        <div class="form-check form-switch mb-3">
          <input class="form-check-input" type="checkbox" name="notifica_email" id="notif_email" <?= !empty($user['notifica_email']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="notif_email">Recibir notificaciones por correo (completada/rechazada)</label>
        </div>
        <input type="hidden" name="nombre" value="<?= htmlspecialchars($user['nombre'] ?? '') ?>">
        <input type="hidden" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>">
        <input type="hidden" name="telefono" value="<?= htmlspecialchars($user['telefono'] ?? '') ?>">
        <button class="btn btn-primary">Guardar preferencias</button>
      </form>
    </div>
    <?php if ($isAdmin): ?>
          </div>
        </div>
        <div class="col-md-6">
          <div class="card">
            <div class="card-body">
              <h6 class="card-title">Cuenta</h6>
              <p class="mb-1">Origen de autenticación: <strong><?php echo $isAd ? 'Dominio (AD)' : 'Local'; ?></strong></p>
              <?php if ($isAd): ?>
                <p class="mb-0">Usuario de dominio: <code><?php echo htmlspecialchars($user['ad_username'] ?? ''); ?></code></p>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
