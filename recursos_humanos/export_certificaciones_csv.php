<?php
// Export CSV de Certificaciones (RRHH)
require_once __DIR__ . '/../includes/check_auth.php';
require_once __DIR__ . '/../db.php';

// Roles permitidos en RRHH
$rol = strtolower(trim($_SESSION['usuario_rol'] ?? ''));
if (!in_array($rol, ['admin','rrhh','direccion','analista'], true)) {
    http_response_code(403);
    exit('No autorizado');
}

// Filtros
$estadoAllowed = ['', 'pendiente','en_proceso','completada','rechazada'];
$estado = $_GET['estado'] ?? '';
if (!in_array($estado, $estadoAllowed, true)) { $estado = ''; }

// Consulta base similar a la vista
$sql = "
SELECT 
    s.id,
    u.nombre        AS nombre_usuario,
    u.email,
    s.tipo_certificacion AS tipo,
    s.estado,
    s.fecha_solicitud,
    s.fecha_respuesta,
    s.motivo
FROM solicitudes_certificaciones s
JOIN usuarios u ON u.id = s.usuario_id
";

$params = [];
$types  = '';
if ($estado !== '') {
    $sql .= " WHERE s.estado = ?";
    $params[] = $estado; $types .= 's';
}
$sql .= " ORDER BY s.fecha_solicitud DESC";

if ($types !== '') {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    $res = $conn->query($sql);
}

// Encabezados CSV
$filename = 'certificaciones_'.date('Ymd_His').'.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
// BOM para Excel en Windows
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
// Encabezados de columnas
fputcsv($out, ['ID','Usuario','Email','Tipo','Estado','Fecha Solicitud','Fecha Respuesta','Motivo'], ';');

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $id      = (int)($row['id'] ?? 0);
        $usuario = $row['nombre_usuario'] ?? '';
        $email   = $row['email'] ?? '';
        $tipo    = $row['tipo'] ?? '';
        $estadoR = $row['estado'] ?? '';
        $fs      = $row['fecha_solicitud'] ?? '';
        $fr      = $row['fecha_respuesta'] ?? '';
        $motivo  = $row['motivo'] ?? '';
        fputcsv($out, [$id,$usuario,$email,$tipo,$estadoR,$fs,$fr,$motivo], ';');
    }
}
fclose($out);
exit;
?>

