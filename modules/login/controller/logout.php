<?php
// modules/login/controller/logout.php

// 0. Cargar la configuración para tener acceso a BASE_URL
require_once __DIR__ . '/../../../config/config.php';

// 1. Iniciar o reanudar la sesión actual
session_start();

// 1. Vaciar todas las variables almacenadas en $_SESSION
$_SESSION = array();

// 2. Borrar la cookie de la sesión del navegador
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}
// 2. Liberar todas las variables de sesión registradas (limpia los datos)
session_unset();

// 3. Destruir la sesión por completo en el servidor
session_destroy();

// 4. Cabeceras anti-caché
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// 5. Redirigir al login usando BASE_URL
header("Location: " . BASE_URL . "/public/login.php");
exit();

?>