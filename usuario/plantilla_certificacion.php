<?php
// usuario/plantilla_certificacion.php
require_once __DIR__ . '/../includes/fpdf/fpdf.php';

class CertPDF extends FPDF
{
    function Header()
    {
        // Escudo institucional
        $escudo = __DIR__ . '/../assets/img/imagesescudo_policia.png';
        if (file_exists($escudo)) {
            $this->Image($escudo, 12, 12, 18);
        }

        // Títulos institucionales
        $this->SetFont('Arial', 'B', 13);
        $this->Cell(0, 6, utf8_decode('POLICÍA NACIONAL DE PANAMÁ'), 0, 1, 'C');
        $this->SetFont('Arial', '', 11);
        $this->Cell(0, 6, utf8_decode('DIRECCIÓN NACIONAL DE RECURSOS HUMANOS'), 0, 1, 'C');
        $this->Cell(0, 6, utf8_decode('MINISTERIO DE SEGURIDAD PÚBLICA'), 0, 1, 'C');
        $this->Cell(0, 6, utf8_decode('REPÚBLICA DE PANAMÁ'), 0, 1, 'C');

        // Línea divisoria
        $this->Ln(2);
        $this->SetDrawColor(0,51,102);
        $this->SetLineWidth(0.4);
        $this->Line(12, $this->GetY(), 204, $this->GetY());
        $this->Ln(4);
    }

    function Footer()
    {
        $this->SetY(-18);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(110,110,110);
        $this->Cell(0, 5, utf8_decode('Policía Nacional de Panamá — “Proteger y Servir”'), 0, 1, 'C');
        $this->Cell(0, 5, utf8_decode('Documento generado por el Sistema de Recursos Humanos PNP'), 0, 0, 'C');
    }

    private function box($x,$y,$w,$h) {
        $this->Rect($x,$y,$w,$h);
    }

    private function check($x,$y,$checked=false) {
        $this->Rect($x,$y,4,4);
        if ($checked) {
            $this->Line($x, $y, $x+4, $y+4);
            $this->Line($x+4, $y, $x, $y+4);
        }
    }

    function renderBody(array $d)
    {
        // Fecha y ciudad
        $this->SetFont('Arial','',10);
        $this->Cell(0,6,utf8_decode('Panamá, ').date('d/m/Y'),0,1,'R');
        $this->Ln(1);

        // Director DNHR
        $this->SetFont('Arial','',10);
        $this->Cell(0,5,utf8_decode('Subcomisionado '.$d['director_dnhr'].' '),0,1,'L');
        $this->Cell(0,5,utf8_decode('Director Nacional de Recursos Humanos'),0,1,'L');
        $this->Ln(3);

        // Título
        $this->SetFont('Arial','B',11);
        $this->Cell(0,6,utf8_decode('SOLICITUD DE CERTIFICACIÓN'),0,1,'C');
        $this->Ln(4);

        // Tipos de certificación
        $this->SetFont('Arial','',10);
        $this->Cell(0,6,utf8_decode('Solicito respetuosamente la siguiente certificación:'),0,1,'L');
        $y = $this->GetY();

        $tipos = [
            'tiempo_servicio'   => 'Tiempo de servicio',
            'prima_antiguedad'  => 'Prima de antigüedad',
            'hoja_mecanizada'   => 'Hoja mecanizada',
            'vacaciones_pend'   => 'Vacaciones pendientes',
            'otra'              => 'Otros (especificar)'
        ];

        $x = 14;
        foreach ($tipos as $key => $label) {
            $this->check($x, $y, $d['tipo_certificacion'] === $key);
            $this->SetXY($x+6, $y-1);
            $this->Cell(60,6,utf8_decode($label));
            $x += 60;
            if ($x > 150) { $x = 14; $y += 6; }
        }

        $this->Ln(10);
        $this->SetFont('Arial','B',10);
        $this->Cell(0,6,utf8_decode('DATOS GENERALES DEL PETICIONARIO'),0,1,'C');

        // Cuadro de datos
        $x1=12; $y1=$this->GetY()+1; $w=192; $h=45;
        $this->box($x1,$y1,$w,$h);

        $this->SetXY($x1+3,$y1+3);
        $this->SetFont('Arial','',10);
        $this->Cell(35,5,utf8_decode('Nombre y Apellido:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(70,5,utf8_decode($d['nombre']),0,0,'L');
        $this->SetFont('Arial','',10);
        $this->Cell(18,5,utf8_decode('Cédula:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(40,5,utf8_decode($d['cedula']),0,1,'L');

        $this->SetFont('Arial','',10);
        $this->Cell(18,6,utf8_decode('Rango:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(58,6,utf8_decode($d['rango']),0,0,'L');
        $this->SetFont('Arial','',10);
        $this->Cell(22,6,utf8_decode('Posición:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(25,6,utf8_decode($d['posicion']),0,0,'L');
        $this->SetFont('Arial','',10);
        $this->Cell(20,6,utf8_decode('Planilla:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(25,6,utf8_decode($d['planilla']),0,1,'L');

        $this->SetFont('Arial','',10);
        $this->Cell(30,6,utf8_decode('Estado funcional:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(40,6,utf8_decode(ucfirst($d['estado_laboral'])),0,0,'L');
        $this->SetFont('Arial','',10);
        $this->Cell(38,6,utf8_decode('Tel. Localizable:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(35,6,utf8_decode($d['telefono']),0,0,'L');
        $this->SetFont('Arial','',10);
        $this->Cell(28,6,utf8_decode('F. Jubilación:'),0,0,'L');
        $this->SetFont('Arial','B',10);
        $this->Cell(0,6,utf8_decode($d['fecha_jubilacion']),0,1,'L');

        $this->Ln(10);
        $this->SetFont('Arial','',10);
        $this->Cell(0,6,utf8_decode('Firma del solicitante: _____________________________________________'),0,1,'L');
    }
}

/**
 * ✅ Genera y guarda el PDF con los datos del formulario.
 * Se usa tanto para guardar como para descarga automática.
 */
function generarCertificacionPDF(array $data, string $outputPath)
{
    $pdf = new CertPDF('P','mm','Letter');
    $pdf->AddPage();
    $pdf->renderBody($data);
    $pdf->Output('F', $outputPath);

    // Descarga automática (solo si no es CLI)
    if (php_sapi_name() !== 'cli') {
        $nombreDescarga = 'Certificacion_' . date('Ymd_His') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nombreDescarga . '"');
        readfile($outputPath);
        exit;
    }
}

/**
 * 🔁 Alias compatible con código anterior (seguridad de compatibilidad)
 */
function generar_certificacion_pdf(array $data, string $outputPath)
{
    generarCertificacionPDF($data, $outputPath);
}
?>
