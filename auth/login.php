<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';

if (is_logged_in()) {
    redirect_by_role($_SESSION['usuario']['rol'] ?? null);
}

$roles = [
    'admin' => 'Administrador',
    'docente' => 'Docente',
    'estudiante' => 'Estudiante',
];

$roleIcons = [
    'admin' => 'fa-user-shield',
    'docente' => 'fa-chalkboard-user',
    'estudiante' => 'fa-user-graduate',
];

$selectedRole = $forcedRole ?? ($_GET['rol'] ?? 'admin');

if (!array_key_exists($selectedRole, $roles)) {
    $selectedRole = 'admin';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();

    $selectedRole = $_POST['rol'] ?? $selectedRole;
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!array_key_exists($selectedRole, $roles)) {
        $selectedRole = 'admin';
    }

    $usuario = db_one(
        $conn,
        'SELECT id, nombre_completo, correo, usuario, password, rol, estado FROM usuarios WHERE (correo = ? OR usuario = ?) AND rol = ? LIMIT 1',
        'sss',
        [$correo, $correo, $selectedRole]
    );

    if (!$usuario || !password_verify($password, $usuario['password'])) {
        set_flash('danger', 'Correo, usuario o contrasena incorrectos.');
        redirect('auth/login.php?rol=' . urlencode($selectedRole));
    }

    if ($usuario['estado'] !== 'activo') {
        set_flash('warning', 'Tu usuario esta inactivo. Contacta al administrador.');
        redirect('auth/login.php?rol=' . urlencode($selectedRole));
    }

    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id' => (int) $usuario['id'],
        'nombre' => $usuario['nombre_completo'],
        'correo' => $usuario['correo'],
        'usuario' => $usuario['usuario'],
        'rol' => $usuario['rol'],
    ];

    redirect_by_role($usuario['rol']);
}

$pageTitle = 'Iniciar sesion';
$hideSidebar = true;
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-layout">
    <section class="auth-card login-card" aria-labelledby="loginTitle">
        <div class="auth-card-head">
            <span class="auth-kicker">Inicio de sesion</span>
            <h2 id="loginTitle">Acceso <?= h($roles[$selectedRole]) ?></h2>
        </div>

        <div class="quick-login" aria-label="Seleccionar rol">
            <?php foreach ($roles as $roleKey => $roleName): ?>
                <a class="<?= $selectedRole === $roleKey ? 'active' : '' ?>" href="<?= h(url('auth/login.php?rol=' . $roleKey)) ?>">
                    <i class="fa-solid <?= h($roleIcons[$roleKey]) ?>"></i>
                    <span><?= h($roleName) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="post" class="needs-validation login-form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="rol" value="<?= h($selectedRole) ?>">

            <div class="form-field">
                <label for="correo" class="form-label">Correo o usuario</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-envelope"></i></span>
                    <input type="text" class="form-control" id="correo" name="correo" required autofocus autocomplete="username">
                    <div class="invalid-feedback">Ingresa tu correo o usuario.</div>
                </div>
            </div>

            <div class="form-field">
                <label for="password" class="form-label">Contrasena</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                    <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
                    <button class="btn btn-outline-secondary" type="button" data-password-toggle="#password" aria-label="Mostrar contrasena">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                    <div class="invalid-feedback">Ingresa tu contrasena.</div>
                </div>
            </div>

            <button class="btn btn-primary w-100 login-submit" type="submit">
                <i class="fa-solid fa-right-to-bracket"></i>
                <span>Entrar al sistema</span>
            </button>
        </form>

        <div class="auth-links">
            <a href="<?= h(url('auth/recuperar.php')) ?>">Recuperar contrasena</a>
            <span><?= h($roles[$selectedRole]) ?></span>
        </div>
    </section>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
