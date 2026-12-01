<?php
require_once __DIR__ . '/../../../config/db.php';
$q = trim($_GET['q'] ?? '');
$rango_id = trim($_GET['rango_id'] ?? '');
$zona_id = trim($_GET['zona_id'] ?? '');
$f1 = trim($_GET['f1'] ?? '');
$f2 = trim($_GET['f2'] ?? '');
$tipo = trim($_GET['tipo'] ?? 'tomadas'); // tomadas | pendientes
$isExport = (($_GET['export'] ?? '') === 'excel');
$limit = $isExport ? 10000 : 300;

$rangos = $pdo->query("SELECT id, nombre FROM cat_rangos ORDER BY COALESCE(orden,999), nombre")->fetchAll();
$zonas  = $pdo->query("SELECT id, nombre FROM cat_zonas WHERE activo=1 ORDER BY nombre")->fetchAll();

$codesTomadas = [ '05','18','19','36','37' ];
$codesPend = [ '10' ];
$codes = $tipo==='pendientes' ? $codesPend : $codesTomadas;
$in = implode(',', array_fill(0,count($codes),'?'));

$where = ["ca.codigo IN ($in)"]; $params = $codes;
if ($f1!=='' && $f2!==''){ $where[]='ap.fecha BETWEEN ? AND ?'; $params[]=$f1.' 00:00:00'; $params[]=$f2.' 23:59:59'; }
elseif ($f1!==''){ $where[]='ap.fecha >= ?'; $params[]=$f1.' 00:00:00'; }
elseif ($f2!==''){ $where[]='ap.fecha <= ?'; $params[]=$f2.' 23:59:59'; }
if ($q!==''){ $where[]='(e.cedula LIKE ? OR e.nombre LIKE ? OR e.apellido LIKE ? OR e.nemp LIKE ?)'; for($i=0;$i<4;$i++) $params[]='%'.$q.'%'; }
if ($rango_id!==''){ $where[]='(crd.id = ? OR cro.id = ?)'; $params[]=(int)$rango_id; $params[]=(int)$rango_id; }
if ($zona_id!==''){ $where[]='cz.id = ?'; $params[]=(int)$zona_id; }
$whereSql = 'WHERE '.implode(' AND ',$where);

$sql = "SELECT ap.id_accion, ap.fecha, ca.codigo, ca.nombre accion, ap.dias,
               e.id_empleado, e.cedula, e.nemp, CONCAT(COALESCE(e.nombre,''),' ',COALESCE(e.apellido,'')) nombre,
               cz.nombre zona, cu.nombre unidad,
               cro.nombre rango_origen, crd.nombre rango_destino,
               COALESCE(ap.decreto_numero, ap.acta_numero) ogd,
               ap.descripcion
        FROM acciones_personal ap
        JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
        LEFT JOIN empleados e ON e.id_empleado = ap.empleado_id
        LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
        LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
        LEFT JOIN cat_rangos cro ON cro.id = ap.rango_origen_id
        LEFT JOIN cat_rangos crd ON crd.id = ap.rango_destino_id
        $whereSql
        ORDER BY ap.fecha DESC, ap.id_accion DESC
        LIMIT $limit";
$st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();

