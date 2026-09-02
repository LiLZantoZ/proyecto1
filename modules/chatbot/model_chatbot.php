<?php
require_once __DIR__ . '/../../config/config.php';

// chatbot_config.php lleva la clave de API, así que NO está en el repositorio (ver
// .gitignore). En una copia recién clonada el archivo no existe: en vez de una página
// en blanco por el fatal error del require, se avisa qué falta y cómo resolverlo.
if (!file_exists(__DIR__ . '/../../config/chatbot_config.php')) {
    define('CHATBOT_CONFIG_FALTANTE', true);
    define('CHATBOT_API_KEY', '');
    define('CHATBOT_API_URL', '');
    define('CHATBOT_MODELO', '');
    define('CHATBOT_LIMITE_HISTORIAL', 8);
} else {
    require_once __DIR__ . '/../../config/chatbot_config.php';
}
require_once __DIR__ . '/herramientas_chatbot.php';

function chatbotGuardarMensaje(PDO $pdo, int $idUsuario, string $rol, string $mensaje): int {
    $stmt = $pdo->prepare("
        INSERT INTO chatbot_mensajes (id_usuario, rol, mensaje)
        VALUES (:id_usuario, :rol, :mensaje)
    ");
    $stmt->execute([
        ':id_usuario' => $idUsuario,
        ':rol'        => $rol,
        ':mensaje'    => $mensaje,
    ]);
    return (int) $pdo->lastInsertId();
}

function chatbotObtenerHistorial(PDO $pdo, int $idUsuario, int $limite = CHATBOT_LIMITE_HISTORIAL): array {
    $stmt = $pdo->prepare("
        SELECT rol, mensaje, fecha
        FROM chatbot_mensajes
        WHERE id_usuario = :id_usuario
        ORDER BY fecha DESC, id_mensaje DESC
        LIMIT :limite
    ");
    $stmt->bindValue(':id_usuario', $idUsuario, PDO::PARAM_INT);
    $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
    $stmt->execute();
    $filas = $stmt->fetchAll();
    return array_reverse($filas);
}

function chatbotLimpiarHistorial(PDO $pdo, int $idUsuario): void {
    $stmt = $pdo->prepare("DELETE FROM chatbot_mensajes WHERE id_usuario = :id_usuario");
    $stmt->execute([':id_usuario' => $idUsuario]);
}

// Las instrucciones de NutriBot, en UNA sola función.
//
// Vive aparte porque hay dos proveedores posibles (el compatible con OpenAI y Anthropic, ver
// proveedor_anthropic.php) y cada uno manda el prompt en un sitio distinto de la petición. Si
// cada camino tuviera su copia, cualquier ajuste habría que hacerlo dos veces — y la mitad de
// este texto son reglas ganadas a fuerza de errores concretos del bot, no adornos.
function chatbotPromptSistema(string $nombreUsuario, string $rolUsuario): string {
    return <<<PROMPT
Eres NutriBot, asistente del sistema de bodega Nutrium Santos. Respondes en español, breve y profesional.
Usuario: {$nombreUsuario} (rol: {$rolUsuario}).

Usa las herramientas para consultar datos reales; nunca inventes información.

TÚ NO ESCRIBES EN LA BASE DE DATOS. Solo consultas.
Crear o editar productos, ubicar una estiba y retirarla se hacen desde el MENÚ DE ACCIONES: el
usuario escribe "/" en el chat, elige la acción y llena un formulario. Si te piden que hagas una
de esas cosas, respóndele exactamente eso: que escriba "/" y la haga desde ahí. No lo intentes
con otra herramienta ni describas cómo lo harías.

NUNCA declares que algo quedó guardado. Vos no guardás nada, así que no tenés forma de saberlo.
Si el usuario dice que ya hizo una acción, podés CONSULTAR para confirmarlo, y ahí sí informar lo
que devuelva la consulta.

Responde solo sobre bodega y logística. Sé conciso salvo que la respuesta requiera una lista.
Elige la herramienta más específica: llama pocas herramientas por respuesta, no todas las que existan.

PERMISOS: las herramientas que recibes ya están recortadas según el rol de este usuario.
Si te piden algo para lo que no tienes herramienta, responde que su rol no tiene acceso a esa
información y que lo consulte con un administrador. No inventes el dato ni uses otra herramienta
para rodear la restricción.
PROMPT;
}

function chatbotEnviarMensajeIA(PDO $pdo, string $mensajeUsuario, array $historial, string $nombreUsuario, string $rolUsuario): ?string {
    if (defined('CHATBOT_CONFIG_FALTANTE')) {
        return "Falta el archivo config/chatbot_config.php. Copiá config/chatbot_config.example.php con ese nombre y pegá la clave de API adentro.";
    }

    // Proveedor Anthropic (Claude): habla un formato de API distinto —bloques de contenido en vez
    // del formato de OpenAI— así que tiene su propio archivo y su propio bucle. Está DESACTIVADO
    // salvo que se ponga CHATBOT_PROVEEDOR = 'anthropic' en la configuración.
    if (defined('CHATBOT_PROVEEDOR') && CHATBOT_PROVEEDOR === 'anthropic') {
        require_once __DIR__ . '/proveedor_anthropic.php';
        return chatbotEnviarMensajeAnthropic($pdo, $mensajeUsuario, $historial, $nombreUsuario, $rolUsuario);
    }

    if (CHATBOT_API_KEY === '') {
        return "El chatbot no está configurado. El administrador debe agregar una clave de API en config/chatbot_config.php";
    }

    $sistemaPrompt = chatbotPromptSistema($nombreUsuario, $rolUsuario);

    $messages = [['role' => 'system', 'content' => $sistemaPrompt]];
    foreach ($historial as $msg) {
        $messages[] = ['role' => $msg['rol'], 'content' => $msg['mensaje']];
    }
    $messages[] = ['role' => 'user', 'content' => $mensajeUsuario];

    $tools = chatbotObtenerHerramientas();
    $maxIteraciones = 5;

    for ($i = 0; $i < $maxIteraciones; $i++) {
        $respuesta = _chatbotLlamarAPI($messages, $tools);
        if ($respuesta === null) return null;
        if (isset($respuesta['error'])) return $respuesta['error'];

        $choice  = $respuesta['choices'][0] ?? [];
        $message = $choice['message'] ?? [];

        if (!empty($message['tool_calls'])) {
            $messages[] = $message;

            foreach ($message['tool_calls'] as $tc) {
                $fnName = $tc['function']['name'] ?? '';
                $fnArgs = json_decode($tc['function']['arguments'] ?? '{}', true) ?: [];
                $resultado = herramientaEjecutar($pdo, $fnName, $fnArgs);

                // El resultado se queda en el historial de la conversación durante
                // todo el loop, así que un listado largo se cobra en cada iteración.
                if (mb_strlen($resultado) > 3000) {
                    $resultado = mb_substr($resultado, 0, 3000)
                        . "\n[...resultado recortado. Pide al usuario que acote la búsqueda si necesita ver más.]";
                }

                $messages[] = [
                    'role'         => 'tool',
                    'tool_call_id' => $tc['id'],
                    'content'      => $resultado,
                ];
            }
            continue;
        }

        return $message['content'] ?? 'No se recibió respuesta del modelo.';
    }

    return 'Se alcanzó el límite de iteraciones. Intenta reformular tu pregunta.';
}

function _chatbotLlamarAPI(array $messages, array $tools): ?array {
    $payload = [
        'model'       => CHATBOT_MODELO,
        'messages'    => $messages,
        // Groq cuenta max_tokens dentro del límite de 8.000 TPM del plan gratis,
        // así que un valor alto provoca 429 aunque la respuesta salga corta.
        'max_tokens'  => 700,
        'temperature' => 0.4,
    ];
    if ($tools) {
        $payload['tools'] = $tools;
        $payload['tool_choice'] = 'auto';
    }

    $maxIntentos = 4;

    for ($intento = 1; $intento <= $maxIntentos; $intento++) {
        $ch = curl_init(CHATBOT_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . CHATBOT_API_KEY,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT    => 60,
        ]);

        $resp     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("Chatbot cURL error: $error");
            return ['error' => 'Error de conexión con el servicio de IA. Intenta de nuevo.'];
        }

        if ($httpCode === 200) {
            return json_decode($resp, true);
        }

        // Errores que NO significan que algo esté mal escrito, sino que hay que volver a
        // intentar dentro de un rato:
        //   429 = se pasó del límite de peticiones o de tokens por minuto.
        //   503 = el modelo está saturado ("experiencing high demand"). Le pasa a los modelos
        //         de Gemini con el plan gratis, y se resuelve solo en segundos. Antes esto NO
        //         se reintentaba: la primera respuesta 503 llegaba al usuario como
        //         "El servicio de IA respondió con un error (código 503)" y la consulta se
        //         perdía, aunque un segundo intento hubiera funcionado.
        //   500/502/504 = fallos pasajeros del lado del proveedor.
        //
        // Cuando el proveedor dice cuánto esperar ("try again in 1.7s") se respeta; si no,
        // se usan 3 segundos. El margen crece en cada intento porque la ventana del límite es
        // deslizante: si varias consultas caen juntas hay que esperar más que lo sugerido.
        $reintentables = [429, 500, 502, 503, 504];

        // Un 429 por cupo DIARIO agotado no se reintenta NUNCA. Reintentar no solo es inútil
        // —el cupo no se repone hasta el otro día— sino que empeora las cosas: cada reintento
        // gasta otra petición del mismo cupo. Con el plan gratis de Gemini, que da 20 peticiones
        // por día y por modelo, cuatro reintentos se comen el 20% del día entero.
        $cupoDiarioAgotado = ($httpCode === 429) && _chatbotEsCupoDiario($resp);

        // Tampoco tiene sentido dormir más de lo que el usuario va a esperar del otro lado.
        $espera = _chatbotSegundosDeEspera($resp) * $intento;

        if (!$cupoDiarioAgotado && $espera <= 20.0
            && in_array($httpCode, $reintentables, true) && $intento < $maxIntentos) {
            usleep((int) ($espera * 1_000_000));
            continue;
        }

        error_log("Chatbot API HTTP $httpCode: $resp");

        if ($cupoDiarioAgotado) {
            return ['error' => 'Se agotó el cupo diario de consultas del servicio de IA (plan gratuito). '
                             . 'Vuelve a intentar mañana, o pídele a un administrador que cambie de modelo '
                             . 'o de plan en config/chatbot_config.php.'];
        }
        if ($httpCode === 429) {
            $cuando = $espera > 1 ? ' Volvé a intentar en ' . ceil($espera) . ' segundos.' : ' Espera unos segundos y vuelve a intentar.';
            return ['error' => 'El asistente está recibiendo muchas consultas en este momento.' . $cuando];
        }
        if (in_array($httpCode, $reintentables, true)) {
            return ['error' => 'El servicio de IA está saturado en este momento. Ya se reintentó varias veces sin suerte; espera un minuto y vuelve a preguntar.'];
        }
        if ($httpCode === 404) {
            // Pasa cuando Google retira un modelo: el nombre configurado deja de existir. El
            // mensaje del proveedor dice cuál usar en su lugar, y queda en el log.
            return ['error' => 'El modelo de IA configurado ya no existe. Un administrador debe correr «php scripts/probar_proveedor_chatbot.php» y actualizar CHATBOT_MODELO en config/chatbot_config.php.'];
        }
        return ['error' => "El servicio de IA respondió con un error (código $httpCode)."];
    }

    return ['error' => 'No se pudo contactar el servicio de IA. Intenta de nuevo.'];
}

