<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

if (!function_exists('admin_course_status_class')) {
    function admin_course_status_class(string $status): string
    {
        return $status === 'Aprobado' ? 'success' : ($status === 'Reprobado' ? 'danger' : 'muted');
    }
}

if (!function_exists('admin_course_student_snapshot')) {
    function admin_course_student_snapshot(mysqli $conn, int $courseId, int $studentId, string $cycle): array
    {
        $averageRow = db_one(
            $conn,
            'SELECT AVG(nota) AS promedio FROM notas WHERE curso_id = ? AND estudiante_id = ?',
            'ii',
            [$courseId, $studentId]
        );
        $average = $averageRow && $averageRow['promedio'] !== null ? (float) $averageRow['promedio'] : null;

        $attendanceRow = db_one(
            $conn,
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(estado_asistencia IN ('Presente', 'Tarde', 'Justificado')), 0) AS favorables
             FROM asistencias
             WHERE curso_id = ? AND estudiante_id = ?",
            'ii',
            [$courseId, $studentId]
        );
        $attendanceTotal = (int) ($attendanceRow['total'] ?? 0);
        $attendanceGood = (int) ($attendanceRow['favorables'] ?? 0);
        $attendancePercent = $attendanceTotal > 0 ? round($attendanceGood * 100 / $attendanceTotal, 2) : null;

        $courseCounts = db_one(
            $conn,
            "SELECT
                COALESCE(SUM(CASE WHEN resumen.promedio >= 60 THEN 1 ELSE 0 END), 0) AS aprobados,
                COALESCE(SUM(CASE WHEN resumen.promedio < 60 THEN 1 ELSE 0 END), 0) AS reprobados
             FROM (
                SELECT c.id, AVG(n.nota) AS promedio
                FROM inscripciones i
                INNER JOIN cursos c ON c.id = i.curso_id
                LEFT JOIN notas n ON n.curso_id = c.id AND n.estudiante_id = i.estudiante_id
                WHERE i.estudiante_id = ?
                  AND i.estado = 'activo'
                  AND c.ciclo_escolar = ?
                GROUP BY c.id
                HAVING promedio IS NOT NULL
             ) resumen",
            'is',
            [$studentId, $cycle]
        );

        return [
            'promedio' => $average,
            'asistencia' => $attendancePercent,
            'aprobados' => (int) ($courseCounts['aprobados'] ?? 0),
            'reprobados' => (int) ($courseCounts['reprobados'] ?? 0),
        ];
    }
}

$courseId = (int) ($_GET['id'] ?? $_POST['curso_id'] ?? 0);
$curso = $courseId > 0
    ? db_one(
        $conn,
        'SELECT c.*, d.nombre_completo AS docente
         FROM cursos c
         LEFT JOIN docentes d ON d.id = c.docente_id
         WHERE c.id = ?',
        'i',
        [$courseId]
    )
    : null;

if (!$curso) {
    set_flash('warning', 'El curso solicitado no existe.');
    redirect('admin/cursos.php');
}

