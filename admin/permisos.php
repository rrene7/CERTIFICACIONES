<?php
require_once __DIR__ . '/../includes/check_auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';

// Consultar usuarios y roles
$sql = "SELECT u.id, u.nombre, u.email, r.id AS rol_id, r.nombre AS rol, u.activo 
        FROM usuarios u
        JOIN roles r ON u.rol_id = r.id";
$result = $conn->query($sql);

// Cargar catálogo de roles
$roles = [];
$rolesRes = $conn->query("SELECT id, nombre FROM roles ORDER BY nombre");
if ($rolesRes) {
    while ($r = $rolesRes->fetch_assoc()) { $roles[] = $r; }
}

ob_start();
?>

<div class="bg-white p-4 rounded shadow-sm">
    <h4 class="text-primary fw-bold mb-3">Gestión de Permisos de Usuarios</h4>
    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle text-center">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Email</th>
                    <th>Rol Actual</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= $row['id'] ?></td>
                    <td><?= htmlspecialchars($row['nombre']) ?></td>
                    <td><?= htmlspecialchars($row['email']) ?></td>
                    <td><?= ucfirst($row['rol']) ?></td>
                    <td>
                        <?php if ($row['activo']): ?>
                            <span class="badge bg-success">Activo</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex justify-content-center gap-2">
                            <form method="POST" action="../includes/gestionar_permisos.php" class="d-flex gap-2">
                                <?= csrf_input(); ?>
                                <input type="hidden" name="accion" value="actualizar">
                                <input type="hidden" name="id_usuario" value="<?= $row['id'] ?>">
                                <select name="rol_id" class="form-select form-select-sm" style="width:auto;">
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?= $role['id'] ?>" <?= (int)$row['rol_id'] === (int)$role['id'] ? 'selected' : '' ?>><?= ucfirst($role['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-primary btn-sm" type="submit">Actualizar</button>
                            </form>
                            <?php if ($row['activo']): ?>
                                <form method="POST" action="../includes/gestionar_permisos.php">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="accion" value="desactivar">
                                    <input type="hidden" name="id_usuario" value="<?= $row['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Desactivar</button>
                                </form>
                            <?php else: ?>
                                <form method="POST" action="../includes/gestionar_permisos.php">
                                    <?= csrf_input(); ?>
                                    <input type="hidden" name="accion" value="activar">
                                    <input type="hidden" name="id_usuario" value="<?= $row['id'] ?>">
                                    <button class="btn btn-success btn-sm" type="submit">Activar</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$contenido = ob_get_clean();
if (defined('PERMISOS_EMBED') && PERMISOS_EMBED === true) {
    echo $contenido;
} else {
    include __DIR__ . '/plantilla.php';
}
?>