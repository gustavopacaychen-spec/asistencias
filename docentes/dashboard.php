<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

$pageTitle = 'Dashboard';
$docenteId = get_logged_docente_id($conn);

if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$totalCourses = (int) (db_one($conn, 'SELECT COUNT(*) AS total FROM cursos WHERE docente_id = ? AND estado = "activo"', 'i', [$docenteId])['total'] ?? 0);
$totalStudents = (int) (db_one(
    $conn,
    'SELECT COUNT(DISTINCT i.estudiante_id) AS total
     FROM inscripciones i
     INNER JOIN cursos c ON c.id = i.curso_id
     WHERE c.docente_id = ? AND i.estado = "activo" AND c.estado = "activo"',
    'i',
    [$docenteId]
)['total'] ?? 0);
$totalAssistances = (int) (db_one(
    $conn,
    'SELECT COUNT(*) AS total
     FROM asistencias a
     INNER JOIN cursos c ON c.id = a.curso_id
     WHERE c.docente_id = ?',
    'i',
    [$docenteId]
)['total'] ?? 0);
$totalGrades = (int) (db_one(
    $conn,
    'SELECT COUNT(*) AS total
     FROM notas n
     INNER JOIN cursos c ON c.id = n.curso_id
     WHERE c.docente_id = ?',
    'i',
    [$docenteId]
)['total'] ?? 0);
$totalBulletins = (int) (db_one(
    $conn,
    'SELECT COUNT(*) AS total
     FROM boletines b
     WHERE b.generado_por = ?',
    'i',
    [(int) ($_SESSION['usuario']['id'] ?? 0)]
)['total'] ?? 0);
$average = db_one(
    $conn,
    'SELECT AVG(n.nota) AS promedio
     FROM notas n
     INNER JOIN cursos c ON c.id = n.curso_id
     WHERE c.docente_id = ?',
    'i',
    [$docenteId]
);
$generalAverage = $average && $average['promedio'] !== null ? number_format((float) $average['promedio'], 2) : 'Pendiente';

$recentGrades = db_all(
    $conn,
    'SELECT n.fecha_registro AS fecha, e.nombre_completo AS estudiante, c.nombre_curso, CONCAT("Nota ", n.unidad, ": ", n.nota) AS detalle
     FROM notas n
     INNER JOIN estudiantes e ON e.id = n.estudiante_id
     INNER JOIN cursos c ON c.id = n.curso_id
     WHERE c.docente_id = ?
     ORDER BY n.fecha_registro DESC
     LIMIT 4',
    'i',
    [$docenteId]
);

$recentAttendance = db_all(
    $conn,
    'SELECT a.fecha_registro AS fecha, e.nombre_completo AS estudiante, c.nombre_curso, CONCAT("Asistencia: ", a.estado_asistencia) AS detalle
     FROM asistencias a
     INNER JOIN estudiantes e ON e.id = a.estudiante_id
     INNER JOIN cursos c ON c.id = a.curso_id
     WHERE c.docente_id = ?
     ORDER BY a.fecha_registro DESC
     LIMIT 4',
    'i',
    [$docenteId]
);

$recentActivity = array_merge($recentGrades, $recentAttendance);
usort($recentActivity, static fn($a, $b) => strtotime($b['fecha']) <=> strtotime($a['fecha']));
$recentActivity = array_slice($recentActivity, 0, 6);

$assignedAreas = db_all(
    $conn,
    'SELECT c.nivel_escolar, c.carrera, c.grado, c.seccion, c.ciclo_escolar,
            COUNT(DISTINCT c.id) AS cursos,
            COUNT(DISTINCT i.estudiante_id) AS estudiantes
     FROM cursos c
     LEFT JOIN inscripciones i ON i.curso_id = c.id AND i.estado = "activo"
     WHERE c.docente_id = ? AND c.estado = "activo"
     GROUP BY c.nivel_escolar, c.carrera, c.grado, c.seccion, c.ciclo_escolar
     ORDER BY c.ciclo_escolar DESC, c.nivel_escolar, c.carrera, c.grado, c.seccion',
    'i',
    [$docenteId]
);

$assignedCourses = db_all(
    $conn,
    'SELECT c.id, c.nombre_curso, c.horario, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.ciclo_escolar,
            COALESCE(i.total, 0) AS inscritos
     FROM cursos c
     LEFT JOIN (
        SELECT curso_id, COUNT(*) AS total
        FROM inscripciones
        WHERE estado = "activo"
        GROUP BY curso_id
     ) i ON i.curso_id = c.id
     WHERE c.docente_id = ? AND c.estado = "activo"
     ORDER BY c.ciclo_escolar DESC, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.nombre_curso
     LIMIT 6',
    'i',
    [$docenteId]
);

$teacherShortcuts = [
    [
        'label' => 'Cursos',
        'url' => 'docentes/cursos.php',
        'icon' => 'fa-solid fa-book-open-reader',
        'tone' => 'primary',
        'value' => $totalCourses,
        'caption' => 'Asignados',
    ],
    [
        'label' => 'Notas',
        'url' => 'docentes/notas.php',
        'icon' => 'fa-solid fa-file-lines',
        'tone' => 'danger',
        'value' => $totalGrades,
        'caption' => 'Guardadas',
    ],
    [
        'label' => 'Estudiantes',
        'url' => 'docentes/cursos.php',
        'icon' => 'fa-solid fa-user-graduate',
        'tone' => 'purple',
        'value' => $totalStudents,
        'caption' => 'Activos',
    ],
    [
        'label' => 'Horarios',
        'url' => 'docentes/horarios.php',
        'icon' => 'fa-solid fa-calendar-days',
        'tone' => 'teal',
        'value' => $totalCourses,
        'caption' => 'Cursos',
    ],
    [
        'label' => 'Reportes',
        'url' => 'docentes/reportes.php',
        'icon' => 'fa-solid fa-chart-pie',
        'tone' => 'info',
        'value' => $totalBulletins,
        'caption' => 'Generados',
    ],
    [
        'label' => 'Perfil',
        'url' => 'docentes/perfil.php',
        'icon' => 'fa-solid fa-user-pen',
        'tone' => 'secondary',
        'value' => 'Mi',
        'caption' => 'Cuenta',
    ],
];

$teacherDashboardCssVersion = @filemtime(__DIR__ . '/../assets/css/teacher_dashboard.css') ?: time();
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= h(url('assets/css/teacher_dashboard.css')) ?>?v=<?= h((string) $teacherDashboardCssVersion) ?>">
<div class="teacher-dashboard">
    <section class="teacher-quick-panel" aria-label="Accesos directos del docente">
        <div class="teacher-quick-head">
            <span class="academic-kicker">Accesos</span>
            <h2>Accesos directos</h2>
        </div>
        <div class="teacher-shortcut-grid">
            <?php foreach ($teacherShortcuts as $shortcut): ?>
                <a
                    class="teacher-shortcut-card tone-<?= h($shortcut['tone']) ?>"
                    href="<?= h(url($shortcut['url'])) ?>"
                >
                    <span class="teacher-shortcut-icon" aria-hidden="true"><i class="<?= h($shortcut['icon']) ?>"></i></span>
                    <span class="teacher-shortcut-content">
                        <strong><?= is_numeric($shortcut['value']) ? h(number_format((int) $shortcut['value'])) : h($shortcut['value']) ?></strong>
                        <span><?= h($shortcut['label']) ?></span>
                        <small><?= h($shortcut['caption']) ?></small>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
