<?php
// ================== CONFIG Y UTILIDADES ==================
require_once __DIR__ . '/../../../includes/config.php';
require_once dirname(__DIR__) . '/includes/util.php';

// Seguridad: solo estos roles pueden entrar
if (!matrix_has_cap(['admin','rrhh','direccion'])) {
    matrix_abort_403();
}

// Conexión a la base de datos MATRIX (SRH 2.0)
$pdo = matrix_db();
if (!$pdo) {
    // Mostramos el error dentro del layout institucional
    require_once __DIR__ . '/../../../header.php';
    echo '<div class="container mt-4"><div class="alert alert-danger">BD no disponible</div></div>';
    require_once __DIR__ . '/../../../footer.php';
    exit;
}

// ================== CATÁLOGOS ==================
$cursos = matrix_fetch_pairs(
    $pdo,
    'SELECT id, nombre FROM cat_cursos ORDER BY nombre'
);

$esps = matrix_fetch_pairs(
    $pdo,
    'SELECT id, nombre FROM cat_especialidades ORDER BY nombre'
);

// ================== FILTROS ==================
$f_nemp    = trim((string)get_qs('nemp',''));
$f_cedula  = trim((string)get_qs('cedula',''));
$f_curso   = (int)get_qs('curso',0);
$f_esp     = (int)get_qs('esp',0);
$f_ini     = get_date('fecha_ini');
$f_fin     = get_date('fecha_fin');
$export    = (int)get_qs('export',0);
$token     = (string)get_qs('token','');

[$page,$per,$off] = matrix_paginate();

// Armado dinámico del WHERE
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
if ($f_curso > 0) {
    $where[] = 's.curso_id = :cu';
    $params[':cu'] = $f_curso;
}
if ($f_esp > 0) {
    $where[] = 's.especialidad_id = :es';
    $params[':es'] = $f_esp;
}
if ($f_ini) {
    $where[] = 's.fecha >= :fi';
    $params[':fi'] = $f_ini.' 00:00:00';
}
if ($f_fin) {
    $where[] = 's.fecha <= :ff';
    $params[':ff'] = $f_fin.' 23:59:59';
}

$wsql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

// ================== SQL PRINCIPAL ==================
$sql = "
    SELECT 
        s.id_estudio,
        s.fecha,
        e.nemp,
        e.cedula,
        CONCAT(IFNULL(e.nombre,''),' ',IFNULL(e.apellido,'')) AS empleado,
        cc.nombre AS curso,
        ce.nombre AS especialidad,
        s.grado,
        s.estado
    FROM estudios s
    LEFT JOIN empleados e           ON s.empleado_id      = e.id_empleado
    LEFT JOIN cat_cursos cc         ON s.curso_id         = cc.id
    LEFT JOIN cat_especialidades ce ON s.especialidad_id  = ce.id
    $wsql
    ORDER BY s.fecha DESC, s.id_estudio DESC
";

// ================== EXPORTAR CSV ==================
if ($export === 1 && matrix_csrf_check($token)) {
    $st = $pdo->prepare($sql);
    $st->execute($params);

    matrix_csv_download(
        'estudios.csv',
        ['ID','Fecha','NEMP','Cédula','Empleado','Curso','Especialidad','Grado','Estado'],
        $st
    );
}

// ================== PAGINACIÓN ==================
$cnt = $pdo->prepare('SELECT COUNT(1) FROM ('.$sql.') t');
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

$sqlp = $sql.' LIMIT :lim OFFSET :off';
$st   = $pdo->prepare($sqlp);

foreach ($params as $k => $v) {
    $st->bindValue($k, $v);
}
$st->bindValue(':lim', $per, PDO::PARAM_INT);
$st->bindValue(':off', $off, PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll();

// ================== HEADER INSTITUCIONAL ==================
require_once __DIR__ . '/../../../header.php';
?>

<div class="container py-3">
  <h3 class="mb-3">
    <i class="fa-solid fa-graduation-cap text-primary"></i>
    Estudios (Escolaridad y Cursos)
  </h3>

  <form class="row g-2 mb-3" method="get">
    <div class="col-md-2">
      <label class="form-label">NEMP</label>
      <input class="form-control" name="nemp" value="<?=qstr($f_nemp)?>">
    </div>

    <div class="col-md-2">
      <label class="form-label">Cédula</label>
      <input class="form-control" name="cedula" value="<?=qstr($f_cedula)?>">
    </div>

    <div class="col-md-3">
      <label class="form-label">Curso</label>
      <select name="curso" class="form-select">
        <option value="0">Todos</option>
        <?php foreach($cursos as $k=>$v): ?>
          <option value="<?=qstr($k)?>" <?=$f_curso==(int)$k?'selected':'';?>>
            <?=qstr($v)?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">Especialidad</label>
      <select name="esp" class="form-select">
        <option value="0">Todas</option>
        <?php foreach($esps as $k=>$v): ?>
          <option value="<?=qstr($k)?>" <?=$f_esp==(int)$k?'selected':'';?>>
            <?=qstr($v)?>
          </option>
        <?php endforeach; ?>
      </select>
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

    <div class="col-md-4 align-self-end">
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
          <th>Fecha</th>
          <th>NEMP</th>
          <th>Cédula</th>
          <th>Empleado</th>
          <th>Curso</th>
          <th>Especialidad</th>
          <th>Grado</th>
          <th>Estado</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($rows as $r): ?>
        <tr>
          <td><?=qstr((string)$r['id_estudio'])?></td>
          <td><?=qstr((string)$r['fecha'])?></td>
          <td><?=qstr((string)$r['nemp'])?></td>
          <td><?=qstr((string)$r['cedula'])?></td>
          <td><?=qstr((string)$r['empleado'])?></td>
          <td><?=qstr((string)$r['curso'])?></td>
          <td><?=qstr((string)$r['especialidad'])?></td>
          <td><?=qstr((string)$r['grado'])?></td>
          <td><?=qstr((string)$r['estado'])?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php
  $pages = (int)ceil(max(1,$total)/$per);
  ?>
  <nav aria-label="Paginación">
    <ul class="pagination">
      <?php for($i=1;$i<=$pages;$i++): $q=$_GET; $q['page']=$i; ?>
        <li class="page-item <?=$i===$page?'active':''?>">
          <a class="page-link" href="?<?=http_build_query($q)?>"><?=$i?></a>
        </li>
      <?php endfor; ?>
    </ul>
  </nav>
</div>

<?php
// ================== FOOTER INSTITUCIONAL ==================
require_once __DIR__ . '/../../../footer.php';
