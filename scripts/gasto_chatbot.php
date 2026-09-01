<?php
// scripts/gasto_chatbot.php
// Cuánto lleva gastado el chatbot y cuánto le queda del presupuesto.
//
//   php scripts/gasto_chatbot.php
//
// Los números salen de la tabla chatbot_uso, que el proveedor de Anthropic va llenando con lo
// que informa la API en cada llamada (tokens de entrada y de salida reales, no estimados).
//
// OJO: esto cuenta lo que gastó ESTE sistema. Si la misma clave se usa desde otro lado, no
// aparece. La cifra que manda de verdad es la de console.anthropic.com → Settings → Usage.

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/chatbot_config.php';
require_once __DIR__ . '/../modules/chatbot/proveedor_anthropic.php';

try {
    $total = $pdo->query(
        "SELECT COUNT(*) llamadas, COALESCE(SUM(tokens_entrada),0) entrada,
                COALESCE(SUM(tokens_salida),0) salida, COALESCE(SUM(costo_usd),0) costo
         FROM chatbot_uso"
    )->fetch();
} catch (PDOException $e) {
    echo "Falta la tabla chatbot_uso. Corré:  php scripts/crear_tabla_chatbot.php\n";
    exit(1);
}

$presupuesto = defined('CHATBOT_PRESUPUESTO_USD') ? (float) CHATBOT_PRESUPUESTO_USD : 0.0;
$gastado     = (float) $total['costo'];

echo "== Gasto del chatbot ==\n\n";
echo "  Modelo configurado: " . (defined('CHATBOT_ANTHROPIC_MODELO') ? CHATBOT_ANTHROPIC_MODELO : '(ninguno)') . "\n";
printf("  Llamadas a la API:  %d\n", $total['llamadas']);
printf("  Tokens:             %s entrada + %s salida\n",
    number_format($total['entrada']), number_format($total['salida']));
printf("  Gastado:            $%s\n", number_format($gastado, 4));

if ($presupuesto > 0) {
    $queda    = max(0, $presupuesto - $gastado);
    $porciento = $presupuesto > 0 ? ($gastado / $presupuesto) * 100 : 0;
    printf("  Presupuesto:        $%s  (usado %.1f%%)\n", number_format($presupuesto, 2), $porciento);
    printf("  Queda:              $%s\n", number_format($queda, 4));

    // Cuántas preguntas más entran, calculado con el costo REAL promedio de este sistema y no
    // con una estimación: si las preguntas de esta bodega salen más caras o más baratas que el
    // promedio teórico, el número lo refleja.
    if ($total['llamadas'] > 0 && $queda > 0) {
        $costoPorLlamada = $gastado / $total['llamadas'];
        $llamadasPorPregunta = 2.5;   // el function calling encadena 2 o 3
        $costoPorPregunta = $costoPorLlamada * $llamadasPorPregunta;
        if ($costoPorPregunta > 0) {
            printf("\n  Costo real por pregunta (promedio): $%s\n", number_format($costoPorPregunta, 4));
            printf("  Alcanza para ~%d preguntas más\n", (int) floor($queda / $costoPorPregunta));
        }
    }

    if ($gastado >= $presupuesto) {
        echo "\n  ⚠ PRESUPUESTO AGOTADO: el chatbot está cortado. Para reactivarlo, subí\n";
        echo "    CHATBOT_PRESUPUESTO_USD en config/chatbot_config.php (y cargá saldo si hace falta).\n";
    } elseif ($porciento >= 80) {
        echo "\n  ⚠ Queda menos del 20% del presupuesto.\n";
    }
} else {
    echo "  Presupuesto:        SIN LÍMITE (CHATBOT_PRESUPUESTO_USD en 0)\n";
    echo "\n  ⚠ Con un proveedor que cobra por uso, conviene poner un tope.\n";
}

// Últimos días, para ver si el consumo se disparó
$porDia = $pdo->query(
    "SELECT DATE(fecha) dia, COUNT(*) llamadas, SUM(costo_usd) costo
     FROM chatbot_uso GROUP BY dia ORDER BY dia DESC LIMIT 7"
)->fetchAll();

if ($porDia) {
    echo "\n  Últimos días:\n";
    foreach (array_reverse($porDia) as $d) {
        printf("    %s   %3d llamadas   $%s\n", $d['dia'], $d['llamadas'], number_format($d['costo'], 4));
    }
}

echo "\n  La cifra que manda es la de console.anthropic.com → Settings → Usage.\n";