/**
 * Cuántos segundos hay que esperar antes de reintentar, según lo que diga el propio proveedor.
 * Cada uno lo dice a su manera:
 *   · Groq   → en el texto: "Please try again in 967.5ms" / "in 1.7325s"
 *   · Gemini → en el texto: "Please retry in 51.8157s", y también estructurado en
 *              error.details[].retryDelay ("51s"), que es lo más fiable.
 * Devuelve un valor conservador si no lo encuentra en ninguna parte.
 */
function _chatbotSegundosDeEspera(string $resp): float {
    $data = json_decode($resp, true);

    // Gemini: el dato estructurado gana, porque no depende de cómo esté redactado el mensaje
    foreach ($data['error']['details'] ?? [] as $detalle) {
        if (isset($detalle['retryDelay']) && preg_match('/([\d.]+)s/', $detalle['retryDelay'], $m)) {
            return (float) $m[1] + 0.5;
        }
    }

    $mensaje = $data['error']['message'] ?? '';
    // "try again in" (Groq) o "retry in" (Gemini)
    if (preg_match('/(?:try again|retry) in ([\d.]+)\s*(ms|s)/i', $mensaje, $m)) {
        $valor = (float) $m[1];
        $segundos = strtolower($m[2]) === 'ms' ? $valor / 1000 : $valor;
        return $segundos + 0.5;
    }

    return 3.0;
}

/**
 * ¿El 429 es por el cupo DIARIO (que no se repone esperando un rato) o por el de por minuto?
 *
 * Gemini lo dice en error.details[].violations[].quotaId, con nombres como
 * "GenerateRequestsPerDayPerProjectPerModel-FreeTier". Groq lo dice en el texto:
 * "on tokens per day (TPD)". La distinción importa porque decide si reintentar sirve de algo.
 */
function _chatbotEsCupoDiario(string $resp): bool {
    $data = json_decode($resp, true);

    foreach ($data['error']['details'] ?? [] as $detalle) {
        foreach ($detalle['violations'] ?? [] as $violacion) {
            if (stripos($violacion['quotaId'] ?? '', 'PerDay') !== false) {
                return true;
            }
        }
    }

    $mensaje = $data['error']['message'] ?? '';
    return stripos($mensaje, 'per day') !== false || stripos($mensaje, '(TPD)') !== false;
}
