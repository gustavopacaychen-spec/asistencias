<?php
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
}

session_unset();
session_destroy();
session_start();
set_flash('success', 'Sesion cerrada correctamente.');
redirect('auth/login.php');
