<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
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

$docenteId = get_logged_docente_id($conn);
if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$courseId = (int) ($_GET['id'] ?? 0);
$curso = $courseId > 0
    ? db_one(
        $conn,
        'SELECT c.*, d.nombre_completo AS docente_nombre
         FROM cursos c
         INNER JOIN docentes d ON d.id = c.docente_id
         WHERE c.id = ? AND c.docente_id = ? AND c.estado = "activo"',
        'ii',
        [$courseId, $docenteId]
    )
    : null;

if (!$curso) {
    set_flash('warning', 'El curso solicitado no existe o no esta asignado a tu usuario.');
    redirect('docentes/cursos.php');
}

$pageTitle = $curso['nombre_curso'];
$activeTab = $_GET['tab'] ?? 'estudiantes';
$tabs = [
    'estudiantes' => ['Estudiantes', 'fa-users'],
    'notas' => ['Notas', 'fa-clipboard-list'],
    'asistencia' => ['Asistencia', 'fa-calendar-check'],
    'actividades' => ['Actividades', 'fa-list-check'],
    'materiales' => ['Materiales', 'fa-folder-open'],
    'boletines' => ['Boletines', 'fa-file-invoice'],
    'reportes' => ['Reportes', 'fa-chart-line'],
];
if (!isset($tabs[$activeTab])) {
    $activeTab = 'estudiantes';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_material') {
    validate_csrf();

    $title = trim((string) ($_POST['titulo'] ?? ''));
    $file = $_FILES['archivo'] ?? null;
    $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip'];
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

    try {
        if ($title === '' || !$file || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Agrega un titulo y selecciona un archivo valido.');
        }

        if (!in_array($extension, $allowedExtensions, true)) {
            throw new RuntimeException('Formato no permitido. Usa PDF, Office, imagen o ZIP.');
        }

        if ((int) $file['size'] > 10 * 1024 * 1024) {
            throw new RuntimeException('El archivo no debe superar 10 MB.');
        }

        $uploadDir = __DIR__ . '/../assets/uploads/materiales';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $safeName = 'material-' . $courseId . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
        $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new RuntimeException('No se pudo guardar el material.');
        }

        db_exec(
            $conn,
            'INSERT INTO materiales_curso (curso_id, docente_id, titulo, archivo_nombre, archivo_ruta, archivo_tipo, archivo_tamano)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            'iissssi',
            [$courseId, $docenteId, $title, (string) $file['name'], 'assets/uploads/materiales/' . $safeName, (string) ($file['type'] ?? ''), (int) $file['size']]
        );
        set_flash('success', 'Material agregado correctamente.');
    } catch (Throwable $exception) {
        set_flash('danger', $exception->getMessage());
    }

    redirect('docentes/curso.php?id=' . $courseId . '&tab=materiales');
}

$attendanceStates = ['Presente', 'Ausente', 'Tarde', 'Justificado'];
$selectedDate = $_GET['fecha'] ?? date('Y-m-d');
$csrf = csrf_token();

$students = db_all(
    $conn,
    'SELECT e.id, e.carne, e.fotografia, e.nombre_completo, e.nombres, e.apellidos, e.correo, e.telefono,
            e.direccion, e.genero, e.fecha_nacimiento, e.carrera, e.nivel_escolar, e.grado, e.seccion,
            AVG(COALESCE(n.promedio, n.nota)) AS promedio,
            COUNT(n.id) AS notas_registradas,
            COALESCE(att.total, 0) AS asistencias_total,
            att.asistencia_porcentaje
     FROM inscripciones i
     INNER JOIN estudiantes e ON e.id = i.estudiante_id
     LEFT JOIN notas n ON n.estudiante_id = e.id AND n.curso_id = i.curso_id
     LEFT JOIN (
        SELECT estudiante_id,
               COUNT(*) AS total,
               ROUND(SUM(estado_asistencia IN ("Presente", "Tarde", "Justificado")) * 100 / COUNT(*), 1) AS asistencia_porcentaje
        FROM asistencias
        WHERE curso_id = ?
        GROUP BY estudiante_id
     ) att ON att.estudiante_id = e.id
     WHERE i.curso_id = ? AND i.estado = "activo"
     GROUP BY e.id, e.carne, e.fotografia, e.nombre_completo, e.nombres, e.apellidos, e.correo, e.telefono,
              e.direccion, e.genero, e.fecha_nacimiento, e.carrera, e.nivel_escolar, e.grado, e.seccion,
              att.total, att.asistencia_porcentaje
     ORDER BY e.nombre_completo',
    'ii',
    [$courseId, $courseId]
);

