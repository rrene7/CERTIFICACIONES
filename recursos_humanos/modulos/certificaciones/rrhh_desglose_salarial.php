<?php
declare(strict_types=1);

/** El detalle proviene del respaldo de Planillas, nunca del salario actual extrapolado. */
function cert_payroll_number_words(int $n): string {
    $small=['cero','uno','dos','tres','cuatro','cinco','seis','siete','ocho','nueve','diez','once','doce','trece','catorce','quince','dieciséis','diecisiete','dieciocho','diecinueve','veinte','veintiuno','veintidós','veintitrés','veinticuatro','veinticinco','veintiséis','veintisiete','veintiocho','veintinueve'];
    if($n<30)return $small[$n];
    if($n<100){$t=[3=>'treinta',4=>'cuarenta',5=>'cincuenta',6=>'sesenta',7=>'setenta',8=>'ochenta',9=>'noventa'];return $t[intdiv($n,10)].($n%10?' y '.$small[$n%10]:'');}
    if($n===100)return 'cien';
    if($n<1000){$h=[1=>'ciento',2=>'doscientos',3=>'trescientos',4=>'cuatrocientos',5=>'quinientos',6=>'seiscientos',7=>'setecientos',8=>'ochocientos',9=>'novecientos'];return $h[intdiv($n,100)].($n%100?' '.cert_payroll_number_words($n%100):'');}
    if($n<1000000){$q=intdiv($n,1000);return ($q===1?'mil':cert_payroll_apocope(cert_payroll_number_words($q)).' mil').($n%1000?' '.cert_payroll_number_words($n%1000):'');}
    $q=intdiv($n,1000000);return ($q===1?'un millón':cert_payroll_apocope(cert_payroll_number_words($q)).' millones').($n%1000000?' '.cert_payroll_number_words($n%1000000):'');
}
function cert_payroll_apocope(string $words): string {
    return preg_replace(['/veintiuno$/u','/uno$/u'],['veintiún','un'],$words);
}
function cert_payroll_salary_words($value): string {
    if(!is_numeric($value)||(float)$value<0||(float)$value>=1000000000)return '';
    $fixed=number_format((float)$value,2,'.','');[$whole,$cents]=explode('.',$fixed);
    $n=(int)$whole;
    $currency=$n===1?' balboa':($n>=1000000&&$n%1000000===0?' de balboas':' balboas');
    return mb_strtoupper(cert_payroll_apocope(cert_payroll_number_words($n)).$currency.' con '.$cents.'/100','UTF-8');
}
/** Solo números vinculados directamente al identificador del funcionario.
 * Los trámites históricos son sugerencias editables, no una asignación vigente garantizada.
 */
