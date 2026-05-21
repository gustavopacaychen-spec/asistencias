<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

$pageTitle = 'Reportes';
$docenteId = get_logged_docente_id($conn);

if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$cursos = db_all(
    $conn,
    'SELECT c.id, c.nombre_curso, c.grado, c.seccion, c.ciclo_escolar, COALESCE(i.total, 0) AS inscritos
     FROM cursos c
     LEFT JOIN (
        SELECT curso_id, COUNT(*) AS total
        FROM inscripciones
        WHERE estado = "activo"
        GROUP BY curso_id
     ) i ON i.curso_id = c.id
     WHERE c.docente_id = ? AND c.estado = "activo"
     ORDER BY c.ciclo_escolar DESC, c.nombre_curso',
    'i',
    [$docenteId]
);
$selectedCourse = (int) ($_GET['curso_id'] ?? ($cursos[0]['id'] ?? 0));

require_once __DIR__ . '/../includes/header.php';
?>
<div class="academic-page">
    <section class="academic-toolbar">
        <div class="academic-section-head">
            <div>
                <span class="academic-kicker">Reportes</span>
                <h2>Exportaciones academicas</h2>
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

    <?php if ($selectedCourse > 0): ?>
        <section class="academic-listing">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Acciones</span>
                    <h2>Generar reporte</h2>
                </div>
            </div>

            <div class="report-action-grid">
                <a class="report-action" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $selectedCourse . '&tipo=pdf')) ?>">
                    <i class="fa-solid fa-file-pdf"></i>
                    <span>PDF</span>
                </a>
                <a class="report-action" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $selectedCourse . '&tipo=excel')) ?>">
                    <i class="fa-solid fa-file-excel"></i>
                    <span>Excel</span>
                </a>
                <a class="report-action" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $selectedCourse . '&tipo=historial')) ?>">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Historial academico</span>
                </a>
                <a class="report-action" target="_blank" href="<?= h(url('docentes/reporte_curso.php?curso_id=' . $selectedCourse . '&tipo=rendimiento')) ?>">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>Rendimiento academico</span>
                </a>
            </div>
        </section>

        <section class="academic-card">
            <div class="academic-section-head">
                <div>
                    <span class="academic-kicker">Cursos</span>
                    <h2>Cursos asignados</h2>
                </div>
            </div>
            <div class="table-responsive academic-table-wrap">
                <table class="table table-hover align-middle" data-datatable>
                    <thead>
                        <tr>
                            <th>Curso</th>
                            <th>Grado</th>
                            <th>Seccion</th>
                            <th>Ciclo</th>
                            <th>Estudiantes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cursos as $curso): ?>
                            <tr>
                                <td><strong><?= h($curso['nombre_curso']) ?></strong></td>
                                <td><?= h($curso['grado']) ?></td>
                                <td><?= h($curso['seccion']) ?></td>
                                <td><?= h($curso['ciclo_escolar']) ?></td>
                                <td><?= (int) $curso['inscritos'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php else: ?>
        <div class="empty-state">No tienes cursos activos para generar reportes.</div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
