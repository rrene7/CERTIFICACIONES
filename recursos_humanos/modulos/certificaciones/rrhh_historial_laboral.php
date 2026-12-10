<?php
declare(strict_types=1);

/** Consultas de solo lectura; las fechas históricas son candidatas, no certificaciones. */
function cert_labor_kind(?string $group): ?string {
    return match($group) {
        'command','officer','class','base'=>'police',
        'civilian'=>'mnj',
        default=>null
    };
}
function cert_labor_date($value): ?string {
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))return null;
    [$y,$m,$d]=array_map('intval',explode('-',$value));
    return checkdate($m,$d,$y)?$value:null;
}
function cert_labor_history(PDO $pdo,int $employeeId): array {
    $q=$pdo->prepare("SELECT r.rank_group,e.last_position_number,e.status_date,s.legacy_code AS status_code FROM employees e LEFT JOIN ranks r ON r.id=e.rank_id LEFT JOIN statuses s ON s.id=e.status_id WHERE e.id=? AND e.is_position_placeholder=0");
    $q->execute([$employeeId]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)throw new DomainException('Identidad laboral no disponible');
    $result=['categoria'=>cert_labor_kind($row['rank_group']), 'ultima_posicion'=>$row['last_position_number'],'fecha_estado'=>cert_labor_date($row['status_date']),'codigo_estado'=>$row['status_code'],'periodos'=>[],'acciones'=>[],'advertencias'=>[]];
    try{
        $q=$pdo->prepare("SELECT p.id,p.employment_kind,p.start_date,p.end_date,p.separation_action_id,t.legacy_code AS codigo,t.name AS accion,t.is_deactivation FROM employee_employment_periods p LEFT JOIN employee_actions a ON a.id=p.separation_action_id AND a.employee_id=p.employee_id AND a.deleted_at IS NULL LEFT JOIN action_types t ON t.id=a.action_type_id WHERE p.employee_id=? ORDER BY p.start_date DESC,p.id DESC");
        $q->execute([$employeeId]);$result['periodos']=$q->fetchAll(PDO::FETCH_ASSOC);
    }catch(PDOException $e){$result['advertencias'][]='Consulta de períodos laborales no disponible.';}
    try{
        $q=$pdo->prepare("SELECT a.id,a.action_date,t.legacy_code AS codigo,t.name AS accion FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND (t.legacy_code IN ('01','65','07','08','41','43','47','48','58','92','63','39','62','11','42')) ORDER BY a.action_date DESC,a.id DESC LIMIT 100");
        $q->execute([$employeeId]);$result['acciones']=$q->fetchAll(PDO::FETCH_ASSOC);
    }catch(PDOException $e){$result['advertencias'][]='Consulta de acciones laborales no disponible.';}
    if(!$result['categoria'])$result['advertencias'][]='Clasificación laboral pendiente de verificación.';
    if(!$result['periodos'])$result['advertencias'][]='Sin períodos laborales registrados o accesibles; revisar historial.';
    return $result;
}
