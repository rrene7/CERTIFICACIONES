<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (($_SESSION['cert_auth_source']??'')==='rrhh2029') {
    require_once __DIR__.'/cert_sso.php';
    if (!cert_sso_revalidate()) {
        $_SESSION=[];session_destroy();
        header('Location: /rendicion_cuentas/login.php?expirada=1');exit;
    }
}
if (!isset($_SESSION['usuario_id'])) {
    header('Location: /rendicion_cuentas/login.php');exit;
}
