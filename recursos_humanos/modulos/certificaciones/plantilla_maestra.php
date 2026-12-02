<?php
declare(strict_types=1);

/* Elementos gráficos originales extraídos del DOCX institucional.
 * Instalar únicamente marca_agua.png y pie.png; nunca el QR del ejemplo.
 */
class CertInstitutionalDraft extends FPDF {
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
        $this->Cell(0,5,cert_master_text('BORRADOR — PENDIENTE DE VALIDACIÓN Y FIRMA'),0,1,'C');
        $this->Image(__DIR__.'/assets/plantilla/pie.png',10,257,195.9,16.95);
    }
}
function cert_master_text(string $value): string {
    $s=iconv('UTF-8','Windows-1252//TRANSLIT',$value);
    if($s===false)throw new DomainException('Texto no compatible con PDF');
    return $s;
}
function cert_master_pdf(array $r,string $body): string {
    $p=new CertInstitutionalDraft('P','mm','Letter');
    $p->SetMargins(10,21,10);$p->SetAutoPageBreak(true,32);$p->AddPage();
    $p->SetFont('Arial','',11);
    $p->Cell(0,5,cert_master_text('Panamá, '.(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('d/m/Y')),0,1,'R');
    $p->Cell(0,5,cert_master_text('Sin consecutivo oficial · Solicitud N.º '.$r['id']),0,1,'R');
    $p->Ln(6);
    $person=$r['persona']??null;
    if($person){
        $p->MultiCell(0,5,cert_master_text(trim($person['rango'].' '.$person['nombre'])),0,'L');
        $p->MultiCell(0,5,cert_master_text((string)$person['dependencia']),0,'L');
        $p->Cell(0,5,cert_master_text('Posición: '.$person['posicion']),0,1,'L');
    }else{
        $p->Cell(0,5,cert_master_text('Identidad pendiente de verificación en RRHH2029'),0,1,'L');
    }
    $p->Ln(5);$p->SetFont('Arial','B',12);
    $p->MultiCell(0,6,cert_master_text($r['tipo_certificacion']),0,'C');
    $p->Ln(5);$p->SetFont('Arial','',11);
    $p->MultiCell(0,5.8,cert_master_text($body),0,'J');
    $p->Ln(7);
    $p->SetFont('Arial','',10);$p->MultiCell(0,5,cert_master_text('Pendiente de revisión y firma institucional.'),0,'L');
    if($p->PageNo()!==1)throw new DomainException('El documento excede una página carta. Reduzca el contenido.');
    return $p->Output('S');
}
