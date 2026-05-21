<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

$docenteId = get_logged_docente_id($conn);
$courseId = (int) ($_GET['curso_id'] ?? 0);
$type = $_GET['tipo'] ?? 'pdf';
$allowedTypes = ['pdf', 'excel', 'historial', 'rendimiento'];
$studentIdFilter = (int) ($_GET['estudiante_id'] ?? 0);
$fromDate = $_GET['desde'] ?? '';
$toDate = $_GET['hasta'] ?? '';

if (!$docenteId || !in_array($type, $allowedTypes, true)) {
    set_flash('warning', 'No se pudo generar el reporte solicitado.');
    redirect('docentes/reportes.php');
}

$curso = db_one(
    $conn,
    'SELECT c.*, d.nombre_completo AS docente
     FROM cursos c
     LEFT JOIN docentes d ON d.id = c.docente_id
     WHERE c.id = ? AND c.docente_id = ?',
    'ii',
    [$courseId, $docenteId]
);

if (!$curso) {
    set_flash('warning', 'El curso solicitado no esta asignado a tu usuario.');
    redirect('docentes/reportes.php');
}

$studentSql = '';
$studentJoinSql = '';
$historySql = '';
$studentTypes = '';
$studentParams = [];
$historyTypes = 'i';
$historyParams = [$courseId];

if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $studentJoinSql .= ' AND n.fecha >= ?';
    $historySql .= ' AND n.fecha >= ?';
    $studentTypes .= 's';
    $historyTypes .= 's';
    $studentParams[] = $fromDate;
    $historyParams[] = $fromDate;
}

if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $studentJoinSql .= ' AND n.fecha <= ?';
    $historySql .= ' AND n.fecha <= ?';
    $studentTypes .= 's';
    $historyTypes .= 's';
    $studentParams[] = $toDate;
    $historyParams[] = $toDate;
}

$studentTypes .= 'i';
$studentParams[] = $courseId;

if ($studentIdFilter > 0) {
    $studentSql .= ' AND e.id = ?';
    $historySql .= ' AND e.id = ?';
    $studentTypes .= 'i';
    $historyTypes .= 'i';
    $studentParams[] = $studentIdFilter;
    $historyParams[] = $studentIdFilter;
}

$students = db_all(
    $conn,
    "SELECT e.id, e.carne, e.nombre_completo, e.correo, e.grado, e.seccion,
            AVG(COALESCE(n.promedio, n.nota)) AS promedio,
            COUNT(n.id) AS notas_registradas
     FROM inscripciones i
     INNER JOIN estudiantes e ON e.id = i.estudiante_id
     LEFT JOIN notas n ON n.estudiante_id = e.id AND n.curso_id = i.curso_id {$studentJoinSql}
     WHERE i.curso_id = ? AND i.estado = \"activo\" {$studentSql}
     GROUP BY e.id, e.carne, e.nombre_completo, e.correo, e.grado, e.seccion
     ORDER BY e.nombre_completo",
    $studentTypes,
    $studentParams
);

$history = db_all(
    $conn,
    "SELECT e.id AS estudiante_id, e.carne, e.nombre_completo,
            COALESCE(n.actividad, n.unidad) AS unidad,
            COALESCE(n.promedio, n.nota) AS nota,
            n.fecha
     FROM notas n
     INNER JOIN estudiantes e ON e.id = n.estudiante_id
     WHERE n.curso_id = ? {$historySql}
     ORDER BY e.nombre_completo, n.fecha DESC",
    $historyTypes,
    $historyParams
);

if ($type === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reporte_curso_' . $courseId . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Carne', 'Estudiante', 'Correo', 'Promedio', 'Estado academico', 'Notas registradas']);
    foreach ($students as $student) {
        $average = $student['promedio'] !== null ? (float) $student['promedio'] : null;
        fputcsv($output, [
            student_code((int) $student['id'], $student['carne'] ?? null),
            $student['nombre_completo'],
            $student['correo'],
            $average === null ? 'Pendiente' : number_format($average, 2),
            academic_status($average),
            (int) $student['notas_registradas'],
        ]);
    }
    fclose($output);
    exit;
}

$reportTitle = [
    'pdf' => 'Reporte general del curso',
    'historial' => 'Historial academico',
    'rendimiento' => 'Rendimiento academico',
][$type];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($reportTitle) ?> | <?= h($curso['nombre_curso']) ?></title>
    <style>
        :root {
            --ink: #0f172a;
            --muted: #64748b;
            --line: #dbe4ef;
            --primary: #2563eb;
            --accent: #0f766e;
        }

        * {
            box-sizing: border-box;
            letter-spacing: 0;
        }

        body {
            margin: 0;
            background: #eef3f8;
            color: var(--ink);
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .actions {
            width: min(100%, 980px);
            margin: 22px auto;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .actions a,
        .actions button {
            border: 1px solid var(--line);
            border-radius: 8px;
            background: #fff;
            color: var(--ink);
            cursor: pointer;
            font: inherit;
            font-weight: 700;
            padding: 10px 14px;
            text-decoration: none;
        }

        .actions button {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .sheet {
            width: min(100%, 980px);
            margin: 0 auto 30px;
            background: #fff;
            border-radius: 8px;
            padding: 34px;
        }

        .kicker {
            color: var(--accent);
            display: block;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
        }

        h1 {
            margin: 6px 0;
            font-size: 28px;
        }

        .meta {
            color: var(--muted);
            margin: 0 0 22px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th,
        td {
            border-bottom: 1px solid var(--line);
            padding: 10px;
            text-align: left;
        }

        th {
            color: var(--muted);
            font-size: 12px;
            text-transform: uppercase;
        }

        @media print {
            body {
                background: #fff;
            }

            .actions {
                display: none;
            }

            .sheet {
                width: 100%;
                margin: 0;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="<?= h(url('docentes/curso.php?id=' . $courseId . '&tab=reportes')) ?>">Volver</a>
        <button type="button" onclick="window.print()">Imprimir / PDF</button>
    </div>

    <main class="sheet">
        <span class="kicker">PREU Control Estudiantil</span>
        <h1><?= h($reportTitle) ?></h1>
        <p class="meta">
            <?= h($curso['nombre_curso']) ?> &middot; <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?> &middot;
            Ciclo <?= h($curso['ciclo_escolar']) ?> &middot; Docente: <?= h($curso['docente'] ?? 'Sin asignar') ?>
        </p>

        <?php if ($type === 'historial'): ?>
            <table>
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
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td><?= h(student_code((int) $row['estudiante_id'], $row['carne'] ?? null)) ?></td>
                            <td><?= h($row['nombre_completo']) ?></td>
                            <td><?= h($row['unidad']) ?></td>
                            <td><?= h(number_format((float) $row['nota'], 2)) ?></td>
                            <td><?= h(format_date($row['fecha'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Carne</th>
                        <th>Estudiante</th>
                        <th>Correo</th>
                        <th>Promedio</th>
                        <th>Estado academico</th>
                        <th>Notas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <?php $average = $student['promedio'] !== null ? (float) $student['promedio'] : null; ?>
                        <tr>
                            <td><?= h(student_code((int) $student['id'], $student['carne'] ?? null)) ?></td>
                            <td><?= h($student['nombre_completo']) ?></td>
                            <td><?= h($student['correo']) ?></td>
                            <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                            <td><?= h(academic_status($average)) ?></td>
                            <td><?= (int) $student['notas_registradas'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
