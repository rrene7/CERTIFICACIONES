<?php
declare(strict_types=1);
require_once __DIR__.'/accesos.php';
require_once __DIR__.'/rrhh_historial_laboral.php';

function cert_presencial_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_atencion_presencial (
        solicitud_id BIGINT UNSIGNED PRIMARY KEY,
        beneficiario_id BIGINT UNSIGNED NOT NULL,
        beneficiario_nombre VARCHAR(250) NOT NULL,
        registrado_por BIGINT UNSIGNED NOT NULL,
        correo VARCHAR(254) NOT NULL DEFAULT '',
        telefono VARCHAR(30) NOT NULL DEFAULT '',
        medio ENUM('presencial','correo','whatsapp') NOT NULL,
        consentimiento TINYINT NOT NULL DEFAULT 0,
        fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cert_entregas_presenciales (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        solicitud_id BIGINT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL,
        medio ENUM('presencial','correo','whatsapp') NOT NULL,
        observacion VARCHAR(500) NOT NULL,
        fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(solicitud_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_presencial_allowed(mysqli $db): bool {
    $actor=cert_actor($db);
    if(!$actor||!cert_directory_role_eligible((int)$actor['employee_id']))return false;
    if(cert_actor_has($actor,'atencion_presencial'))return true;
    if(($_SESSION['usuario_rol']??'')!=='admin')return false;
    $s=$db->prepare("SELECT 1 FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=? AND u.activo=1 AND r.nombre='admin'");
    $s->bind_param('i',$actor['usuario_id']);$s->execute();$ok=(bool)$s->get_result()->fetch_row();$s->close();return $ok;
}
function cert_presencial_select(PDO $pdo,string $where,array $params): array {
    $q=$pdo->prepare("SELECT e.id,COALESCE(NULLIF(e.legacy_position,0),e.last_position_number) posicion,CONCAT_WS(' ',e.first_name,e.last_name) nombre,e.document_number cedula,e.social_security nss,r.name rango,r.rank_group,s.name estado_rrhh,s.is_active,s.is_inactive,s.is_vacant,e.current_moi_unit_id,e.official_retirement_date fecha_jubilacion FROM employees e JOIN statuses s ON s.id=e.status_id LEFT JOIN ranks r ON r.id=e.rank_id WHERE e.is_position_placeholder=0 AND s.is_vacant=0 AND ($where) ORDER BY e.id LIMIT 25");
    $q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function cert_presencial_search(PDO $pdo,string $term): array {
    $term=trim($term);
    if(mb_strlen($term)<3||mb_strlen($term)>100)return [];
    if(ctype_digit($term))return cert_presencial_select($pdo,'e.legacy_position=? OR e.last_position_number=? OR e.document_number=?',[$term,$term,$term]);
    return cert_presencial_select($pdo,"e.document_number=? OR CONCAT_WS(' ',e.first_name,e.last_name) LIKE ?",[$term,'%'.str_replace(['%','_'],['\\%','\\_'],$term).'%']);
}
function cert_presencial_person(PDO $pdo,int $id): ?array {
    $rows=cert_presencial_select($pdo,'e.id=?',[$id]);$r=$rows[0]??null;
    if(!$r||empty($r['cedula'])||empty($r['nombre'])||empty($r['rango']))return null;
    $status=mb_strtolower((string)$r['estado_rrhh'],'UTF-8');
    if(preg_match('/fallecid|difunt|q\.?e\.?p\.?d/u',$status))return null;
    if((int)$r['is_active']===1)$r['estado']='Activo';
    elseif((int)$r['is_inactive']===1)$r['estado']=str_contains($status,'jubilad')?'Jubilado':'Inactivo';
    else return null;
    $r['categoria']=cert_labor_kind($r['rank_group']);
    $r['lugar_trabajo']=cert_rrhh_dependencia($pdo,(int)$r['current_moi_unit_id'])?:'No registrada';
    $r['telefono']='';return $r;
}
function cert_presencial_get(mysqli $db,int $id): ?array {
    $s=$db->prepare('SELECT * FROM cert_atencion_presencial WHERE solicitud_id=?');
    $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r?:null;
}
