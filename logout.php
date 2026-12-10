<?php
require_once __DIR__.'/includes/cert_session.php';
cert_session_start();
header('Cache-Control: no-store');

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

// El cierre solo afecta la sesión de Certificaciones.
header('Location: login.php');
exit;
?>
