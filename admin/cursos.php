<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

$pageTitle = 'Gestionar cursos';
$academicCatalog = academic_catalog_from_db($conn);

if (!function_exists('admin_course_sync_message')) {
    function admin_course_sync_message(string $baseMessage, int $studentCount, ?int $docenteId): string
    {
        $studentText = $studentCount === 1
            ? '1 estudiante sincronizado automaticamente.'
            : $studentCount . ' estudiantes sincronizados automaticamente.';

        $parts = [$baseMessage, $studentText];
        if ($docenteId !== null) {
            $parts[] = 'Docente asignado correctamente.';
        }

        return implode(' ', $parts);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        $conn->begin_transaction();

        if ($action === 'create' || $action === 'update') {
            $nombre = trim($_POST['nombre_curso'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $docenteId = $_POST['docente_id'] !== '' ? (int) $_POST['docente_id'] : null;
            $horario = trim($_POST['horario'] ?? '');
            $nivelEscolar = trim($_POST['nivel_escolar'] ?? 'Basico') ?: 'Basico';
            $carrera = trim($_POST['carrera'] ?? '');
            $grado = trim($_POST['grado'] ?? '');
            $seccion = trim($_POST['seccion'] ?? 'A') ?: 'A';
            $cicloEscolar = trim($_POST['ciclo_escolar'] ?? date('Y')) ?: date('Y');
            $estado = in_array($_POST['estado'] ?? 'activo', ['activo', 'inactivo'], true) ? $_POST['estado'] : 'activo';

            if ($nombre === '') {
                throw new RuntimeException('El nombre del curso es obligatorio.');
            }

            if (!in_array($seccion, $academicCatalog['sections'], true)) {
                throw new RuntimeException('Selecciona una seccion valida.');
            }

            if (!preg_match('/^\d{4}$/', $cicloEscolar)) {
                throw new RuntimeException('El ciclo escolar debe tener 4 digitos.');
            }

            $route = normalize_academic_route($nivelEscolar, $carrera, $grado, $nombre, $academicCatalog);
            $routeIds = academic_route_ids($conn, $route);
            $seccionId = academic_section_id($conn, $seccion);

            $nombre = $route['nombre_curso'];
            $nivelEscolar = $route['nivel_escolar'];
            $carrera = $route['carrera'];
            $grado = $route['grado'];

            if ($action === 'create') {
                db_exec(
                    $conn,
                    'INSERT INTO cursos (nombre_curso, descripcion, docente_id, horario, nivel_id, grado_id, carrera_id, materia_id, seccion_id, nivel_escolar, carrera, grado, seccion, ciclo_escolar, estado)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    'ssisiiiiissssss',
                    [
                        $nombre,
                        $descripcion,
                        $docenteId,
                        $horario,
                        $routeIds['nivel_id'],
                        $routeIds['grado_id'],
                        $routeIds['carrera_id'],
                        $routeIds['materia_id'],
                        $seccionId,
                        $nivelEscolar,
                        $carrera,
                        $grado,
                        $seccion,
                        $cicloEscolar,
                        $estado,
                    ]
                );
                $courseId = $conn->insert_id;
                $sync = sync_course_enrollments($conn, $courseId);
                set_flash('success', admin_course_sync_message('Curso creado correctamente.', (int) ($sync['active'] ?? 0), $docenteId));
            } else {
                $id = (int) ($_POST['id'] ?? 0);
                db_exec(
                    $conn,
                    'UPDATE cursos
                     SET nombre_curso = ?, descripcion = ?, docente_id = ?, horario = ?, nivel_id = ?, grado_id = ?, carrera_id = ?, materia_id = ?, seccion_id = ?, nivel_escolar = ?, carrera = ?, grado = ?, seccion = ?, ciclo_escolar = ?, estado = ?
                     WHERE id = ?',
                    'ssisiiiiissssssi',
                    [
                        $nombre,
                        $descripcion,
                        $docenteId,
                        $horario,
                        $routeIds['nivel_id'],
                        $routeIds['grado_id'],
                        $routeIds['carrera_id'],
                        $routeIds['materia_id'],
                        $seccionId,
                        $nivelEscolar,
                        $carrera,
                        $grado,
                        $seccion,
                        $cicloEscolar,
                        $estado,
                        $id,
                    ]
                );
                $sync = sync_course_enrollments($conn, $id);
                set_flash('success', admin_course_sync_message('Curso actualizado correctamente.', (int) ($sync['active'] ?? 0), $docenteId));
            }
        }

        if ($action === 'delete') {
            db_exec($conn, 'DELETE FROM cursos WHERE id = ?', 'i', [(int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Curso eliminado correctamente.');
        }

        if ($action === 'sync_all') {
            $sync = sync_all_academic_enrollments($conn);
            set_flash('success', 'Inscripciones sincronizadas. ' . (int) $sync['courses'] . ' cursos revisados y ' . (int) $sync['active_enrollments'] . ' asignaciones activas.');
        }

        if ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            $curso = db_one($conn, 'SELECT estado FROM cursos WHERE id = ?', 'i', [$id]);
            if ($curso) {
                $newState = $curso['estado'] === 'activo' ? 'inactivo' : 'activo';
                db_exec($conn, 'UPDATE cursos SET estado = ? WHERE id = ?', 'si', [$newState, $id]);
                sync_course_enrollments($conn, $id);
            }
            set_flash('success', 'Estado del curso actualizado.');
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
    }

    redirect('admin/cursos.php');
}

$docentes = db_all($conn, 'SELECT id, nombre_completo FROM docentes WHERE estado = "activo" ORDER BY nombre_completo');
$cursos = db_all(
    $conn,
    "SELECT c.*, d.nombre_completo AS docente, COALESCE(i.total, 0) AS inscritos
     FROM cursos c
     LEFT JOIN docentes d ON d.id = c.docente_id
     LEFT JOIN (
        SELECT curso_id, COUNT(*) AS total
        FROM inscripciones
        WHERE estado = 'activo'
        GROUP BY curso_id
     ) i ON i.curso_id = c.id
     ORDER BY c.ciclo_escolar DESC, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.nombre_curso"
);
$ciclos = array_values(array_unique(array_filter(array_merge([date('Y')], array_column($cursos, 'ciclo_escolar')))));
rsort($ciclos);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="course-module-page">
    <section class="course-filter-section">
        <div class="course-section-heading">
            <div>
                <span class="academic-kicker">Filtros academicos</span>
                <h2>Ubicacion academica</h2>
            </div>
            <div class="course-admin-actions">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="sync_all">
                    <button class="btn btn-outline-primary" type="submit">
                        <i class="fa-solid fa-rotate"></i>Sincronizar inscripciones
                    </button>
                </form>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#courseCreateModal">
                    <i class="fa-solid fa-plus"></i>Nuevo curso
                </button>
            </div>
        </div>

        <div
            class="academic-filter-panel"
            data-academic-filter-panel
            data-target="#coursesGrid"
            data-counter="#adminCoursesCounter"
            data-route="#adminCoursesRoute"
            data-empty="#coursesEmptyState"
            data-manual-submit="true"
        >
            <div class="academic-filter-grid course-admin-filter-grid">
                <label class="academic-filter-field">
                    <span>Ciclo escolar</span>
                    <select class="form-select" data-academic-filter-cycle>
                        <option value="">Todos</option>
                        <?php foreach ($ciclos as $ciclo): ?>
                            <option value="<?= h($ciclo) ?>"><?= h($ciclo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Nivel escolar</span>
                    <select class="form-select" data-academic-filter-level>
                        <option value="">Todos</option>
                    </select>
                </label>
                <label class="academic-filter-field d-none" data-academic-filter-career-wrap>
                    <span>Carrera</span>
                    <select class="form-select" data-academic-filter-career disabled>
                        <option value="">Seleccione nivel</option>
                    </select>
                </label>
                <label class="academic-filter-field" data-academic-filter-grade-wrap>
                    <span>Grado</span>
                    <select class="form-select" data-academic-filter-grade disabled>
                        <option value="">Seleccione nivel</option>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Seccion</span>
                    <select class="form-select" data-academic-filter-section disabled>
                        <option value="">Seleccione nivel</option>
                    </select>
                </label>
                <div class="academic-filter-actions course-filter-actions" aria-label="Acciones de busqueda">
                    <button class="btn btn-primary course-search-btn" type="button" data-academic-filter-search>
                        <i class="fa-solid fa-magnifying-glass"></i>Buscar
                    </button>
                    <button class="btn btn-outline-secondary course-clear-btn" type="button" data-academic-filter-clear>
                        <i class="fa-solid fa-rotate-left"></i>Limpiar
                    </button>
                </div>
            </div>
            <div class="academic-route course-filter-route" id="adminCoursesRoute">Todos los cursos registrados</div>
        </div>
    </section>

    <section class="course-list-section">
        <div class="course-section-heading">
            <div>
                <span class="academic-kicker">Listado de cursos</span>
                <h2>Cursos registrados</h2>
            </div>
            <div class="course-list-tools">
                <span class="student-sync-note">
                    <i class="fa-solid fa-circle-check"></i>
                    Sincronizacion automatica al guardar
                </span>
                <span class="academic-counter" id="adminCoursesCounter">
                    <?= count($cursos) ?> <?= count($cursos) === 1 ? 'curso' : 'cursos' ?>
                </span>
            </div>
        </div>

        <div class="course-card-grid admin-course-grid" id="coursesGrid">
            <?php foreach ($cursos as $curso): ?>
                <?php
                $inscritos = (int) $curso['inscritos'];
                $docente = trim((string) ($curso['docente'] ?? '')) ?: 'Sin asignar';
                $horario = trim((string) ($curso['horario'] ?? '')) ?: 'Horario pendiente';
                $career = academic_career_display($curso['nivel_escolar'] ?? '', $curso['carrera'] ?? '');
                ?>
                <article
                    class="course-card admin-course-card"
                    data-academic-card
                    data-level="<?= h($curso['nivel_escolar']) ?>"
                    data-career="<?= h($curso['carrera']) ?>"
                    data-grade="<?= h($curso['grado']) ?>"
                    data-section="<?= h($curso['seccion']) ?>"
                    data-cycle="<?= h($curso['ciclo_escolar']) ?>"
                >
                    <div class="course-card-top">
                        <span class="course-icon"><i class="fa-solid fa-book-open-reader"></i></span>
                        <?= badge_estado($curso['estado']) ?>
                    </div>

                    <div class="admin-course-card-title">
                        <h3><?= h($curso['nombre_curso']) ?></h3>
                    </div>

                    <div class="course-meta-list">
                        <span><i class="fa-solid fa-chalkboard-user"></i><?= h($docente) ?></span>
                        <span><i class="fa-solid fa-briefcase"></i><?= h($career) ?></span>
                        <span><i class="fa-solid fa-layer-group"></i><?= h($curso['grado']) ?> <?= h($curso['seccion']) ?></span>
                        <span><i class="fa-solid fa-users"></i><?= $inscritos ?> <?= $inscritos === 1 ? 'estudiante' : 'estudiantes' ?></span>
                        <span><i class="fa-solid fa-clock"></i><?= h($horario) ?></span>
                    </div>

                    <div class="course-card-actions">
                        <a class="btn btn-primary" href="<?= h(url('admin/curso.php?id=' . (int) $curso['id'])) ?>">
                            <i class="fa-solid fa-arrow-right-to-bracket"></i>Entrar al curso
                        </a>
                        <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#courseEditModal<?= (int) $curso['id'] ?>">
                            <i class="fa-solid fa-pen"></i>Editar
                        </button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($cursos): ?>
            <div class="empty-state" id="coursesEmptyState" hidden>No hay cursos para los filtros seleccionados.</div>
        <?php else: ?>
            <div class="empty-state">Aun no hay cursos registrados.</div>
        <?php endif; ?>
    </section>
</div>

<div class="modal fade" id="courseCreateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Nuevo curso</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <?php $courseForm = null; include __DIR__ . '/partials/course_form.php'; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i>Guardar curso
                </button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($cursos as $courseForm): ?>
    <div class="modal fade" id="courseEditModal<?= (int) $courseForm['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="post" class="modal-content needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= (int) $courseForm['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Editar curso</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?php include __DIR__ . '/partials/course_form.php'; ?>
                </div>
                <div class="modal-footer">
                    <button
                        type="submit"
                        class="btn btn-outline-danger me-auto"
                        name="action"
                        value="delete"
                        formnovalidate
                        data-confirm-course-delete="Se eliminara el curso y sus inscripciones, notas y asistencias relacionadas."
                    >
                        <i class="fa-solid fa-trash"></i>Eliminar curso
                    </button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i>Actualizar curso
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
