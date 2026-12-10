<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/accesos.php';
require_once __DIR__.'/atencion_presencial.php';
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$uid=(int)($_SESSION['usuario_id']??0);
if(!$id||!$uid){http_response_code(403);exit('Acceso denegado');}
try{
 $s=$conn->prepare("SELECT s.usuario_id,s.estado,s.archivo_solicitud,s.archivo_pdf,f.etapa,f.analista_id,f.revisor_id,f.firmante_id FROM solicitudes_certificaciones s LEFT JOIN cert_flujo f ON f.solicitud_id=s.id WHERE s.id=?");
 $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();
 $s=$conn->prepare('SELECT id FROM usuarios WHERE id=? AND activo=1');$s->bind_param('i',$uid);$s->execute();$active=$s->get_result()->fetch_assoc();$s->close();
 if(!$r||!$active){http_response_code(404);exit('Documento no disponible');}
 cert_presencial_install($conn);
 $presencial=cert_presencial_get($conn,$id);
 $owner=(int)$r['usuario_id']===$uid&&(!$presencial||cert_presencial_allowed($conn));
 $a=cert_actor($conn);$eid=(int)($a['employee_id']??0);
 $stage=$r['etapa']??$r['estado'];
 $allowed=$owner||cert_actor_has($a,'supervisor')||(cert_actor_has($a,'recepcion')&&in_array($stage,['pendiente','recibida','subsanacion'],true))||(cert_actor_has($a,'analista')&&$eid===(int)$r['analista_id'])||(cert_actor_has($a,'revisor')&&$eid===(int)$r['revisor_id'])||(cert_actor_has($a,'firmante')&&$eid===(int)$r['firmante_id']);
 $final=isset($_GET['final']);
 if(!$allowed||($final&&$r['estado']!=='completada')){http_response_code(403);exit('Acceso denegado');}
 $rel=(string)$r[$final?'archivo_pdf':'archivo_solicitud'];
 $root=realpath(__DIR__.'/../../..');
 $base=realpath($final?$root.'/uploads/certificaciones':__DIR__.'/pdfs');
 $file=$root&&$rel!==''?realpath($root.'/'.ltrim($rel,'/')):false;
 if(!$base||!$file||dirname($file)!==$base||!is_file($file)||strtolower(pathinfo($file,PATHINFO_EXTENSION))!=='pdf'){http_response_code(404);exit('Documento no disponible');}
 header('Content-Type: application/pdf');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('Content-Disposition: inline; filename="certificacion-'.$id.'.pdf"');readfile($file);
}catch(Throwable $e){error_log('Certificaciones: documento '.get_class($e));http_response_code(503);exit('Documento no disponible');}
