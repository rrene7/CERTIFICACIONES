<?php
session_start();
header('Cache-Control: no-store');
$institutional = ($_SESSION['cert_auth_source'] ?? '') === 'rrhh2029';

// 🔹 Limpiar todas las variables de sesión
$_SESSION = [];

// 🔹 Destruir la sesión actual
session_unset();
session_destroy();

// 🔹 Borrar la cookie de sesión si existe
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 🔹 Redirigir de vuelta al login en la raíz
// Usar el cierre de sesión nativo de RRHH para invalidar también la sesión institucional.
header('Location: '.($institutional ? '/rrhh2029/public/?route=/logout' : 'login.php'));
exit;
?>
