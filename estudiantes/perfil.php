<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);

$pageTitle = 'Mi perfil';
$estudianteId = get_logged_estudiante_id($conn);

if (!$estudianteId) {
    set_flash('danger', 'No se encontro el perfil estudiante asociado.');
    redirect('auth/login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        $perfilActual = db_one(
            $conn,
            'SELECT e.usuario_id, u.password FROM estudiantes e INNER JOIN usuarios u ON u.id = e.usuario_id WHERE e.id = ?',
            'i',
            [$estudianteId]
        );

        if (!$perfilActual) {
            throw new RuntimeException('Perfil no encontrado.');
        }

        if ($action === 'profile') {
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $correo = trim($_POST['correo'] ?? '');

            db_exec($conn, 'UPDATE estudiantes SET telefono = ?, direccion = ?, correo = ? WHERE id = ?', 'sssi', [$telefono, $direccion, $correo, $estudianteId]);
            db_exec($conn, 'UPDATE usuarios SET correo = ? WHERE id = ?', 'si', [$correo, (int) $perfilActual['usuario_id']]);

            $_SESSION['usuario']['correo'] = $correo;
            set_flash('success', 'Perfil actualizado.');
        }

        if ($action === 'password') {
            $actual = $_POST['actual'] ?? '';
            $nuevo = $_POST['nuevo'] ?? '';
            $confirmar = $_POST['confirmar'] ?? '';

            if (!password_verify($actual, $perfilActual['password']) || strlen($nuevo) < 6 || $nuevo !== $confirmar) {
                throw new RuntimeException('Verifica la contrasena actual y la nueva contrasena.');
            }

            $hash = password_hash($nuevo, PASSWORD_BCRYPT);
            db_exec($conn, 'UPDATE usuarios SET password = ? WHERE id = ?', 'si', [$hash, (int) $perfilActual['usuario_id']]);
            set_flash('success', 'Contrasena actualizada.');
        }
    } catch (Throwable $e) {
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
    }

    redirect('estudiantes/perfil.php');
}

$perfil = db_one(
    $conn,
    'SELECT e.*, u.usuario
     FROM estudiantes e
     INNER JOIN usuarios u ON u.id = e.usuario_id
     WHERE e.id = ?',
    'i',
    [$estudianteId]
);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="row g-3">
    <div class="col-12 col-xl-7">
        <section class="panel">
            <div class="panel-title">
                <h2>Datos personales</h2>
            </div>
            <form method="post" class="needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Nombre completo</label>
                        <input type="text" class="form-control" value="<?= h($perfil['nombre_completo'] ?? '') ?>" disabled>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">DPI</label>
                        <input type="text" class="form-control" value="<?= h($perfil['dpi'] ?? '') ?>" disabled>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Carrera</label>
                        <input type="text" class="form-control" value="<?= h($perfil['carrera'] ?? '') ?>" disabled>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Telefono</label>
                        <input type="text" class="form-control" name="telefono" value="<?= h($perfil['telefono'] ?? '') ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Correo</label>
                        <input type="email" class="form-control" name="correo" value="<?= h($perfil['correo'] ?? '') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Direccion</label>
                        <input type="text" class="form-control" name="direccion" value="<?= h($perfil['direccion'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary" type="submit">
                            <i class="fa-solid fa-floppy-disk me-2"></i>Guardar cambios
                        </button>
                    </div>
                </div>
            </form>
        </section>
    </div>
    <div class="col-12 col-xl-5">
        <section class="panel">
            <div class="panel-title">
                <h2>Cambiar contrasena</h2>
            </div>
            <form method="post" class="needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <div class="mb-3">
                    <label class="form-label">Contrasena actual</label>
                    <input type="password" class="form-control" name="actual" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nueva contrasena</label>
                    <input type="password" class="form-control" name="nuevo" minlength="6" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Confirmar contrasena</label>
                    <input type="password" class="form-control" name="confirmar" minlength="6" required>
                </div>
                <button class="btn btn-outline-primary" type="submit">
                    <i class="fa-solid fa-key me-2"></i>Actualizar
                </button>
            </form>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
