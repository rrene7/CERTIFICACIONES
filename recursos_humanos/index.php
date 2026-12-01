<?php
// Protege la página principal, pero excluye submódulos
if (!preg_match('#/modulos/(certificaciones|vacaciones|otros_tramites)/#', $_SERVER['PHP_SELF'])) {
    include "../includes/check_auth.php";
}

// Solo RRHH, Dirección o Admin pueden acceder
if (!in_array($_SESSION['usuario_rol'] ?? '', ['admin','rrhh','direccion','usuario'])) {
    header("Location: ../login.php");
    exit;
}

$titulo = "Módulo de Recursos Humanos";
include "../header.php";
?>

<div class="container mt-4">
    <div class="d-flex align-items-center mb-3">
        <h3 class="me-3 text-primary">
            <i class="fa-solid fa-briefcase"></i> Recursos Humanos
        </h3>
        <span class="badge bg-success">
            Acceso: <?= htmlspecialchars($_SESSION['usuario_rol'] ?? '') ?>
        </span>
    </div>

    <div class="row g-4 justify-content-center">
        <!-- Certificaciones -->
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body text-center">
                    <img src="../assets/img/logocer.png"
     class="d-block mx-auto mb-2"
     style="width:70px;"
     alt="Certificaciones">

                    <h5 class="card-title fw-bold">Certificaciones</h5>
                    <p class="text-muted">Generar, revisar y gestionar solicitudes institucionales.</p>
                    <a href="modulos/certificaciones/panel.php" class="btn btn-primary w-100">Ir a Certificaciones</a>

                </div>
            </div>
        </div>

    </div>
</div>

<?php include "../footer.php"; ?>
