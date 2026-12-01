<?php
//
// Archivo: nuevo.php
// Formulario para el registro de un nuevo empleado (Nombramiento)
//

require_once __DIR__ . '/../includes/util.php';
@require_once __DIR__ . '/../../../includes/config.php';

// Verificación de permisos: sólo administradores o personal de RRHH pueden acceder
if (!matrix_has_cap(['admin','rrhh'])) {
    matrix_abort_403();
}

// Obtener la conexión PDO utilizando las funciones utilitarias disponibles
$pdo = null;
if (function_exists('matrix_db')) {
    $pdo = matrix_db();
} elseif (function_exists('matrix_pdo')) {
    $pdo = matrix_pdo();
}
if (!$pdo) {
    matrix_abort('BD no disponible');
}

// Cargar catálogos base (unidades, rangos, tipos de sangre, etc.)
include __DIR__ . '/_form_catalogos.php';
$cat = matrix_load_catalogos($pdo);

// Fallback para rangos: si no se cargaron mediante el helper, leerlos directamente de cat_rangos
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

// Helper para validar columnas en empleados
function col_exists(PDO $pdo, string $table, string $col): bool {
    static $cache = [];
    $key = $table . ':' . $col;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
        $st->execute([$col]);
        $cache[$key] = (bool)$st->fetch();
    } catch (Throwable $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

// Obtener el ID de la acción "Nombramiento" (código 01) en cat_acciones
$accion_nom_id = null;
try {
    $stAcc = $pdo->query("SELECT id FROM cat_acciones WHERE codigo = '01' OR nombre LIKE 'Nombramiento%' ORDER BY codigo LIMIT 1");
    $accion_nom_id = (int)$stAcc->fetchColumn() ?: null;
} catch (Throwable $e) {
    $accion_nom_id = null;
}

$err = null;

// Procesar envío del formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Recoger y sanitizar los datos del formulario
    $cedula     = trim($_POST['cedula'] ?? '');
    $posicion   = trim($_POST['posicion'] ?? '');
    $nombre     = trim($_POST['nombre'] ?? '');
    $apellido   = trim($_POST['apellido'] ?? '');
    $funcion    = trim($_POST['funcion'] ?? '');
    $sexo       = trim($_POST['sexo'] ?? '');
    $fecha_nacimiento = $_POST['fecha_nacimiento'] ?? null;
    $estado_civil     = trim($_POST['estado_civil'] ?? '');
    $seguro_social    = trim($_POST['seguro_social'] ?? '');
    $tipo_sangre_id   = $_POST['tipo_sangre_id'] ?? '';
    $rango_id         = $_POST['rango_id'] ?? '';
    $unidad_id        = (int)($_POST['unidad_id'] ?? 0);
    $zona_id          = (int)($_POST['zona_id'] ?? 0);
    $fecha_ingreso    = $_POST['fecha_ingreso'] ?? null;
    $placa            = trim($_POST['placa'] ?? '');
    $clave_contraloria= trim($_POST['clave_contraloria'] ?? '');
    $direccion        = trim($_POST['direccion'] ?? '');
    $telefono         = trim($_POST['telefono'] ?? '');
    // Documentos (resuelto/decreto/acta)
    $tipo_doc      = trim($_POST['tipo_doc'] ?? '');
    $num_doc       = trim($_POST['num_doc'] ?? '');
    $fecha_doc     = $_POST['fecha_doc'] ?? null;

    // Validaciones básicas
    if ($cedula === '') {
        $err = 'Cédula requerida';
    }
    if (!$err && $posicion === '') {
        $err = 'Posición requerida';
    }
    if (!$err && $nombre === '') {
        $err = 'Nombre requerido';
    }
    if (!$err && $apellido === '') {
        $err = 'Apellido requerido';
    }
    if (!$err && $sexo !== '' && !in_array($sexo, ['M','F'], true)) {
        $err = 'Sexo inválido';
    }
    if (!$err && $tipo_doc === '') {
        $err = 'Tipo de documento requerido';
    }
    if (!$err && $num_doc === '') {
        $err = 'Número de documento requerido';
    }
    if (!$err && !$fecha_doc) {
        $err = 'Fecha de documento requerida';
    }
    if (!$err && $unidad_id <= 0 && $zona_id <= 0) {
        $err = 'Debe seleccionar unidad o zona';
    }

    // Normalizar nombre, apellido y función a Title Case (primera letra en mayúscula)
    if (!$err) {
        $nombre   = $nombre   ? mb_convert_case($nombre,   MB_CASE_TITLE, 'UTF-8') : '';
        $apellido = $apellido ? mb_convert_case($apellido, MB_CASE_TITLE, 'UTF-8') : '';
        $funcion  = $funcion  ? mb_convert_case($funcion,  MB_CASE_TITLE, 'UTF-8') : '';
    }

    // Validar existencia de unidad y zona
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

    // Si no hay errores, proceder con la inserción
    if (!$err) {
        try {
            // Evitar duplicados por cédula
            $stDup = $pdo->prepare("SELECT id_empleado FROM empleados WHERE cedula = ? LIMIT 1");
            $stDup->execute([$cedula]);
            if ($stDup->fetchColumn()) {
                $err = 'La cédula ya existe';
                throw new RuntimeException($err);
            }

            $pdo->beginTransaction();

            // Insertar registro en la tabla empleados
            $cols = [];
            $params_emp = [];
            $add = function(string $col, $val) use (&$cols, &$params_emp, $pdo) {
                if (col_exists($pdo, 'empleados', $col)) {
                    $cols[] = $col;
                    $params_emp[] = $val;
                }
            };
            $add('cedula', $cedula);
            $add('posicion', (int)$posicion);
            $add('nombre', $nombre);
            $add('apellido', $apellido);
            $add('funcion', $funcion ?: null);
            $add('sexo', $sexo !== '' ? $sexo : null);
            $add('fecha_nacimiento', $fecha_nacimiento ?: null);
            $add('estado_civil', $estado_civil ?: null);
            $add('seguro_social', $seguro_social ?: null);
            $add('zona_id', $zona_id > 0 ? $zona_id : null);
            $add('unidad_id', $unidad_id > 0 ? $unidad_id : null);
            $add('rango_id', $rango_id !== '' ? (int)$rango_id : null);
            $add('tipo_sangre_id', $tipo_sangre_id !== '' ? (int)$tipo_sangre_id : null);
            $add('fecha_ingreso', $fecha_ingreso ?: null);
            $add('placa', $placa ?: null);
            $add('clave_contraloria', $clave_contraloria ?: null);
            $add('direccion', $direccion ?: null);
            $add('telefono', $telefono ?: null);

            $sql_emp = "INSERT INTO empleados (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
            $stEmp = $pdo->prepare($sql_emp);
            $stEmp->execute($params_emp);

            // Obtener el ID del empleado recién creado
            $empleado_id = (int)$pdo->lastInsertId();

            // Insertar la acción de nombramiento en acciones_personal
            if ($accion_nom_id) {
                $fecha_accion = $fecha_ingreso ?: date('Y-m-d');
                $sql_acc = "INSERT INTO acciones_personal (
                        empleado_id,
                        tipo_accion_id,
                        unidad_id,
                        lugar_id,
                        fecha,
                        descripcion,
                        tipo_doc,
                        num_doc,
                        fecha_doc
                    ) VALUES (?,?,?,?,?,?,?,?,?)";
                $params_acc = [
                    $empleado_id,
                    $accion_nom_id,
                    $unidad_id > 0 ? $unidad_id : null,
                    null, // lugar_id
                    $fecha_accion,
                    'Nombramiento inicial',
                    $tipo_doc,
                    $num_doc,
                    $fecha_doc,
                ];
                $stAcc = $pdo->prepare($sql_acc);
                $stAcc->execute($params_acc);
            } else {
                throw new RuntimeException('Acción de nombramiento no encontrada');
            }

            // Actualizar estado vigente del empleado
            $set = [];
            $upd = [];
            if (col_exists($pdo, 'empleados', 'rango_id')) {
                $set[] = 'rango_id=?';
                $upd[] = ($rango_id !== '' ? (int)$rango_id : null);
            }
            if (col_exists($pdo, 'empleados', 'unidad_id')) {
                $set[] = 'unidad_id=?';
                $upd[] = ($unidad_id > 0 ? $unidad_id : null);
            }
            if (col_exists($pdo, 'empleados', 'zona_id')) {
                $set[] = 'zona_id=?';
                $upd[] = ($zona_id > 0 ? $zona_id : null);
            }
            if (col_exists($pdo, 'empleados', 'fecha_ingreso')) {
                $set[] = 'fecha_ingreso=?';
                $upd[] = ($fecha_ingreso ?: null);
            }
            if ($set) {
                $upd[] = $empleado_id;
                $sql_upd = 'UPDATE empleados SET ' . implode(',', $set) . ' WHERE id_empleado=? LIMIT 1';
                $stUpd = $pdo->prepare($sql_upd);
                $stUpd->execute($upd);
            }

            // Confirmar la transacción
            $pdo->commit();
            header('Location: index.php');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $err = $err ?: $e->getMessage();
        }
    }
}

