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
        $q=$pdo->prepare("SELECT a.id,a.action_date,t.legacy_code AS codigo,t.name AS accion,t.is_deactivation FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND (t.legacy_code IN ('01','65','07','08','41','43','47','48','58','92','63','39','62','11','42')) ORDER BY a.action_date DESC,a.id DESC LIMIT 100");
        $q->execute([$employeeId]);$result['acciones']=$q->fetchAll(PDO::FETCH_ASSOC);
    }catch(PDOException $e){$result['advertencias'][]='Consulta de acciones laborales no disponible.';}
    if(!$result['categoria'])$result['advertencias'][]='Clasificación laboral pendiente de verificación.';
    if(!$result['periodos'])$result['advertencias'][]='Sin períodos laborales registrados o accesibles; revisar historial.';
    return $result;
}

/** Solo propone fechas cuando el motor y la baja registrada coinciden. */
function cert_labor_inactive_dates(array $p,string $today,string $kind='police',?array $confirmed=null): ?array {
    $h=$p['historial_laboral']??[];
    if(($h['categoria']??null)!==$kind||(int)($p['is_inactive']??0)!==1||(int)($p['is_active']??0)!==0||(int)($p['is_vacant']??1)!==0)return null;
    $periods=$p['medicion_servicio']['periods']??[];
    if(!$periods)return null;
    $first=reset($periods);$last=end($periods);
    $start=cert_labor_date($first['start_date']??null);$end=cert_labor_date($last['end_date']??null);
    if(!$start||!$end||$start>$end||$end>$today)return null;
    $matches=array_values(array_filter($h['acciones']??[],static fn(array $a):bool=>($a['action_date']??null)===$end&&(int)($a['is_deactivation']??0)===1));
    if(count($matches)!==1)return null;
    if(($h['fecha_estado']??null)!==$end && (!$confirmed || (int)$confirmed['accion_id']!==(int)$matches[0]['id'] || $confirmed['fecha_baja']!==$end || $confirmed['fecha_estado']!==($h['fecha_estado']??null)))return null;
    if(!empty($last['source_action_id'])&&(int)$last['source_action_id']!==(int)$matches[0]['id'])return null;
    foreach($periods as $period){if(!cert_labor_date($period['start_date']??null)||!cert_labor_date($period['end_date']??null)||$period['start_date']>$period['end_date']||$period['end_date']>$end)return null;}
    foreach($h['acciones']??[] as $a)if(($a['action_date']??'')>$end&&($a['action_date']??'')<=$today)return null;
    if(($matches[0]['codigo']??'')==='07'&&($p['fecha_jubilacion']??null)!==$end)return null;
    return ['desde'=>substr($start,8,2).'/'.substr($start,5,2).'/'.substr($start,0,4),'hasta'=>substr($end,8,2).'/'.substr($end,5,2).'/'.substr($end,0,4),'baja'=>$matches[0]];
}

/** Control de categoría y estado para los cuatro formatos laborales. */
function cert_labor_category_valid(array $p,string $type): bool {
    $expected=match($type){
        'Policía activo'=>['police',true],
        'Policía inactivo'=>['police',false],
        'MNJ activo'=>['mnj',true],
        'MNJ inactivo'=>['mnj',false],
        default=>null
    };
    if(!$expected)return false;
    if(cert_labor_kind($p['rank_group']??null)!==$expected[0]||(int)($p['is_vacant']??1)!==0)return false;
    if(preg_match('/fallecid|difunt|q\\.?e\\.?p\\.?d/iu',(string)($p['estado_rrhh']??'')))return false;
    return (int)($p['is_active']??-1)===($expected[1]?1:0)
        &&(int)($p['is_inactive']??-1)===($expected[1]?0:1);
}
