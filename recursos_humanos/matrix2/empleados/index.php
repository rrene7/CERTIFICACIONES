<?php
require_once __DIR__ . '/../includes/util.php';
@require_once __DIR__ . '/../../../includes/config.php';

if (!matrix_has_cap(['admin','rrhh'])) matrix_abort_403();
$pdo = function_exists('matrix_db') ? matrix_db() : (function_exists('matrix_pdo') ? matrix_pdo() : null);
if (!$pdo) matrix_abort('BD no disponible');

/* -----------------------------------------------------------
   FUNCIONES AUXILIARES
----------------------------------------------------------- */
function col_exists(PDO $pdo, string $table, string $col): bool {
  try {
      $st = $pdo->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
      $st->execute([$col]);
      return (bool)$st->fetch();
  } catch(Throwable $e){
      return false;
  }
}

/* -----------------------------------------------------------
   DETECCIÓN DE COLUMNAS DE UNIDAD
----------------------------------------------------------- */
$has_unidad_id  = col_exists($pdo,'empleados','unidad_id');
$has_id_unidad  = col_exists($pdo,'empleados','id_unidad');
$has_unidad_txt = col_exists($pdo,'empleados','unidad');

$unidadExpr = "";
$joinUnidad = "";
$zonaExpr   = "";
$joinZona   = "";

if ($has_unidad_id) {
    $unidadExpr = 'z.nombre AS unidad';
    $joinUnidad = ' LEFT JOIN cat_unidades z ON z.id = e.unidad_id ';
}
elseif ($has_id_unidad) {
    $unidadExpr = 'z.nombre AS unidad';
    $joinUnidad = ' LEFT JOIN cat_unidades z ON z.id = e.id_unidad ';
}
elseif ($has_unidad_txt) {
    $unidadExpr = 'e.unidad AS unidad';
}
else {
    $unidadExpr = "'' AS unidad";
}

/* -----------------------------------------------------------
   DETECCION DE COLUMNAS DE ZONA
----------------------------------------------------------- */
$has_zona_id = col_exists($pdo,'empleados','zona_id');
if ($has_zona_id) {
    $zonaExpr = 'cz.nombre AS zona';
    $joinZona = ' LEFT JOIN cat_zonas cz ON cz.id = e.zona_id ';
} else {
    $zonaExpr = "'' AS zona";
}

/* -----------------------------------------------------------
   DETECCIÓN DE COLUMNAS OPCIONALES: POSICIÓN
----------------------------------------------------------- */
$has_posicion = col_exists($pdo,'empleados','posicion');
$posExpr      = $has_posicion ? "e.posicion" : "NULL";

/* -----------------------------------------------------------
   FILTROS
----------------------------------------------------------- */
$q = [
  'cedula'   => trim($_GET['cedula']   ?? ''),
  'posicion' => trim($_GET['posicion'] ?? ''),
  'nombre'   => trim($_GET['nombre']   ?? ''),
  'unidad'   => (int)($_GET['unidad_id'] ?? 0),
];

/* -----------------------------------------------------------
   CATÁLOGO DE UNIDADES
----------------------------------------------------------- */
$cat_unidades = [];
try {
    $st = $pdo->query("SELECT id, COALESCE(nombre,guid) FROM cat_unidades ORDER BY nombre IS NULL, nombre");
    while($r=$st->fetch(PDO::FETCH_NUM)){
        $cat_unidades[(int)$r[0]] = (string)$r[1];
    }
}catch(Throwable $e){}

/* -----------------------------------------------------------
   WHERE DINÁMICO
----------------------------------------------------------- */
$where  = ['1=1'];
$params = [];

if ($q['cedula'] !== '') {
    $where[]        = 'e.cedula LIKE :ced';
    $params[':ced'] = "%{$q['cedula']}%";
}

if ($q['posicion'] !== '' && $has_posicion) {
    $where[]        = 'e.posicion = :pos';
    $params[':pos'] = $q['posicion'];
}

