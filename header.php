<?php
require_once __DIR__ . '/includes/cert_session.php';
cert_session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/security.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'Sistema de Recursos Humanos') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <style>
    .navbar .nav-link { padding-left:.5rem; padding-right:.5rem; }
    @media (max-width: 576px) {
      .navbar-brand img { height: 40px !important; }
      .navbar-brand span { font-size: 1rem !important; }
    }
  </style>
</head>
<body>
<nav class="navbar navbar-expand-md navbar-dark" style="background:#003366;">
  <div class="container-fluid">
    <a class="navbar-brand d-flex align-items-center" href="<?= isset($_SESSION['usuario_id']) ? '/rendicion_cuentas/admin/dashboard.php' : '/rendicion_cuentas/login.php' ?>">
      <img src="<?= htmlspecialchars(defined('APP_LOGO') ? APP_LOGO : '/rendicion_cuentas/assets/img/images/escudo_policia.png') ?>" alt="Logo" style="height:56px;" class="me-2">
      <span class="fw-semibold"><?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'Sistema de Recursos Humanos') ?></span>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#topNav" aria-controls="topNav" aria-expanded="false" aria-label="Abrir menú">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="topNav">
      <ul class="navbar-nav ms-auto align-items-center gap-2">
        <li class="nav-item">
          <a class="nav-link text-white" href="<?= isset($_SESSION['usuario_id']) ? '/rendicion_cuentas/admin/dashboard.php' : '/rendicion_cuentas/login.php' ?>"><i class="fa-solid fa-house"></i> Inicio</a>
        </li>
        <li class="nav-item d-none d-md-block">
          <span class="nav-link text-white"><i class="fa-solid fa-user"></i> <?= htmlspecialchars($_SESSION['usuario_nombre'] ?? 'Invitado') ?></span>
        </li>
        <li class="nav-item d-none d-md-block">
          <span class="nav-link text-success"><i class="fa-solid fa-circle"></i> En línea</span>
        </li>

        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle text-white" href="#" id="configDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fa-solid fa-gear"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="configDropdown">
            <?php if (($_SESSION['usuario_rol'] ?? '') === 'usuario'): ?>
              <li>
                <a class="dropdown-item" href="/rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php">
                  <i class="fa-solid fa-file-signature"></i> Mis certificaciones
                </a>
              </li>
            <?php endif; ?>

            <?php if (function_exists('has_cap') && has_cap('ver_rrhh')): ?>
              <li>
                <a class="dropdown-item" href="/rendicion_cuentas/recursos_humanos/index.php">
                  <i class="fa-solid fa-briefcase"></i> RRHH
                </a>
              </li>
            <?php endif; ?>

            <?php if (function_exists('has_cap') && has_cap('ver_config')): ?>
              <li>
                <a class="dropdown-item" href="/rendicion_cuentas/configuracion.php">
                  <i class="fa-solid fa-sliders"></i> Configuración
                </a>
              </li>
            <?php endif; ?>

            <li>
              <a class="dropdown-item" href="/rendicion_cuentas/perfil.php">
                <i class="fa-solid fa-id-badge"></i> Mi Perfil
              </a>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item text-danger" href="/rendicion_cuentas/logout.php">Cerrar sesión</a>
            </li>
          </ul>
        </li>

        <li class="nav-item d-none d-md-block">
          <a class="nav-link text-white position-relative" href="#">
            <i class="fa-solid fa-bell"></i>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">3</span>
          </a>
        </li>
      </ul>
    </div>
  </div>
</nav>
<main class="p-3">
