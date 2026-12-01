<?php
require_once __DIR__ . '/../../../includes/fpdf/fpdf.php';
include __DIR__ . '/../../../includes/check_auth.php';
require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../includes/auditoria.php';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['vista'])) {
    $id = filter_var($_GET['vista'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    if (!$id || !$uid) { http_response_code(403); exit('Acceso no autorizado'); }
    $st = $conn->prepare("SELECT archivo_solicitud FROM solicitudes_certificaciones WHERE id=? AND usuario_id=?");
    $st->bind_param('ii', $id, $uid);
    $st->execute();
    $st->bind_result($archivo);
    if (!$st->fetch()) { http_response_code(404); exit('Documento no encontrado'); }
    $st->close();
    $base = realpath(__DIR__ . '/pdfs');
    $file = realpath(__DIR__ . '/pdfs/' . basename((string)$archivo));
    if (!$base || !$file || dirname($file) !== $base || !is_file($file)) { http_response_code(404); exit('Documento no encontrado'); }
    header('Content-Type: application/pdf');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . (isset($_GET['descargar']) ? 'attachment' : 'inline') . '; filename="solicitud-certificacion.pdf"');
    readfile($file);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('CSRF token inválido');
}

function capitalizar($texto) { return ucwords(mb_strtolower(trim($texto), 'UTF-8')); }

$fecha            = $_POST['fecha'] ?? '';
$lugar            = capitalizar($_POST['lugar'] ?? '');
$tipo             = $_POST['tipo'] ?? '';
$otros            = $_POST['otros'] ?? '';
$nombre           = capitalizar($_POST['nombre'] ?? '');
$cedula           = $_POST['cedula'] ?? '';
$nss              = $_POST['nss'] ?? '';
$rango            = capitalizar($_POST['rango'] ?? '');
$posicion         = $_POST['posicion'] ?? '';
$planilla         = $_POST['planilla'] ?? '';
$estado           = $_POST['estado'] ?? '';
$parentesco       = capitalizar($_POST['parentesco'] ?? '');
$lugar_trabajo    = capitalizar($_POST['lugar_trabajo'] ?? '');
$fecha_jubilacion = $_POST['fecha_jubilacion'] ?? '';
$telefono         = $_POST['telefono'] ?? '';
$director         = "Director Nacional de Recursos Humanos\nE. S. D.";

$numero_correspondencia = 'CORR-' . date('Y') . '-' . str_pad((string)rand(1,9999), 4, '0', STR_PAD_LEFT);

// Formato institucional de solicitud, basado en el documento original.
function cert_text($v) { return iconv('UTF-8', 'Windows-1252//TRANSLIT', (string)$v); }
function cert_limit($v,$n) { return mb_substr(trim((string)$v),0,$n,'UTF-8'); }
$catalogo = [
 'Pago de Vacaciones Acumuladas','Copias Autenticadas','Hoja Mecanizada',
 'Copias de Formato de Evaluación','Certificación de Puntajes de Evaluación',
 'Certificación de Tiempos de Labores (Acciones de Personal)','Otros'
];
$uid=(int)($_SESSION['usuario_id'] ?? 0);
if (!$uid || !in_array($tipo,$catalogo,true) || trim($nombre)==='' || trim($cedula)==='' || !in_array($estado,['Activo','Jubilado','Inactivo','Q.E.P.D.','Parentesco'],true)) {
    http_response_code(422); exit('Complete los datos requeridos de la solicitud.');
}
$pdf = new FPDF('P','mm','Letter');
$pdf->SetMargins(15,12,15);
$pdf->SetAutoPageBreak(false);
$pdf->AddPage();
$pdf->SetFont('Arial','B',14);
$logo=__DIR__.'/assets/img/logo_dnrh.png';
if (is_file($logo)) $pdf->Image($logo,15,12,14);
$pdf->SetX(31);
$pdf->Cell(0,8,cert_text('Dirección Nacional de Recursos Humanos'),0,1,'C');
$pdf->Line(31,21,200,21);
$pdf->Ln(5);
$pdf->SetFont('Arial','B',11);
foreach (['REPÚBLICA DE PANAMÁ','MINISTERIO DE SEGURIDAD PÚBLICA','DIRECCIÓN NACIONAL DE RECURSOS HUMANOS'] as $line) $pdf->Cell(0,5,cert_text($line),0,1,'C');
$pdf->Ln(5);
$pdf->SetFont('Arial','',10);
$pdf->Cell(0,6,cert_text(cert_limit($lugar,45).', '.$fecha),0,1,'R');
$pdf->Ln(3);
$pdf->MultiCell(0,5,cert_text($director),0,'L');
$pdf->Ln(4);
$pdf->Cell(0,5,cert_text('Señor Director:'),0,1);
$pdf->MultiCell(0,5,cert_text('Con muestras de respeto, solicito, de no mediar inconveniente, la siguiente certificación:'),0,'L');
$pdf->Ln(2);
foreach ($catalogo as $op) {
    if ($op==='Otros') continue;
    $x=$pdf->GetX();$y=$pdf->GetY();
    $pdf->Rect($x,$y+1,4,4);
    if ($tipo===$op) { $pdf->Line($x+.6,$y+3,$x+1.6,$y+4);$pdf->Line($x+1.6,$y+4,$x+3.5,$y+1.5); }
    $pdf->SetX($x+7);
    $pdf->Cell(0,6,cert_text($op),0,1);
}
$pdf->Ln(2);
$pdf->MultiCell(0,5,cert_text(($tipo==='Otros'?'Otros: ':'Para uso exclusivo de / motivo: ').cert_limit($otros,300)),0,'L');
$pdf->Ln(4);
$pdf->SetFont('Arial','B',11);
$pdf->Cell(0,7,cert_text('DATOS GENERALES DEL PETICIONARIO'),0,1,'C');
$pdf->SetFont('Arial','',10);
foreach ([
 'Nombre y Apellido: '.cert_limit($nombre,100),
 'Cédula: '.cert_limit($cedula,30).'     N.° de Seguro Social: '.cert_limit($nss,30),
 'Rango: '.cert_limit($rango,35).'     Posición: '.cert_limit($posicion,20).'     Planilla: '.cert_limit($planilla,20),
 'Estado: '.cert_limit($estado,25).'     Parentesco: '.cert_limit($parentesco,55),
 'Lugar actual de trabajo: '.cert_limit($lugar_trabajo,100),
 'Fecha de jubilación: '.cert_limit($fecha_jubilacion,20).'     Teléfono: '.cert_limit($telefono,30)
] as $line) { $pdf->MultiCell(0,6,cert_text($line),0,'L'); }
$pdf->SetY(max(235,$pdf->GetY()+9));
$pdf->Cell(85,5,'________________________________',0,1,'C');
$pdf->Cell(85,5,cert_text('Firma del solicitante'),0,1,'C');
$pdf->SetY(251);
$pdf->SetFont('Arial','',9);
$pdf->Cell(0,5,cert_text('En caso de fallecimiento, adjuntar documentación de soporte.'),0,1,'R');
$pdf->SetFont('Arial','B',9);
$pdf->Cell(0,5,cert_text('POLICÍA NACIONAL — PROTEGER Y SERVIR'),0,1,'C');

