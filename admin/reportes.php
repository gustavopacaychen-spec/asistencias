<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);

$pageTitle = 'Reportes';

$fechaInicio = $_GET['inicio'] ?? date('Y-m-01');
$fechaFin = $_GET['fin'] ?? date('Y-m-d');
$cursoFiltro = (int) ($_GET['curso_id'] ?? 0);

$cursos = db_all($conn, 'SELECT id, nombre_curso FROM cursos ORDER BY nombre_curso');

$where = ['a.fecha BETWEEN ? AND ?'];
$types = 'ss';
$params = [$fechaInicio, $fechaFin];

if ($cursoFiltro > 0) {
    $where[] = 'a.curso_id = ?';
    $types .= 'i';
    $params[] = $cursoFiltro;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

$resumen = db_all(
    $conn,
    "SELECT c.nombre_curso,
            COUNT(a.id) AS total,
            SUM(a.estado_asistencia = 'Presente') AS presentes,
            SUM(a.estado_asistencia = 'Ausente') AS ausentes,
            SUM(a.estado_asistencia = 'Tarde') AS tardes,
            SUM(a.estado_asistencia = 'Justificado') AS justificados
     FROM asistencias a
     INNER JOIN cursos c ON c.id = a.curso_id
     {$whereSql}
     GROUP BY c.id, c.nombre_curso
     ORDER BY c.nombre_curso",
    $types,
    $params
);

$detalle = db_all(
    $conn,
    "SELECT a.fecha, e.nombre_completo AS estudiante, c.nombre_curso, a.estado_asistencia, a.observaciones
     FROM asistencias a
     INNER JOIN estudiantes e ON e.id = a.estudiante_id
     INNER JOIN cursos c ON c.id = a.curso_id
     {$whereSql}
     ORDER BY a.fecha DESC, c.nombre_curso, e.nombre_completo",
    $types,
    $params
);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="panel mb-3">
    <div class="panel-title">
        <h2>Filtros de reporte</h2>
    </div>
    <form method="get" class="row g-2">
        <div class="col-12 col-md-3">
            <label class="form-label">Desde</label>
            <input type="date" class="form-control" name="inicio" value="<?= h($fechaInicio) ?>">
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label">Hasta</label>
            <input type="date" class="form-control" name="fin" value="<?= h($fechaFin) ?>">
        </div>
        <div class="col-12 col-md-4">
            <label class="form-label">Curso</label>
            <select class="form-select" name="curso_id">
                <option value="0">Todos los cursos</option>
                <?php foreach ($cursos as $curso): ?>
                    <option value="<?= (int) $curso['id'] ?>" <?= $cursoFiltro === (int) $curso['id'] ? 'selected' : '' ?>>
                        <?= h($curso['nombre_curso']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-2 d-grid align-items-end">
            <button class="btn btn-primary" type="submit">
                <i class="fa-solid fa-magnifying-glass me-2"></i>Generar
            </button>
        </div>
    </form>
</section>

<section class="panel mb-3">
    <div class="panel-title">
        <h2>Resumen por curso</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Curso</th>
                    <th>Total</th>
                    <th>Presentes</th>
                    <th>Ausentes</th>
                    <th>Tardes</th>
                    <th>Justificados</th>
                    <th>% asistencia</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resumen as $row): ?>
                    <?php $percent = ((int) $row['total'] > 0) ? round(((int) $row['presentes'] + (int) $row['tardes'] + (int) $row['justificados']) * 100 / (int) $row['total'], 1) : 0; ?>
                    <tr>
                        <td><?= h($row['nombre_curso']) ?></td>
                        <td><?= (int) $row['total'] ?></td>
                        <td><?= (int) $row['presentes'] ?></td>
                        <td><?= (int) $row['ausentes'] ?></td>
                        <td><?= (int) $row['tardes'] ?></td>
                        <td><?= (int) $row['justificados'] ?></td>
                        <td><?= h((string) $percent) ?>%</td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$resumen): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No hay datos para el rango seleccionado.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="panel-title">
        <h2>Detalle de asistencias</h2>
    </div>
    <input class="form-control mb-3" type="search" placeholder="Buscar en el reporte" data-table-search="#reportTable">
    <div class="table-responsive">
        <table class="table table-hover" id="reportTable">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Estudiante</th>
                    <th>Curso</th>
                    <th>Estado</th>
                    <th>Observaciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalle as $row): ?>
                    <tr>
                        <td><?= h(format_date($row['fecha'])) ?></td>
                        <td><?= h($row['estudiante']) ?></td>
                        <td><?= h($row['nombre_curso']) ?></td>
                        <td><?= badge_asistencia($row['estado_asistencia']) ?></td>
                        <td><?= h($row['observaciones']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$detalle): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No hay asistencias para mostrar.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
