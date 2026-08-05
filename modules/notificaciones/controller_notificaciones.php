<?php
// modules/notificaciones/controller_notificaciones.php
// Endpoint JSON usado por la campana de notificaciones global (polling en tiempo real)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/model_notificaciones.php';

$accion = $_GET['accion'] ?? '';

switch ($accion) {
    case 'obtener_notificaciones':
        header('Content-Type: application/json');
        echo json_encode(obtenerNotificacionesVencimiento($pdo));
        exit();

    default:
        http_response_code(404);
        exit();
}
