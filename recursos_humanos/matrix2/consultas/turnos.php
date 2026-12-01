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

$f_cedula = trim((string)get_qs('cedula',''));
$f_ini    = get_date('fecha_ini');
$f_fin    = get_date('fecha_fin');
$export   = (int)get_qs('export',0);
$token    = (string)get_qs('token','');

[$page,$per,$off] = matrix_paginate();

$where  = [];
$params = [];

if ($f_cedula !== '') {
    $where[]        = 't.cedula = :c';
    $params[':c']   = $f_cedula;
}
if ($f_ini) {
    $where[]        = 't.fecha >= :fi';
    $params[':fi']  = $f_ini.' 00:00:00';
}
if ($f_fin) {
    $where[]        = 't.fecha <= :ff';
    $params[':ff']  = $f_fin.' 23:59:59';
}

$wsql = $where ? ('WHERE '.implode(' AND ',$where)) : '';

$sql = "
    SELECT
        t.id,
        t.cedula,
        t.dias,
        t.lejos,
        t.orden,
        t.fecha
    FROM turnos t
    $wsql
    ORDER BY t.fecha DESC, t.id DESC
";

// Exportar CSV
if ($export === 1 && matrix_csrf_check($token)) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    matrix_csv_download(
        'turnos.csv',
        ['ID','Cédula','Días','Lejos','Orden','Fecha'],
        $st
    );
}

// Total para paginación
$cnt = $pdo->prepare('SELECT COUNT(1) FROM ('.$sql.') x');
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

// Consulta paginada
$sqlp = $sql.' LIMIT :lim OFFSET :off';
$st   = $pdo->prepare($sqlp);
foreach ($params as $k=>$v) {
    $st->bindValue($k,$v);
}
$st->bindValue(':lim',$per,PDO::PARAM_INT);
$st->bindValue(':off',$off,PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll();

// HEADER institucional
matrix_header('Turnos');
?>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-3">
    <label class="form-label">Cédula</label>
    <input class="form-control" name="cedula" value="<?=qstr($f_cedula)?>">
  </div>

  <div class="col-md-2">
    <label class="form-label">Desde</label>
    <input type="date" class="form-control" name="fecha_ini" value="<?=qstr((string)$f_ini)?>">
  </div>

  <div class="col-md-2">
    <label class="form-label">Hasta</label>
    <input type="date" class="form-control" name="fecha_fin" value="<?=qstr((string)$f_fin)?>">
  </div>

  <div class="col-md-2 align-self-end">
    <button class="btn btn-primary w-100" type="submit">Buscar</button>
  </div>

  <div class="col-md-2 align-self-end">
    <a class="btn btn-outline-secondary w-100" href="?">Limpiar</a>
  </div>

  <div class="col-md-3 mt-2 mt-md-0 align-self-end">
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
        <th>Cédula</th>
        <th>Días</th>
        <th>Lejos</th>
        <th>Orden</th>
        <th>Fecha</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($rows as $r): ?>
      <tr>
        <td><?=qstr((string)$r['id'])?></td>
        <td><?=qstr((string)$r['cedula'])?></td>
        <td><?=qstr((string)$r['dias'])?></td>
        <td><?=qstr((string)$r['lejos'])?></td>
        <td><?=qstr((string)$r['orden'])?></td>
        <td><?=qstr((string)$r['fecha'])?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php
$pages = (int)ceil(max(1,$total)/$per);
?>
<nav>
  <ul class="pagination">
    <?php for($i=1;$i<=$pages;$i++): $q=$_GET; $q['page']=$i; ?>
      <li class="page-item <?=$i===$page?'active':''?>">
        <a class="page-link" href="?<?=http_build_query($q)?>"><?=$i?></a>
      </li>
    <?php endfor; ?>
  </ul>
</nav>

<?php matrix_footer(); ?>