$studentOptions = [];
foreach ($students as $student) {
    $studentOptions[(int) $student['id']] = $student;
}

$gradeRows = db_all(
    $conn,
    'SELECT n.id, n.estudiante_id, n.unidad, n.actividad, n.parcial, n.examen,
            COALESCE(n.promedio, n.nota) AS promedio, n.fecha, n.observaciones,
            e.carne, e.nombre_completo
     FROM notas n
     INNER JOIN estudiantes e ON e.id = n.estudiante_id
     INNER JOIN inscripciones i ON i.estudiante_id = e.id AND i.curso_id = n.curso_id AND i.estado = "activo"
     WHERE n.curso_id = ?
     ORDER BY n.fecha DESC, e.nombre_completo',
    'i',
    [$courseId]
);

$attendanceRows = db_all(
    $conn,
    'SELECT a.id, a.estudiante_id, a.fecha, a.estado_asistencia, a.observaciones, e.carne, e.nombre_completo
     FROM asistencias a
     INNER JOIN estudiantes e ON e.id = a.estudiante_id
     INNER JOIN inscripciones i ON i.estudiante_id = e.id AND i.curso_id = a.curso_id AND i.estado = "activo"
     WHERE a.curso_id = ?
     ORDER BY a.fecha DESC, e.nombre_completo',
    'i',
    [$courseId]
);

$activityRows = db_all(
    $conn,
    'SELECT COALESCE(NULLIF(n.actividad, ""), n.unidad) AS actividad,
            COUNT(*) AS registros,
            AVG(COALESCE(n.promedio, n.nota)) AS promedio,
            MAX(n.fecha) AS ultima_fecha
     FROM notas n
     WHERE n.curso_id = ?
     GROUP BY COALESCE(NULLIF(n.actividad, ""), n.unidad)
     ORDER BY ultima_fecha DESC, actividad',
    'i',
    [$courseId]
);

$materials = db_all(
    $conn,
    'SELECT *
     FROM materiales_curso
     WHERE curso_id = ? AND docente_id = ?
     ORDER BY fecha_subida DESC',
    'ii',
    [$courseId, $docenteId]
);

$attendanceToday = [];
$attendanceTotals = array_fill_keys($attendanceStates, 0);
foreach ($attendanceRows as $row) {
    if ($row['fecha'] === $selectedDate) {
        $attendanceToday[(int) $row['estudiante_id']] = $row;
        if (isset($attendanceTotals[$row['estado_asistencia']])) {
            $attendanceTotals[$row['estado_asistencia']]++;
        }
    }
}

$bulletins = db_all(
    $conn,
    'SELECT b.*, e.carne, e.nombre_completo
     FROM boletines b
     INNER JOIN estudiantes e ON e.id = b.estudiante_id
     INNER JOIN inscripciones i ON i.estudiante_id = e.id AND i.curso_id = b.curso_id AND i.estado = "activo"
     WHERE b.curso_id = ?
     ORDER BY e.nombre_completo',
    'i',
    [$courseId]
);
$bulletinByStudent = [];
foreach ($bulletins as $bulletin) {
    $bulletinByStudent[(int) $bulletin['estudiante_id']] = $bulletin;
}

$totalStudents = count($students);
$courseAverage = null;
$sumAverage = 0;
$averageCount = 0;
$approved = 0;
$failed = 0;
foreach ($students as $student) {
    $average = $student['promedio'] !== null ? (float) $student['promedio'] : null;
    if ($average !== null) {
        $sumAverage += $average;
        $averageCount++;
        $average >= 60 ? $approved++ : $failed++;
    }
}
$courseAverage = $averageCount > 0 ? round($sumAverage / $averageCount, 2) : null;

