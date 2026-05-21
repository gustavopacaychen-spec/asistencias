<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

header('Content-Type: application/json; charset=utf-8');

$catalog = academic_catalog_from_db($conn);
$levelName = trim($_GET['nivel'] ?? '');

if ($levelName === '' || !isset($catalog['levels'][$levelName])) {
    echo json_encode([
        'levels' => array_keys($catalog['levels']),
        'grades' => [],
        'careers' => [],
        'sections' => $catalog['sections'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$level = $catalog['levels'][$levelName];

echo json_encode([
    'levels' => array_keys($catalog['levels']),
    'grades' => $level['grades'] ?? [],
    'careers' => array_keys($level['careers'] ?? []),
    'sections' => $catalog['sections'],
], JSON_UNESCAPED_UNICODE);
