<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../admin/permisos.php');
    exit;
}

if (!csrf_verify($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('CSRF token inválido');
}

$idUsuario = (int)($_POST['id_usuario'] ?? 0);
$accion    = $_POST['accion'] ?? '';

if ($idUsuario <= 0) {
    header('Location: ../admin/permisos.php');
    exit;
}

if ($accion === 'actualizar' && isset($_POST['rol_id'])) {
    $rolId = (int)$_POST['rol_id'];
    $stmt = $conn->prepare('UPDATE usuarios SET rol_id = ? WHERE id = ?');
    $stmt->bind_param('ii', $rolId, $idUsuario);
    $stmt->execute();
    $stmt->close();
} elseif ($accion === 'desactivar') {
    $stmt = $conn->prepare('UPDATE usuarios SET activo = 0 WHERE id = ?');
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $stmt->close();
} elseif ($accion === 'activar') {
    $stmt = $conn->prepare('UPDATE usuarios SET activo = 1 WHERE id = ?');
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $stmt->close();
}

header('Location: ../admin/permisos.php');
exit;
?>
