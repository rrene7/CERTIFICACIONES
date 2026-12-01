<?php
// /recursos_humanos/subir_certificacion.php
include "../includes/check_auth.php";
if (!in_array($_SESSION['usuario_rol'] ?? '', ['admin','rrhh'])) {
    header("Location: ../login.php");
    exit;
}
include "../db.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id'] ?? 0);

    if ($id <= 0 || !isset($_FILES['archivo'])) {
        header("Location: certificaciones.php?error=1");
        exit;
    }

    // Asegurar carpeta
    $dir = realpath(__DIR__ . "/../uploads/certificaciones");
    if ($dir === false) {
        @mkdir(__DIR__ . "/../uploads/certificaciones", 0775, true);
        $dir = realpath(__DIR__ . "/../uploads/certificaciones");
    }

    // Nombre seguro
    $base = preg_replace('/[^A-Za-z0-9_\.-]/','_', basename($_FILES['archivo']['name']));
    $destName = time() . "_" . $base;
    $destPath = $dir . DIRECTORY_SEPARATOR . $destName;

    // Validar que sea PDF
    $mime = mime_content_type($_FILES['archivo']['tmp_name']);
    if (stripos($mime, 'pdf') === false) {
        header("Location: certificaciones.php?error=1");
        exit;
    }

    if (move_uploaded_file($_FILES['archivo']['tmp_name'], $destPath)) {
        $stmt = $conn->prepare("UPDATE solicitudes_certificaciones
                                SET archivo_respuesta = ?, estado = 'completada', fecha_respuesta = NOW()
                                WHERE id = ?");
        $stmt->bind_param("si", $destName, $id);
        $stmt->execute();
        $stmt->close();

        header("Location: certificaciones.php?ok=1");
        exit;
    } else {
        header("Location: certificaciones.php?error=1");
        exit;
    }
}

header("Location: certificaciones.php");
