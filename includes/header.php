<?php
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;
$pageSubtitle = $pageSubtitle ?? '';
$hideSidebar = $hideSidebar ?? false;
$bodyClass = $hideSidebar ? 'auth-page' : 'app-page';
$user = current_user();
$role = $user['rol'] ?? '';
$cssVersion = @filemtime(__DIR__ . '/../assets/css/styles.css') ?: time();

$menus = [
    'admin' => [
        ['admin/dashboard.php', 'fa-solid fa-gauge-high', 'Dashboard'],
        ['admin/estudiantes.php', 'fa-solid fa-user-graduate', 'Estudiantes'],
        ['admin/docentes.php', 'fa-solid fa-chalkboard-user', 'Docentes'],
        ['admin/cursos.php', 'fa-solid fa-book-open', 'Cursos'],
        ['admin/academico.php', 'fa-solid fa-layer-group', 'Academico'],
        ['admin/asistencias.php', 'fa-solid fa-clipboard-check', 'Asistencias'],
        ['admin/usuarios.php', 'fa-solid fa-users-gear', 'Usuarios'],
        ['admin/reportes.php', 'fa-solid fa-file-lines', 'Reportes'],
    ],
    'docente' => [
        ['docentes/dashboard.php', 'fa-solid fa-chart-line', 'Dashboard'],
        ['docentes/cursos.php', 'fa-solid fa-book-open-reader', 'Cursos'],
    ],
    'estudiante' => [
        ['estudiantes/dashboard.php', 'fa-solid fa-chart-line', 'Dashboard'],
        ['estudiantes/cursos.php', 'fa-solid fa-book-open', 'Cursos'],
        ['estudiantes/horarios.php', 'fa-solid fa-calendar-days', 'Horarios'],
        ['estudiantes/perfil.php', 'fa-solid fa-user-pen', 'Perfil'],
    ],
];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> | <?= APP_NAME ?></title>
    <script>
        (() => {
            try {
                const theme = localStorage.getItem('preu-theme');
                if (theme === 'dark') {
                    document.documentElement.dataset.theme = 'dark';
                }
            } catch (error) {
                delete document.documentElement.dataset.theme;
            }
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/responsive/3.0.2/css/responsive.bootstrap5.min.css" rel="stylesheet">
    <link href="<?= h(url('assets/css/styles.css')) ?>?v=<?= h((string) $cssVersion) ?>" rel="stylesheet">
    <script>
        window.PREU_ACADEMIC_CATALOG = <?= academic_catalog_json(isset($conn) && $conn instanceof mysqli ? $conn : null) ?>;
    </script>
</head>
<body class="<?= h($bodyClass) ?>">
<?php if (!$hideSidebar && $user): ?>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= h(url('index.php')) ?>">
            <span class="brand-mark"><i class="fa-solid fa-graduation-cap"></i></span>
            <span>
                <strong>PREU</strong>
                <small>Control Estudiantil</small>
            </span>
        </a>

        <div class="user-card">
            <div class="avatar"><?= h(strtoupper(substr($user['nombre'] ?? 'U', 0, 1))) ?></div>
            <div>
                <strong><?= h($user['nombre'] ?? 'Usuario') ?></strong>
                <small><?= h(role_label($role)) ?></small>
            </div>
        </div>

        <nav class="sidebar-nav">
            <?php foreach (($menus[$role] ?? []) as $item): ?>
                <a class="<?= h(active_nav($item[0])) ?>" href="<?= h(url($item[0])) ?>">
                    <i class="<?= h($item[1]) ?>"></i>
                    <span><?= h($item[2]) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <form action="<?= h(url('auth/logout.php')) ?>" method="post" class="mt-auto">
            <?= csrf_field() ?>
            <button class="btn btn-light w-100" type="submit">
                <i class="fa-solid fa-right-from-bracket me-2"></i>Cerrar sesion
            </button>
        </form>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <button class="icon-btn d-lg-none" type="button" data-sidebar-toggle aria-label="Abrir menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                <h1><?= h($pageTitle) ?></h1>
                <span><?= h($pageSubtitle ?: date('d/m/Y')) ?></span>
            </div>
            <div class="topbar-actions">
                <span class="topbar-date">
                    <i class="fa-solid fa-calendar-days"></i>
                    <?= h(date('d/m/Y')) ?>
                </span>
                <button class="theme-toggle" type="button" data-theme-toggle aria-label="Cambiar modo oscuro" title="Cambiar modo oscuro">
                    <i class="fa-solid fa-moon"></i>
                    <span>Oscuro</span>
                </button>
                <span class="topbar-user">
                    <span class="avatar topbar-avatar"><?= h(strtoupper(substr($user['nombre'] ?? 'U', 0, 1))) ?></span>
                    <span>
                        <strong><?= h($user['nombre'] ?? 'Usuario') ?></strong>
                        <small><?= h(role_label($role)) ?></small>
                    </span>
                </span>
            </div>
        </header>
        <div class="content-wrap">
            <?= flash_alert_html() ?>
<?php else: ?>
<main class="auth-shell">
    <?= flash_alert_html() ?>
<?php endif; ?>