// Mostrar encabezado de la página
matrix_header('MATRIX 2.0 · Nuevo Empleado');
?>
<div class="container py-3">
  <h4 class="mb-3">Nuevo Empleado (Nombramiento)</h4>

  <?php if ($err): ?>
    <div class="alert alert-danger">
      Error: <?= htmlspecialchars($err) ?>
    </div>
  <?php endif; ?>

  <form method="post" class="row g-3">

    <div class="col-md-3">
      <label class="form-label">Cédula *</label>
      <input class="form-control" name="cedula"
             value="<?= htmlspecialchars($_POST['cedula'] ?? '') ?>" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Posición *</label>
      <input class="form-control" name="posicion" type="number"
             value="<?= htmlspecialchars($_POST['posicion'] ?? '') ?>" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Nombre *</label>
      <input class="form-control" name="nombre"
             value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Apellido *</label>
      <input class="form-control" name="apellido"
             value="<?= htmlspecialchars($_POST['apellido'] ?? '') ?>" required>
    </div>

    <div class="col-md-4">
      <label class="form-label">Función / Cargo</label>
      <input class="form-control" name="funcion" placeholder="Ej. Agente, Auxiliar, etc."
             value="<?= htmlspecialchars($_POST['funcion'] ?? '') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label">Sexo</label>
      <select class="form-select" name="sexo">
        <option value="">--</option>
        <option value="M" <?= (($_POST['sexo'] ?? '') === 'M') ? 'selected' : '' ?>>M</option>
        <option value="F" <?= (($_POST['sexo'] ?? '') === 'F') ? 'selected' : '' ?>>F</option>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">Fecha Nacimiento</label>
      <input class="form-control" type="date" name="fecha_nacimiento"
             value="<?= htmlspecialchars($_POST['fecha_nacimiento'] ?? '') ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Estado Civil</label>
      <input class="form-control" name="estado_civil"
             value="<?= htmlspecialchars($_POST['estado_civil'] ?? '') ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label">Seguro Social</label>
      <input class="form-control" name="seguro_social"
             value="<?= htmlspecialchars($_POST['seguro_social'] ?? '') ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label">Tipo de Sangre</label>
      <?php if (!empty($cat['tsangre'])): ?>
        <select class="form-select" name="tipo_sangre_id">
          <option value="">--</option>
          <?php foreach ($cat['tsangre'] as $k => $v): ?>
            <option value="<?= (int)$k ?>"
              <?= (($_POST['tipo_sangre_id'] ?? '') == $k) ? 'selected' : '' ?>>
              <?= htmlspecialchars($v) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php else: ?>
        <input class="form-control" name="tipo_sangre"
               value="<?= htmlspecialchars($_POST['tipo_sangre'] ?? '') ?>">
      <?php endif; ?>
    </div>

    <div class="col-md-4">
      <label class="form-label">Rango</label>
      <?php if (!empty($cat['rangos'])): ?>
        <select class="form-select" name="rango_id">
          <option value="">--</option>
          <?php foreach ($cat['rangos'] as $k => $v): ?>
            <option value="<?= (int)$k ?>"
              <?= (($_POST['rango_id'] ?? '') == $k) ? 'selected' : '' ?>>
              <?= htmlspecialchars($v) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php else: ?>
        <input class="form-control" name="rango"
               value="<?= htmlspecialchars($_POST['rango'] ?? '') ?>">
      <?php endif; ?>
    </div>

    <div class="col-md-4">
      <label class="form-label">Unidad</label>
      <select class="form-select" name="unidad_id">
        <option value="">--</option>
        <?php foreach ($cat['unidades'] as $k => $v): ?>
          <option value="<?= (int)$k ?>"
            <?= ((int)($_POST['unidad_id'] ?? 0) === (int)$k) ? 'selected' : '' ?>>
            <?= htmlspecialchars($v) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Zona</label>
      <select class="form-select" name="zona_id">
        <option value="">--</option>
        <?php foreach ($cat['zonas'] as $k => $v): ?>
          <option value="<?= (int)$k ?>"
            <?= ((int)($_POST['zona_id'] ?? 0) === (int)$k) ? 'selected' : '' ?>>
            <?= htmlspecialchars($v) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">Fecha Ingreso</label>
      <input class="form-control" type="date" name="fecha_ingreso"
             value="<?= htmlspecialchars($_POST['fecha_ingreso'] ?? '') ?>">
    </div>

    <!-- Fechas de ascenso, rotación, vacación y traslado se omiten del formulario -->

    <div class="col-md-3">
      <label class="form-label">Placa</label>
      <input class="form-control" name="placa"
             value="<?= htmlspecialchars($_POST['placa'] ?? '') ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Clave Contraloría</label>
      <input class="form-control" name="clave_contraloria"
             value="<?= htmlspecialchars($_POST['clave_contraloria'] ?? '') ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label">Dirección</label>
      <input class="form-control" name="direccion"
             value="<?= htmlspecialchars($_POST['direccion'] ?? '') ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Teléfono</label>
      <input class="form-control" name="telefono"
             value="<?= htmlspecialchars($_POST['telefono'] ?? '') ?>">
    </div>

    <!-- Datos del documento para la Acción 01 -->
    <div class="col-md-4">
      <label class="form-label">Tipo Documento *</label>
      <select class="form-select" name="tipo_doc" required>
        <option value="">-- Seleccione --</option>
        <option value="RESUELTO" <?= (($_POST['tipo_doc'] ?? '') === 'RESUELTO') ? 'selected' : '' ?>>RESUELTO</option>
        <option value="DECRETO"  <?= (($_POST['tipo_doc'] ?? '') === 'DECRETO')  ? 'selected' : '' ?>>DECRETO</option>
        <option value="OTRO"     <?= (($_POST['tipo_doc'] ?? '') === 'OTRO')     ? 'selected' : '' ?>>OTRO</option>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Número de Documento *</label>
      <input class="form-control" name="num_doc" required
             value="<?= htmlspecialchars($_POST['num_doc'] ?? '') ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha de Documento *</label>
      <input class="form-control" type="date" name="fecha_doc" required
             value="<?= htmlspecialchars($_POST['fecha_doc'] ?? '') ?>">
    </div>

    <div class="col-12">
      <button class="btn btn-primary" type="submit">Guardar</button>
      <a class="btn btn-secondary" href="index.php">Volver</a>
    </div>
  </form>
</div>
<?php matrix_footer(); ?>
