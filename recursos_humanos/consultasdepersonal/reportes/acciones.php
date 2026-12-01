<?php
require_once __DIR__ . '/../../../config/db.php';

// Params
$q = trim($_GET['q'] ?? '');
$rango_id = trim($_GET['rango_id'] ?? '');
$zona_id = trim($_GET['zona_id'] ?? '');
$accion_id = trim($_GET['accion_id'] ?? '');
$categoria = trim($_GET['categoria'] ?? '');
$f1 = trim($_GET['f1'] ?? '');
$f2 = trim($_GET['f2'] ?? '');
$isExport = (($_GET['export'] ?? '') === 'excel');
$printMode = (($_GET['print'] ?? '') === '1');
$limit = $isExport || $printMode ? 5000 : 200;

// Catalogs
$rangos = $pdo->query("SELECT id, nombre FROM cat_rangos ORDER BY COALESCE(orden,999), nombre")->fetchAll();
$zonas  = $pdo->query("SELECT id, nombre FROM cat_zonas WHERE activo=1 ORDER BY nombre")->fetchAll();
$acciones = $pdo->query("SELECT id, codigo, nombre, categoria FROM cat_acciones WHERE activo=1 ORDER BY LPAD(codigo,3,'0')")->fetchAll();
$cats = $pdo->query("SELECT DISTINCT categoria FROM cat_acciones WHERE categoria IS NOT NULL ORDER BY categoria")->fetchAll();

// WHERE dynamic
$params = [];
$where = [];
if ($f1 !== '' && $f2 !== '') { $where[] = 'ap.fecha BETWEEN :f1 AND :f2'; $params[':f1']=$f1.' 00:00:00'; $params[':f2']=$f2.' 23:59:59'; }
elseif ($f1 !== '') { $where[] = 'ap.fecha >= :f1'; $params[':f1']=$f1.' 00:00:00'; }
elseif ($f2 !== '') { $where[] = 'ap.fecha <= :f2'; $params[':f2']=$f2.' 23:59:59'; }
if ($q !== '') {
  $where[] = "(e.cedula LIKE :q OR e.nombre LIKE :q OR e.apellido LIKE :q OR e.nemp LIKE :q OR ap.descripcion LIKE :q OR ap.decreto_numero LIKE :q OR ap.acta_numero LIKE :q)";
  $params[':q'] = '%'.$q.'%';
}
if ($rango_id !== '') { $where[] = '(crd.id = :rango_id OR cro.id = :rango_id)'; $params[':rango_id']=(int)$rango_id; }
if ($zona_id !== '')  { $where[] = 'cz.id = :zona_id'; $params[':zona_id']=(int)$zona_id; }
if ($accion_id !== ''){ $where[] = 'ca.id = :accion_id'; $params[':accion_id']=(int)$accion_id; }
if ($categoria !== ''){ $where[] = 'ca.categoria = :categoria'; $params[':categoria']=$categoria; }
$whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

// Query list
$sql = "
  SELECT ap.id_accion, ap.fecha, ca.codigo, ca.nombre AS accion, ca.categoria,
         e.id_empleado, e.cedula, e.nemp, CONCAT(COALESCE(e.nombre,''),' ',COALESCE(e.apellido,'')) AS nombre,
         cro.nombre AS rango_origen, crd.nombre AS rango_destino,
         cz.nombre AS zona, cu.nombre AS unidad,
         COALESCE(ap.decreto_numero, ap.acta_numero) AS ogd,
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

// Stats: por categoría
$sqlCat = "SELECT ca.categoria, COUNT(*) cnt FROM acciones_personal ap JOIN cat_acciones ca ON ca.id=ap.tipo_accion_id
          LEFT JOIN empleados e ON e.id_empleado = ap.empleado_id
          LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
          LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
          LEFT JOIN cat_rangos cro ON cro.id = ap.rango_origen_id
          LEFT JOIN cat_rangos crd ON crd.id = ap.rango_destino_id
          $whereSql GROUP BY ca.categoria ORDER BY cnt DESC";
$st = $pdo->prepare($sqlCat); $st->execute($params); $statsCat = $st->fetchAll();

// Stats: por mes
$sqlMes = "SELECT DATE_FORMAT(ap.fecha,'%Y-%m') periodo, COUNT(*) cnt FROM acciones_personal ap JOIN cat_acciones ca ON ca.id=ap.tipo_accion_id
          LEFT JOIN empleados e ON e.id_empleado = ap.empleado_id
          LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
          LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
          LEFT JOIN cat_rangos cro ON cro.id = ap.rango_origen_id
          LEFT JOIN cat_rangos crd ON crd.id = ap.rango_destino_id
          $whereSql GROUP BY periodo ORDER BY periodo DESC";
$st = $pdo->prepare($sqlMes); $st->execute($params); $statsMes = $st->fetchAll();

