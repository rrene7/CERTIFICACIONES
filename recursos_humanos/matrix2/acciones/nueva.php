<?php
require_once __DIR__ . '/../includes/util.php';
require_once __DIR__ . '/../../../includes/config.php';

if (!matrix_has_cap(['admin','rrhh'])) matrix_abort_403();

$pdo = matrix_db();
if (!$pdo) matrix_abort('BD no disponible');

// Cargar catálogos
$cat_acciones = matrix_fetch_pairs($pdo, "SELECT id, CONCAT(codigo, ' - ', nombre) FROM cat_acciones ORDER BY codigo");
$cat_unidades = matrix_fetch_pairs($pdo, "SELECT id, nombre FROM cat_unidades ORDER BY nombre");

// Obtener tipo de acción
$tipo_id = isset($_GET['tipo_accion_id']) ? (int)$_GET['tipo_accion_id'] : 0;
$tipo_nombre = $tipo_id ? $pdo->query("SELECT nombre FROM cat_acciones WHERE id=$tipo_id")->fetchColumn() : '';

// Acción al guardar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $empleado_id = (int)($_POST['empleado_id'] ?? 0);
    $tipo_accion_id = (int)($_POST['tipo_accion_id'] ?? 0);
    $unidad_id = (int)($_POST['unidad_id'] ?? 0);
    $fecha = $_POST['fecha'] ?? null;
    $descripcion = trim($_POST['descripcion'] ?? '');
    $tipo_doc = $_POST['tipo_doc'] ?? null;
    $num_doc = $_POST['num_doc'] ?? null;
    $fecha_doc = $_POST['fecha_doc'] ?? null;
    $hospital = $_POST['hospital'] ?? null;
    $codigo_doctor = $_POST['codigo_doctor'] ?? null;
    $codigo_incapacidad = $_POST['codigo_incapacidad'] ?? null;
    $dias = $_POST['dias'] ?? null;

    // Guardar archivo si se sube
    $archivo_doc = null;
    if (!empty($_FILES['archivo_doc']['name'])) {
        $nombre = basename($_FILES['archivo_doc']['name']);
        $destino = __DIR__ . '/../../../uploads/acciones/';
        if (!is_dir($destino)) mkdir($destino, 0777, true);
        $nombre_final = time() . '_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $nombre);
        $ruta = $destino . $nombre_final;
        if (move_uploaded_file($_FILES['archivo_doc']['tmp_name'], $ruta)) {
            $archivo_doc = $nombre_final;
        }
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO acciones_personal
                (empleado_id, tipo_accion_id, fecha, tipo_doc, num_doc, fecha_doc, unidad_id, descripcion,
                 hospital, codigo_doctor, codigo_incapacidad, dias, archivo_doc, usuario, created_at)
            VALUES
                (:empleado_id, :tipo_accion_id, :fecha, :tipo_doc, :num_doc, :fecha_doc, :unidad_id, :descripcion,
                 :hospital, :codigo_doctor, :codigo_incapacidad, :dias, :archivo_doc, :usuario, NOW())
        ");
        $stmt->execute([
            ':empleado_id' => $empleado_id,
            ':tipo_accion_id' => $tipo_accion_id,
            ':fecha' => $fecha,
            ':tipo_doc' => $tipo_doc,
            ':num_doc' => $num_doc,
            ':fecha_doc' => $fecha_doc,
            ':unidad_id' => $unidad_id,
            ':descripcion' => $descripcion,
            ':hospital' => $hospital,
            ':codigo_doctor' => $codigo_doctor,
            ':codigo_incapacidad' => $codigo_incapacidad,
            ':dias' => $dias,
            ':archivo_doc' => $archivo_doc,
            ':usuario' => $_SESSION['usuario_nombre'] ?? 'sistema'
        ]);

        header('Location: index.php');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

matrix_header('Nueva Acción de Personal');
?>
<div class="container py-4">
  <h4 class="mb-3"><i class="fa-solid fa-file-circle-plus text-primary"></i> Nueva Acción de Personal</h4>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="row g-3">
    <input type="hidden" name="tipo_accion_id" value="<?= (int)$tipo_id ?>">

    <div class="col-md-4">
      <label class="form-label">Empleado (ID)</label>
      <input type="number" name="empleado_id" class="form-control" required>
    </div>

    <div class="col-md-4">
      <label class="form-label">Tipo de Acción</label>
      <input type="text" class="form-control" value="<?= htmlspecialchars($tipo_nombre) ?>" readonly>
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha de Acción</label>
      <input type="date" name="fecha" class="form-control" required>
    </div>

    <div class="col-md-6">
      <label class="form-label">Unidad</label>
      <select name="unidad_id" class="form-select" required>
        <option value="">-- Seleccione --</option>
        <?php foreach ($cat_unidades as $k => $v): ?>
          <option value="<?= $k ?>"><?= htmlspecialchars($v) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-6">
      <label class="form-label">Tipo de Documento</label>
      <select name="tipo_doc" class="form-select">
        <option value="">-- Ninguno --</option>
        <option value="RESUELTO">Resuelto</option>
        <option value="DECRETO">Decreto</option>
        <option value="OTRO">Otro</option>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Número de Documento</label>
      <input type="text" name="num_doc" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha Documento</label>
      <input type="date" name="fecha_doc" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Cantidad de Días</label>
      <input type="number" name="dias" class="form-control">
    </div>

    <!-- Campos dinámicos para incapacidad -->
    <?php if (stripos($tipo_nombre, 'incapacidad') !== false): ?>
      <div class="col-md-6">
        <label class="form-label">Hospital o Centro Médico</label>
        <input type="text" name="hospital" class="form-control">
      </div>

      <div class="col-md-3">
        <label class="form-label">Código del Doctor</label>
        <input type="text" name="codigo_doctor" class="form-control">
      </div>

      <div class="col-md-3">
        <label class="form-label">Código de Incapacidad</label>
        <input type="text" name="codigo_incapacidad" class="form-control">
      </div>

      <div class="col-md-12">
        <label class="form-label">Documento Escaneado (PDF o imagen)</label>
        <input type="file" name="archivo_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
      </div>
    <?php endif; ?>

    <div class="col-md-12">
      <label class="form-label">Descripción / Observación</label>
      <textarea name="descripcion" class="form-control" rows="3"></textarea>
    </div>

    <div class="col-12 text-end">
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save me-1"></i> Guardar</button>
      <a href="index.php" class="btn btn-secondary">Cancelar</a>
    </div>
  </form>
</div>
<?php matrix_footer(); ?>
