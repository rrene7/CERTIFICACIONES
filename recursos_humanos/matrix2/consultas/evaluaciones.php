<?php
// Utilidades MATRIX 2.0 (incluye seguridad y DB)
require_once dirname(__DIR__) . '/includes/util.php';

if (!matrix_has_cap(['admin','rrhh','direccion'])) {
    matrix_abort_403();
}

$pdo = matrix_db();
if (!$pdo) {
    echo '<div class="container mt-4"><div class="alert alert-danger">BD no disponible</div></div>';
    exit;
}

// Catálogos
$unidades = matrix_fetch_pairs(
    $pdo,
    'SELECT id, COALESCE(nombre,guid) 
     FROM cat_unidades 
     ORDER BY nombre IS NULL, nombre'
);

$rangos = matrix_fetch_pairs(
    $pdo,
    'SELECT id, COALESCE(nombre,CAST(codigo AS CHAR)) 
     FROM cat_rangos 
     ORDER BY nombre IS NULL, nombre'
);

// Filtros
$f_nemp   = trim((string)get_qs('nemp',''));
$f_cedula = trim((string)get_qs('cedula',''));
$f_unidad = (int)get_qs('unidad',0);
$f_rango  = (int)get_qs('rango',0);
$f_ini    = get_date('fecha_ini');
$f_fin    = get_date('fecha_fin');

$export = (int)get_qs('export',0);
$token  = (string)get_qs('token','');

[$page,$per,$off] = matrix_paginate();

// WHERE dinámico
$where  = [];
$params = [];

if ($f_nemp !== '') {
    $where[] = 'e.nemp = :n';
    $params[':n'] = $f_nemp;
}
if ($f_cedula !== '') {
    $where[] = 'e.cedula = :c';
    $params[':c'] = $f_cedula;
}
if ($f_unidad > 0) {
    $where[] = 'ev.unidad_id = :u';
    $params[':u'] = $f_unidad;
}
if ($f_rango > 0) {
    $where[] = 'ev.rango_id = :r';
    $params[':r'] = $f_rango;
}
if ($f_ini) {
    $where[] = 'ev.fecha >= :fi';
    $params[':fi'] = $f_ini . ' 00:00:00';
}
if ($f_fin) {
    $where[] = 'ev.fecha <= :ff';
    $params[':ff'] = $f_fin . ' 23:59:59';
}

$wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Consulta base
$sql = "
    SELECT 
        ev.id_eval,
        ev.fecha,
        e.nemp,
        e.cedula,
        CONCAT(IFNULL(e.nombre,''),' ',IFNULL(e.apellido,'')) AS empleado,
        cu.nombre AS unidad,
        cr.nombre AS rango,
        ev.punt1,
        ev.punt2,
        ev.punt3,
        ev.punt4,
        ev.examen_final,
        ev.puntos_merito,
        ev.calificacion_anual
    FROM evaluaciones ev
    LEFT JOIN empleados e     ON ev.empleado_id = e.id_empleado
    LEFT JOIN cat_unidades cu ON ev.unidad_id = cu.id
    LEFT JOIN cat_rangos   cr ON ev.rango_id  = cr.id
    $wsql
    ORDER BY ev.fecha DESC, ev.id_eval DESC
";

// Exportar CSV
if ($export === 1 && matrix_csrf_check($token)) {
    $st = $pdo->prepare($sql);
    $st->execute($params);

    matrix_csv_download(
        'evaluaciones.csv',
        [
            'ID',
            'Fecha',
            'NEMP',
            'Cédula',
            'Empleado',
            'Unidad',
            'Rango',
            'Resp./Disciplina',
            'Eficiencia',
            'Relaciones Humanas',
            'Conducta Profesional',
            'Examen',
            'Mérito',
            'Calif. Anual'
        ],
        $st
    );
}

// Paginación
$cnt = $pdo->prepare('SELECT COUNT(1) FROM (' . $sql . ') t');
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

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
include __DIR__ . '/../../../header.php';
?>

