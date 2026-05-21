<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);

$pageTitle = 'Usuarios';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === (int) ($_SESSION['usuario']['id'] ?? 0)) {
                throw new RuntimeException('No puedes desactivar tu propia sesion.');
            }

            $usuario = db_one($conn, 'SELECT rol, estado FROM usuarios WHERE id = ?', 'i', [$id]);
            if ($usuario) {
                $newState = $usuario['estado'] === 'activo' ? 'inactivo' : 'activo';
                db_exec($conn, 'UPDATE usuarios SET estado = ? WHERE id = ?', 'si', [$newState, $id]);

                if ($usuario['rol'] === 'estudiante') {
                    db_exec($conn, 'UPDATE estudiantes SET estado = ? WHERE usuario_id = ?', 'si', [$newState, $id]);
                }
                if ($usuario['rol'] === 'docente') {
                    db_exec($conn, 'UPDATE docentes SET estado = ? WHERE usuario_id = ?', 'si', [$newState, $id]);
                }
            }

            set_flash('success', 'Estado de usuario actualizado.');
        }
    } catch (Throwable $e) {
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
    }

    redirect('admin/usuarios.php');
}

$rolFiltro = $_GET['rol'] ?? '';
$estadoFiltro = $_GET['estado'] ?? '';
$where = [];
$types = '';
$params = [];

if (in_array($rolFiltro, ['admin', 'docente', 'estudiante'], true)) {
    $where[] = 'rol = ?';
    $types .= 's';
    $params[] = $rolFiltro;
}

if (in_array($estadoFiltro, ['activo', 'inactivo'], true)) {
    $where[] = 'estado = ?';
    $types .= 's';
    $params[] = $estadoFiltro;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$usuarios = db_all(
    $conn,
    "SELECT id, nombre_completo, correo, usuario, rol, estado, fecha_registro
     FROM usuarios
     {$whereSql}
     ORDER BY rol, nombre_completo",
    $types,
    $params
);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-title">
        <h2>Todos los usuarios</h2>
    </div>

    <form method="get" class="row g-2 mb-3">
        <div class="col-12 col-lg-4">
            <select class="form-select" name="rol">
                <option value="">Todos los roles</option>
                <option value="admin" <?= $rolFiltro === 'admin' ? 'selected' : '' ?>>Administrador</option>
                <option value="docente" <?= $rolFiltro === 'docente' ? 'selected' : '' ?>>Docente</option>
                <option value="estudiante" <?= $rolFiltro === 'estudiante' ? 'selected' : '' ?>>Estudiante</option>
            </select>
        </div>
        <div class="col-12 col-lg-4">
            <select class="form-select" name="estado">
                <option value="">Todos los estados</option>
                <option value="activo" <?= $estadoFiltro === 'activo' ? 'selected' : '' ?>>Activos</option>
                <option value="inactivo" <?= $estadoFiltro === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
            </select>
        </div>
        <div class="col-12 col-lg-4 d-grid">
            <button class="btn btn-outline-primary" type="submit">
                <i class="fa-solid fa-filter me-2"></i>Aplicar filtros
            </button>
        </div>
    </form>

    <input class="form-control mb-3" type="search" placeholder="Buscar nombre, correo, usuario o rol" data-table-search="#usersTable">

    <div class="table-responsive">
        <table class="table table-hover align-middle" id="usersTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Usuario</th>
                    <th>Rol</th>
                    <th>Estado</th>
                    <th>Registro</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $usuario): ?>
                    <tr>
                        <td><?= (int) $usuario['id'] ?></td>
                        <td><?= h($usuario['nombre_completo']) ?></td>
                        <td><?= h($usuario['correo']) ?></td>
                        <td><?= h($usuario['usuario']) ?></td>
                        <td><?= h(role_label($usuario['rol'])) ?></td>
                        <td><?= badge_estado($usuario['estado']) ?></td>
                        <td><?= h(format_date($usuario['fecha_registro'])) ?></td>
                        <td>
                            <div class="action-cell">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $usuario['id'] ?>">
                                    <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Activar o desactivar" <?= (int) $usuario['id'] === (int) ($_SESSION['usuario']['id'] ?? 0) ? 'disabled' : '' ?>>
                                        <i class="fa-solid fa-power-off"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$usuarios): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No hay usuarios con esos filtros.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