if ($isExport) {
  $fname = 'acciones_personal_'.date('Ymd_His').'.xls';
  header('Content-Type: application/vnd.ms-excel; charset=utf-8');
  header('Content-Disposition: attachment; filename="'.$fname.'"');
  echo "<meta charset='utf-8'>";
  echo '<table border="1">';
  echo '<tr><th>Fecha</th><th>Código</th><th>Acción</th><th>Categoría</th><th>Cédula</th><th>NEMP</th><th>Nombre</th><th>Rango Origen</th><th>Rango Destino</th><th>Zona</th><th>Unidad</th><th>OGD</th><th>Descripción</th></tr>';
  foreach($rows as $r){
    echo '<tr>';
    echo '<td>'.htmlspecialchars($r['fecha'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['codigo'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['accion'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['categoria'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['cedula'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['nemp'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['nombre'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['rango_origen'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['rango_destino'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['zona'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['unidad'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['ogd'] ?? '').'</td>';
    echo '<td>'.htmlspecialchars($r['descripcion'] ?? '').'</td>';
    echo '</tr>';
  }
  echo '</table>';
  exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reporte: Acciones de Personal</title>
  <style>
    body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}
    header{background:#0b5ed7;color:#fff;padding:16px 20px}
    .wrap{max-width:1300px;margin:0 auto;padding:20px}
    form.filtros{display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1fr 1fr;gap:10px;align-items:end;margin:16px 0}
    label{font-size:.85em;color:#374151}
    input[type=text], input[type=date], select{width:100%;padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px;background:#fff}
    button{padding:10px 14px;border:0;border-radius:6px;background:#0b5ed7;color:#fff;cursor:pointer}
    button.secondary{background:#334155}
    table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}
    th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}
    th{background:#f0f2f5;font-weight:600}
    tr:hover td{background:#fafbfc}
    .muted{color:#6b7280;font-size:.9em}
    @media print{ header, .noprint{display:none!important} body{background:#fff} th,td{border:1px solid #ddd} table{border:1px solid #ddd} }
  </style>
</head>
<body>
<header><div class="wrap"><h1>Reporte: Acciones de Personal</h1></div></header>
<div class="wrap">
  <form class="filtros noprint" method="get">
    <div style="grid-column:1 / span 2"><label>Búsqueda</label><input type="text" name="q" placeholder="Cédula, NEMP, nombre, OGD, descripción" value="<?=htmlspecialchars($q)?>"></div>
    <div><label>Desde</label><input type="date" name="f1" value="<?=htmlspecialchars($f1)?>"></div>
    <div><label>Hasta</label><input type="date" name="f2" value="<?=htmlspecialchars($f2)?>"></div>
    <div><label>Zona</label><select name="zona_id"><option value="">Todas</option><?php foreach($zonas as $z): ?><option value="<?=$z['id']?>" <?=($zona_id!=='' && (int)$zona_id===(int)$z['id'])?'selected':''?>><?=htmlspecialchars($z['nombre'])?></option><?php endforeach; ?></select></div>
    <div><label>Rango (origen/destino)</label><select name="rango_id"><option value="">Todos</option><?php foreach($rangos as $rg): ?><option value="<?=$rg['id']?>" <?=($rango_id!=='' && (int)$rango_id===(int)$rg['id'])?'selected':''?>><?=htmlspecialchars($rg['nombre'])?></option><?php endforeach; ?></select></div>
    <div><label>Acción</label><select name="accion_id"><option value="">Todas</option><?php foreach($acciones as $a): ?><option value="<?=$a['id']?>" <?=($accion_id!=='' && (int)$accion_id===(int)$a['id'])?'selected':''?>><?=htmlspecialchars($a['codigo'].' - '.$a['nombre'])?></option><?php endforeach; ?></select></div>
    <div><label>Categoría</label><select name="categoria"><option value="">Todas</option><?php foreach($cats as $c): $cv=$c['categoria']; ?><option value="<?=htmlspecialchars($cv)?>" <?=($categoria!=='' && $categoria===$cv)?'selected':''?>><?=htmlspecialchars($cv)?></option><?php endforeach; ?></select></div>
    <div class="noprint"><button type="submit">Buscar</button></div>
    <div class="noprint"><button type="submit" name="export" value="excel" class="secondary">Exportar Excel</button></div>
    <div class="noprint"><button type="button" class="secondary" onclick="window.location.href='acciones_pdf.php?'+new URLSearchParams(new FormData(this.form)).toString()">Exportar PDF</button></div>
    <div class="noprint"><button type="button" class="secondary" onclick="window.print()">Imprimir</button></div>
  </form>

  <p class="muted">Mostrando <?=count($rows)?> resultado(s).</p>
  <table>
    <thead><tr>
      <th>Fecha</th><th>Código</th><th>Acción</th><th>Categoría</th>
      <th>Cédula</th><th>NEMP</th><th>Nombre</th>
      <th>Rango Origen</th><th>Rango Destino</th>
      <th>Zona</th><th>Unidad</th><th>OGD</th><th>Descripción</th>
    </tr></thead>
    <tbody>
      <?php if(!$rows): ?><tr><td colspan="13" class="muted">Sin resultados.</td></tr><?php else: foreach($rows as $r): ?>
      <tr>
        <td><?=htmlspecialchars($r['fecha'] ?? '')?></td>
        <td><?=htmlspecialchars($r['codigo'] ?? '')?></td>
        <td><?=htmlspecialchars($r['accion'] ?? '')?></td>
        <td><?=htmlspecialchars($r['categoria'] ?? '')?></td>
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

  <h3 style="margin-top:18px">Resumen por Categoría</h3>
  <table>
    <thead><tr><th>Categoría</th><th>Cantidad</th></tr></thead>
    <tbody>
      <?php if(!$statsCat): ?><tr><td colspan="2" class="muted">—</td></tr><?php else: foreach($statsCat as $s): ?>
      <tr><td><?=htmlspecialchars($s['categoria'] ?? '—')?></td><td><?=htmlspecialchars($s['cnt'] ?? 0)?></td></tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h3 style="margin-top:18px">Resumen por Mes</h3>
  <table>
    <thead><tr><th>Mes</th><th>Cantidad</th></tr></thead>
    <tbody>
      <?php if(!$statsMes): ?><tr><td colspan="2" class="muted">—</td></tr><?php else: foreach($statsMes as $m): ?>
      <tr><td><?=htmlspecialchars($m['periodo'] ?? '')?></td><td><?=htmlspecialchars($m['cnt'] ?? 0)?></td></tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>
</body>
</html>



