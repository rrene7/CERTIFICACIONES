<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/flujo.php';
header('Cache-Control: private, no-store');
function op_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$error='';$rows=[];$analistas=[];$actor=null;
try {
    cert_access_install($conn);cert_work_install($conn);
    $actor=cert_actor($conn);
    if (!$actor || !array_intersect($actor['roles'],['recepcion','supervisor','analista','revisor','firmante'])) {http_response_code(403);exit('Su cuenta no tiene acceso operativo habilitado.');}
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!csrf_verify($_POST['csrf_token']??'')) {http_response_code(403);exit('Sesión expirada');}
        cert_work_reception($conn,(int)($_POST['id']??0),(string)($_POST['accion']??''),(int)($_POST['destino']??0),trim((string)($_POST['nota']??'')));
        header('Location: operativo.php?ok=1');exit;
    }
    $all=cert_actor_has($actor,'recepcion')||cert_actor_has($actor,'supervisor');
    $eid=(int)$actor['employee_id'];
    $scope=$all?'1=1':"(f.analista_id=$eid AND f.etapa='asignada')";
    $rows=$conn->query("SELECT s.id,s.tipo_certificacion,s.fecha_solicitud,u.nombre,COALESCE(f.etapa,'pendiente') etapa,f.analista_id
      FROM solicitudes_certificaciones s JOIN usuarios u ON u.id=s.usuario_id LEFT JOIN cert_flujo f ON f.solicitud_id=s.id
      WHERE s.estado='pendiente' AND ($scope) ORDER BY s.fecha_solicitud ASC LIMIT 100")->fetch_all(MYSQLI_ASSOC);
    if ($all) {
        $a=$conn->query("SELECT a.employee_id,a.roles_json,u.nombre FROM cert_accesos a JOIN cert_identidades i ON i.employee_id=a.employee_id JOIN usuarios u ON u.id=i.usuario_id WHERE a.habilitado=1 AND u.activo=1 ORDER BY u.nombre");
        while($r=$a->fetch_assoc()) if(in_array('analista',(array)json_decode($r['roles_json'],true),true))$analistas[]=$r;
    }
}catch(Throwable $e){error_log('Certificaciones: error en panel operativo '.get_class($e));$error='No se pudo completar la operación. Verifique permisos, asignación y estado.';}
if (!$actor) {http_response_code(403);exit('Acceso operativo no disponible.');}
include __DIR__.'/../../../header.php';
?>
<div class="container py-3" style="max-width:1100px">
<div class="d-flex flex-wrap align-items-center justify-content-between mb-3"><div><h4 style="color:#003366">Bandeja operativa</h4><small class="text-muted"><?=op_e(implode(' · ',array_intersect_key(cert_roles(),array_flip($actor['roles']))))?></small></div><a class="btn btn-sm btn-outline-secondary" href="panel.php">Mis solicitudes</a></div>
<?php if($error):?><div class="alert alert-warning"><?=op_e($error)?></div><?php elseif(isset($_GET['ok'])):?><div class="alert alert-success py-2">Movimiento registrado.</div><?php endif;?>
<?php foreach($rows as $r): $stage=$r['etapa']; ?>
<div class="card mb-2"><div class="card-body p-3"><div class="d-flex justify-content-between gap-2"><div><strong>#<?=(int)$r['id']?> · <?=op_e($r['tipo_certificacion'])?></strong><div class="small text-muted"><?=op_e($r['nombre'])?> · <?=op_e($r['fecha_solicitud'])?></div></div><span class="badge text-bg-secondary align-self-start"><?=op_e($stage)?></span></div>
<?php if(cert_actor_has($actor,'recepcion') && $stage==='pendiente'):?>
<form method="post" class="mt-2 text-end"><?=csrf_input()?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button name="accion" value="recibir" class="btn btn-sm btn-primary">Recibir</button></form>
<?php endif;?>
<?php if((cert_actor_has($actor,'recepcion')&&$stage==='recibida')||(cert_actor_has($actor,'supervisor')&&$stage==='asignada')):?>
<form method="post" class="row g-2 mt-2"><?=csrf_input()?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><div class="col-md-5"><select name="destino" class="form-select form-select-sm" required><option value="">Seleccione analista</option><?php foreach($analistas as $a):?><option value="<?=(int)$a['employee_id']?>"><?=op_e($a['nombre'])?></option><?php endforeach;?></select></div><div class="col-md-5"><input name="nota" class="form-control form-control-sm" maxlength="1000" placeholder="Observación" <?=$stage==='asignada'?'required':''?>></div><div class="col-md-2"><button name="accion" value="<?=$stage==='asignada'?'reasignar':'asignar'?>" class="btn btn-sm btn-primary"><?=$stage==='asignada'?'Reasignar':'Asignar'?></button></div></form>
<?php endif;?>
<?php if(cert_actor_has($actor,'recepcion')&&$stage==='recibida'):?><form method="post" class="d-flex gap-2 mt-2"><?=csrf_input()?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input name="nota" class="form-control form-control-sm" placeholder="Motivo de devolución" required maxlength="1000"><button name="accion" value="devolver_solicitud" class="btn btn-sm btn-outline-secondary">Devolver</button></form><?php endif;?>
</div></div>
<?php endforeach;?>
<?php if(!$rows&&!$error):?><p class="text-muted">No hay solicitudes en su bandeja.</p><?php endif;?>
<p class="small text-muted">Primera etapa operativa: recepción y asignación. La elaboración, revisión, firma, subsanación y despacho se integrarán posteriormente.</p>
</div>
<?php include __DIR__.'/../../../footer.php';?>
