<?php
//
// Archivo: editar.php
// Edición de un empleado existente (sin modificar fechas de ascenso/rotación/vacación/traslado)
//

require_once __DIR__ . '/../includes/util.php';
@require_once __DIR__ . '/../../../includes/config.php';

// Verificar permisos
if (!matrix_has_cap(['admin','rrhh'])) {
    matrix_abort_403();
}

// Obtener conexión PDO
$pdo = null;
if (function_exists('matrix_db')) {
    $pdo = matrix_db();
} elseif (function_exists('matrix_pdo')) {
    $pdo = matrix_pdo();
}
if (!$pdo) {
    matrix_abort('BD no disponible');
}

// Cargar catálogos
include __DIR__ . '/_form_catalogos.php';
$cat = matrix_load_catalogos($pdo);

// Fallback de rangos si es necesario
if (empty($cat['rangos'])) {
    try {
        $st = $pdo->query("SELECT id, nombre FROM cat_rangos ORDER BY id");
        $cat['rangos'] = [];
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $cat['rangos'][(int)$row['id']] = $row['nombre'];
        }
    } catch (Throwable $e) {
        $cat['rangos'] = [];
    }
}

// Función auxiliar para verificar la existencia de columnas en la tabla
function col_exists(PDO $pdo, string $table, string $col): bool {
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
        $st->execute([$col]);
        return (bool)$st->fetch();
    } catch (Throwable $e) {
        return false;
    }
}

// Obtener el ID del empleado a editar
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    matrix_abort('ID inválido');
}

