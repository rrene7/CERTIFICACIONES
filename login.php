<?php
require_once __DIR__ . '/includes/cert_session.php';
cert_session_start();
if (($_SESSION['cert_auth_source']??'')==='institutional_token') {
    require_once __DIR__.'/includes/check_auth.php';
    header('Location: admin/dashboard.php');exit;
}
include __DIR__ . "/db.php";
require_once __DIR__ . "/includes/security.php";
require_once __DIR__ . "/includes/config.php";
require_once __DIR__ . "/includes/ldap.php";
require_once __DIR__ . '/includes/institutional_auth.php';

// Si ya está logueado, redirige según su rol
if (isset($_SESSION['usuario_rol'])) {
    switch ($_SESSION['usuario_rol']) {
        case 'admin':      header("Location: admin/dashboard.php"); exit;
        case 'direccion':  header("Location: direccion/index.php"); exit;
        case 'rrhh':       header("Location: recursos_humanos/index.php"); exit;
        case 'analista':   header("Location: analista_rh/index.php"); exit;
        case 'usuario':    header("Location: usuario/index.php"); exit;
    }
}

$error = isset($_GET['expirada']) ? "Sesión institucional expirada o acceso no habilitado." : "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['auth_method'] ?? '') === 'institutional') {
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $error = 'Sesión expirada. Por favor recarga el formulario.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $token = $username !== '' && $password !== '' ? cert_institutional_password_token($username, $password) : null;
        try { $institucionalOk=$token!==null && cert_institutional_login($conn,$token); }
        catch(Throwable $ex){error_log('Certificaciones: autenticación institucional no disponible '.get_class($ex));$institucionalOk=false;}
        if ($institucionalOk) {
            session_write_close();
            header('Location: admin/dashboard.php'); exit;
        }
        $error = 'No fue posible validar sus credenciales institucionales o su acceso no está habilitado.';
        if($diagnostic=cert_institutional_local_diagnostic())$error.=' '.$diagnostic;
    }
}

// Asegurar columnas para integración AD (si se usará)
function ensure_user_ad_columns($conn){
    $cols=[]; $res=@$conn->query("SHOW COLUMNS FROM usuarios");
    if($res){ while($r=$res->fetch_assoc()){ $cols[$r['Field']]=true; } }
    if(!isset($cols['auth_source']))    { @$conn->query("ALTER TABLE usuarios ADD COLUMN auth_source ENUM('ad','local') NOT NULL DEFAULT 'local'"); }
    if(!isset($cols['ad_username']))    { @$conn->query("ALTER TABLE usuarios ADD COLUMN ad_username VARCHAR(150) NULL"); }
    if(!isset($cols['last_ad_sync']))   { @$conn->query("ALTER TABLE usuarios ADD COLUMN last_ad_sync DATETIME NULL"); }
    if(!isset($cols['activo']))         { @$conn->query("ALTER TABLE usuarios ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1"); }
}
ensure_user_ad_columns($conn);

