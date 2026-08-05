<?php
// Entorno de la aplicación: cambia a 'production' al subir el sistema a un servidor real.
// Controla si se muestran los errores de PHP en pantalla o se ocultan y quedan solo en el log.
define('APP_ENV', 'development');

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(0);
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../logs/php-error.log');
} else {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

// Cookies de sesión seguras. Deben configurarse ANTES de la primera llamada a session_start()
// en toda la aplicación; por eso viven aquí, en el primer archivo que todos los módulos cargan.
if (session_status() === PHP_SESSION_NONE) {
    $conexionEsSegura = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $conexionEsSegura, // true automáticamente cuando el sitio corre bajo HTTPS
        'httponly' => true,              // JavaScript no puede leer la cookie de sesión
        'samesite' => 'Strict',
    ]);
}

// Protección CSRF (token de formulario), disponible en toda la aplicación
require_once __DIR__ . '/csrf.php';

// Configuración de la base de datos
define('DB_HOST', 'localhost');
define('DB_NAME', 'proyecto_bodega');
define('DB_USER', 'root');
define('DB_PASS', '');

define('BASE_URL', '/proyecto_bogeda');

try {
    // Cadena de conexión
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";

    $opciones = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,        // Lanzar excepciones en errores
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,   // Devolver arrays asociativos
        PDO::ATTR_EMULATE_PREPARES => false,                // Usar sentencias reales
    ];

    // Crear la instancia de conexión PDO
    $conexion = new PDO($dsn, DB_USER, DB_PASS, $opciones);
    $pdo = $conexion; 
    
} catch (PDOException $e) {
    // Manejo de error
    die("Error de conexión a la base de datos: " . $e->getMessage());
}

// Devuelve el ID de la fila insertada en historial_actividades (o null si no se registró nada),
// para que el controlador pueda completarla después con actualizarDetalleActividad() si la acción tiene éxito.
function registrarRendimientoAutomatico($conexion) {
    // Asegurar sesión activa
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Si no hay un usuario logueado, no registra nada
    if (!isset($_SESSION['usuario_id'])) {
        return null;
    }

    $id_usuario = $_SESSION['usuario_id'];

    // 1. Detectar automáticamente el módulo basándose en la URL o ruta del script
    $script_actual = $_SERVER['SCRIPT_NAME']; // Ej: /proyecto_bogeda/modules/usuarios/controller_usuarios.php
    $partes = explode('/', trim($script_actual, '/'));

    // Busca la carpeta del módulo (ej: 'usuarios', 'productos', etc.)
    $indice_modules = array_search('modules', $partes);
    $modulo = ($indice_modules !== false && isset($partes[$indice_modules + 1]))
                ? ucfirst($partes[$indice_modules + 1])
                : 'Sistema General';

    // 2. Detectar automáticamente la acción ejecutada y traducirla a un mensaje legible
    require_once __DIR__ . '/helper_actividades.php';
    $accionSolicitada = $_GET['accion'] ?? $_POST['accion'] ?? null;
    $accion = describirAccionHumana($modulo, $accionSolicitada);

    // Guardar en la base de datos usando PDO (historial_actividades es la tabla real de historial)
    return registrarActividad($conexion, $id_usuario, $modulo, $accion);
}

?>