<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);

$pageTitle = 'Dashboard administrativo';
$pageSubtitle = 'Accesos directos';

$academicTotal = db_one(
    $conn,
    'SELECT
        (SELECT COUNT(*) FROM niveles_escolares WHERE estado = "activo") +
        (SELECT COUNT(*) FROM grados WHERE estado = "activo") +
        (SELECT COUNT(*) FROM carreras WHERE estado = "activo") +
        (SELECT COUNT(*) FROM secciones WHERE estado = "activo") +
        (SELECT COUNT(*) FROM materias WHERE estado = "activo") AS total'
);

$adminStats = [
    'estudiantes' => count_table($conn, 'estudiantes', 'estado = "activo"'),
    'docentes' => count_table($conn, 'docentes', 'estado = "activo"'),
    'cursos' => count_table($conn, 'cursos', 'estado = "activo"'),
    'asistencias' => count_table($conn, 'asistencias'),
    'academico' => (int) ($academicTotal['total'] ?? 0),
    'usuarios' => count_table($conn, 'usuarios', 'estado = "activo"'),
    'reportes' => count_table($conn, 'boletines'),
];

$adminShortcuts = [
    [
        'label' => 'Estudiantes',
        'url' => 'admin/estudiantes.php',
        'icon' => 'fa-solid fa-user-graduate',
        'tone' => 'primary',
        'value' => $adminStats['estudiantes'],
        'caption' => 'Activos',
    ],
    [
        'label' => 'Docentes',
        'url' => 'admin/docentes.php',
        'icon' => 'fa-solid fa-chalkboard-user',
        'tone' => 'danger',
        'value' => $adminStats['docentes'],
        'caption' => 'Activos',
    ],
    [
        'label' => 'Cursos',
        'url' => 'admin/cursos.php',
        'icon' => 'fa-solid fa-book-open',
        'tone' => 'success',
        'value' => $adminStats['cursos'],
        'caption' => 'Activos',
    ],
    [
        'label' => 'Asistencias',
        'url' => 'admin/asistencias.php',
        'icon' => 'fa-solid fa-clipboard-check',
        'tone' => 'teal',
        'value' => $adminStats['asistencias'],
        'caption' => 'Registros',
    ],
    [
        'label' => 'Academico',
        'url' => 'admin/academico.php',
        'icon' => 'fa-solid fa-layer-group',
        'tone' => 'purple',
        'value' => $adminStats['academico'],
        'caption' => 'Catalogos',
    ],
    [
        'label' => 'Usuarios',
        'url' => 'admin/usuarios.php',
        'icon' => 'fa-solid fa-users-gear',
        'tone' => 'info',
        'value' => $adminStats['usuarios'],
        'caption' => 'Activos',
    ],
    [
        'label' => 'Reportes',
        'url' => 'admin/reportes.php',
        'icon' => 'fa-solid fa-file-lines',
        'tone' => 'neutral',
        'value' => $adminStats['reportes'],
        'caption' => 'Boletines',
    ],
];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="admin-dashboard">
    <section class="admin-quick-panel" aria-label="Accesos directos del administrador">
        <div class="admin-quick-head">
            <span class="academic-kicker">Accesos</span>
            <h2>Accesos rapidos</h2>
        </div>
        <div class="admin-shortcut-grid">
            <?php foreach ($adminShortcuts as $shortcut): ?>
                <a
                    class="admin-shortcut-card tone-<?= h($shortcut['tone']) ?>"
                    href="<?= h(url($shortcut['url'])) ?>"
                >
                    <span class="admin-shortcut-icon" aria-hidden="true"><i class="<?= h($shortcut['icon']) ?>"></i></span>
                    <span class="admin-shortcut-content">
                        <strong><?= h(number_format((int) $shortcut['value'])) ?></strong>
                        <span><?= h($shortcut['label']) ?></span>
                        <small><?= h($shortcut['caption']) ?></small>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
