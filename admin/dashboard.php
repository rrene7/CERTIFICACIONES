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
          <i class="fa-solid fa-briefcase fs-1 text-primary mb-2"></i>
          <h5 class="card-title">Recursos Humanos</h5>
          <p class="text-muted">Accede a certificaciones y más.</p>
          <a class="btn btn-primary w-100" href="/rendicion_cuentas/recursos_humanos/index.php">Ir a RRHH</a>
        </div>
      </div>
    </div>
  </div>
</div>
<?php
$contenido = ob_get_clean();
include __DIR__ . "/plantilla.php";
?>