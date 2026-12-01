<?php
// recursos_humanos/certificaciones.php

require_once __DIR__ . '/../includes/check_auth.php';

// PERMISOS: gestiÃ³n (admin, rrhh, direccion, analista)
if (!in_array(strtolower(trim($_SESSION['usuario_rol'] ?? '')), ['admin','rrhh','direccion','analista'])) {
    header('Location: /rendicion_cuentas/login.php');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auditoria.php';
require_once __DIR__ . '/../includes/email.php';

$rol = $_SESSION['usuario_rol'] ?? '';
$rol_norm = strtolower(trim($rol));
// Helpers
function flash($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}
function show_flash() {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        $cls = $f['type'] === 'ok' ? 'success' : 'danger';
        echo '<div class="alert alert-'.$cls.'">'.$f['msg'].'</div>';
    }
}

function notificar_usuario($email, $asunto, $mensaje) {
    $fromAddress = 'no-reply@localhost';
    $fromName    = 'Recursos Humanos';
    $headers = [
        'From' => $fromName . ' <' . $fromAddress . '>'
    ];
    return enviar_correo($email, $asunto, $mensaje, $headers);
}

// ACCIONES
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('CSRF token invÃ¡lido');
    }

    if (isset($_POST['accion']) && $_POST['accion'] === 'actualizar_estado') {
        $id     = intval($_POST['id'] ?? 0);
        $estado = $_POST['estado'] ?? 'pendiente';

        if (!in_array($estado, ['pendiente','en_proceso','completada'])) {
            flash('err','Estado invÃ¡lido.');
            header("Location: certificaciones.php");
            exit;
        }

        if ($rol_norm === 'analista' && $estado === 'completada') {
            flash('err','Sin permiso para completar (Analista).');
            header("Location: certificaciones.php");
            exit;
        }

        if ($estado === 'completada') {
            $stmt = $conn->prepare("UPDATE solicitudes_certificaciones SET estado=?, fecha_respuesta=NOW() WHERE id=?");
        } else {
            $stmt = $conn->prepare("UPDATE solicitudes_certificaciones SET estado=? WHERE id=?");
        }
        $stmt->bind_param("si", $estado, $id);
        $stmt->execute();
        @auditar($conn, (int)($_SESSION['usuario_id'] ?? 0), 'actualizar_estado', 'solicitudes_certificaciones', $id, json_encode(['estado'=>$estado]));
        flash($stmt->affected_rows ? 'ok' : 'err', $stmt->affected_rows ? 'Estado actualizado.' : 'No se pudo actualizar el estado.');
        header("Location: certificaciones.php");
        exit;
    }

    if (isset($_POST['accion']) && $_POST['accion'] === 'subir_pdf') {
        $id        = intval($_POST['id'] ?? 0);
        $notificar = isset($_POST['notificar']) ? 1 : 0;

        if (!in_array($rol, ['admin','direccion'])) {
            flash('err','Sin permiso para subir PDF.');
            header("Location: certificaciones.php");
            exit;
        }

        if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
            flash('err','Archivo no vÃ¡lido.');
            header("Location: certificaciones.php");
            exit;
        }

        $finfo = pathinfo($_FILES['pdf']['name']);
        if (strtolower($finfo['extension'] ?? '') !== 'pdf') {
            flash('err','Solo se permite PDF.');
            header("Location: certificaciones.php");
            exit;
        }

        if ($_FILES['pdf']['size'] > 10 * 1024 * 1024) {
            flash('err','PDF excede 10MB.');
            header("Location: certificaciones.php");
            exit;
        }

        $destDir = __DIR__ . '/../uploads/certificaciones';
        if (!is_dir($destDir)) { @mkdir($destDir, 0775, true); }

        $nombreFinal = 'cert_'.$id.'_'.date('Ymd_His').'.pdf';
        $destAbs     = $destDir . '/' . $nombreFinal;
        $destRel     = 'uploads/certificaciones/' . $nombreFinal;

        if (!move_uploaded_file($_FILES['pdf']['tmp_name'], $destAbs)) {
            flash('err','Error al mover archivo.');
            header("Location: certificaciones.php");
            exit;
        }

        $stmt = $conn->prepare("UPDATE solicitudes_certificaciones SET archivo_pdf=?, estado='completada', fecha_respuesta=NOW() WHERE id=?");
        $stmt->bind_param("si", $destRel, $id);
        $stmt->execute();
        @auditar($conn, (int)($_SESSION['usuario_id'] ?? 0), 'subir_pdf', 'solicitudes_certificaciones', $id, json_encode(['archivo_pdf'=>$destRel]));

        if ($notificar) {
            $q = $conn->prepare("SELECT u.email, u.nombre, u.notifica_email, s.tipo_certificacion AS tipo FROM solicitudes_certificaciones s JOIN usuarios u ON u.id=s.usuario_id WHERE s.id=? LIMIT 1");
            $q->bind_param("i", $id);
            $q->execute();
            $info = $q->get_result()->fetch_assoc();
            if ($info && (int)($info['notifica_email'] ?? 1) === 1) {
                $asunto = "Su certificaciÃ³n estÃ¡ lista";
                $cuerpo = "Estimado/a {$info['nombre']},\n\nSu certificaciÃ³n ({$info['tipo']}) estÃ¡ disponible.\nIngrese al sistema para descargarla.\n\nAtentamente,\nRecursos Humanos";
                notificar_usuario($info['email'], $asunto, $cuerpo);
            }
        }

        flash('ok','PDF subido y solicitud completada.');
        header("Location: certificaciones.php");
        exit;
    }

    // Rechazar con motivo (solo admin/direccion)
    if (isset($_POST['accion']) && $_POST['accion'] === 'rechazar') {
        if (!in_array($rol, ['admin','direccion'], true)) {
            flash('err','Sin permiso para rechazar.');
            header('Location: certificaciones.php');
            exit;
        }
        $id     = intval($_POST['id'] ?? 0);
        $motivo = trim($_POST['motivo'] ?? '');
        if ($id <= 0 || $motivo === '') {
            flash('err','Motivo requerido.');
            header('Location: certificaciones.php');
            exit;
        }
        $stmt = $conn->prepare("UPDATE solicitudes_certificaciones SET estado='rechazada', motivo=?, fecha_respuesta=NOW() WHERE id=?");
        $stmt->bind_param('si', $motivo, $id);
        $stmt->execute();
        @auditar($conn, (int)($_SESSION['usuario_id'] ?? 0), 'rechazar', 'solicitudes_certificaciones', $id, json_encode(['motivo'=>$motivo]));

        // Notificación interna y correo
        $q = $conn->prepare("SELECT u.email, u.nombre, u.notifica_email, s.tipo_certificacion AS tipo FROM solicitudes_certificaciones s JOIN usuarios u ON u.id=s.usuario_id WHERE s.id=? LIMIT 1");
        $q->bind_param('i', $id);
        $q->execute();
        if ($info = $q->get_result()->fetch_assoc()) {
            // correo
            if ((int)($info['notifica_email'] ?? 1) === 1) {
                $asunto = 'Su solicitud fue rechazada';
                $cuerpo = "Estimado/a {$info['nombre']},\n\nSu solicitud ({$info['tipo']}) fue rechazada.\nMotivo: {$motivo}\n\nAtentamente,\nRecursos Humanos";
                @notificar_usuario($info['email'], $asunto, $cuerpo);
            }
        }

        flash('ok','Solicitud rechazada.');
        header('Location: certificaciones.php');
        exit;
    }
}

