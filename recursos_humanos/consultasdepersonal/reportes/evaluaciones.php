<?php
require_once __DIR__ . '/../../../config/db.php';
$q = trim($_GET['q'] ?? '');
$rango_id = trim($_GET['rango_id'] ?? '');
$zona_id = trim($_GET['zona_id'] ?? '');
$f1 = trim($_GET['f1'] ?? '');
$f2 = trim($_GET['f2'] ?? '');
$min_ex = trim($_GET['min_ex'] ?? '');
$min_ca = trim($_GET['min_ca'] ?? '');
$isExport = (($_GET['export'] ?? '') === 'excel');
$limit = $isExport ? 10000 : 300;

$rangos = $pdo->query("SELECT id, nombre FROM cat_rangos ORDER BY COALESCE(orden,999), nombre")->fetchAll();
$zonas  = $pdo->query("SELECT id, nombre FROM cat_zonas WHERE activo=1 ORDER BY nombre")->fetchAll();

$where = []; $params = [];
if ($q!==''){ $where[]='(e.cedula LIKE ? OR e.nombre LIKE ? OR e.apellido LIKE ? OR e.nemp LIKE ?)'; for($i=0;$i<4;$i++) $params[]='%'.$q.'%'; }
if ($f1!==''&&$f2!==''){ $where[]='ev.fecha BETWEEN ? AND ?'; $params[]=$f1.' 00:00:00'; $params[]=$f2.' 23:59:59'; }
elseif ($f1!==''){ $where[]='ev.fecha >= ?'; $params[]=$f1.' 00:00:00'; }
elseif ($f2!==''){ $where[]='ev.fecha <= ?'; $params[]=$f2.' 23:59:59'; }
if ($zona_id!==''){ $where[]='cz.id = ?'; $params[]=(int)$zona_id; }
if ($rango_id!==''){ $where[]='cr.id = ?'; $params[]=(int)$rango_id; }
if ($min_ex!==''){ $where[]='ev.examen_final >= ?'; $params[]=(float)$min_ex; }
if ($min_ca!==''){ $where[]='ev.calificacion_anual >= ?'; $params[]=(float)$min_ca; }
$whereSql = $where?('WHERE '.implode(' AND ',$where)) : '';

$sql = "SELECT ev.id_eval, ev.fecha, e.id_empleado, e.cedula, e.nemp, CONCAT(COALESCE(e.nombre,''),' ',COALESCE(e.apellido,'')) nombre,
               cz.nombre zona, cu.nombre unidad, cr.nombre rango,
               ev.examen_final, ev.calificacion_anual, ev.puntos_merito
        FROM evaluaciones ev
        LEFT JOIN empleados e ON e.id_empleado = ev.empleado_id
        LEFT JOIN cat_unidades cu ON cu.id = ev.unidad_id
        LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
        LEFT JOIN cat_rangos cr ON cr.id = ev.rango_id
        $whereSql
        ORDER BY ev.fecha DESC, ev.id_eval DESC
        LIMIT $limit";
$st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();

if ($isExport){ header('Content-Type: application/vnd.ms-excel; charset=utf-8'); header('Content-Disposition: attachment; filename="evaluaciones_'.date('Ymd_His').'.xls"'); echo "<meta charset='utf-8'><table border='1'>"; echo '<tr><th>Fecha</th><th>Cédula</th><th>NEMP</th><th>Nombre</th><th>Zona</th><th>Unidad</th><th>Rango</th><th>Examen</th><th>Calificación</th><th>Puntos Mérito</th></tr>'; foreach($rows as $r){ echo '<tr>'; foreach(['fecha','cedula','nemp','nombre','zona','unidad','rango','examen_final','calificacion_anual','puntos_merito'] as $k){ echo '<td>'.htmlspecialchars($r[$k] ?? '').'</td>'; } echo '</tr>'; } echo '</table>'; exit; }
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reporte: Evaluaciones</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}header{background:#0b5ed7;color:#fff;padding:16px 20px}.wrap{max-width:1200px;margin:0 auto;padding:20px}table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}th{background:#f0f2f5;font-weight:600}form{display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1fr 1fr auto auto;gap:8px;align-items:end;margin:16px 0}label{font-size:.85em;color:#374151}input,select{padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px}</style>
</head><body>
<header><div class="wrap"><h1>Reporte: Evaluaciones</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#fff;text-decoration:none">Ir a Consultas de Personal</a></div></div></header>
<div class="wrap">
<form method="get">
  <div><label>Búsqueda</label><input type="text" name="q" value="<?=htmlspecialchars($q)?>" placeholder="Cédula/NEMP/Nombre"></div>
  <div><label>Desde</label><input type="date" name="f1" value="<?=htmlspecialchars($f1)?>"></div>
  <div><label>Hasta</label><input type="date" name="f2" value="<?=htmlspecialchars($f2)?>"></div>
  <div><label>Zona</label><select name="zona_id"><option value="">Todas</option><?php foreach($zonas as $z): ?><option value="<?=$z['id']?>" <?=($zona_id!==''&&(int)$zona_id===(int)$z['id'])?'selected':''?>><?=htmlspecialchars($z['nombre'])?></option><?php endforeach; ?></select></div>
  <div><label>Rango</label><select name="rango_id"><option value="">Todos</option><?php foreach($rangos as $rg): ?><option value="<?=$rg['id']?>" <?=($rango_id!==''&&(int)$rango_id===(int)$rg['id'])?'selected':''?>><?=htmlspecialchars($rg['nombre'])?></option><?php endforeach; ?></select></div>
  <div><label>Min Examen</label><input type="number" step="0.01" name="min_ex" value="<?=htmlspecialchars($min_ex)?>"></div>
  <div><label>Min Calificación</label><input type="number" step="0.01" name="min_ca" value="<?=htmlspecialchars($min_ca)?>"></div>
  <div><button type="submit">Buscar</button></div>
  <div><button type="submit" name="export" value="excel">Exportar Excel</button></div>
</form>
<table>
  <thead><tr><th>Fecha</th><th>Cédula</th><th>NEMP</th><th>Nombre</th><th>Zona</th><th>Unidad</th><th>Rango</th><th>Examen</th><th>Calificación</th><th>Puntos Mérito</th></tr></thead>
  <tbody>
    <?php if(!$rows): ?><tr><td colspan="10" class="muted">Sin resultados.</td></tr><?php else: foreach($rows as $r): ?>
    <tr>
      <td><?=htmlspecialchars($r['fecha'] ?? '')?></td>
      <td><?=htmlspecialchars($r['cedula'] ?? '')?></td>
      <td><?=htmlspecialchars($r['nemp'] ?? '')?></td>
      <td><?=htmlspecialchars($r['nombre'] ?? '')?></td>
      <td><?=htmlspecialchars($r['zona'] ?? '')?></td>
      <td><?=htmlspecialchars($r['unidad'] ?? '')?></td>
      <td><?=htmlspecialchars($r['rango'] ?? '')?></td>
      <td><?=htmlspecialchars($r['examen_final'] ?? '')?></td>
      <td><?=htmlspecialchars($r['calificacion_anual'] ?? '')?></td>
      <td><?=htmlspecialchars($r['puntos_merito'] ?? '')?></td>
    </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
</div>
</body></html>

