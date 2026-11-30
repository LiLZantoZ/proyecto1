<?php
// Autoloader de Composer, cargado para TODA la aplicación.
//
// Antes se pedía suelto en los 10 archivos que necesitaban PhpSpreadsheet o dompdf. Ahora hace
// falta desde el arranque, porque Eloquent y Blade se usan en cualquier módulo. Al ser
// require_once, los pedidos sueltos que quedan en esos archivos son inofensivos.
//
// Se comprobó que ninguna de las 326 funciones globales del proyecto choca con los 34 helpers
// globales de Illuminate (collect, env, value, tap...). Si alguna vez se agrega una función con
// uno de esos nombres, PHP corta con "Cannot redeclare" en el arranque.
require_once __DIR__ . '/../vendor/autoload.php';

// Entorno de la aplicación: en el servidor de producción, definir la variable de entorno
// APP_ENV=production (Apache SetEnv, panel de hosting, o Docker), sin tocar este archivo.
// Si no está definida, cae de vuelta a 'development' para no romper el entorno local (XAMPP).
// Controla si se muestran los errores de PHP en pantalla o se ocultan y quedan solo en el log.
define('APP_ENV', getenv('APP_ENV') ?: 'development');

// Zona horaria de la operación. Sin esto PHP usa la del php.ini, y el de XAMPP trae Europe/Berlin:
// de las 5 p. m. en adelante PHP creía que ya era el día siguiente (7 horas antes que MySQL, que
// está en hora de Colombia), y eso corría las fechas de "hoy": Día Juliano de los rótulos, citas,
// documentos de ruta y vencimientos. Lo detectó la suite (CitasTest). Igual que en Monterojo.
define('ZONA_HORARIA', getenv('ZONA_HORARIA') ?: 'America/Bogota');
date_default_timezone_set(ZONA_HORARIA);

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

// Red de seguridad para lo IMPREVISTO. Va acá arriba, antes que cualquier otra cosa que pueda
// fallar (incluida la conexión a la base), porque a partir de esta línea ningún error llega crudo
// al usuario: todos terminan en un aviso que dice qué pasó, qué hacer y con qué código reclamar.
// Los errores PREVISTOS siguen su camino de siempre (?error=codigo → config/mensajes.php).
require_once __DIR__ . '/errores.php';
registrarManejadoresDeError();

// Cookies de sesión seguras. Deben configurarse ANTES de la primera llamada a session_start()
// en toda la aplicación; por eso viven aquí, en el primer archivo que todos los módulos cargan.
if (session_status() === PHP_SESSION_NONE) {
    $conexionEsSegura = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    // En producción, forzar la cookie segura sin depender de la heurística de arriba
    // (que confía en X-Forwarded-Proto, un header que un cliente podría falsear si el
    // servidor PHP fuera alcanzable directamente sin pasar por el proxy/balanceador de confianza).
    //
    // SALVO que el servidor declare que no tiene HTTPS, con APP_PERMITIR_HTTP=1.
    //
    // Hace falta para el servidor en la red local de la bodega, que corre por http:// y
    // necesita el modo producción para no mostrarle errores de PHP a los usuarios. Sin esta
    // excepción, producción marca la cookie como `secure`, el navegador no la devuelve por HTTP,
    // y NADIE puede iniciar sesión: cada clic vuelve al login. No se nota en desarrollo, porque
    // ahí el modo es otro.
    //
    // El valor por defecto sigue siendo el seguro: un despliegue en internet que olvide la
    // variable fuerza la cookie como antes. La excepción hay que pedirla de forma explícita, y
    // tiene ese nombre para que quien la lea sepa lo que está aceptando — las contraseñas y la
    // sesión viajan sin cifrar por la red.
    if (APP_ENV === 'production' && getenv('APP_PERMITIR_HTTP') !== '1') {
        $conexionEsSegura = true;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $conexionEsSegura, // true automáticamente cuando el sitio corre bajo HTTPS
        'httponly' => true,              // JavaScript no puede leer la cookie de sesión
        'samesite' => 'Strict',
    ]);
}