$units = academic_grade_units();
$tabs = [
    'estudiantes' => ['label' => 'Estudiantes', 'icon' => 'fa-users'],
    'notas' => ['label' => 'Notas', 'icon' => 'fa-clipboard-list'],
    'boletin' => ['label' => 'Boletin', 'icon' => 'fa-chart-simple'],
    'reportes' => ['label' => 'Reportes', 'icon' => 'fa-file-lines'],
];
$activeTab = $_GET['tab'] ?? 'estudiantes';
if (!isset($tabs[$activeTab])) {
    $activeTab = 'estudiantes';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_grades') {
            $postedGrades = $_POST['notas'] ?? [];
            $date = $_POST['fecha'] ?: date('Y-m-d');
            $enrolledRows = db_all(
                $conn,
                'SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estado = "activo"',
                'i',
                [$courseId]
            );
            $enrolled = array_flip(array_map('intval', array_column($enrolledRows, 'estudiante_id')));

            $conn->begin_transaction();
            foreach ($postedGrades as $studentIdRaw => $studentGrades) {
                $studentId = (int) $studentIdRaw;
                if (!isset($enrolled[$studentId]) || !is_array($studentGrades)) {
                    throw new RuntimeException('Uno de los estudiantes no pertenece al curso.');
                }

                foreach ($studentGrades as $unit => $gradeValue) {
                    $unit = trim((string) $unit);
                    $gradeValue = trim((string) $gradeValue);

                    if (!in_array($unit, $units, true)) {
                        throw new RuntimeException('Unidad invalida.');
                    }

                    if ($gradeValue === '') {
                        delete_course_grade($conn, $studentId, $courseId, $unit);
                        continue;
                    }

                    if (!is_numeric($gradeValue)) {
                        throw new RuntimeException('Las notas deben ser numericas.');
                    }

                    $grade = (float) $gradeValue;
                    if ($grade < 0 || $grade > 100) {
                        throw new RuntimeException('Las notas deben estar entre 0 y 100.');
                    }

                    save_course_grade(
                        $conn,
                        $studentId,
                        $courseId,
                        $unit,
                        $grade,
                        $date,
                        $curso['docente_id'] !== null ? (int) $curso['docente_id'] : null
                    );
                }
            }
            $conn->commit();

            set_flash('success', 'Notas guardadas correctamente.');
            redirect('admin/curso.php?id=' . $courseId . '&tab=notas');
        }

        if ($action === 'save_bulletin') {
            $studentId = (int) ($_POST['estudiante_id'] ?? 0);
            $observations = trim($_POST['observaciones'] ?? '');
            $enrolled = db_one(
                $conn,
                'SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estudiante_id = ? AND estado = "activo"',
                'ii',
                [$courseId, $studentId]
            );

            if (!$enrolled) {
                throw new RuntimeException('El estudiante no esta inscrito en este curso.');
            }

            $snapshot = admin_course_student_snapshot($conn, $courseId, $studentId, $curso['ciclo_escolar']);
            db_exec(
                $conn,
                'INSERT INTO boletines (estudiante_id, curso_id, promedio_general, asistencia_porcentaje, cursos_aprobados, cursos_reprobados, observaciones, generado_por)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    promedio_general = VALUES(promedio_general),
                    asistencia_porcentaje = VALUES(asistencia_porcentaje),
                    cursos_aprobados = VALUES(cursos_aprobados),
                    cursos_reprobados = VALUES(cursos_reprobados),
                    observaciones = VALUES(observaciones),
                    generado_por = VALUES(generado_por),
                    fecha_generacion = CURRENT_TIMESTAMP',
                'iiddiisi',
                [
                    $studentId,
                    $courseId,
                    $snapshot['promedio'],
                    $snapshot['asistencia'],
                    $snapshot['aprobados'],
                    $snapshot['reprobados'],
                    $observations,
                    (int) ($_SESSION['usuario']['id'] ?? 0),
                ]
            );

            set_flash('success', 'Boletin actualizado correctamente.');
            redirect('admin/curso.php?id=' . $courseId . '&tab=boletin');
        }
    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
        }
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
        redirect('admin/curso.php?id=' . $courseId . '&tab=' . urlencode($activeTab));
    }
}

$students = db_all(
    $conn,
    'SELECT e.id, e.carne, e.fotografia, e.nombre_completo, e.correo, e.telefono,
            e.nivel_escolar, e.carrera, e.grado, e.seccion, e.ciclo_escolar, i.fecha_inscripcion
     FROM inscripciones i
     INNER JOIN estudiantes e ON e.id = i.estudiante_id
     WHERE i.curso_id = ? AND i.estado = "activo"
     ORDER BY e.grado, e.seccion, e.nombre_completo',
    'i',
    [$courseId]
);

