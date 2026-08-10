<?php 
// 1. Cargar la configuración y el guardián de sesión
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// 2. Validar si el rol actual tiene acceso a este panel (1: Administrador, 2: Empleado)
if (($_SESSION['usuario_rol'] ?? null) != 1 && ($_SESSION['usuario_rol'] ?? null) != 2) {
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
include __DIR__ . '/../../inicio/layout/sidebar.php';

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
    <!-- Contenedor del contenido principal (al lado del sidebar) -->
    <div class="content-area">
        <!-- Caja blanca para centrar el texto -->
        <div class="welcome-box">
            <h1>Bienvenido Administrativo: <?php echo htmlspecialchars($nombreUsuario); ?></h1>
            <p>Tu rol en el sistema es: <strong><?php echo htmlspecialchars($rolUsuario); ?></strong></p>
        </div>
    </div>
    
</body>
</html>