function get_or_create_role_id($conn, $roleName){
    $stmt=$conn->prepare("SELECT id FROM roles WHERE nombre=? LIMIT 1");
    $stmt->bind_param('s',$roleName); $stmt->execute(); $r=$stmt->get_result()->fetch_assoc();
    if($r){ return (int)$r['id']; }
    $stmt=$conn->prepare("INSERT INTO roles (nombre) VALUES (?)");
    $stmt->bind_param('s',$roleName); $stmt->execute();
    return (int)$conn->insert_id;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['auth_method'] ?? '') !== 'institutional') {
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $error = "Sesión expirada. Por favor recarga el formulario.";
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');

        // Intento AD si está habilitado y el input parece usuario (sin @)
        $maybeUser = (strpos($email, '@') === false) ? $email : '';
        if (ldap_is_enabled() && $maybeUser !== '') {
            [$ok, $attrs] = ad_auth($maybeUser, $password, $adAttrs);
            if ($ok) {
                $adName  = $adAttrs['name'] ?: $adAttrs['cn'] ?: $maybeUser;
                $adMail  = $adAttrs['mail'] ?: '';
                $groups  = ad_groups_from_attrs($adAttrs);
                $role    = ad_role_from_groups($groups); if ($role==='') $role='usuario';
                $rolId   = get_or_create_role_id($conn, $role);
                // Upsert usuario por ad_username
                $stmt = $conn->prepare("SELECT id FROM usuarios WHERE ad_username=? LIMIT 1");
                $stmt->bind_param('s', $maybeUser); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc();
                if ($row) {
                    $uid=(int)$row['id'];
                    $stmt=$conn->prepare("UPDATE usuarios SET nombre=?, email=?, rol_id=?, auth_source='ad', last_ad_sync=NOW(), activo=1 WHERE id=?");
                    $stmt->bind_param('ssii', $adName, $adMail, $rolId, $uid); $stmt->execute();
                } else {
                    $hash=password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
                    $stmt=$conn->prepare("INSERT INTO usuarios (nombre, email, rol_id, password, auth_source, ad_username, last_ad_sync, activo) VALUES (?, ?, ?, ?, 'ad', ?, NOW(), 1)");
                    $stmt->bind_param('ssiss', $adName, $adMail, $rolId, $hash, $maybeUser); $stmt->execute();
                    $uid=(int)$conn->insert_id;
                }

                // Login
                session_regenerate_id(true);
                $_SESSION['usuario_id'] = $uid;
                $_SESSION['usuario_nombre'] = $adName;
                $_SESSION['usuario_rol'] = $role;

                switch ($role) {
                    case 'admin':      header("Location: admin/dashboard.php"); break;
                    case 'direccion':  header("Location: direccion/index.php"); break;
                    case 'rrhh':       header("Location: recursos_humanos/index.php"); break;
                    case 'analista':   header("Location: analista_rh/index.php"); break;
                    case 'usuario':    default: header("Location: usuario/index.php"); break;
                }
                exit;
            }
            // si falla AD, continúa con local
        }

        $stmt = $conn->prepare(
            "SELECT u.id, u.nombre, u.email, u.password, r.nombre AS rol
             FROM usuarios u
             JOIN roles r ON u.rol_id = r.id
             WHERE u.email = ? AND u.activo = 1
             LIMIT 1"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['usuario_id'] = $user['id'];
                $_SESSION['usuario_nombre'] = $user['nombre'];
                $_SESSION['usuario_rol'] = $user['rol'];

                switch ($user['rol']) {
                    case 'admin':      header("Location: admin/dashboard.php"); break;
                    case 'direccion':  header("Location: direccion/index.php"); break;
                    case 'rrhh':       header("Location: recursos_humanos/index.php"); break;
                    case 'analista':   header("Location: analista_rh/index.php"); break;
                    case 'usuario':    default: header("Location: usuario/index.php"); break;
                }
                exit;
            } else {
                $error = "Contraseña incorrecta.";
            }
        } else {
            $error = "El correo no está registrado o el usuario está inactivo.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Login - Policía Nacional de Panamá</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body {
            background: linear-gradient(to bottom, #003366, #006699);
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, sans-serif;
        }
        .login-container { max-width: 400px; width: 100%; }
        .card { border-radius: 10px; padding: 30px; box-shadow: 0 4px 12px rgba(0,0,0,0.2); }
        .logo { display: block; margin: 0 auto 20px auto; width: 120px; }
        h3 { text-align: center; color: #003366; font-weight: bold; margin-bottom: 20px; }
        label { font-weight: bold; }
        .btn-primary { background-color: #003366; border: none; }
        .btn-primary:hover { background-color: #002244; }
    </style>
</head>
<body>
<div class="login-container">
    <div class="card">
        <img src="assets/img/imagesescudo_policia.png" alt="Escudo Policía Nacional de Panamá" class="logo">
        <h3>Sistema de Certificaciones</h3>
        <?php if (!empty($error)) echo "<div class='alert alert-danger'>".htmlspecialchars($error, ENT_QUOTES, 'UTF-8')."</div>"; ?>
        <form method="POST" autocomplete="on">
            <?php echo csrf_input(); ?>
            <input type="hidden" name="auth_method" value="institutional">
            <div class="mb-3">
                <label>Usuario institucional</label>
                <input type="text" name="username" class="form-control" required autocomplete="username">
            </div>
            <div class="mb-3">
                <label>Contraseña institucional</label>
                <input type="password" name="password" class="form-control" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary w-100">Ingresar</button>
        </form>
        <a class="btn btn-outline-secondary w-100 mt-2" href="acceso_rrhh.php">Usar sesión activa de RRHH2029</a>
        <p class="text-muted small text-center mt-2">Certificaciones conserva una sesión independiente y solo valida su identidad institucional.</p>
        <details><summary class="small text-secondary mb-3">Acceso local de respaldo</summary>
        <form method="POST" autocomplete="off">
            <?php echo csrf_input(); ?>
            <input type="hidden" name="auth_method" value="local_backup">
            <div class="mb-3">
                <label>Correo de cuenta local</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="mb-3">
                <label>Contraseña</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <button class="btn btn-primary w-100">Ingresar</button>
        </form>
        </details>
    </div>
</div>
</body>
</html>