// CONSULTA
$sql = "
SELECT 
    s.id,
    s.tipo_certificacion AS tipo,
    s.estado_funcional,
    s.estado,
    s.archivo_pdf,
    s.fecha_solicitud,
    s.fecha_respuesta,
    s.motivo,
    u.nombre AS nombre_usuario,
    u.email
FROM solicitudes_certificaciones s
JOIN usuarios u ON u.id = s.usuario_id
ORDER BY CASE s.estado
    WHEN 'pendiente' THEN 1
    WHEN 'en_proceso' THEN 2
    WHEN 'completada' THEN 3
    WHEN 'rechazada' THEN 4
    ELSE 5
  END,
  s.fecha_solicitud DESC
";
$res = $conn->query($sql);
// EstadÃ­sticas por estado para mÃ©tricas rÃ¡pidas
$stats = ['pendiente'=>0,'en_proceso'=>0,'completada'=>0,'rechazada'=>0];
if ($st = $conn->query("SELECT estado, COUNT(*) c FROM solicitudes_certificaciones GROUP BY estado")) {
    while($r = $st->fetch_assoc()) { $e = $r['estado']; if (isset($stats[$e])) { $stats[$e] = (int)$r['c']; } }
}

include __DIR__ . '/../header.php';
?>
<?php
// Filtro rÃ¡pido por estado (opcional). Por defecto para Analista: 'pendiente'
$estadoAllowed = ['', 'pendiente','en_proceso','completada','rechazada'];
$estadoProvided = array_key_exists('estado', $_GET);
$estadoFilter = $_GET['estado'] ?? '';
if (!in_array($estadoFilter, $estadoAllowed, true)) { $estadoFilter = ''; }
if ($rol === 'analista' && !$estadoProvided) { $estadoFilter = 'pendiente'; }
?>




