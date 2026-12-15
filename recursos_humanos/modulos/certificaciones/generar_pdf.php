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
    require_once __DIR__.'/atencion_presencial.php';
    cert_presencial_install($conn);
    if(cert_presencial_get($conn,(int)$id)&&!cert_presencial_allowed($conn)){http_response_code(403);exit('Acceso no autorizado');}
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

require_once __DIR__.'/rrhh_peticionario.php';
require_once __DIR__.'/catalogo.php';
require_once __DIR__.'/solicitud_datos.php';
require_once __DIR__.'/atencion_presencial.php';
require_once __DIR__.'/drp.php';
$drp=($_POST['modo']??'personal')==='drp';
$presencial=$drp||($_POST['modo']??'personal')==='presencial';
$drpMeta=null;
$correo='';$medio='presencial';$actor=null;
try {
    cert_presencial_install($conn);
    cert_solicitud_datos_install($conn);
    if($drp)cert_drp_install($conn);
    if($presencial){
        if(!cert_presencial_allowed($conn)){http_response_code(403);exit('Atención presencial no autorizada');}
        $actor=cert_actor($conn);
        $bid=filter_var($_POST['beneficiario_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $peticionario=$bid?($drp?cert_drp_person(cert_directory_db(),$bid):cert_presencial_person(cert_directory_db(),$bid)):null;
        if($drp)$drpMeta=cert_drp_metadata($_POST);
        $correo=$drp?'':trim((string)($_POST['correo_entrega']??''));
        $medio=$drp?'presencial':(string)($_POST['medio_entrega']??'');
        $tel=preg_replace('/[\s()+-]/','',(string)($_POST['telefono']??''));
        if(($_POST['consentimiento']??'')!=='1'||!in_array($medio,['presencial','correo','whatsapp'],true)||strlen($correo)>254||($correo!==''&&!filter_var($correo,FILTER_VALIDATE_EMAIL))||($medio==='correo'&&$correo==='')||($medio==='whatsapp'&&!preg_match('/^(?:507)?[0-9]{8}$/D',$tel))){http_response_code(422);exit('Verifique el consentimiento y los datos de entrega.');}
    }else{
        $peticionario=cert_rrhh_peticionario($conn);
        if(($peticionario['estado']??'')!=='Activo')$peticionario=null;
    }
}catch(Throwable $e){error_log('Certificaciones: consulta RRHH no disponible');$peticionario=null;}
if (!$peticionario) { http_response_code(403); exit('No se pudo verificar su vinculación con RRHH2029.'); }

function capitalizar($texto) { return ucwords(mb_strtolower(trim($texto), 'UTF-8')); }

$fecha            = $_POST['fecha'] ?? '';
$lugar            = capitalizar($_POST['lugar'] ?? '');
$tipo             = $_POST['tipo'] ?? '';
if(($tipo==='DRP')!==$drp){http_response_code(422);exit('DRP requiere registro institucional autorizado.');}
$otros            = $_POST['otros'] ?? '';
if($drp)$otros='Nota DRP '.$drpMeta['nota_recibida'].' · Control '.$drpMeta['numero_control'].' · '.mb_substr((string)$otros,0,100);
$nombre = (string)($peticionario['nombre'] ?? '');
$cedula = (string)($peticionario['cedula'] ?? '');
$nss = (string)($peticionario['nss'] ?? '');
$rango = (string)($peticionario['rango'] ?? '');
$posicion = (string)($peticionario['posicion'] ?? '');
$planilla         = $_POST['planilla'] ?? '';
$estado = (string)($peticionario['estado'] ?? '');
$parentesco = '';
$lugar_trabajo = (string)($peticionario['lugar_trabajo'] ?? '');
$fecha_jubilacion = $estado === 'Jubilado' ? (string)($peticionario['fecha_jubilacion'] ?? '') : '';
$telefono         = $_POST['telefono'] ?? '';
$director         = "Director Nacional de Recursos Humanos\nE. S. D.";

$numero_correspondencia = 'CORR-' . date('Y') . '-' . str_pad((string)rand(1,9999), 4, '0', STR_PAD_LEFT);

// Formato institucional de solicitud, basado en el documento original.
function cert_text($v) { return iconv('UTF-8', 'Windows-1252//TRANSLIT', (string)$v); }
function cert_limit($v,$n) { return mb_substr(trim((string)$v),0,$n,'UTF-8'); }
$catalogo = array_merge(cert_catalogo_tipos(), ['Otros', 'Certificación de Puntajes de Evaluación']);
$uid=(int)($_SESSION['usuario_id'] ?? 0);
if (!$uid || !in_array($tipo,$catalogo,true) || trim($nombre)==='' || trim($cedula)==='' || !in_array($estado,['Activo','Jubilado','Inactivo','Q.E.P.D.','Parentesco'],true)) {
    http_response_code(422); exit('Complete los datos requeridos de la solicitud.');
}
if($presencial){
    $expected=match($tipo){'Policía activo'=>['police','Activo'],'Policía inactivo'=>['police','Inactivo'],'MNJ activo'=>['mnj','Activo'],'MNJ inactivo'=>['mnj','Inactivo'],default=>null};
    $actualEstado=$estado==='Jubilado'?'Inactivo':$estado;
    if($expected&&[$peticionario['categoria'],$actualEstado]!==$expected){http_response_code(422);exit('La certificación no corresponde a la categoría o estado del peticionario.');}
}else if(in_array($tipo,['Policía inactivo','MNJ inactivo'],true)){http_response_code(422);exit('La certificación de inactivos se tramita por atención presencial.');}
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
$fechaFormato = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
$meses=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$fechaImpresion=$fechaFormato ? $fechaFormato->format('j').' de '.$meses[(int)$fechaFormato->format('n')-1].' de '.$fechaFormato->format('Y') : $fecha;
$pdf->Cell(0,6,cert_text(cert_limit($lugar,45).', '.$fechaImpresion),0,1,'R');
$pdf->Ln(3);
$pdf->MultiCell(0,5,cert_text($director),0,'L');
$pdf->Ln(4);
$pdf->Cell(0,5,cert_text('Señor Director:'),0,1);
$pdf->MultiCell(0,5,cert_text($drp?'Registro interno de solicitud de la Dirección Nacional de Responsabilidad Profesional. No sustituye la nota original.':($presencial?'Solicitud registrada por atención presencial a petición del beneficiario indicado.':'Con muestras de respeto, solicito, de no mediar inconveniente, la siguiente certificación:' )),0,'L');
$pdf->Ln(2);
// Mantener el formulario original y agregar la selección ampliada sin aumentar su altura.
$opcionesOriginales = [
 'Pago de Vacaciones Acumuladas','Copias Autenticadas','Hoja Mecanizada',
 'Copias de Formato de Evaluación','Certificación de Puntajes de Evaluación',
 'Certificación de Tiempos de Labores (Acciones de Personal)'
];
if (in_array($tipo, ['Certificación de puntajes — Activos','Certificación de puntajes — Inactivos'], true)) {
    $opcionesOriginales[4] = $tipo;
}
if (!in_array($tipo,$opcionesOriginales,true)) {
    // Para los nuevos tipos, sustituir la lista impresa por la selección explícita,
    // sin alterar el encabezado, datos, firma ni pie de página.
    $opcionesOriginales = [$tipo];
}
foreach ($opcionesOriginales as $op) {
    $x=$pdf->GetX();$y=$pdf->GetY();
    $pdf->Rect($x,$y+1,4,4);
    if ($tipo===$op) { $pdf->Line($x+.6,$y+3,$x+1.6,$y+4);$pdf->Line($x+1.6,$y+4,$x+3.5,$y+1.5); }
    $pdf->SetX($x+7);
    $pdf->Cell(0,6,cert_text($op),0,1);
}
if (count($opcionesOriginales)===1) $pdf->Ln(30);
$pdf->Ln(3);
// Campos de ancho fijo: las etiquetas y los valores mantienen su alineación.
function cert_field($pdf,$x,$y,$w,$label,$value,$labelWidth=0) {
    $pdf->SetXY($x,$y);
    $pdf->SetFont('Arial','',10);
    $label=cert_text($label);
    $lw=$labelWidth ?: $pdf->GetStringWidth($label)+3;
    $pdf->Cell($lw,6,$label);
    $value=cert_text(preg_replace('/\s+/u',' ',trim((string)$value)));
    $available=$w-$lw-2;
    $size=10;
    while ($size>7 && $pdf->GetStringWidth($value)>$available) { $size-=.5; $pdf->SetFont('Arial','',$size); }
    if ($pdf->GetStringWidth($value)>$available) {
        while (strlen($value)>0 && $pdf->GetStringWidth($value.'...')>$available) $value=substr($value,0,-1);
        $value.='...';
    }
    $pdf->Cell($w-$lw,6,$value,0,0,'L');
    $pdf->SetDrawColor(95,95,95);
    $pdf->SetLineWidth(.18);
    $pdf->Line($x+$lw,$y+5.7,$x+$w-2,$y+5.7);
    $pdf->SetFont('Arial','',10);
}
$y=$pdf->GetY();
$pdf->SetXY(15,$y);
$pdf->SetFont('Arial','',10);
$pdf->MultiCell(185,5,cert_text(($tipo==='Otros'?'Otros: ':'Para uso exclusivo de / motivo: ').cert_limit($otros,300)),0,'L');
$y=max($pdf->GetY()+3,$y+13);
$pdf->Line(15,$y,200,$y);
$pdf->SetXY(15,$y+2);
$pdf->SetFont('Arial','B',11);
$pdf->Cell(185,7,cert_text($drp?'DATOS DEL FUNCIONARIO CONSULTADO':'DATOS GENERALES DEL PETICIONARIO'),0,1,'C');
$y=$pdf->GetY()+3;
cert_field($pdf,15,$y,185,'Nombre y apellido:',$nombre,36);
$y+=9;
cert_field($pdf,15,$y,88,'Cédula:',$cedula,18);
cert_field($pdf,106,$y,94,'N.° Seguro Social:',$nss,36);
$y+=9;
cert_field($pdf,15,$y,68,'Rango:',$rango,15);
cert_field($pdf,85,$y,56,'Posición:',$posicion,19);
cert_field($pdf,143,$y,57,'Planilla:',$planilla,17);
$y+=10;
$pdf->SetFont('Arial','',10);
foreach (['Activo','Jubilado','Inactivo','Q.E.P.D.','Parentesco'] as $i=>$op) {
    $x=15+$i*37;
    $pdf->Rect($x,$y+1,3.5,3.5);
    if ($estado===$op) {
        $pdf->Line($x+.5,$y+2.5,$x+1.4,$y+3.7);
        $pdf->Line($x+1.4,$y+3.7,$x+3.1,$y+1.5);
    }
    $pdf->SetXY($x+5,$y);
    $pdf->Cell(31,6,cert_text($op));
}
$y+=9;
cert_field($pdf,15,$y,185,'Parentesco:',$parentesco,25);
$y+=9;
cert_field($pdf,15,$y,185,'Dirección, Zona o Servicio:',$lugar_trabajo,49);
$y+=9;
cert_field($pdf,15,$y,88,'Fecha de jubilación:',$fecha_jubilacion,38);
cert_field($pdf,106,$y,94,'Teléfono localizable:',$telefono,39);
$y+=16;
$pdf->SetXY(15,$y);
$pdf->Line(15,$y+4,85,$y+4);
$pdf->SetXY(15,$y+5);
$pdf->Cell(70,5,cert_text($drp?'Registro institucional':'Firma del solicitante'),0,0,'C');
$pdf->SetXY(90,$y+5);
$pdf->SetFont('Arial','',8);
$pdf->MultiCell(110,4,cert_text('En caso de fallecimiento, adjuntar documentación de soporte.'),0,'R');
$pdf->SetY(263);
$pdf->Line(15,261,200,261);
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
try {
$conn->begin_transaction();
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
cert_solicitud_motivo($conn,$solicitud_id,cert_limit($otros,300));
if($presencial){
    $bname=(string)$peticionario['nombre'];$registrador=(int)$actor['employee_id'];$telefono=mb_substr(trim((string)$telefono),0,30);$bid=(int)$peticionario['id'];
    $s=$conn->prepare("INSERT INTO cert_atencion_presencial(solicitud_id,beneficiario_id,beneficiario_nombre,registrado_por,correo,telefono,medio,consentimiento) VALUES (?,?,?,?,?,?,?,1)");
    $s->bind_param('iisisss',$solicitud_id,$bid,$bname,$registrador,$correo,$telefono,$medio);$s->execute();$s->close();
}
if($drp){$s=$conn->prepare('INSERT INTO cert_drp_institucional(solicitud_id,nota_recibida,numero_control,destinatario,tratamiento,registrado_por) VALUES (?,?,?,?,?,?)');$s->bind_param('issssi',$solicitud_id,$drpMeta['nota_recibida'],$drpMeta['numero_control'],$drpMeta['destinatario'],$drpMeta['tratamiento'],$registrador);$s->execute();$s->close();}
auditar($conn, (int)($_SESSION['usuario_id'] ?? 0), "crear_solicitud", "solicitudes_certificaciones", $solicitud_id, null);
$conn->commit();
}catch(Throwable $e){$conn->rollback();if(is_file($ruta_pdf))unlink($ruta_pdf);error_log('Certificaciones: registro no disponible '.get_class($e));http_response_code(503);exit('No se pudo registrar la solicitud.');}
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
