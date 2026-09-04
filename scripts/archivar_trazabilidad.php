<?php
// scripts/archivar_trazabilidad.php
// Deja hecho el Excel de cada mes de trazabilidad que ya cerró, en backups/trazabilidad/.
//
//   php scripts/archivar_trazabilidad.php              → archiva los meses cerrados que falten
//   php scripts/archivar_trazabilidad.php --simular    → solo dice qué archivaría, no escribe nada
//   php scripts/archivar_trazabilidad.php --mes=2026-08          → un mes puntual
//   php scripts/archivar_trazabilidad.php --mes=2026-08 --forzar → lo rehace aunque ya exista
//
// QUÉ HACE Y QUÉ NO
// Copia las acciones de cada mes cerrado a un .xlsx. NO borra nada de la base: de eso se
// encarga purgar_historial.php al año, y solo después de comprobar que el mes está archivado.
//
// El mes en curso no se toca hasta que termina, porque todavía le siguen entrando acciones.
//
// CÓMO PROGRAMARLO
// Con correrlo una vez al mes alcanza; ponerlo el día 1 hace que el mes recién cerrado quede
// guardado enseguida. Correrlo más seguido no molesta: si el archivo ya está, no hace nada.
//
// --- XAMPP / Windows ---
//   schtasks /create /tn "ArchivarTrazabilidadBogeda" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\proyecto_bogeda\scripts\archivar_trazabilidad.php" /sc monthly /d 1 /st 03:30
//
// --- Servidor de producción (Linux) ---
//   30 3 1 * * php /ruta/al/proyecto/scripts/archivar_trazabilidad.php >> /ruta/al/proyecto/logs/trazabilidad.log 2>&1
//
// El orden entre las tres tareas importa: respaldo (03:00) → archivar (03:30) → purgar.
// Así lo que la purga borre ya está en el respaldo Y en el Excel del mes.

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/archivo_trazabilidad.php';

$simular = in_array('--simular', $argv, true);
$forzar  = in_array('--forzar', $argv, true);

$mesPedido = '';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--mes=')) {
        $mesPedido = substr($arg, strlen('--mes='));
    }
}

echo $simular ? "== Archivo mensual de trazabilidad (SIMULACIÓN) ==\n\n"
              : "== Archivo mensual de trazabilidad ==\n\n";

// ---- un mes puntual ----
if ($mesPedido !== '') {
    if (!esMesTrazabilidadValido($mesPedido)) {
        fwrite(STDERR, "«{$mesPedido}» no es un mes válido. Se espera AAAA-MM, por ejemplo 2026-08.\n");
        exit(1);
    }
    if (!mesTrazabilidadEstaCerrado($mesPedido) && !$forzar) {
        fwrite(STDERR, "El mes {$mesPedido} todavía no terminó. Usar --forzar si igual se quiere una foto parcial.\n");
        exit(1);
    }
    if ($simular) {
        echo "Se archivaría {$mesPedido}.\n";
        exit(0);
    }
    try {
        $r = archivarMesTrazabilidad($pdo, $mesPedido, $forzar);
        echo $r['ya_estaba']
            ? "{$r['mes']}: ya estaba archivado ({$r['ruta']})\n"
            : "{$r['mes']}: {$r['filas']} acción(es) -> {$r['ruta']}\n";
        exit(0);
    } catch (Exception $e) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

// ---- todos los meses cerrados que falten ----
$pendientes = mesesPendientesDeArchivarTrazabilidad($pdo);

if (empty($pendientes)) {
    echo "No hay meses cerrados pendientes: todo lo que terminó ya está archivado.\n";
    exit(0);
}

foreach ($pendientes as $m) {
    printf("%-10s %6d acción(es)\n", $m['mes'], $m['total']);
}
echo "\n";

if ($simular) {
    echo 'Simulación terminada: se archivarían ' . count($pendientes) . " mes(es), no se escribió nada.\n";
    exit(0);
}

$conError = 0;
foreach (archivarMesesPendientesTrazabilidad($pdo) as $r) {
    if (isset($r['error'])) {
        fwrite(STDERR, "  {$r['mes']}: ERROR — {$r['error']}\n");
        $conError++;
        continue;
    }
    echo "  {$r['mes']}: {$r['filas']} acción(es) -> " . basename($r['ruta']) . "\n";
}

echo "\n" . ($conError > 0
    ? "Terminó con {$conError} mes(es) fallido(s). Revisar el log.\n"
    : "Listo.\n");

exit($conError > 0 ? 1 : 0);
