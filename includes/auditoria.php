<?php
function auditar($conn, $usuario_id, $accion, $entidad, $entidad_id, $detalle = null) {
    $conn->query("CREATE TABLE IF NOT EXISTS auditoria (id INT AUTO_INCREMENT PRIMARY KEY, usuario_id INT NULL, accion VARCHAR(50) NOT NULL, entidad VARCHAR(50) NOT NULL, entidad_id INT NULL, detalle TEXT NULL, ip VARCHAR(64) NULL, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
    $stmt = $conn->prepare("INSERT INTO auditoria (usuario_id, accion, entidad, entidad_id, detalle, ip) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ississ", $usuario_id, $accion, $entidad, $entidad_id, $detalle, $ip);
    $stmt->execute();
    $stmt->close();
}
?>
