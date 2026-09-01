<?php 
// 1. Cargar la configuración y el guardián de sesión
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// 2. Validar si el rol actual tiene acceso a este panel (Rol 3: Elevador)
if (($_SESSION['usuario_rol'] ?? null) != 3) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Control De Almacenamiento';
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
    <title>Panel Control De Almacenamiento - Proyecto Bodega</title>

    <!-- Hojas de estilo y fuentes de íconos -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- SCRIPT PARA BLOQUEAR LA FLECHA ATRÁS DEL NAVEGADOR -->
    <script>
        window.history.pushState(null, document.title, window.location.href);
        window.addEventListener('popstate', function (event) {
            window.history.pushState(null, document.title, window.location.href);
        });
    </script>
</head>
<body>

    <!-- 3. Inclusión del Menú Lateral Centralizado -->
    <?php include __DIR__ . '/../layout/sidebar.php'; ?>

    <!-- 4. Contenedor del contenido principal -->
    <div class="content-area">
        <div class="welcome-box">
            <!-- El puesto de trabajo de este rol: el almacén y quien lo opera. -->
            <img src="<?php echo BASE_URL; ?>/assets/img/bodega_colaborador.jpg"
                 alt="Colaborador de Nutrium en la bodega" class="welcome-hero">

            <h1>Bienvenido Control De Almacenamiento: <?php echo htmlspecialchars($nombreUsuario); ?></h1>
            <p>Tu rol en el sistema es: <strong><?php echo htmlspecialchars($rolUsuario); ?></strong></p>
        </div>
    </div>
    
</body>
</html>