$overallAttendanceRow = db_one(
    $conn,
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(estado_asistencia IN ("Presente", "Tarde", "Justificado")), 0) AS favorables
     FROM asistencias
     WHERE curso_id = ?',
    'i',
    [$courseId]
);
$overallAttendance = ((int) ($overallAttendanceRow['total'] ?? 0)) > 0
    ? round(((int) $overallAttendanceRow['favorables']) * 100 / (int) $overallAttendanceRow['total'], 1)
    : null;

function course_status_pill(?float $average): string
{
    $status = academic_status($average);
    $class = $status === 'Aprobado' ? 'success' : ($status === 'Reprobado' ? 'danger' : 'muted');
    return '<span class="status-pill ' . h($class) . '">' . h($status) . '</span>';
}

function course_student_avatar(array $student): string
{
    if (!empty($student['fotografia'])) {
        return '<span class="student-avatar"><img src="' . h(url($student['fotografia'])) . '" alt=""></span>';
    }

    return '<span class="student-avatar">' . h(student_initials($student['nombre_completo'])) . '</span>';
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="teacher-course-page" data-course-page data-course-id="<?= (int) $courseId ?>" data-csrf="<?= h($csrf) ?>" data-ajax-url="<?= h(url('docentes/ajax_curso_crud.php')) ?>">
    <section class="teacher-course-hero">
        <div class="teacher-course-hero-main">
            <a class="course-back-link" href="<?= h(url('docentes/cursos.php')) ?>">
                <i class="fa-solid fa-arrow-left"></i> Cursos
            </a>
            <span class="academic-kicker">Vista interna del curso</span>
            <h2><?= h($curso['nombre_curso']) ?></h2>
            <p><?= h(academic_career_display($curso['nivel_escolar'], $curso['carrera'])) ?> / <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?></p>
        </div>
        <div class="teacher-course-hero-stats">
            <div><span>Docente</span><strong><?= h($curso['docente_nombre']) ?></strong></div>
            <div><span>Horario</span><strong><?= h($curso['horario'] ?: 'Pendiente') ?></strong></div>
            <div><span>Estudiantes</span><strong data-student-counter><?= $totalStudents ?></strong></div>
            <div><span>Promedio</span><strong><?= $courseAverage === null ? 'Pendiente' : h(number_format($courseAverage, 2)) ?></strong></div>
        </div>
    </section>

    <nav class="teacher-course-tabs" aria-label="Secciones del curso">
        <?php foreach ($tabs as $key => $tab): ?>
            <a class="<?= $activeTab === $key ? 'active' : '' ?>" href="<?= h(url('docentes/curso.php?id=' . $courseId . '&tab=' . $key)) ?>">
                <i class="fa-solid <?= h($tab[1]) ?>"></i><?= h($tab[0]) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($activeTab === 'estudiantes'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head">
                <div><span class="academic-kicker">Gestion de estudiantes</span><h2>Estudiantes inscritos</h2></div>
                <div class="course-panel-actions">
                    <input class="form-control" type="search" placeholder="Buscar estudiante" data-table-search="#studentsTable">
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle course-modern-table" id="studentsTable" data-datatable>
                    <thead><tr><th>Foto</th><th>Carne</th><th>Nombre</th><th>Promedio</th><th>Estado</th><th class="text-end">Perfil</th></tr></thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <?php $average = $student['promedio'] !== null ? (float) $student['promedio'] : null; ?>
                            <tr data-student-row="<?= (int) $student['id'] ?>">
                                <td><?= course_student_avatar($student) ?></td>
                                <td><?= h(student_code((int) $student['id'], $student['carne'] ?? null)) ?></td>
                                <td><strong><?= h($student['nombre_completo']) ?></strong><small><?= h($student['correo']) ?></small></td>
                                <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                                <td><?= course_status_pill($average) ?></td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-info" type="button" data-bs-toggle="modal" data-bs-target="#profileModal<?= (int) $student['id'] ?>" title="Ver perfil"><i class="fa-solid fa-eye"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php foreach ($students as $student): ?>
            <div class="modal fade" id="profileModal<?= (int) $student['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content modern-modal">
                        <div class="modal-header"><h5 class="modal-title">Perfil estudiante</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
                        <div class="modal-body">
                            <div class="student-profile-card">
                                <?= course_student_avatar($student) ?>
                                <div><h3><?= h($student['nombre_completo']) ?></h3><p><?= h(student_code((int) $student['id'], $student['carne'] ?? null)) ?></p></div>
                            </div>
                            <div class="profile-grid">
                                <div><span>Correo</span><strong><?= h($student['correo']) ?></strong></div>
                                <div><span>Telefono</span><strong><?= h($student['telefono'] ?: 'Pendiente') ?></strong></div>
                                <div><span>Ruta</span><strong><?= h($student['grado'] . ' ' . $student['seccion']) ?></strong></div>
                                <div><span>Asistencia</span><strong><?= $student['asistencia_porcentaje'] === null ? 'Sin datos' : h($student['asistencia_porcentaje']) . '%' ?></strong></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($activeTab === 'notas'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head">
                <div><span class="academic-kicker">CRUD de notas</span><h2>Calificaciones</h2></div>
                <div class="course-panel-actions">
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#gradeModal"><i class="fa-solid fa-plus me-2"></i>Agregar nota</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle course-modern-table" id="gradesTable" data-datatable>
                    <thead><tr><th>Estudiante</th><th>Actividad</th><th>Parcial</th><th>Examen</th><th>Promedio</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                    <tbody>
                        <?php foreach ($gradeRows as $grade): ?>
                            <?php $average = (float) $grade['promedio']; ?>
                            <tr data-grade-record="<?= (int) $grade['id'] ?>">
                                <td><strong><?= h($grade['nombre_completo']) ?></strong><small><?= h(student_code((int) $grade['estudiante_id'], $grade['carne'] ?? null)) ?></small></td>
                                <td><?= h($grade['actividad'] ?: $grade['unidad']) ?></td>
                                <td><?= h(number_format((float) ($grade['parcial'] ?? $average), 2)) ?></td>
                                <td><?= h(number_format((float) ($grade['examen'] ?? $average), 2)) ?></td>
                                <td><strong><?= h(number_format($average, 2)) ?></strong></td>
                                <td><?= course_status_pill($average) ?></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-outline-primary" type="button" data-edit-grade='<?= h(json_encode($grade, JSON_UNESCAPED_UNICODE)) ?>'><i class="fa-solid fa-pen"></i></button>
                                        <button class="btn btn-outline-danger" type="button" data-delete-record data-action="delete_grade" data-id="<?= (int) $grade['id'] ?>" data-message="Se eliminara esta nota."><i class="fa-solid fa-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="modal fade" id="gradeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content modern-modal needs-validation" data-ajax-form data-reload-on-success novalidate>
                    <div class="modal-header"><h5 class="modal-title" data-grade-modal-title>Agregar nota</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
                    <div class="modal-body course-form-grid">
                        <input type="hidden" name="action" value="save_grade">
                        <input type="hidden" name="curso_id" value="<?= (int) $courseId ?>">
                        <input type="hidden" name="nota_id" value="">
                        <label><span>Estudiante</span><select class="form-select" name="estudiante_id" required><option value="">Seleccione</option><?php foreach ($students as $student): ?><option value="<?= (int) $student['id'] ?>"><?= h($student['nombre_completo']) ?></option><?php endforeach; ?></select></label>
                        <label><span>Actividad</span><input class="form-control" name="actividad" maxlength="120" required></label>
                        <label><span>Parcial</span><input class="form-control" type="number" name="parcial" min="0" max="100" step="0.01" required data-grade-part></label>
                        <label><span>Examen</span><input class="form-control" type="number" name="examen" min="0" max="100" step="0.01" required data-grade-part></label>
                        <label><span>Promedio</span><input class="form-control" name="promedio_preview" readonly data-grade-preview></label>
                        <label><span>Fecha</span><input class="form-control" type="date" name="fecha" value="<?= h(date('Y-m-d')) ?>" required></label>
                        <label class="course-form-span"><span>Observaciones</span><textarea class="form-control" name="observaciones" rows="2" maxlength="255"></textarea></label>
                    </div>
                    <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal" type="button">Cancelar</button><button class="btn btn-primary" type="submit">Guardar nota</button></div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'asistencia'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head">
                <div><span class="academic-kicker">Registro de asistencia</span><h2>Asistencia diaria</h2></div>
                <form class="course-panel-actions" method="get">
                    <input type="hidden" name="id" value="<?= (int) $courseId ?>"><input type="hidden" name="tab" value="asistencia">
                    <input class="form-control" type="date" name="fecha" value="<?= h($selectedDate) ?>">
                    <button class="btn btn-outline-primary" type="submit">Cargar</button>
                </form>
            </div>
            <div class="attendance-summary">
                <?php foreach ($attendanceTotals as $state => $total): ?><div><span><?= h($state) ?></span><strong><?= (int) $total ?></strong></div><?php endforeach; ?>
            </div>
            <form data-attendance-form class="mt-3">
                <input type="hidden" name="action" value="save_attendance_batch">
                <input type="hidden" name="curso_id" value="<?= (int) $courseId ?>">
                <input type="hidden" name="fecha" value="<?= h($selectedDate) ?>">
                <div class="table-responsive">
                    <table class="table table-hover align-middle course-modern-table">
                        <thead><tr><th>Estudiante</th><th>Estado</th><th>Fecha</th><th class="text-end">Acciones</th></tr></thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <?php $row = $attendanceToday[(int) $student['id']] ?? null; ?>
                                <tr data-attendance-student="<?= (int) $student['id'] ?>">
                                    <td><strong><?= h($student['nombre_completo']) ?></strong><small><?= h(student_code((int) $student['id'], $student['carne'] ?? null)) ?></small></td>
                                    <td><select class="form-select" name="estado[<?= (int) $student['id'] ?>]"><?php foreach ($attendanceStates as $state): ?><option value="<?= h($state) ?>" <?= (($row['estado_asistencia'] ?? 'Presente') === $state) ? 'selected' : '' ?>><?= h($state) ?></option><?php endforeach; ?></select></td>
                                    <td><?= h(format_date($selectedDate)) ?></td>
                                    <td class="text-end"><button class="btn btn-sm btn-outline-danger" type="button" data-delete-record data-action="delete_attendance" data-id="<?= (int) ($row['id'] ?? 0) ?>" data-message="Se eliminara este registro de asistencia." <?= $row ? '' : 'disabled' ?>><i class="fa-solid fa-trash"></i></button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-primary mt-3" type="submit"><i class="fa-solid fa-floppy-disk me-2"></i>Guardar asistencia</button>
            </form>
        </section>

        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Historial</span><h2>Registros guardados</h2></div></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle course-modern-table" data-datatable>
                    <thead><tr><th>Estudiante</th><th>Estado</th><th>Fecha</th><th>Observaciones</th></tr></thead>
                    <tbody><?php foreach ($attendanceRows as $row): ?><tr><td><strong><?= h($row['nombre_completo']) ?></strong></td><td><?= badge_asistencia($row['estado_asistencia']) ?></td><td><?= h(format_date($row['fecha'])) ?></td><td><?= h($row['observaciones'] ?: 'Sin observaciones') ?></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'actividades'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head">
                <div><span class="academic-kicker">Actividades</span><h2>Actividades del curso</h2></div>
                <a class="btn btn-primary" href="<?= h(url('docentes/curso.php?id=' . $courseId . '&tab=notas')) ?>">
                    <i class="fa-solid fa-plus me-2"></i>Registrar actividad
                </a>
            </div>
            <div class="teacher-activity-grid">
                <?php foreach ($activityRows as $activity): ?>
                    <article class="teacher-activity-card">
                        <span class="teacher-activity-icon" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
                        <div>
                            <h3><?= h($activity['actividad'] ?: 'Actividad sin nombre') ?></h3>
                            <p><?= (int) $activity['registros'] ?> <?= (int) $activity['registros'] === 1 ? 'registro' : 'registros' ?> de calificacion</p>
                        </div>
                        <div class="teacher-activity-meta">
                            <span>Promedio</span>
                            <strong><?= $activity['promedio'] === null ? 'Pendiente' : h(number_format((float) $activity['promedio'], 2)) ?></strong>
                        </div>
                        <small>Ultima fecha: <?= h($activity['ultima_fecha'] ? format_date($activity['ultima_fecha']) : 'Sin fecha') ?></small>
                    </article>
                <?php endforeach; ?>
                <?php if (!$activityRows): ?>
                    <div class="empty-state">Aun no hay actividades registradas en notas.</div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'materiales'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head">
                <div><span class="academic-kicker">Materiales</span><h2>Materiales descargables</h2></div>
            </div>
            <form class="teacher-material-form" method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_material">
                <label><span>Titulo</span><input class="form-control" name="titulo" maxlength="140" required></label>
                <label><span>Archivo</span><input class="form-control" type="file" name="archivo" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.zip" required></label>
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-upload me-2"></i>Subir material</button>
            </form>

            <div class="teacher-material-list">
                <?php foreach ($materials as $material): ?>
                    <?php
                    $size = (int) ($material['archivo_tamano'] ?? 0);
                    $sizeLabel = $size >= 1048576 ? number_format($size / 1048576, 1) . ' MB' : number_format(max(1, $size) / 1024, 1) . ' KB';
                    ?>
                    <article class="teacher-material-card">
                        <span class="teacher-material-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-down"></i></span>
                        <div>
                            <h3><?= h($material['titulo']) ?></h3>
                            <p><?= h($material['archivo_nombre']) ?> &middot; <?= h($sizeLabel) ?></p>
                            <small>Subido el <?= h(format_date(substr((string) $material['fecha_subida'], 0, 10))) ?></small>
                        </div>
                        <a class="btn btn-outline-primary" href="<?= h(url('docentes/descargar_material.php?id=' . (int) $material['id'])) ?>">
                            <i class="fa-solid fa-download me-2"></i>Descargar
                        </a>
                    </article>
                <?php endforeach; ?>
                <?php if (!$materials): ?>
                    <div class="empty-state">Aun no hay materiales para descargar.</div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'boletines'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head">
                <div><span class="academic-kicker">Boletines</span><h2>Resumen academico</h2></div>
                <button class="btn btn-primary" type="button" data-generate-bulletins><i class="fa-solid fa-wand-magic-sparkles me-2"></i>Generar boletines</button>
            </div>
            <div class="report-summary-grid course-summary-grid">
                <div class="report-stat success"><span>Aprobados</span><strong><?= $approved ?></strong></div>
                <div class="report-stat danger"><span>Reprobados</span><strong><?= $failed ?></strong></div>
                <div class="report-stat"><span>Asistencia</span><strong><?= $overallAttendance === null ? 'Sin datos' : h($overallAttendance) . '%' ?></strong></div>
                <div class="report-stat muted"><span>Boletines</span><strong><?= count($bulletins) ?></strong></div>
            </div>
            <div class="table-responsive mt-3">
                <table class="table table-hover align-middle course-modern-table" data-datatable>
                    <thead><tr><th>Estudiante</th><th>Promedio final</th><th>Asistencia</th><th>Aprobados</th><th>Reprobados</th><th>Observaciones</th><th class="text-end">Acciones</th></tr></thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <?php
                            $bulletin = $bulletinByStudent[(int) $student['id']] ?? null;
                            $average = $bulletin && $bulletin['promedio_general'] !== null ? (float) $bulletin['promedio_general'] : ($student['promedio'] !== null ? (float) $student['promedio'] : null);
                            $attendance = $bulletin && $bulletin['asistencia_porcentaje'] !== null ? $bulletin['asistencia_porcentaje'] : $student['asistencia_porcentaje'];
                            ?>
                            <tr>
                                <td><strong><?= h($student['nombre_completo']) ?></strong><small><?= h(student_code((int) $student['id'], $student['carne'] ?? null)) ?></small></td>
                                <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                                <td><?= $attendance === null ? 'Sin datos' : h($attendance) . '%' ?></td>
                                <td><?= (int) ($bulletin['cursos_aprobados'] ?? ($average !== null && $average >= 60 ? 1 : 0)) ?></td>
                                <td><?= (int) ($bulletin['cursos_reprobados'] ?? ($average !== null && $average < 60 ? 1 : 0)) ?></td>
                                <td><?= h($bulletin['observaciones'] ?? 'Pendiente de generar') ?></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#bulletinModal<?= (int) $student['id'] ?>"><i class="fa-solid fa-pen"></i></button>
                                        <a class="btn btn-outline-secondary" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $courseId . '&tipo=pdf&estudiante_id=' . (int) $student['id'])) ?>"><i class="fa-solid fa-file-pdf"></i></a>
                                        <button class="btn btn-outline-info" type="button" onclick="window.print()"><i class="fa-solid fa-print"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php foreach ($students as $student): ?>
            <?php $bulletin = $bulletinByStudent[(int) $student['id']] ?? null; ?>
            <div class="modal fade" id="bulletinModal<?= (int) $student['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content modern-modal needs-validation" data-ajax-form data-reload-on-success novalidate>
                        <div class="modal-header"><h5 class="modal-title">Observaciones del boletin</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
                        <div class="modal-body">
                            <input type="hidden" name="action" value="save_bulletin">
                            <input type="hidden" name="curso_id" value="<?= (int) $courseId ?>">
                            <input type="hidden" name="estudiante_id" value="<?= (int) $student['id'] ?>">
                            <p class="text-muted mb-2"><?= h($student['nombre_completo']) ?></p>
                            <textarea class="form-control" name="observaciones" rows="5" maxlength="500" required><?= h($bulletin['observaciones'] ?? '') ?></textarea>
                        </div>
                        <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal" type="button">Cancelar</button><button class="btn btn-primary" type="submit">Guardar boletin</button></div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($activeTab === 'reportes'): ?>
        <section class="course-workspace-panel">
            <div class="course-panel-head"><div><span class="academic-kicker">Reportes</span><h2>Exportaciones y filtros</h2></div></div>
            <form class="report-filter-bar" method="get" action="<?= h(url('docentes/reporte_curso.php')) ?>" target="_blank">
                <input type="hidden" name="curso_id" value="<?= (int) $courseId ?>">
                <label><span>Desde</span><input class="form-control" type="date" name="desde"></label>
                <label><span>Hasta</span><input class="form-control" type="date" name="hasta"></label>
                <label><span>Estudiante</span><select class="form-select" name="estudiante_id"><option value="">Todos</option><?php foreach ($students as $student): ?><option value="<?= (int) $student['id'] ?>"><?= h($student['nombre_completo']) ?></option><?php endforeach; ?></select></label>
                <button class="btn btn-outline-danger" name="tipo" value="pdf"><i class="fa-solid fa-file-pdf me-2"></i>PDF</button>
                <button class="btn btn-outline-success" name="tipo" value="excel"><i class="fa-solid fa-file-excel me-2"></i>Excel</button>
            </form>
            <div class="report-action-grid mt-3">
                <a class="report-action" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $courseId . '&tipo=historial')) ?>"><i class="fa-solid fa-clock-rotate-left"></i><span>Historial academico</span></a>
                <a class="report-action" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $courseId . '&tipo=rendimiento')) ?>"><i class="fa-solid fa-chart-line"></i><span>Rendimiento</span></a>
                <a class="report-action" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $courseId . '&tipo=pdf')) ?>"><i class="fa-solid fa-print"></i><span>Imprimir reporte</span></a>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const page = document.querySelector('[data-course-page]');
    if (!page) return;
    const ajaxUrl = page.dataset.ajaxUrl;
    const csrf = page.dataset.csrf;
    const courseId = page.dataset.courseId;
    const toast = (icon, title) => Swal.fire({toast:true, position:'top-end', icon, title, showConfirmButton:false, timer:2200});
    const post = async (formData) => {
        formData.append('csrf_token', csrf);
        if (!formData.has('curso_id')) formData.append('curso_id', courseId);
        const response = await fetch(ajaxUrl, {method:'POST', body:formData, headers:{'X-Requested-With':'XMLHttpRequest'}});
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.message || 'No se pudo completar la accion.');
        return data;
    };

    document.querySelectorAll('[data-ajax-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!form.checkValidity()) {
                form.classList.add('was-validated');
                return;
            }
            try {
                await post(new FormData(form));
                toast('success', 'Cambios guardados');
                bootstrap.Modal.getInstance(form.closest('.modal'))?.hide();
                if (form.hasAttribute('data-reload-on-success')) window.setTimeout(() => location.reload(), 650);
            } catch (error) {
                toast('error', error.message);
            }
        });
    });

    document.querySelectorAll('[data-delete-record]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = button.dataset.id || '0';
            if (id === '0') return;
            const result = await Swal.fire({
                title: 'Confirmar eliminacion',
                text: button.dataset.message || 'Esta accion no se puede deshacer.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Si, eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc2626'
            });
            if (!result.isConfirmed) return;
            const payload = new FormData();
            payload.append('action', button.dataset.action);
            payload.append('id', id);
            try {
                await post(payload);
                toast('success', 'Registro eliminado');
                button.closest('tr')?.remove();
            } catch (error) {
                toast('error', error.message);
            }
        });
    });

    document.querySelectorAll('[data-edit-grade]').forEach((button) => {
        button.addEventListener('click', () => {
            const grade = JSON.parse(button.dataset.editGrade);
            const modal = document.getElementById('gradeModal');
            const form = modal.querySelector('form');
            form.querySelector('[name="nota_id"]').value = grade.id || '';
            form.querySelector('[name="estudiante_id"]').value = grade.estudiante_id || '';
            form.querySelector('[name="actividad"]').value = grade.actividad || grade.unidad || '';
            form.querySelector('[name="parcial"]').value = grade.parcial || grade.promedio || '';
            form.querySelector('[name="examen"]').value = grade.examen || grade.promedio || '';
            form.querySelector('[name="fecha"]').value = grade.fecha || '';
            form.querySelector('[name="observaciones"]').value = grade.observaciones || '';
            form.querySelector('[data-grade-modal-title]').textContent = 'Editar nota';
            form.querySelector('[data-grade-preview]').value = Number(grade.promedio || 0).toFixed(2);
            bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    });

    const syncGradePreview = () => {
        const modal = document.getElementById('gradeModal');
        if (!modal) return;
        const values = Array.from(modal.querySelectorAll('[data-grade-part]')).map((input) => Number(input.value)).filter((value) => !Number.isNaN(value));
        const preview = modal.querySelector('[data-grade-preview]');
        preview.value = values.length ? (values.reduce((a, b) => a + b, 0) / values.length).toFixed(2) : '';
    };
    document.querySelectorAll('[data-grade-part]').forEach((input) => input.addEventListener('input', syncGradePreview));
    document.getElementById('gradeModal')?.addEventListener('hidden.bs.modal', (event) => {
        const form = event.target.querySelector('form');
        form.reset();
        form.querySelector('[name="nota_id"]').value = '';
        form.querySelector('[data-grade-modal-title]').textContent = 'Agregar nota';
        form.classList.remove('was-validated');
    });

    document.querySelector('[data-attendance-form]')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await post(new FormData(event.currentTarget));
            toast('success', 'Asistencia guardada');
        } catch (error) {
            toast('error', error.message);
        }
    });

    document.querySelector('[data-generate-bulletins]')?.addEventListener('click', async () => {
        const payload = new FormData();
        payload.append('action', 'generate_bulletins');
        try {
            await post(payload);
            toast('success', 'Boletines generados');
            window.setTimeout(() => location.reload(), 650);
        } catch (error) {
            toast('error', error.message);
        }
    });
});
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';
?>
