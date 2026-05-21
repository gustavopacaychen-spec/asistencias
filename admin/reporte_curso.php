<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

$courseId = (int) ($_GET['curso_id'] ?? 0);
$type = $_GET['tipo'] ?? 'pdf';
$studentFilter = (int) ($_GET['estudiante_id'] ?? 0);
$allowedTypes = ['pdf', 'excel', 'historial', 'rendimiento', 'boletin'];

if (!in_array($type, $allowedTypes, true)) {
    set_flash('warning', 'No se pudo generar el reporte solicitado.');
    redirect('admin/cursos.php');
}

$curso = db_one(
    $conn,
    'SELECT c.*, d.nombre_completo AS docente
     FROM cursos c
     LEFT JOIN docentes d ON d.id = c.docente_id
     WHERE c.id = ?',
    'i',
    [$courseId]
);

if (!$curso) {
    set_flash('warning', 'El curso solicitado no existe.');
    redirect('admin/cursos.php');
}

$students = db_all(
    $conn,
    'SELECT e.id, e.carne, e.nombre_completo, e.correo, e.grado, e.seccion,
            AVG(n.nota) AS promedio,
            COUNT(n.id) AS notas_registradas
     FROM inscripciones i
     INNER JOIN estudiantes e ON e.id = i.estudiante_id
     LEFT JOIN notas n ON n.estudiante_id = e.id AND n.curso_id = i.curso_id
     WHERE i.curso_id = ? AND i.estado = "activo"
     GROUP BY e.id, e.carne, e.nombre_completo, e.correo, e.grado, e.seccion
     ORDER BY e.nombre_completo',
    'i',
    [$courseId]
);

if ($studentFilter > 0) {
    $students = array_values(array_filter(
        $students,
        static fn(array $student): bool => (int) $student['id'] === $studentFilter
    ));
}

$attendanceRows = db_all(
    $conn,
    "SELECT estudiante_id,
            COUNT(*) AS total,
            COALESCE(SUM(estado_asistencia IN ('Presente', 'Tarde', 'Justificado')), 0) AS favorables
     FROM asistencias
     WHERE curso_id = ?
     GROUP BY estudiante_id",
    'i',
    [$courseId]
);
$attendance = [];
foreach ($attendanceRows as $row) {
    $total = (int) $row['total'];
    $attendance[(int) $row['estudiante_id']] = $total > 0
        ? round((int) $row['favorables'] * 100 / $total, 1)
        : null;
}

$courseCountsRows = db_all(
    $conn,
    "SELECT resumen.estudiante_id,
            COALESCE(SUM(CASE WHEN resumen.promedio >= 60 THEN 1 ELSE 0 END), 0) AS aprobados,
            COALESCE(SUM(CASE WHEN resumen.promedio < 60 THEN 1 ELSE 0 END), 0) AS reprobados
     FROM (
        SELECT i.estudiante_id, c.id AS curso_id, AVG(n.nota) AS promedio
        FROM inscripciones i
        INNER JOIN cursos c ON c.id = i.curso_id
        LEFT JOIN notas n ON n.curso_id = c.id AND n.estudiante_id = i.estudiante_id
        WHERE i.estado = 'activo'
          AND c.ciclo_escolar = ?
          AND i.estudiante_id IN (
              SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estado = 'activo'
          )
        GROUP BY i.estudiante_id, c.id
        HAVING promedio IS NOT NULL
     ) resumen
     GROUP BY resumen.estudiante_id",
    'si',
    [$curso['ciclo_escolar'], $courseId]
);
$courseCounts = [];
foreach ($courseCountsRows as $row) {
    $courseCounts[(int) $row['estudiante_id']] = [
        'aprobados' => (int) $row['aprobados'],
        'reprobados' => (int) $row['reprobados'],
    ];
}

$bulletinRows = db_all($conn, 'SELECT estudiante_id, observaciones FROM boletines WHERE curso_id = ?', 'i', [$courseId]);
$bulletins = [];
foreach ($bulletinRows as $row) {
    $bulletins[(int) $row['estudiante_id']] = $row['observaciones'] ?? '';
}

$history = db_all(
    $conn,
    'SELECT e.id AS estudiante_id, e.carne, e.nombre_completo, n.unidad, n.nota, n.fecha
     FROM notas n
     INNER JOIN estudiantes e ON e.id = n.estudiante_id
     WHERE n.curso_id = ?
     ORDER BY e.nombre_completo, FIELD(n.unidad, "Unidad 1", "Unidad 2", "Unidad 3", "Unidad 4")',
    'i',
    [$courseId]
);

