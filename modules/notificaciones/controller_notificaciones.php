<?php
// modules/notificaciones/controller_notificaciones.php
// Endpoint JSON usado por la campana de notificaciones global (polling en tiempo real)
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_notificaciones.php';

$accion = $_GET['accion'] ?? '';

switch ($accion) {
    case 'obtener_notificaciones':
        header('Content-Type: application/json');
        // Mismo permiso que la vista y la campana: si el rol no ve vencimientos, el refresco cada
        // 15 s tampoco se los puede devolver (si no, reaparecerían solos en la campana).
        echo json_encode(tienePermiso('notificaciones_vencimiento') ? obtenerNotificacionesVencimiento($pdo) : []);
        exit();

    // Notificaciones dirigidas al usuario logueado (ej. asignaciones), a diferencia de las
    // de vencimiento de arriba, que son ambientales y no tienen un destinatario específico
    case 'obtener_notificaciones_personales':
        header('Content-Type: application/json');
        echo json_encode(obtenerNotificacionesPersonales($pdo, $_SESSION['usuario_id'] ?? 0));
        exit();

    case 'marcar_leida':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            validarCSRF();
            header('Content-Type: application/json');
            $idNotificacion = $_POST['id_notificacion'] ?? null;
            if (empty($idNotificacion)) {
                echo json_encode(['exito' => false]);
                exit();
            }
            $resultado = marcarNotificacionLeida($pdo, $idNotificacion, $_SESSION['usuario_id'] ?? 0);
            echo json_encode(['exito' => (bool) $resultado]);
            exit();
        }
        http_response_code(405);
        exit();

    default:
        http_response_code(404);
        exit();
}
