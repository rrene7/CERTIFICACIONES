<?php
require_once __DIR__ . '/../../../config/db.php';
$q = trim($_GET['q'] ?? ''); // tipo/estados
$estado = trim($_GET['estado'] ?? '');
$f1 = trim($_GET['f1'] ?? '');
$f2 = trim($_GET['f2'] ?? '');
$isExport = (($_GET['export'] ?? '') === 'excel');
$limit = $isExport ? 10000 : 300;

$where = []; $params = [];
if ($q!==''){ $where[]='(tipo_certificacion LIKE ? OR estado_laboral LIKE ? OR estado_funcional LIKE ?)'; for($i=0;$i<3;$i++) $params[]='%'.$q.'%'; }
if ($estado!==''){ $where[]='estado = ?'; $params[]=$estado; }
if ($f1!==''&&$f2!==''){ $where[]='fecha_solicitud BETWEEN ? AND ?'; $params[]=$f1.' 00:00:00'; $params[]=$f2.' 23:59:59'; }
elseif ($f1!==''){ $where[]='fecha_solicitud >= ?'; $params[]=$f1.' 00:00:00'; }
elseif ($f2!==''){ $where[]='fecha_solicitud <= ?'; $params[]=$f2.' 23:59:59'; }
$whereSql = $where?('WHERE '.implode(' AND ',$where)) : '';

$sql = "SELECT id, usuario_id, tipo_certificacion, estado_laboral, estado_funcional, estado,
               fecha_solicitud, fecha_respuesta, archivo_solicitud, archivo_pdf
        FROM solicitudes_certificaciones
        $whereSql
        ORDER BY fecha_solicitud DESC, id DESC
        LIMIT $limit";
$st=$pdo->prepare($sql); $st->execute($params); $rows=$st->fetchAll();
if ($isExport){ header('Content-Type: application/vnd.ms-excel; charset=utf-8'); header('Content-Disposition: attachment; filename="certificaciones_'.date('Ymd_His').'.xls"'); echo "<meta charset='utf-8'><table border='1'>"; echo '<tr><th>ID</th><th>Usuario</th><th>Tipo</th><th>Estado Lab.</th><th>Estado Func.</th><th>Estado</th><th>Fecha Solicitud</th><th>Fecha Respuesta</th><th>Archivo Solicitud</th><th>Archivo PDF</th></tr>'; foreach($rows as $r){ echo '<tr>'; foreach(['id','usuario_id','tipo_certificacion','estado_laboral','estado_funcional','estado','fecha_solicitud','fecha_respuesta','archivo_solicitud','archivo_pdf'] as $k){ echo '<td>'.htmlspecialchars($r[$k] ?? '').'</td>'; } echo '</tr>'; } echo '</table>'; exit; }
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reporte: Certificaciones</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}header{background:#0b5ed7;color:#fff;padding:16px 20px}.wrap{max-width:1200px;margin:0 auto;padding:20px}table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}th{background:#f0f2f5;font-weight:600}form{display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto auto;gap:8px;align-items:end;margin:16px 0}label{font-size:.85em;color:#374151}input,select{padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px}</style>
</head><body>
<header><div class="wrap"><h1>Reporte: Certificaciones</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#fff;text-decoration:none">Ir a Consultas de Personal</a></div></div></header>
<div class="wrap">
<form method="get">
  <div><label>Buscar</label><input type="text" name="q" value="<?=htmlspecialchars($q)?>" placeholder="Tipo/Estados"></div>
  <div><label>Desde</label><input type="date" name="f1" value="<?=htmlspecialchars($f1)?>"></div>
  <div><label>Hasta</label><input type="date" name="f2" value="<?=htmlspecialchars($f2)?>"></div>
  <div><label>Estado</label><select name="estado"><option value="">Todos</option><?php foreach(['pendiente','en_proceso','completada','rechazada'] as $e): ?><option value="<?=$e?>" <?=($estado===$e)?'selected':''?>><?=htmlspecialchars($e)?></option><?php endforeach; ?></select></div>
  <div><button type="submit">Buscar</button></div>
  <div><button type="submit" name="export" value="excel">Exportar Excel</button></div>
</form>
<table>
  <thead><tr><th>ID</th><th>Usuario</th><th>Tipo</th><th>Estado Lab.</th><th>Estado Func.</th><th>Estado</th><th>Fecha Solicitud</th><th>Fecha Respuesta</th><th>Archivo Solicitud</th><th>Archivo PDF</th></tr></thead>
  <tbody>
    <?php if(!$rows): ?><tr><td colspan="10" class="muted">Sin resultados.</td></tr><?php else: foreach($rows as $r): ?>
    <tr>
      <td><?=htmlspecialchars($r['id'])?></td>
      <td><?=htmlspecialchars($r['usuario_id'])?></td>
      <td><?=htmlspecialchars($r['tipo_certificacion'])?></td>
      <td><?=htmlspecialchars($r['estado_laboral'])?></td>
      <td><?=htmlspecialchars($r['estado_funcional'])?></td>
      <td><?=htmlspecialchars($r['estado'])?></td>
      <td><?=htmlspecialchars($r['fecha_solicitud'])?></td>
      <td><?=htmlspecialchars($r['fecha_respuesta'])?></td>
      <td><?php if($r['archivo_solicitud']): ?><a href="/<?=htmlspecialchars($r['archivo_solicitud'])?>" target="_blank">Ver</a><?php endif; ?></td>
      <td><?php if($r['archivo_pdf']): ?><a href="/<?=htmlspecialchars($r['archivo_pdf'])?>" target="_blank">Ver</a><?php endif; ?></td>
    </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
</div>
</body></html>

