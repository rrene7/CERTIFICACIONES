<?php
require_once __DIR__ . '/includes/check_auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/config.php';

// Solo admin
$rol = $_SESSION['usuario_rol'] ?? '';
if ($rol !== 'admin') { header('Location: /rendicion_cuentas/perfil.php'); exit; }

// CSRF helpers (compatibilidad)
if (!function_exists('csrf_verify')) {
  function csrf_verify($token) {
    $session = $_SESSION['csrf'] ?? '';
    return is_string($token) && $token !== '' && hash_equals($session, $token);
  }
}
if (!function_exists('csrf_input')) {
  function csrf_input() {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return '<input type="hidden" name="csrf_token" value="'.htmlspecialchars($_SESSION['csrf']).'">';
  }
}

// Pestañas
$tab = $_GET['tab'] ?? 'general';
$tabs = ['general','permisos','integraciones'];
if (!in_array($tab, $tabs, true)) { $tab = 'general'; }

// Defaults seguros
$APP_NAME        = defined('APP_NAME') ? APP_NAME : 'Sistema de Recursos Humanos';
$APP_LOGO        = defined('APP_LOGO') ? APP_LOGO : '/rendicion_cuentas/assets/img/images/escudo_policia.png';
$FOOTER_URL      = defined('FOOTER_URL') ? FOOTER_URL : '#';
$TIMEZONE        = defined('TIMEZONE') ? TIMEZONE : date_default_timezone_get();
$DATE_FORMAT     = defined('DATE_FORMAT') ? DATE_FORMAT : 'd/m/Y H:i';
$SESSION_TIMEOUT_MIN = defined('SESSION_TIMEOUT_MIN') ? (int)SESSION_TIMEOUT_MIN : 30;
$LOGIN_MAX_ATTEMPTS  = defined('LOGIN_MAX_ATTEMPTS')  ? (int)LOGIN_MAX_ATTEMPTS  : 5;
$CERT_REQUIRE_PDF           = defined('CERT_REQUIRE_PDF') ? (bool)CERT_REQUIRE_PDF : true;
$CERT_ANALISTA_CAN_COMPLETE = defined('CERT_ANALISTA_CAN_COMPLETE') ? (bool)CERT_ANALISTA_CAN_COMPLETE : false;
$CERT_ADMIN_CAN_COMPLETE    = defined('CERT_ADMIN_CAN_COMPLETE') ? (bool)CERT_ADMIN_CAN_COMPLETE : true;
$CERT_ADMIN_CAN_REJECT      = defined('CERT_ADMIN_CAN_REJECT')   ? (bool)CERT_ADMIN_CAN_REJECT   : true;
$MAIL_NOTIFY_COMPLETE = defined('MAIL_NOTIFY_COMPLETE') ? (bool)MAIL_NOTIFY_COMPLETE : false;
$MAIL_NOTIFY_REJECT   = defined('MAIL_NOTIFY_REJECT')   ? (bool)MAIL_NOTIFY_REJECT   : false;
$MAIL_FROM_ADDRESS    = defined('MAIL_FROM_ADDRESS')    ? MAIL_FROM_ADDRESS          : 'no-reply@example.com';
$MAIL_FROM_NAME       = defined('MAIL_FROM_NAME')       ? MAIL_FROM_NAME             : 'RRHH';
$CSV_SEPARATOR   = defined('CSV_SEPARATOR') ? CSV_SEPARATOR : ';';
$EXCEL_ENABLED   = defined('EXCEL_ENABLED') ? (bool)EXCEL_ENABLED : true;
$EXPORT_PREFIX   = defined('EXPORT_PREFIX') ? EXPORT_PREFIX : 'certificaciones';
$UI_PAGE_SIZE          = defined('UI_PAGE_SIZE') ? (int)UI_PAGE_SIZE : 20;
$UI_SHOW_FECHA_RESP    = defined('UI_SHOW_FECHA_RESP') ? (bool)UI_SHOW_FECHA_RESP : true;
$UI_SHOW_MOTIVO        = defined('UI_SHOW_MOTIVO') ? (bool)UI_SHOW_MOTIVO : true;
$UI_MOBILE_HOME_BUTTON = defined('UI_MOBILE_HOME_BUTTON') ? (bool)UI_MOBILE_HOME_BUTTON : true;
$UI_DROPDOWN_ANCHOR    = defined('UI_DROPDOWN_ANCHOR') ? (bool)UI_DROPDOWN_ANCHOR : true;

