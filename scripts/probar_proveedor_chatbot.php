<?php
// Verifica que el proveedor configurado en config/chatbot_config.php funcione
// con el chatbot: comprueba la conexión, el function calling y los límites reales.
//
// Uso:  php scripts/probar_proveedor_chatbot.php
//
// Sirve para no cambiar de proveedor a ciegas: si esto pasa, NutriBot funciona.

require_once __DIR__ . '/../config/chatbot_config.php';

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
