<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/model_chatbot.php';

header('Content-Type: application/json; charset=utf-8');

// Una consulta puede encadenar varias llamadas a la IA y esperas por el límite
// de tokens por minuto del plan gratis, así que puede pasar del minuto.
// No se deja al valor por defecto del servidor (30s en muchos hostings).
set_time_limit(150);

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

// Mismo criterio que el resto del sistema: todo lo que escribe valida CSRF. Acá el token no
// llega por $_POST sino dentro del JSON que manda el widget, y tokenCSRFRecibido() ya lo busca
// ahí (ver config/csrf.php). 'historial' queda fuera porque es una lectura por GET.
//
// La cookie de sesión es SameSite=Strict, así que un sitio ajeno hoy no llegaría hasta acá de
// todos modos — pero eso es una defensa del navegador, no del sistema, y este era el único
// controlador que la tenía como única defensa.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
}

switch ($accion) {
    case 'enviar':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Método no permitido']);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        $mensaje = trim($input['mensaje'] ?? '');

        if ($mensaje === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Mensaje vacío']);
            exit;
        }

        if (mb_strlen($mensaje) > 2000) {
            http_response_code(400);
            echo json_encode(['error' => 'Mensaje demasiado largo (máximo 2000 caracteres)']);
            exit;
        }

        $idUsuario    = $_SESSION['usuario_id'];
        $nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
        // La clave de sesión es 'nombre_rol' — la fija UsuarioController.php al iniciar sesión.
        // Antes decía 'usuario_rol_nombre', que no existe: el bot recibía siempre "Sin rol".
        $rolUsuario    = $_SESSION['nombre_rol'] ?? 'Sin rol';

        chatbotGuardarMensaje($pdo, $idUsuario, 'user', $mensaje);

        $historial = chatbotObtenerHistorial($pdo, $idUsuario);

        $respuestaIA = chatbotEnviarMensajeIA($pdo, $mensaje, $historial, $nombreUsuario, $rolUsuario);

        if ($respuestaIA !== null) {
            chatbotGuardarMensaje($pdo, $idUsuario, 'assistant', $respuestaIA);
        }

        echo json_encode([
            'respuesta' => $respuestaIA ?? 'Sin respuesta',
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'historial':
        $idUsuario = $_SESSION['usuario_id'];
        $historial = chatbotObtenerHistorial($pdo, $idUsuario);
        echo json_encode(['mensajes' => $historial], JSON_UNESCAPED_UNICODE);
        break;

    case 'limpiar':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Método no permitido']);
            exit;
        }
        $idUsuario = $_SESSION['usuario_id'];
        chatbotLimpiarHistorial($pdo, $idUsuario);
        echo json_encode(['ok' => true]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Acción no reconocida']);
}