<div class="container mt-4">
    <style>
      .table thead th { position: sticky; top: 0; z-index: 1; }
    </style>



    
    <h3 class="mb-2"><i class="fa-solid fa-award me-1"></i> Certificaciones</h3>
    <?php show_flash(); ?>
    <?php
      // Indicadores SLA: promedio de respuesta (en días) y cantidad atendidas
      $slaAvgDays = null; $slaCount = 0;
      $estadoForSla = $estadoFilter ?? '';
      $sqlSla = "SELECT AVG(TIMESTAMPDIFF(HOUR, fecha_solicitud, fecha_respuesta)) AS avg_hours, COUNT(*) AS cnt
                 FROM solicitudes_certificaciones
                 WHERE fecha_respuesta IS NOT NULL";
      if (in_array($estadoForSla, ['completada','rechazada'], true)) {
          $stmtSla = $conn->prepare($sqlSla . " AND estado = ?");
          $stmtSla->bind_param('s', $estadoForSla);
          $stmtSla->execute();
          $slaRow = $stmtSla->get_result()->fetch_assoc();
      } else {
          $slaRow = $conn->query($sqlSla)->fetch_assoc();
      }
      if ($slaRow) {
          $avgHours = (float)($slaRow['avg_hours'] ?? 0);
          $slaCount = (int)($slaRow['cnt'] ?? 0);
          if ($avgHours > 0) { $slaAvgDays = round($avgHours/24, 1); }
      }
    ?>
    <div class="d-flex flex-wrap gap-2 mb-2">
      <span class="badge rounded-pill text-bg-info">Promedio respuesta: <?= $slaAvgDays !== null ? ($slaAvgDays.' días') : 'N/D' ?></span>
      <span class="badge rounded-pill text-bg-secondary">Atendidas: <?= (int)$slaCount ?></span>
    </div>
    <!-- Acciones / Filtros (botón de nueva solicitud removido; se gestiona desde el Panel) -->
    <form class="row g-2 mb-2 align-items-end" method="get">
      <div class="col-auto">
        <label class="form-label">Estado</label>
        <select name="estado" class="form-select form-select-sm">
          <?php $opts=[''=>'Todos','pendiente'=>'Pendiente','en_proceso'=>'En proceso','completada'=>'Completada','rechazada'=>'Rechazada']; foreach($opts as $k=>$v): ?>
            <option value="<?= $k ?>" <?= $estadoFilter===$k?'selected':'' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="fa-solid fa-filter"></i> Filtrar</button>
      </div>
      <div class="col-auto ms-auto d-flex gap-2">
        <?php $qs = http_build_query(['estado'=>$estadoFilter]); ?>
        <a href="export_certificaciones_csv.php?<?= $qs ?>" class="btn btn-sm btn-success">
          <i class="fa-solid fa-file-csv"></i> Exportar CSV
        </a>
        <a href="export_certificaciones_excel.php?<?= $qs ?>" class="btn btn-sm btn-success">
          <i class="fa-solid fa-file-excel"></i> Exportar Excel
        </a>
      </div>
    </form>
    <?php $qsBase = 'page=1'; ?>
    <div class="d-flex gap-2 flex-wrap mb-3">
      <a href="?estado=pendiente&<?= $qsBase ?>" class="badge rounded-pill text-bg-<?= ($estadoFilter==='pendiente')?'primary':'light' ?>">
        Pendientes <span class="ms-1 badge bg-secondary"><?php echo $stats['pendiente']; ?></span>
      </a>
      <a href="?estado=en_proceso&<?= $qsBase ?>" class="badge rounded-pill text-bg-<?= ($estadoFilter==='en_proceso')?'info':'light' ?>">
        En proceso <span class="ms-1 badge bg-secondary"><?php echo $stats['en_proceso']; ?></span>
      </a>
      <a href="?estado=completada&<?= $qsBase ?>" class="badge rounded-pill text-bg-<?= ($estadoFilter==='completada')?'success':'light' ?>">
        Completadas <span class="ms-1 badge bg-secondary"><?php echo $stats['completada']; ?></span>
      </a>
      <a href="?estado=rechazada&<?= $qsBase ?>" class="badge rounded-pill text-bg-<?= ($estadoFilter==='rechazada')?'danger':'light' ?>">
        Rechazadas <span class="ms-1 badge bg-secondary"><?php echo $stats['rechazada']; ?></span>
      </a>
      <a href="?<?= $qsBase ?>" class="badge rounded-pill text-bg-<?= ($estadoFilter==='')?'dark':'light' ?>">
        Todas
      </a>
    </div>

    <!-- Tabla -->
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <style>
              .dropdown-safe{ overflow: visible !important; }
              .card-body.p-0{ overflow: visible; }
              td .dropdown-menu{ z-index:1080; }
              /* Fuerza al menú a anclarse debajo y a la derecha del botón cuando usamos position-static */
              td .dropdown > .dropdown-menu{
                top: 100% !important;
                right: 0 !important;
                left: auto !important;
                transform: none !important;
                margin-top: 0;
              }
            </style>
            <div class="table-responsive dropdown-safe">
                <table class="table table-sm table-striped table-hover mb-0 align-middle">
                    <thead class="table-light border-bottom">
                        <tr>
                            <th>#</th>
                            <th>Usuario</th>
                            <th>Email</th>
                            <th>Tipo</th>
                            <th>Estado Funcional</th>
                            <th>Estado</th>
                            <th>PDF</th>
                            <th style="width:280px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($res && $res->num_rows > 0): ?>
                        <?php while($row = $res->fetch_assoc()): ?>
                            <?php $rowClass = ($row['estado']==='en_proceso') ? 'table-info' : ''; ?>
                            <?php if ($estadoFilter!=='' && $row['estado'] !== $estadoFilter) { continue; } ?>
                            <tr id="row_<?php echo (int)$row['id']; ?>" class="<?= $rowClass ?>">
                                <td><?php echo (int)$row['id']; ?></td>
                                <td><?php echo htmlspecialchars($row['nombre_usuario']); ?></td>
                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                <td><?php echo htmlspecialchars($row['tipo']); ?></td>
                                <td>
                                    <?php
                                      $ef = trim((string)($row['estado_funcional'] ?? ''));
                                      $efBadge = 'warning';
                                      if (strcasecmp($ef, 'Activo') === 0) { $efBadge = 'success'; }
                                      elseif (strcasecmp($ef, 'Inactivo') === 0) { $efBadge = 'secondary'; }
                                    ?>
                                    <span class="badge bg-<?php echo $efBadge; ?>"><?php echo htmlspecialchars($ef !== '' ? $ef : 'Pendiente'); ?></span>
                                </td>
                                <td>
                                <?php
  $estadoActual = trim((string)($row['estado'] ?? 'pendiente'));
  $badge = 'secondary';
  if (in_array($estadoActual, ['proceso','en_proceso'])) $badge = 'warning';
  if (in_array($estadoActual, ['completado','completada'])) $badge = 'success';
  if ($estadoActual === 'rechazada') $badge = 'danger';
  $idCert = isset($row['id_certificacion']) ? (int)$row['id_certificacion'] : (int)($row['id'] ?? 0);
  $pdfPath = (string)($row['pdf_path'] ?? ($row['archivo_pdf'] ?? ''));
  $hasPdf = $pdfPath !== '';
  $rolv = strtolower($_SESSION['usuario_rol'] ?? '');
 ?>
  <div class="d-inline-flex align-items-center gap-2">
    <span class="badge bg-<?php echo $badge; ?>"><?php echo strtoupper($estadoActual); ?></span>
    <div class="dropdown" style="position:relative">
      <button class="btn btn-sm btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static" data-bs-reference="parent" data-bs-boundary="viewport" aria-expanded="false" title="<?php echo ($estadoActual==='rechazada' && !empty($row['motivo'] ?? '')) ? htmlspecialchars($row['motivo']) : 'Cambiar estado'; ?>">Cambiar</button>
      <ul class="dropdown-menu dropdown-menu-end p-2">
      <li>
        <form method="post" class="m-0">
          <?= csrf_input(); ?>
          <input type="hidden" name="accion" value="actualizar_estado">
          <input type="hidden" name="id" value="<?php echo $idCert; ?>">
          <input type="hidden" name="estado" value="pendiente">
          <button type="submit" class="dropdown-item small py-1">Pendiente</button>
        </form>
      </li>
      <li>
        <form method="post" class="m-0">
          <?= csrf_input(); ?>
          <input type="hidden" name="accion" value="actualizar_estado">
          <input type="hidden" name="id" value="<?php echo $idCert; ?>">
          <input type="hidden" name="estado" value="en_proceso">
          <button type="submit" class="dropdown-item small py-1">En proceso</button>
        </form>
      </li>
      <li>
        <?php $puedeCompletar = $hasPdf && $rolv !== 'analista'; ?>
        <?php if ($puedeCompletar): ?>
          <form method="post" class="m-0">
            <?= csrf_input(); ?>
            <input type="hidden" name="accion" value="actualizar_estado">
            <input type="hidden" name="id" value="<?php echo $idCert; ?>">
            <input type="hidden" name="estado" value="completada">
            <button type="submit" class="dropdown-item small py-1">Completada</button>
          </form>
        <?php else: ?>
          <span class="dropdown-item small text-muted py-1">Completada (requiere PDF)</span>
        <?php endif; ?>
      </li>
    </ul>
  </div>
