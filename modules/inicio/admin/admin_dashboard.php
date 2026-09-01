<?php 
// 1. Cargar la configuración y el guardián de sesión
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// 2. Validar si el rol actual tiene acceso a este panel.
// OJO: esta lista debe coincidir con el enrutamiento tras el login (UsuarioController.php,
// auth.php y public/login.php). Si un rol se enruta aquí pero no figura en esta lista, se
// produce un bucle infinito de redirecciones: el panel lo manda a login.php y login.php,
// al ver la sesión activa, lo devuelve al panel.
// 1: Administrador · 2: Empleado · 5: Notificador
$rolesConAccesoAlPanel = [1, 2, 5];
if (!in_array(($_SESSION['usuario_rol'] ?? null), $rolesConAccesoAlPanel)) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';

$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    // Si es una URL externa (http) o ruta absoluta que empieza por '/', se deja intacta
    if (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0) {
        $imagenRuta = $imagenBD;
    } else {
        // Si es ruta relativa, la construimos usando BASE_URL
        $imagenRuta = BASE_URL . '/' . ltrim($imagenBD, '/');
    }
} else {
    $imagenRuta = $imagenDefault;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel - Proyecto Bodega</title>
    <!-- Tus estilos aquí -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        // 1. Insertamos la página actual en el historial para crear un "tope"
        window.history.pushState(null, document.title, window.location.href);

        // 2. Escuchamos el evento 'popstate' (que ocurre cuando se presiona la flecha atrás)
        window.addEventListener('popstate', function (event) {
            // 3. Cuando intentan volver, los empujamos de nuevo a la página actual
            window.history.pushState(null, document.title, window.location.href);
        });
    </script>

    <!-- SCRIPT PARA BLOQUEAR LA FLECHA ATRÁS -->
</head>
<body>

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — ver nota en formato_conciliador.php sobre el
// bug de Quirks Mode que causaba incluirlo antes del <!DOCTYPE html>.
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- Contenedor del contenido principal (al lado del sidebar) -->
    <div class="content-area">
      <!-- .panel-inicio agrupa el saludo y la galería en una sola columna: sin él, .content-area
           centraría cada bloque por separado y quedarían desalineados entre sí. -->
      <div class="panel-inicio">
        <!-- Caja blanca para centrar el texto -->
        <div class="welcome-box">
            <!-- La sede: a este panel llegan los roles administrativos, que no trabajan sobre el
                 piso de la bodega, así que la foto que corresponde es la de la empresa. -->
            <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_sede.jpg"
                 alt="Sede de Nutrium" class="welcome-hero">

            <!-- Encabezado neutro: a este panel llegan Administrador, Empleado y Notificador.
                 El rol real se muestra en la línea de abajo. -->
            <h1>Bienvenido: <?php echo htmlspecialchars($nombreUsuario); ?></h1>
            <p>Tu rol en el sistema es: <strong><?php echo htmlspecialchars($rolUsuario); ?></strong></p>
        </div>

        <?php
        // Galería de marcas con el conteo de SKU de cada una. Va en ESTE panel porque a él llegan
        // Administrador, Empleado y Notificador, que son los roles que mantienen el catálogo.
        include __DIR__ . '/../layout/marcas_portafolio.php';
        ?>
      </div>
    </div>
    
</body>
</html>