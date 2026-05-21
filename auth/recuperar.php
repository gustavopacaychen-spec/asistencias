<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';

$resetLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();

    $correo = trim($_POST['correo'] ?? '');
    $usuario = db_one($conn, 'SELECT id, correo FROM usuarios WHERE correo = ? AND estado = "activo" LIMIT 1', 's', [$correo]);

    if ($usuario) {
        $token = bin2hex(random_bytes(24));
        $expires = date('Y-m-d H:i:s', strtotime('+30 minutes'));
        db_exec($conn, 'UPDATE usuarios SET reset_token = ?, reset_expira = ? WHERE id = ?', 'ssi', [$token, $expires, (int) $usuario['id']]);
        $resetLink = url('auth/reset.php?token=' . urlencode($token));
    } else {
        set_flash('info', 'Si el correo existe y esta activo, podras recuperar la contrasena.');
        redirect('auth/recuperar.php');
    }
}

$pageTitle = 'Recuperar contrasena';
$hideSidebar = true;
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-card">
    <div class="auth-logo">
        <span class="brand-mark"><i class="fa-solid fa-key"></i></span>
        <div>
            <h1>Recuperacion</h1>
            <span>Restablece tu acceso local</span>
        </div>
    </div>

    <?php if ($resetLink): ?>
        <div class="alert alert-success">
            En modo local no se envia correo. Usa este enlace para crear una nueva contrasena:
            <a class="fw-semibold" href="<?= h($resetLink) ?>">Restablecer ahora</a>
        </div>
    <?php endif; ?>

    <form method="post" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
            <label for="correo" class="form-label">Correo registrado</label>
            <input type="email" class="form-control" id="correo" name="correo" required>
            <div class="invalid-feedback">Ingresa un correo valido.</div>
        </div>
        <button class="btn btn-primary w-100" type="submit">
            <i class="fa-solid fa-paper-plane me-2"></i>Generar enlace
        </button>
    </form>

    <a class="d-inline-flex mt-4" href="<?= h(url('auth/login.php')) ?>">
        <i class="fa-solid fa-arrow-left me-2 mt-1"></i>Volver al login
    </a>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
