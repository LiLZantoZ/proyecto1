<?php
// modules/chatbot/proveedor_anthropic.php
// NutriBot hablando con Claude (Anthropic), como alternativa al proveedor compatible con OpenAI.
//
// ESTÁ DESACTIVADO. Para encenderlo hay que hacer dos cosas en config/chatbot_config.php:
//   1. define('CHATBOT_PROVEEDOR', 'anthropic');
//   2. poner la clave en ANTHROPIC_API_KEY (variable de entorno) o en CHATBOT_ANTHROPIC_API_KEY.
// Mientras CHATBOT_PROVEEDOR no diga 'anthropic', este archivo ni siquiera se carga.
//
// POR QUÉ ES UN ARCHIVO APARTE Y NO TRES CONSTANTES
// El resto del chatbot habla el formato de OpenAI, que sirve para Groq, Gemini y cualquier otro
// compatible: cambiar de uno a otro es cambiar la URL y el modelo. Claude no es compatible con ese
// formato — su respuesta viene en BLOQUES de contenido (texto, tool_use) en vez de un `message` con
// `tool_calls`, las herramientas se declaran distinto, y el prompt del sistema va en un parámetro
// propio y no como un mensaje más. Por eso lleva su propio bucle.
//
// Lo que NO se duplica: las 23 herramientas y sus ejecutores (herramientas_chatbot.php) y el prompt
// del sistema (chatbotPromptSistema, en model_chatbot.php) son los mismos para los dos proveedores.
// Acá solo se traduce la forma de la petición.

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/herramientas_chatbot.php';

use Anthropic\Client;
use Anthropic\Messages\ToolUseBlock;

// Modelos y precios por millón de tokens (referencia de junio de 2026 — confirmar en la consola):
//     claude-opus-5     $5 entrada / $25 salida   el más capaz
//     claude-sonnet-5   $2 / $10                  equilibrio
//     claude-haiku-4-5  $1 / $5                   el más barato, 200K de contexto
// A diferencia de Gemini, acá NO hay plan gratuito: se paga por uso desde la primera consulta.
const CHATBOT_ANTHROPIC_MODELO_POR_DEFECTO = 'claude-opus-5';

// El texto que trae la configuración de fábrica en el lugar de la clave. Se trata como "no hay
// clave" para que, si alguien no la reemplazó, el chatbot lo diga con todas las letras en vez de
// mandarle a Anthropic la cadena de relleno y devolver un error de autenticación que no explica
// nada.
const CHATBOT_ANTHROPIC_CLAVE_DE_RELLENO = 'PEGA-AQUI-TU-CLAVE-DE-CLAUDE';

function _chatbotAnthropicClave(): string {
    // La constante manda; si trae el relleno o está vacía, se busca en el entorno. Ese orden
    // permite dejar el archivo tal cual y configurar la clave por variable de entorno, que es
    // lo recomendable: así no vive dentro de un archivo del proyecto.
    if (defined('CHATBOT_ANTHROPIC_API_KEY')
        && CHATBOT_ANTHROPIC_API_KEY !== ''
        && CHATBOT_ANTHROPIC_API_KEY !== CHATBOT_ANTHROPIC_CLAVE_DE_RELLENO) {
        return CHATBOT_ANTHROPIC_API_KEY;
    }
    return (string) (getenv('ANTHROPIC_API_KEY') ?: '');
}

// Algunas claves de Anthropic están "vinculadas a una identidad" (las que se crean desde una
// cuenta de usuario, no desde una cuenta de servicio). Esas exigen que cada petición diga en qué
// espacio de trabajo actúa, con la cabecera anthropic-workspace-id; si falta, la API responde
// 400 "anthropic-workspace-id is required..." y no llega a procesar nada.
//
// El SDK no lo maneja solo, así que se manda como cabecera extra. Con una clave que no lo
// necesite, esto queda vacío y no se envía nada — no molesta.
//
// El id se saca de console.anthropic.com → Settings → Workspaces (tiene forma wrkspc_...).
function _chatbotAnthropicWorkspace(): string {
    if (defined('CHATBOT_ANTHROPIC_WORKSPACE_ID')
        && CHATBOT_ANTHROPIC_WORKSPACE_ID !== ''
        && CHATBOT_ANTHROPIC_WORKSPACE_ID !== 'PEGA-AQUI-EL-ID-DEL-WORKSPACE') {
        return CHATBOT_ANTHROPIC_WORKSPACE_ID;
    }
    return (string) (getenv('ANTHROPIC_WORKSPACE_ID') ?: '');
}

