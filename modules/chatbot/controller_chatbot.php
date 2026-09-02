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

    // ── Menú de acciones ────────────────────────────────────────────────────
    // Las escrituras NO pasan por la IA: el widget pide acá la lista que el rol puede ejecutar
    // y después manda el formulario a 'ejecutar_accion'. Sin llamadas a la API, sin que el
    // modelo tenga que adivinar datos, y sin que pueda declarar como hecho algo que falló.
    case 'acciones':
        require_once __DIR__ . '/acciones_chatbot.php';
        echo json_encode(['acciones' => chatbotAccionesDisponibles()], JSON_UNESCAPED_UNICODE);
        break;

    case 'ejecutar_accion':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Método no permitido']);
            exit;
        }
        require_once __DIR__ . '/acciones_chatbot.php';

        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $accionSolicitada = (string) ($input['accion_nombre'] ?? '');
        $datos  = is_array($input['datos'] ?? null) ? $input['datos'] : [];

        $resultado = chatbotEjecutarAccion($pdo, $accionSolicitada, $datos);

        // La acción queda en la conversación como un mensaje más, para que el historial refleje
        // lo que pasó de verdad y el modelo lo vea en preguntas posteriores.
        $etiquetas = chatbotCatalogoAcciones()[$accionSolicitada]['etiqueta'] ?? $accionSolicitada;
        chatbotGuardarMensaje($pdo, $_SESSION['usuario_id'], 'user', "[Acción] {$etiquetas}");
        chatbotGuardarMensaje($pdo, $_SESSION['usuario_id'], 'assistant', $resultado['mensaje']);

        // Trazabilidad: una escritura hecha desde el chat tiene que dejar el mismo rastro que
        // una hecha desde su pantalla. Si no, el historial de actividad miente por omisión.
        if ($resultado['exito']) {
            require_once __DIR__ . '/../../config/helper_actividades.php';
            registrarActividad($pdo, $_SESSION['usuario_id'], 'Chatbot',
                "Ejecutó «{$etiquetas}» desde el asistente", $resultado['mensaje']);
        }

        echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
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