if ($isExport) {
  header('Content-Type: application/vnd.ms-excel; charset=utf-8');
  header('Content-Disposition: attachment; filename="vacaciones_'.date('Ymd_His').'.xls"');
  echo "<meta charset='utf-8'><table border='1'>";
  echo '<tr><th>Fecha</th><th>Código</th><th>Acción</th><th>Días</th><th>Cédula</th><th>NEMP</th><th>Nombre</th><th>Rango Origen</th><th>Rango Destino</th><th>Zona</th><th>Unidad</th><th>OGD</th><th>Descripción</th></tr>';
  foreach($rows as $r){
    echo '<tr>';
    foreach(['fecha','codigo','accion','dias','cedula','nemp','nombre','rango_origen','rango_destino','zona','unidad','ogd','descripcion'] as $k){
      echo '<td>'.htmlspecialchars($r[$k] ?? '').'</td>';
    }
    echo '</tr>';
  }
  echo '</table>'; exit;
}
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reporte: Vacaciones</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}header{background:#0b5ed7;color:#fff;padding:16px 20px}.wrap{max-width:1200px;margin:0 auto;padding:20px}table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}th{background:#f0f2f5;font-weight:600}form{display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1fr auto auto;gap:8px;align-items:end;margin:16px 0}label{font-size:.85em;color:#374151}input,select{padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px}</style>
</head><body>
<header><div class="wrap"><h1>Reporte: Vacaciones</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#fff;text-decoration:none">Ir a Consultas de Personal</a></div></div></header>
<div class="wrap">
<form method="get">
  <div><label>Búsqueda</label><input type="text" name="q" value="<?=htmlspecialchars($q)?>" placeholder="Cédula/NEMP/Nombre"></div>
  <div><label>Desde</label><input type="date" name="f1" value="<?=htmlspecialchars($f1)?>"></div>
  <div><label>Hasta</label><input type="date" name="f2" value="<?=htmlspecialchars($f2)?>"></div>
  <div><label>Zona</label><select name="zona_id"><option value="">Todas</option><?php foreach($zonas as $z): ?><option value="<?=$z['id']?>" <?=($zona_id!==''&&(int)$zona_id===(int)$z['id'])?'selected':''?>><?=htmlspecialchars($z['nombre'])?></option><?php endforeach; ?></select></div>
  <div><label>Rango</label><select name="rango_id"><option value="">Todos</option><?php foreach($rangos as $rg): ?><option value="<?=$rg['id']?>" <?=($rango_id!==''&&(int)$rango_id===(int)$rg['id'])?'selected':''?>><?=htmlspecialchars($rg['nombre'])?></option><?php endforeach; ?></select></div>
  <div><label>Tipo</label><select name="tipo"><option value="tomadas" <?=($tipo==='tomadas')?'selected':''?>>Tomadas</option><option value="pendientes" <?=($tipo==='pendientes')?'selected':''?>>Pendientes</option></select></div>
  <div><button type="submit">Buscar</button></div>
  <div><button type="submit" name="export" value="excel">Exportar Excel</button></div>
</form>
<table>
  <thead><tr><th>Fecha</th><th>Código</th><th>Acción</th><th>Días</th><th>Cédula</th><th>NEMP</th><th>Nombre</th><th>Rango Origen</th><th>Rango Destino</th><th>Zona</th><th>Unidad</th><th>OGD</th><th>Descripción</th></tr></thead>
  <tbody>
    <?php if(!$rows): ?><tr><td colspan="13" class="muted">Sin resultados.</td></tr><?php else: foreach($rows as $r): ?>
    <tr>
      <td><?=htmlspecialchars($r['fecha'] ?? '')?></td>
      <td><?=htmlspecialchars($r['codigo'] ?? '')?></td>
      <td><?=htmlspecialchars($r['accion'] ?? '')?></td>
      <td><?=htmlspecialchars($r['dias'] ?? '')?></td>
      <td><?=htmlspecialchars($r['cedula'] ?? '')?></td>
      <td><?=htmlspecialchars($r['nemp'] ?? '')?></td>
      <td><?=htmlspecialchars($r['nombre'] ?? '')?></td>
      <td><?=htmlspecialchars($r['rango_origen'] ?? '')?></td>
      <td><?=htmlspecialchars($r['rango_destino'] ?? '')?></td>
      <td><?=htmlspecialchars($r['zona'] ?? '')?></td>
      <td><?=htmlspecialchars($r['unidad'] ?? '')?></td>
      <td><?=htmlspecialchars($r['ogd'] ?? '')?></td>
      <td><?=htmlspecialchars($r['descripcion'] ?? '')?></td>
    </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
</div>
</body></html>

