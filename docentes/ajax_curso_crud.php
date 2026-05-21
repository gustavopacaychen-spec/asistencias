<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

ensure_db_column($conn, 'notas', 'actividad', 'VARCHAR(120) NULL AFTER `unidad`');
ensure_db_column($conn, 'notas', 'parcial', 'DECIMAL(5,2) NULL AFTER `actividad`');
ensure_db_column($conn, 'notas', 'examen', 'DECIMAL(5,2) NULL AFTER `parcial`');
ensure_db_column($conn, 'notas', 'promedio', 'DECIMAL(5,2) NULL AFTER `examen`');

header('Content-Type: application/json; charset=utf-8');

function json_ok(array $payload = []): void
{
    echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_fail(string $message, int $code = 422): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function require_teacher_course(mysqli $conn, int $courseId, int $teacherId): array
{
    $course = db_one(
        $conn,
        'SELECT id FROM cursos WHERE id = ? AND docente_id = ? AND estado = "activo"',
        'ii',
        [$courseId, $teacherId]
    );

    if (!$course) {
        json_fail('El curso no esta asignado a tu usuario.', 403);
    }

    return $course;
}

function require_enrolled_student(mysqli $conn, int $courseId, int $studentId): void
{
    $enrolled = db_one(
        $conn,
        'SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estudiante_id = ? AND estado = "activo"',
        'ii',
        [$courseId, $studentId]
    );

    if (!$enrolled) {
        json_fail('El estudiante no pertenece a este curso.', 403);
    }
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        json_fail('Metodo no permitido.', 405);
    }

    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        json_fail('La solicitud no es valida.', 403);
    }

    $teacherId = get_logged_docente_id($conn);
    $courseId = (int) ($_POST['curso_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if (!$teacherId || $courseId <= 0) {
        json_fail('Curso o docente invalido.');
    }

    require_teacher_course($conn, $courseId, $teacherId);

    if ($action === 'update_student') {
        json_fail('Los docentes solo pueden ver estudiantes asignados. La gestion de estudiantes corresponde al administrador.', 403);
    }

    if ($action === 'delete_student') {
        json_fail('Los docentes no pueden quitar estudiantes de cursos. Las inscripciones se sincronizan automaticamente desde administracion.', 403);
    }

    if ($action === 'save_grade') {
        $gradeId = (int) ($_POST['nota_id'] ?? 0);
        $studentId = (int) ($_POST['estudiante_id'] ?? 0);
        require_enrolled_student($conn, $courseId, $studentId);

        $activity = trim($_POST['actividad'] ?? '');
        $partial = $_POST['parcial'] ?? '';
        $exam = $_POST['examen'] ?? '';
        $date = $_POST['fecha'] ?: date('Y-m-d');
        $notes = trim($_POST['observaciones'] ?? '');
        if ($activity === '' || !is_numeric($partial) || !is_numeric($exam) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_fail('Completa actividad, parcial, examen y fecha valida.');
        }

        $partial = (float) $partial;
        $exam = (float) $exam;
        if ($partial < 0 || $partial > 100 || $exam < 0 || $exam > 100) {
            json_fail('Las notas deben estar entre 0 y 100.');
        }
        $average = round(($partial + $exam) / 2, 2);

        if ($gradeId > 0) {
            $existing = db_one(
                $conn,
                'SELECT id FROM notas WHERE id = ? AND curso_id = ?',
                'ii',
                [$gradeId, $courseId]
            );
            if (!$existing) {
                json_fail('La nota no pertenece a este curso.', 403);
            }

            db_exec(
                $conn,
                'UPDATE notas
                 SET estudiante_id = ?, unidad = ?, actividad = ?, parcial = ?, examen = ?, promedio = ?, nota = ?, fecha = ?, observaciones = ?, registrado_por = ?
                 WHERE id = ? AND curso_id = ?',
                'issddddssiii',
                [$studentId, $activity, $activity, $partial, $exam, $average, $average, $date, $notes, $teacherId, $gradeId, $courseId]
            );
            json_ok();
        }

        db_exec(
            $conn,
            'INSERT INTO notas (estudiante_id, curso_id, unidad, actividad, parcial, examen, promedio, nota, fecha, observaciones, registrado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                actividad = VALUES(actividad),
                parcial = VALUES(parcial),
                examen = VALUES(examen),
                promedio = VALUES(promedio),
                nota = VALUES(nota),
                fecha = VALUES(fecha),
                observaciones = VALUES(observaciones),
                registrado_por = VALUES(registrado_por)',
            'iissddddssi',
            [$studentId, $courseId, $activity, $activity, $partial, $exam, $average, $average, $date, $notes, $teacherId]
        );
        json_ok();
    }

    if ($action === 'delete_grade') {
        $gradeId = (int) ($_POST['id'] ?? 0);
        db_exec($conn, 'DELETE FROM notas WHERE id = ? AND curso_id = ?', 'ii', [$gradeId, $courseId]);
        json_ok();
    }

    if ($action === 'save_attendance_batch') {
        $date = $_POST['fecha'] ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_fail('Fecha invalida.');
        }

        $validStates = ['Presente', 'Ausente', 'Tarde', 'Justificado'];
        foreach (($_POST['estado'] ?? []) as $studentId => $state) {
            $studentId = (int) $studentId;
            require_enrolled_student($conn, $courseId, $studentId);
            $state = in_array($state, $validStates, true) ? $state : 'Presente';

            db_exec(
                $conn,
                'INSERT INTO asistencias (estudiante_id, curso_id, fecha, estado_asistencia, observaciones, registrado_por)
                 VALUES (?, ?, ?, ?, "", ?)
                 ON DUPLICATE KEY UPDATE
                    estado_asistencia = VALUES(estado_asistencia),
                    registrado_por = VALUES(registrado_por)',
                'iissi',
                [$studentId, $courseId, $date, $state, $teacherId]
            );
        }
        json_ok();
    }

    if ($action === 'delete_attendance') {
        $attendanceId = (int) ($_POST['id'] ?? 0);
        db_exec($conn, 'DELETE FROM asistencias WHERE id = ? AND curso_id = ?', 'ii', [$attendanceId, $courseId]);
        json_ok();
    }

    if ($action === 'save_bulletin' || $action === 'generate_bulletins') {
        $userId = (int) ($_SESSION['usuario']['id'] ?? 0);
        $targetStudent = $action === 'save_bulletin' ? (int) ($_POST['estudiante_id'] ?? 0) : 0;
        $students = db_all(
            $conn,
            'SELECT e.id,
                    AVG(COALESCE(n.promedio, n.nota)) AS promedio,
                    att.asistencia_porcentaje
             FROM inscripciones i
             INNER JOIN estudiantes e ON e.id = i.estudiante_id
             LEFT JOIN notas n ON n.estudiante_id = e.id AND n.curso_id = i.curso_id
             LEFT JOIN (
                SELECT estudiante_id,
                       ROUND(SUM(estado_asistencia IN ("Presente", "Tarde", "Justificado")) * 100 / COUNT(*), 1) AS asistencia_porcentaje
                FROM asistencias
                WHERE curso_id = ?
                GROUP BY estudiante_id
             ) att ON att.estudiante_id = e.id
             WHERE i.curso_id = ? AND i.estado = "activo" AND (? = 0 OR e.id = ?)
             GROUP BY e.id, att.asistencia_porcentaje',
            'iiii',
            [$courseId, $courseId, $targetStudent, $targetStudent]
        );

        foreach ($students as $student) {
            $average = $student['promedio'] !== null ? round((float) $student['promedio'], 2) : null;
            $attendance = $student['asistencia_porcentaje'] !== null ? round((float) $student['asistencia_porcentaje'], 2) : null;
            $approved = $average !== null && $average >= 60 ? 1 : 0;
            $failed = $average !== null && $average < 60 ? 1 : 0;
            $observations = $action === 'save_bulletin'
                ? trim($_POST['observaciones'] ?? '')
                : ($approved ? 'Rendimiento satisfactorio.' : 'Requiere seguimiento academico.');

            db_exec(
                $conn,
                'INSERT INTO boletines (estudiante_id, curso_id, promedio_general, asistencia_porcentaje, cursos_aprobados, cursos_reprobados, observaciones, generado_por)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    promedio_general = VALUES(promedio_general),
                    asistencia_porcentaje = VALUES(asistencia_porcentaje),
                    cursos_aprobados = VALUES(cursos_aprobados),
                    cursos_reprobados = VALUES(cursos_reprobados),
                    observaciones = VALUES(observaciones),
                    generado_por = VALUES(generado_por)',
                'iiddiisi',
                [(int) $student['id'], $courseId, $average, $attendance, $approved, $failed, $observations, $userId]
            );
        }

        json_ok();
    }

    json_fail('Accion no reconocida.');
} catch (Throwable $e) {
    json_fail($e->getMessage());
}