$msg = '';

// Guardar cambios (General)
if ($tab === 'general' && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')) {
  $token = $_POST['csrf_token'] ?? '';
  if (!csrf_verify($token)) {
    $msg = 'Sesión expirada. Recarga la página.';
  } else {
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'restaurar_logo') {
      // Borrar custom_logo.* y restaurar predeterminado
      $dir = __DIR__ . '/assets/img';
      foreach (['png','jpg','jpeg'] as $ext) {
        $f = $dir . '/custom_logo.' . $ext;
        if (is_file($f)) { @unlink($f); }
      }
      $APP_LOGO = '/rendicion_cuentas/assets/img/images/escudo_policia.png';
      $local = __DIR__ . '/includes/config.local.php';
      $out  = "<?php\n";
      $out .= "define('APP_LOGO', ".var_export($APP_LOGO, true).");\n";
      @file_put_contents($local, $out);
      $msg = 'Logo restaurado al predeterminado.';
    } else {
      // Recoger valores
      $APP_NAME        = trim($_POST['APP_NAME']        ?? $APP_NAME);
      $APP_LOGO        = trim($_POST['APP_LOGO']        ?? $APP_LOGO);
      $FOOTER_URL      = trim($_POST['FOOTER_URL']      ?? $FOOTER_URL);
      $TIMEZONE        = trim($_POST['TIMEZONE']        ?? $TIMEZONE);
      $DATE_FORMAT     = trim($_POST['DATE_FORMAT']     ?? $DATE_FORMAT);
      $SESSION_TIMEOUT_MIN = max(5, (int)($_POST['SESSION_TIMEOUT_MIN'] ?? $SESSION_TIMEOUT_MIN));
      $LOGIN_MAX_ATTEMPTS  = max(1, (int)($_POST['LOGIN_MAX_ATTEMPTS']  ?? $LOGIN_MAX_ATTEMPTS));
      $CERT_REQUIRE_PDF           = isset($_POST['CERT_REQUIRE_PDF']);
      $CERT_ANALISTA_CAN_COMPLETE = isset($_POST['CERT_ANALISTA_CAN_COMPLETE']);
      $CERT_ADMIN_CAN_COMPLETE    = isset($_POST['CERT_ADMIN_CAN_COMPLETE']);
      $CERT_ADMIN_CAN_REJECT      = isset($_POST['CERT_ADMIN_CAN_REJECT']);
      $MAIL_NOTIFY_COMPLETE = isset($_POST['MAIL_NOTIFY_COMPLETE']);
      $MAIL_NOTIFY_REJECT   = isset($_POST['MAIL_NOTIFY_REJECT']);
      $MAIL_FROM_ADDRESS    = trim($_POST['MAIL_FROM_ADDRESS'] ?? $MAIL_FROM_ADDRESS);
      $MAIL_FROM_NAME       = trim($_POST['MAIL_FROM_NAME']    ?? $MAIL_FROM_NAME);
      $CSV_SEPARATOR   = ($_POST['CSV_SEPARATOR'] ?? $CSV_SEPARATOR);
      if (!in_array($CSV_SEPARATOR, [';', ',', 't'], true)) { $CSV_SEPARATOR = ';'; }
      $EXCEL_ENABLED   = isset($_POST['EXCEL_ENABLED']);
      $EXPORT_PREFIX   = trim($_POST['EXPORT_PREFIX'] ?? $EXPORT_PREFIX);
      $UI_PAGE_SIZE          = max(5, (int)($_POST['UI_PAGE_SIZE'] ?? $UI_PAGE_SIZE));
      $UI_SHOW_FECHA_RESP    = isset($_POST['UI_SHOW_FECHA_RESP']);
      $UI_SHOW_MOTIVO        = isset($_POST['UI_SHOW_MOTIVO']);
      $UI_MOBILE_HOME_BUTTON = isset($_POST['UI_MOBILE_HOME_BUTTON']);
      $UI_DROPDOWN_ANCHOR    = isset($_POST['UI_DROPDOWN_ANCHOR']);

      // Subir logo si viene archivo
      if (!empty($_FILES['LOGO_FILE']['name']) && ($_FILES['LOGO_FILE']['error'] === UPLOAD_ERR_OK)) {
        $size = (int)$_FILES['LOGO_FILE']['size'];
        if ($size > 5*1024*1024) {
          $msg = 'El logo excede el tamaño máximo (5 MB).';
        } else {
          $ext = strtolower(pathinfo($_FILES['LOGO_FILE']['name'], PATHINFO_EXTENSION));
          if (in_array($ext, ['png','jpg','jpeg'], true)) {
            $info = @getimagesize($_FILES['LOGO_FILE']['tmp_name']);
            if ($info && in_array($info['mime'], ['image/png','image/jpeg'], true)) {
              $dir = __DIR__ . '/assets/img';
              if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
              foreach (['png','jpg','jpeg'] as $e) { $prev = $dir . '/custom_logo.' . $e; if (is_file($prev)) { @unlink($prev); } }
              $destFs = $dir . '/custom_logo.' . $ext;
              if (@move_uploaded_file($_FILES['LOGO_FILE']['tmp_name'], $destFs)) {
                $APP_LOGO = '/rendicion_cuentas/assets/img/custom_logo.' . $ext;
                $msg = 'Logo actualizado correctamente.';
              } else { $msg = 'No se pudo guardar el archivo de logo.'; }
            } else { $msg = 'El archivo no es una imagen válida (PNG/JPEG).'; }
          } else { $msg = 'Formato no permitido. Use PNG o JPG.'; }
        }
      }

      // Guardar overrides
      $local = __DIR__ . '/includes/config.local.php';
      $defs = [
        'APP_NAME' => $APP_NAME,
        'APP_LOGO' => $APP_LOGO,
        'FOOTER_URL' => $FOOTER_URL,
        'TIMEZONE' => $TIMEZONE,
        'DATE_FORMAT' => $DATE_FORMAT,
        'SESSION_TIMEOUT_MIN' => (int)$SESSION_TIMEOUT_MIN,
        'LOGIN_MAX_ATTEMPTS'  => (int)$LOGIN_MAX_ATTEMPTS,
        'CERT_REQUIRE_PDF'           => (bool)$CERT_REQUIRE_PDF,
        'CERT_ANALISTA_CAN_COMPLETE' => (bool)$CERT_ANALISTA_CAN_COMPLETE,
        'CERT_ADMIN_CAN_COMPLETE'    => (bool)$CERT_ADMIN_CAN_COMPLETE,
        'CERT_ADMIN_CAN_REJECT'      => (bool)$CERT_ADMIN_CAN_REJECT,
        'MAIL_NOTIFY_COMPLETE' => (bool)$MAIL_NOTIFY_COMPLETE,
        'MAIL_NOTIFY_REJECT'   => (bool)$MAIL_NOTIFY_REJECT,
        'MAIL_FROM_ADDRESS'    => $MAIL_FROM_ADDRESS,
        'MAIL_FROM_NAME'       => $MAIL_FROM_NAME,
        'CSV_SEPARATOR' => $CSV_SEPARATOR,
        'EXCEL_ENABLED' => (bool)$EXCEL_ENABLED,
        'EXPORT_PREFIX' => $EXPORT_PREFIX,
        'UI_PAGE_SIZE'          => (int)$UI_PAGE_SIZE,
        'UI_SHOW_FECHA_RESP'    => (bool)$UI_SHOW_FECHA_RESP,
        'UI_SHOW_MOTIVO'        => (bool)$UI_SHOW_MOTIVO,
        'UI_MOBILE_HOME_BUTTON' => (bool)$UI_MOBILE_HOME_BUTTON,
        'UI_DROPDOWN_ANCHOR'    => (bool)$UI_DROPDOWN_ANCHOR,
      ];
      $out = "<?php\n";
      foreach ($defs as $k => $v) {
        if (is_bool($v))      { $out .= "define('{$k}', ".($v?'true':'false').");\n"; }
        elseif (is_int($v))   { $out .= "define('{$k}', {$v});\n"; }
        else                  { $out .= "define('{$k}', ".var_export($v, true).");\n"; }
      }
      @file_put_contents($local, $out);
      if ($msg === '') { $msg = 'Configuración general guardada.'; }
    }
  }
}

