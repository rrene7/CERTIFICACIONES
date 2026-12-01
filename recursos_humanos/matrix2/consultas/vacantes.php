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
$f_cargo  = trim((string)get_qs('cargo',''));
$f_estado = trim((string)get_qs('estado',''));

$export = (int)get_qs('export', 0);
$token  = (string)get_qs('token','');

[$page, $per, $off] = matrix_paginate();

$where  = [];
$params = [];

if ($f_cargo !== '') {
    $where[]         = 'v.cargo_codigo = :cg';
    $params[':cg']   = $f_cargo;
}

if ($f_estado !== '') {
    $where[]         = 'v.estado = :es';
    $params[':es']   = $f_estado;
}

$wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "SELECT
          v.id,
          v.cargo_codigo,
          v.estado,
          v.plan,
          v.nombre_puesto,
          v.sueldo1, v.mes1,
          v.sueldo2, v.mes2,
          v.sueldo3, v.mes3,
          v.sueldo4, v.mes4,
          v.bruto
        FROM vacantes v
        $wsql
        ORDER BY v.id DESC";

// Exportar CSV
if ($export === 1 && matrix_csrf_check($token)) {
    $st = $pdo->prepare($sql);
    $st->execute($params);

    matrix_csv_download(
        'vacantes.csv',
        [
            'ID',
            'Cargo',
            'Estado',
            'Plan',
            'Puesto',
            'Sueldo1',
            'Mes1',
            'Sueldo2',
            'Mes2',
            'Sueldo3',
            'Mes3',
            'Sueldo4',
            'Mes4',
            'Bruto'
        ],
        $st
    );
}

// Conteo para paginación
$cnt = $pdo->prepare('SELECT COUNT(1) FROM (' . $sql . ') t');
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

// Paginación
$sqlp = $sql . ' LIMIT :lim OFFSET :off';
$st   = $pdo->prepare($sqlp);

foreach ($params as $k => $v) {
    $st->bindValue($k, $v);
}
$st->bindValue(':lim', $per, PDO::PARAM_INT);
$st->bindValue(':off', $off, PDO::PARAM_INT);
$st->execute();

$rows = $st->fetchAll();

// HEADER institucional
matrix_header('Vacantes');
?>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-3">
    <label class="form-label">Cargo (código)</label>
    <input class="form-control" name="cargo" value="<?=qstr($f_cargo)?>">
  </div>

  <div class="col-md-3">
    <label class="form-label">Estado</label>
    <input class="form-control" name="estado" value="<?=qstr($f_estado)?>">
  </div>

  <div class="col-md-2 align-self-end">
    <button class="btn btn-primary w-100" type="submit">Buscar</button>
  </div>

  <div class="col-md-2 align-self-end">
    <a class="btn btn-outline-secondary w-100" href="?">Limpiar</a>
  </div>

  <div class="col-md-2 align-self-end">
    <a class="btn btn-success w-100"
       href="?<?=http_build_query(array_merge($_GET,[
           'export'=>1,
           'token'=>matrix_csrf_token(),
           'page'=>null,
           'per_page'=>null
       ]))?>">
       Exportar CSV
    </a>
  </div>
</form>

<div class="table-responsive">
  <table class="table table-sm table-striped align-middle">
    <thead class="table-light">
      <tr>
        <th>ID</th>
        <th>Cargo</th>
        <th>Estado</th>
        <th>Plan</th>
        <th>Puesto</th>
        <th>Sueldo 1</th>
        <th>Mes 1</th>
        <th>Sueldo 2</th>
        <th>Mes 2</th>
        <th>Sueldo 3</th>
        <th>Mes 3</th>
        <th>Sueldo 4</th>
        <th>Mes 4</th>
        <th>Bruto</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td><?=qstr((string)$r['id'])?></td>
        <td><?=qstr((string)$r['cargo_codigo'])?></td>
        <td><?=qstr((string)$r['estado'])?></td>
        <td><?=qstr((string)$r['plan'])?></td>
        <td><?=qstr((string)$r['nombre_puesto'])?></td>
        <td><?=qstr((string)$r['sueldo1'])?></td>
        <td><?=qstr((string)$r['mes1'])?></td>
        <td><?=qstr((string)$r['sueldo2'])?></td>
        <td><?=qstr((string)$r['mes2'])?></td>
        <td><?=qstr((string)$r['sueldo3'])?></td>
        <td><?=qstr((string)$r['mes3'])?></td>
        <td><?=qstr((string)$r['sueldo4'])?></td>
        <td><?=qstr((string)$r['mes4'])?></td>
        <td><?=qstr((string)$r['bruto'])?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php
$pages = (int)ceil(max(1, $total) / $per);
?>

<nav aria-label="Paginación">
  <ul class="pagination">
    <?php for ($i = 1; $i <= $pages; $i++): $q = $_GET; $q['page'] = $i; ?>
      <li class="page-item <?=$i === $page ? 'active' : ''?>">
        <a class="page-link" href="?<?=http_build_query($q)?>"><?=$i?></a>
      </li>
    <?php endfor; ?>
  </ul>
</nav>

<?php
matrix_footer();
