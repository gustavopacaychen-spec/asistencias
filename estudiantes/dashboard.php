<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);

$pageTitle = 'Dashboard estudiante';
$estudianteId = get_logged_estudiante_id($conn);

if (!$estudianteId) {
    set_flash('danger', 'No se encontro el perfil estudiante asociado.');
    redirect('auth/login.php');
}

$cursosActivos = (int) (db_one(
    $conn,
    'SELECT COUNT(*) AS total
     FROM inscripciones i
     INNER JOIN cursos c ON c.id = i.curso_id
     WHERE i.estudiante_id = ? AND i.estado = "activo" AND c.estado = "activo"',
    'i',
    [$estudianteId]
)['total'] ?? 0);

$attendance = db_one(
    $conn,
    'SELECT COUNT(*) AS total,
            SUM(estado_asistencia IN ("Presente", "Tarde", "Justificado")) AS favorables
     FROM asistencias
     WHERE estudiante_id = ?',
    'i',
    [$estudianteId]
);

$totalAttendance = (int) ($attendance['total'] ?? 0);
$favorable = (int) ($attendance['favorables'] ?? 0);
$percentage = $totalAttendance > 0 ? round($favorable * 100 / $totalAttendance, 1) : 0;

require_once __DIR__ . '/../includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="metric-card">
            <div>
                <small>Cursos activos</small>
                <strong><?= $cursosActivos ?></strong>
            </div>
            <span class="metric-icon"><i class="fa-solid fa-book-open"></i></span>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="metric-card">
            <div>
                <small>Porcentaje asistencia</small>
                <strong><?= h((string) $percentage) ?>%</strong>
            </div>
            <span class="metric-icon"><i class="fa-solid fa-chart-simple"></i></span>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="metric-card">
            <div>
                <small>Registros totales</small>
                <strong><?= $totalAttendance ?></strong>
            </div>
            <span class="metric-icon"><i class="fa-solid fa-clipboard-list"></i></span>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
