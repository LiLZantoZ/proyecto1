<?php
// scripts/purgar_historial.php
// Borra las filas viejas de las dos tablas que crecen para siempre y que nadie limpia:
// historial_actividades y chatbot_mensajes.
//
//   php scripts/purgar_historial.php              → borra de verdad
//   php scripts/purgar_historial.php --simular    → solo dice cuánto borraría, no toca nada
//
// POR QUÉ HACE FALTA
// historial_actividades guarda UNA FILA POR CADA ACCIÓN de cada usuario: 10.000 filas en el
// primer mes de uso real, y nada la vacía nunca. Rendimiento y Trazabilidad la consultan en
// cada carga. Sin purga, la pantalla de Rendimiento se pone más lenta cada mes y el respaldo
// diario de la base crece con datos que ya nadie mira.
//
// chatbot_mensajes es lo mismo con las conversaciones de NutriBot: son un historial de
// consultas, no un registro contable.
//
// CUÁNTO SE CONSERVA
// historial_actividades: 365 días. Es el que sostiene los informes de rendimiento, y el año
// completo permite comparar un mes contra el mismo mes del año anterior.
// chatbot_mensajes: 90 días. Solo sirve para que el bot recuerde el hilo de una conversación
// (y ni eso: el prompt usa los últimos 8 mensajes, ver CHATBOT_LIMITE_HISTORIAL).
//
// Si hace falta guardar más tiempo por alguna exigencia de auditoría, cambiar los números de
// abajo — no borrar el script.
//
// CÓMO PROGRAMARLO (mensual alcanza y sobra)
//
// --- XAMPP / Windows ---
//   schtasks /create /tn "PurgarHistorialBogeda" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\proyecto_bogeda\scripts\purgar_historial.php" /sc monthly /st 04:00
//
// --- Servidor de producción (Hostinger / Linux) ---
//   0 4 1 * * php /ruta/al/proyecto/scripts/purgar_historial.php >> /ruta/al/proyecto/logs/purga.log 2>&1
//
// OJO: correrlo DESPUÉS del respaldo diario, nunca antes. Así lo que se borra queda igual
// guardado en el último backup por si alguna vez hace falta consultarlo.
//
// Y NUNCA BORRA UN MES SIN ARCHIVAR. Antes de tocar historial_actividades, este script se
// asegura de que cada mes que va a perder filas tenga ya su Excel en backups/trazabilidad/;
// si falta alguno, lo genera en el momento, y si no puede generarlo NO BORRA NADA de esa
// tabla. El respaldo .sql cubre la base entera, pero para consultar «qué hizo Fulano en
// marzo» hay que restaurarlo: el Excel del mes es lo que hace que eso sea un clic.

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/archivo_trazabilidad.php';

$simular = in_array('--simular', $argv, true);

// tabla => [columna de fecha, días que se conservan, qué es]
$tablas = [
    'historial_actividades' => ['fecha_hora', 365, 'acciones registradas de los usuarios'],
    'chatbot_mensajes'      => ['fecha',       90, 'mensajes de conversación con NutriBot'],
];

// Se borra de a tandas y no todo de un saque: un DELETE de cientos de miles de filas mantiene
// la tabla bloqueada un buen rato, y esta corre sobre la base en producción.
const FILAS_POR_TANDA = 5000;

echo $simular ? "== Purga (SIMULACIÓN, no se borra nada) ==\n\n" : "== Purga de historiales ==\n\n";

$totalBorrado = 0;

foreach ($tablas as $tabla => $config) {
    [$columnaFecha, $diasConservados, $descripcion] = $config;

    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM {$tabla} WHERE {$columnaFecha} < DATE_SUB(NOW(), INTERVAL :dias DAY)"
        );
        $stmt->bindValue(':dias', $diasConservados, PDO::PARAM_INT);
        $stmt->execute();
        $aBorrar = (int) $stmt->fetchColumn();

        $total = (int) $pdo->query("SELECT COUNT(*) FROM {$tabla}")->fetchColumn();
    } catch (PDOException $e) {
        // Una instalación puede no tener la tabla del chatbot si nunca se corrió su script
        echo "{$tabla}: no disponible, se omite\n";
        continue;
    }

    printf("%-24s %6d de %6d fila(s) con más de %d días (%s)\n",
        $tabla, $aBorrar, $total, $diasConservados, $descripcion);

    if ($aBorrar === 0 || $simular) {
        continue;
    }

    if ($tabla === 'historial_actividades' && !aseguraMesesArchivadosTrazabilidad($pdo, $diasConservados)) {
        echo "  -> NO se borró nada: hay meses sin archivar (ver arriba)
";
        continue;
    }

    $borrado = 0;
    $borrar = $pdo->prepare(
        "DELETE FROM {$tabla} WHERE {$columnaFecha} < DATE_SUB(NOW(), INTERVAL :dias DAY)
         LIMIT " . FILAS_POR_TANDA
    );
    do {
        $borrar->bindValue(':dias', $diasConservados, PDO::PARAM_INT);
        $borrar->execute();
        $enEstaTanda = $borrar->rowCount();
        $borrado += $enEstaTanda;
    } while ($enEstaTanda === FILAS_POR_TANDA);

    $totalBorrado += $borrado;
    echo "  -> borradas {$borrado}\n";
}

echo "\n" . ($simular
    ? "Simulación terminada: no se tocó nada.\n"
    : "Listo: {$totalBorrado} fila(s) borradas.\n");
