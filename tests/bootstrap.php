<?php
// tests/bootstrap.php
// Arranque de la suite de pruebas: usa el XAMPP/Apache real y la base de datos real
// (proyecto_bodega), no un servidor ni BD aislados — ver el plan aprobado para el porqué.
// Los datos que crean las pruebas van siempre prefijados "test_auto_" para poder
// identificarlos y barrerlos sin riesgo de tocar datos reales.

// config.php expone $pdo, usado por las pruebas para crear/borrar datos de prueba
// directamente (sin pasar por HTTP). Los header() que dispara al cargar son inofensivos
// en CLI (no hay respuesta HTTP real que enviar).
require_once __DIR__ . '/../config/config.php';

// La dirección contra la que las pruebas hacen las peticiones HTTP se arma con la MISMA BASE_URL
// que usa la aplicación, en vez de repetir '/proyecto_bogeda' a mano. Antes estaba escrita
// aparte: al hacer BASE_URL configurable por entorno, eso habría dejado las pruebas apuntando a
// una ruta distinta de la que sirve el servidor, y todas habrían fallado sin decir por qué.
// TEST_SERVIDOR permite correr la suite contra una COPIA aislada, sin tocar la base real:
//   DB_NAME=proyecto_bodega_pruebas php -S localhost:8091 -t C:\xampp\htdocs   (servidor aparte)
//   DB_NAME=proyecto_bodega_pruebas TEST_SERVIDOR=http://localhost:8091 vendor/bin/phpunit
// Sin la variable, todo sigue como antes: el Apache de XAMPP en el puerto 80.
$servidorDePruebas = getenv('TEST_SERVIDOR');
define('TEST_BASE_URL', rtrim($servidorDePruebas ?: 'http://localhost', '/') . BASE_URL);

// Con TEST_SERVIDOR la suite tiene que estar conectada a una base de pruebas: si DB_NAME quedó sin
// definir, las pruebas escribirían en la base real mientras el servidor lee la copia.
if ($servidorDePruebas) {
    $baseConectada = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (stripos($baseConectada, 'pruebas') === false) {
        fwrite(STDERR, "\nTEST_SERVIDOR exige una base de pruebas, y la conexión está en '{$baseConectada}'. Definí DB_NAME.\n\n");
        exit(1);
    }
}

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

// Barrido de arranque: si una corrida anterior se cortó a la mitad (Ctrl+C, un fatal, o una
// prueba que rompió algo a propósito para comprobar que la suite lo detecta), sus datos
// 'test_auto_' quedaron en la base y pueden hacer fallar a las de ahora — por ejemplo, dos
// filas de corte de prueba donde la nueva espera una sola. Todo lo que lleva ese prefijo es
// desechable por definición, así que se limpia antes de empezar en vez de dejar la basura
// esperando a que alguien se dé cuenta.
TestDataFactory::limpiarTodo($pdo);
?>
