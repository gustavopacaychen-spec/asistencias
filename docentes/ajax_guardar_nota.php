<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['docente']);
ensure_academic_schema($conn);

header('Content-Type: application/json; charset=utf-8');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        throw new RuntimeException('Metodo no permitido.');
    }

    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        throw new RuntimeException('La solicitud no es valida.');
    }

    $docenteId = get_logged_docente_id($conn);
    $courseId = (int) ($_POST['curso_id'] ?? 0);
    $studentId = (int) ($_POST['estudiante_id'] ?? 0);
    $unit = trim($_POST['unidad'] ?? '');
    $gradeValue = trim((string) ($_POST['nota'] ?? ''));
    $date = ($_POST['fecha'] ?? '') ?: date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new RuntimeException('Fecha invalida.');
    }

    if (!$docenteId || $courseId <= 0 || $studentId <= 0) {
        throw new RuntimeException('Curso o estudiante invalido.');
    }

    if (!in_array($unit, academic_grade_units(), true)) {
        throw new RuntimeException('Unidad invalida.');
    }

    $course = db_one(
        $conn,
        'SELECT id FROM cursos WHERE id = ? AND docente_id = ? AND estado = "activo"',
        'ii',
        [$courseId, $docenteId]
    );

    if (!$course) {
        throw new RuntimeException('El curso no esta asignado a tu usuario.');
    }

    $enrolled = db_one(
        $conn,
        'SELECT estudiante_id FROM inscripciones WHERE curso_id = ? AND estudiante_id = ? AND estado = "activo"',
        'ii',
        [$courseId, $studentId]
    );

    if (!$enrolled) {
        throw new RuntimeException('El estudiante no esta inscrito en este curso.');
    }

    if ($gradeValue === '') {
        delete_course_grade($conn, $studentId, $courseId, $unit);
    } else {
        if (!is_numeric($gradeValue)) {
            throw new RuntimeException('La nota debe ser numerica.');
        }

        $grade = (float) $gradeValue;
        if ($grade < 0 || $grade > 100) {
            throw new RuntimeException('La nota debe estar entre 0 y 100.');
        }

        save_course_grade($conn, $studentId, $courseId, $unit, $grade, $date, $docenteId);
    }

    $averageRow = db_one(
        $conn,
        'SELECT AVG(nota) AS promedio FROM notas WHERE curso_id = ? AND estudiante_id = ?',
        'ii',
        [$courseId, $studentId]
    );
    $average = $averageRow && $averageRow['promedio'] !== null ? (float) $averageRow['promedio'] : null;
    $status = academic_status($average);

    echo json_encode([
        'ok' => true,
        'promedio' => $average === null ? null : round($average, 2),
        'promedio_texto' => $average === null ? 'Pendiente' : number_format($average, 2),
        'estado' => $status,
        'estado_clase' => $status === 'Aprobado' ? 'success' : ($status === 'Reprobado' ? 'danger' : 'muted'),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (http_response_code() < 400) {
        http_response_code(422);
    }

    echo json_encode([
        'ok' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
