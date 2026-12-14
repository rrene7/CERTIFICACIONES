<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_historial_laboral.php';

/** Usar el formateador de la instalación institucional, no una fórmula paralela. */
function cert_legacy_time_load(): void {
    $root=getenv('CERT_RRHH_ROOT') ?: dirname(__DIR__,4).'/rrhh2029';
    $path=$root.'/app/Support/LegacyTime.php';
    if(!is_file($path))throw new RuntimeException('Formateador institucional no disponible.');
    require_once $path;
    if(!is_callable(['App\\Support\\LegacyTime','betweenDates'])||!is_callable(['App\\Support\\LegacyTime','calendarFromDays']))throw new RuntimeException('Formateador institucional incompatible.');
}
function cert_time_words(array $parts): string {
    $units=['years'=>['año','años'],'months'=>['mes','meses'],'days'=>['día','días']];
    $out=[];
    foreach($units as $key=>$names){
        $n=(int)$parts[$key];$out[]=$n.' '.$names[$n===1?0:1];
    }
    return implode(', ',array_slice($out,0,2)).' y '.$out[2];
}
function cert_labor_snapshot_reference(PDO $pdo,int $eid): ?array {
    $q=$pdo->prepare('SELECT id,total_days,continuous_days,discontinuous_days,discontinuity_count,current_period_start_date,calculated_at FROM employee_service_time_snapshots WHERE employee_id=? ORDER BY id DESC LIMIT 1');
    $q->execute([$eid]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)return null;
    cert_legacy_time_load();
    foreach(['total_days','continuous_days','discontinuous_days'] as $key){
        if(!isset($row[$key])||!is_numeric($row[$key])||(int)$row[$key]<0)return null;
        $row[$key.'_label']=cert_time_words(\App\Support\LegacyTime::calendarFromDays((int)$row[$key]));
    }
    return $row;
}

/** Constancia del último nombramiento registrado, no cálculo de servicio efectivo. */
function cert_mnj_ultimo(PDO $pdo,int $eid,array $p,string $tipo,string $today,?array $confirmed=null): ?array {
    if(!in_array($tipo,['MNJ activo','MNJ inactivo'],true)||!cert_labor_category_valid($p,$tipo))return null;
    $q=$pdo->prepare("SELECT migration_review_notes,status_date,official_retirement_date FROM employees WHERE id=?");
    $q->execute([$eid]);$e=$q->fetch();
    if(!$e||preg_match('/IDENTITY-CONSOLIDATED|SERVICE-CALC-REVIEW/',(string)$e['migration_review_notes']))return null;
    $q=$pdo->prepare("SELECT a.id,a.action_date,t.legacy_code AS codigo,t.is_deactivation AS baja,t.is_reactivation AS alta FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND a.action_date<=? ORDER BY a.action_date,a.id");
    $q->execute([$eid,$today]);$actions=$q->fetchAll();
    $starts=array_values(array_filter($actions,static fn($a)=>$a['codigo']==='01'));
    if(!$starts)return null;
    $last=end($starts);$start=cert_labor_date($last['action_date']);
    if(!$start||count(array_filter($starts,static fn($a)=>$a['action_date']===$start))!==1)return null;
    $q=$pdo->prepare("SELECT id,employment_kind,start_date,end_date,entry_action_id,separation_action_id FROM employee_employment_periods WHERE employee_id=? ORDER BY start_date DESC,id DESC LIMIT 1");
    $q->execute([$eid]);$period=$q->fetch();
    if($period&&($period['employment_kind']!=='mnj'||$period['start_date']!==$start||(!empty($period['entry_action_id'])&&(int)$period['entry_action_id']!==(int)$last['id'])))return null;
    $after=array_values(array_filter($actions,static fn($a)=>$a['action_date']>=$start));
    $closing=[];$same=[];$licencias=[];
    foreach($after as $a){
        if($a['action_date']===$start&&(int)$a['baja']===1){
            if(!in_array($a['codigo'],['41','43'],true))return null;
            $same[]=$a;continue;
        }
        if((int)$a['alta']===1||in_array($a['codigo'],['01','11','42','65'],true)){
            if((int)$a['id']!==(int)$last['id'])return null;
        }
        if((int)$a['baja']===1)$closing[]=$a;
        if(in_array($a['codigo'],['14','12'],true))$licencias[]=$a;
    }
    if(count($same)>1)return null;
    $end=null;
    if($tipo==='MNJ inactivo'){
        if(count($closing)!==1)return null;
        $end=cert_labor_date($closing[0]['action_date']);
        if(!$end||$end<$start||$end>$today)return null;
        if($end!==cert_labor_date($e['status_date'])&&(!$confirmed||(int)$confirmed['accion_id']!==(int)$closing[0]['id']||$confirmed['fecha_baja']!==$end||$confirmed['fecha_estado']!==cert_labor_date($e['status_date'])))return null;
        if($closing[0]['codigo']==='07'&&$end!==$e['official_retirement_date'])return null;
        if($period&&($period['end_date']!==$end||(!empty($period['separation_action_id'])&&(int)$period['separation_action_id']!==(int)$closing[0]['id'])))return null;
    }elseif($closing||($period&&!empty($period['end_date']))||(!empty($e['official_retirement_date'])&&$e['official_retirement_date']<=$today&&$e['official_retirement_date']>=$start))return null;
    cert_legacy_time_load();
    $duration=\App\Support\LegacyTime::betweenDates($start,$end??$today);
    return ['duracion_calendario'=>cert_time_words($duration),'inicio'=>$start,'fin'=>$end,'corte'=>$today,'nombramiento'=>$last,'baja'=>$closing[0]??null,'acciones_misma_fecha'=>$same,'licencias'=>$licencias,'periodo_registrado'=>$period?:null,'alcance'=>'ultimo_nombramiento_fechas'];
}
function cert_mnj_fecha(string $date): string {return substr($date,8,2).'/'.substr($date,5,2).'/'.substr($date,0,4);}
function cert_mnj_ultimo_texto(array $p,?array $periodo): string {
    $t="A QUIEN CONCIERNE:\n\nEl Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,\n\nCERTIFICA:\n\nQue {{nombre}}, con cédula No. {{cedula}}, posición No. {{posicion}}, registra como Miembro No Juramentado su último nombramiento con fecha {{desde}}. {{estado_periodo}}\n\nEntre el {{desde}} y el {{corte_intervalo}} han transcurrido {{duracion_calendario}} calendario.\n\nLa presente certificación se limita a las fechas del último nombramiento registrado. No certifica continuidad laboral, antigüedad acumulada ni tiempo efectivo de servicio, ni resuelve interrupciones o licencias.\n\nPara uso exclusivo: {{tipo_tramite}}.";
    $data=['nombre'=>$p['nombre']??null,'cedula'=>$p['cedula']??null,'posicion'=>$p['posicion']??null];
    if($periodo){
        $data['desde']=cert_mnj_fecha($periodo['inicio']);
        $data['corte_intervalo']=cert_mnj_fecha($periodo['fin']??$periodo['corte']);
        $data['duracion_calendario']=$periodo['duracion_calendario'];
        $data['estado_periodo']=$periodo['fin']?'Registra baja efectiva el '.cert_mnj_fecha($periodo['fin']).'.':'Figura en estado activo al '.cert_mnj_fecha($periodo['corte']).'.';
    }
    foreach($data as $k=>$v)if(is_scalar($v)&&trim((string)$v)!=='')$t=str_replace('{{'.$k.'}}',(string)$v,$t);
    return $t;
}
