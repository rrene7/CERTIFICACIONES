<?php
declare(strict_types=1);
require_once __DIR__.'/firma_pin.php';

// Prueba de autorización: no constituye una firma ni concede un permiso reutilizable.
function cert_sign_test(mysqli $db,int $id,int $version,string $draftHash,string $contextHash,string $snapshot,string $pin,array $identity,array $config,bool $emit=false): bool {
    $actor=cert_actor($db);$eid=(int)($actor['employee_id']??0);
    if(!cert_actor_has($actor,'firmante')||!in_array(($_SESSION['cert_auth_source']??''),['rrhh2029','institutional_token'],true)||(int)($_SESSION['cert_employee_id']??0)!==$eid||!cert_directory_role_eligible($eid))throw new DomainException('Ingrese con su cuenta institucional de firmante.');
    if($snapshot===''||$version<1||!preg_match('/^[a-f0-9]{64}$/D',$draftHash)||!preg_match('/^[a-f0-9]{64}$/D',$contextHash))throw new DomainException('Documento no disponible.');
    $db->begin_transaction();
    try{
        $s=$db->prepare("SELECT s.estado,s.tipo_certificacion,f.etapa,f.analista_id,f.revisor_id,f.firmante_id FROM solicitudes_certificaciones s JOIN cert_flujo f ON f.solicitud_id=s.id WHERE s.id=? FOR UPDATE");
        $s->bind_param('i',$id);$s->execute();$flow=$s->get_result()->fetch_assoc();$s->close();
        if(!$flow||$flow['estado']!=='pendiente'||$flow['etapa']!=='firma'||(int)$flow['firmante_id']!==$eid||(int)$flow['analista_id']===$eid||(int)$flow['revisor_id']===$eid)throw new DomainException('La solicitud ya no está disponible para su firma.');
        $s=$db->prepare('SELECT version,pdf,contenido,autor_id FROM cert_borradores WHERE solicitud_id=? FOR UPDATE');
        $s->bind_param('i',$id);$s->execute();$draft=$s->get_result()->fetch_assoc();$s->close();
        if(!$draft||(int)$draft['version']!==$version||!hash_equals($draftHash,hash('sha256',$draft['pdf']))||(int)$draft['autor_id']!==(int)$flow['analista_id'])throw new DomainException('El documento cambió. Revise nuevamente.');
        $s=$db->prepare('SELECT version,hash_datos,analista_id FROM cert_validacion_datos WHERE solicitud_id=? FOR UPDATE');
        $s->bind_param('i',$id);$s->execute();$v=$s->get_result()->fetch_assoc();$s->close();
        if(!$v||(int)$v['version']!==$version||(int)$v['analista_id']!==(int)$flow['analista_id']||!hash_equals($v['hash_datos'],$snapshot))throw new DomainException('Los datos cambiaron. Devuelva el documento al revisor.');
        $s=$db->prepare('SELECT * FROM cert_firmantes_config WHERE employee_id=? FOR UPDATE');
        $s->bind_param('i',$eid);$s->execute();$cfg=$s->get_result()->fetch_assoc();$s->close();
        if(!$cfg||!$cfg['habilitado']||$cfg['cargo']!==$config['cargo']||$cfg['imagen']!==$config['imagen']||!hash_equals($cfg['sha256'],$config['sha256'])||!cert_sign_verify_file($cfg))throw new DomainException('La configuración de firma cambió o no está disponible.');
        if(!hash_equals($contextHash,cert_sign_test_context($id,$version,$draftHash,$draft['contenido'],$identity,$cfg)))throw new DomainException('La vista preliminar cambió. Revise nuevamente.');
        $row=cert_pin_get($db,$eid,true);
        if(!$row)throw new DomainException('Configure su PIN personal.');
        $ok=cert_pin_verify_locked($db,$eid,$pin,$row);
        if($ok&&$emit){
            if((!in_array($flow['tipo_certificacion'],['Policía activo','Policía inactivo','MNJ activo','MNJ inactivo','SIACAP','Desglose salarial','Certificación de puntajes — Activos','Certificación de puntajes — Inactivos'],true)&&cert_editor_extract($draft['contenido'])===null)||(int)$flow['revisor_id']<1||substr_count($draft['contenido'],'Firmante institucional pendiente de asignación.')!==1||cert_formato_pendiente($draft['contenido']))throw new DomainException('Documento no apto para emisión.');
            if(!preg_match('~^\[\[REF:[A-Z0-9]{1,20}/[A-Z0-9]{1,20}-[0-9]{1,10}/[0-9]{4}\]\]~',$draft['contenido']))throw new DomainException('Falta referencia de correspondencia.');
            $path=realpath(cert_sign_vault().DIRECTORY_SEPARATOR.$cfg['imagen']);
            if(!$path||!cert_sign_verify_file($cfg))throw new DomainException('Firma no disponible.');
            $pdf=cert_master_pdf(['tipo_certificacion'=>$flow['tipo_certificacion']],$draft['contenido'],$identity,$path);
            $finalHash=hash('sha256',$pdf);$signatureHash=$cfg['sha256'];$identityJson=json_encode($identity,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$uid=(int)$actor['usuario_id'];
            $s=$db->prepare('INSERT INTO cert_documentos_firmados(solicitud_id,version,firmante_id,usuario_id,pdf,sha256,hash_borrador,hash_firma,identidad_json,hash_contexto) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $s->bind_param('iiiissssss',$id,$version,$eid,$uid,$pdf,$finalHash,$draftHash,$signatureHash,$identityJson,$contextHash);$s->execute();$s->close();
            $s=$db->prepare("UPDATE cert_flujo SET etapa='firmada' WHERE solicitud_id=? AND etapa='firma'");$s->bind_param('i',$id);$s->execute();if($s->affected_rows!==1)throw new DomainException('La etapa cambió.');$s->close();
            $dest=(int)$flow['revisor_id'];$note='Versión '.$version.'; SHA-256 PDF: '.$finalHash;
            $s=$db->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,'firmar','firma','firmada',?,?)");
            $s->bind_param('iiis',$id,$eid,$dest,$note);$s->execute();$s->close();
            $db->commit();return true;
        }
        $action=$ok?'prueba_pin_correcta':'prueba_pin_fallida';
        $note=$ok?'Prueba sin emisión. Versión '.$version.'; SHA-256 borrador: '.$draftHash.'; contexto: '.$contextHash:'PIN incorrecto en prueba de autorización.';
        $s=$db->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,?,'firma','firma',NULL,?)");
        $s->bind_param('iiss',$id,$eid,$action,$note);$s->execute();$s->close();
        $db->commit();return $ok;
    }catch(Throwable $e){$db->rollback();throw $e;}
}
function cert_signed_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_documentos_firmados (
        solicitud_id BIGINT UNSIGNED PRIMARY KEY,version INT UNSIGNED NOT NULL,
        firmante_id BIGINT UNSIGNED NOT NULL,usuario_id BIGINT UNSIGNED NOT NULL,
        pdf MEDIUMBLOB NOT NULL,sha256 CHAR(64) NOT NULL,hash_borrador CHAR(64) NOT NULL,
        hash_firma CHAR(64) NOT NULL,identidad_json TEXT NOT NULL,hash_contexto CHAR(64) NOT NULL,
        fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_sign_test_context(int $id,int $version,string $draftHash,string $body,array $identity,array $cfg): string {
    return hash('sha256',json_encode([$id,$version,$draftHash,hash('sha256',$body),$identity,$cfg['imagen'],$cfg['sha256'],$cfg['cargo'],(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
