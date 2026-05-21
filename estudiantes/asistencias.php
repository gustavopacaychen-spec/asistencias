<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);

$pageTitle = 'Mis asistencias';
$estudianteId = get_logged_estudiante_id($conn);

if (!$estudianteId) {
    set_flash('danger', 'No se encontro el perfil estudiante asociado.');
    redirect('auth/login.php');
}

$cursos = db_all(
    $conn,
    'SELECT c.id, c.nombre_curso
     FROM inscripciones i
     INNER JOIN cursos c ON c.id = i.curso_id
     WHERE i.estudiante_id = ?
     ORDER BY c.nombre_curso',
    'i',
    [$estudianteId]
);

$cursoFiltro = (int) ($_GET['curso_id'] ?? 0);
$inicio = $_GET['inicio'] ?? '';
$fin = $_GET['fin'] ?? '';
$where = ['a.estudiante_id = ?'];
$types = 'i';
$params = [$estudianteId];

if ($cursoFiltro > 0) {
    $where[] = 'a.curso_id = ?';
    $types .= 'i';
    $params[] = $cursoFiltro;
}
if ($inicio !== '') {
    $where[] = 'a.fecha >= ?';
    $types .= 's';
    $params[] = $inicio;
}
if ($fin !== '') {
    $where[] = 'a.fecha <= ?';
    $types .= 's';
    $params[] = $fin;
}

$rows = db_all(
    $conn,
    'SELECT a.fecha, a.estado_asistencia, a.observaciones, c.nombre_curso
     FROM asistencias a
     INNER JOIN cursos c ON c.id = a.curso_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY a.fecha DESC, c.nombre_curso',
    $types,
    $params
);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-title">
        <h2>Historial de asistencia</h2>
    </div>

    <form method="get" class="row g-2 mb-3">
        <div class="col-12 col-lg-4">
            <select class="form-select" name="curso_id">
                <option value="0">Todos los cursos</option>
                <?php foreach ($cursos as $curso): ?>
                    <option value="<?= (int) $curso['id'] ?>" <?= $cursoFiltro === (int) $curso['id'] ? 'selected' : '' ?>>
                        <?= h($curso['nombre_curso']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-lg-3">
            <input type="date" class="form-control" name="inicio" value="<?= h($inicio) ?>">
        </div>
        <div class="col-12 col-lg-3">
            <input type="date" class="form-control" name="fin" value="<?= h($fin) ?>">
        </div>
        <div class="col-12 col-lg-2 d-grid">
            <button class="btn btn-outline-primary" type="submit">
                <i class="fa-solid fa-filter me-2"></i>Filtrar
            </button>
        </div>
    </form>

    <input class="form-control mb-3" type="search" placeholder="Buscar curso o estado" data-table-search="#studentAttendanceTable">

    <div class="table-responsive">
        <table class="table table-hover" id="studentAttendanceTable">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Curso</th>
                    <th>Estado</th>
                    <th>Observaciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= h(format_date($row['fecha'])) ?></td>
                        <td><?= h($row['nombre_curso']) ?></td>
                        <td><?= badge_asistencia($row['estado_asistencia']) ?></td>
                        <td><?= h($row['observaciones']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <tr><td colspan="4" class="text-center text-muted py-4">No hay asistencias para esos filtros.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