// Cabeceras de seguridad HTTP, aplicadas a toda respuesta (este archivo se incluye en cada request)
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com data:; img-src 'self' data: https:; frame-ancestors 'none'");
if (!empty($conexionEsSegura)) {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
}

// Protección CSRF (token de formulario), disponible en toda la aplicación
require_once __DIR__ . '/csrf.php';

// Configuración de la base de datos. En producción, definir las variables de entorno
// DB_HOST/DB_USER/DB_PASS para no dejar credenciales reales en el repositorio; si no
// están definidas, cae de vuelta a los valores de desarrollo local (XAMPP).
// 127.0.0.1 y NO 'localhost', aunque parezcan lo mismo.
//
// Windows resuelve 'localhost' primero a la dirección IPv6 (::1). En el servidor de la bodega
// MySQL escucha solo en 127.0.0.1 (bind-address en my.ini, para cerrarlo a la red), así que el
// intento por ::1 es rechazado — y Windows reintenta durante unos 2 segundos antes de rendirse y
// probar IPv4. Medido: 2,06 s por 'localhost' contra 0,001 s por '127.0.0.1', y eso se pagaba en
// CADA página, porque cada petición abre su conexión.
//
// Un servidor en internet define DB_HOST por variable de entorno, así que este valor por defecto
// no le afecta.
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
// DB_NAME también sale del entorno: en un hosting compartido (Hostinger) el nombre de la base
// no lo elige uno, viene con el prefijo de la cuenta (u123456_bodega). Sin esto habría que
// editar este archivo en el servidor después de cada despliegue, que es justo lo que la
// configuración por entorno viene a evitar. En local sigue siendo 'proyecto_bodega'.
define('DB_NAME', getenv('DB_NAME') ?: 'proyecto_bodega');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

// Ruta de la aplicación DENTRO del dominio, sin barra al final. La usan 71 archivos para armar
// enlaces, el action de los formularios, las rutas de las imágenes y las redirecciones.
//
// En este XAMPP el proyecto vive en htdocs/proyecto_bogeda, así que la ruta es '/proyecto_bogeda'.
// En un servidor de verdad la aplicación casi siempre cuelga del dominio (https://elsitio.com/),
// y ahí el valor correcto es la cadena VACÍA. Si se dejara el valor de desarrollo, cada enlace,
// cada formulario y cada hoja de estilo apuntarían a /proyecto_bogeda/... que no existe.
//
// Se define con la variable de entorno BASE_URL:
//   · sin definir            → '/proyecto_bogeda' (desarrollo local, no hay que tocar nada)
//   · BASE_URL=""            → la aplicación está en la raíz del dominio
//   · BASE_URL="/bodega"     → está en una subcarpeta
//
// OJO con el ?: de aquí abajo, que a propósito NO se usa: la cadena vacía es un valor VÁLIDO
// (es justamente el caso "raíz del dominio") y ?: la trataría como "no definida", devolviendo el
// valor de desarrollo en el peor momento posible. Por eso se compara contra false, que es lo que
// getenv() devuelve cuando la variable realmente no existe.
function normalizarBaseUrl($valor) {
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '/') {
        return '';
    }
    // Una sola barra al principio y ninguna al final, escriban '/bodega', 'bodega' o '/bodega/'
    return '/' . trim($valor, '/');
}

$baseUrlEntorno = getenv('BASE_URL');
define('BASE_URL', normalizarBaseUrl($baseUrlEntorno === false ? '/proyecto_bogeda' : $baseUrlEntorno));

