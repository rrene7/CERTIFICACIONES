<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_desglose_salarial.php';
require_once __DIR__.'/editor_narrativo.php';
require_once __DIR__.'/rrhh_evaluacion.php';

/* Elementos gráficos originales extraídos del DOCX institucional.
 * Instalar únicamente marca_agua.png y pie.png; nunca el QR del ejemplo.
 */
class CertInstitutionalDraft extends FPDF {
    public bool $finalSigned=false;
    public function Header() {
        $dir=__DIR__.'/assets/plantilla';
        foreach(['marca_agua.png','pie.png'] as $file) {
            if(!is_file($dir.'/'.$file))throw new RuntimeException('Instale los recursos de la plantilla institucional');
        }
        $this->Image($dir.'/marca_agua.png',47,76,122,130.4);
        $this->SetXY(10,8);$this->SetFont('Arial','',15);
        $this->Cell(195.9,8,cert_master_text('Dirección Nacional de Recursos Humanos'),0,1,'L');
        $this->SetFillColor(0,0,0);$this->Rect(10,17,195.9,1.7,'F');
        $this->SetXY(10,21);
    }
    public function Footer() {
        $this->SetY(-28);$this->SetFont('Arial','B',8);$this->SetTextColor(100,100,100);
        if(!$this->finalSigned)$this->Cell(0,5,cert_master_text('BORRADOR — PENDIENTE DE VALIDACIÓN Y FIRMA'),0,1,'C');
        $this->Image(__DIR__.'/assets/plantilla/pie.png',10,257,195.9,16.95);
    }
}
function cert_master_text(string $value): string {
    $s=iconv('UTF-8','Windows-1252//TRANSLIT',$value);
    if($s===false)throw new DomainException('Texto no compatible con PDF');
    return $s;
}
function cert_master_pdf(array $r,string $body,?array $signer=null,?string $signaturePath=null): string {
    $editor=cert_editor_extract($body);
    $drp=$r['tipo_certificacion']==='DRP';$signAlign=$drp?'L':'C';
    $reference='';
    if(preg_match('~^\[\[REF:([A-Z0-9]{1,20}/[A-Z0-9]{1,20}-[0-9]{1,10}/[0-9]{4})\]\]\n\n~',$body,$m)){
        $reference=$m[1];$body=substr($body,strlen($m[0]));
    }
    $p=new CertInstitutionalDraft('P','mm','Letter');
    $p->finalSigned=$signaturePath!==null;
    $p->SetMargins(10,21,10);$p->SetAutoPageBreak(true,32);$p->AddPage();
    $p->SetFont('Arial','',11);
    $now=new DateTimeImmutable('now',new DateTimeZone('America/Panama'));
    $months=[1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $p->Cell(0,5,cert_master_text('Panamá, '.$now->format('j').' de '.$months[(int)$now->format('n')].' de '.$now->format('Y')),0,1,'R');
    $p->Cell(0,5,cert_master_text($reference!==''?$reference:'DIRECCIÓN/DEP-___/'.$now->format('Y')),0,1,'R');
    if($drp&&!empty($editor['control']))$p->Cell(0,5,cert_master_text('Control '.$editor['control']),0,1,'R');
    $p->Ln(9);
    $corporativa=in_array($r['tipo_certificacion'],['Policía activo','Policía inactivo','MNJ activo','MNJ inactivo','SIACAP','Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true);
    if($editor!==null){/* El título forma parte del contenido redactado. */}
    elseif($r['tipo_certificacion']==='SIACAP'){
        $p->SetFont('Arial','B',12);$p->Cell(0,6,'SIACAP',0,1,'C');$p->Ln(3);
    }elseif(!$corporativa && !preg_match('/^Certificación de puntajes/u',$r['tipo_certificacion']) && !in_array($r['tipo_certificacion'],['DRP','Ficha CSS','Prestaciones CSS','Desglose salarial'],true)){
        $p->SetFont('Arial','B',12);$p->MultiCell(0,6,cert_master_text($r['tipo_certificacion']),0,'C');$p->Ln(3);
    }
    foreach(preg_split('/\R{2,}/u',trim($body)) as $paragraph){
        $line=trim($paragraph);
        if($line==='')continue;
        if($editor!==null&&str_starts_with($line,'[[EDITOR:')){cert_editor_pdf_content($p,$editor);continue;}
        if($editor!==null&&mb_strtolower($line,'UTF-8')==='atentamente,'&&$p->GetY()>175)$p->AddPage();
        if(cert_eval_type($r['tipo_certificacion'])&&str_starts_with($line,'[[EVALUACION:')){
            $data=cert_eval_extract($line);if(!$data)throw new DomainException('Tabla de evaluación inválida.');cert_eval_pdf_table($p,$data['rows']);continue;
        }
        if($r['tipo_certificacion']==='Desglose salarial'&&str_starts_with($line,'[[PLANILLA:')){
            $data=cert_payroll_extract($line);
            if(!$data)throw new DomainException('Detalle salarial inválido.');
            cert_payroll_pdf_table($p,$data['rows']);continue;
        }
        if($r['tipo_certificacion']==='Desglose salarial'&&mb_strtolower($line,'UTF-8')==='atentamente,'&&$p->GetY()>180)$p->AddPage();
        if(mb_strtolower($line,'UTF-8')==='atentamente,')$p->Ln(9);
        if($signer!==null&&$line==='Firmante institucional pendiente de asignación.'){
            if($signaturePath!==null){
                $info=getimagesize($signaturePath);
                if(!$info||$info[2]!==IMAGETYPE_PNG||$info[0]<1||$info[1]<1)throw new DomainException('Imagen de firma inválida.');
                $w=min(55,14*$info[0]/$info[1]);$h=$w*$info[1]/$info[0];
                $p->Image($signaturePath,$drp?11:(215.9-$w)/2,$p->GetY()+(15-$h)/2,$w,$h,'PNG');
            }
            $p->Ln(15);
            $p->SetFont('Arial','B',11);$p->MultiCell(0,5.4,cert_master_text($signer['nombre']),0,$signAlign);
            $p->SetFont('Arial','',11);$p->MultiCell(0,5.4,cert_master_text($signer['rango']),0,$signAlign);
            $p->MultiCell(0,5.4,cert_master_text($signer['cargo']),0,$signAlign);$p->Ln(3);continue;
        }
        if(str_starts_with($line,'Firmante institucional'))$p->Ln(15);
        if(str_starts_with($line,'Iniciales de control:')){
            $p->Ln(4);$p->SetFont('Arial','',8);
            $p->MultiCell(0,4,cert_master_text(trim(substr($line,strlen('Iniciales de control:')))),0,'L');
            $p->Ln(3);continue;
        }
        $center=in_array(mb_strtoupper($line,'UTF-8'),['A QUIEN CONCIERNE:','CERTIFICA:'],true);
        $evaluation=cert_eval_type($r['tipo_certificacion']);
        $p->SetFont('Arial',$center?'B':'',$evaluation?10:11);
        $p->MultiCell(0,$evaluation?4.5:5.4,cert_master_text($line),0,$center?'C':'J');
        $p->Ln($evaluation?2:3);
    }
    if($r['tipo_certificacion']==='Prestaciones CSS'&&$editor!==null){
        $p->SetFont('Arial','',8);$p->MultiCell(0,4,cert_master_text('MINSEG No. PATRONAL '.($editor['patronal']??'{{patronal}}')),0,'L');
    }
    if($corporativa){
        if($p->GetY()>235)throw new DomainException('El contenido invade el espacio de vigencia. Reduzca el texto.');
        $p->SetY(235);$p->SetFont('Arial','I',8);
        $p->Cell(0,5,cert_master_text('ESTE DOCUMENTO TIENE VIGENCIA POR TREINTA (30) DÍAS A PARTIR DE LA FECHA.'),0,1,'C');
    }
    if(($editor!==null&&$p->PageNo()>5)||($editor===null&&(($r['tipo_certificacion']==='Desglose salarial'&&$p->PageNo()>3)||($r['tipo_certificacion']!=='Desglose salarial'&&$p->PageNo()!==1))))throw new DomainException('El documento excede una página carta. Reduzca el contenido.');
    return $p->Output('S');
}