$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Recoger datos del formulario
    $cedula   = trim($_POST['cedula'] ?? '');
    $posicion = trim($_POST['posicion'] ?? '');
    $nombre   = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $funcion  = trim($_POST['funcion'] ?? '');
    $sexo     = trim($_POST['sexo'] ?? '');
    $fecha_nacimiento = $_POST['fecha_nacimiento'] ?? null;
    $estado_civil     = trim($_POST['estado_civil'] ?? '');
    $seguro_social    = trim($_POST['seguro_social'] ?? '');
    $tipo_sangre_id   = $_POST['tipo_sangre_id'] ?? '';
    $tipo_sangre_txt  = trim($_POST['tipo_sangre'] ?? '');
    $rango_id         = $_POST['rango_id'] ?? '';
    $rango_txt        = trim($_POST['rango'] ?? '');
    $fecha_ingreso    = $_POST['fecha_ingreso'] ?? null;
    // Fechas de ascenso/rotación/vacación/traslado no se recogen (historial se maneja aparte)
    $placa            = trim($_POST['placa'] ?? '');
    $unidad_id        = (int)($_POST['unidad_id'] ?? 0);
    $zona_id          = (int)($_POST['zona_id'] ?? 0);
    $unidad_txt       = trim($_POST['unidad_txt'] ?? '');
    $clave_contraloria= trim($_POST['clave_contraloria'] ?? '');
    $direccion        = trim($_POST['direccion'] ?? '');
    $telefono         = trim($_POST['telefono'] ?? '');

    // Validaciones básicas
    if ($cedula === '')             $err = 'Cédula requerida';
    if (!$err && $posicion === '')  $err = 'Posición requerida';
    if (!$err && $nombre === '')    $err = 'Nombre requerido';
    if (!$err && $apellido === '')  $err = 'Apellido requerido';
    if (!$err && $sexo !== '' && !in_array($sexo, ['M','F'])) $err = 'Sexo inválido';

    // Normalizar nombre, apellido y función
    if (!$err) {
        $nombre   = $nombre   ? mb_convert_case($nombre,   MB_CASE_TITLE, 'UTF-8') : '';
        $apellido = $apellido ? mb_convert_case($apellido, MB_CASE_TITLE, 'UTF-8') : '';
        $funcion  = $funcion  ? mb_convert_case($funcion,  MB_CASE_TITLE, 'UTF-8') : '';
    }

    // Verificar unidad
    if (!$err && $unidad_id > 0) {
        try {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM cat_unidades WHERE id = ?");
            $chk->execute([$unidad_id]);
            if ((int)$chk->fetchColumn() === 0) {
                $unidad_id = 0;
                $err = 'Unidad inválida';
            }
        } catch (Throwable $e) {
            $err = 'Unidad inválida';
        }
    }
    // Verificar zona
    if (!$err && $zona_id > 0) {
        try {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM cat_zonas WHERE id = ?");
            $chk->execute([$zona_id]);
            if ((int)$chk->fetchColumn() === 0) {
                $zona_id = 0;
                $err = 'Zona inválida';
            }
        } catch (Throwable $e) {
            $err = 'Zona inválida';
        }
    }

    if (!$err) {
        try {
            // Determinar valores derivados
            // Tipo de sangre: tomar valor de catálogo si hay id, de lo contrario texto
            $tipo_sangre_val = (!empty($cat['tsangre']) && $tipo_sangre_id !== '')
                ? $cat['tsangre'][(int)$tipo_sangre_id]
                : ($tipo_sangre_txt ?: null);

            // Rango id
            $rango_id_val = ($rango_id !== '') ? (int)$rango_id : null;

            // Construir SQL dinámico para actualización
            $set = 'cedula=?, posicion=?, nombre=?, apellido=?, funcion=?, sexo=?, fecha_nacimiento=?, estado_civil=?, seguro_social=?, tipo_sangre=?, rango_id=?, fecha_ingreso=?';
            $params = [
                $cedula,
                (int)$posicion,
                $nombre,
                $apellido,
                $funcion ?: null,
                $sexo !== '' ? $sexo : null,
                $fecha_nacimiento ?: null,
                $estado_civil ?: null,
                $seguro_social ?: null,
                $tipo_sangre_val,
                $rango_id_val,
                $fecha_ingreso ?: null,
            ];

            // Campos opcionales
            if (col_exists($pdo, 'empleados', 'placa')) {
                $set     .= ', placa=?';
                $params[] = $placa ?: null;
            }
            if (col_exists($pdo, 'empleados', 'clave_contraloria')) {
                $set     .= ', clave_contraloria=?';
                $params[] = $clave_contraloria ?: null;
            }
            if (col_exists($pdo, 'empleados', 'direccion')) {
                $set     .= ', direccion=?';
                $params[] = $direccion ?: null;
            }
            if (col_exists($pdo, 'empleados', 'telefono')) {
                $set     .= ', telefono=?';
                $params[] = $telefono ?: null;
            }

            // Si existe la columna 'ubicacion', actualizarla con el texto de la zona
            // Esto es útil cuando se selecciona una zona del catálogo de zonas y no existe en cat_unidades
            if (col_exists($pdo, 'empleados', 'ubicacion')) {
                $set     .= ', ubicacion=?';
                $params[] = $unidad_txt ?: null;
            }

            // Unidad / ubicación flexible según la estructura de la tabla
            $has_unidad_id  = col_exists($pdo, 'empleados', 'unidad_id');
            $has_id_unidad  = col_exists($pdo, 'empleados', 'id_unidad');
            $has_unidad_txt = col_exists($pdo, 'empleados', 'unidad');
            $has_ubic_txt   = col_exists($pdo, 'empleados', 'ubicacion_txt');
            $has_zona_id    = col_exists($pdo, 'empleados', 'zona_id');

            if ($has_unidad_id) {
                $set     .= ', unidad_id=?';
                $params[] = ($unidad_id > 0 ? $unidad_id : null);
            } elseif ($has_id_unidad) {
                $set     .= ', id_unidad=?';
                $params[] = ($unidad_id > 0 ? $unidad_id : null);
            } elseif ($has_unidad_txt) {
                $set     .= ', unidad=?';
                $params[] = $unidad_txt ?: null;
            } elseif ($has_ubic_txt) {
                $set     .= ', ubicacion_txt=?';
                $params[] = $unidad_txt ?: null;
            }
            if ($has_zona_id) {
                $set     .= ', zona_id=?';
                $params[] = ($zona_id > 0 ? $zona_id : null);
            }

            // Construir consulta UPDATE
            $sql = 'UPDATE empleados SET ' . $set . ' WHERE id_empleado=? LIMIT 1';
            $params[] = $id;

            $up = $pdo->prepare($sql);
            $up->execute($params);

            header('Location: index.php');
            exit;

        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}

// Cargar los datos actuales del empleado desde la vista
$stEmp = $pdo->prepare("SELECT * FROM vw_empleados_completo WHERE id_empleado=?");
$stEmp->execute([$id]);
$e = $stEmp->fetch(PDO::FETCH_ASSOC);
if (!$e) {
    matrix_abort('Empleado no encontrado');
}

// Asegurar que existan funcion, teléfono, dirección y clave_contraloria
if (!isset($e['funcion']) || !isset($e['telefono']) || !isset($e['direccion']) || !isset($e['clave_contraloria'])) {
    $stExtra = $pdo->prepare("SELECT funcion, telefono, direccion, clave_contraloria FROM empleados WHERE id_empleado=?");
    $stExtra->execute([$id]);
    $extra = $stExtra->fetch(PDO::FETCH_ASSOC) ?: [];
    if (!isset($e['funcion']))          $e['funcion']          = $extra['funcion'] ?? '';
    if (!isset($e['telefono']))         $e['telefono']         = $extra['telefono'] ?? '';
    if (!isset($e['direccion']))        $e['direccion']        = $extra['direccion'] ?? '';
    if (!isset($e['clave_contraloria'])) $e['clave_contraloria'] = $extra['clave_contraloria'] ?? '';
}

// Mostrar el encabezado de la página
matrix_header('MATRIX 2.0 · Editar Empleado');
?>
<div class="container py-3">
  <h4 class="mb-3">Editar Empleado</h4>
  <?php
  // Función para calcular años, meses y días entre dos fechas
  function diff_amd(DateTime $ini, DateTime $fin): array {
    $d = $ini->diff($fin);
    return ['A' => $d->y, 'M' => $d->m, 'D' => $d->d];
  }

  $hoy = new DateTime('today');
  $fi  = !empty($e['fecha_ingreso']) ? new DateTime($e['fecha_ingreso']) : null;
  $fr  = !empty($e['fecha_ultima_rotacion'] ?? '') ? new DateTime($e['fecha_ultima_rotacion']) : null;
  $ft  = !empty($e['fecha_ultimo_traslado'] ?? '') ? new DateTime($e['fecha_ultimo_traslado']) : null;

  $base    = $ft ?? $fr ?? $fi;
  $t_total = $fi   ? diff_amd($fi, $hoy)   : null;
  $t_cont  = $base ? diff_amd($base, $hoy) : null;
  $fj      = $fi ? (clone $fi)->modify('+30 years')->format('Y-m-d') : '';
  ?>
  <div class="card mb-3">
    <div class="card-body">
      <div class="row g-2">
        <div class="col-md-4"><strong>Fecha de Jubilación:</strong> <?= htmlspecialchars($fj) ?></div>
        <div class="col-md-4"><strong>Tiempo Servicio Total:</strong> <?= $t_total ? sprintf('%02dA%02dM%02dD', $t_total['A'], $t_total['M'], $t_total['D']) : '' ?></div>
        <div class="col-md-4"><strong>Tiempo Continuo:</strong> <?= $t_cont ? sprintf('%02dA%02dM%02dD', $t_cont['A'], $t_cont['M'], $t_cont['D']) : '' ?></div>
      </div>
    </div>
  </div>

  <?php if ($err): ?>
    <div class="alert alert-danger">Error: <?= htmlspecialchars($err) ?></div>
  <?php endif; ?>

  <form method="post" class="row g-3">
    <div class="col-md-3">
      <label class="form-label">Cédula *</label>
      <input class="form-control" name="cedula" value="<?= htmlspecialchars($e['cedula'] ?? '') ?>" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Posición *</label>
      <input class="form-control" name="posicion" type="number" value="<?= htmlspecialchars($e['posicion'] ?? '') ?>" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Nombre *</label>
      <input class="form-control" name="nombre" value="<?= htmlspecialchars($e['nombre'] ?? '') ?>" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Apellido *</label>
      <input class="form-control" name="apellido" value="<?= htmlspecialchars($e['apellido'] ?? '') ?>" required>
    </div>

    <div class="col-md-4">
      <label class="form-label">Función / Cargo</label>
      <input class="form-control" name="funcion" value="<?= htmlspecialchars($e['funcion'] ?? '') ?>" placeholder="Ej. Agente, Auxiliar, etc.">
    </div>

    <div class="col-md-2">
      <label class="form-label">Sexo</label>
      <select class="form-select" name="sexo">
        <option value="">--</option>
        <option value="M" <?= ($e['sexo'] ?? '') === 'M' ? 'selected' : '' ?>>M</option>
        <option value="F" <?= ($e['sexo'] ?? '') === 'F' ? 'selected' : '' ?>>F</option>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">Fecha Nacimiento</label>
      <input class="form-control" type="date" name="fecha_nacimiento" value="<?= htmlspecialchars($e['fecha_nacimiento'] ?? '') ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Estado Civil</label>
      <input class="form-control" name="estado_civil" value="<?= htmlspecialchars($e['estado_civil'] ?? '') ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label">Seguro Social</label>
      <input class="form-control" name="seguro_social" value="<?= htmlspecialchars($e['seguro_social'] ?? '') ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label">Tipo de Sangre</label>
      <?php if (!empty($cat['tsangre'])): ?>
        <select class="form-select" name="tipo_sangre_id">
          <option value="">--</option>
          <?php foreach ($cat['tsangre'] as $k => $v): ?>
            <option value="<?= (int)$k ?>" <?= ($e['tipo_sangre'] ?? '') === $v ? 'selected' : '' ?>><?= htmlspecialchars($v) ?></option>
          <?php endforeach; ?>
        </select>
      <?php else: ?>
        <input class="form-control" name="tipo_sangre" value="<?= htmlspecialchars($e['tipo_sangre'] ?? '') ?>">
      <?php endif; ?>
    </div>

    <div class="col-md-4">
      <label class="form-label">Rango</label>
      <?php if (!empty($cat['rangos'])): ?>
        <select class="form-select" name="rango_id">
          <option value="">--</option>
          <?php foreach ($cat['rangos'] as $k => $v): ?>
            <option value="<?= (int)$k ?>" <?= ($e['rango'] ?? '') === $v ? 'selected' : '' ?>><?= htmlspecialchars($v) ?></option>
          <?php endforeach; ?>
        </select>
      <?php else: ?>
        <input class="form-control" name="rango" value="<?= htmlspecialchars($e['rango'] ?? '') ?>">
      <?php endif; ?>
    </div>

    <div class="col-md-4">
      <label class="form-label">Unidad</label>
      <select class="form-select" name="unidad_id">
        <option value="">--</option>
        <?php foreach ($cat['unidades'] as $k => $v): ?>
          <option value="<?= (int)$k ?>" <?= (int)($e['unidad_id'] ?? 0) === (int)$k ? 'selected' : '' ?>><?= htmlspecialchars($v) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Zona</label>
      <select class="form-select" name="zona_id">
        <option value="">--</option>
        <?php foreach ($cat['zonas'] as $k => $v): ?>
          <option value="<?= (int)$k ?>" <?= (int)($e['zona_id'] ?? 0) === (int)$k ? 'selected' : '' ?>><?= htmlspecialchars($v) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Ubicación (texto)</label>
      <input class="form-control" name="unidad_txt"
             value="<?= htmlspecialchars($e['unidad'] ?? ($e['ubicacion_txt'] ?? $e['ubicacion'] ?? '')) ?>"
             placeholder="Si no aplica catálogo">
    </div>

    <div class="col-md-3">
      <label class="form-label">Fecha Ingreso</label>
      <input class="form-control" type="date" name="fecha_ingreso" value="<?= htmlspecialchars($e['fecha_ingreso'] ?? '') ?>">
    </div>

    <!-- No mostramos fechas de ascenso, rotación, vacación ni traslado -->

    <div class="col-md-3">
      <label class="form-label">Placa</label>
      <input class="form-control" name="placa" value="<?= htmlspecialchars($e['placa'] ?? '') ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Clave Contraloría</label>
      <input class="form-control" name="clave_contraloria" value="<?= htmlspecialchars($e['clave_contraloria'] ?? '') ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label">Dirección</label>
      <input class="form-control" name="direccion" value="<?= htmlspecialchars($e['direccion'] ?? '') ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Teléfono</label>
      <input class="form-control" name="telefono" value="<?= htmlspecialchars($e['telefono'] ?? '') ?>">
    </div>

    <div class="col-12">
      <button class="btn btn-primary" type="submit">Guardar</button>
      <a class="btn btn-secondary" href="index.php">Volver</a>
    </div>
  </form>
</div>
<?php matrix_footer(); ?>
