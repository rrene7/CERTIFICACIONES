<?php
declare(strict_types=1);

/** Consulta institucional sin persistir saldos ni proyecciones. */
function cert_rrhh_vacaciones(PDO $pdo, int $employeeId): array {
    if ($employeeId < 1 || $pdo->inTransaction()) {
        throw new RuntimeException('Identidad inválida o conexión ocupada.');
    }
    $root = realpath(getenv('CERT_RRHH_ROOT') ?: dirname(__DIR__,4).'/rrhh2029');
    if (!$root) throw new RuntimeException('Instalación RRHH2029 no disponible.');
    $loader = static function(string $class) use ($root): void {
        if (!str_starts_with($class, 'App\\')) return;
        $relative = substr($class, 4);
        foreach (explode('\\', $relative) as $part) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part)) return;
        }
        $path = $root.'/app/'.str_replace('\\', '/', $relative).'.php';
        if (is_file($path)) require_once $path;
    };
    $zone = date_default_timezone_get();
    spl_autoload_register($loader);
    try {
        date_default_timezone_set('America/Panama');
        $pdo->exec('START TRANSACTION READ ONLY');
        try {
            $service = new \App\Services\ServiceTimeService($pdo);
            $time = $service->previewForEmployee($employeeId);
            $vacation = new \App\Services\VacationService($pdo);
            $balance = $vacation->previewForEmployee($employeeId);
            if (!empty($balance['review_required'])) throw new RuntimeException('Saldo pendiente de revisión histórica.');
            $usage = $vacation->usageSummary($employeeId);
            $rules = $vacation->rules();
            $projection = (new \App\Services\RetirementProjectionService($pdo))->calculateForEmployee($employeeId, null, false);
            if (!$projection || !empty($projection['blocked_reason']) || !empty($projection['review_required'])) {
                throw new RuntimeException('Proyección institucional no disponible o pendiente de revisión.');
            }
            $q = $pdo->prepare("SELECT a.id,a.action_date,a.start_date,a.end_date,a.duration_value,a.duration_unit,a.legacy_acampo,a.ogd_number FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND t.legacy_code='15' AND a.action_date >= COALESCE((SELECT MAX(ep.start_date) FROM employee_employment_periods ep WHERE ep.employee_id=a.employee_id),'1000-01-01') ORDER BY a.action_date DESC,a.id DESC");
            $q->execute([$employeeId]);
            return ['service'=>$time,'balance'=>$balance,'usage'=>$usage,'rules'=>$rules,'projection'=>$projection,'retirement_actions'=>$q->fetchAll(PDO::FETCH_ASSOC),'as_of'=>date('Y-m-d')];
        } finally {
            if ($pdo->inTransaction()) $pdo->rollBack();
        }
    } finally {
        spl_autoload_unregister($loader);
        date_default_timezone_set($zone);
    }
}

/** Solo valores respaldados; las incógnitas permanecen en la plantilla. */
function cert_vacaciones_enviadas_fields(array $source): array {
    $out=[];
    $p=$source['projection'];
    $month=filter_var($source['rules']['month_equivalent_days']??null,FILTER_VALIDATE_INT);
    if(!$month||$month<1)throw new RuntimeException('Equivalencia mensual no disponible.');
    $ordinary=$source['usage']['ordinary']??null;
    if(is_numeric($ordinary)&&(float)$ordinary>=0&&floor((float)$ordinary)==(float)$ordinary){
        $out['meses_tomados']=intdiv((int)$ordinary,$month);
        $out['dias_tomados']=(int)$ordinary%$month;
    }
    $date=static function($v): ?string {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return null;
        [$y,$m,$d]=array_map('intval',explode('-',$v));
        return checkdate($m,$d,$y)?sprintf('%02d/%02d/%04d',$d,$m,$y):null;
    };
    $rows=$source['retirement_actions'];
    if(count($rows)===1){
        $a=$rows[0];
        $start=$a['start_date']?:$a['action_date'];
        $days=$p['registered_retirement_leave_days']??null;
        $ogd=trim((string)($a['ogd_number']??''));
        if($date($start)&&$start<=$source['as_of']&&($p['registered_retirement_leave_start_date']??null)===$a['action_date']&&is_numeric($days)&&(int)$days>0&&$ogd!==''){
            $out['fecha_enviado']=$date($start);
            $out['dias_total']=(int)$days;
            $out['meses_enviado']=intdiv((int)$days,$month);
            $out['dias_enviados']=(int)$days%$month;
            $out['ogd']=$ogd;
        }
    }
    if(($p['retirement_regime_code']??null)==='POLICIAL_30_RECONOCIDOS'&&empty($p['blocked_reason'])){
        $out['fecha_treinta']=$date($p['estimated_retirement_date']??null);
    }
    return $out;
}

function cert_vacaciones_pendientes_fields(array $source): array {
    $p=$source['projection'];
    if(($p['retirement_regime_code']??null)!=='POLICIAL_30_RECONOCIDOS'||!empty($source['retirement_actions']))return [];
    $out=cert_vacaciones_enviadas_fields($source);
    $month=filter_var($source['rules']['month_equivalent_days']??null,FILTER_VALIDATE_INT);
    if(!$month||$month<1)return [];
    foreach(['vacation_days_available','vacation_days_future','vacation_days_projected_at_retirement'] as $key){
        if(!isset($p[$key])||!is_numeric($p[$key])||$p[$key]<0||floor((float)$p[$key])!=(float)$p[$key])return $out;
    }
    $available=(int)$p['vacation_days_available'];
    $future=(int)$p['vacation_days_future'];
    $total=(int)$p['vacation_days_projected_at_retirement'];
    if($available+$future!==$total)return $out;
    $out['meses_pendientes']=intdiv($available,$month);
    $out['dias_pendientes']=$available%$month;
    $out['meses_generar']=intdiv($future,$month);
    $out['dias_generar']=$future%$month;
    $out['meses_total']=intdiv($total,$month);
    $out['dias_total_pendientes']=$total%$month;
    $out['dias_total']=$total;
    $start=$p['estimated_leave_start_date']??null;
    if(is_string($start)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$start)){
        [$y,$m,$d]=array_map('intval',explode('-',$start));
        if(checkdate($m,$d,$y))$out['fecha_inicia_pend_jubi']=sprintf('%02d/%02d/%04d',$d,$m,$y);
    }
    return $out;
}
