<?php
// Config y utilidades MATRIX 2.0
require_once __DIR__ . '/../../../includes/config.php';
require_once dirname(__DIR__) . '/includes/util.php';

// Seguridad por rol
if (!matrix_has_cap(['admin','rrhh','direccion'])) {
    matrix_abort_403();
}

// Conexión
$pdo = matrix_db();
if (!$pdo) {
    include __DIR__ . '/../../../header.php';
    echo '<div class="container mt-4"><div class="alert alert-danger">BD no disponible</div></div>';
    include __DIR__ . '/../../../footer.php';
    exit;
}

// Filtros
$f_fecha = get_qs('fecha') ? get_date('fecha') : null;

// Si no viene fecha, usar el último corte disponible
if (!$f_fecha) {
    $st = $pdo->query('SELECT MAX(fecha) FROM estado_fuerza');
    $mx = $st->fetchColumn();
    $f_fecha = $mx ? (new DateTime($mx))->format('Y-m-d') : date('Y-m-d');
}

$detalle = ((int)get_qs('detalle',0) === 1);
$export  = (int)get_qs('export',0);
$token   = (string)get_qs('token','');

$params = [':f' => $f_fecha];

// SQL base (resumen o detalle)
if ($detalle) {
    $sql = "
        SELECT 
            eu.nombre AS unidad,
            cr.nombre AS rango,
            SUM(ef.cantidad) AS total
        FROM estado_fuerza ef
        JOIN cat_unidades eu ON ef.unidad_id = eu.id
        JOIN cat_rangos   cr ON ef.rango_id  = cr.id
        WHERE ef.fecha = :f
        GROUP BY ef.unidad_id, eu.nombre, cr.id, cr.nombre
        ORDER BY eu.nombre, cr.nombre
    ";
} else {
    $sql = "
        SELECT 
            eu.nombre AS unidad,
            SUM(ef.cantidad) AS total
        FROM estado_fuerza ef
        JOIN cat_unidades eu ON ef.unidad_id = eu.id
        WHERE ef.fecha = :f
        GROUP BY ef.unidad_id, eu.nombre
        ORDER BY eu.nombre
    ";
}

// Exportar CSV
if ($export === 1 && matrix_csrf_check($token)) {
    $st = $pdo->prepare($sql);
    $st->execute($params);

    if ($detalle) {
        matrix_csv_download(
            'estado_fuerza_detalle.csv',
            ['Unidad','Rango','Total'],
            $st
        );
    } else {
        matrix_csv_download(
            'estado_fuerza.csv',
            ['Unidad','Total'],
            $st
        );
    }
}

// Ejecutar consulta para la vista
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// HEADER institucional
include __DIR__ . '/../../../header.php';
?>

<div class="container-fluid p-3">
  <h3 class="mb-3">Estado de Fuerza</h3>

  <form class="row g-2 mb-3" method="get">
    <div class="col-md-3">
      <label class="form-label">Fecha</label>
      <input type="date" class="form-control" name="fecha" value="<?=qstr($f_fecha)?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Detalle por rango</label>
      <select name="detalle" class="form-select">
        <option value="0" <?=$detalle ? '' : 'selected'?>>No</option>
        <option value="1" <?=$detalle ? 'selected' : ''?>>Sí</option>
      </select>
    </div>

    <div class="col-md-2 align-self-end">
      <button class="btn btn-primary w-100" type="submit">Actualizar</button>
    </div>

    <div class="col-md-4 align-self-end">
      <a class="btn btn-success w-100"
         href="?<?=http_build_query(array_merge($_GET,[
            'export' => 1,
            'token'  => matrix_csrf_token(),
         ]))?>">
        Exportar CSV
      </a>
    </div>
  </form>

  <div class="table-responsive">
    <table class="table table-sm table-striped align-middle">
      <thead class="table-light">
        <tr>
          <th>Unidad</th>
          <?php if ($detalle): ?><th>Rango</th><?php endif; ?>
          <th class="text-end">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php $suma = 0; ?>
        <?php foreach($rows as $r): ?>
          <?php $suma += (int)$r['total']; ?>
          <tr>
            <td><?=qstr((string)$r['unidad'])?></td>
            <?php if ($detalle): ?>
              <td><?=qstr((string)$r['rango'])?></td>
            <?php endif; ?>
            <td class="text-end"><?=qstr((string)$r['total'])?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="table-light">
          <th><?= $detalle ? 'Totales' : 'Total general' ?></th>
          <?php if ($detalle): ?><th></th><?php endif; ?>
          <th class="text-end"><?=$suma?></th>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../../../footer.php'; ?>
