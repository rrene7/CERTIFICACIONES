<?php
declare(strict_types=1);
function cert_eval_type(string $type): bool {
    return in_array($type,['Certificación de puntajes — Activos','Certificación de puntajes — Inactivos'],true);
}
function cert_eval_score($v): ?string {
    if((!is_string($v)&&!is_int($v)&&!is_float($v))||!preg_match('/^(?:0|[1-9]\d{0,2})(?:\.\d{1,4})?$/D',(string)$v)||(float)$v>100)return null;
    return rtrim(rtrim(number_format((float)$v,4,'.',''),'0'),'.')?:'0';
}
function cert_eval_source(PDO $pdo,int $id): array {
    try{
        $q=$pdo->prepare('SELECT evaluation_year,performance_score,service_score,conduct_score FROM employee_evaluations WHERE employee_id=? ORDER BY evaluation_year');
        $q->execute([$id]);$group=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
            $y=(string)$r['evaluation_year'];if(!preg_match('/^(19|20)\d{2}$/D',$y))continue;
            $group[$y][]=array_map('cert_eval_score',[$r['performance_score'],$r['service_score'],$r['conduct_score']]);
        }
        $rows=[];$ambiguous=[];
        foreach($group as $y=>$list){
            if(count($list)!==1||in_array(null,$list[0],true)){$ambiguous[]=(string)$y;continue;}
            $rows[]=[(string)$y,...$list[0]];
        }
        return ['status'=>'ok','rows'=>$rows,'unresolved'=>$ambiguous];
    }catch(PDOException $e){return ['status'=>'unavailable','rows'=>[],'unresolved'=>[]];}
}
function cert_eval_extract(?string $body): ?array {
    if(!$body||!preg_match('/^\[\[EVALUACION:(.+)\]\]$/m',$body,$m))return null;
    $d=json_decode($m[1],true);return is_array($d)?$d:null;
}
function cert_eval_body(array $person,string $type,string $raw,bool $preview=false): string {
    $d=json_decode($raw,true);if(!is_array($d))throw new DomainException('Complete el detalle de Evaluación.');
    $active=$type==='Certificación de puntajes — Activos';
    if(!$preview&&((int)($person['is_vacant']??1)!==0||($active?(int)($person['is_active']??0)!==1:(int)($person['is_inactive']??0)!==1)))throw new DomainException('El estado laboral no corresponde al tipo de certificación.');
    $out=[];
    foreach(['destino'=>130,'respaldo'=>180,'iniciales'=>40] as $k=>$max){
        $v=$d[$k]??'';if(!is_string($v)||mb_strlen($v)>$max||preg_match('/[\r\n{}\[\]\x00-\x1f]/u',$v))throw new DomainException('Revise '.$k.'.');
        $out[$k]=trim($v);
    }
    if(!$preview&&($out['destino']===''||$out['iniciales']===''))throw new DomainException('Complete destino e iniciales.');
    $rows=$d['rows']??[];if(!is_array($rows)||count($rows)>5||(!$preview&&!$rows))throw new DomainException('Seleccione de uno a cinco años.');
    $known=[];foreach($person['evaluacion_fuente']['rows']??[] as $r)$known[$r[0]]=$r;
    $out['rows']=[];$years=[];$manual=false;
    foreach($rows as $row){
        if(!is_array($row)||array_keys($row)!==[0,1,2,3])throw new DomainException('Cada fila requiere año y tres puntajes.');
        $y=is_string($row[0])||is_int($row[0])?(string)$row[0]:'';$valid=preg_match('/^(19|20)\d{2}$/D',$y)&&(int)$y<=(int)(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y');
        if(!$valid||isset($years[$y])){if(!$preview)throw new DomainException('Año inválido, futuro o repetido.');$y='';}
        if($y!=='')$years[$y]=true;
        $scores=[];for($i=1;$i<4;$i++){$v=cert_eval_score($row[$i]);if($v===null&&!$preview)throw new DomainException('Registre los tres puntajes válidos de cada año; no sustituya faltantes por cero.');$scores[]=$v??'';}
        $r=[$y,...$scores];if(!isset($known[$y])||$known[$y]!==$r)$manual=true;
        $out['rows'][]=$r;
    }
    if(!$preview&&$manual&&$out['respaldo']==='')throw new DomainException('Indique el respaldo oficial verificado de las filas no coincidentes con RRHH.');
    $name=trim((string)($person['nombre']??''));$rank=trim((string)($person['rango']??''));
    if(!$preview&&($name===''||$rank===''))throw new DomainException('Identidad o rango pendiente.');
    $yr=implode(', ',array_filter(array_column($out['rows'],0),static fn($v)=>$v!==''));
    $source=$manual?'los registros y respaldos oficiales verificados por el área de Evaluación':'los registros obtenidos de la base de datos del Sistema de Recursos Humanos';
    foreach(['introduccion','cierre','fundamento','observacion','parrafo_completo','saludo','destinatario'] as $k){
        $v=$d[$k]??'';if(!is_string($v)||mb_strlen($v)>600||preg_match('/[{}\[\]\x00-\x1f]/u',$v))throw new DomainException('Revise el texto de '.$k.'.');
        $out[$k]=trim($v);
    }
    $intro=$out['introduccion']?:'Me dirijo a usted con la finalidad de saludarle y comunicarle que';
    $closing=$out['cierre']?:'Agradeciendo de antemano su gentil atención, se suscribe de usted.';
    $json=json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return ($out['destinatario']?:$rank.' '.$name)."\n".($out['destino']?:'{{destino}}')."\nE. S. M.\n\n".($out['saludo']?:$rank.' '.trim((string)($person['apellido']??$name)).':')."\n\n".($out['parrafo_completo']?:$intro.", de acuerdo con ".$source.", las evaluaciones anuales de desempeño, servicio y conducta de los años ".($yr?:'{{años}}')." solicitados son las siguientes:")."\n\n[[EVALUACION:".$json."]]\n\n".($active?($out['observacion']?:'Observación: La evaluación de conducta permanece sujeta a revisión en el sistema desde el 1 de enero hasta el 31 de diciembre de cada año.')."\n\n":'') .($out['fundamento']?:'Según el artículo 30 del Decreto Ejecutivo N.º 16 de 31 de julio de 2025, la Dirección de Recursos Humanos gestiona y digitaliza anualmente las calificaciones de los aspirantes a ascenso, quienes deben verificar su registro en el sistema.')."\n\n".$closing."\n\nAtentamente,\n\nFirmante institucional pendiente de asignación.\n\nIniciales de control: ".($out['iniciales']?:'{{iniciales}}');
}
function cert_eval_pdf_table($p,array $rows): void {
    $w=[35,53,53,54];$p->SetFont('Arial','B',10);$p->SetFillColor(24,59,96);$p->SetTextColor(255,255,255);$p->SetDrawColor(160,174,190);
    foreach(['AÑO','DESEMPEÑO','SERVICIO','CONDUCTA'] as $i=>$h)$p->Cell($w[$i],7,cert_master_text($h),1,0,'C',true);
    $p->Ln(7);$p->SetFont('Arial','',10);$p->SetTextColor(0,0,0);
    foreach($rows as $n=>$row){$p->SetFillColor(240,244,248);foreach($row as $i=>$v)$p->Cell($w[$i],6.5,cert_master_text((string)$v),1,0,'C',$n%2===0);$p->Ln(6.5);}
    $p->SetDrawColor(0,0,0);$p->Ln(4);
}
