<?php
require_once __DIR__ . '/includes/check_auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/config.php';

// Solo admin
$rol = $_SESSION['usuario_rol'] ?? '';
if ($rol !== 'admin') { header('Location: /rendicion_cuentas/perfil.php'); exit; }

// Helpers CSRF (por compatibilidad)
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

$msg = '';

// Guardar Integración LDAP
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  if (!csrf_verify($_POST['csrf_token'] ?? '')) {
    $msg = 'Sesión expirada. Recarga la página.';
  } else {
    $LDAP_ENABLED  = isset($_POST['LDAP_ENABLED']);
    $LDAP_HOST     = trim($_POST['LDAP_HOST'] ?? (defined('LDAP_HOST') ? LDAP_HOST : ''));
    $LDAP_PORT     = (int)($_POST['LDAP_PORT'] ?? (defined('LDAP_PORT') ? LDAP_PORT : 389));
    $LDAP_SECURITY = trim($_POST['LDAP_SECURITY'] ?? (defined('LDAP_SECURITY') ? LDAP_SECURITY : 'none'));
    $LDAP_BASE_DN  = trim($_POST['LDAP_BASE_DN'] ?? (defined('LDAP_BASE_DN') ? LDAP_BASE_DN : ''));
    $LDAP_BIND_DN  = trim($_POST['LDAP_BIND_DN'] ?? (defined('LDAP_BIND_DN') ? LDAP_BIND_DN : ''));
    $LDAP_BIND_PASS_IN = (string)($_POST['LDAP_BIND_PASS'] ?? '');
    $LDAP_BIND_PASS = $LDAP_BIND_PASS_IN !== '' ? $LDAP_BIND_PASS_IN : (defined('LDAP_BIND_PASS') ? LDAP_BIND_PASS : '');
    $LDAP_GROUP_ROLE_MAP = (string)($_POST['LDAP_GROUP_ROLE_MAP'] ?? (defined('LDAP_GROUP_ROLE_MAP') ? LDAP_GROUP_ROLE_MAP : '[]'));

    // Conservar otros valores actuales al escribir overrides
    $defs = [
      'APP_NAME' => (defined('APP_NAME') ? APP_NAME : 'Sistema de Recursos Humanos'),
      'APP_LOGO' => (defined('APP_LOGO') ? APP_LOGO : '/rendicion_cuentas/assets/img/images/escudo_policia.png'),
      'FOOTER_URL' => (defined('FOOTER_URL') ? FOOTER_URL : '#'),
      'TIMEZONE' => (defined('TIMEZONE') ? TIMEZONE : date_default_timezone_get()),
      'DATE_FORMAT' => (defined('DATE_FORMAT') ? DATE_FORMAT : 'd/m/Y H:i'),
      'SESSION_TIMEOUT_MIN' => (int)(defined('SESSION_TIMEOUT_MIN') ? SESSION_TIMEOUT_MIN : 30),
      'LOGIN_MAX_ATTEMPTS'  => (int)(defined('LOGIN_MAX_ATTEMPTS') ? LOGIN_MAX_ATTEMPTS : 5),
      'CERT_REQUIRE_PDF' => (bool)(defined('CERT_REQUIRE_PDF') ? CERT_REQUIRE_PDF : true),
      'CERT_ANALISTA_CAN_COMPLETE' => (bool)(defined('CERT_ANALISTA_CAN_COMPLETE') ? CERT_ANALISTA_CAN_COMPLETE : false),
      'CERT_ADMIN_CAN_COMPLETE'    => (bool)(defined('CERT_ADMIN_CAN_COMPLETE') ? CERT_ADMIN_CAN_COMPLETE : true),
      'CERT_ADMIN_CAN_REJECT'      => (bool)(defined('CERT_ADMIN_CAN_REJECT') ? CERT_ADMIN_CAN_REJECT : true),
      'MAIL_NOTIFY_COMPLETE' => (bool)(defined('MAIL_NOTIFY_COMPLETE') ? MAIL_NOTIFY_COMPLETE : false),
      'MAIL_NOTIFY_REJECT'   => (bool)(defined('MAIL_NOTIFY_REJECT') ? MAIL_NOTIFY_REJECT : false),
      'MAIL_FROM_ADDRESS'    => (defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : 'no-reply@example.com'),
      'MAIL_FROM_NAME'       => (defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'RRHH'),
      'CSV_SEPARATOR' => (defined('CSV_SEPARATOR') ? CSV_SEPARATOR : ';'),
      'EXCEL_ENABLED' => (bool)(defined('EXCEL_ENABLED') ? EXCEL_ENABLED : true),
      'EXPORT_PREFIX' => (defined('EXPORT_PREFIX') ? EXPORT_PREFIX : 'certificaciones'),
      'UI_PAGE_SIZE'          => (int)(defined('UI_PAGE_SIZE') ? UI_PAGE_SIZE : 20),
      'UI_SHOW_FECHA_RESP'    => (bool)(defined('UI_SHOW_FECHA_RESP') ? UI_SHOW_FECHA_RESP : true),
      'UI_SHOW_MOTIVO'        => (bool)(defined('UI_SHOW_MOTIVO') ? UI_SHOW_MOTIVO : true),
      'UI_MOBILE_HOME_BUTTON' => (bool)(defined('UI_MOBILE_HOME_BUTTON') ? UI_MOBILE_HOME_BUTTON : true),
      'UI_DROPDOWN_ANCHOR'    => (bool)(defined('UI_DROPDOWN_ANCHOR') ? UI_DROPDOWN_ANCHOR : true),
      // LDAP
      'LDAP_ENABLED'   => (bool)$LDAP_ENABLED,
      'LDAP_HOST'      => $LDAP_HOST,
      'LDAP_PORT'      => (int)$LDAP_PORT,
      'LDAP_SECURITY'  => $LDAP_SECURITY,
      'LDAP_BASE_DN'   => $LDAP_BASE_DN,
      'LDAP_BIND_DN'   => $LDAP_BIND_DN,
      'LDAP_BIND_PASS' => $LDAP_BIND_PASS,
      'LDAP_GROUP_ROLE_MAP' => $LDAP_GROUP_ROLE_MAP,
    ];

    $local = __DIR__ . '/includes/config.local.php';
    $out = "<?php\n";
    foreach ($defs as $k => $v) {
      if (is_bool($v))      { $out .= "define('{$k}', ".($v?'true':'false').");\n"; }
      elseif (is_int($v))   { $out .= "define('{$k}', {$v});\n"; }
      else                  { $out .= "define('{$k}', ".var_export($v, true).");\n"; }
    }
    @file_put_contents($local, $out);
    if ($msg === '') { $msg = 'Integraciones (LDAP) guardadas.'; }
  }
}

