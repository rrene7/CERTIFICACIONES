<?php
include __DIR__ . "/../includes/check_auth.php";

$titulo = "Panel Principal";

ob_start();
?>
<div class="container mt-4">
  <div class="row g-3 justify-content-center">
    <div class="col-md-5">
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
    <div class="col-md-5"><div class="card shadow-sm h-100"><div class="card-body text-center"><i class="fa-solid fa-users-gear fs-1 text-primary mb-2"></i><h5 class="card-title">Usuarios y accesos</h5><p class="text-muted">Habilitar funcionarios y asignar roles de certificaciones.</p><a class="btn btn-sm btn-primary" href="cert_accesos.php">Gestionar accesos</a></div></div></div>
    <div class="col-md-5"><div class="card shadow-sm h-100"><div class="card-body text-center"><i class="fa-solid fa-pen-nib fs-1 text-primary mb-2"></i><h5 class="card-title">Firmantes institucionales</h5><p class="text-muted">Configurar cargo y custodia de firma.</p><a class="btn btn-sm btn-primary" href="cert_firmantes.php">Gestionar firmantes</a></div></div></div>
    <?php endif; ?>
  </div>
</div>
<?php
$contenido = ob_get_clean();
include __DIR__ . "/plantilla.php";
?>