</div>
                                </td>
                                <td>
                                    <?php $pdfLink = $row['archivo_pdf'] ?? ($row['pdf_path'] ?? ''); ?>
                                    <?php if (!empty($pdfLink)): ?>
                                        <a href="/rendicion_cuentas/<?php echo htmlspecialchars($pdfLink); ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="fa-solid fa-file-pdf"></i> Ver PDF
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">Sin archivo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                                                        <!-- Acciones compactas --> <?php if (in_array(strtolower($_SESSION['usuario_rol'] ?? ''), ['rrhh','admin','direccion','analista'])): ?> <div class="dropdown" style="position:relative"> <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static" data-bs-boundary="viewport" data-bs-reference="parent" aria-expanded="false">Acciones</button> <ul class="dropdown-menu dropdown-menu-end"> <?php $gestionable = in_array($row['estado'], ['pendiente','proceso','en_proceso']); ?> <?php if ($gestionable && in_array(strtolower($_SESSION['usuario_rol'] ?? ''), ['admin','direccion'])): ?> <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#subir_<?php echo $row['id']; ?>"><i class="fa-solid fa-upload me-1"></i> Subir PDF</a></li> <li><a class="dropdown-item text-danger" href="#" data-bs-toggle="modal" data-bs-target="#rechazar_<?php echo $row['id']; ?>"><i class="fa-solid fa-ban me-1"></i> Rechazar</a></li> <?php else: ?> <li><span class="dropdown-item text-muted">Sin acciones</span></li> <?php endif; ?> </ul> </div>

                                      

                                      <?php if (in_array(strtolower($_SESSION['usuario_rol'] ?? ''), ['admin','direccion'])): ?>
                                      <!-- Modal Subir PDF -->
                                      <div class="modal fade" id="subir_<?php echo $row['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog"><div class="modal-content">
                                          <div class="modal-header"><h6 class="modal-title">Subir PDF</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                          <form class="mb-0" method="post" enctype="multipart/form-data">
                                            <?= csrf_input(); ?>
                                            <input type="hidden" name="accion" value="subir_pdf">
                                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                            <div class="modal-body">
                                              <input type="file" name="pdf" accept="application/pdf" class="form-control" required>
                                              <div class="form-check mt-2">
                                                <input class="form-check-input" type="checkbox" name="notificar" value="1" id="notif_<?php echo $row['id']; ?>" checked>
                                                <label class="form-check-label" for="notif_<?php echo $row['id']; ?>">Notificar al usuario</label>
                                              </div>
                                            </div>
                                            <div class="modal-footer">
                                              <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                                              <button type="submit" class="btn btn-success">Subir</button>
                                            </div>
                                          </form>
                                        </div></div>
                                      </div>

                                      <!-- Modal Rechazar con motivo -->
                                      <div class="modal fade" id="rechazar_<?php echo $row['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog"><div class="modal-content">
                                          <div class="modal-header"><h5 class="modal-title">Rechazar solicitud #<?php echo $row['id']; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                          <form method="post">
                                            <?= csrf_input(); ?>
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                            <div class="modal-body">
                                              <label class="form-label">Motivo</label>
                                              <textarea name="motivo" class="form-control" rows="3" required></textarea>
                                            </div>
                                            <div class="modal-footer">
                                              <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                                              <button type="submit" class="btn btn-danger">Rechazar</button>
                                            </div>
                                          </form>
                                        </div></div>
                                      </div>
                                      <?php endif; ?>
                                    <?php else: ?>
                                      <span class="text-muted">Sin acciones</span>
                                    <?php endif; ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="text-center p-4 text-muted">No hay solicitudes.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer text-end small text-muted">
            &Uacute;ltima actualizaci&oacute;n: <?php echo date('d/m/Y H:i'); ?>
        </div>
    </div>
</div>


<script>
// Resaltar fila por ?focus=ID
(function(){
  const params = new URLSearchParams(window.location.search);
  const id = params.get('focus');
  if(!id || !/^\d+$/.test(id)) return;
  const row = document.getElementById('row_'+id);
  if(!row) return;
  row.classList.add('table-warning');
  row.scrollIntoView({behavior:'smooth', block:'center'});
  setTimeout(()=>row.classList.remove('table-warning'), 3000);
})();
</script>
<?php include __DIR__ . '/../footer.php'; ?>






















