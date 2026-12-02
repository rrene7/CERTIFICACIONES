<?php
declare(strict_types=1);
require_once __DIR__.'/firma_pin.php';

// Prueba de autorización: no constituye una firma ni concede un permiso reutilizable.
function cert_sign_test(mysqli $db,int $id,int $version,string $draftHash,string $contextHash,string $snapshot,string $pin,array $identity,array $config): bool {
    $actor=cert_actor($db);$eid=(int)($actor['employee_id']??0);
    if(!cert_actor_has($actor,'firmante')||($_SESSION['cert_auth_source']??'')!=='rrhh2029'||(int)($_SESSION['cert_employee_id']??0)!==$eid||!cert_directory_role_eligible($eid))throw new DomainException('Ingrese con su cuenta institucional de firmante.');
    if($snapshot===''||$version<1||!preg_match('/^[a-f0-9]{64}$/D',$draftHash)||!preg_match('/^[a-f0-9]{64}$/D',$contextHash))throw new DomainException('Documento no disponible.');
    $db->begin_transaction();
    try{
        $s=$db->prepare("SELECT s.estado,f.etapa,f.analista_id,f.revisor_id,f.firmante_id FROM solicitudes_certificaciones s JOIN cert_flujo f ON f.solicitud_id=s.id WHERE s.id=? FOR UPDATE");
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
        $action=$ok?'prueba_pin_correcta':'prueba_pin_fallida';
        $note=$ok?'Prueba sin emisión. Versión '.$version.'; SHA-256 borrador: '.$draftHash.'; contexto: '.$contextHash:'PIN incorrecto en prueba de autorización.';
        $s=$db->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,?,'firma','firma',NULL,?)");
        $s->bind_param('iiss',$id,$eid,$action,$note);$s->execute();$s->close();
        $db->commit();return $ok;
    }catch(Throwable $e){$db->rollback();throw $e;}
}
function cert_sign_test_context(int $id,int $version,string $draftHash,string $body,array $identity,array $cfg): string {
    return hash('sha256',json_encode([$id,$version,$draftHash,hash('sha256',$body),$identity,$cfg['imagen'],$cfg['sha256'],$cfg['cargo'],(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
