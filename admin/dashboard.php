<?php
include __DIR__ . "/../includes/check_auth.php";

$titulo = "Panel Principal";

ob_start();
?>
<div class="container mt-4">
  <div class="row g-3">
    <div class="col-md-4">
      <div class="card shadow-sm h-100">
        <div class="card-body text-center">
          <i class="fa-solid fa-file-lines fs-1 text-primary mb-2"></i>
          <h5 class="card-title">Certificaciones</h5>
          <p class="text-muted">Solicitudes y seguimiento de certificaciones institucionales.</p>
          <a class="btn btn-sm btn-primary" href="/rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php">Abrir certificaciones</a>
        </div>
      </div>
    </div>
    <?php if (($_SESSION['usuario_rol'] ?? '') === 'admin'): ?>
    <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body text-center"><i class="fa-solid fa-users-gear fs-1 text-primary mb-2"></i><h5 class="card-title">Usuarios y accesos</h5><p class="text-muted">Habilitar funcionarios y asignar roles de certificaciones.</p><a class="btn btn-sm btn-primary" href="cert_accesos.php">Gestionar accesos</a></div></div></div>
    <?php endif; ?>
    <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body text-center"><i class="fa-solid fa-inbox fs-1 text-primary mb-2"></i><h5 class="card-title">Bandeja operativa</h5><p class="text-muted">Recepción, asignaciones y supervisión según roles.</p><a class="btn btn-sm btn-primary" href="/rendicion_cuentas/recursos_humanos/modulos/certificaciones/operativo.php">Abrir bandeja</a></div></div></div>
  </div>
</div>
<?php
$contenido = ob_get_clean();
include __DIR__ . "/plantilla.php";
?>