if ($q['nombre'] !== '') {
    $where[]        = "CONCAT(COALESCE(e.nombre,''),' ',COALESCE(e.apellido,'')) LIKE :nom";
    $params[':nom'] = "%{$q['nombre']}%";
}

if ($q['unidad'] > 0 && ($has_unidad_id || $has_id_unidad)) {
    $campoUnidad    = $has_unidad_id ? 'e.unidad_id' : 'e.id_unidad';
    $where[]        = $campoUnidad . ' = :uid';
    $params[':uid'] = $q['unidad'];
}

/* -----------------------------------------------------------
   CONSULTA PRINCIPAL
----------------------------------------------------------- */
$sql = "
    SELECT 
        e.id_empleado,
        $posExpr AS posicion,
        e.cedula,
        e.nombre,
        e.apellido,
        e.sexo,
        COALESCE(cr.nombre,'') AS rango,
        $unidadExpr,
        $zonaExpr
    FROM empleados e
    LEFT JOIN cat_rangos cr ON cr.id = e.rango_id
    $joinUnidad
    $joinZona
    WHERE " . implode(' AND ', $where) . "
    ORDER BY e.apellido, e.nombre
    LIMIT 200
";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

/* -----------------------------------------------------------
   HEADER
----------------------------------------------------------- */
matrix_header('MATRIX 2.0 · Empleados (Registro)');
?>
<div class="container py-3">

  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Empleados (Registro)</h4>
    <a class="btn btn-success" href="nuevo.php">Nuevo</a>
  </div>

  <!-- FILTROS -->
  <form class="row g-2 mb-3" method="get">
    <div class="col-md-3">
      <label class="form-label">Cédula</label>
      <input class="form-control" name="cedula" value="<?=htmlspecialchars($q['cedula'])?>">
    </div>

    <div class="col-md-2">
      <label class="form-label">Posición</label>
      <input class="form-control" name="posicion" value="<?=htmlspecialchars($q['posicion'])?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Nombre</label>
      <input class="form-control" name="nombre"
             value="<?=htmlspecialchars($q['nombre'])?>" placeholder="Nombre y/o Apellido">
    </div>

    <div class="col-md-3">
      <label class="form-label">Zona/Unidad</label>
      <select class="form-select" name="unidad_id">
        <option value="0">Todas</option>
        <?php foreach($cat_unidades as $k=>$v): ?>
          <option value="<?= (int)$k ?>" <?= $q['unidad']===(int)$k?'selected':''; ?>>
            <?= htmlspecialchars($v) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-1 d-flex align-items-end">
      <button class="btn btn-primary w-100" type="submit">Filtrar</button>
    </div>
  </form>

  <!-- TABLA RESULTADOS -->
  <div class="table-responsive">
    <table class="table table-sm table-striped align-middle">
      <thead class="table-light">
        <tr>
          <th>Posición</th>
          <th>Cédula</th>
          <th>Nombre</th>
          <th>Sexo</th>
          <th>Rango</th>
          <th>Unidad</th>
          <th>Zona</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($rows)): ?>
          <tr><td colspan="7" class="text-center text-muted">Sin resultados</td></tr>

        <?php else: foreach($rows as $r): ?>
          <tr>
            <td><?= htmlspecialchars((string)($r['posicion'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string)($r['cedula']   ?? '')) ?></td>
            <td><?= htmlspecialchars(trim(($r['nombre'] ?? '').' '.($r['apellido'] ?? ''))) ?></td>
            <td><?= htmlspecialchars((string)($r['sexo']     ?? '')) ?></td>
            <td><?= htmlspecialchars((string)($r['rango']    ?? '')) ?></td>
            <td><?= htmlspecialchars((string)($r['unidad']   ?? '')) ?></td>
            <td><?= htmlspecialchars((string)($r['zona']     ?? '')) ?></td>
            <td class="text-end">
              <a class="btn btn-sm btn-outline-primary"
                 href="editar.php?id=<?= (int)$r['id_empleado'] ?>">
                 Editar
              </a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

</div>
<?php matrix_footer(); ?>
