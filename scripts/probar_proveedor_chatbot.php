<?php
// Verifica que el proveedor configurado en config/chatbot_config.php funcione
// con el chatbot: comprueba la conexión, el function calling y los límites reales.
//
// Uso:  php scripts/probar_proveedor_chatbot.php
//
// Sirve para no cambiar de proveedor a ciegas: si esto pasa, NutriBot funciona.

require_once __DIR__ . '/../config/chatbot_config.php';

// ─────────────────────────────────────────────────────────────────────────────
// Claude (Anthropic) va por otro camino: no habla el formato de OpenAI, así que
// no sirve el cURL de más abajo. Se prueba con el SDK oficial, igual que lo hace
// el chatbot de verdad, para que "si esto pasa, NutriBot funciona" siga siendo cierto.
// ─────────────────────────────────────────────────────────────────────────────
if (defined('CHATBOT_PROVEEDOR') && CHATBOT_PROVEEDOR === 'anthropic') {
    require_once __DIR__ . '/../vendor/autoload.php';
    require_once __DIR__ . '/../modules/chatbot/proveedor_anthropic.php';

    $clave  = _chatbotAnthropicClave();
    $modelo = _chatbotAnthropicModelo();

    echo "Proveedor configurado: Claude (Anthropic)\n";
    echo "  Modelo: {$modelo}\n";
    echo "  Workspace: " . (_chatbotAnthropicWorkspace() ?: '(no configurado)') . "\n";
    echo "  Clave:  " . ($clave !== ''
        ? substr($clave, 0, 8) . '...' . substr($clave, -4)
        : '(sin configurar)') . "\n\n";

    if ($clave === '') {
        echo "FALTA LA CLAVE.\n";
        echo "  Pegala en config/chatbot_config.php, en la línea CHATBOT_ANTHROPIC_API_KEY,\n";
        echo "  o definí la variable de entorno ANTHROPIC_API_KEY y reiniciá Apache.\n";
        echo "  Se saca de https://console.anthropic.com (empieza por sk-ant-).\n";
        exit(1);
    }

    // Una herramienta de mentira, solo para ver si el proveedor sabe llamarla.
    $herramienta = [
        'name'        => 'buscar_productos',
        'description' => 'Busca productos por nombre, SKU o lote.',
        'inputSchema' => [
            'type'       => 'object',
            'properties' => ['termino' => ['type' => 'string', 'description' => 'Texto a buscar']],
            'required'   => ['termino'],
        ],
    ];

    try {
        // El MISMO cliente que arma el chatbot (con la cabecera de workspace si hace falta):
        // si el diagnóstico hablara con la API de otra forma, dejaría de servir para lo que existe.
        $cliente = chatbotAnthropicCliente($clave);
        $r = $cliente->messages->create(
            model:     $modelo,
            maxTokens: 200,
            system:    'Eres un asistente de bodega. Usa las herramientas cuando corresponda.',
            tools:     [$herramienta],
            messages:  [['role' => 'user', 'content' => 'Busca los productos que contengan "arroz"']],
        );

        $llamo = null;
        foreach ($r->content as $bloque) {
            if ($bloque instanceof Anthropic\Messages\ToolUseBlock) { $llamo = $bloque; }
        }

        if ($llamo !== null) {
            echo "FUNCTION CALLING: OK (llamó a {$llamo->name} con "
               . json_encode($llamo->input, JSON_UNESCAPED_UNICODE) . ")\n";
        } else {
            echo "AVISO: respondió, pero no llamó a la herramienta. NutriBot depende de esto.\n";
        }

        echo "\nTokens de esta prueba: {$r->usage->inputTokens} entrada + {$r->usage->outputTokens} salida\n";
        echo "Ojo: NutriBot manda ~2.100 tokens solo en definiciones de herramientas,\n";
        echo "y cada pregunta encadena 2-3 llamadas. Acá se paga por uso desde la primera.\n";
        exit($llamo !== null ? 0 : 1);

    } catch (Anthropic\Core\Exceptions\APIStatusException $e) {
        echo "ERROR HTTP " . $e->getCode() . "\n  " . $e->getMessage() . "\n\n";
        $tipo = $e->type?->value ?? '';
        if ($tipo === 'authentication_error') {
            echo "La clave no es válida. Revisá que sea la de console.anthropic.com (empieza por sk-ant-)\n";
            echo "y NO la de la suscripción Claude Pro/Max, que no da acceso a la API.\n";
        }
        if ($tipo === 'not_found_error') {
            echo "Ese nombre de modelo no existe o la cuenta no lo tiene habilitado.\n";
        }
        if (str_contains($e->getMessage(), 'anthropic-workspace-id')) {
            echo "Tu clave está vinculada a una identidad, así que cada petición tiene que decir en\n";
            echo "qué espacio de trabajo actúa. Buscá el id en console.anthropic.com → Settings →\n";
            echo "Workspaces (tiene forma wrkspc_...) y ponelo en config/chatbot_config.php, en la\n";
            echo "línea CHATBOT_ANTHROPIC_WORKSPACE_ID.\n";
        }
        exit(1);
    } catch (Throwable $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo "Proveedor configurado\n";
echo "  URL:    " . CHATBOT_API_URL . "\n";
echo "  Modelo: " . CHATBOT_MODELO . "\n";
echo "  Clave:  " . (CHATBOT_API_KEY ? substr(CHATBOT_API_KEY, 0, 6) . '...' . substr(CHATBOT_API_KEY, -4) : '(vacía)') . "\n\n";

if (!CHATBOT_API_KEY || str_starts_with(CHATBOT_API_KEY, 'PEGAR_')) {
    echo "FALTA LA CLAVE: editá config/chatbot_config.php y pegá la API key.\n";
    exit(1);
}

// Una herramienta de mentira, solo para ver si el proveedor sabe llamarla.
$tools = [[
    'type' => 'function',
    'function' => [
        'name' => 'buscar_productos',
        'description' => 'Busca productos por nombre, SKU o lote.',
        'parameters' => [
            'type' => 'object',
            'properties' => ['termino' => ['type' => 'string', 'description' => 'Texto a buscar']],
            'required' => ['termino'],
        ],
    ],
]];

$payload = json_encode([
    'model'       => CHATBOT_MODELO,
    'messages'    => [
        ['role' => 'system', 'content' => 'Eres un asistente de bodega. Usa las herramientas cuando corresponda.'],
        ['role' => 'user',   'content' => 'Busca los productos que contengan "arroz"'],
    ],
    'tools'       => $tools,
    'tool_choice' => 'auto',
    'max_tokens'  => 200,
], JSON_UNESCAPED_UNICODE);

$ch = curl_init(CHATBOT_API_URL);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HEADER         => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . CHATBOT_API_KEY,
    ],
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT    => 45,
]);