<div class="container py-4">
  <h1 class="h4 mb-3">
    <i class="fa-solid fa-chart-line text-primary me-2"></i>
    Evaluaciones de Servicio / Desempeño
  </h1>

  <form class="row g-2 mb-3" method="get">
    <div class="col-md-2">
      <label class="form-label">NEMP</label>
      <input class="form-control" name="nemp" value="<?= qstr($f_nemp) ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label">Cédula</label>
      <input class="form-control" name="cedula" value="<?= qstr($f_cedula) ?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Unidad</label>
      <select name="unidad" class="form-select">
        <option value="0">Todas</option>
        <?php foreach ($unidades as $k => $v): ?>
          <option value="<?= qstr($k) ?>" <?= $f_unidad == (int)$k ? 'selected' : '' ?>>
            <?= qstr($v) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">Rango</label>
      <select name="rango" class="form-select">
        <option value="0">Todos</option>
        <?php foreach ($rangos as $k => $v): ?>
          <option value="<?= qstr($k) ?>" <?= $f_rango == (int)$k ? 'selected' : '' ?>>
            <?= qstr($v) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label">Desde</label>
      <input type="date" class="form-control" name="fecha_ini"
             value="<?= qstr((string)$f_ini) ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label">Hasta</label>
      <input type="date" class="form-control" name="fecha_fin"
             value="<?= qstr((string)$f_fin) ?>">
    </div>

    <div class="col-md-2 align-self-end">
      <button class="btn btn-primary w-100">Buscar</button>
    </div>

    <div class="col-md-2 align-self-end">
      <a class="btn btn-outline-secondary w-100" href="?">Limpiar</a>
    </div>

    <div class="col-md-4 align-self-end">
      <a class="btn btn-success w-100"
         href="?<?= http_build_query(array_merge($_GET, [
                 'export'   => 1,
                 'token'    => matrix_csrf_token(),
                 'page'     => null,
                 'per_page' => null
             ])) ?>">
        Exportar CSV
      </a>
    </div>
  </form>

  <div class="table-responsive">
    <table class="table table-sm table-striped align-middle">
      <thead class="table-light">
        <tr>
          <th>ID</th>
          <th>Fecha</th>
          <th>NEMP</th>
          <th>Cédula</th>
          <th>Empleado</th>
          <th>Unidad</th>
          <th>Rango</th>
          <th title="Responsabilidad y Disciplina">Resp./Disc.</th>
          <th title="Eficiencia en el trabajo">Eficiencia</th>
          <th title="Relaciones humanas y trabajo en equipo">Rel. Humanas</th>
          <th title="Conducta profesional y ética">Conducta Prof.</th>
          <th>Examen</th>
          <th>Mérito</th>
          <th>Calif. Anual</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= qstr((string)$r['id_eval']) ?></td>
            <td><?= qstr((string)$r['fecha']) ?></td>
            <td><?= qstr((string)$r['nemp']) ?></td>
            <td><?= qstr((string)$r['cedula']) ?></td>
            <td><?= qstr((string)$r['empleado']) ?></td>
            <td><?= qstr((string)$r['unidad']) ?></td>
            <td><?= qstr((string)$r['rango']) ?></td>
            <td><?= qstr((string)$r['punt1']) ?></td>
            <td><?= qstr((string)$r['punt2']) ?></td>
            <td><?= qstr((string)$r['punt3']) ?></td>
            <td><?= qstr((string)$r['punt4']) ?></td>
            <td><?= qstr((string)$r['examen_final']) ?></td>
            <td><?= qstr((string)$r['puntos_merito']) ?></td>
            <td><?= qstr((string)$r['calificacion_anual']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php
  $pages = (int)ceil(max(1, $total) / $per);
  ?>
  <nav>
    <ul class="pagination">
      <?php for ($i = 1; $i <= $pages; $i++): $q = $_GET; $q['page'] = $i; ?>
        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
          <a class="page-link" href="?<?= http_build_query($q) ?>"><?= $i ?></a>
        </li>
      <?php endfor; ?>
    </ul>
  </nav>
</div>

<?php
// FOOTER institucional
include __DIR__ . '/../../../footer.php';
