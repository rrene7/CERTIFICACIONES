<?php
// Autenticación básica centralizada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Si no hay sesión iniciada, redirige siempre al login absoluto del módulo
if (!isset($_SESSION['usuario_id'])) {
    header('Location: /rendicion_cuentas/login.php');
    exit;
}
?>
