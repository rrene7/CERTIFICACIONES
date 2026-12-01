<?php
include __DIR__ . '/../../../includes/check_auth.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../includes/security.php';

$rol_nombre = $_SESSION['usuario_rol'] ?? '';
$permitidos = ['admin','rrhh','direccion','analista','usuario'];
if (!in_array($rol_nombre, $permitidos, true)) { header('Location: ../../../login.php'); exit; }
$usuario_id = (int)($_SESSION['usuario_id'] ?? 0);

// Filtros
$estadoAllowed = ['','pendiente','en_proceso','completada','rechazada'];
$estadoProvided = array_key_exists('estado', $_GET);
$estado = $_GET['estado'] ?? '';
if (!in_array($estado, $estadoAllowed, true)) { $estado = ''; }
// Por defecto para analista: solo pendientes si no se indicó filtro
if ($rol_nombre === 'analista' && !$estadoProvided) { $estado = 'pendiente'; }
$q  = trim($_GET['q'] ?? '');
$fd = trim($_GET['desde'] ?? '');
$fh = trim($_GET['hasta'] ?? '');
$solo_mias = false; if ($rol_nombre === 'usuario') { $solo_mias = (($_GET['solo_mias'] ?? '1') === '1'); } else { $solo_mias = (($_GET['solo_mias'] ?? '0') === '1'); }

