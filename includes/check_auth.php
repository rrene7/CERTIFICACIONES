<?php
require_once __DIR__.'/cert_session.php';
cert_session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: /rendicion_cuentas/login.php');exit;
}