// Construye el cliente con las cabeceras que hagan falta. Lo usan el chatbot y el script de
// diagnóstico, para que los dos hablen con la API exactamente igual — si el diagnóstico pasa
// con una configuración distinta a la real, deja de servir para lo que existe.
function chatbotAnthropicCliente(string $clave): \Anthropic\Client {
    $workspace = _chatbotAnthropicWorkspace();
    if ($workspace === '') {
        return new Client(apiKey: $clave);
    }
    return new Client(
        apiKey: $clave,
        requestOptions: ['extraHeaders' => ['anthropic-workspace-id' => $workspace]],
    );
}

// ═════════════════════════════════════════════════════════════════════════════════════════════
// CONTROL DE PRESUPUESTO
// ═════════════════════════════════════════════════════════════════════════════════════════════
// Con Gemini el plan gratuito cortaba solo al agotarse el cupo diario. Acá se paga por uso y
// NADIE corta: si un fallo deja al bot llamando en círculo, sigue gastando hasta que alguien lo
// note. Por eso el gasto se anota en chatbot_uso y se consulta ANTES de cada llamada.
//
// ESTO NO ES UN LÍMITE DURO. Es del lado de la aplicación: solo cuenta lo que gasta ESTE código.
// Si alguien usa la misma clave desde otro lado, acá no se ve. El único freno de verdad es el
// límite de gasto de la consola de Anthropic (Settings → Billing), y hay que ponerlo igual.
//
// Precios por millón de tokens (referencia de junio de 2026). Si cambian, o si se usa un modelo
// que no esté en la lista, se aplica la tarifa más cara conocida: equivocarse cobrando de más
// hace que el freno salte antes, que es el lado seguro.
const CHATBOT_ANTHROPIC_PRECIOS = [
    'claude-opus-5'    => ['entrada' => 5.0, 'salida' => 25.0],
    'claude-sonnet-5'  => ['entrada' => 2.0, 'salida' => 10.0],
    'claude-haiku-4-5' => ['entrada' => 1.0, 'salida' => 5.0],
];

function _chatbotAnthropicPresupuesto(): float {
    return defined('CHATBOT_PRESUPUESTO_USD') ? (float) CHATBOT_PRESUPUESTO_USD : 0.0;
}

function _chatbotAnthropicCosto(string $modelo, int $entrada, int $salida): float {
    $tarifa = CHATBOT_ANTHROPIC_PRECIOS[$modelo] ?? ['entrada' => 5.0, 'salida' => 25.0];
    return ($entrada / 1000000) * $tarifa['entrada'] + ($salida / 1000000) * $tarifa['salida'];
}

function chatbotAnthropicGastoAcumulado(PDO $pdo): float {
    try {
        return (float) $pdo->query("SELECT COALESCE(SUM(costo_usd), 0) FROM chatbot_uso")->fetchColumn();
    } catch (PDOException $e) {
        // Si falta la tabla no se puede llevar la cuenta. Se devuelve 0 para no bloquear el
        // chatbot por un problema de instalación, y queda avisado en el log.
        error_log('Chatbot: falta la tabla chatbot_uso, no se está controlando el presupuesto. '
                . 'Corré php scripts/crear_tabla_chatbot.php');
        return 0.0;
    }
}

function _chatbotAnthropicAnotarUso(PDO $pdo, string $modelo, int $entrada, int $salida): void {
    try {
        $pdo->prepare(
            "INSERT INTO chatbot_uso (id_usuario, modelo, tokens_entrada, tokens_salida, costo_usd)
             VALUES (:u, :m, :e, :s, :c)"
        )->execute([
            ':u' => $_SESSION['usuario_id'] ?? null,
            ':m' => $modelo,
            ':e' => $entrada,
            ':s' => $salida,
            ':c' => _chatbotAnthropicCosto($modelo, $entrada, $salida),
        ]);
    } catch (PDOException $e) {
        error_log('Chatbot: no se pudo anotar el uso: ' . $e->getMessage());
    }
}

