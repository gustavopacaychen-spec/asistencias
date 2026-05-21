<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$usuario = null;

if ($token) {
    $usuario = db_one(
        $conn,
        'SELECT id, correo FROM usuarios WHERE reset_token = ? AND reset_expira >= NOW() LIMIT 1',
        's',
        [$token]
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();

    if (!$usuario) {
        set_flash('danger', 'El enlace ya no es valido.');
        redirect('auth/recuperar.php');
    }

    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if (strlen($password) < 6 || $password !== $confirm) {
        set_flash('danger', 'La contrasena debe tener al menos 6 caracteres y coincidir.');
        redirect('auth/reset.php?token=' . urlencode($token));
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    db_exec($conn, 'UPDATE usuarios SET password = ?, reset_token = NULL, reset_expira = NULL WHERE id = ?', 'si', [$hash, (int) $usuario['id']]);
    set_flash('success', 'Contrasena actualizada. Ya puedes iniciar sesion.');
    redirect('auth/login.php');
}

$pageTitle = 'Nueva contrasena';
$hideSidebar = true;
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-card">
    <div class="auth-logo">
        <span class="brand-mark"><i class="fa-solid fa-shield-halved"></i></span>
        <div>
            <h1>Nueva contrasena</h1>
            <span>El enlace vence en 30 minutos</span>
        </div>
    </div>

    <?php if (!$usuario): ?>
        <div class="alert alert-danger">El enlace es invalido o expiro.</div>
        <a class="btn btn-primary w-100" href="<?= h(url('auth/recuperar.php')) ?>">Solicitar otro enlace</a>
    <?php else: ?>
        <form method="post" class="needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= h($token) ?>">

            <div class="mb-3">
                <label for="password" class="form-label">Nueva contrasena</label>
                <input type="password" class="form-control" id="password" name="password" minlength="6" required>
                <div class="invalid-feedback">Usa al menos 6 caracteres.</div>
            </div>

            <div class="mb-3">
                <label for="password_confirm" class="form-label">Confirmar contrasena</label>
                <input type="password" class="form-control" id="password_confirm" name="password_confirm" minlength="6" required>
                <div class="invalid-feedback">Confirma la contrasena.</div>
            </div>

            <button class="btn btn-primary w-100" type="submit">
                <i class="fa-solid fa-floppy-disk me-2"></i>Guardar
            </button>
        </form>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
