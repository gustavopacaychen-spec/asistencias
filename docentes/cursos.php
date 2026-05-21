<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

$pageTitle = 'Cursos';
$docenteId = get_logged_docente_id($conn);

if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$cursos = db_all(
    $conn,
    'SELECT c.id, c.nombre_curso, c.horario, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.ciclo_escolar,
            d.nombre_completo AS docente, COALESCE(i.total, 0) AS inscritos
     FROM cursos c
     LEFT JOIN docentes d ON d.id = c.docente_id
     LEFT JOIN (
        SELECT curso_id, COUNT(*) AS total
        FROM inscripciones
        WHERE estado = "activo"
        GROUP BY curso_id
     ) i ON i.curso_id = c.id
     WHERE c.docente_id = ? AND c.estado = "activo"
     ORDER BY c.ciclo_escolar DESC, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.nombre_curso',
    'i',
    [$docenteId]
);
$ciclos = array_values(array_unique(array_filter(array_merge([date('Y')], array_column($cursos, 'ciclo_escolar')))));
rsort($ciclos);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="academic-page teacher-courses-page">
    <section
        class="academic-toolbar"
        aria-labelledby="academicFiltersTitle"
        data-academic-filter-panel
        data-target="#teacherCourseGrid"
        data-empty="#teacherCoursesEmpty"
        data-counter="#teacherCoursesCounter"
        data-route="#teacherCoursesRoute"
        data-empty-message="No hay cursos para los filtros seleccionados."
        data-manual-submit="true"
    >
        <div class="academic-section-head">
            <div>
                <span class="academic-kicker">Filtros academicos</span>
                <h2 id="academicFiltersTitle">Cursos asignados</h2>
            </div>
        </div>

        <div class="academic-filter-panel">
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
        </div>

        <div class="academic-route" id="teacherCoursesRoute">
            Todos los cursos asignados
        </div>
    </section>

    <section class="academic-listing teacher-course-catalog" aria-labelledby="courseCardsTitle">
        <div class="teacher-course-catalog-head">
            <h2 id="courseCardsTitle">Mis Cursos</h2>
            <span class="academic-counter" id="teacherCoursesCounter"><?= count($cursos) ?> <?= count($cursos) === 1 ? 'curso' : 'cursos' ?></span>
        </div>

        <?php if ($cursos): ?>
            <div class="teacher-course-card-grid" id="teacherCourseGrid">
                <?php foreach ($cursos as $index => $curso): ?>
                    <?php
                    $inscritos = (int) $curso['inscritos'];
                    $career = academic_career_display($curso['nivel_escolar'] ?? '', $curso['carrera'] ?? '');
                    $tone = ['blue', 'amber', 'cyan', 'green', 'purple', 'rose'][$index % 6];
                    ?>
                    <article
                        class="teacher-course-card teacher-course-card--<?= h($tone) ?>"
                        data-academic-card
                        data-level="<?= h($curso['nivel_escolar']) ?>"
                        data-career="<?= h($curso['carrera']) ?>"
                        data-grade="<?= h($curso['grado']) ?>"
                        data-section="<?= h($curso['seccion']) ?>"
                        data-cycle="<?= h($curso['ciclo_escolar']) ?>"
                    >
                        <div class="teacher-course-card-body">
                            <h3><?= h($curso['nombre_curso']) ?></h3>
                            <p><?= h($curso['docente'] ?: 'Docente sin asignar') ?></p>
                        </div>
                        <div class="teacher-course-card-progress" aria-hidden="true"></div>
                        <div class="teacher-course-card-footer">
                            <span><?= $inscritos ?> <?= $inscritos === 1 ? 'estudiante' : 'estudiantes' ?> &middot; <?= h($career) ?> &middot; <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?></span>
                            <a class="teacher-course-enter" href="<?= h(url('docentes/curso.php?id=' . (int) $curso['id'])) ?>" aria-label="Entrar a <?= h($curso['nombre_curso']) ?>">
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>
                        </div>
                        <div class="teacher-course-actions" aria-label="Accesos del curso">
                            <a href="<?= h(url('docentes/curso.php?id=' . (int) $curso['id'])) ?>"><i class="fa-solid fa-door-open"></i><span>Entrar</span></a>
                            <a href="<?= h(url('docentes/curso.php?id=' . (int) $curso['id'] . '&tab=notas')) ?>"><i class="fa-solid fa-clipboard-list"></i><span>Notas</span></a>
                            <a href="<?= h(url('docentes/curso.php?id=' . (int) $curso['id'] . '&tab=asistencia')) ?>"><i class="fa-solid fa-calendar-check"></i><span>Asistencia</span></a>
                            <a href="<?= h(url('docentes/curso.php?id=' . (int) $curso['id'] . '&tab=actividades')) ?>"><i class="fa-solid fa-list-check"></i><span>Actividades</span></a>
                            <a href="<?= h(url('docentes/curso.php?id=' . (int) $curso['id'] . '&tab=materiales')) ?>"><i class="fa-solid fa-download"></i><span>Materiales</span></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="empty-state" id="teacherCoursesEmpty" hidden>No hay cursos para los filtros seleccionados.</div>
        <?php else: ?>
            <div class="teacher-course-card-grid" id="teacherCourseGrid"></div>
            <div class="empty-state">No hay cursos para los filtros seleccionados.</div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
