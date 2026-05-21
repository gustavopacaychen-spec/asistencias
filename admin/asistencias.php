<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);

$pageTitle = 'Gestionar asistencias';
$attendanceStates = ['Presente', 'Ausente', 'Tarde', 'Justificado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create' || $action === 'update') {
            $estudianteId = (int) ($_POST['estudiante_id'] ?? 0);
            $cursoId = (int) ($_POST['curso_id'] ?? 0);
            $fecha = $_POST['fecha'] ?? date('Y-m-d');
            $estado = in_array($_POST['estado_asistencia'] ?? '', $attendanceStates, true) ? $_POST['estado_asistencia'] : 'Presente';
            $observaciones = trim($_POST['observaciones'] ?? '');

            if (!$estudianteId || !$cursoId || !$fecha) {
                throw new RuntimeException('Estudiante, curso y fecha son obligatorios.');
            }

            if ($action === 'create') {
                db_exec(
                    $conn,
                    'INSERT INTO asistencias (estudiante_id, curso_id, fecha, estado_asistencia, observaciones, registrado_por)
                     VALUES (?, ?, ?, ?, ?, NULL)
                     ON DUPLICATE KEY UPDATE estado_asistencia = VALUES(estado_asistencia), observaciones = VALUES(observaciones)',
                    'iisss',
                    [$estudianteId, $cursoId, $fecha, $estado, $observaciones]
                );
                set_flash('success', 'Asistencia registrada correctamente.');
            } else {
                $id = (int) ($_POST['id'] ?? 0);
                db_exec(
                    $conn,
                    'UPDATE asistencias SET estudiante_id = ?, curso_id = ?, fecha = ?, estado_asistencia = ?, observaciones = ? WHERE id = ?',
                    'iisssi',
                    [$estudianteId, $cursoId, $fecha, $estado, $observaciones, $id]
                );
                set_flash('success', 'Asistencia actualizada correctamente.');
            }
        }

        if ($action === 'delete') {
            db_exec($conn, 'DELETE FROM asistencias WHERE id = ?', 'i', [(int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Asistencia eliminada correctamente.');
        }
    } catch (Throwable $e) {
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
    }

    redirect('admin/asistencias.php');
}

$estudiantes = db_all($conn, 'SELECT id, nombre_completo FROM estudiantes WHERE estado = "activo" ORDER BY nombre_completo');
$cursos = db_all($conn, 'SELECT id, nombre_curso FROM cursos WHERE estado = "activo" ORDER BY nombre_curso');

$fechaFiltro = $_GET['fecha'] ?? '';
$cursoFiltro = (int) ($_GET['curso_id'] ?? 0);
$where = [];
$types = '';
$params = [];

if ($fechaFiltro !== '') {
    $where[] = 'a.fecha = ?';
    $types .= 's';
    $params[] = $fechaFiltro;
}

if ($cursoFiltro > 0) {
    $where[] = 'a.curso_id = ?';
    $types .= 'i';
    $params[] = $cursoFiltro;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$asistencias = db_all(
    $conn,
    "SELECT a.*, e.nombre_completo AS estudiante, c.nombre_curso
     FROM asistencias a
     INNER JOIN estudiantes e ON e.id = a.estudiante_id
     INNER JOIN cursos c ON c.id = a.curso_id
     {$whereSql}
     ORDER BY a.fecha DESC, a.id DESC",
    $types,
    $params
);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel">
    <div class="panel-title">
        <h2>Asistencias</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#attendanceCreateModal">
            <i class="fa-solid fa-plus me-2"></i>Registrar
        </button>
    </div>

    <form method="get" class="row g-2 mb-3">
        <div class="col-12 col-md-4">
            <input type="date" class="form-control" name="fecha" value="<?= h($fechaFiltro) ?>">
        </div>
        <div class="col-12 col-md-5">
            <select class="form-select" name="curso_id">
                <option value="0">Todos los cursos</option>
                <?php foreach ($cursos as $curso): ?>
                    <option value="<?= (int) $curso['id'] ?>" <?= $cursoFiltro === (int) $curso['id'] ? 'selected' : '' ?>>
                        <?= h($curso['nombre_curso']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-3 d-grid">
            <button class="btn btn-outline-primary" type="submit">
                <i class="fa-solid fa-filter me-2"></i>Filtrar
            </button>
        </div>
    </form>

    <input class="form-control mb-3" type="search" placeholder="Buscar estudiante, curso o estado" data-table-search="#attendanceTable">

    <div class="table-responsive">
        <table class="table table-hover align-middle" id="attendanceTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Estudiante</th>
                    <th>Curso</th>
                    <th>Estado</th>
                    <th>Observaciones</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($asistencias as $asistencia): ?>
                    <tr>
                        <td><?= (int) $asistencia['id'] ?></td>
                        <td><?= h(format_date($asistencia['fecha'])) ?></td>
                        <td><?= h($asistencia['estudiante']) ?></td>
                        <td><?= h($asistencia['nombre_curso']) ?></td>
                        <td><?= badge_asistencia($asistencia['estado_asistencia']) ?></td>
                        <td><?= h($asistencia['observaciones']) ?></td>
                        <td>
                            <div class="action-cell">
                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#attendanceEditModal<?= (int) $asistencia['id'] ?>" aria-label="Editar">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <form method="post" data-confirm-delete="Se eliminara este registro de asistencia.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $asistencia['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Eliminar">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$asistencias): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No hay asistencias con esos filtros.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="modal fade" id="attendanceCreateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Registrar asistencia</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <?php $attendanceForm = ['fecha' => date('Y-m-d'), 'estado_asistencia' => 'Presente']; include __DIR__ . '/partials/attendance_form.php'; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($asistencias as $attendanceForm): ?>
    <div class="modal fade" id="attendanceEditModal<?= (int) $attendanceForm['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="post" class="modal-content needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= (int) $attendanceForm['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Editar asistencia</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?php include __DIR__ . '/partials/attendance_form.php'; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Actualizar</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
