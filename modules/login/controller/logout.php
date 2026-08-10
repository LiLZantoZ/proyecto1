<?php
// modules/login/controller/logout.php

// 0. Cargar la configuración para tener acceso a BASE_URL
require_once __DIR__ . '/../../../config/config.php';

// 1. Iniciar o reanudar la sesión actual
session_start();

// 1. Destruir la sesión por completo (variables, cookie y datos en el servidor)
destruirSesionActual();

// 2. Cabeceras anti-caché
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// 3. Redirigir al login usando BASE_URL. Si el cierre lo disparó el temporizador de
// inactividad del navegador, se manda directo al formulario de credenciales con el
// mensaje explicativo, en vez de la pantalla de selección de rol.
if (($_GET['motivo'] ?? '') === 'inactividad') {
    header("Location: " . BASE_URL . "/modules/login/auth.php?error=inactividad");
} else {
    header("Location: " . BASE_URL . "/public/login.php");
}
exit();

?>