<?php
require_once __DIR__ . '/../../../config/db.php';
$q = trim($_GET['q'] ?? ''); // nombre_puesto
$estado = trim($_GET['estado'] ?? '');
$plan = trim($_GET['plan'] ?? '');
$codigo = trim($_GET['codigo'] ?? '');
$isExport = (($_GET['export'] ?? '') === 'excel');
$limit = $isExport ? 10000 : 500;

$where=[]; $params=[];
if ($q!==''){ $where[]='nombre_puesto LIKE ?'; $params[]='%'.$q.'%'; }
if ($estado!==''){ $where[]='estado = ?'; $params[]=$estado; }
if ($plan!==''){ $where[]='plan = ?'; $params[]=(double)$plan; }
if ($codigo!==''){ $where[]='cargo_codigo = ?'; $params[]=(int)$codigo; }
$whereSql = $where?('WHERE '.implode(' AND ',$where)) : '';
$sql = "SELECT id, cargo_codigo, estado, plan, nombre_puesto, sueldo1, mes1, sueldo2, mes2, sueldo3, mes3, sueldo4, mes4, bruto FROM vacantes $whereSql ORDER BY plan DESC, id DESC LIMIT $limit";
$st=$pdo->prepare($sql); $st->execute($params); $rows=$st->fetchAll();
if ($isExport){ header('Content-Type: application/vnd.ms-excel; charset=utf-8'); header('Content-Disposition: attachment; filename="vacantes_'.date('Ymd_His').'.xls"'); echo "<meta charset='utf-8'><table border='1'>"; echo '<tr><th>ID</th><th>Código</th><th>Estado</th><th>Plan</th><th>Puesto</th><th>Sueldo1</th><th>Mes1</th><th>Sueldo2</th><th>Mes2</th><th>Sueldo3</th><th>Mes3</th><th>Sueldo4</th><th>Mes4</th><th>Bruto</th></tr>'; foreach($rows as $r){ echo '<tr>'; foreach(['id','cargo_codigo','estado','plan','nombre_puesto','sueldo1','mes1','sueldo2','mes2','sueldo3','mes3','sueldo4','mes4','bruto'] as $k){ echo '<td>'.htmlspecialchars($r[$k] ?? '').'</td>'; } echo '</tr>'; } echo '</table>'; exit; }
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reporte: Vacantes</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}header{background:#0b5ed7;color:#fff;padding:16px 20px}.wrap{max-width:1200px;margin:0 auto;padding:20px}table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}th{background:#f0f2f5;font-weight:600}form{display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto auto;gap:8px;align-items:end;margin:16px 0}label{font-size:.85em;color:#374151}input,select{padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px}</style>
</head><body>
<header><div class="wrap"><h1>Reporte: Vacantes</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#fff;text-decoration:none">Ir a Consultas de Personal</a></div></div></header>
<div class="wrap">
<form method="get">
  <div><label>Puesto</label><input type="text" name="q" value="<?=htmlspecialchars($q)?>" placeholder="Nombre del puesto"></div>
  <div><label>Código</label><input type="number" name="codigo" value="<?=htmlspecialchars($codigo)?>"></div>
  <div><label>Plan</label><input type="number" name="plan" value="<?=htmlspecialchars($plan)?>"></div>
  <div><label>Estado</label><select name="estado"><option value="">Todos</option><?php foreach(['ABIERTA','CERRADA'] as $e): ?><option value="<?=$e?>" <?=($estado===$e)?'selected':''?>><?=$e?></option><?php endforeach; ?></select></div>
  <div><button type="submit">Buscar</button></div>
  <div><button type="submit" name="export" value="excel">Exportar Excel</button></div>
</form>
<table>
  <thead><tr><th>ID</th><th>Código</th><th>Estado</th><th>Plan</th><th>Puesto</th><th>Sueldo1</th><th>Mes1</th><th>Sueldo2</th><th>Mes2</th><th>Sueldo3</th><th>Mes3</th><th>Sueldo4</th><th>Mes4</th><th>Bruto</th></tr></thead>
  <tbody>
    <?php if(!$rows): ?><tr><td colspan="14" class="muted">Sin resultados.</td></tr><?php else: foreach($rows as $r): ?>
    <tr>
      <td><?=htmlspecialchars($r['id'])?></td>
      <td><?=htmlspecialchars($r['cargo_codigo'])?></td>
      <td><?=htmlspecialchars($r['estado'])?></td>
      <td><?=htmlspecialchars($r['plan'])?></td>
      <td><?=htmlspecialchars($r['nombre_puesto'])?></td>
      <td><?=htmlspecialchars($r['sueldo1'])?></td>
      <td><?=htmlspecialchars($r['mes1'])?></td>
      <td><?=htmlspecialchars($r['sueldo2'])?></td>
      <td><?=htmlspecialchars($r['mes2'])?></td>
      <td><?=htmlspecialchars($r['sueldo3'])?></td>
      <td><?=htmlspecialchars($r['mes3'])?></td>
      <td><?=htmlspecialchars($r['sueldo4'])?></td>
      <td><?=htmlspecialchars($r['mes4'])?></td>
      <td><?=htmlspecialchars($r['bruto'])?></td>
    </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
</div>
</body></html>

