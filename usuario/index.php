<?php
include __DIR__ . '/../includes/check_auth.php';
require_once __DIR__ . '/../db.php';

if (($_SESSION['usuario_rol'] ?? '') !== 'usuario') {
    header("Location: ../login.php");
    exit;
}

$uid = (int)($_SESSION['usuario_id'] ?? 0);

// Contadores por estado
$cont = ['pendiente'=>0,'en_proceso'=>0,'completada'=>0,'rechazada'=>0];
$stmt = $conn->prepare("SELECT estado, COUNT(*) c FROM solicitudes_certificaciones WHERE usuario_id=? GROUP BY estado");
$stmt->bind_param('i', $uid);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $e = strtolower($row['estado']);
    if (isset($cont[$e])) $cont[$e] = (int)$row['c'];
}
$stmt->close();

// Últimas 5
$stmt = $conn->prepare("SELECT id, tipo_certificacion, estado, fecha_solicitud, fecha_respuesta, archivo_pdf
                        FROM solicitudes_certificaciones
                        WHERE usuario_id=?
                        ORDER BY fecha_solicitud DESC
                        LIMIT 5");
$stmt->bind_param('i', $uid);
$stmt->execute();
$ultimas = $stmt->get_result();

include __DIR__ . '/../header.php';
?>
<div class="container my-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="mb-0">Bienvenido(a), <?= htmlspecialchars($_SESSION['usuario_nombre'] ?? '') ?></h3>
    <div class="btn-group">
      <a class="btn btn-primary" href="/rendicion_cuentas/recursos_humanos/modulos/certificaciones/index.php">
        <i class="fa-solid fa-file-circle-plus"></i> Nueva Solicitud
      </a>
      <a class="btn btn-outline-primary" href="/rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php">
        <i class="fa-solid fa-list"></i> Mis Certificaciones
      </a>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="card shadow-sm">
        <div class="card-body text-center">
          <div class="text-muted">Pendientes</div>
          <div class="fs-4 fw-bold"><?= $cont['pendiente'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card shadow-sm">
        <div class="card-body text-center">
          <div class="text-muted">En Proceso</div>
          <div class="fs-4 fw-bold"><?= $cont['en_proceso'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card shadow-sm">
        <div class="card-body text-center">
          <div class="text-muted">Completadas</div>
          <div class="fs-4 fw-bold"><?= $cont['completada'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card shadow-sm">
        <div class="card-body text-center">
          <div class="text-muted">Rechazadas</div>
          <div class="fs-4 fw-bold"><?= $cont['rechazada'] ?></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-header bg-primary text-white">
      <i class="fa-solid fa-clock-rotate-left"></i> Últimas solicitudes
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-striped align-middle mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Tipo</th>
              <th>Estado</th>
              <th>Fecha Solicitud</th>
              <th>Fecha Respuesta</th>
              <th>PDF</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($ultimas && $ultimas->num_rows > 0): $n=1; while ($r = $ultimas->fetch_assoc()): ?>
              <tr>
                <td><?= $n++ ?></td>
                <td><?= htmlspecialchars($r['tipo_certificacion']) ?></td>
                <td>
                  <?php
                    $badge='secondary';
                    switch ($r['estado']) {
                      case 'pendiente': $badge='warning'; break;
                      case 'en_proceso': $badge='info'; break;
                      case 'completada': $badge='success'; break;
                      case 'rechazada': $badge='danger'; break;
                    }
                  ?>
                  <span class="badge bg-<?= $badge ?>"><?= strtoupper($r['estado']) ?></span>
                </td>
                <td><?= htmlspecialchars($r['fecha_solicitud']) ?></td>
                <td><?= htmlspecialchars($r['fecha_respuesta'] ?? '') ?: '—' ?></td>
                <td>
                  <?php if (!empty($r['archivo_pdf'])): ?>
                    <a class="btn btn-sm btn-outline-secondary" target="_blank"
                       href="/rendicion_cuentas/<?= htmlspecialchars($r['archivo_pdf']) ?>">
                      <i class="fa-solid fa-file-pdf"></i> Ver
                    </a>
                  <?php else: ?>
                    <span class="text-muted">N/D</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endwhile; else: ?>
              <tr><td colspan="6" class="text-center text-muted p-3">Sin registros recientes.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../footer.php'; ?>
