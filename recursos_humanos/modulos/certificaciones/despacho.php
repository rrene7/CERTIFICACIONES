<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/accesos.php';
require_once __DIR__.'/catalogo.php';
require_once __DIR__.'/atencion_presencial.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
function de_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(400);exit('Solicitud inválida');}
$error='';
try{
    cert_presencial_install($conn);
    $actor=cert_actor($conn);$eid=(int)($actor['employee_id']??0);$uid=(int)($_SESSION['usuario_id']??0);
    $load=function(bool $lock=false)use($conn,$id){
        $s=$conn->prepare("SELECT s.usuario_id,s.estado,s.tipo_certificacion,u.nombre,f.etapa,f.analista_id,f.revisor_id,f.firmante_id,d.version,d.firmante_id AS firmado_por,d.pdf,d.sha256,d.identidad_json,d.fecha FROM solicitudes_certificaciones s JOIN usuarios u ON u.id=s.usuario_id JOIN cert_flujo f ON f.solicitud_id=s.id JOIN cert_documentos_firmados d ON d.solicitud_id=s.id WHERE s.id=?".($lock?' FOR UPDATE':''));
        $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r;
    };
    $type=$conn->prepare('SELECT tipo_certificacion FROM solicitudes_certificaciones WHERE id=?');$type->bind_param('i',$id);$type->execute();$kind=$type->get_result()->fetch_assoc()['tipo_certificacion']??'';$type->close();
    if(cert_es_hoja_mecanizada($kind)){header('Location: hoja_mecanizada.php?id='.$id.(isset($_GET['pdf'])?'&pdf=1':'').(isset($_GET['descargar'])?'&descargar=1':''));exit;}
    $r=$load();
    $presencial=$r?cert_presencial_get($conn,$id):null;
    if($presencial)$r['nombre']=$presencial['beneficiario_nombre'];
    if(!$r||!in_array($r['etapa'],['firmada','despachada'],true)||($r['etapa']==='firmada'&&$r['estado']!=='pendiente')||(int)$r['firmado_por']!==(int)$r['firmante_id']){http_response_code(404);exit('Certificación firmada no disponible');}
    $canDispatch=$r['etapa']==='firmada'&&cert_actor_has($actor,'revisor')&&$eid===(int)$r['revisor_id'];
    // Internal follow-up: same participant scope as Mis trámites, not public release.
    $canFollow=false;
    if($actor&&$eid>0&&cert_directory_role_eligible($eid)&&(cert_presencial_allowed($conn)||array_intersect($actor['roles'],['recepcion','analista','revisor','firmante','supervisor','administrador']))){
        $canFollow=($presencial&&(int)$presencial['registrado_por']===$eid)||(int)$r['analista_id']===$eid||(int)$r['revisor_id']===$eid||(int)$r['firmante_id']===$eid;
        if(!$canFollow){
            $q=$conn->prepare('SELECT 1 FROM cert_flujo_auditoria WHERE solicitud_id=? AND actor_id=? LIMIT 1');
            $q->bind_param('ii',$id,$eid);$q->execute();$canFollow=(bool)$q->get_result()->fetch_row();$q->close();
        }
    }
    $allowed=$canFollow||$canDispatch||cert_actor_has($actor,'supervisor')||(cert_actor_has($actor,'revisor')&&$eid===(int)$r['revisor_id'])||(cert_actor_has($actor,'firmante')&&$eid===(int)$r['firmante_id'])||($r['etapa']==='despachada'&&$uid===(int)$r['usuario_id']&&(!$presencial||cert_presencial_allowed($conn)));
    if(!$allowed){http_response_code(403);exit('Acceso denegado');}
    if(!hash_equals($r['sha256'],hash('sha256',$r['pdf']))){http_response_code(409);exit('Integridad del documento no verificada. No se permite el despacho.');}
    if(isset($_GET['pdf'])){
        header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Disposition: '.(isset($_GET['descargar'])?'attachment':'inline').'; filename="certificacion-firmada-'.$id.'.pdf"');echo $r['pdf'];exit;
    }
    $canDeliver=$presencial&&$r['etapa']==='despachada'&&cert_actor_has($actor,'revisor')&&$eid===(int)$r['revisor_id']&&cert_directory_role_eligible($eid);
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['accion']??'')==='registrar_entrega'){
        if(!$canDeliver||!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acción no autorizada');}
        $medio=(string)($_POST['medio']??'');$nota=trim((string)($_POST['observacion']??''));
        if($medio!==$presencial['medio']||!$presencial['consentimiento']||mb_strlen($nota)<10||mb_strlen($nota)>500||($_POST['confirmado']??'')!=='1'){
            $error='Confirme la entrega efectuada y registre una referencia válida.';
        }else{
            $conn->begin_transaction();
            try{
                $fresh=$load(true);$current=cert_actor($conn);
                if(!$fresh||$fresh['etapa']!=='despachada'||(int)$fresh['revisor_id']!==$eid||!cert_actor_has($current,'revisor')||(int)$current['employee_id']!==$eid||!hash_equals($fresh['sha256'],hash('sha256',$fresh['pdf'])))throw new DomainException('La autorización o el documento cambió.');
                $st=$conn->prepare('INSERT INTO cert_entregas_presenciales(solicitud_id,actor_id,medio,observacion) VALUES (?,?,?,?)');
                $st->bind_param('iiss',$id,$eid,$medio,$nota);$st->execute();$st->close();
                $conn->commit();header('Location: despacho.php?id='.$id);exit;
            }catch(Throwable $ex){$conn->rollback();$error='No se pudo registrar la entrega.';}
        }
    }elseif($_SERVER['REQUEST_METHOD']==='POST'){
        if(!$canDispatch||!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acción no autorizada');}
        try{
            if(($_POST['accion']??'')!=='despachar'||($_POST['revisado']??'')!=='1')throw new DomainException('Confirme que revisó el PDF firmado.');
            $conn->begin_transaction();
            try{
                $fresh=$load(true);$current=cert_actor($conn);
                if(!$fresh||!cert_actor_has($current,'revisor')||(int)$current['employee_id']!==$eid||(int)$fresh['revisor_id']!==$eid||$fresh['etapa']!=='firmada'||$fresh['estado']!=='pendiente'||(int)$fresh['firmado_por']!==(int)$fresh['firmante_id'])throw new DomainException('La asignación o etapa cambió.');
                if(!hash_equals($fresh['sha256'],(string)($_POST['hash_pdf']??''))||!hash_equals($fresh['sha256'],hash('sha256',$fresh['pdf'])))throw new DomainException('El documento cambió o su integridad no es válida.');
                $s=$conn->prepare("UPDATE cert_flujo SET etapa='despachada' WHERE solicitud_id=? AND etapa='firmada'");$s->bind_param('i',$id);$s->execute();if($s->affected_rows!==1)throw new DomainException('No se pudo cambiar la etapa.');$s->close();
                $note='Entrega habilitada al solicitante. SHA-256 PDF: '.$fresh['sha256'];
                $s=$conn->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,'despachar','firmada','despachada',NULL,?)");$s->bind_param('iis',$id,$eid,$note);$s->execute();$s->close();
                $conn->commit();
            }catch(Throwable $ex){$conn->rollback();throw $ex;}
            header('Location: panel.php?tab=revisor&ok=1');exit;
        }catch(DomainException $ex){$error=$ex->getMessage();}catch(Throwable $ex){error_log('Certificaciones despacho: '.get_class($ex));$error='No se pudo completar el despacho.';}
    }
    $entregas=[];
    if($presencial&&$r['etapa']==='despachada'){
        $st=$conn->prepare('SELECT actor_id,medio,observacion,fecha FROM cert_entregas_presenciales WHERE solicitud_id=? ORDER BY id DESC LIMIT 30');
        $st->bind_param('i',$id);$st->execute();$entregas=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();
    }
    $identity=json_decode($r['identidad_json'],true)?:[];
    $back=$canDispatch||$canDeliver?'revisor':($canFollow?'presencial':(cert_actor_has($actor,'supervisor')?'supervisor':($uid===(int)$r['usuario_id']?'mis':(cert_actor_has($actor,'revisor')?'revisor':'firmante'))));
}catch(Throwable $e){error_log('Certificaciones documento firmado: '.get_class($e));http_response_code(503);exit('Documento firmado no disponible');}
include __DIR__.'/../../../header.php';
?>
<div class="container py-3" style="max-width:1450px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 class="mb-1" style="color:#003366">Certificación firmada</h4><small class="text-muted">Solicitud #<?=$id?> · <?=de_e($r['tipo_certificacion'])?></small></div><a class="btn btn-sm btn-outline-secondary" href="panel.php?tab=<?=de_e($back)?>">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=de_e($error)?></div><?php endif;?>
<div class="row g-3"><div class="col-lg-4"><div class="card mb-3"><div class="card-header bg-primary text-white">Control de despacho</div><div class="card-body small">
<strong><?=de_e($r['nombre'])?></strong><p class="text-muted"><?=de_e($r['tipo_certificacion'])?></p>
<div class="border rounded p-3 mb-3"><strong><?=de_e($identity['nombre']??'')?></strong><div><?=de_e($identity['rango']??'')?></div><div><?=de_e($identity['cargo']??'')?></div><div class="text-muted mt-2">Firma registrada: <?=de_e($r['fecha'])?></div></div>
<p class="text-success">Integridad SHA-256 verificada</p><details class="mb-3"><summary>Huella del documento firmado</summary><code style="overflow-wrap:anywhere"><?=de_e($r['sha256'])?></code></details>
<a class="btn btn-sm btn-outline-primary w-100 mb-3" href="?id=<?=$id?>&amp;pdf=1" target="_blank" rel="noopener">Abrir PDF firmado</a>
<?php if($canDispatch):?><form method="post"><?=csrf_input()?><input type="hidden" name="hash_pdf" value="<?=de_e($r['sha256'])?>"><label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="revisado" value="1" required> He revisado el documento firmado y autorizo su entrega al solicitante.</label><button class="btn btn-primary btn-sm w-100" name="accion" value="despachar">Despachar certificación</button></form><?php else:?><p class="text-muted mb-0"><?=$r['etapa']==='despachada'?'Documento despachado.':'Pendiente de despacho por el revisor asignado.'?></p><?php endif;?>
<?php if($presencial&&$r['etapa']==='despachada'):?><hr><h6><?=$r['tipo_certificacion']==='DRP'?'Remisión institucional a DRP':'Entrega al beneficiario'?></h6><p>Medio autorizado: <?=$r['tipo_certificacion']==='DRP'?'Correspondencia institucional':de_e($presencial['medio'])?></p>
<?php if($canDeliver&&$presencial['consentimiento']):?>
<a class="btn btn-sm btn-outline-success w-100 mb-2" href="?id=<?=$id?>&amp;pdf=1&amp;descargar=1">Descargar PDF para entregar</a>
<?php $msg='Su certificación está disponible para entrega. Dirección Nacional de Recursos Humanos.';$tel=preg_replace('/[^0-9]/','',$presencial['telefono']);if(strlen($tel)===8)$tel='507'.$tel;?>
<?php if($presencial['medio']==='whatsapp'&&preg_match('/^507[0-9]{8}$/D',$tel)):?><a class="btn btn-sm btn-outline-success w-100 mb-2" href="<?=de_e('https://wa.me/'.$tel.'?text='.rawurlencode($msg))?>" target="_blank" rel="noopener noreferrer">Abrir WhatsApp</a><p class="small text-muted">Adjunte manualmente el PDF descargado. Verifique el destinatario.</p><?php elseif($presencial['medio']==='correo'&&filter_var($presencial['correo'],FILTER_VALIDATE_EMAIL)):?><a class="btn btn-sm btn-outline-primary w-100 mb-2" href="<?=de_e('mailto:'.$presencial['correo'].'?subject='.rawurlencode('Certificación institucional').'&body='.rawurlencode($msg))?>">Abrir correo</a><p class="small text-muted">Adjunte manualmente el PDF desde el correo institucional.</p><?php endif;?>
<form method="post"><?=csrf_input()?><input type="hidden" name="medio" value="<?=de_e($presencial['medio'])?>"><label class="form-label">Referencia de entrega o envío</label><textarea class="form-control form-control-sm mb-2" name="observacion" required minlength="10" maxlength="500" rows="2" placeholder="Fecha, comprobante o identificación de retiro"></textarea><label class="form-check mb-2"><input type="checkbox" name="confirmado" value="1" class="form-check-input" required> Confirmo que efectué la entrega o el envío.</label><button class="btn btn-sm btn-primary w-100" name="accion" value="registrar_entrega">Registrar entrega efectuada</button></form>
<?php endif;?>
<?php foreach($entregas as $ent):?><div class="border-top mt-2 pt-2"><strong><?=de_e($ent['medio'])?></strong> · <?=de_e($ent['fecha'])?><div class="text-muted">Responsable institucional #<?=(int)$ent['actor_id']?></div><div><?=de_e($ent['observacion'])?></div></div><?php endforeach;?>
<?php endif;?>
</div></div></div><div class="col-lg-8"><div class="card"><div class="card-header bg-primary text-white">Vista previa del PDF firmado</div><iframe title="Certificación firmada" src="?id=<?=$id?>&amp;pdf=1#toolbar=0&amp;navpanes=0&amp;view=FitH" style="width:100%;height:clamp(560px,85vh,1100px);border:0"></iframe></div></div></div></div>
<?php include __DIR__.'/../../../footer.php';?>
