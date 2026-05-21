<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);
ensure_academic_schema($conn);
ensure_db_column($conn, 'notas', 'actividad', 'VARCHAR(120) NULL AFTER `unidad`');
ensure_db_column($conn, 'notas', 'parcial', 'DECIMAL(5,2) NULL AFTER `actividad`');
ensure_db_column($conn, 'notas', 'examen', 'DECIMAL(5,2) NULL AFTER `parcial`');
ensure_db_column($conn, 'notas', 'promedio', 'DECIMAL(5,2) NULL AFTER `examen`');
$conn->query(
    "CREATE TABLE IF NOT EXISTS materiales_curso (
        id INT AUTO_INCREMENT PRIMARY KEY,
        curso_id INT NOT NULL,
        docente_id INT NOT NULL,
        titulo VARCHAR(140) NOT NULL,
        archivo_nombre VARCHAR(255) NOT NULL,
        archivo_ruta VARCHAR(255) NOT NULL,
        archivo_tipo VARCHAR(120) NULL,
        archivo_tamano INT UNSIGNED NOT NULL DEFAULT 0,
        fecha_subida TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_materiales_curso (curso_id),
        INDEX idx_materiales_docente (docente_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$estudianteId = get_logged_estudiante_id($conn);
if (!$estudianteId) {
    set_flash('danger', 'No se encontro el perfil estudiante asociado.');
    redirect('auth/login.php');
}

$courseId = (int) ($_GET['id'] ?? 0);
$curso = $courseId > 0
    ? db_one(
        $conn,
        'SELECT c.*, d.nombre_completo AS docente_nombre, i.fecha_inscripcion
         FROM inscripciones i
         INNER JOIN cursos c ON c.id = i.curso_id
         LEFT JOIN docentes d ON d.id = c.docente_id
         WHERE i.estudiante_id = ? AND i.curso_id = ? AND i.estado = "activo" AND c.estado = "activo"',
        'ii',
        [$estudianteId, $courseId]
    )
    : null;

if (!$curso) {
    set_flash('warning', 'El curso solicitado no esta inscrito en tu carga academica.');
    redirect('estudiantes/cursos.php');
}

$pageTitle = $curso['nombre_curso'];
$tabs = [
    'resumen' => ['Resumen', 'fa-chart-simple'],
    'notas' => ['Notas', 'fa-clipboard-list'],
    'asistencia' => ['Asistencia', 'fa-calendar-check'],
    'actividades' => ['Actividades', 'fa-list-check'],
    'materiales' => ['Materiales', 'fa-folder-open'],
];
$activeTab = $_GET['tab'] ?? 'resumen';
if (!isset($tabs[$activeTab])) {
    $activeTab = 'resumen';
}

$grades = db_all(
    $conn,
    'SELECT unidad, actividad, parcial, examen, COALESCE(promedio, nota) AS promedio, fecha, observaciones
     FROM notas
     WHERE curso_id = ? AND estudiante_id = ?
     ORDER BY fecha DESC, unidad',
    'ii',
    [$courseId, $estudianteId]
);

$attendanceRows = db_all(
    $conn,
    'SELECT fecha, estado_asistencia, observaciones
     FROM asistencias
     WHERE curso_id = ? AND estudiante_id = ?
     ORDER BY fecha DESC',
    'ii',
    [$courseId, $estudianteId]
);

$activityRows = db_all(
    $conn,
    'SELECT COALESCE(NULLIF(actividad, ""), unidad) AS actividad,
            COALESCE(promedio, nota) AS promedio,
            fecha,
            observaciones
     FROM notas
     WHERE curso_id = ? AND estudiante_id = ?
     ORDER BY fecha DESC, actividad',
    'ii',
    [$courseId, $estudianteId]
);

$materials = db_all(
    $conn,
    'SELECT *
     FROM materiales_curso
     WHERE curso_id = ?
     ORDER BY fecha_subida DESC',
    'i',
    [$courseId]
);

$average = null;
if ($grades) {
    $sum = 0;
    foreach ($grades as $grade) {
        $sum += (float) $grade['promedio'];
    }
    $average = round($sum / count($grades), 2);
}
$attendancePercent = null;
if ($attendanceRows) {
    $good = 0;
    foreach ($attendanceRows as $row) {
        if (in_array($row['estado_asistencia'], ['Presente', 'Tarde', 'Justificado'], true)) {
            $good++;
        }
    }
    $attendancePercent = round($good * 100 / count($attendanceRows), 1);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="teacher-course-page student-course-page">
    <section class="teacher-course-hero">
        <div class="teacher-course-hero-main">
            <a class="course-back-link" href="<?= h(url('estudiantes/cursos.php')) ?>">
                <i class="fa-solid fa-arrow-left"></i> Mis cursos
            </a>
            <span class="academic-kicker">Vista del estudiante</span>
            <h2><?= h($curso['nombre_curso']) ?></h2>
            <p><?= h(academic_career_display($curso['nivel_escolar'], $curso['carrera'])) ?> / <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?></p>
        </div>
        <div class="teacher-course-hero-stats">
            <div><span>Docente</span><strong><?= h($curso['docente_nombre'] ?: 'Sin asignar') ?></strong></div>
            <div><span>Horario</span><strong><?= h($curso['horario'] ?: 'Pendiente') ?></strong></div>
            <div><span>Promedio</span><strong><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></strong></div>
            <div><span>Asistencia</span><strong><?= $attendancePercent === null ? 'Sin datos' : h($attendancePercent) . '%' ?></strong></div>
        </div>
    </section>

    <nav class="teacher-course-tabs" aria-label="Secciones del curso">
        <?php foreach ($tabs as $key => $tab): ?>
            <a class="<?= $activeTab === $key ? 'active' : '' ?>" href="<?= h(url('estudiantes/curso.php?id=' . $courseId . '&tab=' . $key)) ?>">
                <i class="fa-solid <?= h($tab[1]) ?>"></i><?= h($tab[0]) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($activeTab === 'resumen'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Resumen</span><h2>Mi avance</h2></div></div>
            <div class="report-summary-grid course-summary-grid">
                <div class="report-stat"><span>Notas</span><strong><?= count($grades) ?></strong></div>
                <div class="report-stat"><span>Actividades</span><strong><?= count($activityRows) ?></strong></div>
                <div class="report-stat"><span>Asistencias</span><strong><?= count($attendanceRows) ?></strong></div>
                <div class="report-stat"><span>Materiales</span><strong><?= count($materials) ?></strong></div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'notas'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Notas</span><h2>Mis calificaciones</h2></div></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle course-modern-table" data-datatable>
                    <thead><tr><th>Actividad</th><th>Parcial</th><th>Examen</th><th>Promedio</th><th>Fecha</th><th>Observaciones</th></tr></thead>
                    <tbody><?php foreach ($grades as $grade): ?><tr><td><strong><?= h($grade['actividad'] ?: $grade['unidad']) ?></strong></td><td><?= h($grade['parcial'] ?? '-') ?></td><td><?= h($grade['examen'] ?? '-') ?></td><td><strong><?= h(number_format((float) $grade['promedio'], 2)) ?></strong></td><td><?= h(format_date($grade['fecha'])) ?></td><td><?= h($grade['observaciones'] ?: 'Sin observaciones') ?></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'asistencia'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Asistencia</span><h2>Mi historial</h2></div></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle course-modern-table" data-datatable>
                    <thead><tr><th>Fecha</th><th>Estado</th><th>Observaciones</th></tr></thead>
                    <tbody><?php foreach ($attendanceRows as $row): ?><tr><td><?= h(format_date($row['fecha'])) ?></td><td><?= badge_asistencia($row['estado_asistencia']) ?></td><td><?= h($row['observaciones'] ?: 'Sin observaciones') ?></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'actividades'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Actividades</span><h2>Actividades calificadas</h2></div></div>
            <div class="teacher-activity-grid">
                <?php foreach ($activityRows as $activity): ?>
                    <article class="teacher-activity-card">
                        <span class="teacher-activity-icon" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
                        <div><h3><?= h($activity['actividad'] ?: 'Actividad sin nombre') ?></h3><p><?= h($activity['observaciones'] ?: 'Sin observaciones') ?></p></div>
                        <div class="teacher-activity-meta"><span>Nota</span><strong><?= h(number_format((float) $activity['promedio'], 2)) ?></strong></div>
                        <small>Fecha: <?= h(format_date($activity['fecha'])) ?></small>
                    </article>
                <?php endforeach; ?>
                <?php if (!$activityRows): ?><div class="empty-state">Aun no tienes actividades registradas.</div><?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'materiales'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Materiales</span><h2>Materiales descargables</h2></div></div>
            <div class="teacher-material-list">
                <?php foreach ($materials as $material): ?>
                    <?php $size = (int) ($material['archivo_tamano'] ?? 0); $sizeLabel = $size >= 1048576 ? number_format($size / 1048576, 1) . ' MB' : number_format(max(1, $size) / 1024, 1) . ' KB'; ?>
                    <article class="teacher-material-card">
                        <span class="teacher-material-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-down"></i></span>
                        <div><h3><?= h($material['titulo']) ?></h3><p><?= h($material['archivo_nombre']) ?> &middot; <?= h($sizeLabel) ?></p><small>Subido el <?= h(format_date(substr((string) $material['fecha_subida'], 0, 10))) ?></small></div>
                        <a class="btn btn-outline-primary" href="<?= h(url('estudiantes/descargar_material.php?id=' . (int) $material['id'])) ?>"><i class="fa-solid fa-download me-2"></i>Descargar</a>
                    </article>
                <?php endforeach; ?>
                <?php if (!$materials): ?><div class="empty-state">Aun no hay materiales para descargar.</div><?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
