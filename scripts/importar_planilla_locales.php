<?php
// scripts/importar_planilla_locales.php
// Carga inicial de los maestros del módulo Despacho desde el Excel "CONSOLIDADOS PLANILLA LOCALES".
//
//   C:\xampp\php\php.exe scripts\importar_planilla_locales.php "C:\ruta\al\archivo.xlsx" [hojas]
//
// hojas: lista separada por comas — clientes, productos, corte. Por defecto: clientes,productos.
// El corte NO entra por defecto porque en el día a día se carga desde el botón "Importar Excel"
// de la pantalla de Corte, no por consola.

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../modules/despacho/model_despacho_import.php';

$rutaArchivo = $argv[1] ?? '';
$hojas = array_map('trim', explode(',', $argv[2] ?? 'clientes,productos'));

if ($rutaArchivo === '' || !is_readable($rutaArchivo)) {
    fwrite(STDERR, "Uso: php scripts/importar_planilla_locales.php \"ruta/al/archivo.xlsx\" [clientes,productos,corte]\n");
    exit(1);
}

$inicio = microtime(true);

foreach ($hojas as $hoja) {
    echo "--- {$hoja} ---\n";
    switch ($hoja) {
        case 'clientes':
            $r = importarClientesDespacho($pdo, $rutaArchivo);
            break;
        case 'productos':
            $r = importarProductosDespacho($pdo, $rutaArchivo);
            break;
        case 'corte':
            $r = importarCorteDespacho($pdo, $rutaArchivo, null, true);
            break;
        default:
            echo "  (hoja desconocida, se omite)\n";
            continue 2;
    }

    if (isset($r['error'])) {
        fwrite(STDERR, "  ERROR: {$r['error']}\n");
        continue;
    }
    foreach ($r as $clave => $valor) {
        echo "  {$clave}: {$valor}\n";
    }
}

printf("\nTiempo total: %.1f s\n", microtime(true) - $inicio);
