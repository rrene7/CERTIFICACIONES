<?php
// Autenticación
require_once __DIR__ . '/../../includes/check_auth.php';

// Roles permitidos
if (!in_array($_SESSION['usuario_rol'] ?? '', ['admin','rrhh','direccion','usuario'])) {
    header('Location: ../../login.php');
    exit;
}

// Configuración general + utilidades MATRIX (matrix_db, helpers)
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../matrix2/includes/util.php';

// Conexión a BD
$pdo = matrix_db();

function col_exists(PDO $pdo, string $table, string $col): bool {
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
        $st->execute([$col]);
        return (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return false;
    }
}

// Detectar columnas disponibles en empleados
$has_posicion  = col_exists($pdo, 'empleados', 'posicion');
$has_placa     = col_exists($pdo, 'empleados', 'placa');
$has_rango     = col_exists($pdo, 'empleados', 'rango');
$has_grado     = col_exists($pdo, 'empleados', 'grado');
$has_apellido  = col_exists($pdo, 'empleados', 'apellido');
$has_apellidos = col_exists($pdo, 'empleados', 'apellidos');
$has_unidad_id = col_exists($pdo, 'empleados', 'unidad_id');
$has_id_unidad = col_exists($pdo, 'empleados', 'id_unidad');
$has_unidad_txt= col_exists($pdo, 'empleados', 'unidad');

// Filtros
$cedula   = trim($_GET['cedula'] ?? '');
$posicion = trim($_GET['posicion'] ?? '');
$placa    = trim($_GET['placa'] ?? '');
$nombre   = trim($_GET['nombre'] ?? '');

// Construir SELECT dinámico
$nameExpr = "COALESCE(e.nombre,'')";
if ($has_apellido)      { $nameExpr = "CONCAT(COALESCE(e.nombre,''),' ',COALESCE(e.apellido,''))"; }
elseif ($has_apellidos) { $nameExpr = "CONCAT(COALESCE(e.nombre,''),' ',COALESCE(e.apellidos,''))"; }

$unidadExpr = "''"; $joinUnidad = '';
if ($has_unidad_id)      { $unidadExpr = "z.nombre"; $joinUnidad = " LEFT JOIN cat_unidades z ON z.id = e.unidad_id "; }
elseif ($has_id_unidad)  { $unidadExpr = "z.nombre"; $joinUnidad = " LEFT JOIN cat_unidades z ON z.id = e.id_unidad "; }
elseif ($has_unidad_txt) { $unidadExpr = "e.unidad"; }

$select = [
    "e.id_empleado AS id",
    "$nameExpr AS nombre",
    "e.cedula",
    ($has_posicion ? "e.posicion AS posicion" : "NULL AS posicion"),
    ($has_placa ? "e.placa AS placa" : "'' AS placa"),
    ($has_rango ? "e.rango AS grado" : ($has_grado ? "e.grado AS grado" : "'' AS grado")),
    "$unidadExpr AS unidad"
];

$sql = "SELECT \n          ".implode(",\n          ", $select)."\n        FROM empleados e\n        $joinUnidad\n        WHERE 1=1";

$params = [];

if ($cedula !== '') {
    $sql .= " AND e.cedula LIKE :ced";
    $params[':ced'] = "%$cedula%";
}
if ($posicion !== '' && $has_posicion) {
    // Posición es única, filtrar por igualdad exacta
    $sql .= " AND e.posicion = :pos";
    $params[':pos'] = $posicion;
}
if ($placa !== '' && $has_placa) {
    $sql .= " AND e.placa LIKE :pla";
    $params[':pla'] = "%$placa%";
}
if ($nombre !== '') {
    $sql .= " AND $nameExpr LIKE :nom";
    $params[':nom'] = "%$nombre%";
}

// Límite para evitar resultados excesivos si no hay filtros
$limit = 200;
$orderExpr = $has_apellido ? 'e.apellido, e.nombre' : ($has_apellidos ? 'e.apellidos, e.nombre' : 'e.nombre');
$sql  .= " ORDER BY $orderExpr LIMIT $limit";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

$titulo = "Consultas de Personal";
include __DIR__ . '/../../header.php';
?>

<div class="container mt-4">
    <div class="d-flex align-items-center mb-4">
        <h3 class="me-3 text-primary">
            <i class="fa-solid fa-magnifying-glass"></i> Consultas de Personal
        </h3>
        <span class="badge bg-success">
            Acceso: <?= htmlspecialchars($_SESSION['usuario_rol'] ?? '') ?>
        </span>
    </div>

    <!-- Filtros -->
    <form method="GET" class="card p-3 shadow-sm mb-4">
        <div class="row">
            <div class="col-md-3 mb-3">
                <label class="form-label">Cédula</label>
                <input type="text" name="cedula" value="<?= htmlspecialchars($cedula) ?>" class="form-control">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Posición</label>
                <input type="text" name="posicion" value="<?= htmlspecialchars($posicion) ?>" class="form-control" <?= $has_posicion? '' : 'placeholder="Columna no disponible" disabled' ?>>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Placa</label>
                <input type="text" name="placa" value="<?= htmlspecialchars($placa) ?>" class="form-control" <?= $has_placa? '' : 'placeholder="Columna no disponible" disabled' ?>>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Nombre</label>
                <input type="text" name="nombre" value="<?= htmlspecialchars($nombre) ?>" class="form-control" placeholder="Nombre y/o Apellido">
            </div>
        </div>

        <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-search"></i> Buscar
        </button>
        <?php if ($cedula === '' && $posicion === '' && $placa === '' && $nombre === ''): ?>
            <small class="text-muted ms-2">Mostrando máximo <?= (int)$limit ?> registros</small>
        <?php endif; ?>
    </form>

    <!-- Tabla de Resultados -->
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <?php if (count($resultados) === 0): ?>
                <p class="m-3 text-muted">No se encontraron registros.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Nombre</th>
                                <th>Cédula</th>
                                <th>Posición</th>
                                <th>Placa</th>
                                <th>Grado</th>
                                <th>Unidad</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($resultados as $fila): ?>
                                <tr>
                                    <td><?= htmlspecialchars($fila['nombre'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($fila['cedula'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($fila['posicion'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($fila['placa'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($fila['grado'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($fila['unidad'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Volver a Recursos Humanos -->
    <a href="../index.php" class="btn btn-secondary mt-3">
        <i class="fa-solid fa-arrow-left"></i> Volver
    </a>
</div>

<?php include __DIR__ . '/../../footer.php'; ?>
