<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

$pageTitle = 'Notas';
$docenteId = get_logged_docente_id($conn);
$units = ['Unidad 1', 'Unidad 2', 'Unidad 3', 'Unidad 4'];

if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$cursos = db_all(
    $conn,
    'SELECT id, nombre_curso, grado, seccion
     FROM cursos
     WHERE docente_id = ? AND estado = "activo"
     ORDER BY nombre_curso',
    'i',
    [$docenteId]
);
$selectedCourse = (int) ($_GET['curso_id'] ?? $_POST['curso_id'] ?? ($cursos[0]['id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();

    try {
        $studentId = (int) ($_POST['estudiante_id'] ?? 0);
        $unidad = $_POST['unidad'] ?? '';
        $notaInput = $_POST['nota'] ?? '';
        $fecha = $_POST['fecha'] ?: date('Y-m-d');

        $courseOwned = db_one($conn, 'SELECT id FROM cursos WHERE id = ? AND docente_id = ?', 'ii', [$selectedCourse, $docenteId]);
        if (!$courseOwned) {
            throw new RuntimeException('El curso seleccionado no esta asignado a tu usuario.');
        }

        if (!in_array($unidad, $units, true)) {
            throw new RuntimeException('Selecciona una unidad valida.');
        }

        if (!is_numeric($notaInput)) {
            throw new RuntimeException('La nota debe ser numerica.');
        }

        $nota = (float) $notaInput;
        if ($nota < 0 || $nota > 100) {
            throw new RuntimeException('La nota debe estar entre 0 y 100.');
        }

        $enrolled = db_one(
            $conn,
            'SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estudiante_id = ? AND estado = "activo"',
            'ii',
            [$selectedCourse, $studentId]
        );
        if (!$enrolled) {
            throw new RuntimeException('El estudiante no esta inscrito en este curso.');
        }

        db_exec(
            $conn,
            'INSERT INTO notas (estudiante_id, curso_id, unidad, nota, fecha, observaciones, registrado_por)
             VALUES (?, ?, ?, ?, ?, "", ?)
             ON DUPLICATE KEY UPDATE
                nota = VALUES(nota),
                fecha = VALUES(fecha),
                observaciones = "",
                registrado_por = VALUES(registrado_por),
                fecha_registro = CURRENT_TIMESTAMP',
            'iisdsi',
            [$studentId, $selectedCourse, $unidad, $nota, $fecha, $docenteId]
        );

        set_flash('success', 'Nota guardada correctamente.');
    } catch (Throwable $e) {
        set_flash('danger', 'No se pudo guardar la nota: ' . $e->getMessage());
    }

    redirect('docentes/notas.php?curso_id=' . $selectedCourse);
}

$students = [];
$gradeRows = [];
if ($selectedCourse > 0) {
    $students = db_all(
        $conn,
        'SELECT e.id, e.carne, e.nombre_completo
         FROM inscripciones i
         INNER JOIN estudiantes e ON e.id = i.estudiante_id
         INNER JOIN cursos c ON c.id = i.curso_id
         WHERE i.curso_id = ? AND c.docente_id = ? AND i.estado = "activo"
         ORDER BY e.nombre_completo',
        'ii',
        [$selectedCourse, $docenteId]
    );

    $gradeRows = db_all(
        $conn,
        'SELECT n.unidad, n.nota, n.fecha, e.id AS estudiante_id, e.carne, e.nombre_completo
         FROM notas n
         INNER JOIN estudiantes e ON e.id = n.estudiante_id
         INNER JOIN cursos c ON c.id = n.curso_id
         WHERE n.curso_id = ? AND c.docente_id = ?
         ORDER BY n.fecha DESC, e.nombre_completo, FIELD(n.unidad, "Unidad 1", "Unidad 2", "Unidad 3", "Unidad 4")',
        'ii',
        [$selectedCourse, $docenteId]
    );
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="academic-page">
    <section class="academic-toolbar">
        <div class="academic-section-head">
            <div>
                <span class="academic-kicker">Control academico</span>
                <h2>Registro de notas</h2>
            </div>
        </div>

        <form method="get" class="academic-filter-grid single-action">
            <label class="academic-filter-field">
                <span>Curso</span>
                <select class="form-select" name="curso_id" onchange="this.form.submit()">
                    <?php foreach ($cursos as $curso): ?>
                        <option value="<?= (int) $curso['id'] ?>" <?= $selectedCourse === (int) $curso['id'] ? 'selected' : '' ?>>
                            <?= h($curso['nombre_curso']) ?> &middot; <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    </section>

    <div class="grade-workspace simple">
        <section class="academic-card">
            <span class="academic-kicker">Formulario</span>
            <h2>Registrar nota</h2>

            <?php if ($students): ?>
                <form method="post" class="needs-validation grade-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="curso_id" value="<?= (int) $selectedCourse ?>">

                    <div class="form-field">
                        <label class="form-label">Estudiante</label>
                        <select class="form-select" name="estudiante_id" required>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= (int) $student['id'] ?>">
                                    <?= h(student_code((int) $student['id'], $student['carne'] ?? null)) ?> - <?= h($student['nombre_completo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label class="form-label">Unidad</label>
                        <select class="form-select" name="unidad" required>
                            <?php foreach ($units as $unit): ?>
                                <option value="<?= h($unit) ?>"><?= h($unit) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label class="form-label">Nota</label>
                        <input class="form-control" type="number" name="nota" min="0" max="100" step="0.01" placeholder="0-100" required>
                    </div>

                    <div class="form-field">
                        <label class="form-label">Fecha</label>
                        <input class="form-control" type="date" name="fecha" value="<?= h(date('Y-m-d')) ?>" required>
                    </div>

                    <button class="btn btn-primary w-100" type="submit">
                        <i class="fa-solid fa-floppy-disk me-2"></i>Guardar nota
                    </button>
                </form>
            <?php else: ?>
                <div class="empty-state">Selecciona un curso con estudiantes inscritos.</div>
            <?php endif; ?>
        </section>

        <section class="academic-card history-card">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Historial</span>
                    <h2>Notas registradas</h2>
                </div>
            </div>
            <div class="table-responsive academic-table-wrap">
                <table class="table table-hover align-middle" data-datatable>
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
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
