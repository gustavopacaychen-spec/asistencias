<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);

$pageTitle = 'Mis horarios';
$docenteId = get_logged_docente_id($conn);

if (!$docenteId) {
    set_flash('danger', 'No se encontro el perfil docente asociado.');
    redirect('auth/login.php');
}

$cursos = db_all($conn, 'SELECT nombre_curso, horario, estado FROM cursos WHERE docente_id = ? ORDER BY nombre_curso', 'i', [$docenteId]);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-title">
        <h2>Horarios asignados</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Curso</th>
                    <th>Horario</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cursos as $curso): ?>
                    <tr>
                        <td><?= h($curso['nombre_curso']) ?></td>
                        <td><?= h($curso['horario']) ?></td>
                        <td><?= badge_estado($curso['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$cursos): ?>
                    <tr><td colspan="3" class="text-center text-muted py-4">No tienes horarios asignados.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
