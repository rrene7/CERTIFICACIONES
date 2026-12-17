<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/flujo.php';
require_once __DIR__.'/catalogo.php';
require_once __DIR__.'/atencion_presencial.php';
header('Cache-Control: private, no-store');
function cp_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$uid=(int)($_SESSION['usuario_id']??0);
if (!$uid) {http_response_code(403);exit('Acceso denegado');}
$st=$conn->prepare('SELECT id FROM usuarios WHERE id=? AND activo=1');
$st->bind_param('i',$uid);$st->execute();$active=$st->get_result()->fetch_assoc();$st->close();
if (!$active) {http_response_code(403);exit('Acceso denegado');}
$tabs=['mis'=>'Mis solicitudes'];$actor=null;$adminFirma=false;$error='';$rows=[];$analistas=[];$asignados=[];$total=0;
$labels=['pendiente'=>'Pendiente','recibida'=>'Recibida','asignada'=>'Asignada','subsanacion'=>'Por subsanar','revision'=>'En revisión','firma'=>'En firma','firmada'=>'Firmada','despachada'=>'Despachada','en_proceso'=>'En proceso (anterior)','completada'=>'Completada','rechazada'=>'Rechazada'];
try {
    cert_access_install($conn);cert_work_install($conn);cert_presencial_install($conn);$actor=cert_actor($conn);
    foreach(['recepcion'=>'Recepción','analista'=>'Mis asignaciones','revisor'=>'Revisión y despacho','firmante'=>'Firma','supervisor'=>'Supervisión'] as $role=>$label) if(cert_actor_has($actor,$role))$tabs[$role]=$label;
    $adminFirma=cert_actor_has($actor,'administrador')&&cert_directory_role_eligible((int)$actor['employee_id']);
    if($adminFirma)$tabs['firmante']='Firma';
    $puedeAtender=cert_presencial_allowed($conn);
    if($actor&&cert_directory_role_eligible((int)$actor['employee_id'])&&($puedeAtender||array_intersect($actor['roles'],['recepcion','analista','revisor','firmante','supervisor','administrador'])))$tabs['presencial']='Mis trámites';
} catch(Throwable $e){error_log('Certificaciones: inicio panel '.get_class($e));$error='No se pudo cargar la configuración de accesos.';}
$tab=(string)($_GET['tab']??'mis');
if(!isset($tabs[$tab])){http_response_code(403);exit('Bandeja no autorizada');}
$q=mb_substr(trim((string)($_GET['q']??'')),0,100);$estado=(string)($_GET['estado']??'');
if(!isset($labels[$estado]))$estado='';
$page=max(1,min(100000,(int)($_GET['page']??1)));$per=20;
$eid=(int)($actor['employee_id']??0);
$stage="COALESCE(CONVERT(f.etapa USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT(s.estado USING utf8mb4) COLLATE utf8mb4_unicode_ci)";
$scope=match($tab){
 'mis'=>"s.usuario_id=$uid AND p.solicitud_id IS NULL",
 'presencial'=>"((p.registrado_por=$eid AND p.solicitud_id IS NOT NULL) OR f.analista_id=$eid OR f.revisor_id=$eid OR f.firmante_id=$eid OR EXISTS (SELECT 1 FROM cert_flujo_auditoria ca WHERE ca.solicitud_id=s.id AND ca.actor_id=$eid))",
 'recepcion'=>"s.estado='pendiente' AND $stage IN ('pendiente','recibida','subsanacion')",
 'analista'=>"s.estado='pendiente' AND f.analista_id=$eid AND f.etapa='asignada'",
 'revisor'=>"s.estado='pendiente' AND f.revisor_id=$eid AND f.etapa IN ('revision','firmada','despachada')",
 'firmante'=>"s.estado='pendiente' AND f.etapa='firma'".($adminFirma?'':" AND f.firmante_id=$eid"),
 'supervisor'=>'1=1',
 default=>'1=0'
};
try {
 if($error!=='')throw new RuntimeException('Configuración no disponible');
 if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
    $action=(string)($_POST['accion']??'');
    if(!(($tab==='recepcion'&&in_array($action,['recibir','asignar','devolver_solicitud'],true))||($tab==='supervisor'&&$action==='reasignar'))){http_response_code(403);exit('Acción no autorizada');}
    cert_work_reception($conn,(int)($_POST['id']??0),$action,(int)($_POST['destino']??0),trim((string)($_POST['nota']??'')));
    header('Location: panel.php?tab='.urlencode($tab).'&ok=1');exit;
 }
} catch(Throwable $e){error_log('Certificaciones: acción panel '.get_class($e));$error='No se pudo completar la operación. Verifique permisos, asignación y estado.';}
try {
 $from=' FROM solicitudes_certificaciones s JOIN usuarios u ON u.id=s.usuario_id LEFT JOIN cert_flujo f ON f.solicitud_id=s.id LEFT JOIN cert_atencion_presencial p ON p.solicitud_id=s.id';
 $where=" WHERE ($scope)";
 if($q!==''){$like=$conn->real_escape_string('%'.$q.'%');$where.=" AND (COALESCE(p.beneficiario_nombre,u.nombre) LIKE '$like' OR s.tipo_certificacion LIKE '$like' OR CAST(s.id AS CHAR) LIKE '$like')";}
 if($estado!=='')$where.=" AND $stage='".$conn->real_escape_string($estado)."'";
 $total=(int)$conn->query("SELECT COUNT(*) total".$from.$where)->fetch_assoc()['total'];
 $page=min($page,max(1,(int)ceil($total/$per)));$offset=($page-1)*$per;
 $rows=$conn->query("SELECT s.id,s.usuario_id,s.tipo_certificacion,s.fecha_solicitud,s.archivo_solicitud,s.archivo_pdf,s.estado,COALESCE(p.beneficiario_nombre,u.nombre) AS nombre,p.solicitud_id AS presencial,(SELECT COUNT(*) FROM cert_entregas_presenciales ce WHERE ce.solicitud_id=s.id) AS entregas,$stage AS etapa,f.analista_id,f.revisor_id,f.firmante_id,p.registrado_por,f.actualizado_en AS ultimo_movimiento".$from.$where." ORDER BY s.fecha_solicitud ".($tab==='mis'?'DESC':'ASC')." LIMIT $per OFFSET $offset")->fetch_all(MYSQLI_ASSOC);
}catch(Throwable $e){error_log('Certificaciones: consulta panel ['.$tab.'] '.get_class($e).' codigo '.$e->getCode().': '.$e->getMessage());$error='No se pudo cargar la bandeja.';}
try {
 if(in_array($tab,['recepcion','supervisor'],true)){
 $cargas=[];
 $a=$conn->query("SELECT f.analista_id,COUNT(*) carga FROM cert_flujo f JOIN solicitudes_certificaciones s ON s.id=f.solicitud_id WHERE f.etapa='asignada' AND s.estado='pendiente' GROUP BY f.analista_id");
 while($r=$a->fetch_assoc())$cargas[(int)$r['analista_id']]=(int)$r['carga'];
 foreach(cert_directory_role($conn,'analista') as $r){$r['carga']=$cargas[(int)$r['employee_id']]??0;$analistas[]=$r;}
 }
}catch(Throwable $e){error_log('Certificaciones: consulta analistas '.get_class($e).' codigo '.$e->getCode().': '.$e->getMessage());if(!$error)$error='No se pudo cargar el listado de analistas.';}
// Responsable según etapa; no otorga permisos de operación.
function cp_responsable(array $r,string $tab): int {
    if($tab==='firmante')return (int)($r['firmante_id']??0);
    if($tab!=='presencial')return (int)($r['analista_id']??0);
    return (int)(match($r['etapa']){'asignada'=>$r['analista_id'],'revision','firmada'=>$r['revisor_id'],'firma'=>$r['firmante_id'],'despachada'=>$r['revisor_id'],default=>0});
}
// Resolver los responsables de las filas visibles, incluso si ya no están habilitados.
if ($tab!=='mis') {
 try {
    $ids=array_values(array_unique(array_filter(array_map(static fn($r)=>cp_responsable($r,$tab),$rows))));
    if ($ids) {
        $pdo=cert_directory_db();
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $stmt=$pdo->prepare("SELECT id,legacy_position,CONCAT_WS(' ',first_name,last_name) AS nombre FROM employees WHERE id IN ($marks)");
        $stmt->execute($ids);
        foreach($stmt->fetchAll() as $person)$asignados[(int)$person['id']]=$person;
    }
 } catch(Throwable $e){error_log('Certificaciones: responsables no disponibles '.get_class($e));}
}
include __DIR__.'/../../../header.php';
?>
<style>
.cert-panel{max-width:1240px;margin:auto;color:#25354a}.cert-panel .card{border:1px solid #dce4ed;border-radius:9px}.cert-panel .table{font-size:.86rem}.cert-panel .btn{font-size:.82rem}.cert-panel .nav-link{font-size:.88rem;padding:.5rem .8rem}.cert-panel .form-control,.cert-panel .form-select{font-size:.85rem}.cert-panel .table td{vertical-align:middle}.cert-panel .cert-manage{background:#edf4ff;color:#174e97;border:1px solid #c8dbf8;white-space:nowrap}

.cert-panel .cert-list{border-color:#cfd8e3;box-shadow:0 2px 5px rgba(0,0,0,.12);overflow:hidden}
.cert-panel .cert-list-header{background:#0d6efd;color:#fff;padding:9px 13px;font-size:.9rem;font-weight:500;border-bottom:0;display:flex;align-items:center;justify-content:space-between;gap:8px}
.cert-panel .cert-list-header .cert-count{font-size:.8rem;color:#fff}
.cert-panel .cert-list .table thead th{background:#f8f9fa;color:#171717;font-weight:700;padding:8px 10px;white-space:nowrap;border-bottom:1px solid #d6dce3}
.cert-panel .cert-list .table tbody td{padding:10px 12px;border-color:#e4e9ef}
.cert-panel .cert-list .table th:last-child,.cert-panel .cert-list .table td:last-child{white-space:nowrap}
.cert-panel .cert-list .table td:nth-child(3){white-space:nowrap;font-variant-numeric:tabular-nums}
.cert-panel .cert-list .table-striped{--bs-table-striped-bg:#f8fafc}
.cert-manage-dialog{width:min(480px,calc(100% - 32px));border:1px solid #dce4ed;border-radius:12px;padding:0;color:#25354a;box-shadow:0 18px 60px #001c4030}
.cert-manage-dialog::backdrop{background:#102b46a0}
.cert-manage-dialog .manage-head{padding:18px 22px;border-bottom:1px solid #e5eaf0;display:flex;align-items:center;justify-content:space-between}
.cert-manage-dialog .manage-body{padding:20px 22px}
.cert-manage-dialog .manage-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
.cert-manage-dialog .manage-person{background:#f5f8fc;border:1px solid #e5eaf0;border-radius:8px;padding:12px;margin-bottom:18px}
.cert-manage-dialog .manage-secondary{border-top:1px solid #e5eaf0;margin-top:18px;padding-top:15px}
.cert-manage-dialog label{font-size:.85rem;font-weight:600;margin-bottom:6px}
.cert-manage-dialog .form-control,.cert-manage-dialog .form-select{font-size:.9rem}
.cert-manage-dialog [hidden]{display:none!important}
.cert-panel .cert-list .table-striped{--bs-table-striped-bg:#f8fafc;--bs-table-hover-bg:#e5efff}
.cert-panel .cert-list .badge{font-size:.72rem;font-weight:700;text-transform:uppercase;padding:.35em .55em;white-space:nowrap}
.cert-panel .cert-list .btn-sm{padding:4px 9px}
.cert-panel .cert-list-footer{border-top:1px solid #e1e5ea;background:#fff;padding:9px 12px}
.cert-panel .nav-tabs .nav-link.active{color:#003366;font-weight:600;border-top:2px solid #0d6efd}
</style>
<div class="container-fluid cert-panel py-3">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><div><h4 class="mb-1" style="color:#003366">Panel de Certificaciones</h4><small class="text-muted">Gestión y seguimiento de solicitudes institucionales</small></div><div class="d-flex gap-2"><a href="index.php" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i> Nueva solicitud</a><?php if(($_SESSION['usuario_rol']??'')==='admin'):?><a href="../../../admin/cert_accesos.php" class="btn btn-sm btn-outline-secondary">Usuarios y accesos</a><?php endif;?></div></div>
<ul class="nav nav-tabs mb-3"><?php foreach($tabs as $key=>$label):?><li class="nav-item"><a class="nav-link <?=$key===$tab?'active':''?>" href="?tab=<?=cp_e($key)?>"><?=cp_e($label)?></a></li><?php endforeach;?></ul>
<?php if($error):?><div class="alert alert-warning py-2"><?=cp_e($error)?></div><?php elseif(isset($_GET['ok'])):?><div class="alert alert-success py-2">Movimiento registrado.</div><?php endif;?>
<div class="card mb-3"><div class="card-body p-3"><form method="get" class="row g-2 align-items-end"><input type="hidden" name="tab" value="<?=cp_e($tab)?>"><div class="col-md-6"><label class="form-label small mb-1">Buscar</label><input name="q" value="<?=cp_e($q)?>" class="form-control form-control-sm" placeholder="Número, funcionario o certificación"></div><div class="col-md-4"><label class="form-label small mb-1">Estado</label><select name="estado" class="form-select form-select-sm"><option value="">Todos</option><?php foreach($labels as $key=>$label):?><option value="<?=cp_e($key)?>" <?=$estado===$key?'selected':''?>><?=cp_e($label)?></option><?php endforeach;?></select></div><div class="col-md-2 d-flex gap-2"><button class="btn btn-sm btn-primary">Filtrar</button><a class="btn btn-sm btn-outline-secondary" href="?tab=<?=cp_e($tab)?>">Limpiar</a></div></form></div></div>
<?php if($tab==='firmante'&&$adminFirma):?><p class="small text-muted mb-2">Vista administrativa: todas las solicitudes en firma. Solo el firmante asignado puede firmar.</p><?php endif;?>
<?php if($tab==='presencial'):?><p class="small text-muted mb-2">Seguimiento de las solicitudes que registró, recibió, elaboró, revisó o firmó. Consulte su etapa y responsable actual, sin cambiar las autorizaciones de trabajo.</p><?php endif;?>
<div class="card cert-list"><div class="cert-list-header"><span><i class="fa-solid fa-clock-rotate-left me-2"></i><?=cp_e($tabs[$tab])?></span><span class="cert-count"><?=$total?> solicitudes</span></div><div class="card-body p-0">
<div class="table-responsive"><table class="table table-sm table-striped table-hover align-middle mb-0"><thead class="table-light"><tr><th>N.º</th><th>Funcionario / certificación</th><th>Fecha</th><th>Estado</th><?php if($tab!=='mis'):?><th><?=$tab==='firmante'?'Firmante asignado':($tab==='presencial'?'Responsable actual':'Analista asignado')?></th><?php endif;?><th>Solicitud original</th><th>Certificación generada</th><?php if($tab!=='mis'):?><th>Acción</th><?php endif;?></tr></thead><tbody>
<?php $statusStyles=['pendiente'=>'bg-warning text-dark','recibida'=>'bg-info text-dark','asignada'=>'bg-primary text-white','subsanacion'=>'bg-warning text-dark','revision'=>'bg-primary text-white','firma'=>'bg-secondary text-white','firmada'=>'bg-success text-white','despachada'=>'bg-success text-white','en_proceso'=>'bg-info text-dark','completada'=>'bg-success text-white','rechazada'=>'bg-danger text-white']; foreach($rows as $r):$stage=$r['etapa'];$id=(int)$r['id'];?>
<tr><td><?=$id?></td><td><strong><?=cp_e($r['nombre'])?></strong><div class="small text-muted"><?=cp_e($r['tipo_certificacion'])?><?=$r['presencial']?($r['tipo_certificacion']==='DRP'?' · Institucional':' · Presencial'):''?></div></td><td><?=cp_e($r['fecha_solicitud'])?></td><td><span class="badge <?=cp_e($statusStyles[$stage]??'bg-secondary text-white')?>"><?=cp_e($labels[$stage]??$stage)?></span><?php if($stage==='firmada'):?><div class="small text-muted mt-1">Pendiente de despacho</div><?php elseif($r['presencial']&&$stage==='despachada'):?><div class="small text-muted mt-1"><?=$r['entregas']?'Entrega registrada':'Pendiente de entrega'?></div><?php endif;?></td><?php if($tab!=='mis'):?><td><?php $aid=cp_responsable($r,$tab);$person=$asignados[$aid]??null;if($person):?><strong><?=cp_e($person['nombre'])?></strong><div class="small text-muted">Posición <?=cp_e($person['legacy_position'])?></div><?php elseif($aid):?><span class="small text-muted">Funcionario #<?=$aid?> · nombre no disponible</span><?php else:?><span class="text-muted small"><?= $tab==='presencial' ? cp_e(match($stage){'pendiente','recibida'=>'Recepción','subsanacion'=>'Solicitante',default=>'Sin responsable asignado'}) : 'Sin asignar' ?></span><?php endif;?></td><?php endif;?><td><?php if($r['archivo_solicitud']&&($tab!=='presencial'||(int)$r['registrado_por']===$eid||cert_actor_has($actor,'supervisor')||((int)$r['analista_id']===$eid&&$stage==='asignada')||((int)$r['revisor_id']===$eid&&in_array($stage,['revision','firmada','despachada'],true))||((int)$r['firmante_id']===$eid&&$stage==='firma'))):?><a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="documento.php?id=<?=$id?>"><i class="fa-solid fa-file-pdf"></i> Ver solicitud</a><?php else:?>—<?php endif;?></td>
<td><?php if(cert_es_hoja_mecanizada($r['tipo_certificacion'])&&$stage==='despachada'&&in_array($tab,['mis','presencial','revisor','supervisor'],true)):?><a class="btn btn-sm btn-outline-success" href="hoja_mecanizada.php?id=<?=$id?><?=$tab==='mis'?'&amp;pdf=1&amp;descargar=1':''?>"><i class="fa-solid fa-file-pdf"></i> <?=$tab==='mis'?'Descargar Hoja de Vida':'Ver Hoja de Vida'?></a><?php elseif($tab==='mis'&&$stage==='despachada'):?><a class="btn btn-sm btn-outline-success" href="despacho.php?id=<?=$id?>&amp;pdf=1&amp;descargar=1"><i class="fa-solid fa-download me-1"></i> Descargar certificación</a><?php elseif(in_array($stage,['firmada','despachada'],true)&&($tab==='supervisor'||$tab==='revisor'||$tab==='presencial')):?><a class="btn btn-sm btn-outline-success" href="despacho.php?id=<?=$id?>"><i class="fa-solid fa-file-pdf"></i> Ver firmada</a><?php elseif($tab==='mis'&&$r['archivo_pdf']&&$r['estado']==='completada'):?><a class="btn btn-sm btn-outline-success" href="documento.php?id=<?=$id?>&amp;final=1" target="_blank" rel="noopener">Ver certificación</a><?php elseif($stage==='firmada'&&$tab==='mis'):?><span class="text-muted small">Pendiente de despacho</span><?php else:?><span class="text-muted small">—</span><?php endif;?></td>
<?php if($tab!=='mis'):?><td>
<?php if($tab==='recepcion'&&$stage==='pendiente'):?>
<form method="post"><?=csrf_input()?><input type="hidden" name="id" value="<?=$id?>"><button name="accion" value="recibir" class="btn btn-sm btn-primary">Recibir</button></form>
<?php elseif(($tab==='recepcion'&&$stage==='recibida')||($tab==='supervisor'&&$stage==='asignada')):?>
<button type="button" class="btn btn-sm cert-manage" data-cert-manage data-id="<?=$id?>" data-name="<?=cp_e($r['nombre'])?>" data-type="<?=cp_e($r['tipo_certificacion'])?>" data-analyst="<?=(int)$r['analista_id']?>"><i class="fa-solid fa-user-check me-1"></i><?=$tab==='supervisor'?'Reasignar':'Asignar'?></button>
<?php elseif($tab==='analista'&&$stage==='asignada'):?><a class="btn btn-sm btn-primary" href="<?=cert_es_hoja_mecanizada($r['tipo_certificacion'])?'hoja_mecanizada.php':'elaborar.php'?>?id=<?=$id?>"><i class="fa-solid fa-file-pen me-1"></i> <?=cert_es_hoja_mecanizada($r['tipo_certificacion'])?'Preparar Hoja de Vida':'Elaborar'?></a>
<?php elseif($tab==='revisor'&&$stage==='firmada'):?><a class="btn btn-sm btn-primary" href="despacho.php?id=<?=$id?>">Revisar y despachar</a>
<?php elseif($tab==='revisor'&&$stage==='revision'):?><a class="btn btn-sm btn-outline-primary" href="<?=cert_es_hoja_mecanizada($r['tipo_certificacion'])?'hoja_mecanizada.php':'elaborar.php'?>?id=<?=$id?>"><?=cert_es_hoja_mecanizada($r['tipo_certificacion'])?'Revisar Hoja de Vida':'Revisar borrador'?></a>
<?php elseif($tab==='firmante'&&$stage==='firma'):?><?php if(cert_actor_has($actor,'firmante')&&(int)$r['firmante_id']===$eid):?><a class="btn btn-sm btn-primary" href="elaborar.php?id=<?=$id?>">Revisar para firma</a><?php else:?><span class="small text-muted">Pendiente del firmante asignado</span><?php endif;?>
<?php elseif($tab==='presencial'):?><span class="small text-muted">Seguimiento</span><?php if(!empty($r['ultimo_movimiento'])):?><div class="small text-muted"><?=cp_e($r['ultimo_movimiento'])?></div><?php endif;?>
<?php else:?><span class="text-muted small">—</span><?php endif;?>
</td><?php endif;?></tr>
<?php endforeach;if(!$rows):?><tr><td colspan="<?=$tab==='mis'?6:8?>" class="text-center text-muted py-4">No hay solicitudes en esta bandeja.</td></tr><?php endif;?>
</tbody></table></div>
<div class="cert-list-footer d-flex justify-content-between align-items-center small"><span>Página <?=$page?> de <?=max(1,(int)ceil($total/$per))?></span><div class="d-flex gap-1"><?php foreach(['Anterior'=>max(1,$page-1),'Siguiente'=>min(max(1,(int)ceil($total/$per)),$page+1)] as $label=>$p):?><a class="btn btn-sm btn-outline-secondary" href="?<?=cp_e(http_build_query(['tab'=>$tab,'q'=>$q,'estado'=>$estado,'page'=>$p]))?>"><?=cp_e($label)?></a><?php endforeach;?></div></div></div></div>
</div>
<?php if(in_array($tab,['recepcion','supervisor'],true)):?>
<dialog class="cert-manage-dialog" id="cert-manage-dialog" aria-labelledby="manage-title">
<div class="manage-head"><h5 id="manage-title" class="mb-0" style="color:#003366"><?=$tab==='supervisor'?'Reasignar solicitud':'Asignar solicitud'?></h5><button type="button" class="btn-close" data-cert-close aria-label="Cerrar"></button></div>
<div class="manage-body">
<div class="manage-person"><small class="text-muted" id="manage-number"></small><div class="fw-semibold" id="manage-name"></div><small class="text-muted" id="manage-type"></small></div>
<form method="post" id="manage-assign"><?=csrf_input()?><input type="hidden" name="id" value=""><label for="manage-analyst">Analista responsable</label><select name="destino" id="manage-analyst" class="form-select mb-3" required><option value="">Seleccione un analista</option><?php foreach($analistas as $a):?><option value="<?=(int)$a['employee_id']?>"><?=cp_e($a['nombre'])?> · <?=cp_e($a['posicion'])?> (<?=(int)$a['carga']?> pendientes)</option><?php endforeach;?></select>
<?php if(!$analistas):?><p class="small text-warning">No hay analistas habilitados.</p><?php endif;?>
<label for="manage-note">Observación <?=$tab==='supervisor'?'(obligatoria)':'(opcional)'?></label><textarea name="nota" id="manage-note" class="form-control" rows="2" maxlength="1000" <?=$tab==='supervisor'?'required':''?>></textarea>
<div class="manage-foot"><button type="button" class="btn btn-sm btn-outline-secondary" data-cert-close>Cancelar</button><button class="btn btn-sm btn-primary" name="accion" value="<?=$tab==='supervisor'?'reasignar':'asignar'?>" <?=!$analistas?'disabled':''?>><?=$tab==='supervisor'?'Confirmar reasignación':'Confirmar asignación'?></button></div></form>
<?php if($tab==='recepcion'):?><div class="manage-secondary"><button type="button" class="btn btn-sm btn-outline-secondary" id="manage-show-return" aria-expanded="false">Devolver solicitud</button><form method="post" id="manage-return" hidden class="mt-3"><?=csrf_input()?><input type="hidden" name="id" value=""><label for="manage-return-note">Motivo de devolución</label><textarea id="manage-return-note" name="nota" required maxlength="1000" rows="2" class="form-control"></textarea><div class="manage-foot"><button class="btn btn-sm btn-outline-danger" name="accion" value="devolver_solicitud">Confirmar devolución</button></div></form></div><?php endif;?>
</div></dialog>
<script>
(()=>{const dialog=document.getElementById('cert-manage-dialog');if(!dialog)return;
const assign=document.getElementById('manage-assign'),ret=document.getElementById('manage-return'),toggle=document.getElementById('manage-show-return');let opener=null;
document.querySelectorAll('[data-cert-manage]').forEach(btn=>btn.addEventListener('click',()=>{opener=btn;assign.reset();assign.elements.id.value=btn.dataset.id;assign.elements.destino.value=btn.dataset.analyst||'';document.getElementById('manage-number').textContent='Solicitud N.º '+btn.dataset.id;document.getElementById('manage-name').textContent=btn.dataset.name;document.getElementById('manage-type').textContent=btn.dataset.type;if(ret){ret.reset();ret.elements.id.value=btn.dataset.id;ret.hidden=true;toggle.setAttribute('aria-expanded','false');}dialog.showModal();assign.elements.destino.focus();}));
dialog.querySelectorAll('[data-cert-close]').forEach(btn=>btn.addEventListener('click',()=>dialog.close()));
if(toggle)toggle.addEventListener('click',()=>{ret.hidden=!ret.hidden;toggle.setAttribute('aria-expanded',String(!ret.hidden));if(!ret.hidden)ret.elements.nota.focus();});
dialog.addEventListener('close',()=>{if(opener)opener.focus();});
})();
</script>
<?php endif;?>
<?php include __DIR__.'/../../../footer.php';?>