require_once __DIR__ . '/header.php';
?>
<div class="container py-3">
  <h4 class="mb-3">Configuración</h4>

  <ul class="nav nav-tabs mb-3">
    <li class="nav-item">
      <a class="nav-link <?= $tab==='general'?'active':'' ?>" href="?tab=general">General</a>
    </li>
    <li class="nav-item">
      <a class="nav-link <?= $tab==='permisos'?'active':'' ?>" href="?tab=permisos">Gestión de Permisos</a>
    </li>
    <li class="nav-item">
      <a class="nav-link <?= $tab==='integraciones'?'active':'' ?>" href="?tab=integraciones">Integraciones</a>
    </li>
  </ul>

  <?php if ($tab === 'general'): ?>
    <?php if (!empty($msg)): ?>
      <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <form method="post" class="row g-3" enctype="multipart/form-data">
      <?= csrf_input(); ?>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">Branding</h6>
          <div class="row g-3 align-items-end">
            <div class="col-md-4">
              <label class="form-label">Nombre del sistema</label>
              <input name="APP_NAME" class="form-control" value="<?= htmlspecialchars($APP_NAME) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Logo actual</label>
              <div class="border rounded p-2 d-flex align-items-center" style="height:64px;">
                <img src="<?= htmlspecialchars($APP_LOGO) ?>" alt="Logo" style="max-height:48px; max-width:100%;">
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Subir nuevo logo (PNG/JPG, máx 5MB)</label>
              <input type="file" name="LOGO_FILE" accept="image/png,image/jpeg" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Ruta del logo (opcional)</label>
              <input name="APP_LOGO" class="form-control" value="<?= htmlspecialchars($APP_LOGO) ?>">
              <div class="form-text">Si subes un archivo, esta ruta se actualizará automáticamente.</div>
            </div>
            <div class="col-md-6 text-md-end">
              <button type="submit" name="accion" value="restaurar_logo" class="btn btn-outline-secondary">Restaurar logo por defecto</button>
            </div>
            <div class="col-md-6">
              <label class="form-label">URL institucional</label>
              <input name="FOOTER_URL" class="form-control" value="<?= htmlspecialchars($FOOTER_URL) ?>">
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">Localización</h6>
          <div class="row g-2">
            <div class="col-md-4">
              <label class="form-label">Zona horaria</label>
              <input name="TIMEZONE" class="form-control" value="<?= htmlspecialchars($TIMEZONE) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Formato de fecha/hora</label>
              <input name="DATE_FORMAT" class="form-control" value="<?= htmlspecialchars($DATE_FORMAT) ?>">
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">Seguridad y Sesión</h6>
          <div class="row g-2">
            <div class="col-md-4">
              <label class="form-label">Expiración de sesión (min)</label>
              <input type="number" min="5" name="SESSION_TIMEOUT_MIN" class="form-control" value="<?= (int)$SESSION_TIMEOUT_MIN ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Intentos de login</label>
              <input type="number" min="1" name="LOGIN_MAX_ATTEMPTS" class="form-control" value="<?= (int)$LOGIN_MAX_ATTEMPTS ?>">
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">RRHH: Certificaciones</h6>
          <div class="row g-2">
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="CERT_REQUIRE_PDF" id="CERT_REQUIRE_PDF" <?= $CERT_REQUIRE_PDF?'checked':'' ?>>
              <label class="form-check-label" for="CERT_REQUIRE_PDF">Requerir PDF para completar</label>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="CERT_ANALISTA_CAN_COMPLETE" id="CERT_ANALISTA_CAN_COMPLETE" <?= $CERT_ANALISTA_CAN_COMPLETE?'checked':'' ?>>
              <label class="form-check-label" for="CERT_ANALISTA_CAN_COMPLETE">Analista puede completar</label>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="CERT_ADMIN_CAN_COMPLETE" id="CERT_ADMIN_CAN_COMPLETE" <?= $CERT_ADMIN_CAN_COMPLETE?'checked':'' ?>>
              <label class="form-check-label" for="CERT_ADMIN_CAN_COMPLETE">Admin/Dirección puede completar</label>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="CERT_ADMIN_CAN_REJECT" id="CERT_ADMIN_CAN_REJECT" <?= $CERT_ADMIN_CAN_REJECT?'checked':'' ?>>
              <label class="form-check-label" for="CERT_ADMIN_CAN_REJECT">Admin/Dirección puede rechazar</label>
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">Notificaciones</h6>
          <div class="row g-2">
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="MAIL_NOTIFY_COMPLETE" id="MAIL_NOTIFY_COMPLETE" <?= $MAIL_NOTIFY_COMPLETE?'checked':'' ?>>
              <label class="form-check-label" for="MAIL_NOTIFY_COMPLETE">Correo al completar</label>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="MAIL_NOTIFY_REJECT" id="MAIL_NOTIFY_REJECT" <?= $MAIL_NOTIFY_REJECT?'checked':'' ?>>
              <label class="form-check-label" for="MAIL_NOTIFY_REJECT">Correo al rechazar</label>
            </div>
            <div class="col-md-3">
              <label class="form-label">Remitente (email)</label>
              <input name="MAIL_FROM_ADDRESS" class="form-control" value="<?= htmlspecialchars($MAIL_FROM_ADDRESS) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Remitente (nombre)</label>
              <input name="MAIL_FROM_NAME" class="form-control" value="<?= htmlspecialchars($MAIL_FROM_NAME) ?>">
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">Exportaciones</h6>
          <div class="row g-2">
            <div class="col-md-3">
              <label class="form-label">Separador CSV</label>
              <select name="CSV_SEPARATOR" class="form-select">
                <?php $sep = $CSV_SEPARATOR; ?>
                <option value=";" <?= $sep===';'?'selected':'' ?>>Punto y coma (;)</option>
                <option value="," <?= $sep===','?'selected':'' ?>>Coma (,)</option>
                <option value="t" <?= $sep==='t'?'selected':'' ?>>Tabulador</option>
              </select>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="EXCEL_ENABLED" id="EXCEL_ENABLED" <?= $EXCEL_ENABLED?'checked':'' ?>>
              <label class="form-check-label" for="EXCEL_ENABLED">Excel habilitado</label>
            </div>
            <div class="col-md-3">
              <label class="form-label">Prefijo archivo export</label>
              <input name="EXPORT_PREFIX" class="form-control" value="<?= htmlspecialchars($EXPORT_PREFIX) ?>">
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12">
        <div class="card"><div class="card-body">
          <h6 class="card-title">Interfaz</h6>
          <div class="row g-2">
            <div class="col-md-3">
              <label class="form-label">Registros por página</label>
              <input type="number" min="5" name="UI_PAGE_SIZE" class="form-control" value="<?= (int)$UI_PAGE_SIZE ?>">
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="UI_SHOW_FECHA_RESP" id="UI_SHOW_FECHA_RESP" <?= $UI_SHOW_FECHA_RESP?'checked':'' ?>>
              <label class="form-label" for="UI_SHOW_FECHA_RESP">Mostrar Fecha Respuesta</label>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="UI_SHOW_MOTIVO" id="UI_SHOW_MOTIVO" <?= $UI_SHOW_MOTIVO?'checked':'' ?>>
              <label class="form-label" for="UI_SHOW_MOTIVO">Mostrar Motivo</label>
            </div>
            <div class="col-md-3 form-check form-switch">
              <input class="form-check-input" type="checkbox" name="UI_MOBILE_HOME_BUTTON" id="UI_MOBILE_HOME_BUTTON" <?= $UI_MOBILE_HOME_BUTTON?'checked':'' ?>>
              <label class="form-label" for="UI_MOBILE_HOME_BUTTON">Botón Inicio móvil</label>
            </div>
          </div>
        </div></div>
      </div>

      <div class="col-12 text-end">
        <button class="btn btn-primary" name="accion" value="guardar">Guardar configuración</button>
      </div>
    </form>

  <?php elseif ($tab === 'permisos'): ?>
    <div class="card">
      <div class="card-body p-0">
        <?php define('PERMISOS_EMBED', true); include __DIR__ . '/admin/permisos.php'; ?>
      </div>
    </div>

  <?php elseif ($tab === 'integraciones'): ?>
    <div class="card">
      <div class="card-body">
        <h6 class="card-title">Integraciones</h6>
        <p class="text-muted">Configura módulos externos (LDAP, correo, etc.).</p>
        <a href="/rendicion_cuentas/integraciones.php" class="btn btn-outline-secondary">
          <i class="fa-solid fa-plug"></i> Abrir Integraciones
        </a>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php
$footer = __DIR__ . '/footer.php';
if (file_exists($footer)) { require_once $footer; } else { echo '</main></body></html>'; }
?>