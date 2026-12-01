<?php
require_once __DIR__ . '/../../../config/db.php';
$placa = trim($_GET['placa'] ?? '');
$cedula = trim($_GET['cedula'] ?? '');
$f1 = trim($_GET['f1'] ?? '');
$f2 = trim($_GET['f2'] ?? '');
$isExport = (($_GET['export'] ?? '') === 'excel');
$limit = $isExport ? 10000 : 500;

$where = []; $params = [];
if ($placa!==''){ $where[]='pm.placa LIKE ?'; $params[]='%'.$placa.'%'; }
if ($cedula!==''){ $where[]='pm.cedula LIKE ?'; $params[]='%'.$cedula.'%'; }
if ($f1!==''&&$f2!==''){ $where[]='pm.fecha_accion BETWEEN ? AND ?'; $params[]=$f1.' 00:00:00'; $params[]=$f2.' 23:59:59'; }
elseif ($f1!==''){ $where[]='pm.fecha_accion >= ?'; $params[]=$f1.' 00:00:00'; }
elseif ($f2!==''){ $where[]='pm.fecha_accion <= ?'; $params[]=$f2.' 23:59:59'; }
$whereSql = $where?('WHERE '.implode(' AND ',$where)) : '';

$sql = "SELECT pm.id_mov, pm.fecha_accion, pm.placa, pm.cedula, pm.accion, pm.descripcion, pm.estatus, pm.num_doc,
               pl.estatus estatus_actual, pl.fecha fecha_estatus
        FROM placas_movimientos pm
        LEFT JOIN placas_master pl ON pl.placa = pm.placa
        $whereSql
        ORDER BY pm.fecha_accion DESC, pm.id_mov DESC
        LIMIT $limit";
$st=$pdo->prepare($sql); $st->execute($params); $rows=$st->fetchAll();
if ($isExport){ header('Content-Type: application/vnd.ms-excel; charset=utf-8'); header('Content-Disposition: attachment; filename="placas_'.date('Ymd_His').'.xls"'); echo "<meta charset='utf-8'><table border='1'>"; echo '<tr><th>Fecha</th><th>Placa</th><th>Cédula</th><th>Acción</th><th>Descripción</th><th>Estatus</th><th>Documento</th><th>Estatus Actual</th><th>Fecha Estatus</th></tr>'; foreach($rows as $r){ echo '<tr>'; foreach(['fecha_accion','placa','cedula','accion','descripcion','estatus','num_doc','estatus_actual','fecha_estatus'] as $k){ echo '<td>'.htmlspecialchars($r[$k] ?? '').'</td>'; } echo '</tr>'; } echo '</table>'; exit; }
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reporte: Placas</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}header{background:#0b5ed7;color:#fff;padding:16px 20px}.wrap{max-width:1200px;margin:0 auto;padding:20px}table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}th{background:#f0f2f5;font-weight:600}form{display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto auto;gap:8px;align-items:end;margin:16px 0}label{font-size:.85em;color:#374151}input,select{padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px}</style>
</head><body>
<header><div class="wrap"><h1>Reporte: Placas</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#fff;text-decoration:none">Ir a Consultas de Personal</a></div></div></header>
<div class="wrap">
<form method="get">
  <div><label>Placa</label><input type="text" name="placa" value="<?=htmlspecialchars($placa)?>"></div>
  <div><label>Cédula</label><input type="text" name="cedula" value="<?=htmlspecialchars($cedula)?>"></div>
  <div><label>Desde</label><input type="date" name="f1" value="<?=htmlspecialchars($f1)?>"></div>
  <div><label>Hasta</label><input type="date" name="f2" value="<?=htmlspecialchars($f2)?>"></div>
  <div><button type="submit">Buscar</button></div>
  <div><button type="submit" name="export" value="excel">Exportar Excel</button></div>
</form>
<table>
  <thead><tr><th>Fecha</th><th>Placa</th><th>Cédula</th><th>Acción</th><th>Descripción</th><th>Estatus</th><th>Documento</th><th>Estatus Actual</th><th>Fecha Estatus</th></tr></thead>
  <tbody>
    <?php if(!$rows): ?><tr><td colspan="9" class="muted">Sin resultados.</td></tr><?php else: foreach($rows as $r): ?>
    <tr>
      <td><?=htmlspecialchars($r['fecha_accion'] ?? '')?></td>
      <td><?=htmlspecialchars($r['placa'] ?? '')?></td>
      <td><?=htmlspecialchars($r['cedula'] ?? '')?></td>
      <td><?=htmlspecialchars($r['accion'] ?? '')?></td>
      <td><?=htmlspecialchars($r['descripcion'] ?? '')?></td>
      <td><?=htmlspecialchars($r['estatus'] ?? '')?></td>
      <td><?=htmlspecialchars($r['num_doc'] ?? '')?></td>
      <td><?=htmlspecialchars($r['estatus_actual'] ?? '')?></td>
      <td><?=htmlspecialchars($r['fecha_estatus'] ?? '')?></td>
    </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
</div>
</body></html>

