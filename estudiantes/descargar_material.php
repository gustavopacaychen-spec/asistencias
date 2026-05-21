<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['estudiante']);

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

$estudianteId = get_logged_estudiante_id($conn);
$materialId = (int) ($_GET['id'] ?? 0);

if (!$estudianteId || $materialId <= 0) {
    set_flash('warning', 'Material no disponible.');
    redirect('estudiantes/cursos.php');
}

$material = db_one(
    $conn,
    'SELECT m.*
     FROM materiales_curso m
     INNER JOIN inscripciones i ON i.curso_id = m.curso_id
     WHERE m.id = ? AND i.estudiante_id = ? AND i.estado = "activo"',
    'ii',
    [$materialId, $estudianteId]
);

if (!$material) {
    set_flash('warning', 'No tienes acceso a ese material.');
    redirect('estudiantes/cursos.php');
}

$baseDir = realpath(__DIR__ . '/../assets/uploads/materiales');
$filePath = realpath(__DIR__ . '/../' . $material['archivo_ruta']);

if (!$baseDir || !$filePath || !str_starts_with($filePath, $baseDir) || !is_file($filePath)) {
    set_flash('danger', 'El archivo del material no existe.');
    redirect('estudiantes/curso.php?id=' . (int) $material['curso_id'] . '&tab=materiales');
}

$downloadName = basename((string) $material['archivo_nombre']);
$mime = $material['archivo_tipo'] ?: 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
