<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);
ensure_academic_schema($conn);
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

$pageTitle = 'Mis cursos';
$estudianteId = get_logged_estudiante_id($conn);

if (!$estudianteId) {
    set_flash('danger', 'No se encontro el perfil estudiante asociado.');
    redirect('auth/login.php');
}

$cursos = db_all(
    $conn,
    'SELECT c.id, c.nombre_curso, c.descripcion, c.horario, c.estado, c.nivel_escolar, c.carrera, c.grado, c.seccion,
            d.nombre_completo AS docente, i.fecha_inscripcion,
            COUNT(DISTINCT n.id) AS notas_total,
            COUNT(DISTINCT a.id) AS asistencias_total,
            COUNT(DISTINCT m.id) AS materiales_total
     FROM inscripciones i
     INNER JOIN cursos c ON c.id = i.curso_id
     LEFT JOIN docentes d ON d.id = c.docente_id
     LEFT JOIN notas n ON n.curso_id = c.id AND n.estudiante_id = i.estudiante_id
     LEFT JOIN asistencias a ON a.curso_id = c.id AND a.estudiante_id = i.estudiante_id
     LEFT JOIN materiales_curso m ON m.curso_id = c.id
     WHERE i.estudiante_id = ? AND i.estado = "activo"
     GROUP BY c.id, c.nombre_curso, c.descripcion, c.horario, c.estado, c.nivel_escolar, c.carrera, c.grado, c.seccion,
              d.nombre_completo, i.fecha_inscripcion
     ORDER BY c.nombre_curso',
    'i',
    [$estudianteId]
);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="academic-page student-courses-page">
    <section class="academic-listing teacher-course-catalog">
        <div class="teacher-course-catalog-head">
            <h2>Mis Cursos</h2>
            <span class="academic-counter"><?= count($cursos) ?> <?= count($cursos) === 1 ? 'curso' : 'cursos' ?></span>
        </div>

        <?php if ($cursos): ?>
            <div class="teacher-course-card-grid">
                <?php foreach ($cursos as $index => $curso): ?>
                    <?php
                    $tone = ['blue', 'amber', 'cyan', 'green', 'purple', 'rose'][$index % 6];
                    $career = academic_career_display($curso['nivel_escolar'] ?? '', $curso['carrera'] ?? '');
                    ?>
                    <article class="teacher-course-card teacher-course-card--<?= h($tone) ?>">
                        <div class="teacher-course-card-body">
                            <h3><?= h($curso['nombre_curso']) ?></h3>
                            <p><?= h($curso['docente'] ?? 'Sin docente asignado') ?></p>
                        </div>
                        <div class="teacher-course-card-progress" aria-hidden="true"></div>
                        <div class="teacher-course-card-footer">
                            <span><?= h($career) ?> &middot; <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?> &middot; Inscrito el <?= h(format_date($curso['fecha_inscripcion'])) ?></span>
                            <a class="teacher-course-enter" href="<?= h(url('estudiantes/curso.php?id=' . (int) $curso['id'])) ?>" aria-label="Entrar a <?= h($curso['nombre_curso']) ?>">
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>
                        </div>
                        <div class="teacher-course-actions" aria-label="Accesos del curso">
                            <a href="<?= h(url('estudiantes/curso.php?id=' . (int) $curso['id'])) ?>"><i class="fa-solid fa-door-open"></i><span>Entrar</span></a>
                            <a href="<?= h(url('estudiantes/curso.php?id=' . (int) $curso['id'] . '&tab=notas')) ?>"><i class="fa-solid fa-clipboard-list"></i><span>Notas</span></a>
                            <a href="<?= h(url('estudiantes/curso.php?id=' . (int) $curso['id'] . '&tab=asistencia')) ?>"><i class="fa-solid fa-calendar-check"></i><span>Asistencia</span></a>
                            <a href="<?= h(url('estudiantes/curso.php?id=' . (int) $curso['id'] . '&tab=actividades')) ?>"><i class="fa-solid fa-list-check"></i><span>Actividades</span></a>
                            <a href="<?= h(url('estudiantes/curso.php?id=' . (int) $curso['id'] . '&tab=materiales')) ?>"><i class="fa-solid fa-download"></i><span>Materiales</span></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">No tienes cursos inscritos.</div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
