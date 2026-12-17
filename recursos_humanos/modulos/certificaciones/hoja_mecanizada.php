<?php
declare(strict_types=1);
ob_start(); // Eliminar salida accidental de archivos locales antes de responder con PDF o redirección.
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
    header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'; base-uri 'none'");header('Content-Disposition: '.(isset($_GET['descargar'])?'attachment':'inline').'; filename="hoja-mecanizada-'.$id.'.pdf"');while(ob_get_level()>0){if(!ob_end_clean())break;}echo $d['pdf'];exit;
 }
 $person=null;
 if(($canEdit||$canReview)&&$employee>0){$pdo=cert_directory_db();$s=$pdo->prepare("SELECT CONCAT_WS(' ',first_name,last_name) nombre,document_number cedula,legacy_position posicion FROM employees WHERE id=? AND is_position_placeholder=0");$s->execute([$employee]);$person=$s->fetch();}
 if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit(empty($_POST)&&!empty($_SERVER['CONTENT_LENGTH'])?'La carga supera el límite de PHP o la solicitud no pudo procesarse. Verifique post_max_size y upload_max_filesize.':'Sesión expirada');}
    $action=(string)($_POST['accion']??'');$version=(int)($_POST['version']??0);$note=trim((string)($_POST['nota']??''));
    try{
      if(!in_array($action,['guardar_pdf','enviar','aprobar','corregir','entregar'],true)||mb_strlen($note)>500)throw new DomainException('Acción o nota inválida.');
      $bytes=null;$target=0;
      if(in_array($action,['guardar_pdf','enviar'],true)){
         if(!$canEdit||!$person)throw new DomainException('La identidad o asignación no está disponible.');
         if($action==='enviar'){
            if(($_POST['verificado']??'')!=='1')throw new DomainException('Verifique la identidad y el PDF original.');
            $target=(int)($_POST['revisor']??0);$access=cert_access_get($conn,$target);
            if(!$access['habilitado']||!in_array('revisor',$access['roles'],true)||!cert_directory_role_eligible($target))throw new DomainException('Seleccione un revisor habilitado.');
         }
         $file=$_FILES['original']??[];$uploadError=$file['error']??UPLOAD_ERR_NO_FILE;
         if($uploadError!==UPLOAD_ERR_NO_FILE){
            if($uploadError!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??'')||$file['size']<100||$file['size']>8*1024*1024)throw new DomainException('No se pudo cargar el PDF original. Máximo 8 MB y sujeto al límite de PHP.');
            $bytes=file_get_contents($file['tmp_name']);
            if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-')||!str_contains(substr($bytes,-2048),'%%EOF')||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!=='application/pdf')throw new DomainException('El archivo no es un PDF válido.');
         }elseif($action==='guardar_pdf'||!$d){throw new DomainException('Adjunte el PDF original de RRHH2029.');}
      }
      // The PDF is stored intact as a MEDIUMBLOB. Reject an oversized packet before
      // executing the insert, since MariaDB can close the connection in that case.
      if($bytes!==null){
          $limitRow=$conn->query('SELECT @@SESSION.max_allowed_packet AS session_limit, @@GLOBAL.max_allowed_packet AS global_limit')->fetch_assoc();
          $packetLimit=min((int)$limitRow['session_limit'],(int)$limitRow['global_limit']);
          if($packetLimit<strlen($bytes)+65536)throw new DomainException('El PDF ocupa '.number_format(strlen($bytes)/1048576,2).' MB y supera el límite de paquetes de MySQL ('.number_format($packetLimit/1048576,2).' MB, incluido margen de protocolo). Solicite configurar max_allowed_packet en 32M y vuelva a cargar el PDF. No se cambió la etapa de la solicitud.');
      }
      $conn->begin_transaction();
      try{
        $fresh=$load(true);$current=$read(true);$a=cert_actor($conn);
        if(!$fresh||!$a||(int)$a['employee_id']!==$eid||(int)($fresh['beneficiario_id']??$fresh['titular_id']??0)!==$employee||(int)($current['version']??0)!==$version)throw new DomainException('La solicitud cambió. Recargue la página.');
        $before=$fresh['etapa'];$after=$before;$dest=null;
        if(in_array($action,['guardar_pdf','enviar'],true)){
           if($before!=='asignada'||$fresh['estado']!=='pendiente'||(int)$fresh['analista_id']!==$eid||!cert_actor_has($a,'analista'))throw new DomainException('Asignación no disponible.');
           if($bytes!==null){
              $hash=hash('sha256',$bytes);
              $s=$conn->prepare('INSERT INTO cert_hojas_mecanizadas(solicitud_id,employee_id,pdf,sha256,analista_id) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE employee_id=VALUES(employee_id),pdf=VALUES(pdf),sha256=VALUES(sha256),analista_id=VALUES(analista_id),revisor_id=NULL,version=version+1');
              $s->bind_param('iissi',$id,$employee,$bytes,$hash,$eid);$s->execute();$s->close();
           }else{
              if(!$current||(int)$current['employee_id']!==$employee||(int)$current['analista_id']!==$eid||!hash_equals($current['sha256'],hash('sha256',$current['pdf']))||!hash_equals($current['sha256'],(string)($_POST['hash_pdf']??'')))throw new DomainException('El PDF almacenado cambió o no es íntegro. Cárguelo nuevamente.');
              $hash=$current['sha256'];
           }
           if($action==='enviar'){
              $after='revision';$dest=$target;$note='PDF original aportado por analista; identidad verificada. SHA-256: '.$hash;
              $s=$conn->prepare("UPDATE cert_flujo SET etapa='revision',revisor_id=?,firmante_id=NULL WHERE solicitud_id=?");$s->bind_param('ii',$target,$id);$s->execute();$s->close();
           }else{$note='PDF original guardado para vista previa, pendiente de verificación y envío. SHA-256: '.$hash;}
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
      }catch(Throwable $ex){try{$conn->rollback();}catch(Throwable $rollbackError){error_log('Hoja mecanizada: rollback no disponible, código '.(string)$rollbackError->getCode());}throw $ex;}
      header('Location: '.(in_array($action,['entregar','guardar_pdf'],true)?'hoja_mecanizada.php?id='.$id.'&ok=1':'panel.php?tab='.($action==='enviar'?'analista':'revisor').'&ok=1'));exit;
    }catch(DomainException $ex){$error=$ex->getMessage();}catch(Throwable $ex){error_log('Hoja mecanizada operación: '.get_class($ex).' código '.(string)$ex->getCode());
       if($ex instanceof mysqli_sql_exception&&in_array((int)$ex->getCode(),[1153,2006,2013],true)){
          http_response_code(503);
          exit('Se interrumpió la conexión MySQL al procesar el PDF. Código: '.(int)$ex->getCode().'. Verifique max_allowed_packet (recomendado 32M para archivos de hasta 8 MB) y el estado del servicio. Abra de nuevo la solicitud y confirme su etapa antes de reintentar.');
       }
       $error='No se pudo guardar o procesar el PDF. Verifique el tamaño permitido y la conexión de datos.';if(in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))$error.=' Código: '.(string)$ex->getCode();}
 }
 $reviewers=$canEdit?cert_directory_role($conn,'revisor'):[];
 $back=$canEdit?'analista':($canReview||$canDeliver?'revisor':($owner?'mis':($canFollow?'presencial':'supervisor')));
}catch(Throwable $ex){error_log('Hoja mecanizada: '.get_class($ex).' código '.(string)$ex->getCode());http_response_code(503);exit('No se pudo cargar la Hoja mecanizada.'.(in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)?' Código: '.hm_e((string)$ex->getCode()):''));}
$certSensitivePage=true;
include __DIR__.'/../../../header.php';
?>
<div class="container py-3" style="max-width:1450px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 style="color:#003366">Hoja mecanizada · Hoja de Vida</h4><small class="text-muted">Solicitud #<?=$id?> · No requiere firma</small></div><a href="panel.php?tab=<?=hm_e($back)?>" class="btn btn-sm btn-outline-secondary">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=hm_e($error)?></div><?php elseif(isset($_GET['ok'])):?><div class="alert alert-success py-2">PDF guardado. Revise el documento antes de enviarlo.</div><?php endif;?>
<div class="row g-3"><div class="col-lg-3 order-2"><div class="card"><div class="card-header bg-primary text-white">Control del documento</div><div class="card-body p-3">
<?php if($person):?><strong><?=hm_e($person['nombre'])?></strong><p class="small text-muted"><?=hm_e($person['cedula'])?> · Posición <?=hm_e($person['posicion']??'No registrada')?></p><?php endif;?>
<?php if($canEdit&&$person):?>
<a href="/rrhh2029/public/index.php?route=%2Femployees%2Fdossier-print&amp;id=<?=$employee?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary mb-3">Abrir Hoja de Vida en RRHH2029</a>
<p class="small">Inicie sesión en RRHH2029 si se solicita. Use su función de impresión para guardar el PDF original y adjúntelo aquí sin modificaciones.</p>
<form id="hm-upload-form" method="post" enctype="multipart/form-data" data-stored="<?=hm_e($d?'?id='.$id.'&pdf=1':'')?>"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)($d['version']??0)?>"><input type="hidden" name="hash_pdf" value="<?=hm_e($d['sha256']??'')?>">
<label class="form-label small" for="hm-file">PDF original (máximo 8 MB)</label><input id="hm-file" name="original" type="file" accept="application/pdf,.pdf" class="form-control form-control-sm" <?=$d?'':'required'?>><div id="hm-file-status" class="small text-muted mt-2 mb-3" role="status"><?=$d?'PDF almacenado. Puede seleccionar otro para reemplazarlo.':'Seleccione el PDF para visualizarlo antes de enviarlo.'?></div><button id="hm-clear" type="button" class="btn btn-sm btn-outline-secondary w-100 mb-3" hidden>Quitar PDF seleccionado</button>
<button type="submit" name="accion" value="guardar_pdf" formnovalidate class="btn btn-sm btn-outline-primary w-100 mb-3">Cargar y guardar PDF para revisar</button>
<label class="form-label small">Revisor</label><select name="revisor" class="form-select form-select-sm mb-3" required><option value="">Seleccione</option><?php foreach($reviewers as $v):?><option value="<?=(int)$v['employee_id']?>"><?=hm_e($v['nombre'])?></option><?php endforeach;?></select>
<label class="form-check small mb-3"><input class="form-check-input" name="verificado" type="checkbox" value="1" required> Confirmo que el PDF original pertenece al funcionario indicado.</label><button id="hm-send" name="accion" value="enviar" class="btn btn-sm btn-primary w-100">Guardar y enviar a revisión</button></form>
<?php elseif($canReview&&$d):?>
<p class="small">Revise la identidad y contenido del PDF. No se requiere firma ni PIN.</p><form method="post"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$d['version']?>"><input type="hidden" name="hash_pdf" value="<?=hm_e($d['sha256'])?>"><label class="form-check small mb-3"><input class="form-check-input" type="checkbox" name="verificado" value="1" required> Verifiqué que el documento original corresponde al funcionario.</label><button name="accion" value="aprobar" class="btn btn-sm btn-primary w-100">Aprobar y despachar sin firma</button></form>
<form method="post" class="mt-3"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$d['version']?>"><textarea class="form-control form-control-sm mb-2" name="nota" required maxlength="500" placeholder="Motivo de devolución"></textarea><button name="accion" value="corregir" class="btn btn-sm btn-outline-secondary w-100">Devolver al analista</button></form>
<?php elseif($r['etapa']==='despachada'&&$d):?><p class="text-success">Documento aprobado y despachado sin firma.</p><a class="btn btn-sm btn-outline-success mb-3" href="?id=<?=$id?>&amp;pdf=1&amp;descargar=1">Descargar Hoja de Vida</a>
<?php if($canDeliver&&$r['consentimiento']):?><form method="post"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$d['version']?>"><textarea name="nota" class="form-control form-control-sm mb-2" required minlength="10" maxlength="500" placeholder="Referencia de entrega"></textarea><label class="form-check small mb-2"><input name="verificado" type="checkbox" value="1" class="form-check-input" required> Confirmo la entrega efectuada.</label><button name="accion" value="entregar" class="btn btn-sm btn-primary">Registrar entrega</button></form><?php endif;?>
<?php else:?><p class="text-muted">Identidad o documento pendiente de verificación.</p><?php endif;?>
</div></div></div>
<div class="col-lg-9 order-1"><div class="card shadow-sm"><div class="card-header bg-primary text-white d-flex flex-wrap align-items-center justify-content-between gap-2"><span>Vista previa · Hoja de Vida</span><small id="hm-preview-status" role="status"><?=$d?'PDF almacenado':'Sin documento seleccionado'?></small></div>
<div id="hm-empty" class="p-5 text-center text-muted" style="min-height:60vh;align-content:center" <?=$d?'hidden':''?>><i class="fa-regular fa-file-pdf fa-3x mb-3"></i><h6>Adjunte la Hoja de Vida original</h6><p class="small mb-0">Aquí se visualizarán todas las páginas del PDF, sin modificar su contenido.</p></div>
<iframe id="hm-preview" title="Hoja de Vida original" referrerpolicy="no-referrer" style="width:100%;height:clamp(600px,85vh,1200px);border:0;background:#f5f7fa" <?=$d?'':'hidden'?> <?php if($d):?>src="?id=<?=$id?>&amp;pdf=1#view=FitH"<?php endif;?>></iframe>
<div id="hm-preview-actions" class="card-footer text-end" <?=$d?'':'hidden'?>><a id="hm-open" class="btn btn-sm btn-outline-secondary" <?php if($d):?>href="?id=<?=$id?>&amp;pdf=1"<?php endif;?> target="_blank" rel="noopener noreferrer">Abrir PDF</a></div></div></div></div></div>
<?php if($canEdit&&$person):?>
<script src="assets/hoja_mecanizada.js?v=2" defer></script>
<?php endif;?>
<?php include __DIR__.'/../../../footer.php';?>
