<?php
require_once __DIR__.'/../includes/check_auth.php';
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';
header('Cache-Control: private, no-store');
$uid=(int)($_SESSION['usuario_id']??0);
$admin=false;$firma=false;
try{
 $q=$conn->prepare("SELECT r.nombre AS rol FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=? AND u.activo=1");
 $q->bind_param('i',$uid);$q->execute();$row=$q->get_result()->fetch_assoc();$q->close();
 if(!$row){http_response_code(403);exit('Acceso denegado');}
 $admin=($_SESSION['usuario_rol']??'')==='admin'&&$row['rol']==='admin';
 $actor=cert_actor($conn);
 $firma=cert_actor_has($actor,'firmante')||(cert_actor_has($actor,'administrador')&&cert_directory_role_eligible((int)$actor['employee_id']));
}catch(Throwable $e){error_log('Certificaciones inicio: '.get_class($e));http_response_code(503);exit('No se pudo verificar el acceso al panel principal.');}
$titulo='Panel principal';
include __DIR__.'/../header.php';
$cards=[
 ['fa-file-lines','Certificaciones','Solicitudes, recepción, elaboración, revisión y despacho.','/rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php','Abrir certificaciones'],
];
if($firma)$cards[]=['fa-file-signature','Firma','Consultar la bandeja de documentos pendientes de firma.','/rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php?tab=firmante','Abrir bandeja de firma'];
if($admin){
 $cards[]=['fa-users-gear','Usuarios y accesos','Habilitar funcionarios y asignar roles institucionales.','/rendicion_cuentas/admin/cert_accesos.php','Gestionar accesos'];
 $cards[]=['fa-pen-nib','Firmantes institucionales','Administrar cargo, custodia de firma y restablecimiento de PIN.','/rendicion_cuentas/admin/cert_firmantes.php','Gestionar firmantes'];
 $cards[]=['fa-sliders','Configuración','Administrar los ajustes generales e integraciones del sistema.','/rendicion_cuentas/configuracion.php','Abrir configuración'];
}
function home_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?>
<div class="container py-4" style="max-width:1100px">
 <h3 class="text-primary mb-1">Panel principal</h3><p class="text-muted mb-4">Seleccione el módulo que desea utilizar.</p>
 <div class="row g-3">
 <?php foreach($cards as [$icon,$title,$desc,$href,$label]):?>
 <div class="col-12 col-md-6 col-lg-4"><div class="card shadow-sm h-100"><div class="card-body d-flex flex-column text-center p-4">
 <i class="fa-solid <?=home_e($icon)?> fs-1 text-primary mb-3"></i><h5 class="card-title"><?=home_e($title)?></h5><p class="text-muted small flex-grow-1"><?=home_e($desc)?></p><a class="btn btn-sm btn-primary w-100" href="<?=home_e($href)?>"><?=home_e($label)?></a>
 </div></div></div>
 <?php endforeach;?>
 </div>
</div>
<?php include __DIR__.'/../footer.php';?>