$resp     = curl_exec($ch);
$tamHead  = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($curlErr) {
    echo "ERROR DE CONEXIÓN: $curlErr\n";
    exit(1);
}

$headers = substr($resp, 0, $tamHead);
$body    = json_decode(substr($resp, $tamHead), true);

if ($httpCode !== 200) {
    echo "ERROR HTTP $httpCode\n";
    echo "  " . ($body['error']['message'] ?? substr($resp, $tamHead, 300)) . "\n\n";
    if ($httpCode === 404) echo "Suele ser un nombre de modelo inválido para este proveedor.\n";
    if ($httpCode === 401) echo "La clave es inválida o no corresponde a esta URL.\n";
    exit(1);
}

// Function calling: es lo que de verdad necesita NutriBot.
$msg = $body['choices'][0]['message'] ?? [];
if (!empty($msg['tool_calls'])) {
    $tc = $msg['tool_calls'][0]['function'];
    echo "FUNCTION CALLING: OK (llamó a {$tc['name']} con {$tc['arguments']})\n";
} else {
    echo "FUNCTION CALLING: NO USÓ LA HERRAMIENTA\n";
    echo "  Respondió texto: " . mb_substr($msg['content'] ?? '(vacío)', 0, 150) . "\n";
    echo "  El chatbot NO servirá con este modelo: no puede consultar la base de datos.\n";
}

// Límites: no todos los proveedores los publican en cabeceras.
echo "\nLímites informados por el proveedor:\n";
$encontrados = false;
foreach (explode("\n", $headers) as $linea) {
    if (stripos($linea, 'ratelimit') !== false) {
        echo "  " . trim($linea) . "\n";
        $encontrados = true;
    }
}
if (!$encontrados) {
    echo "  (este proveedor no informa límites en las cabeceras)\n";
}

$uso = $body['usage'] ?? [];
if ($uso) {
    echo "\nTokens de esta prueba: " . ($uso['prompt_tokens'] ?? '?') . " entrada + "
       . ($uso['completion_tokens'] ?? '?') . " salida\n";
    echo "Ojo: NutriBot manda ~2.100 tokens solo en definiciones de herramientas,\n";
    echo "y cada pregunta encadena 2-3 llamadas.\n";
}
