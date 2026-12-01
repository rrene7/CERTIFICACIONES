<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_peticionario.php';

function cert_roles(): array {
    return ['solicitante'=>'Solicitante','recepcion'=>'Recepción','analista'=>'Analista','revisor'=>'Revisor','firmante'=>'Firmante','supervisor'=>'Supervisor','administrador'=>'Administrador'];
}
function cert_access_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_accesos (
        employee_id BIGINT UNSIGNED PRIMARY KEY, habilitado TINYINT NOT NULL DEFAULT 0,
        roles_json TEXT NOT NULL, actualizado_por BIGINT UNSIGNED NOT NULL,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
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
    return $r ? ['habilitado'=>(bool)$r['habilitado'],'roles'=>array_values(array_intersect(array_keys(cert_roles()),(array)json_decode($r['roles_json'],true)))] : ['habilitado'=>false,'roles'=>[]];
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
