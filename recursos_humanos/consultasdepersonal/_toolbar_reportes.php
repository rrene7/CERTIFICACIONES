<?php
// Ruta base de los reportes (URL absoluta)
$baseReports = '/rendicion_cuentas/recursos_humanos/consultasdepersonal/reportes';

$q        = $_GET['q']        ?? '';
$rango_id = $_GET['rango_id'] ?? '';
$zona_id  = $_GET['zona_id']  ?? '';

// ---------------- Acciones ----------------
$accParams = [];
if ($q !== '')        $accParams['q']        = $q;
if ($rango_id !== '') $accParams['rango_id'] = $rango_id;
if ($zona_id !== '')  $accParams['zona_id']  = $zona_id;

$accionesUrl = $baseReports.'/acciones.php'.($accParams ? ('?'.http_build_query($accParams)) : '');

// ---------------- Estado de Fuerza ----------------
$efParams = [];
if ($rango_id !== '') $efParams['rango_id'] = $rango_id;
if ($zona_id  !== '') $efParams['zona_id']  = $zona_id;

$estadoUrl = $baseReports.'/estado_fuerza.php'.($efParams ? ('?'.http_build_query($efParams)) : '');

// ---------------- Resto de módulos ----------------
$vacUrl   = $baseReports.'/vacaciones.php';
$evalUrl  = $baseReports.'/evaluaciones.php';
$sanUrl   = $baseReports.'/sanciones.php';
$certUrl  = $baseReports.'/certificaciones.php';
$plaUrl   = $baseReports.'/placas.php';
$vacanUrl = $baseReports.'/vacantes.php';
?>
<div class="noprint" style="display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin:8px 0">
  <a href="<?= htmlspecialchars($accionesUrl) ?>" style="padding:8px 12px;border-radius:6px;background:#0b5ed7;color:#fff;text-decoration:none">Acciones</a>
  <a href="<?= htmlspecialchars($estadoUrl) ?>"   style="padding:8px 12px;border-radius:6px;background:#334155;color:#fff;text-decoration:none">Estado de Fuerza</a>
  <a href="<?= htmlspecialchars($vacUrl) ?>"      style="padding:8px 12px;border-radius:6px;background:#475569;color:#fff;text-decoration:none">Vacaciones</a>
  <a href="<?= htmlspecialchars($evalUrl) ?>"     style="padding:8px 12px;border-radius:6px;background:#64748b;color:#fff;text-decoration:none">Evaluaciones</a>
  <a href="<?= htmlspecialchars($sanUrl) ?>"      style="padding:8px 12px;border-radius:6px;background:#6b7280;color:#fff;text-decoration:none">Sanciones</a>
  <a href="<?= htmlspecialchars($certUrl) ?>"     style="padding:8px 12px;border-radius:6px;background:#7c3aed;color:#fff;text-decoration:none">Certificaciones</a>
  <a href="<?= htmlspecialchars($plaUrl) ?>"      style="padding:8px 12px;border-radius:6px;background:#0ea5e9;color:#fff;text-decoration:none">Placas</a>
  <a href="<?= htmlspecialchars($vacanUrl) ?>"    style="padding:8px 12px;border-radius:6px;background:#16a34a;color:#fff;text-decoration:none">Vacantes</a>
</div>