require_once __DIR__ . '/header.php';
?>
<div class="container py-3">
  <h4 class="mb-3">Integraciones</h4>
  <?php if (!empty($msg)): ?>
    <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>

  <form method="post" class="row g-3">
    <?= csrf_input(); ?>
    <div class="col-12">
      <div class="card"><div class="card-body">
        <h6 class="card-title">LDAP</h6>
        <div class="row g-2">
          <div class="col-md-3 form-check form-switch">
            <input class="form-check-input" type="checkbox" name="LDAP_ENABLED" id="LDAP_ENABLED" <?= defined('LDAP_ENABLED') && LDAP_ENABLED ? 'checked' : '' ?>>
            <label class="form-check-label" for="LDAP_ENABLED">Habilitar LDAP</label>
          </div>
          <div class="col-md-4">
            <label class="form-label">Servidor (host)</label>
            <input name="LDAP_HOST" class="form-control" value="<?= htmlspecialchars(defined('LDAP_HOST')?LDAP_HOST:'') ?>">
          </div>
          <div class="col-md-2">
            <label class="form-label">Puerto</label>
            <input type="number" name="LDAP_PORT" class="form-control" value="<?= (int)(defined('LDAP_PORT')?LDAP_PORT:389) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label">Seguridad</label>
            <?php $sec = defined('LDAP_SECURITY')?LDAP_SECURITY:'none'; ?>
            <select name="LDAP_SECURITY" class="form-select">
              <option value="none" <?= $sec==='none'?'selected':'' ?>>Ninguna</option>
              <option value="starttls" <?= $sec==='starttls'?'selected':'' ?>>StartTLS</option>
              <option value="ldaps" <?= $sec==='ldaps'?'selected':'' ?>>LDAPS</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Base DN</label>
            <input name="LDAP_BASE_DN" class="form-control" value="<?= htmlspecialchars(defined('LDAP_BASE_DN')?LDAP_BASE_DN:'') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Bind DN</label>
            <input name="LDAP_BIND_DN" class="form-control" value="<?= htmlspecialchars(defined('LDAP_BIND_DN')?LDAP_BIND_DN:'') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Bind Password</label>
            <input type="password" name="LDAP_BIND_PASS" class="form-control" value="">
            <div class="form-text">Dejar vacío para mantener el actual.</div>
          </div>
          <div class="col-12">
            <label class="form-label">Mapeo Grupo→Rol (JSON)</label>
            <textarea name="LDAP_GROUP_ROLE_MAP" class="form-control" rows="3"><?= htmlspecialchars(defined('LDAP_GROUP_ROLE_MAP')?LDAP_GROUP_ROLE_MAP:'[]') ?></textarea>
          </div>
        </div>
      </div></div>
    </div>
    <div class="col-12 text-end">
      <button class="btn btn-primary">Guardar Integración LDAP</button>
    </div>
  </form>
</div>
<?php include __DIR__ . '/footer.php'; ?>