<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/drp.php';
header('Cache-Control: private, no-store');
if(!cert_presencial_allowed($conn)){http_response_code(403);exit('Acceso no autorizado');}
function drp_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$rows=[];$person=null;$error='';$term='';
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
  $pdo=cert_directory_db();
  $term=trim((string)($_POST['buscar']??''));
  $id=filter_var($_POST['beneficiario_id']??0,FILTER_VALIDATE_INT);
  if($id>0)$person=cert_drp_person($pdo,$id);
  else $rows=cert_drp_search($pdo,$term);
 }
}catch(Throwable $e){$error='No se pudo consultar RRHH2029.';error_log('DRP registro: '.get_class($e));}
include __DIR__.'/../../../header.php';
?>
<div class="container py-3" style="max-width:900px">
<div class="d-flex justify-content-between align-items-center mb-3"><h4 style="color:#003366">Solicitud institucional DRP</h4><a class="btn btn-sm btn-outline-secondary" href="panel.php">Volver</a></div>
<div class="card p-3 mb-3"><p class="small">Solicitante: Dirección Nacional de Responsabilidad Profesional. Seleccione al funcionario consultado, no al remitente.</p>
<form method="post" class="d-flex gap-2"><?=csrf_input()?><input name="buscar" class="form-control" placeholder="Cédula, nombre completo o posición" maxlength="100" required value="<?=drp_e($term)?>"><button class="btn btn-primary">Buscar</button></form>
<?php if($error):?><p class="text-danger"><?=drp_e($error)?></p><?php endif;?>
<?php foreach($rows as $r):?><form method="post" class="d-flex justify-content-between align-items-center border-bottom py-2"><?=csrf_input()?><input type="hidden" name="beneficiario_id" value="<?=(int)$r['id']?>"><span><?=drp_e($r['nombre'].' · '.$r['cedula'].' · '.$r['estado_rrhh'].' · Posición: '.($r['posicion']??'No registrada'))?></span><button class="btn btn-sm btn-outline-primary">Seleccionar</button></form><?php endforeach;?>
<?php if($term!==''&&!$rows):?><p class="small text-muted mt-2">Sin coincidencias. Pruebe el nombre o la cédula tal como aparece en RRHH.</p><?php endif;?>
</div>
<?php if($person):?><form method="post" action="generar_pdf.php" class="card p-3"><?=csrf_input()?><input type="hidden" name="modo" value="drp"><input type="hidden" name="tipo" value="DRP"><input type="hidden" name="beneficiario_id" value="<?=(int)$person['id']?>"><input type="hidden" name="fecha" value="<?=date('Y-m-d')?>"><input type="hidden" name="lugar" value="Panamá">
<p class="mb-1"><strong><?=drp_e($person['nombre'])?></strong> · <?=drp_e($person['cedula'])?></p><p class="small text-muted"><?=drp_e($person['estado_rrhh'])?> · Posición <?=drp_e($person['posicion']??'No registrada')?></p>
<div class="row g-2"><?php foreach(['nota_recibida'=>'Nota recibida de DRP','numero_control'=>'Número de control','tratamiento'=>'Tratamiento del destinatario','destinatario'=>'Nombre del director de DRP'] as $k=>$label):?><div class="col-md-6"><label class="form-label small"><?=drp_e($label)?></label><input name="<?=$k?>" maxlength="<?=$k==='destinatario'?150:($k==='tratamiento'?60:80)?>" class="form-control form-control-sm" required></div><?php endforeach;?></div>
<label class="form-label small mt-3">Observación o motivo</label><textarea name="otros" maxlength="300" rows="2" class="form-control"></textarea>
<label class="form-check small mt-3"><input type="checkbox" class="form-check-input" name="consentimiento" value="1" required> Confirmo que existe una nota institucional autorizada y que la identidad corresponde al funcionario consultado.</label>
<div class="text-end mt-3"><button class="btn btn-primary btn-sm">Registrar solicitud DRP</button></div></form><?php endif;?>
</div>
<?php include __DIR__.'/../../../footer.php';?>
