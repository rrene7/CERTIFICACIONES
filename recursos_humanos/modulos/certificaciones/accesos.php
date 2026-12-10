<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_peticionario.php';

function cert_roles(): array {
    return ['solicitante'=>'Solicitante','recepcion'=>'Recepción','analista'=>'Analista','revisor'=>'Revisor','firmante'=>'Firmante','supervisor'=>'Supervisor','administrador'=>'Administrador','atencion_presencial'=>'Atención presencial'];
}
function cert_access_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_accesos (
        employee_id BIGINT UNSIGNED PRIMARY KEY, habilitado TINYINT NOT NULL DEFAULT 0,
        roles_json TEXT NOT NULL, actualizado_por BIGINT UNSIGNED NOT NULL,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cert_identidades (
        usuario_id BIGINT UNSIGNED PRIMARY KEY, employee_id BIGINT UNSIGNED NOT NULL UNIQUE,
        vinculado_por BIGINT UNSIGNED NOT NULL, vinculado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cert_accesos_auditoria (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, employee_id BIGINT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL, anterior TEXT, nuevo TEXT NOT NULL,
        fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_access_get(mysqli $db,int $employee): array {
    $s=$db->prepare('SELECT habilitado,roles_json FROM cert_accesos WHERE employee_id=?');
    $s->bind_param('i',$employee);$s->execute();
    $r=$s->get_result()->fetch_assoc();$s->close();
    if (!$r || !(bool)$r['habilitado']) return ['habilitado'=>false,'roles'=>[]];
    $roles=array_values(array_intersect(array_keys(cert_roles()),(array)json_decode($r['roles_json'],true)));
    // Solicitar para sí mismo es un permiso base de todo funcionario habilitado.
    // Los demás roles siguen siendo explícitos.
    if (!in_array('solicitante',$roles,true)) $roles[]='solicitante';
    return ['habilitado'=>true,'roles'=>$roles];
}
function cert_directory_db(): PDO {
    $c=cert_rrhh_config();
    if (isset($c['enabled']) && !$c['enabled']) throw new RuntimeException('RRHH deshabilitado');
    return new PDO('mysql:host=127.0.0.1;port=3306;dbname=rrhh2029;charset=utf8mb4',$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
// Contrato de transiciones: no implica firma electrónica ni despacho efectivo.
function cert_workflow_rules(): array {
    return [
        'recibir'=>['recepcion','pendiente','recibida'],
        'asignar'=>['recepcion','recibida','asignada'],
        'devolver_solicitud'=>['recepcion','recibida','subsanacion'],
        'subsanar'=>['solicitante','subsanacion','pendiente'],
        'elaborar'=>['analista','asignada','revision'],
        'corregir'=>['revisor','revision','asignada'],
        'remitir_firma'=>['revisor','revision','firma'],
        'devolver_firma'=>['firmante','firma','revision'],
        'firmar'=>['firmante','firma','firmada'],
        'despachar'=>['revisor','firmada','despachada']
    ];
}

/** Identidad local transitoria; en el futuro se resolverá mediante SSO verificado. */
function cert_actor(mysqli $db): ?array {
    $uid=(int)($_SESSION['usuario_id']??0);
    if (!$uid) return null;
    $s=$db->prepare('SELECT i.employee_id FROM cert_identidades i JOIN usuarios u ON u.id=i.usuario_id WHERE i.usuario_id=? AND u.activo=1');
    $s->bind_param('i',$uid);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();
    if (!$r) return null;
    $id=(int)$r['employee_id'];$a=cert_access_get($db,$id);
    if (!$a['habilitado']) return null;
    return ['usuario_id'=>$uid,'employee_id'=>$id,'roles'=>$a['roles']];
}
function cert_actor_has(?array $actor,string $role): bool {
    return $actor!==null && in_array($role,$actor['roles'],true);
}

/** Funcionarios habilitados por identidad RRHH, sin exigir una cuenta local. */
function cert_directory_role(mysqli $db,string $role): array {
    if (!isset(cert_roles()[$role])) throw new InvalidArgumentException('Rol inválido');
    $ids=[];
    $res=$db->query('SELECT employee_id,roles_json FROM cert_accesos WHERE habilitado=1');
    while($row=$res->fetch_assoc()) {
        if(in_array($role,(array)json_decode($row['roles_json'],true),true)) $ids[]=(int)$row['employee_id'];
    }
    if(!$ids) return [];
    $pdo=cert_directory_db();
    $out=[];
    foreach(array_chunk($ids,200) as $chunk) {
        $marks=implode(',',array_fill(0,count($chunk),'?'));
        $q=$pdo->prepare("SELECT e.id AS employee_id,e.legacy_position AS posicion,
            CONCAT_WS(' ',NULLIF(TRIM(e.first_name),''),NULLIF(TRIM(e.last_name),'')) AS nombre
            FROM employees e JOIN statuses s ON s.id=e.status_id
            WHERE e.id IN ($marks) AND e.is_position_placeholder=0
            AND e.document_number IS NOT NULL AND e.document_number<>'' AND s.is_active=1 AND s.is_vacant=0");
        $q->execute($chunk);
        foreach($q->fetchAll() as $r) $out[]=$r;
    }
    usort($out,static fn($x,$y)=>strcasecmp($x['nombre'],$y['nombre']));
    return $out;
}
function cert_directory_role_eligible(int $employee): bool {
    if($employee<1)return false;
    $pdo=cert_directory_db();
    $q=$pdo->prepare("SELECT e.id FROM employees e JOIN statuses s ON s.id=e.status_id
        WHERE e.id=? AND e.is_position_placeholder=0 AND e.document_number IS NOT NULL
        AND e.document_number<>'' AND s.is_active=1 AND s.is_vacant=0 LIMIT 1");
    $q->execute([$employee]);
    return (bool)$q->fetchColumn();
}