function _chatbotAnthropicModelo(): string {
    return defined('CHATBOT_ANTHROPIC_MODELO') && CHATBOT_ANTHROPIC_MODELO !== ''
        ? CHATBOT_ANTHROPIC_MODELO
        : CHATBOT_ANTHROPIC_MODELO_POR_DEFECTO;
}

// Las herramientas se declaran igual en los dos proveedores salvo por la envoltura: el formato de
// OpenAI las mete dentro de un objeto `function` y llama `parameters` al esquema; Anthropic las
// pone planas y lo llama `inputSchema` (el SDK de PHP usa camelCase y lo convierte al escribir en
// la red). Se traduce en vez de mantener dos listas, para que agregar una herramienta siga siendo
// tocar un solo lugar.
function _chatbotHerramientasParaAnthropic(): array {
    $traducidas = [];
    foreach (chatbotObtenerHerramientas() as $herramienta) {
        $fn = $herramienta['function'];
        $traducidas[] = [
            'name'        => $fn['name'],
            'description' => $fn['description'],
            'inputSchema' => $fn['parameters'],
        ];
    }
    return $traducidas;
}

function chatbotEnviarMensajeAnthropic(PDO $pdo, string $mensajeUsuario, array $historial, string $nombreUsuario, string $rolUsuario): ?string {
    $clave = _chatbotAnthropicClave();
    if ($clave === '') {
        return "Falta la clave de Claude. Pegala en config/chatbot_config.php, en la línea que dice "
             . "CHATBOT_ANTHROPIC_API_KEY (se saca de console.anthropic.com), o definí la variable de "
             . "entorno ANTHROPIC_API_KEY y reiniciá Apache. Para comprobar que quedó bien: "
             . "php scripts/probar_proveedor_chatbot.php";
    }

    $modelo = _chatbotAnthropicModelo();

    // Se comprueba ANTES de armar nada: si ya no hay presupuesto, no tiene sentido ni conectar.
    $presupuesto = _chatbotAnthropicPresupuesto();
    if ($presupuesto > 0) {
        $gastado = chatbotAnthropicGastoAcumulado($pdo);
        if ($gastado >= $presupuesto) {
            return sprintf(
                "Se agotó el presupuesto asignado al asistente (%s de %s USD). "
                . "Para seguir usándolo, un administrador tiene que subir CHATBOT_PRESUPUESTO_USD "
                . "en config/chatbot_config.php y cargar saldo en console.anthropic.com. "
                . "Detalle del gasto: php scripts/gasto_chatbot.php",
                '$' . number_format($gastado, 2), '$' . number_format($presupuesto, 2)
            );
        }
    }

    $cliente = chatbotAnthropicCliente($clave);
    $tools   = _chatbotHerramientasParaAnthropic();

    // El prompt del sistema NO va como un mensaje: Anthropic tiene un parámetro aparte para él.
    $sistema = chatbotPromptSistema($nombreUsuario, $rolUsuario);

    $messages = [];
    foreach ($historial as $msg) {
        // El historial guardado solo tiene texto de usuario y de asistente; los bloques de
        // herramienta de conversaciones anteriores no se persisten y no hacen falta acá.
        $messages[] = ['role' => $msg['rol'], 'content' => $msg['mensaje']];
    }
    $messages[] = ['role' => 'user', 'content' => $mensajeUsuario];

    $maxIteraciones = 5;

    // Una sola puerta para hablar con la API: anota lo que gastó cada llamada. Se hace acá y no
    // en cada sitio porque UNA pregunta dispara 2 o 3 llamadas, y una sin contabilizar es gasto
    // invisible — exactamente lo que este control viene a evitar.
    //
    // maxTokens en 1500 y no en 4096: la salida cuesta cinco veces más que la entrada, y las
    // respuestas de NutriBot son cortas (un listado largo ya se recorta antes). Es un techo, no
    // una reserva: no se paga lo que no se usa, pero acota lo que puede costar una respuesta
    // desbocada.
    $llamar = function (array $mensajes) use ($cliente, $modelo, $sistema, $tools, $pdo) {
        $r = $cliente->messages->create(
            model:     $modelo,
            maxTokens: 1500,
            system:    $sistema,
            tools:     $tools,
            messages:  $mensajes,
        );
        _chatbotAnthropicAnotarUso($pdo, $modelo, $r->usage->inputTokens, $r->usage->outputTokens);
        return $r;
    };

    try {
        $respuesta = $llamar($messages);

        for ($i = 0; $i < $maxIteraciones && $respuesta->stopReason === 'tool_use'; $i++) {
            $resultados = [];
            foreach ($respuesta->content as $bloque) {
                if (!($bloque instanceof ToolUseBlock)) {
                    continue;
                }
                // Mismos ejecutores que el otro proveedor, con la misma doble verificación de
                // permisos: herramientaEjecutar() vuelve a comprobar el permiso por si el modelo
                // se inventa un nombre de herramienta.
                $salida = herramientaEjecutar($pdo, $bloque->name, (array) $bloque->input);

                // El resultado se queda en la conversación durante todo el bucle, así que un
                // listado largo se cobra en cada iteración (igual que en el otro proveedor).
                if (mb_strlen($salida) > 3000) {
                    $salida = mb_substr($salida, 0, 3000)
                            . "\n[...resultado recortado. Pide al usuario que acote la búsqueda si necesita ver más.]";
                }

                $resultados[] = [
                    'type'     => 'tool_result',
                    'toolUseID' => $bloque->id,
                    'content'  => $salida,
                ];
            }

            // Los resultados de TODAS las herramientas de esta ronda van en UN solo mensaje de
            // usuario. Partirlos en varios le enseña al modelo a dejar de pedirlas en paralelo.
            $messages[] = ['role' => 'assistant', 'content' => $respuesta->content];
            $messages[] = ['role' => 'user',      'content' => $resultados];

            // El presupuesto se vuelve a mirar DENTRO del bucle, no solo al entrar: una sola
            // pregunta puede encadenar varias llamadas, y es justo el caso en que algo se
            // descontrola —el modelo pidiendo herramientas sin parar— el que hay que cortar.
            if ($presupuesto > 0 && chatbotAnthropicGastoAcumulado($pdo) >= $presupuesto) {
                return "Se agotó el presupuesto del asistente en mitad de esta consulta. "
                     . "Lo que alcanzó a averiguar no se perdió, pero no puedo terminar de responder. "
                     . "Un administrador tiene que revisar CHATBOT_PRESUPUESTO_USD.";
            }

            $respuesta = $llamar($messages);
        }

        if ($respuesta->stopReason === 'tool_use') {
            return 'Se alcanzó el límite de iteraciones. Intenta reformular tu pregunta.';
        }

        // Un clasificador de seguridad puede rechazar la petición: llega con HTTP 200 y
        // stopReason 'refusal', no como excepción. Hay que mirarlo ANTES de leer el contenido,
        // porque en ese caso viene vacío.
        if ($respuesta->stopReason === 'refusal') {
            error_log('Chatbot Anthropic: respuesta rechazada por el clasificador de seguridad');
            return 'El asistente no pudo responder a esa consulta. Probá reformulándola.';
        }

        $texto = '';
        foreach ($respuesta->content as $bloque) {
            if ($bloque->type === 'text') {
                $texto .= $bloque->text;
            }
        }
        return $texto !== '' ? $texto : 'No se recibió respuesta del modelo.';

    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        error_log('Chatbot Anthropic HTTP ' . $e->getCode() . ': ' . $e->getMessage());
        $tipo = $e->type?->value ?? '';
        if ($tipo === 'rate_limit_error') {
            return 'El asistente está recibiendo muchas consultas en este momento. Espera unos segundos y vuelve a intentar.';
        }
        if ($tipo === 'authentication_error') {
            return 'La clave de API de Claude no es válida. Un administrador debe revisarla en config/chatbot_config.php.';
        }
        if ($tipo === 'overloaded_error') {
            return 'El servicio de IA está saturado en este momento. Espera un minuto y vuelve a preguntar.';
        }
        return 'El servicio de IA respondió con un error. Un administrador puede ver el detalle en el log.';
    } catch (\Throwable $e) {
        error_log('Chatbot Anthropic: ' . $e->getMessage());
        return 'Error de conexión con el servicio de IA. Intenta de nuevo.';
    }
}
