<?php
// Conexion MySQL para XAMPP usando mysqli.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$Servidor = "localhost";
$Usuario = "root";
$password = "";
$BaseDeDatos = "preu_asistencias_2026";

// Crear conexion
try {
    $conn = new mysqli($Servidor, $Usuario, $password, $BaseDeDatos);
} catch (mysqli_sql_exception $e) {
    die("Conexion fallida: " . $e->getMessage());
}

$conn->set_charset("utf8mb4");

// Si abres este archivo directamente en el navegador, sirve como prueba rapida.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'conexion.php') {
    echo "Conexion exitosa";
}