// Cierre de sesión automático por inactividad
define('TIEMPO_INACTIVIDAD_SEGUNDOS', 600); // 10 minutos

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

    // Eloquent (el ORM de Laravel) montado SOBRE ESTA MISMA conexión, para no abrir una
    // segunda. Ver la explicación completa en config/eloquent.php.
    require_once __DIR__ . '/eloquent.php';
    arrancarEloquent($pdo);
    
} catch (PDOException $e) {
    // El detalle (host, usuario, nombre de la base) no se le muestra a nadie: va al log junto a
    // la referencia. Antes esto era un die() con una línea de texto suelta sobre fondo blanco;
    // ahora sale en la misma pantalla que el resto de los cortes, y con un mensaje propio: que la
    // base no responda no es lo mismo que un fallo cualquiera, y lo que hay que hacer tampoco.
    $referenciaBD = referenciaDeError();
    registrarFalloEnLog($referenciaBD, 'Error de conexión a la base de datos', $e->getMessage());

    http_response_code(503);
    $avisoBD = [
        'mensaje'       => 'El sistema no se puede conectar a la base de datos.',
        'recomendacion' => 'Esto no es algo que se arregle reintentando: casi siempre es que el '
                         . 'servidor de base de datos (MySQL en XAMPP) está apagado. Avisale al '
                         . "administrador con este código: {$referenciaBD}.",
        'referencia'    => $referenciaBD,
    ];

    if (peticionEsperaJson()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error_app' => true] + $avisoBD, JSON_UNESCAPED_UNICODE);
    } else {
        imprimirPaginaDeFallo($avisoBD, detalleVisibleEnDesarrollo($e->getMessage()));
    }
    exit();
}

// Ruta absoluta en disco a la raíz del proyecto (carpeta que contiene /assets, /modules,
// /config, /public), útil para construir rutas de assetVersion() sin calcular un __DIR__
// distinto por archivo según cuán anidado esté.
define('ROOT_PATH', dirname(__DIR__));

// Parámetro de versión (?v=fecha de modificación) para añadir a los <script src="...">
// y <link rel="stylesheet" href="...">. Sin esto, el navegador puede seguir sirviendo una
// versión en caché después de actualizar el archivo en el servidor, y un cambio nuevo parece
// "no existir" aunque el código ya esté desplegado. $rutaAbsolutaArchivo es la ruta en disco
// (con __DIR__ o ROOT_PATH), no la URL.
function assetVersion($rutaAbsolutaArchivo) {
    return file_exists($rutaAbsolutaArchivo) ? filemtime($rutaAbsolutaArchivo) : time();
}

// URL de la foto de perfil que se muestra en el pie del sidebar.
//
// Este cálculo estaba copiado, palabra por palabra, en 24 vistas: diez líneas idénticas en
// cada archivo que abre una pantalla. Cambiar el avatar por defecto significaba editar 24
// archivos y no olvidarse de ninguno.
//
// El avatar por defecto era además un enlace directo a una imagen alojada en un blog externo
// (i.blogs.es): una petición a un servidor de terceros en cada carga de cada pantalla, que
// podía desaparecer o cambiar de contenido sin que nadie se enterara. Ahora es un SVG propio.
//
// $imagenBD es lo que hay guardado en usuarios.imagen_url_Usuario (normalmente vía
// $_SESSION['usuario_imagen']): puede venir vacío, como URL absoluta, como ruta que arranca
// en / , o como ruta relativa a la raíz del proyecto.
function rutaImagenPerfil($imagenBD) {
    if (empty($imagenBD)) {
        return BASE_URL . '/assets/img/avatar_por_defecto.svg';
    }
    // Absoluta (http/https) o ya empieza en la raíz del sitio: se deja intacta
    if (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0) {
        return $imagenBD;
    }
    return BASE_URL . '/' . ltrim($imagenBD, '/');
}

// Destruye por completo la sesión actual (variables, cookie y datos en el servidor),
// igual que hace modules/login/controller/logout.php.
function destruirSesionActual() {
    $_SESSION = array();

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_unset();
    session_destroy();
}

