<?php
require_once __DIR__ . '/../../../includes/fpdf/fpdf.php';
include __DIR__ . '/../../../includes/check_auth.php';
require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../includes/auditoria.php';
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
$director         = "Subcomisionado Paulo Chu\nDirector Nacional de Recursos Humanos\nE.S.D.";

$numero_correspondencia = 'CORR-' . date('Y') . '-' . str_pad((string)rand(1,9999), 4, '0', STR_PAD_LEFT);

class PDF extends FPDF {
  function Header() {
    if (file_exists('assets/img/logo_dnrh.png')) { $this->Image('assets/img/logo_dnrh.png', 15, 10, 25); }
    $this->SetFont('Arial', 'B', 12);
    $this->Cell(0, 5, utf8_decode('REPÚBLICA DE PANAMÁ'), 0, 1, 'C');
    $this->SetFont('Arial', '', 11);
    $this->Cell(0, 6, utf8_decode('MINISTERIO DE SEGURIDAD PÚBLICA'), 0, 1, 'C');
    $this->SetFont('Arial', 'B', 11);
    $this->Cell(0, 6, utf8_decode('DIRECCIÓN NACIONAL DE RECURSOS HUMANOS'), 0, 1, 'C');
    $this->Ln(3);
    $this->Line(10, 32, 200, 32);
    $this->Ln(8);
  }
}

$pdf = new PDF();
$pdf->AddPage();
$pdf->SetFont('Arial', '', 11);

$pdf->SetXY(160, 35);
$pdf->SetFont('Arial', 'B', 10);
$pdf->SetFillColor(204, 229, 255);
$pdf->Cell(40, 8, utf8_decode($numero_correspondencia), 1, 1, 'C', true);
$pdf->Ln(3);
$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 8, utf8_decode("$lugar, $fecha"), 0, 1, 'R');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 11);
$pdf->MultiCell(0, 6, utf8_decode($director), 0, 'L');
$pdf->Ln(4);
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(0, 8, utf8_decode('Señor Director:'), 0, 1, 'L');
$pdf->Ln(2);
$pdf->SetFont('Arial', '', 11);
$pdf->MultiCell(0, 8, utf8_decode("Con muestras de respeto solicito de no mediar inconveniente la siguiente certificación: $tipo."), 0, 'J');
if (!empty($otros)) { $pdf->MultiCell(0, 8, utf8_decode("Otros: $otros."), 0, 'J'); }
$pdf->Ln(10);

// Datos (bloque resumido)
$pdf->SetFont('Arial', 'B', 11);
$pdf->SetTextColor(0, 43, 127);
$pdf->Cell(0, 8, utf8_decode('DATOS GENERALES DEL SOLICITANTE'), 0, 1, 'C');
$pdf->SetTextColor(0);
$pdf->Ln(2);
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(0, 6, utf8_decode("Nombre: $nombre"), 0, 1);
$pdf->Cell(0, 6, utf8_decode("Cédula: $cedula   NSS: $nss"), 0, 1);
$pdf->Cell(0, 6, utf8_decode("Rango: $rango   Posición: $posicion   Planilla: $planilla"), 0, 1);
$pdf->Cell(0, 6, utf8_decode("Estado laboral: $estado   Parentesco: $parentesco"), 0, 1);
$pdf->Cell(0, 6, utf8_decode("Lugar de trabajo: $lugar_trabajo   Teléfono: $telefono"), 0, 1);
$pdf->Cell(0, 6, utf8_decode("Fecha de Jubilación: $fecha_jubilacion"), 0, 1);
$pdf->Ln(10);

$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 8, utf8_decode('Firma del solicitante: _____________________________________________'), 0, 1, 'L');

// Guardar PDF
if (!is_dir(__DIR__ . '/pdfs')) { @mkdir(__DIR__ . '/pdfs', 0775, true); }
$nombre_pdf = 'solicitud_' . date('Ymd_His') . '_' . preg_replace('/[^A-Za-z0-9]/', '', $cedula) . '.pdf';
$ruta_pdf   = __DIR__ . '/pdfs/' . $nombre_pdf;
$relPath    = 'recursos_humanos/modulos/certificaciones/pdfs/' . $nombre_pdf;
$pdf->Output('F', $ruta_pdf);

// Insertar en solicitudes_certificaciones
$usuario_id = (int)($_SESSION['usuario_id'] ?? 0);
$est_func   = $estado;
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
$stmt->close();
auditar($conn, (int)($_SESSION['usuario_id'] ?? 0), "crear_solicitud", "solicitudes_certificaciones", $conn->insert_id, null);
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
.card { max-width: 650px; margin: 100px auto; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
.btn-dnrh { background-color: #002B7F; color: white; border: none; }
.btn-dnrh:hover { background-color: #0048B4; color: #fff; }
</style>
</head>
<body>
  <div class="card text-center p-4">
    <h4 class="text-success mb-3">✔ Solicitud generada correctamente</h4>
    <p class="text-muted mb-2">Número de correspondencia: <b><?php echo htmlspecialchars($numero_correspondencia); ?></b></p>
    <p class="text-muted mb-4">Se ha guardado el PDF en el sistema.</p>
    <div class="d-flex justify-content-center gap-3">
      <a href="pdfs/<?php echo htmlspecialchars($nombre_pdf); ?>" class="btn btn-dnrh" download>Descargar PDF</a>
      <a href="panel.php" class="btn btn-secondary">Volver al Panel</a>
    </div>
  </div>
</body>
</html>