function cert_payroll_number(PDO $pdo,int $employeeId): ?array {
    foreach(['payroll_number','planilla'] as $column){
        try{
            $q=$pdo->prepare("SELECT `$column` FROM employees WHERE id=? AND is_position_placeholder=0");
            $q->execute([$employeeId]);$v=trim((string)$q->fetchColumn());
            if(preg_match('/^[0-9]{1,20}$/D',$v)&&trim($v,'0')!=='')return ['numero'=>$v,'fuente'=>'Ficha RRHH2029'];
        }catch(PDOException $e){}
    }
    $values=[];$available=0;
    foreach(['procedures','workflow_requests'] as $table){
        try{
            $q=$pdo->prepare("SELECT DISTINCT payroll_number FROM `$table` WHERE employee_id=? AND payroll_number IS NOT NULL");
            $q->execute([$employeeId]);$available++;
            foreach($q->fetchAll(PDO::FETCH_COLUMN) as $v){
                $v=trim((string)$v);
                if(preg_match('/^[0-9]{1,20}$/D',$v)&&trim($v,'0')!=='')$values[$v]=$v;
            }
        }catch(PDOException $e){}
    }
    if(count($values)!==1)return null;
    return ['numero'=>reset($values),'fuente'=>'Trámites registrados en RRHH2029; verificar vigencia'];
}
function cert_payroll_columns(): array {
    return ['Mes','Año','Salario mensual','Sobresueldo antigüedad','Retroactivo sobresueldo','Ascenso al rango','Retroactivo ascenso','Título universitario','Retroactivo título','Total salario','Gasto representación','Planilla adicional'];
}
function cert_payroll_extract(?string $body): ?array {
    if(!$body||!preg_match('/^\[\[PLANILLA:(.*)\]\]$/m',$body,$m))return null;
    $data=json_decode($m[1],true);
    return is_array($data)?$data:null;
}
function cert_payroll_clean(string $raw): array {
    $p=json_decode($raw,true);
    if(!is_array($p))throw new DomainException('Complete el detalle de Planillas.');
    $out=[];
    foreach(['planilla'=>40,'salario_texto'=>180,'respaldo'=>180,'observaciones'=>800,'iniciales'=>40] as $key=>$max){
        $v=$p[$key]??'';
        if(!is_string($v)||mb_strlen($v)>$max||preg_match('/[{}\[\]\x00-\x08\x0B\x0C\x0E-\x1F]/u',$v)||($key!=='observaciones'&&preg_match('/[\r\n]/',$v)))throw new DomainException('Revise '.$key.'.');
        $out[$key]=trim($v);
    }
    foreach(['planilla','salario_texto','iniciales'] as $k)if($out[$k]==='')throw new DomainException('Complete '.$k.'.');
    $rows=$p['rows']??null;
    if(!is_array($rows)||count($rows)<1||count($rows)>12)throw new DomainException('Registre de 1 a 12 meses.');
    $out['rows']=[];$last=null;
    foreach($rows as $row){
        if(!is_array($row)||count($row)!==12||array_keys($row)!==range(0,11))throw new DomainException('Cada fila requiere las 12 columnas.');
        foreach($row as $v)if(!is_string($v))throw new DomainException('Formato de fila inválido.');
        if(!preg_match('/^(0[1-9]|1[0-2])$/D',$row[0])||!preg_match('/^(19[0-9]{2}|20[0-9]{2})$/D',$row[1]))throw new DomainException('Mes o año inválido.');
        $month=$row[1].'-'.$row[0];
        if($month>(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m'))throw new DomainException('No se certifican meses futuros.');
        if($last!==null&&(new DateTimeImmutable($last.'-01'))->modify('+1 month')->format('Y-m')!==$month)throw new DomainException('Ordene los meses consecutivos sin duplicados.');
        $last=$month;
        for($i=2;$i<12;$i++){
            $v=trim($row[$i]);
            if(!preg_match('/^-?(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D',$v))throw new DomainException('Complete todos los importes, incluido cero cuando corresponda.');
            $row[$i]=number_format((float)$v,2,'.','');
        }
        $out['rows'][]=$row;
    }
    return $out;
}
/** Vista preliminar: los vacíos no se convierten en cero ni se guardan. */
function cert_payroll_preview_data(string $raw): array {
    $p=json_decode($raw,true);
    if(!is_array($p))$p=[];
    $out=[];
    foreach(['planilla'=>40,'salario_texto'=>180,'respaldo'=>180,'observaciones'=>800,'iniciales'=>40] as $key=>$max){
        $v=$p[$key]??'';
        $v=is_string($v)?mb_substr(trim($v),0,$max):'';
        $out[$key]=preg_replace('/[{}\[\]\r\n\x00-\x1F]/u',' ',$v);
    }
    $rows=$p['rows']??[];
    if(!is_array($rows)||!$rows)$rows=[array_fill(0,12,'')];
    $out['rows']=[];
    foreach(array_slice($rows,0,12) as $row){
        $cells=[];
        for($i=0;$i<12;$i++){
            $v=is_array($row)&&is_string($row[$i]??null)?trim($row[$i]):'';
            $valid=$i===0?preg_match('/^(0[1-9]|1[0-2])$/D',$v):($i===1?preg_match('/^(19[0-9]{2}|20[0-9]{2})$/D',$v):preg_match('/^-?(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D',$v));
            $cells[]=$valid?($i>=2?number_format((float)$v,2,'.',''):$v):'';
        }
        $out['rows'][]=$cells;
    }
    return $out;
}
function cert_payroll_body(array $person,array $data,bool $preview=false): string {
    foreach(['nombre','cedula','seguro_soc','rango','posicion','salario_actual'] as $k)if(!isset($person[$k])||trim((string)$person[$k])===''){if(!$preview)throw new DomainException('Dato RRHH pendiente: '.$k);$person[$k]='Pendiente';}
    if((!is_numeric($person['salario_actual'])||(float)$person['salario_actual']<0)&&!$preview)throw new DomainException('Salario actual no disponible.');
    $data['salario_texto']=cert_payroll_salary_words($person['salario_actual']);
    if(!$preview&&$data['salario_texto']==='')throw new DomainException('No se pudo expresar el salario actual en letras.');
    if(!$preview&&preg_match('/^([0-9])\1{5,}$/D',trim((string)$person['seguro_soc'])))throw new DomainException('Número de Seguro Social posiblemente provisional. Verifique y corrija el registro en RRHH2029 antes de emitir.');
    $rows=$data['rows'];$first=reset($rows);$last=end($rows);
    $period=($first[0]!==''&&$first[1]!==''&&$last[0]!==''&&$last[1]!=='')?$first[0].'/'.$first[1].' hasta '.$last[0].'/'.$last[1]:'pendiente de indicar';
    $salary=is_numeric($person['salario_actual'])?number_format((float)$person['salario_actual'],2,'.',','):'Pendiente';
    if($preview){foreach(['planilla','salario_texto','iniciales'] as $k)if($data[$k]==='')$data[$k]='Pendiente';}
    $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return "A QUIEN CONCIERNE:\n\nEl suscrito Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de la Caja de Seguro Social,\n\nCERTIFICA:\n\nQue ".$person['nombre'].", con cédula de identidad personal No. ".$person['cedula'].", Seguro Social No. ".$person['seguro_soc'].", ".$person['rango'].", posición No. ".$person['posicion'].", planilla No. ".$data['planilla'].", actualmente registra un salario mensual de B/. ".$salary." (".$data['salario_texto'].").\n\nDurante el período ".$period.", devengó salario de la siguiente manera:\n\n[[PLANILLA:".$json."]]\n\n".($data['observaciones']!==''?"Observaciones: ".$data['observaciones']."\n\n":'')."Atentamente,\n\nFirmante institucional pendiente de asignación.\n\nIniciales de control: ".$data['iniciales'];
}
function cert_payroll_pdf_table($p,array $rows): void {
    $widths=[9,11,16,17,17,15,17,16,17,19,17,17];
    $headers=["Mes","Año","Salario\nmensual","Sobresueldo\nantigüedad","Retroactivo\nsobresueldo","Ascenso\nrango","Retroactivo\nascenso","Título\nuniversitario","Retroactivo\ntítulo","Total\nsalario","Gasto\nrepresent.","Planilla\nadicional"];
    $header=function()use($p,$widths,$headers){
        $p->SetFont('Arial','B',6);$p->SetFillColor(235,239,245);
        $x=$p->GetX();$y=$p->GetY();
        foreach($headers as $i=>$h){$p->Rect($x,$y,$widths[$i],12,'DF');$p->SetXY($x,$y+(str_contains($h,"\n")?2:4));$p->MultiCell($widths[$i],4,cert_master_text($h),0,'C');$x+=$widths[$i];}
        $p->SetXY(10,$y+12);$p->SetFont('Arial','',6.3);
    };
    if($p->GetY()+19>244)$p->AddPage();
    $header();
    foreach($rows as $row){
        if($p->GetY()+6>244){$p->AddPage();$header();}
        foreach($row as $i=>$v)$p->Cell($widths[$i],6,cert_master_text($v),1,0,$i<2?'C':'R');
        $p->Ln(6);
    }
    $p->Ln(4);
}
