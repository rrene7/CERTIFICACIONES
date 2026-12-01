<?php
require_once __DIR__ . '/../../../includes/config.php';
require_once dirname(__DIR__) . '/includes/util.php';

if (!matrix_has_cap(['admin','rrhh','direccion'])) { matrix_abort_403(); }

$pdo = matrix_db();
if (!$pdo) {
  include __DIR__ . '/../../../header.php';
  echo '<div class="container mt-4"><div class="alert alert-danger">BD no disponible</div></div>';
  include __DIR__ . '/../../../footer.php';
  exit;
}

$cedula = trim((string)($_GET['cedula'] ?? ''));
$nemp   = trim((string)($_GET['nemp'] ?? ''));
$eid    = (int)($_GET['empleado_id'] ?? 0);
$export = (int)($_GET['export'] ?? 0);
// Filtros adicionales
$fi     = trim((string)($_GET['fi'] ?? ''));
$ff     = trim((string)($_GET['ff'] ?? ''));
$cod    = trim((string)($_GET['codigo'] ?? ''));
$uid    = (int)($_GET['unidad_id'] ?? 0);
   = trim((string)(_GET['zona'] ?? ''));

$emp = null; $emp_id = 0; $error_msg = '';
try {
  if ($eid > 0) {
    $st = $pdo->prepare('SELECT * FROM empleados WHERE id_empleado=? LIMIT 1');
    $st->execute([$eid]);
  } elseif ($cedula !== '') {
    $st = $pdo->prepare('SELECT * FROM empleados WHERE cedula=? LIMIT 1');
    $st->execute([$cedula]);
  } elseif ($nemp !== '') {
    $st = $pdo->prepare('SELECT * FROM empleados WHERE nemp=? LIMIT 1');
    $st->execute([$nemp]);
  }
  if (isset($st)) { $emp = $st->fetch(PDO::FETCH_ASSOC); }
  if ($emp) { $emp_id = (int)$emp['id_empleado']; }
} catch (Throwable $e) { $error_msg = $e->getMessage(); }

$acciones = [];
// Catálogos para filtros
$cat_acciones = [];
try { $cat_acciones = matrix_fetch_pairs($pdo, 'SELECT codigo, CONCAT(codigo, " - ", nombre) FROM cat_acciones ORDER BY LPAD(codigo,3,\'0\')'); } catch (Throwable $e) {}
$cat_unidades = [];
try { $cat_unidades = matrix_fetch_pairs($pdo, 'SELECT id, COALESCE(nombre,guid) FROM cat_unidades ORDER BY nombre IS NULL, nombre'); } catch (Throwable $e) {}

if ($emp_id > 0) {
  $where = ['a.empleado_id = :eid'];
  $params = [':eid'=>$emp_id];
  if ($cod !== '' && isset($cat_acciones[$cod])) { $where[] = 'ca.codigo = :codigo'; $params[':codigo'] = $cod; }
  if ($uid > 0) { $where[] = 'a.unidad_id = :uid'; $params[':uid'] = $uid; }
  if ($fi !== '') { $where[] = 'a.fecha >= :fi'; $params[':fi'] = $fi.' 00:00:00'; }
  if ($ff !== '') { $where[] = 'a.fecha <= :ff'; $params[':ff'] = $ff.' 23:59:59'; }

  $sqlBase = "SELECT a.id_accion, a.fecha, ca.codigo, ca.nombre AS accion, cu.nombre AS unidad, cl.nombre AS lugar, a.descripcion, a.decreto_numero, a.decreto_fecha, a.acta_numero
              FROM acciones_personal a
              LEFT JOIN cat_acciones ca ON a.tipo_accion_id = ca.id
              LEFT JOIN cat_unidades cu ON a.unidad_id = cu.id
              LEFT JOIN cat_lugares  cl ON a.lugar_id  = cl.id
              WHERE ".implode(' AND ',$where)."
              ORDER BY a.fecha DESC, a.id_accion DESC";
  try {
    $st = $pdo->prepare($sqlBase);
    $st->execute($params);
    $acciones = $st->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    // Fallback sin columnas de documentos
    $sqlAlt = "SELECT a.id_accion, a.fecha, ca.codigo, ca.nombre AS accion, cu.nombre AS unidad, cl.nombre AS lugar, a.descripcion
               FROM acciones_personal a
               LEFT JOIN cat_acciones ca ON a.tipo_accion_id = ca.id
               LEFT JOIN cat_unidades cu ON a.unidad_id = cu.id
               LEFT JOIN cat_lugares  cl ON a.lugar_id  = cl.id
               WHERE ".implode(' AND ',$where)."
               ORDER BY a.fecha DESC, a.id_accion DESC";
    $st = $pdo->prepare($sqlAlt);
    $st->execute($params);
    $acciones = $st->fetchAll(PDO::FETCH_ASSOC);
  }
}

if ($export === 1 && $emp_id > 0) {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="hoja_mecanizada.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['ID','Fecha','Código','Acción','Unidad','Lugar','Descripción','Decreto No.','Decreto Fecha','Acta No.']);
  foreach ($acciones as $r) {
    fputcsv($out, [
      $r['id_accion'] ?? '',
      $r['fecha'] ?? '',
      $r['codigo'] ?? '',
      $r['accion'] ?? '',
      $r['unidad'] ?? '',
      $r['lugar'] ?? '',
      preg_replace("/\r|\n/"," ", (string)($r['descripcion'] ?? '')),
      $r['decreto_numero'] ?? '',
      $r['decreto_fecha'] ?? '',
      $r['acta_numero'] ?? ''
    ]);
  }
  fclose($out);
  exit;
}