$averageRows = db_all(
    $conn,
    'SELECT estudiante_id, AVG(nota) AS promedio, COUNT(*) AS notas_registradas
     FROM notas
     WHERE curso_id = ?
     GROUP BY estudiante_id',
    'i',
    [$courseId]
);
$averages = [];
$gradeTotals = [];
foreach ($averageRows as $row) {
    $studentId = (int) $row['estudiante_id'];
    $averages[$studentId] = $row['promedio'] !== null ? (float) $row['promedio'] : null;
    $gradeTotals[$studentId] = (int) $row['notas_registradas'];
}

$gradeRows = db_all(
    $conn,
    'SELECT n.id, n.unidad, n.nota, n.fecha, e.id AS estudiante_id, e.carne, e.nombre_completo
     FROM notas n
     INNER JOIN estudiantes e ON e.id = n.estudiante_id
     WHERE n.curso_id = ?
     ORDER BY n.fecha DESC, e.nombre_completo, FIELD(n.unidad, "Unidad 1", "Unidad 2", "Unidad 3", "Unidad 4")',
    'i',
    [$courseId]
);

$studentGradeMatrix = [];
foreach ($gradeRows as $row) {
    $studentGradeMatrix[(int) $row['estudiante_id']][$row['unidad']] = (float) $row['nota'];
}

$attendanceRows = db_all(
    $conn,
    "SELECT estudiante_id,
            COUNT(*) AS total,
            COALESCE(SUM(estado_asistencia IN ('Presente', 'Tarde', 'Justificado')), 0) AS favorables
     FROM asistencias
     WHERE curso_id = ?
     GROUP BY estudiante_id",
    'i',
    [$courseId]
);
$attendanceByStudent = [];
$attendanceTotal = 0;
$attendanceGood = 0;
foreach ($attendanceRows as $row) {
    $studentId = (int) $row['estudiante_id'];
    $total = (int) $row['total'];
    $good = (int) $row['favorables'];
    $attendanceByStudent[$studentId] = [
        'total' => $total,
        'favorables' => $good,
        'porcentaje' => $total > 0 ? round($good * 100 / $total, 1) : null,
    ];
    $attendanceTotal += $total;
    $attendanceGood += $good;
}

$courseCountsRows = db_all(
    $conn,
    "SELECT resumen.estudiante_id,
            COALESCE(SUM(CASE WHEN resumen.promedio >= 60 THEN 1 ELSE 0 END), 0) AS aprobados,
            COALESCE(SUM(CASE WHEN resumen.promedio < 60 THEN 1 ELSE 0 END), 0) AS reprobados
     FROM (
        SELECT i.estudiante_id, c.id AS curso_id, AVG(n.nota) AS promedio
        FROM inscripciones i
        INNER JOIN cursos c ON c.id = i.curso_id
        LEFT JOIN notas n ON n.curso_id = c.id AND n.estudiante_id = i.estudiante_id
        WHERE i.estado = 'activo'
          AND c.ciclo_escolar = ?
          AND i.estudiante_id IN (
              SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estado = 'activo'
          )
        GROUP BY i.estudiante_id, c.id
        HAVING promedio IS NOT NULL
     ) resumen
     GROUP BY resumen.estudiante_id",
    'si',
    [$curso['ciclo_escolar'], $courseId]
);
$courseCountsByStudent = [];
foreach ($courseCountsRows as $row) {
    $courseCountsByStudent[(int) $row['estudiante_id']] = [
        'aprobados' => (int) $row['aprobados'],
        'reprobados' => (int) $row['reprobados'],
    ];
}

$bulletinStoredRows = db_all($conn, 'SELECT * FROM boletines WHERE curso_id = ?', 'i', [$courseId]);
$bulletins = [];
foreach ($bulletinStoredRows as $row) {
    $bulletins[(int) $row['estudiante_id']] = $row;
}

