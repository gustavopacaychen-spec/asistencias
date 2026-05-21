<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

$pageTitle = 'Asistencia';
$docenteId = get_logged_docente_id($conn);
$attendanceStates = ['Presente', 'Ausente', 'Tarde', 'Justificado'];

if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$cursos = db_all($conn, 'SELECT id, nombre_curso FROM cursos WHERE docente_id = ? AND estado = "activo" ORDER BY nombre_curso', 'i', [$docenteId]);
$selectedCourse = (int) ($_GET['curso_id'] ?? ($cursos[0]['id'] ?? 0));
$selectedDate = $_GET['fecha'] ?? date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $cursoId = (int) ($_POST['curso_id'] ?? 0);
    $fecha = $_POST['fecha'] ?? date('Y-m-d');
    $transactionStarted = false;

    try {
        $courseOwned = db_one($conn, 'SELECT id FROM cursos WHERE id = ? AND docente_id = ?', 'ii', [$cursoId, $docenteId]);
        if (!$courseOwned) {
            throw new RuntimeException('El curso seleccionado no esta asignado a tu usuario.');
        }

        $conn->begin_transaction();
        $transactionStarted = true;
        foreach (($_POST['estado'] ?? []) as $studentId => $estado) {
            $studentId = (int) $studentId;
            $estado = in_array($estado, $attendanceStates, true) ? $estado : 'Presente';
            $observacion = trim($_POST['observaciones'][$studentId] ?? '');

            db_exec(
                $conn,
                'INSERT INTO asistencias (estudiante_id, curso_id, fecha, estado_asistencia, observaciones, registrado_por)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE estado_asistencia = VALUES(estado_asistencia), observaciones = VALUES(observaciones), registrado_por = VALUES(registrado_por)',
                'iisssi',
                [$studentId, $cursoId, $fecha, $estado, $observacion, $docenteId]
            );
        }
        $conn->commit();
        set_flash('success', 'Asistencias guardadas correctamente.');
    } catch (Throwable $e) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        set_flash('danger', 'No se pudo guardar: ' . $e->getMessage());
    }

    redirect('docentes/asistencias.php?curso_id=' . $cursoId . '&fecha=' . urlencode($fecha));
}

$students = [];
if ($selectedCourse > 0) {
    $students = db_all(
        $conn,
        'SELECT e.id, e.nombre_completo, e.carrera, a.estado_asistencia, a.observaciones
         FROM inscripciones i
         INNER JOIN estudiantes e ON e.id = i.estudiante_id
         LEFT JOIN asistencias a ON a.estudiante_id = e.id AND a.curso_id = i.curso_id AND a.fecha = ?
         INNER JOIN cursos c ON c.id = i.curso_id
         WHERE i.curso_id = ? AND c.docente_id = ? AND i.estado = "activo"
         ORDER BY e.nombre_completo',
        'sii',
        [$selectedDate, $selectedCourse, $docenteId]
    );
}

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-title">
        <h2>Registro por curso y fecha</h2>
    </div>

    <form method="get" class="row g-2 mb-3">
        <div class="col-12 col-md-6">
            <select class="form-select" name="curso_id" required>
                <?php foreach ($cursos as $curso): ?>
                    <option value="<?= (int) $curso['id'] ?>" <?= $selectedCourse === (int) $curso['id'] ? 'selected' : '' ?>>
                        <?= h($curso['nombre_curso']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-3">
            <input type="date" class="form-control" name="fecha" value="<?= h($selectedDate) ?>" required>
        </div>
        <div class="col-12 col-md-3 d-grid">
            <button class="btn btn-outline-primary" type="submit">
                <i class="fa-solid fa-filter me-2"></i>Cargar
            </button>
        </div>
    </form>

    <?php if (!$cursos): ?>
        <div class="empty-state">No tienes cursos activos asignados.</div>
    <?php elseif (!$students): ?>
        <div class="empty-state">El curso seleccionado no tiene estudiantes inscritos.</div>
    <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="curso_id" value="<?= (int) $selectedCourse ?>">
            <input type="hidden" name="fecha" value="<?= h($selectedDate) ?>">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="teacherAttendanceTable" data-datatable>
                    <thead>
                        <tr>
                            <th>Estudiante</th>
                            <th>Carrera</th>
                            <th>Estado</th>
                            <th>Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td><?= h($student['nombre_completo']) ?></td>
                                <td><?= h($student['carrera']) ?></td>
                                <td>
                                    <select class="form-select" name="estado[<?= (int) $student['id'] ?>]">
                                        <?php foreach ($attendanceStates as $state): ?>
                                            <option value="<?= h($state) ?>" <?= ($student['estado_asistencia'] ?? 'Presente') === $state ? 'selected' : '' ?>>
                                                <?= h($state) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" class="form-control" name="observaciones[<?= (int) $student['id'] ?>]" value="<?= h($student['observaciones'] ?? '') ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button class="btn btn-primary" type="submit">
                <i class="fa-solid fa-floppy-disk me-2"></i>Guardar asistencias
            </button>
        </form>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
