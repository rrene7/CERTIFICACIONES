<?php
require_once __DIR__ . '/../includes/util.php';
require_once __DIR__ . '/../../../includes/config.php';

if (!matrix_has_cap(['admin','rrhh'])) matrix_abort_403();

$pdo = function_exists('matrix_db') ? matrix_db() : (function_exists('matrix_pdo') ? matrix_pdo() : null);
if (!$pdo) matrix_abort('BD no disponible');

// Búsqueda opcional
$search = trim($_GET['buscar'] ?? '');
$sql = "SELECT id, codigo, nombre FROM cat_acciones WHERE codigo <> '01'";
$params = [];

if ($search !== '') {
    $sql .= " AND (codigo LIKE ? OR nombre LIKE ?)";
    $params = ["%$search%", "%$search%"];
}

$sql .= " ORDER BY codigo";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$acciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

matrix_header('Acciones de Personal');
?>

<style>
.btn-accion {
    height: 80px; /* altura uniforme */
    display: flex;
    align-items: center;
    justify-content: center;
    white-space: normal;
    font-weight: 500;
    transition: 0.2s;
}
.btn-accion:hover {
    background-color: #0d6efd;
    color: white;
    transform: scale(1.03);
}
</style>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="m-0">
            <i class="fa-solid fa-clipboard-list text-primary"></i> Módulo de Acciones de Personal
        </h4>

        <!-- Buscador -->
        <form method="get" class="d-flex" style="max-width: 280px;">
            <input type="text" class="form-control form-control-sm me-2" name="buscar"
                   placeholder="Buscar acción..." value="<?= htmlspecialchars($search) ?>">
            <button class="btn btn-sm btn-primary">Buscar</button>
        </form>
    </div>

    <?php if (count($acciones) === 0): ?>
        <div class="alert alert-warning">No se encontraron acciones.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($acciones as $acc): ?>
                <div class="col-xxl-2 col-lg-3 col-md-4 col-sm-6">
                    <a href="nueva.php?tipo_accion_id=<?= (int)$acc['id'] ?>"
                       class="btn btn-outline-primary w-100 btn-accion text-center shadow-sm">
                        <div>
                            <strong><?= htmlspecialchars($acc['codigo']) ?></strong><br>
                            <?= htmlspecialchars($acc['nombre']) ?>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php matrix_footer(); ?>