include __DIR__ . '/../../../header.php';
?>
<div class="container py-4">
  <h3 class="mb-3">Hoja Mecanizada</h3>

  <?php if ($error_msg): ?>
    <div class="alert alert-danger">Error: <?=qstr($error_msg)?></div>
  <?php endif; ?>

  <form method="get" class="row g-2 mb-3">
    <div class="col-md-3">
      <label class="form-label">Cédula</label>
      <input class="form-control" name="cedula" value="<?=qstr($cedula)?>">
    </div>
    <div class="col-md-3">
      <label class="form-label">NEMP</label>
      <input class="form-control" name="nemp" value="<?=qstr($nemp)?>">
    </div>
    <div class="col-md-3">
      <label class="form-label">Acción</label>
      <select name="codigo" class="form-select">
        <option value="">Todas</option>
        <?php foreach($cat_acciones as $k=>$v): ?>
          <option value="<?=qstr($k)?>" <?=$cod===$k?'selected':'';?>><?=qstr($v)?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Unidad</label>
      <select name="unidad_id" class="form-select">
        <option value="0">Todas</option>
        <?php foreach($cat_unidades as $k=>$v): ?>
          <option value="<?=qstr($k)?>" <?=$uid==(int)$k?'selected':'';?>><?=qstr($v)?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Zona/Dependencia</label>
      <input class="form-control" type="text" name="zona" value="<?=qstr($zona)?>" placeholder="Ej.: DIRECCION GENERAL, DINSEC. 3ª ZONA">
    </div>
    <div class="col-md-2">
      <label class="form-label">Desde</label>
      <input class="form-control" type="date" name="fi" value="<?=qstr($fi)?>">
    </div>
    <div class="col-md-2">
      <label class="form-label">Hasta</label>
      <input class="form-control" type="date" name="ff" value="<?=qstr($ff)?>">
    </div>
    <div class="col-md-2 align-self-end">
      <button class="btn btn-primary w-100" type="submit">Buscar</button>
    </div>
    <?php if ($emp_id>0): ?>
    <div class="col-md-2 align-self-end">
      <a class="btn btn-outline-secondary w-100" href="?<?=http_build_query(array_merge($_GET,['empleado_id'=>$emp_id,'export'=>1]))?>">CSV</a>
    </div>
    <div class="col-md-2 align-self-end">
      <a class="btn btn-secondary w-100" href="javascript:window.print()">Imprimir</a>
    </div>
    <?php endif; ?>
  </form>

  <?php if ($emp_id === 0): ?>
    <div class="alert alert-info">Ingrese Cédula o NEMP y presione Buscar.</div>
  <?php else: ?>
    <div class="card mb-3">
      <div class="card-body">
        <div class="row g-2">
          <div class="col-md-3"><strong>Cédula:</strong> <?=qstr((string)($emp['cedula'] ?? ''))?></div>
          <div class="col-md-3"><strong>NEMP:</strong> <?=qstr((string)($emp['nemp'] ?? ''))?></div>
          <div class="col-md-3"><strong>Nombre:</strong> <?=qstr((string)($emp['nombre'] ?? ''))?> <?=qstr((string)($emp['apellido'] ?? ''))?></div>
          <div class="col-md-3"><strong>Rango:</strong> <?=qstr((string)($emp['rango'] ?? ''))?></div>
          <div class="col-md-3"><strong>Placa:</strong> <?=qstr((string)($emp['placa'] ?? ''))?></div>
          <div class="col-md-3"><strong>Planilla:</strong> <?=qstr((string)($emp['planilla'] ?? ''))?></div>
          <div class="col-md-3"><strong>Estado:</strong> <?=qstr((string)($emp['estado'] ?? ''))?></div>
          <div class="col-md-3"><strong>Tipo:</strong> <?=qstr((string)($emp['tipo_oficial'] ?? ''))?></div>
        </div>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table table-sm table-striped align-middle">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Fecha</th>
            <th>Código</th>
            <th>Acción</th>
            <th>Unidad</th>
            <th>Lugar</th>
            <th>Descripción</th>
            <th>Decreto</th>
            <th>Acta</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($acciones)): ?>
            <tr><td colspan="9" class="text-center text-muted">Sin acciones registradas</td></tr>
          <?php else: $i=1; foreach ($acciones as $r): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= qstr((string)($r['fecha'] ?? '')) ?></td>
              <td><span class="badge bg-secondary"><?= qstr((string)($r['codigo'] ?? '')) ?></span></td>
              <td><?= qstr((string)($r['accion'] ?? '')) ?></td>
              <td><?= qstr((string)($r['unidad'] ?? '')) ?></td>
              <td><?= qstr((string)($r['lugar'] ?? '')) ?></td>
              <td><?= qstr((string)($r['descripcion'] ?? '')) ?></td>
              <td>
                <?php if (isset($r['decreto_numero']) || isset($r['decreto_fecha'])): ?>
                  <?= qstr((string)($r['decreto_numero'] ?? '')) ?>
                  <?php if (!empty($r['decreto_fecha'])): ?>
                    <small class="text-muted">(<?= qstr((string)$r['decreto_fecha']) ?>)</small>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
              <td><?= qstr((string)($r['acta_numero'] ?? '')) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../../../footer.php'; ?>
