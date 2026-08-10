<?php
// PROYECTO_BOGEDA/config/auth_guard.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cargar la configuración para tener acceso a BASE_URL
require_once __DIR__ . '/config.php';

// 1. Evita que el navegador guarde en memoria Caché las páginas protegidas
header("Cache-Control: no-cache, no-store, must-revalidate"); // HTTP 1.1
header("Pragma: no-cache");                                // HTTP 1.0
header("Expires: 0");                                      // Proxies

// 2. Si NO existe la variable de sesión, expulsa al usuario al login
if (!isset($_SESSION['usuario_id'])) {
    header("Location: " . BASE_URL . "/public/login.php?error=no_session");
    exit();
}

// 3. Si la sesión existe pero lleva más de TIEMPO_INACTIVIDAD_SEGUNDOS sin actividad,
// se destruye por completo y se expulsa al login con un mensaje explicativo
if (!sesionUsuarioActiva()) {
    header("Location: " . BASE_URL . "/modules/login/auth.php?error=inactividad");
    exit();
}
?>