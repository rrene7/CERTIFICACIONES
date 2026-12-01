<?php
require_once dirname(__DIR__) . '/includes/util.php';
if(!matrix_has_cap(['admin','rrhh','direccion'])) matrix_abort_403();
$pdo=matrix_db(); if(!$pdo){ echo '<div class="container mt-4"><div class="alert alert-danger">BD no disponible</div></div>'; exit; }
$acciones=matrix_fetch_pairs($pdo,"SELECT codigo, CONCAT(codigo,' - ',nombre) FROM cat_acciones WHERE categoria='Licencias' ORDER BY LPAD(codigo,3,'0')");
$unidades=matrix_fetch_pairs($pdo,'SELECT id, COALESCE(nombre,guid) FROM cat_unidades ORDER BY nombre IS NULL, nombre');
$f_nemp=trim((string)get_qs('nemp',''));
$f_cedula=trim((string)get_qs('cedula',''));
$f_codigo=trim((string)get_qs('codigo',''));
$f_unidad=(int)get_qs('unidad',0);
$f_ini=get_date('fecha_ini');
$f_fin=get_date('fecha_fin');
$export=(int)get_qs('export',0);
$token=(string)get_qs('token','');
[$page,$per,$off]=matrix_paginate();
$where=["ca.categoria='Licencias'"]; $params=[];
if($f_nemp!==''){ $where[]='e.nemp=:n'; $params[':n']=$f_nemp; }
if($f_cedula!==''){ $where[]='e.cedula=:c'; $params[':c']=$f_cedula; }
if($f_codigo!=='' && isset($acciones[$f_codigo])){ $where[]='ca.codigo=:codigo'; $params[':codigo']=$f_codigo; }
if($f_unidad>0){ $where[]='a.unidad_id=:u'; $params[':u']=$f_unidad; }
if($f_ini){ $where[]='a.fecha>=:fi'; $params[':fi']=$f_ini.' 00:00:00'; }
if($f_fin){ $where[]='a.fecha<=:ff'; $params[':ff']=$f_fin.' 23:59:59'; }
$wsql='WHERE '.implode(' AND ',$where);
$sql="SELECT a.id_accion,a.fecha,ca.codigo,ca.nombre AS accion,e.nemp,e.cedula,CONCAT(IFNULL(e.nombre,''),' ',IFNULL(e.apellido,'')) AS empleado,cu.nombre AS unidad,a.descripcion FROM acciones_personal a LEFT JOIN empleados e ON a.empleado_id=e.id_empleado LEFT JOIN cat_acciones ca ON a.tipo_accion_id=ca.id LEFT JOIN cat_unidades cu ON a.unidad_id=cu.id $wsql ORDER BY a.fecha DESC,a.id_accion DESC";
if($export===1 && matrix_csrf_check($token)){
  $st=$pdo->prepare($sql); $st->execute($params);
  matrix_csv_download('licencias.csv',[ 'ID','Fecha','Código','Licencia','NEMP','Cédula','Empleado','Unidad','Descripción' ],$st);
}
$cnt=$pdo->prepare('SELECT COUNT(1) FROM ('.$sql.') t'); $cnt->execute($params); $total=(int)$cnt->fetchColumn();
$sqlp=$sql.' LIMIT :lim OFFSET :off'; $st=$pdo->prepare($sqlp);
foreach($params as $k=>$v){ $st->bindValue($k,$v); }
$st->bindValue(':lim',$per,PDO::PARAM_INT); $st->bindValue(':off',$off,PDO::PARAM_INT);
$st->execute(); $rows=$st->fetchAll();
matrix_header('Licencias (Acciones)');
?>
<form class="row g-2 mb-3" method="get">
  <div class="col-md-2"><label class="form-label">NEMP</label><input class="form-control" name="nemp" value="<?=qstr($f_nemp)?>"></div>
  <div class="col-md-2"><label class="form-label">Cédula</label><input class="form-control" name="cedula" value="<?=qstr($f_cedula)?>"></div>
  <div class="col-md-3"><label class="form-label">Tipo</label><select name="codigo" class="form-select"><option value="">Todas</option>
    <?php foreach($acciones as $k=>$v):?><option value="<?=qstr($k)?>" <?=$f_codigo===$k?'selected':'';?>><?=qstr($v)?></option><?php endforeach; ?>
  </select></div>
  <div class="col-md-3"><label class="form-label">Unidad</label><select name="unidad" class="form-select"><option value="0">Todas</option>
    <?php foreach($unidades as $k=>$v):?><option value="<?=qstr($k)?>" <?=$f_unidad==(int)$k?'selected':'';?>><?=qstr($v)?></option><?php endforeach; ?>
  </select></div>
  <div class="col-md-2"><label class="form-label">Desde</label><input type="date" class="form-control" name="fecha_ini" value="<?=qstr((string)$f_ini)?>"></div>
  <div class="col-md-2"><label class="form-label">Hasta</label><input type="date" class="form-control" name="fecha_fin" value="<?=qstr((string)$f_fin)?>"></div>
  <div class="col-md-2 align-self-end"><button class="btn btn-primary w-100">Buscar</button></div>
  <div class="col-md-2 align-self-end"><a class="btn btn-outline-secondary w-100" href="?">Limpiar</a></div>
  <div class="col-md-4 align-self-end"><a class="btn btn-success w-100" href="?<?=http_build_query(array_merge($_GET,['export'=>1,'token'=>matrix_csrf_token(),'page'=>null,'per_page'=>null]))?>">Exportar CSV</a></div>
</form>
<div class="table-responsive"><table class="table table-sm table-striped align-middle"><thead class="table-light"><tr>
  <th>ID</th><th>Fecha</th><th>Código</th><th>Licencia</th><th>NEMP</th><th>Cédula</th><th>Empleado</th><th>Unidad</th><th>Descripción</th>
</tr></thead><tbody>
  <?php foreach($rows as $r):?><tr>
    <td><?=qstr((string)$r['id_accion'])?></td>
    <td><?=qstr((string)$r['fecha'])?></td>
    <td><span class="badge bg-secondary"><?=qstr((string)$r['codigo'])?></span></td>
    <td><?=qstr((string)$r['accion'])?></td>
    <td><?=qstr((string)$r['nemp'])?></td>
    <td><?=qstr((string)$r['cedula'])?></td>
    <td><?=qstr((string)$r['empleado'])?></td>
    <td><?=qstr((string)$r['unidad'])?></td>
    <td><?=qstr((string)$r['descripcion'])?></td>
  </tr><?php endforeach; ?>
</tbody></table></div>
<?php $pages=(int)ceil(max(1,$total)/$per); ?><nav><ul class="pagination">
  <?php for($i=1;$i<=$pages;$i++): $q=$_GET; $q['page']=$i; ?>
  <li class="page-item <?=$i===$page?'active':''?>"><a class="page-link" href="?<?=http_build_query($q)?>"><?=$i?></a></li>
  <?php endfor; ?>
</ul></nav>
<?php matrix_footer(); ?>
