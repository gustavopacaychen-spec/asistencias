<?php
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect_by_role($_SESSION['usuario']['rol'] ?? null);
}

redirect('auth/login.php');
