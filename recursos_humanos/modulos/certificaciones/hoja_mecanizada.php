<?php
declare(strict_types=1);
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/flujo.php';
require_once __DIR__.'/catalogo.php';
require_once __DIR__.'/atencion_presencial.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
function hm_e($v): string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(400);exit('Solicitud inválida');}
$error='';
try{
 cert_presencial_install($conn);
 $actor=cert_actor($conn);$eid=(int)($actor['employee_id']??0);$uid=(int)($_SESSION['usuario_id']??0);
 $load=function(bool $lock=false)use($conn,$id){
    $s=$conn->prepare("SELECT s.id,s.usuario_id,s.estado,f.etapa,f.analista_id,f.revisor_id,p.beneficiario_id,p.registrado_por,p.medio,p.consentimiento,p.beneficiario_nombre,ci.employee_id AS titular_id FROM solicitudes_certificaciones s JOIN cert_flujo f ON f.solicitud_id=s.id LEFT JOIN cert_atencion_presencial p ON p.solicitud_id=s.id LEFT JOIN cert_identidades ci ON ci.usuario_id=s.usuario_id WHERE s.id=? AND LOWER(TRIM(s.tipo_certificacion))='hoja mecanizada'".($lock?' FOR UPDATE':''));
    $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r;
 };
 $r=$load();if(!$r||$uid<1){http_response_code(404);exit('Solicitud no disponible');}
 $employee=(int)($r['beneficiario_id']??$r['titular_id']??0);
 $canEdit=$r['estado']==='pendiente'&&$r['etapa']==='asignada'&&$eid>0&&(int)$r['analista_id']===$eid&&cert_actor_has($actor,'analista');
 $canReview=$r['estado']==='pendiente'&&$r['etapa']==='revision'&&$eid>0&&(int)$r['revisor_id']===$eid&&cert_actor_has($actor,'revisor');
 $canDeliver=$r['etapa']==='despachada'&&$r['beneficiario_id']&&$eid>0&&(int)$r['revisor_id']===$eid&&cert_actor_has($actor,'revisor')&&cert_directory_role_eligible($eid);
 $canFollow=false;
 if($actor&&$eid>0&&cert_directory_role_eligible($eid)&&(cert_presencial_allowed($conn)||array_intersect($actor['roles'],['recepcion','analista','revisor','firmante','supervisor','administrador']))){
    $canFollow=in_array($eid,[(int)$r['registrado_por'],(int)$r['analista_id'],(int)$r['revisor_id']],true);
    if(!$canFollow){$s=$conn->prepare('SELECT 1 FROM cert_flujo_auditoria WHERE solicitud_id=? AND actor_id=? LIMIT 1');$s->bind_param('ii',$id,$eid);$s->execute();$canFollow=(bool)$s->get_result()->fetch_row();$s->close();}
 }
 $owner=$r['etapa']==='despachada'&&!$r['beneficiario_id']&&(int)$r['usuario_id']===$uid;
 if(!$canEdit&&!$canReview&&!$owner&&!($r['etapa']==='despachada'&&($canFollow||cert_actor_has($actor,'supervisor')))){http_response_code(403);exit('Acceso denegado');}
 $conn->query("CREATE TABLE IF NOT EXISTS cert_hojas_mecanizadas (solicitud_id BIGINT UNSIGNED PRIMARY KEY,employee_id BIGINT UNSIGNED NOT NULL,version INT UNSIGNED NOT NULL DEFAULT 1,pdf MEDIUMBLOB NOT NULL,sha256 CHAR(64) NOT NULL,analista_id BIGINT UNSIGNED NOT NULL,revisor_id BIGINT UNSIGNED NULL,fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $read=function(bool $lock=false)use($conn,$id){
    $s=$conn->prepare('SELECT * FROM cert_hojas_mecanizadas WHERE solicitud_id=?'.($lock?' FOR UPDATE':''));$s->bind_param('i',$id);$s->execute();$d=$s->get_result()->fetch_assoc();$s->close();return $d;
 };
 $d=$read();
 if(isset($_GET['pdf'])){
    if(!$d||$employee<1||(int)$d['employee_id']!==$employee||!hash_equals($d['sha256'],hash('sha256',$d['pdf']))||($r['etapa']==='despachada'&&((int)$d['revisor_id']<1||(int)$d['revisor_id']!==(int)$r['revisor_id']))){http_response_code(409);exit('Documento no disponible o integridad no verificada');}
    header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: sandbox");header('Content-Disposition: '.(isset($_GET['descargar'])?'attachment':'inline').'; filename="hoja-mecanizada-'.$id.'.pdf"');echo $d['pdf'];exit;
 }
 $person=null;
 if(($canEdit||$canReview)&&$employee>0){$pdo=cert_directory_db();$s=$pdo->prepare("SELECT CONCAT_WS(' ',first_name,last_name) nombre,document_number cedula,legacy_position posicion FROM employees WHERE id=? AND is_position_placeholder=0");$s->execute([$employee]);$person=$s->fetch();}
 if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
    $action=(string)($_POST['accion']??'');$version=(int)($_POST['version']??0);$note=trim((string)($_POST['nota']??''));
    try{
      if(!in_array($action,['enviar','aprobar','corregir','entregar'],true)||mb_strlen($note)>500)throw new DomainException('Acción o nota inválida.');
      $bytes=null;$target=0;
      if($action==='enviar'){
         if(!$canEdit||!$person||($_POST['verificado']??'')!=='1')throw new DomainException('Verifique la identidad y el PDF original.');
         $target=(int)($_POST['revisor']??0);$access=cert_access_get($conn,$target);
         if(!$access['habilitado']||!in_array('revisor',$access['roles'],true)||!cert_directory_role_eligible($target))throw new DomainException('Seleccione un revisor habilitado.');
         $file=$_FILES['original']??[];
         if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']<100||$file['size']>8*1024*1024)throw new DomainException('Adjunte el PDF original de RRHH2029 (máximo 8 MB).');
         $bytes=file_get_contents($file['tmp_name']);
         if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-')||!str_contains(substr($bytes,-2048),'%%EOF')||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!=='application/pdf')throw new DomainException('El archivo no es un PDF válido.');
      }
      $conn->begin_transaction();
      try{
        $fresh=$load(true);$current=$read(true);$a=cert_actor($conn);
        if(!$fresh||!$a||(int)$a['employee_id']!==$eid||(int)($fresh['beneficiario_id']??$fresh['titular_id']??0)!==$employee||(int)($current['version']??0)!==$version)throw new DomainException('La solicitud cambió. Recargue la página.');
        $before=$fresh['etapa'];$after=$before;$dest=null;
        if($action==='enviar'){
           if($before!=='asignada'||$fresh['estado']!=='pendiente'||(int)$fresh['analista_id']!==$eid||!cert_actor_has($a,'analista'))throw new DomainException('Asignación no disponible.');
           $hash=hash('sha256',$bytes);
           $s=$conn->prepare('INSERT INTO cert_hojas_mecanizadas(solicitud_id,employee_id,pdf,sha256,analista_id) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE employee_id=VALUES(employee_id),pdf=VALUES(pdf),sha256=VALUES(sha256),analista_id=VALUES(analista_id),revisor_id=NULL,version=version+1');
           $s->bind_param('iissi',$id,$employee,$bytes,$hash,$eid);$s->execute();$s->close();
           $after='revision';$dest=$target;$note='PDF original aportado por analista; identidad verificada. SHA-256: '.$hash;
           $s=$conn->prepare("UPDATE cert_flujo SET etapa='revision',revisor_id=?,firmante_id=NULL WHERE solicitud_id=?");$s->bind_param('ii',$target,$id);$s->execute();$s->close();
        }elseif(in_array($action,['aprobar','corregir'],true)){
           if(!$canReview||$before!=='revision'||$fresh['estado']!=='pendiente'||(int)$fresh['revisor_id']!==$eid||!cert_actor_has($a,'revisor')||!$current||(int)$current['employee_id']!==$employee||(int)$current['analista_id']!==(int)$fresh['analista_id']||!hash_equals($current['sha256'],hash('sha256',$current['pdf'])))throw new DomainException('Revisión no disponible o PDF no íntegro.');
           if($action==='aprobar'){
              if(!$person||($_POST['verificado']??'')!=='1'||!hash_equals($current['sha256'],(string)($_POST['hash_pdf']??'')))throw new DomainException('Confirme que revisó el PDF original y su identidad.');
              $s=$conn->prepare('UPDATE cert_hojas_mecanizadas SET revisor_id=? WHERE solicitud_id=?');$s->bind_param('ii',$eid,$id);$s->execute();$s->close();
              $after='despachada';$note='Hoja de Vida aprobada y habilitada para entrega sin firma. SHA-256: '.$current['sha256'];
           }else{if($note==='')throw new DomainException('Indique el motivo de devolución.');$after='asignada';$dest=(int)$fresh['analista_id'];}
           $s=$conn->prepare('UPDATE cert_flujo SET etapa=?,firmante_id=NULL WHERE solicitud_id=?');$s->bind_param('si',$after,$id);$s->execute();$s->close();
        }else{
           if(!$canDeliver||$before!=='despachada'||(int)$fresh['revisor_id']!==$eid||!cert_actor_has($a,'revisor')||!$fresh['consentimiento']||!$current||(int)$current['revisor_id']!==$eid||!hash_equals($current['sha256'],hash('sha256',$current['pdf']))||mb_strlen($note)<10||($_POST['verificado']??'')!=='1')throw new DomainException('Confirme la entrega y su referencia.');
           $medio=$fresh['medio'];$s=$conn->prepare('INSERT INTO cert_entregas_presenciales(solicitud_id,actor_id,medio,observacion) VALUES (?,?,?,?)');$s->bind_param('iiss',$id,$eid,$medio,$note);$s->execute();$s->close();
        }
        $event='hoja_'.$action;$s=$conn->prepare('INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,?,?,?,?,?)');$s->bind_param('iisssis',$id,$eid,$event,$before,$after,$dest,$note);$s->execute();$s->close();$conn->commit();
      }catch(Throwable $ex){$conn->rollback();throw $ex;}
      header('Location: '.($action==='entregar'?'hoja_mecanizada.php?id='.$id:'panel.php?tab='.($action==='enviar'?'analista':'revisor').'&ok=1'));exit;
    }catch(DomainException $ex){$error=$ex->getMessage();}
 }
 $reviewers=$canEdit?cert_directory_role($conn,'revisor'):[];
 $back=$canEdit?'analista':($canReview||$canDeliver?'revisor':($owner?'mis':($canFollow?'presencial':'supervisor')));
}catch(Throwable $ex){error_log('Hoja mecanizada: '.get_class($ex));http_response_code(503);exit('No se pudo cargar la Hoja mecanizada.');}
include __DIR__.'/../../../header.php';
?>
<div class="container py-3" style="max-width:1450px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 style="color:#003366">Hoja mecanizada · Hoja de Vida</h4><small class="text-muted">Solicitud #<?=$id?> · No requiere firma</small></div><a href="panel.php?tab=<?=hm_e($back)?>" class="btn btn-sm btn-outline-secondary">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=hm_e($error)?></div><?php endif;?>
<div class="row g-3"><div class="col-lg-3 order-2"><div class="card"><div class="card-header bg-primary text-white">Control del documento</div><div class="card-body p-3">
<?php if($person):?><strong><?=hm_e($person['nombre'])?></strong><p class="small text-muted"><?=hm_e($person['cedula'])?> · Posición <?=hm_e($person['posicion']??'No registrada')?></p><?php endif;?>
<?php if($canEdit&&$person):?>
<a href="/rrhh2029/public/index.php?route=%2Femployees%2Fdossier-print&amp;id=<?=$employee?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary mb-3">Abrir Hoja de Vida en RRHH2029</a>
<p class="small">Inicie sesión en RRHH2029 si se solicita. Use su función de impresión para guardar el PDF original y adjúntelo aquí sin modificaciones.</p>
<form id="hm-upload-form" method="post" enctype="multipart/form-data"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)($d['version']??0)?>">
<label class="form-label small" for="hm-file">PDF original (máximo 8 MB)</label><input id="hm-file" name="original" type="file" accept="application/pdf,.pdf" class="form-control form-control-sm" required><div id="hm-file-status" class="small text-muted mt-2 mb-3" role="status">Seleccione el PDF para visualizarlo antes de enviarlo.</div><button id="hm-clear" type="button" class="btn btn-sm btn-outline-secondary w-100 mb-3" hidden>Quitar PDF seleccionado</button>
<label class="form-label small">Revisor</label><select name="revisor" class="form-select form-select-sm mb-3" required><option value="">Seleccione</option><?php foreach($reviewers as $v):?><option value="<?=(int)$v['employee_id']?>"><?=hm_e($v['nombre'])?></option><?php endforeach;?></select>
<label class="form-check small mb-3"><input class="form-check-input" name="verificado" type="checkbox" value="1" required> Confirmo que el PDF original pertenece al funcionario indicado.</label><button id="hm-send" name="accion" value="enviar" class="btn btn-sm btn-primary w-100" disabled>Guardar y enviar a revisión</button></form>
<?php elseif($canReview&&$d):?>
<p class="small">Revise la identidad y contenido del PDF. No se requiere firma ni PIN.</p><form method="post"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$d['version']?>"><input type="hidden" name="hash_pdf" value="<?=hm_e($d['sha256'])?>"><label class="form-check small mb-3"><input class="form-check-input" type="checkbox" name="verificado" value="1" required> Verifiqué que el documento original corresponde al funcionario.</label><button name="accion" value="aprobar" class="btn btn-sm btn-primary w-100">Aprobar y despachar sin firma</button></form>
<form method="post" class="mt-3"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$d['version']?>"><textarea class="form-control form-control-sm mb-2" name="nota" required maxlength="500" placeholder="Motivo de devolución"></textarea><button name="accion" value="corregir" class="btn btn-sm btn-outline-secondary w-100">Devolver al analista</button></form>
<?php elseif($r['etapa']==='despachada'&&$d):?><p class="text-success">Documento aprobado y despachado sin firma.</p><a class="btn btn-sm btn-outline-success mb-3" href="?id=<?=$id?>&amp;pdf=1&amp;descargar=1">Descargar Hoja de Vida</a>
<?php if($canDeliver&&$r['consentimiento']):?><form method="post"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$d['version']?>"><textarea name="nota" class="form-control form-control-sm mb-2" required minlength="10" maxlength="500" placeholder="Referencia de entrega"></textarea><label class="form-check small mb-2"><input name="verificado" type="checkbox" value="1" class="form-check-input" required> Confirmo la entrega efectuada.</label><button name="accion" value="entregar" class="btn btn-sm btn-primary">Registrar entrega</button></form><?php endif;?>
<?php else:?><p class="text-muted">Identidad o documento pendiente de verificación.</p><?php endif;?>
</div></div></div>
<div class="col-lg-9 order-1"><div class="card shadow-sm"><div class="card-header bg-primary text-white d-flex flex-wrap align-items-center justify-content-between gap-2"><span>Vista previa · Hoja de Vida</span><small id="hm-preview-status" role="status"><?=$d?'PDF almacenado':'Sin documento seleccionado'?></small></div>
<div id="hm-empty" class="p-5 text-center text-muted" style="min-height:60vh;align-content:center" <?=$d?'hidden':''?>><i class="fa-regular fa-file-pdf fa-3x mb-3"></i><h6>Adjunte la Hoja de Vida original</h6><p class="small mb-0">Aquí se visualizarán todas las páginas del PDF, sin modificar su contenido.</p></div>
<iframe id="hm-preview" title="Hoja de Vida original" referrerpolicy="no-referrer" sandbox="allow-scripts" style="width:100%;height:clamp(600px,85vh,1200px);border:0;background:#f5f7fa" <?=$d?'':'hidden'?> <?php if($d):?>src="?id=<?=$id?>&amp;pdf=1#view=FitH"<?php endif;?>></iframe>
<div id="hm-preview-actions" class="card-footer text-end" <?=$d?'':'hidden'?>><a id="hm-open" class="btn btn-sm btn-outline-secondary" <?php if($d):?>href="?id=<?=$id?>&amp;pdf=1"<?php endif;?> target="_blank" rel="noopener noreferrer">Abrir PDF</a></div></div></div></div></div>
<?php if($canEdit&&$person):?>
<script>
(()=>{
 const input=document.getElementById('hm-file'),form=document.getElementById('hm-upload-form'),frame=document.getElementById('hm-preview'),empty=document.getElementById('hm-empty'),actions=document.getElementById('hm-preview-actions'),open=document.getElementById('hm-open'),status=document.getElementById('hm-preview-status'),hint=document.getElementById('hm-file-status'),clear=document.getElementById('hm-clear'),send=document.getElementById('hm-send');
 const stored=<?=$d?json_encode('?id='.$id.'&pdf=1'):'null'?>;
 let url=null,valid=false,seq=0;
 function revoke(){if(url){URL.revokeObjectURL(url);url=null;}}
 function show(src,label){frame.hidden=!src;empty.hidden=!!src;actions.hidden=!src;status.textContent=label;if(src){frame.src=src+'#view=FitH';open.href=src;}else{frame.removeAttribute('src');open.removeAttribute('href');}}
 function sync(){send.disabled=!valid||!form.elements.revisor.value||!form.elements.verificado.checked;}
 function reset(message,error=false){seq++;valid=false;revoke();input.value='';form.elements.verificado.checked=false;clear.hidden=true;hint.className='small mt-2 mb-3 '+(error?'text-danger':'text-muted');hint.textContent=message;show(stored,stored?'PDF almacenado':'Sin documento seleccionado');sync();}
 input.addEventListener('change',async()=>{
   const ticket=++seq;valid=false;form.elements.verificado.checked=false;sync();
   const file=input.files[0];revoke();if(!file){reset('Seleccione el PDF para visualizarlo antes de enviarlo.');return;}
   show(stored,stored?'PDF almacenado':'Validando archivo…');
   if(file.size<100||file.size>8*1024*1024){reset('El PDF debe tener un tamaño válido y no superar 8 MB.',true);return;}
   try{
     const header=await file.slice(0,5).text();const tail=await file.slice(Math.max(0,file.size-2048)).text();
     if(ticket!==seq)return;
     if(header!=='%PDF-'||!tail.includes('%%EOF')){reset('El archivo seleccionado no es un PDF válido.',true);return;}
     url=URL.createObjectURL(new Blob([file],{type:'application/pdf'}));
     show(url,'PDF seleccionado · Sin guardar');valid=true;clear.hidden=false;hint.className='small text-success mt-2 mb-3';hint.textContent=file.name+' · '+(file.size/1024/1024).toFixed(2)+' MB · Listo para verificar';sync();
   }catch(e){if(ticket===seq)reset('No se pudo leer el archivo seleccionado.',true);}
 });
 clear.addEventListener('click',()=>reset('Seleccione otro PDF para continuar.'));
 form.elements.revisor.addEventListener('change',sync);
 form.elements.verificado.addEventListener('change',sync);
 form.addEventListener('submit',e=>{if(!valid||!form.checkValidity()){e.preventDefault();sync();}});
 window.addEventListener('pagehide',revoke);
 sync();
})();
</script>
<?php endif;?>
<?php include __DIR__.'/../../../footer.php';?>
