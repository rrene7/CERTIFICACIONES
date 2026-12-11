<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_historial_laboral.php';
require_once __DIR__.'/rrhh_mnj_ultimo.php';

/** Describe actos registrados, sin inferir efectos jurídicos ni continuidad. */
function cert_labor_narrative(PDO $pdo,int $eid,array $p,string $tipo,string $today): ?array {
    if(!cert_labor_category_valid($p,$tipo))return null;
    $q=$pdo->prepare('SELECT migration_review_notes FROM employees WHERE id=?');
    $q->execute([$eid]);$e=$q->fetch(PDO::FETCH_ASSOC);
    if(!$e||str_contains((string)$e['migration_review_notes'],'IDENTITY-CONSOLIDATED'))return null;
    $q=$pdo->prepare("SELECT a.id,a.action_date,t.legacy_code AS codigo,t.name AS accion,t.is_deactivation,t.is_reactivation FROM employee_actions a LEFT JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL ORDER BY a.action_date,a.id");
    $q->execute([$eid]);$events=[];$open=false;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a){
        $date=cert_labor_date($a['action_date']);
        if(!$date||$a['codigo']===null||$a['accion']===null)return null;
        if($date>$today)continue;
        $opening=(int)$a['is_reactivation']===1||in_array((string)$a['codigo'],['01','11','42','65'],true);
        $essential=$opening||(int)$a['is_deactivation']===1||in_array((string)$a['codigo'],['07','08','41','43','47','48','58','92','63','39','62','14','12'],true);
        if(!$essential)continue;
        $open=$open||$opening;
        $name=trim(preg_replace('/\s+/u',' ',(string)$a['accion']));
        if($name===''||preg_match('/[{}]/u',$name))return null;
        $a['accion']=$name;$events[]=$a;
    }
    if(!$events||!$open)return null;
    return ['corte'=>$today,'acciones'=>$events,'alcance'=>'narrativa_documental'];
}
function cert_labor_narrative_text(array $p,?array $history): string {
    $t="A QUIEN CONCIERNE:\n\nEl Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,\n\nCERTIFICA:\n\nQue {{nombre}}, con cédula No. {{cedula}}, posición No. {{posicion}}, registra la siguiente trayectoria de acciones de personal en esta institución:\n\n{{trayectoria}}\n\nAl {{corte}}, figura con estado {{estado}} y rango o categoría {{rango}}.\n\nSe certifican las acciones registradas, sin determinar continuidad, antigüedad acumulada ni efectos sobre el tiempo efectivo de servicio.\n\nPara uso exclusivo: {{tipo_tramite}}.";
    $data=['nombre'=>$p['nombre']??null,'cedula'=>$p['cedula']??null,'posicion'=>$p['posicion']??null,'estado'=>$p['estado_rrhh']??null,'rango'=>$p['rango']??null];
    if($history){
        $groups=[];
        foreach($history['acciones'] as $a)$groups[$a['action_date']][]=$a['accion'];
        $lines=[];
        foreach($groups as $date=>$names)$lines[]='El '.cert_mnj_fecha($date).' registra: '.implode('; ',$names).'.';
        $data['trayectoria']=implode("\n",$lines);
        $data['corte']=cert_mnj_fecha($history['corte']);
    }
    foreach($data as $k=>$v)if(is_scalar($v)&&trim((string)$v)!=='')$t=str_replace('{{'.$k.'}}',(string)$v,$t);
    return $t;
}
