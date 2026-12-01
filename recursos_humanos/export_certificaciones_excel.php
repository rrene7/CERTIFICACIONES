<?php
// Export Excel (HTML) de Certificaciones (RRHH)
require_once __DIR__ . '/../includes/check_auth.php';
require_once __DIR__ . '/../db.php';

$rol = strtolower(trim($_SESSION['usuario_rol'] ?? ''));
if (!in_array($rol, ['admin','rrhh','direccion','analista'], true)) {
    http_response_code(403);
    exit('No autorizado');
}

$estadoAllowed = ['', 'pendiente','en_proceso','completada','rechazada'];
$estado = $_GET['estado'] ?? '';
if (!in_array($estado, $estadoAllowed, true)) { $estado = ''; }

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

$filename = 'certificaciones_'.date('Ymd_His').'.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
echo "\xEF\xBB\xBF"; // BOM UTF-8

echo "<html><head><meta charset='UTF-8'><style>table{border-collapse:collapse}td,th{border:1px solid #999;padding:4px}</style></head><body>";
echo "<table>";
echo "<tr><th>ID</th><th>Usuario</th><th>Email</th><th>Tipo</th><th>Estado</th><th>Fecha Solicitud</th><th>Fecha Respuesta</th><th>Motivo</th></tr>";
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $cells = [
            (int)($row['id'] ?? 0),
            htmlspecialchars($row['nombre_usuario'] ?? ''),
            htmlspecialchars($row['email'] ?? ''),
            htmlspecialchars($row['tipo'] ?? ''),
            htmlspecialchars($row['estado'] ?? ''),
            htmlspecialchars($row['fecha_solicitud'] ?? ''),
            htmlspecialchars($row['fecha_respuesta'] ?? ''),
            htmlspecialchars($row['motivo'] ?? ''),
        ];
        echo '<tr>'; foreach($cells as $c){ echo '<td>'.$c.'</td>'; } echo '</tr>';
    }
}
echo "</table></body></html>";
exit;
?>

