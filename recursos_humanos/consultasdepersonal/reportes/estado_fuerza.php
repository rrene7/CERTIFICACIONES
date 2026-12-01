<?php
require_once __DIR__ . '/../../../config/db.php';
$hasSexo = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='empleados' AND COLUMN_NAME='sexo'")->fetchColumn();
$zona_id  = trim($_GET['zona_id']  ?? '');
$rango_id = trim($_GET['rango_id'] ?? '');
$sexo     = trim($_GET['sexo']     ?? '');
$zonas  = $pdo->query("SELECT id, nombre FROM cat_zonas WHERE activo=1 ORDER BY nombre")->fetchAll();
$rangos = $pdo->query("SELECT id, nombre FROM cat_rangos ORDER BY COALESCE(orden,999), nombre")->fetchAll();
$where=[];$params=[];
if ($zona_id!==''){ $where[]='cz.id = :zona_id'; $params[':zona_id']=(int)$zona_id; }
if ($rango_id!==''){ $where[]='cr.id = :rango_id'; $params[':rango_id']=(int)$rango_id; }
if ($hasSexo && $sexo!==''){
  if($sexo==='ND'){ $where[]='(e.sexo IS NULL OR e.sexo = "")'; }
  else { $where[]='e.sexo = :sexo'; $params[':sexo']=$sexo; }
}
$whereSql = $where?('WHERE '.implode(' AND ',$where)) : '';
$sexoSel = $hasSexo? 'e.sexo' : 'NULL';
$sql = "SELECT cz.id zona_id, cz.nombre zona, cr.id rango_id, cr.nombre rango, $sexoSel sexo, COUNT(*) cantidad
        FROM empleados e
        LEFT JOIN v_ultima_accion ua ON ua.empleado_id = e.id_empleado
        LEFT JOIN cat_unidades cu    ON cu.id = ua.unidad_id
        LEFT JOIN cat_zonas cz       ON cz.id = cu.zona_id
        LEFT JOIN cat_rangos cr      ON cr.id = COALESCE(ua.rango_destino_id, ua.rango_origen_id, e.rango_id)
        $whereSql
        GROUP BY cz.id, cr.id, sexo
        ORDER BY cz.nombre, cr.nombre";
$st=$pdo->prepare($sql); $st->execute($params); $rows=$st->fetchAll();
$matrix=[];
foreach($rows as $r){ $z=$r['zona']??'—'; $rk=$r['rango']??'—'; $sx=$hasSexo?($r['sexo']??'ND'):'ND'; if(!isset($matrix[$z]))$matrix[$z]=[]; if(!isset($matrix[$z][$rk]))$matrix[$z][$rk]=['M'=>0,'F'=>0,'ND'=>0,'TOTAL'=>0]; $k=($sx==='M'||$sx==='F')?$sx:'ND'; $matrix[$z][$rk][$k]+=(int)$r['cantidad']; $matrix[$z][$rk]['TOTAL']+=(int)$r['cantidad']; }
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Estado de Fuerza (Vigentes)</title>
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}
header{background:#0b5ed7;color:#fff;padding:16px 20px}
.wrap{max-width:1200px;margin:0 auto;padding:20px}
form.filtros{display:grid;grid-template-columns:1fr 1fr 1fr auto auto;gap:10px;align-items:end;margin:16px 0}
label{font-size:.85em;color:#374151}
select{width:100%;padding:10px 12px;border:1px solid #cbd3dc;border-radius:6px;background:#fff}
button{padding:10px 14px;border:0;border-radius:6px;background:#0b5ed7;color:#fff;cursor:pointer}
button.secondary{background:#334155}
table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden}
th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}
th{background:#f0f2f5;font-weight:600}
tr:hover td{background:#fafbfc}
.muted{color:#6b7280;font-size:.9em}
@media print{ header, .noprint{display:none!important} body{background:#fff} th,td{border:1px solid #ddd} table{border:1px solid #ddd} }
</style>
</head><body>
<header><div class="wrap"><h1>Estado de Fuerza (Vigentes)</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#fff;text-decoration:none">Ir a Consultas de Personal</a></div></div></header>
<div class="wrap">
  <form class="filtros noprint" method="get">
    <div><label>Zona</label><select name="zona_id"><option value="">Todas</option><?php foreach($zonas as $z): ?><option value="<?=$z['id']?>" <?=($zona_id!==''&&(int)$zona_id===(int)$z['id'])?'selected':''?>><?=htmlspecialchars($z['nombre'])?></option><?php endforeach; ?></select></div>
    <div><label>Rango</label><select name="rango_id"><option value="">Todos</option><?php foreach($rangos as $rg): ?><option value="<?=$rg['id']?>" <?=($rango_id!==''&&(int)$rango_id===(int)$rg['id'])?'selected':''?>><?=htmlspecialchars($rg['nombre'])?></option><?php endforeach; ?></select></div>
    <div><label>Sexo</label><select name="sexo"><option value="">Todos</option><option value="M" <?=($sexo==='M')?'selected':''?>>Masculino</option><option value="F" <?=($sexo==='F')?'selected':''?>>Femenino</option><option value="ND" <?=($sexo==='ND')?'selected':''?>>No definido</option></select></div>
    <div class="noprint"><button type="submit">Filtrar</button></div>
    <div class="noprint"><button type="submit" name="export" value="excel" class="secondary">Exportar Excel</button></div>
    <div class="noprint"><a class="secondary" style="display:inline-block;padding:10px 14px;border-radius:6px;background:#334155;color:#fff;text-decoration:none" href="estado_fuerza_pdf.php?<?= htmlspecialchars($_SERVER['QUERY_STRING'] ?? '') ?>">Exportar PDF</a></div>
    <div class="noprint"><button type="button" class="secondary" onclick="window.print()">Imprimir</button></div>
  </form>
  <table>
    <thead><tr><th>Zona</th><th>Rango</th><?php if($hasSexo): ?><th>M</th><th>F</th><th>ND</th><?php else: ?><th>ND</th><?php endif; ?><th>Total</th></tr></thead>
    <tbody>
      <?php if(!$matrix): ?><tr><td colspan="<?= $hasSexo?5:4 ?>" class="muted">Sin datos.</td></tr><?php else: foreach($matrix as $zona=>$byR): foreach($byR as $rk=>$cnt): ?>
      <tr>
        <td><?=htmlspecialchars($zona)?></td>
        <td><?=htmlspecialchars($rk)?></td>
        <?php if($hasSexo): ?>
          <td><?=$cnt['M']?></td><td><?=$cnt['F']?></td><td><?=$cnt['ND']?></td>
        <?php else: ?>
          <td><?=$cnt['ND']?></td>
        <?php endif; ?>
        <td><?=$cnt['TOTAL']?></td>
      </tr>
      <?php endforeach; endforeach; endif; ?>
    </tbody>
  </table>
</div>
</body></html>