$courseAverageRow = db_one($conn, 'SELECT AVG(nota) AS promedio, COUNT(*) AS total FROM notas WHERE curso_id = ?', 'i', [$courseId]);
$courseAverage = $courseAverageRow && $courseAverageRow['promedio'] !== null ? (float) $courseAverageRow['promedio'] : null;
$overallAttendance = $attendanceTotal > 0 ? round($attendanceGood * 100 / $attendanceTotal, 1) : null;
$summary = [
    'aprobados' => 0,
    'reprobados' => 0,
    'pendientes' => 0,
];
foreach ($students as $student) {
    $status = academic_status($averages[(int) $student['id']] ?? null);
    if ($status === 'Aprobado') {
        $summary['aprobados']++;
    } elseif ($status === 'Reprobado') {
        $summary['reprobados']++;
    } else {
        $summary['pendientes']++;
    }
}

$pageTitle = 'Curso: ' . $curso['nombre_curso'];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="academic-page course-detail-page">
    <section class="course-detail-header course-hero">
        <div class="course-admin-header-row course-hero-top">
            <a class="course-back-link" href="<?= h(url('admin/cursos.php')) ?>">
                <i class="fa-solid fa-arrow-left"></i>
                Cursos
            </a>
            <span class="student-sync-note">
                <i class="fa-solid fa-circle-check"></i>
                Inscripcion automatica activa
            </span>
        </div>

        <div class="course-hero-body">
            <span class="course-hero-icon"><i class="fa-solid fa-book-open-reader"></i></span>
            <div class="course-hero-copy">
                <span class="academic-kicker">Panel administrador</span>
                <h2><?= h($curso['nombre_curso']) ?></h2>
                <p>
                    <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?> /
                    <?= h(academic_career_display($curso['nivel_escolar'], $curso['carrera'])) ?> /
                    Docente: <?= h($curso['docente'] ?? 'Sin asignar') ?>
                </p>
            </div>
        </div>

        <div class="course-meta-row">
            <span><?= h($curso['nivel_escolar']) ?></span>
            <span>Ciclo <?= h($curso['ciclo_escolar']) ?></span>
            <span><?= h($curso['horario'] ?: 'Horario pendiente') ?></span>
            <span><?= h(ucfirst($curso['estado'])) ?></span>
        </div>
    </section>

    <section class="report-summary-grid course-summary-grid">
        <div class="report-stat">
            <span>Inscritos</span>
            <strong><?= count($students) ?></strong>
        </div>
        <div class="report-stat success">
            <span>Aprobados</span>
            <strong><?= $summary['aprobados'] ?></strong>
        </div>
        <div class="report-stat danger">
            <span>Reprobados</span>
            <strong><?= $summary['reprobados'] ?></strong>
        </div>
        <div class="report-stat">
            <span>Promedio curso</span>
            <strong><?= $courseAverage === null ? 'Pendiente' : h(number_format($courseAverage, 1)) ?></strong>
        </div>
    </section>

    <nav class="academic-tabs course-tabs" aria-label="Secciones del curso">
        <?php foreach ($tabs as $key => $tab): ?>
            <a class="<?= $activeTab === $key ? 'active' : '' ?>" href="<?= h(url('admin/curso.php?id=' . $courseId . '&tab=' . $key)) ?>">
                <i class="fa-solid <?= h($tab['icon']) ?>"></i>
                <?= h($tab['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($activeTab === 'estudiantes'): ?>
        <section class="academic-toolbar course-panel course-panel-toolbar">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Estudiantes</span>
                    <h2>Listado del curso</h2>
                </div>
                <span class="academic-counter"><?= count($students) ?> <?= count($students) === 1 ? 'estudiante' : 'estudiantes' ?></span>
            </div>

            <div class="academic-filter-grid student-course-filter-grid course-inline-toolbar">
                <label class="academic-filter-field">
                    <span>Estado academico</span>
                    <select class="form-select" data-datatable-filter="#courseStudentsTable" data-datatable-column="5">
                        <option value="">Todos</option>
                        <option value="Aprobado">Aprobado</option>
                        <option value="Reprobado">Reprobado</option>
                        <option value="Pendiente">Pendiente</option>
                    </select>
                </label>
                <div class="academic-filter-actions">
                    <button class="btn btn-outline-secondary w-100" type="button" data-datatable-clear="#courseStudentsTable">
                        <i class="fa-solid fa-rotate-left"></i>Limpiar
                    </button>
                </div>
            </div>
        </section>

        <section class="academic-listing course-panel course-table-panel">
            <div class="table-responsive academic-table-wrap course-table-wrap">
                <table class="table table-hover align-middle course-data-table" id="courseStudentsTable" data-datatable>
                    <thead>
                        <tr>
                            <th>Foto</th>
                            <th>Carne</th>
                            <th>Nombre completo</th>
                            <th>Promedio</th>
                            <th>Asistencia</th>
                            <th>Estado academico</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <?php
                            $studentId = (int) $student['id'];
                            $average = $averages[$studentId] ?? null;
                            $status = academic_status($average);
                            $statusClass = admin_course_status_class($status);
                            $attendance = $attendanceByStudent[$studentId]['porcentaje'] ?? null;
                            ?>
                            <tr>
                                <td>
                                    <span class="student-avatar">
                                        <?php if (!empty($student['fotografia'])): ?>
                                            <img src="<?= h(url($student['fotografia'])) ?>" alt="">
                                        <?php else: ?>
                                            <?= h(student_initials($student['nombre_completo'])) ?>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td><?= h(student_code($studentId, $student['carne'] ?? null)) ?></td>
                                <td>
                                    <strong><?= h($student['nombre_completo']) ?></strong>
                                    <small class="d-block text-muted"><?= h($student['correo']) ?></small>
                                </td>
                                <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                                <td><?= $attendance === null ? 'Sin registros' : h((string) $attendance) . '%' ?></td>
                                <td><span class="status-pill <?= h($statusClass) ?>"><?= h($status) ?></span></td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-primary" href="<?= h(url('admin/curso.php?id=' . $courseId . '&tab=notas')) ?>">
                                        <i class="fa-solid fa-clipboard-list"></i>Notas
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'notas'): ?>
        <section class="academic-card course-panel">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Notas</span>
                    <h2>Matriz de calificaciones</h2>
                </div>
                <span class="academic-counter">Guardado automatico activo</span>
            </div>

            <?php if ($students): ?>
                <form method="post" data-grade-matrix data-grade-save-url="<?= h(url('admin/ajax_guardar_nota.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_grades">
                    <input type="hidden" name="curso_id" value="<?= (int) $courseId ?>">

                    <div class="row g-2 mb-3 course-table-actions">
                        <div class="col-12 col-lg-7">
                            <input class="form-control" type="search" placeholder="Buscar estudiante en la matriz" data-table-search="#gradeMatrixTable">
                        </div>
                        <div class="col-12 col-lg-3">
                            <input class="form-control" type="date" name="fecha" value="<?= h(date('Y-m-d')) ?>">
                        </div>
                        <div class="col-12 col-lg-2 d-grid">
                            <button class="btn btn-primary" type="submit">
                                <i class="fa-solid fa-floppy-disk"></i>Guardar
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive academic-table-wrap course-table-wrap">
                        <table class="table table-hover align-middle grade-matrix-table course-data-table" id="gradeMatrixTable">
                            <thead>
                                <tr>
                                    <th>Estudiante</th>
                                    <?php foreach ($units as $unit): ?>
                                        <th><?= h($unit) ?></th>
                                    <?php endforeach; ?>
                                    <th>Promedio</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $student): ?>
                                    <?php
                                    $studentId = (int) $student['id'];
                                    $average = $averages[$studentId] ?? null;
                                    $status = academic_status($average);
                                    $statusClass = admin_course_status_class($status);
                                    ?>
                                    <tr data-grade-row>
                                        <td>
                                            <strong><?= h($student['nombre_completo']) ?></strong>
                                            <small class="d-block text-muted"><?= h(student_code($studentId, $student['carne'] ?? null)) ?></small>
                                        </td>
                                        <?php foreach ($units as $unit): ?>
                                            <?php $grade = $studentGradeMatrix[$studentId][$unit] ?? null; ?>
                                            <td>
                                                <input
                                                    class="form-control grade-input"
                                                    type="number"
                                                    name="notas[<?= $studentId ?>][<?= h($unit) ?>]"
                                                    value="<?= $grade === null ? '' : h(number_format($grade, 2, '.', '')) ?>"
                                                    min="0"
                                                    max="100"
                                                    step="0.01"
                                                    data-grade-input
                                                    data-student-id="<?= $studentId ?>"
                                                    data-unit="<?= h($unit) ?>"
                                                    aria-label="<?= h($unit . ' de ' . $student['nombre_completo']) ?>"
                                                >
                                            </td>
                                        <?php endforeach; ?>
                                        <td data-grade-average><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                                        <td><span class="status-pill <?= h($statusClass) ?>" data-grade-status><?= h($status) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </form>
            <?php else: ?>
                <div class="empty-state">Este curso aun no tiene estudiantes inscritos para la ruta academica seleccionada.</div>
            <?php endif; ?>
        </section>

        <section class="academic-card course-panel">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Historial academico</span>
                    <h2>Notas registradas</h2>
                </div>
            </div>
            <div class="table-responsive academic-table-wrap course-table-wrap">
                <table class="table table-hover align-middle course-data-table" data-datatable>
                    <thead>
                        <tr>
                            <th>Carne</th>
                            <th>Estudiante</th>
                            <th>Unidad</th>
                            <th>Nota</th>
                            <th>Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($gradeRows as $row): ?>
                            <tr>
                                <td><?= h(student_code((int) $row['estudiante_id'], $row['carne'] ?? null)) ?></td>
                                <td><strong><?= h($row['nombre_completo']) ?></strong></td>
                                <td><?= h($row['unidad']) ?></td>
                                <td><?= h(number_format((float) $row['nota'], 2)) ?></td>
                                <td><?= h(format_date($row['fecha'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'boletin'): ?>
        <section class="academic-toolbar course-panel">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Boletin</span>
                    <h2>Resumen academico y asistencia</h2>
                </div>
                <a class="btn btn-outline-primary" target="_blank" href="<?= h(url('admin/reporte_curso.php?curso_id=' . $courseId . '&tipo=boletin')) ?>">
                    <i class="fa-solid fa-file-pdf"></i>Exportar PDF
                </a>
            </div>

            <div class="report-summary-grid course-summary-grid">
                <div class="report-stat">
                    <span>Promedio general</span>
                    <strong><?= $courseAverage === null ? 'Pendiente' : h(number_format($courseAverage, 1)) ?></strong>
                </div>
                <div class="report-stat">
                    <span>Asistencia</span>
                    <strong><?= $overallAttendance === null ? 'Sin datos' : h((string) $overallAttendance) . '%' ?></strong>
                </div>
                <div class="report-stat success">
                    <span>Cursos aprobados</span>
                    <strong><?= array_sum(array_column($courseCountsByStudent, 'aprobados')) ?></strong>
                </div>
                <div class="report-stat danger">
                    <span>Cursos reprobados</span>
                    <strong><?= array_sum(array_column($courseCountsByStudent, 'reprobados')) ?></strong>
                </div>
            </div>
        </section>

        <section class="academic-listing course-panel course-table-panel">
            <div class="table-responsive academic-table-wrap course-table-wrap">
                <table class="table table-hover align-middle course-data-table" data-datatable>
                    <thead>
                        <tr>
                            <th>Estudiante</th>
                            <th>Promedio</th>
                            <th>Asistencia</th>
                            <th>Aprobados</th>
                            <th>Reprobados</th>
                            <th>Observaciones</th>
                            <th class="text-end">PDF</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <?php
                            $studentId = (int) $student['id'];
                            $average = $averages[$studentId] ?? null;
                            $attendance = $attendanceByStudent[$studentId]['porcentaje'] ?? null;
                            $counts = $courseCountsByStudent[$studentId] ?? ['aprobados' => 0, 'reprobados' => 0];
                            $stored = $bulletins[$studentId] ?? [];
                            ?>
                            <tr>
                                <td>
                                    <strong><?= h($student['nombre_completo']) ?></strong>
                                    <small class="d-block text-muted"><?= h(student_code($studentId, $student['carne'] ?? null)) ?></small>
                                </td>
                                <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                                <td><?= $attendance === null ? 'Sin registros' : h((string) $attendance) . '%' ?></td>
                                <td><?= (int) $counts['aprobados'] ?></td>
                                <td><?= (int) $counts['reprobados'] ?></td>
                                <td>
                                    <form method="post" class="bulletin-observation-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="save_bulletin">
                                        <input type="hidden" name="curso_id" value="<?= (int) $courseId ?>">
                                        <input type="hidden" name="estudiante_id" value="<?= $studentId ?>">
                                        <div class="bulletin-observation-grid">
                                            <textarea class="form-control" name="observaciones" rows="2" placeholder="Observaciones academicas"><?= h($stored['observaciones'] ?? '') ?></textarea>
                                            <button class="btn btn-sm btn-outline-primary" type="submit">
                                                <i class="fa-solid fa-floppy-disk"></i>
                                            </button>
                                        </div>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-danger" target="_blank" href="<?= h(url('admin/reporte_curso.php?curso_id=' . $courseId . '&tipo=boletin&estudiante_id=' . $studentId)) ?>" aria-label="Exportar boletin PDF">
                                        <i class="fa-solid fa-file-pdf"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'reportes'): ?>
        <section class="academic-listing course-panel">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Reportes</span>
                    <h2>Rendimiento academico del curso</h2>
                </div>
            </div>

            <div class="report-action-grid">
                <a class="report-action" target="_blank" href="<?= h(url('admin/reporte_curso.php?curso_id=' . $courseId . '&tipo=pdf')) ?>">
                    <i class="fa-solid fa-file-pdf"></i>
                    <span>Reporte PDF</span>
                </a>
                <a class="report-action" href="<?= h(url('admin/reporte_curso.php?curso_id=' . $courseId . '&tipo=excel')) ?>">
                    <i class="fa-solid fa-file-excel"></i>
                    <span>Exportar Excel</span>
                </a>
                <a class="report-action" target="_blank" href="<?= h(url('admin/reporte_curso.php?curso_id=' . $courseId . '&tipo=historial')) ?>">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Historial academico</span>
                </a>
                <a class="report-action" target="_blank" href="<?= h(url('admin/reporte_curso.php?curso_id=' . $courseId . '&tipo=rendimiento')) ?>">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>Rendimiento</span>
                </a>
            </div>
        </section>

        <section class="academic-card course-panel course-table-panel">
            <div class="table-responsive academic-table-wrap course-table-wrap">
                <table class="table table-hover align-middle course-data-table" data-datatable>
                    <thead>
                        <tr>
                            <th>Carne</th>
                            <th>Estudiante</th>
                            <th>Promedio</th>
                            <th>Asistencia</th>
                            <th>Notas</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <?php
                            $studentId = (int) $student['id'];
                            $average = $averages[$studentId] ?? null;
                            $attendance = $attendanceByStudent[$studentId]['porcentaje'] ?? null;
                            $status = academic_status($average);
                            $statusClass = admin_course_status_class($status);
                            ?>
                            <tr>
                                <td><?= h(student_code($studentId, $student['carne'] ?? null)) ?></td>
                                <td><strong><?= h($student['nombre_completo']) ?></strong></td>
                                <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                                <td><?= $attendance === null ? 'Sin registros' : h((string) $attendance) . '%' ?></td>
                                <td><?= (int) ($gradeTotals[$studentId] ?? 0) ?></td>
                                <td><span class="status-pill <?= h($statusClass) ?>"><?= h($status) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
