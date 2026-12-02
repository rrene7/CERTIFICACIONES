<?php
declare(strict_types=1);
require_once __DIR__.'/accesos.php';

function cert_work_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_flujo (
        solicitud_id BIGINT UNSIGNED PRIMARY KEY,
        etapa VARCHAR(30) NOT NULL DEFAULT 'pendiente',
        analista_id BIGINT UNSIGNED NULL,
        revisor_id BIGINT UNSIGNED NULL,
        firmante_id BIGINT UNSIGNED NULL,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_etapa(etapa), INDEX idx_analista(analista_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cert_flujo_auditoria (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        solicitud_id BIGINT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL,
        accion VARCHAR(40) NOT NULL,
        anterior VARCHAR(30) NOT NULL,
        nuevo VARCHAR(30) NOT NULL,
        destino_id BIGINT UNSIGNED NULL,
        observacion TEXT NOT NULL,
        fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_solicitud(solicitud_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_work_reception(mysqli $db,int $id,string $accion,int $destino,string $nota): void {
    if (!in_array($accion,['recibir','asignar','reasignar','devolver_solicitud'],true)) throw new RuntimeException('Acción no disponible');
    if ($id<1 || mb_strlen($nota)>1000 || (in_array($accion,['reasignar','devolver_solicitud'],true) && trim($nota)==='')) throw new RuntimeException('Datos incompletos');
    $db->begin_transaction();
    try {
        $actor=cert_actor($db);
        $role=$accion==='reasignar'?'supervisor':'recepcion';
        if (!cert_actor_has($actor,$role)) throw new RuntimeException('Acceso denegado');
        $s=$db->prepare("SELECT estado FROM solicitudes_certificaciones WHERE id=? FOR UPDATE");
        $s->bind_param('i',$id);$s->execute();$req=$s->get_result()->fetch_assoc();$s->close();
        if (!$req || $req['estado']!=='pendiente') throw new RuntimeException('Solicitud no disponible para este flujo');
        $s=$db->prepare("INSERT IGNORE INTO cert_flujo(solicitud_id) VALUES (?)");
        $s->bind_param('i',$id);$s->execute();$s->close();
        $s=$db->prepare("SELECT etapa,analista_id FROM cert_flujo WHERE solicitud_id=? FOR UPDATE");
        $s->bind_param('i',$id);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();
        $before=$row['etapa'];$analista=$row['analista_id'];
        if ($accion==='reasignar') {
            if ($before!=='asignada') throw new RuntimeException('Etapa inválida');
            $after='asignada';
        } else {
            $rule=cert_workflow_rules()[$accion];
            if ($before!==$rule[1]) throw new RuntimeException('La solicitud cambió de etapa');
            $after=$rule[2];
        }
        if (in_array($accion,['asignar','reasignar'],true)) {
            $a=cert_access_get($db,$destino);
            if (!$a['habilitado'] || !in_array('analista',$a['roles'],true)) throw new RuntimeException('Analista no habilitado');
            if (!cert_directory_role_eligible($destino)) throw new RuntimeException('Analista no activo en RRHH');
            $analista=$destino;
        }
        $s=$db->prepare('UPDATE cert_flujo SET etapa=?,analista_id=? WHERE solicitud_id=?');
        $s->bind_param('sii',$after,$analista,$id);$s->execute();$s->close();
        $destinoAudit=$destino?:null;$uid=$actor['employee_id'];
        $s=$db->prepare('INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,?,?,?,?,?)');
        $s->bind_param('iisssis',$id,$uid,$accion,$before,$after,$destinoAudit,$nota);$s->execute();$s->close();
        $db->commit();
    }catch(Throwable $e){$db->rollback();throw $e;}
}

require_once __DIR__.'/formatos_certificacion.php';

/** Revisión de una versión concreta. Nunca modifica el PDF del analista. */
function cert_work_review(mysqli $db,int $id,int $version,string $action,int $signer,string $note,string $snapshot): void {
    if(!in_array($action,['corregir','remitir_firma'],true)||$version<1||mb_strlen($note)>1000||($action==='corregir'&&trim($note)===''))throw new DomainException('Complete los datos de revisión.');
    $db->begin_transaction();
    try {
        $actor=cert_actor($db);
        if(!cert_actor_has($actor,'revisor'))throw new DomainException('Acceso denegado.');
        $eid=(int)$actor['employee_id'];
        $s=$db->prepare("SELECT s.estado,f.etapa,f.analista_id,f.revisor_id FROM solicitudes_certificaciones s JOIN cert_flujo f ON f.solicitud_id=s.id WHERE s.id=? FOR UPDATE");
        $s->bind_param('i',$id);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();
        if(!$row||$row['estado']!=='pendiente'||$row['etapa']!=='revision'||(int)$row['revisor_id']!==$eid)throw new DomainException('La solicitud ya no está asignada a su revisión.');
        $s=$db->prepare('SELECT version,contenido,autor_id FROM cert_borradores WHERE solicitud_id=? FOR UPDATE');
        $s->bind_param('i',$id);$s->execute();$draft=$s->get_result()->fetch_assoc();$s->close();
        if(!$draft||(int)$draft['version']!==$version)throw new DomainException('El borrador cambió. Recargue la página.');
        $after='asignada';$dest=(int)$row['analista_id'];$assignedSigner=null;
        if($action==='remitir_firma'){
            if($snapshot===''||cert_formato_pendiente($draft['contenido']))throw new DomainException('El documento tiene datos pendientes.');
            $s=$db->prepare('SELECT version,hash_datos,analista_id FROM cert_validacion_datos WHERE solicitud_id=? FOR UPDATE');
            $s->bind_param('i',$id);$s->execute();$v=$s->get_result()->fetch_assoc();$s->close();
            if(!$v||(int)$v['version']!==$version||(int)$v['analista_id']!==(int)$row['analista_id']||(int)$draft['autor_id']!==(int)$row['analista_id']||!hash_equals($v['hash_datos'],$snapshot))throw new DomainException('Los datos cambiaron o falta validación. Devuelva al analista.');
            $a=cert_access_get($db,$signer);
            if(!$a['habilitado']||!in_array('firmante',$a['roles'],true)||!cert_directory_role_eligible($signer))throw new DomainException('Seleccione un firmante habilitado y activo.');
            if($signer===$eid||$signer===(int)$row['analista_id'])throw new DomainException('El firmante debe ser distinto del analista y revisor.');
            $after='firma';$dest=$signer;$assignedSigner=$signer;
        } else {
            $s=$db->prepare('DELETE FROM cert_validacion_datos WHERE solicitud_id=?');
            $s->bind_param('i',$id);$s->execute();$s->close();
        }
        $s=$db->prepare('UPDATE cert_flujo SET etapa=?,firmante_id=? WHERE solicitud_id=?');
        $s->bind_param('sii',$after,$assignedSigner,$id);$s->execute();$s->close();
        $s=$db->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,?,'revision',?,?,?)");
        $s->bind_param('iissis',$id,$eid,$action,$after,$dest,$note);$s->execute();$s->close();
        $db->commit();
    }catch(Throwable $e){$db->rollback();throw $e;}
}

/** Devuelve la versión asignada al firmante, sin alterar sus bytes. */
function cert_work_sign_return(mysqli $db,int $id,int $version,string $note): void {
    $note=trim($note);
    if($id<1||$version<1||$note===''||mb_strlen($note)>1000)throw new DomainException('Indique las observaciones para el revisor.');
    $db->begin_transaction();
    try{
        $actor=cert_actor($db);
        if(!cert_actor_has($actor,'firmante'))throw new DomainException('Acceso denegado.');
        $eid=(int)$actor['employee_id'];
        $s=$db->prepare("SELECT s.estado,f.etapa,f.firmante_id,f.revisor_id FROM solicitudes_certificaciones s JOIN cert_flujo f ON f.solicitud_id=s.id WHERE s.id=? FOR UPDATE");
        $s->bind_param('i',$id);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();
        if(!$row||$row['estado']!=='pendiente'||$row['etapa']!=='firma'||(int)$row['firmante_id']!==$eid)throw new DomainException('La solicitud ya no está asignada a su firma.');
        $dest=(int)$row['revisor_id'];
        if($dest<1)throw new DomainException('No existe revisor asignado.');
        $s=$db->prepare('SELECT version FROM cert_borradores WHERE solicitud_id=? FOR UPDATE');
        $s->bind_param('i',$id);$s->execute();$draft=$s->get_result()->fetch_assoc();$s->close();
        if(!$draft||(int)$draft['version']!==$version)throw new DomainException('El borrador cambió. Recargue la página.');
        $s=$db->prepare("UPDATE cert_flujo SET etapa='revision',firmante_id=NULL WHERE solicitud_id=?");
        $s->bind_param('i',$id);$s->execute();$s->close();
        $s=$db->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,'devolver_firma','firma','revision',?,?)");
        $s->bind_param('iiis',$id,$eid,$dest,$note);$s->execute();$s->close();
        $db->commit();
    }catch(Throwable $e){$db->rollback();throw $e;}
}