$whereParts = [];
if ($estado !== '') { $whereParts[] = "sc.estado = '".$conn->real_escape_string($estado)."'"; }
if ($q !== '') { $like = '%'.$conn->real_escape_string($q).'%'; $whereParts[] = "(u.nombre LIKE '".$like."' OR u.email LIKE '".$like."')"; }
if ($fd !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/',$fd)) { $whereParts[] = "DATE(sc.fecha_solicitud) >= '".$conn->real_escape_string($fd)."'"; }
if ($fh !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/',$fh)) { $whereParts[] = "DATE(sc.fecha_solicitud) <= '".$conn->real_escape_string($fh)."'"; }
if (($rol_nombre === 'usuario' && $usuario_id > 0) || ($solo_mias && $usuario_id > 0)) { $whereParts[] = "sc.usuario_id = ".$usuario_id; }
$where = $whereParts ? (' WHERE '.implode(' AND ', $whereParts)) : '';

// Paginación
$page = max(1, (int)($_GET['page'] ?? 1));
$per  = min(100, max(10, (int)($_GET['per'] ?? 20)));
$offset = ($page - 1) * $per;

// Conteo total
$countSql = "SELECT COUNT(*) AS total FROM solicitudes_certificaciones sc JOIN usuarios u ON sc.usuario_id = u.id".$where;
$total = 0; if ($cr = $conn->query($countSql)) { $rr = $cr->fetch_assoc(); $total = (int)($rr['total'] ?? 0); }

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="certificaciones_'.date('Ymd_His').'.csv"');
    $out = fopen('php://output', 'w');
    if (in_array($rol_nombre, ['admin','direccion','analista'], true)) {
        fputcsv($out, ['ID','Nombre','Email','Tipo','Estado Laboral','Estado','Fecha Solicitud','Fecha Respuesta','PDF Solicitud','PDF Final','Motivo']);
        $csvSql = "SELECT sc.id,u.nombre,u.email,sc.tipo_certificacion,sc.estado_laboral,sc.estado,sc.fecha_solicitud,sc.fecha_respuesta,sc.archivo_solicitud,sc.archivo_pdf,sc.motivo FROM solicitudes_certificaciones sc JOIN usuarios u ON sc.usuario_id=u.id".$where." ORDER BY CASE sc.estado WHEN 'pendiente' THEN 1 WHEN 'en_proceso' THEN 2 WHEN 'completada' THEN 3 WHEN 'rechazada' THEN 4 ELSE 5 END, sc.fecha_solicitud DESC";
    } else {
        fputcsv($out, ['ID','Nombre','Email','Tipo','Estado Laboral','Estado','Fecha Solicitud','Fecha Respuesta','PDF Solicitud','PDF Final']);
        $csvSql = "SELECT sc.id,u.nombre,u.email,sc.tipo_certificacion,sc.estado_laboral,sc.estado,sc.fecha_solicitud,sc.fecha_respuesta,sc.archivo_solicitud,sc.archivo_pdf FROM solicitudes_certificaciones sc JOIN usuarios u ON sc.usuario_id=u.id".$where." ORDER BY CASE sc.estado WHEN 'pendiente' THEN 1 WHEN 'en_proceso' THEN 2 WHEN 'completada' THEN 3 WHEN 'rechazada' THEN 4 ELSE 5 END, sc.fecha_solicitud DESC";
    }
    if ($csvRes = $conn->query($csvSql)) { while($r=$csvRes->fetch_row()){ fputcsv($out,$r); } }
    fclose($out); exit;
}

// Consulta principal
$sql = "SELECT sc.id,
               u.nombre AS nombre,
               u.email  AS email,
               sc.tipo_certificacion,
               sc.estado_laboral,
               sc.estado,
               sc.fecha_solicitud,
               sc.fecha_respuesta,
               sc.archivo_solicitud,
               sc.archivo_pdf,
               sc.motivo
        FROM solicitudes_certificaciones sc
        JOIN usuarios u ON sc.usuario_id = u.id".
        $where.
       " ORDER BY CASE sc.estado WHEN 'pendiente' THEN 1 WHEN 'en_proceso' THEN 2 WHEN 'completada' THEN 3 WHEN 'rechazada' THEN 4 ELSE 5 END, sc.fecha_solicitud DESC";
$sql .= " LIMIT $per OFFSET $offset";
$result = $conn->query($sql);

// KPI SLA promedio (días) con filtros actuales
$slaSql = "SELECT AVG(TIMESTAMPDIFF(HOUR, sc.fecha_solicitud, sc.fecha_respuesta)) AS h FROM solicitudes_certificaciones sc JOIN usuarios u ON sc.usuario_id=u.id".$where." AND sc.fecha_respuesta IS NOT NULL";
$slaVal = null; if ($rSla = $conn->query($slaSql)) { $rowSla = $rSla->fetch_assoc(); $h = (float)($rowSla['h'] ?? 0); if ($h>0) { $slaVal = round($h/24, 1); } }

ob_start();
?>
<div class="container-fluid my-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="mb-0"><i class="fa-solid fa-clipboard-list me-2"></i>Panel de Certificaciones</h3>
    <?php if ($slaVal !== null): ?>
      <span class="badge bg-primary">SLA prom: <?= $slaVal ?> d</span>
    <?php endif; ?>
    <?php if (in_array($rol_nombre, ['admin','usuario'], true)): ?>
      <a href="index.php" class="btn btn-outline-success">
        <i class="fa-solid fa-file-circle-plus"></i> Crear mi Certificación
      </a>
    <?php endif; ?>
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <form class="row g-2 align-items-end" method="get">
        <div class="col-md-2">
          <label class="form-label">Estado</label>
          <select name="estado" class="form-select">
            <option value="">Todos</option>
            <?php $opts=['pendiente'=>'Pendiente','en_proceso'=>'En proceso','completada'=>'Completada','rechazada'=>'Rechazada']; foreach($opts as $k=>$v): ?>
              <option value="<?= $k ?>" <?= $estado===$k?'selected':'' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Buscar</label>
          <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control" placeholder="nombre o email...">
        </div>
        <div class="col-md-2">
          <label class="form-label">Desde</label>
          <input type="date" name="desde" value="<?= htmlspecialchars($fd) ?>" class="form-control">
        </div>
        <div class="col-md-2">
          <label class="form-label">Hasta</label>
          <input type="date" name="hasta" value="<?= htmlspecialchars($fh) ?>" class="form-control">
        </div>
        <?php if ($rol_nombre !== 'usuario'): ?>
        <div class="col-md-2 form-check ms-2">
          <input class="form-check-input" type="checkbox" name="solo_mias" value="1" id="solo_mias" <?= $solo_mias? 'checked':''; ?>>
          <label for="solo_mias" class="form-check-label">Solo mis solicitudes</label>
        </div>
        <?php endif; ?>
        <div class="col-12">
          <button class="btn btn-primary"><i class="fa-solid fa-filter me-1"></i> Filtrar</button>
          <a class="btn btn-outline-secondary" href="panel.php">Limpiar</a>
        </div>
      </form>
      <?php $qsBase = 'q=' . urlencode($q)
                     . '&desde=' . urlencode($fd)
                     . '&hasta=' . urlencode($fh)
                     . '&solo_mias=' . ($solo_mias ? '1' : '0')
                     . '&per=' . $per
                     . '&page=1'; ?>
      </div>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-header bg-primary text-white d-flex justify-content-between">
      <h5 class="mb-0"><i class="fa-solid fa-file-lines me-2"></i>Solicitudes Registradas</h5>
      <div>
        <a href="?export=csv&estado=<?= urlencode($estado) ?>&q=<?= urlencode($q) ?>&desde=<?= urlencode($fd) ?>&hasta=<?= urlencode($fh) ?>&solo_mias=<?= $solo_mias?'1':'0' ?>" class="btn btn-sm btn-light"><i class="fa-solid fa-file-csv"></i> Exportar CSV</a>
      </div>
    </div>
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="text-muted">Total: <?= $total ?> | Página <?= $page ?></div>
        <div class="btn-group">
          <?php $prev = max(1, $page-1); $next = ($page*$per < $total) ? $page+1 : $page; ?>
          <a class="btn btn-sm btn-outline-secondary" href="?page=<?= $prev ?>&per=<?= $per ?>&estado=<?= urlencode($estado) ?>&q=<?= urlencode($q) ?>&desde=<?= urlencode($fd) ?>&hasta=<?= urlencode($fh) ?>&solo_mias=<?= $solo_mias?'1':'0' ?>">« Anterior</a>
          <a class="btn btn-sm btn-outline-secondary" href="?page=<?= $next ?>&per=<?= $per ?>&estado=<?= urlencode($estado) ?>&q=<?= urlencode($q) ?>&desde=<?= urlencode($fd) ?>&hasta=<?= urlencode($fh) ?>&solo_mias=<?= $solo_mias?'1':'0' ?>">Siguiente »</a>
        </div>
      </div>

      <?php if ($result && $result->num_rows > 0): ?>
      <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle text-center">
          <thead class="table-dark">
            <tr>
              <th>#</th>
              <th>Nombre</th>
              <th>Email</th>
              <th>Tipo</th>
              <th>Estado Laboral</th>
              <th>Estado</th>
              <th>Fecha Solicitud</th>
              <th>Fecha Respuesta</th>
              <th>Solicitud</th>
              <th>Certificación</th>
              <th>Gestionar</th>
            </tr>
          </thead>
          <tbody>
            <?php $n = 1 + $offset; while ($row = $result->fetch_assoc()): ?>
              <?php
                $badge = 'secondary';
                switch ($row['estado']) {
                  case 'pendiente':   $badge='warning'; break;
                  case 'en_proceso':  $badge='info';    break;
                  case 'completada':  $badge='success'; break;
                  case 'rechazada':   $badge='danger';  break;
                }
              ?>
              <tr>
                <td><?= $n++ ?></td>
                <td><?= htmlspecialchars($row['nombre']) ?></td>
                <td><?= htmlspecialchars($row['email']) ?></td>
                <td><?= htmlspecialchars($row['tipo_certificacion']) ?></td>
                <td><?= htmlspecialchars($row['estado_laboral']) ?></td>
                <td>
                  <span class="badge bg-<?= $badge ?>" <?php if ($row['estado']==='rechazada' && !empty($row['motivo'])): ?> title="<?= htmlspecialchars($row['motivo']) ?>" <?php endif; ?>><?= strtoupper($row['estado']) ?></span>
                </td>
                <td><?= htmlspecialchars($row['fecha_solicitud']) ?></td>
                <td><?= htmlspecialchars($row['fecha_respuesta'] ?? '') ?: '—' ?></td>
                <td>
                  <?php if (!empty($row['archivo_solicitud'])): ?>
                    <a href="../../../<?= htmlspecialchars($row['archivo_solicitud']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                      <i class="fa-solid fa-file-pdf"></i> Ver
                    </a>
                  <?php else: ?><span class="text-muted">N/D</span><?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($row['archivo_pdf'])): ?>
                    <a href="../../../<?= htmlspecialchars($row['archivo_pdf']) ?>" target="_blank" class="btn btn-sm btn-outline-success">
                      <i class="fa-solid fa-file-signature"></i> Ver
                    </a>
                  <?php else: ?><span class="text-muted">N/D</span><?php endif; ?>
                </td>
                <td>
                  <?php if (in_array($rol_nombre, ['admin','direccion','analista'], true)): ?>
                    <a href="../../../recursos_humanos/certificaciones.php?focus=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary">
                      <i class="fa-solid fa-wrench"></i> Gestionar
                    </a>
                  <?php else: ?>
                    <span class="text-muted">N/D</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <p class="text-center text-muted mb-0">Sin resultados con los filtros actuales.</p>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
$contenido = ob_get_clean();
include __DIR__ . '/../../../admin/plantilla.php';
?>

