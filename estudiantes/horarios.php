<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);

$pageTitle = 'Mis horarios';
$estudianteId = get_logged_estudiante_id($conn);

if (!$estudianteId) {
    set_flash('danger', 'No se encontro el perfil estudiante asociado.');
    redirect('auth/login.php');
}

$cursos = db_all(
    $conn,
    'SELECT c.nombre_curso, c.horario, d.nombre_completo AS docente
     FROM inscripciones i
     INNER JOIN cursos c ON c.id = i.curso_id
     LEFT JOIN docentes d ON d.id = c.docente_id
     WHERE i.estudiante_id = ? AND i.estado = "activo"
     ORDER BY c.nombre_curso',
    'i',
    [$estudianteId]
);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-title">
        <h2>Horarios inscritos</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Curso</th>
                    <th>Horario</th>
                    <th>Docente</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cursos as $curso): ?>
                    <tr>
                        <td><?= h($curso['nombre_curso']) ?></td>
                        <td><?= h($curso['horario']) ?></td>
                        <td><?= h($curso['docente'] ?? 'Sin asignar') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$cursos): ?>
                    <tr><td colspan="3" class="text-center text-muted py-4">No tienes horarios registrados.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