// Verifica si hay una sesión de usuario iniciada y aún vigente (no vencida por inactividad).
// Si estaba vencida, la destruye por completo antes de devolver false, para que el llamador
// simplemente trate el resultado como "no hay sesión". Si sigue vigente, renueva la marca
// de tiempo de última actividad.
function sesionUsuarioActiva() {
    if (!isset($_SESSION['usuario_id'])) {
        return false;
    }

    if (isset($_SESSION['ultima_actividad']) && (time() - $_SESSION['ultima_actividad']) > TIEMPO_INACTIVIDAD_SEGUNDOS) {
        destruirSesionActual();
        return false;
    }

    $_SESSION['ultima_actividad'] = time();
    return true;
}

// A qué panel de inicio va cada rol.
//
// ESTO VIVÍA COPIADO EN CUATRO ARCHIVOS: public/login.php, modules/login/auth.php,
// modules/inicio/admin/admin_dashboard.php y el controlador del login. Las cuatro copias tenían
// que decir lo mismo, y si una se olvidaba al agregar un rol el resultado no era un error sino
// un BUCLE INFINITO de redirecciones: el panel manda al login por no reconocer el rol, y el
// login, al ver la sesión activa, lo devuelve al panel.
//
// Devuelve null cuando el rol no tiene panel asignado; el llamador decide qué hacer con eso.
function panelDeInicioDelRol($idRol) {
    $paneles = [
        // Administrativo, Empleado, Notificador y Administrador comparten el panel genérico.
        1 => '/modules/inicio/admin/admin_dashboard.php',
        2 => '/modules/inicio/admin/admin_dashboard.php',
        5 => '/modules/inicio/admin/admin_dashboard.php',
        6 => '/modules/inicio/admin/admin_dashboard.php',
        3 => '/modules/inicio/elevador/elevador_dashboard.php',
        4 => '/modules/inicio/despacho/despacho_dashboard.php',
        // El Visitante entra desde afuera solo por las citas: su panel son las dos
        // pantallas de cargue y descargue, y nada más del sistema.
        7 => '/modules/inicio/visitante/visitante_dashboard.php',
    ];

    $ruta = $paneles[(int) $idRol] ?? null;
    return $ruta === null ? null : BASE_URL . $ruta;
}

// Los roles que entran al panel genérico. Sale de la misma tabla de arriba a propósito: es la
// lista que el propio panel usa para dejar pasar, y separarla la volvería a desincronizar.
function rolesDelPanelGeneral() {
    $roles = [];
    foreach ([1, 2, 3, 4, 5, 6, 7] as $idRol) {
        if (panelDeInicioDelRol($idRol) === BASE_URL . '/modules/inicio/admin/admin_dashboard.php') {
            $roles[] = $idRol;
        }
    }
    return $roles;
}
// Comprueba que la contraseña recibida sea la del usuario que tiene la sesión abierta.
//
// Para qué: delante de una acción que BORRA datos no alcanza con que haya una sesión válida. Una
// sesión abierta no prueba quién está en el teclado — alguien se levantó del puesto y la pantalla
// quedó adentro. Pedir la contraseña otra vez convierte "hay una sesión" en "está esta persona".
//
// Se pide la contraseña PROPIA de la cuenta y no una clave fija del sistema: una clave fija hay
// que guardarla en algún lado, se la terminan pasando entre todos, y el día que se filtra no se
// puede cambiar sin avisarle a la bodega entera. Además, así el registro de trazabilidad dice
// quién borró, no solo que alguien sabía la clave.
//
// Devuelve false si no hay sesión, si la cuenta ya no existe o si la contraseña no coincide. No
// distingue entre los tres casos a propósito: quien pregunta no tiene por qué averiguar cuál es.
function contrasenaDelUsuarioActualEsValida($pdo, $contrasena) {
    if (!isset($_SESSION['usuario_id']) || $contrasena === '' || $contrasena === null) {
        return false;
    }

    try {
        $stmt = $pdo->prepare("SELECT contrasena_usuario FROM usuarios WHERE id_usuario = :id LIMIT 1");
        $stmt->execute([':id' => $_SESSION['usuario_id']]);
        $hash = $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error al verificar la contraseña del usuario actual: ' . $e->getMessage());
        return false;
    }

    return $hash !== false && password_verify($contrasena, $hash);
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