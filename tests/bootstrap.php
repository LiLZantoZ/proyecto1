<?php
// tests/bootstrap.php
// Arranque de la suite de pruebas: usa el XAMPP/Apache real y la base de datos real
// (proyecto_bodega), no un servidor ni BD aislados — ver el plan aprobado para el porqué.
// Los datos que crean las pruebas van siempre prefijados "test_auto_" para poder
// identificarlos y barrerlos sin riesgo de tocar datos reales.

define('TEST_BASE_URL', 'http://localhost/proyecto_bogeda');

// config.php expone $pdo, usado por las pruebas para crear/borrar datos de prueba
// directamente (sin pasar por HTTP). Los header() que dispara al cargar son inofensivos
// en CLI (no hay respuesta HTTP real que enviar).
require_once __DIR__ . '/../config/config.php';

// PHPUnit incluye este bootstrap dentro de un método interno suyo, no en el scope global
// real — así que un simple "$pdo" a nivel de archivo no queda disponible después vía
// "global $pdo;" en las pruebas. Se promueve explícitamente a $GLOBALS para que sí lo esté.
$GLOBALS['pdo'] = $pdo;

// Falla rápido y con un mensaje claro si Apache no está corriendo, en vez de que cada
// prueba se cuelgue por separado esperando el timeout de curl.
$verificacion = @file_get_contents(TEST_BASE_URL . '/public/login.php');
if ($verificacion === false) {
    fwrite(STDERR, "\nNo se pudo conectar a " . TEST_BASE_URL . " — ¿está corriendo Apache (XAMPP)?\n\n");
    exit(1);
}

require_once __DIR__ . '/Support/HttpClient.php';
require_once __DIR__ . '/Support/TestDataFactory.php';
?>
