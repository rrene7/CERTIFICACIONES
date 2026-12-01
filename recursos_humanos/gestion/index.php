<?php
require_once __DIR__ . '/../../includes/check_auth.php';
require_once __DIR__ . '/../../includes/config.php';

$rol = $_SESSION['usuario_rol'] ?? '';
if (!in_array($rol, ['admin','rrhh','direccion','usuario'])) {
  header('Location: ../../login.php');
  exit;
}

include __DIR__ . '/../../header.php';
?>
<div class="container mt-4">
  <h3 class="text-primary">
    <i class="fa-solid fa-users"></i> Gestión de Personal (Consultas)
  </h3>
  <div class="alert alert-info mt-3">En construcción</div>
</div>
<?php include __DIR__ . '/../../footer.php'; ?>
