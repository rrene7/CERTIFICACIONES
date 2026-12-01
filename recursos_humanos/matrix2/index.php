<?php
// Cargar funciones principales
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../header.php';
require_once __DIR__ . '/includes/util.php';

// Validar roles permitidos
if (!matrix_has_cap(['admin','rrhh','direccion'])) {
    matrix_abort_403();
}

// Título de la página
$title = "MATRIX 2.0 (SRH 2.0)";
?>
<div class="container py-4">
    <h3 class="mb-4">
        <i class="fa-solid fa-database text-primary"></i> MATRIX 2.0 (SRH 2.0)
        <span class="badge bg-info">Beta</span>
    </h3>
    <div class="row g-3">
        <!-- Empleados (Registro) -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h5 class="card-title">Empleados (Registro)</h5>
                    <p class="card-text">Crear y editar datos de personal.</p>
                    <a class="btn btn-success" href="empleados/index.php">Abrir</a>
                </div>
            </div>
        </div>
        <!-- Acciones de Personal -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h5 class="card-title">Acciones de Personal</h5>
                    <p class="card-text">Registrar ascensos, traslados, rotaciones, vacaciones y otras acciones.</p>
                    <a class="btn btn-primary" href="acciones/index.php">Abrir</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../footer.php'; ?>
