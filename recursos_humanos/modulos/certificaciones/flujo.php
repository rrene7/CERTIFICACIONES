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
            $s=$db->prepare('SELECT u.id FROM cert_identidades i JOIN usuarios u ON u.id=i.usuario_id WHERE i.employee_id=? AND u.activo=1');
            $s->bind_param('i',$destino);$s->execute();$ok=$s->get_result()->fetch_assoc();$s->close();
            if (!$ok) throw new RuntimeException('Analista sin identidad vinculada');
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