// Guardar PDF
if (!is_dir(__DIR__ . '/pdfs')) { @mkdir(__DIR__ . '/pdfs', 0775, true); }
$nombre_pdf = 'solicitud_' . bin2hex(random_bytes(18)) . '.pdf';
$ruta_pdf   = __DIR__ . '/pdfs/' . $nombre_pdf;
$relPath    = 'recursos_humanos/modulos/certificaciones/pdfs/' . $nombre_pdf;
$pdf->Output('F', $ruta_pdf);

// Insertar en solicitudes_certificaciones
$usuario_id = (int)($_SESSION['usuario_id'] ?? 0);
$est_func   = $estado;
$fecha_jubilacion = $fecha_jubilacion === '' ? null : $fecha_jubilacion;
$stmt = $conn->prepare("INSERT INTO solicitudes_certificaciones (
    usuario_id, tipo_certificacion, estado_laboral, estado_funcional,
    rango, posicion, planilla, telefono_localizable, director_dnrh,
    fecha_jubilacion, estado, archivo_solicitud, fecha_solicitud
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', ?, NOW())");
$stmt->bind_param('issssssssss',
    $usuario_id, $tipo, $estado, $est_func,
    $rango, $posicion, $planilla, $telefono,
    $director, $fecha_jubilacion, $relPath
);
$stmt->execute();
$solicitud_id = (int)$conn->insert_id;
$stmt->close();
auditar($conn, (int)($_SESSION['usuario_id'] ?? 0), "crear_solicitud", "solicitudes_certificaciones", $solicitud_id, null);
$conn->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Solicitud generada</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background-color: #f8f9fa; }
.card { max-width: 1000px; margin: 24px auto; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
.btn-dnrh { background-color: #002B7F; color: white; border: none; }
.btn-dnrh:hover { background-color: #0048B4; color: #fff; }
</style>
</head>
<body>
  <div class="card text-center p-4">
    <h4 class="text-success mb-3">✔ Solicitud generada correctamente</h4>
    <p class="text-muted mb-2">Número de correspondencia: <b><?php echo htmlspecialchars($numero_correspondencia); ?></b></p>
    <p class="text-muted mb-4">Se ha guardado el PDF en el sistema.</p>
    <iframe title="Vista previa de la solicitud" src="generar_pdf.php?vista=<?= $solicitud_id ?>" style="width:100%;height:70vh;border:1px solid #dce4ed;border-radius:6px" class="mb-3"></iframe>
    <div class="d-flex flex-wrap justify-content-center gap-2">
      <a href="generar_pdf.php?vista=<?= $solicitud_id ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">Abrir / Imprimir</a>
      <a href="generar_pdf.php?vista=<?= $solicitud_id ?>&amp;descargar=1" class="btn btn-sm btn-dnrh">Guardar PDF</a>
      <a href="panel.php" class="btn btn-secondary">Volver al Panel</a>
    </div>
  </div>
</body>
</html>
