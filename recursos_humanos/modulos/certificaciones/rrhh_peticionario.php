<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_dependencia.php';

/* Configuración privada fuera del directorio público de Apache. */
function cert_rrhh_config(): array {
    $path = getenv('CERT_RRHH_CONFIG') ?: 'C:/certificaciones_privado/rrhh_rendicion.local.php';
    if (!is_file($path)) throw new RuntimeException('Configuración RRHH pendiente');
    $cfg = require $path;
    if (!is_array($cfg) || empty($cfg['user']) || !isset($cfg['password'])) {
        throw new RuntimeException('Configuración RRHH inválida');
    }
    return $cfg;
}

function cert_rrhh_peticionario(mysqli $conn): ?array {
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    if (!$uid) return null;
    $cfg = cert_rrhh_config();
    require_once __DIR__.'/accesos.php';
    cert_access_install($conn);
    $actor=cert_actor($conn);
    $eid=(int)($actor['employee_id']??0);
    if(!$eid || !cert_actor_has($actor,'solicitante'))return null;
    if(in_array(($_SESSION['cert_auth_source']??''),['rrhh2029','institutional_token'],true) && (int)($_SESSION['cert_employee_id']??0)!==$eid)return null;
    $st = $conn->prepare('SELECT id FROM usuarios WHERE id=? AND activo=1 LIMIT 1');
    $st->bind_param('i',$uid);
    $st->execute();
    $active = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$active) return null;
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=rrhh2029;charset=utf8mb4', $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false
    ]);
    $q=$pdo->prepare("SELECT e.id, e.legacy_position AS posicion,
        CONCAT_WS(' ',NULLIF(TRIM(e.first_name),''),NULLIF(TRIM(e.last_name),'')) AS nombre,
        e.document_number AS cedula,e.social_security AS nss,r.name AS rango,
        s.name AS estado_rrhh,s.is_active,s.is_inactive,s.is_vacant,
        e.current_moi_unit_id,e.official_retirement_date AS fecha_jubilacion,
        e.phone_primary_external AS telefono
        FROM employees e LEFT JOIN ranks r ON r.id=e.rank_id
        LEFT JOIN statuses s ON s.id=e.status_id
        WHERE e.id=? AND e.is_position_placeholder=0 LIMIT 1");
    $q->execute([$eid]);
    $row=$q->fetch();
    if (!$row || (int)$row['is_vacant']===1) return null;
    $q->closeCursor();
    $status=mb_strtolower((string)$row['estado_rrhh'],'UTF-8');
    if (preg_match('/fallecid|difunt|q\.?e\.?p\.?d/iu',$status)) $row['estado']='Q.E.P.D.';
    elseif (preg_match('/jubilad|retirad/iu',$status)) $row['estado']='Jubilado';
    elseif ((int)$row['is_active']===1) $row['estado']='Activo';
    elseif ((int)$row['is_inactive']===1) $row['estado']='Inactivo';
    else throw new RuntimeException('Estado laboral sin correspondencia');
    $row['lugar_trabajo']=cert_rrhh_dependencia($pdo,(int)$row['current_moi_unit_id']);
    if (!$row['lugar_trabajo'] || !$row['nombre'] || !$row['cedula'] || !$row['rango']) {
        throw new RuntimeException('Datos institucionales incompletos');
    }
    if ($row['estado']==='Q.E.P.D.') throw new RuntimeException('Solicitud de fallecido requiere validación de representante');
    return $row;
}