if ($type === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="admin_reporte_curso_' . $courseId . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Carne', 'Estudiante', 'Correo', 'Promedio', 'Asistencia', 'Estado academico', 'Notas registradas']);
    foreach ($students as $student) {
        $average = $student['promedio'] !== null ? (float) $student['promedio'] : null;
        $studentId = (int) $student['id'];
        fputcsv($output, [
            student_code($studentId, $student['carne'] ?? null),
            $student['nombre_completo'],
            $student['correo'],
            $average === null ? 'Pendiente' : number_format($average, 2),
            isset($attendance[$studentId]) ? $attendance[$studentId] . '%' : 'Sin registros',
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
    'boletin' => $studentFilter > 0 ? 'Boletin academico individual' : 'Boletin academico del curso',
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
            --danger: #dc2626;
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
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin: 22px auto;
            width: min(100%, 1040px);
        }

        .actions a,
        .actions button {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 8px;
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
            background: #fff;
            border-radius: 8px;
            margin: 0 auto 30px;
            padding: 34px;
            width: min(100%, 1040px);
        }

        .kicker {
            color: var(--accent);
            display: block;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
        }

        h1 {
            font-size: 28px;
            margin: 6px 0;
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
            vertical-align: top;
        }

        th {
            color: var(--muted);
            font-size: 12px;
            text-transform: uppercase;
        }

        .success {
            color: var(--accent);
            font-weight: 800;
        }

        .danger {
            color: var(--danger);
            font-weight: 800;
        }

        @media print {
            body {
                background: #fff;
            }

            .actions {
                display: none;
            }

            .sheet {
                margin: 0;
                padding: 0;
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="<?= h(url('admin/curso.php?id=' . $courseId . '&tab=reportes')) ?>">Volver</a>
        <button type="button" onclick="window.print()">Imprimir / PDF</button>
    </div>

    <main class="sheet">
        <span class="kicker">PREU Control Estudiantil</span>
        <h1><?= h($reportTitle) ?></h1>
        <p class="meta">
            <?= h($curso['nombre_curso']) ?> &middot; <?= h($curso['grado']) ?> <?= h($curso['seccion']) ?> &middot;
            <?= h(academic_career_display($curso['nivel_escolar'], $curso['carrera'])) ?> &middot;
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
        <?php elseif ($type === 'boletin'): ?>
            <table>
                <thead>
                    <tr>
                        <th>Carne</th>
                        <th>Estudiante</th>
                        <th>Promedio</th>
                        <th>Asistencia</th>
                        <th>Aprobados</th>
                        <th>Reprobados</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <?php
                        $studentId = (int) $student['id'];
                        $average = $student['promedio'] !== null ? (float) $student['promedio'] : null;
                        $counts = $courseCounts[$studentId] ?? ['aprobados' => 0, 'reprobados' => 0];
                        ?>
                        <tr>
                            <td><?= h(student_code($studentId, $student['carne'] ?? null)) ?></td>
                            <td><?= h($student['nombre_completo']) ?></td>
                            <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                            <td><?= isset($attendance[$studentId]) ? h((string) $attendance[$studentId]) . '%' : 'Sin registros' ?></td>
                            <td class="success"><?= (int) $counts['aprobados'] ?></td>
                            <td class="danger"><?= (int) $counts['reprobados'] ?></td>
                            <td><?= h($bulletins[$studentId] ?? '') ?></td>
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
                        <th>Asistencia</th>
                        <th>Estado academico</th>
                        <th>Notas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <?php
                        $studentId = (int) $student['id'];
                        $average = $student['promedio'] !== null ? (float) $student['promedio'] : null;
                        $status = academic_status($average);
                        ?>
                        <tr>
                            <td><?= h(student_code($studentId, $student['carne'] ?? null)) ?></td>
                            <td><?= h($student['nombre_completo']) ?></td>
                            <td><?= h($student['correo']) ?></td>
                            <td><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></td>
                            <td><?= isset($attendance[$studentId]) ? h((string) $attendance[$studentId]) . '%' : 'Sin registros' ?></td>
                            <td class="<?= $status === 'Aprobado' ? 'success' : ($status === 'Reprobado' ? 'danger' : '') ?>"><?= h($status) ?></td>
                            <td><?= (int) $student['notas_registradas'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
