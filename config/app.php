<?php
date_default_timezone_set('America/Guatemala');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'PREU Control Estudiantil');
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

function app_base_url(): string
{
    static $baseUrl = null;

    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptDir = rtrim($scriptDir, '/');

    $baseDir = preg_replace('#/(admin|auth|docentes|estudiantes|includes|config|database|assets|asistencias|cursos)(?:/.*)?$#', '', $scriptDir);

    if ($baseDir === '/' || $baseDir === '.' || $baseDir === '\\') {
        $baseDir = '';
    }

    $baseUrl = rtrim($baseDir, '/') . '/';
    return $baseUrl;
}

function url(string $path = ''): string
{
    return app_base_url() . ltrim($path, '/');
}
