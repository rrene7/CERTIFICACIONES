<?php
require_once dirname(__DIR__) . '/includes/util.php';

if (!matrix_has_cap(['admin','rrhh','direccion'])) {
    matrix_abort_403();
}

$pdo = matrix_db();
if (!$pdo) {
    echo '<div class="container mt-4"><div class="alert alert-danger">BD no disponible</div></div>';
    exit;
}

// Filtros
$f_placa  = trim((string)get_qs('placa',''));
$f_cedula = trim((string)get_qs('cedula',''));

$master = null;
$mov    = [];

// Si buscan por placa, mostramos estado master + últimos movimientos
if ($f_placa !== '') {
    $st = $pdo->prepare('SELECT * FROM placas_master WHERE placa = :p');
    $st->execute([':p' => $f_placa]);
    $master = $st->fetch();

    $st = $pdo->prepare('
        SELECT *
        FROM placas_movimientos
        WHERE placa = :p
        ORDER BY fecha_accion DESC, id_mov DESC
        LIMIT 50
    ');
    $st->execute([':p' => $f_placa]);
    $mov = $st->fetchAll();

// Si no hay placa pero sí cédula, traemos movimientos por cédula
} elseif ($f_cedula !== '') {
    $st = $pdo->prepare('
        SELECT *
        FROM placas_movimientos
        WHERE cedula = :c
        ORDER BY fecha_accion DESC, id_mov DESC
        LIMIT 50
    ');
    $st->execute([':c' => $f_cedula]);
    $mov = $st->fetchAll();
}

// HEADER institucional
matrix_header('Placas – Estado y Movimientos');
?>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-3">
    <label class="form-label">Placa</label>
    <input class="form-control" name="placa" value="<?=qstr($f_placa)?>">
  </div>

  <div class="col-md-3">
    <label class="form-label">Cédula</label>
    <input class="form-control" name="cedula" value="<?=qstr($f_cedula)?>">
  </div>

  <div class="col-md-2 align-self-end">
    <button class="btn btn-primary w-100" type="submit">Buscar</button>
  </div>

  <div class="col-md-2 align-self-end">
    <a class="btn btn-outline-secondary w-100" href="?">Limpiar</a>
  </div>
</form>

<?php if ($f_placa === '' && $f_cedula === ''): ?>
  <div class="alert alert-info">
    Ingrese una <strong>placa</strong> o una <strong>cédula</strong> para consultar movimientos.
  </div>
<?php endif; ?>

<?php if ($master): ?>
  <div class="card mb-3">
    <div class="card-body">
      <h5 class="card-title">
        Placa <?=qstr((string)$master['placa'])?>
      </h5>
      <div class="row">
        <div class="col-md-3">
          <strong>Estatus actual:</strong><br>
          <?=qstr((string)$master['estatus'])?>
        </div>
        <div class="col-md-3">
          <strong>Fecha estatus:</strong><br>
          <?=qstr((string)$master['fecha'])?>
        </div>
        <div class="col-md-3">
          <strong>Estatus anterior:</strong><br>
          <?=qstr((string)$master['estatus_anterior'])?>
        </div>
        <div class="col-md-3">
          <strong>Usuario:</strong><br>
          <?=qstr((string)$master['usuario'])?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($mov)): ?>
  <div class="table-responsive">
    <table class="table table-sm table-striped align-middle">
      <thead class="table-light">
        <tr>
          <th>Fecha</th>
          <th>Placa</th>
          <th>Cédula</th>
          <th>Acción</th>
          <th>Descripción</th>
          <th>Estatus</th>
          <th>Documento</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($mov as $m): ?>
        <tr>
          <td><?=qstr((string)$m['fecha_accion'])?></td>
          <td><?=qstr((string)$m['placa'])?></td>
          <td><?=qstr((string)$m['cedula'])?></td>
          <td><?=qstr((string)$m['accion'])?></td>
          <td><?=qstr((string)$m['descripcion'])?></td>
          <td><?=qstr((string)$m['estatus'])?></td>
          <td><?=qstr((string)$m['num_doc'])?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php elseif ($f_placa !== '' || $f_cedula !== ''): ?>
  <div class="alert alert-warning">
    No se encontraron movimientos para los filtros ingresados.
  </div>
<?php endif; ?>

<?php
matrix_footer();
