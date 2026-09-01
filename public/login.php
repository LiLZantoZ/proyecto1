<?php
// Cargar la configuración para tener acceso a BASE_URL (asumiendo que este archivo está dentro de la carpeta /public/)
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cabeceras Anti-Caché
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// EFECTO REBOTE: Si el usuario ya está logueado (y esa sesión sigue vigente) y llega aquí,
// lo devolvemos a su Dashboard. Si la sesión ya venció por inactividad, sesionUsuarioActiva()
// la destruye y aquí simplemente se muestra la pantalla normal de selección de rol.
if (sesionUsuarioActiva()) {
    // El rol 5 (Notificador) usa el mismo panel genérico que Administrador/Empleado
    if ($_SESSION['usuario_rol'] == 1 || $_SESSION['usuario_rol'] == 2 || $_SESSION['usuario_rol'] == 5) {
        header("Location: " . BASE_URL . "/modules/inicio/admin/admin_dashboard.php");
        exit();
    } else if ($_SESSION['usuario_rol'] == 3) {
        header("Location: " . BASE_URL . "/modules/inicio/elevador/elevador_dashboard.php");
        exit();
    } else if ($_SESSION['usuario_rol'] == 4) {
        header("Location: " . BASE_URL . "/modules/inicio/despacho/despacho_dashboard.php");
        exit();
    }
}
?>  

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Selección de Rol - Sistema de Bodegas</title>
    
    <!-- Enlace al archivo de estilos externo usando BASE_URL -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <!-- Necesario para el icono del aviso flotante: esta pantalla no carga el sidebar -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<!-- Aviso de por qué se llegó acá (sesión vencida, acceso denegado...). Antes esos redirect
     traían ?error= y esta pantalla no lo miraba: el usuario aterrizaba sin ninguna explicación. -->
<?php include ROOT_PATH . '/modules/inicio/layout/mensaje_sistema.php'; ?>

    <div class="main-container">
        <!-- Logo con el lema: es la primera pantalla del sistema, así que acá va la identidad
             completa de la marca y no solo el isotipo. -->
        <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_logo_lema.jpg"
             alt="Nutrium — ¡Alimentos para disfrutar más la vida!" class="marca-logo-lema">

        <!-- Título superior centrado -->
        <h1>Bienvenido al sistema de bodegas</h1>
        
        <!-- Contenedor que alinea los botones uno al lado del otro -->
        <div class="buttons-container">
            
            <!-- Grupo del botón Administrativo -->
            <div class="role-group">
                <!-- Se agrega el evento onclick con BASE_URL para redirigir al formulario -->
                <button class="role-btn" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/login/auth.php'">
                    Entrar
                </button>

                
                <p class="role-label">Administrativo</p>
            </div>

            <!-- Grupo del botón Elevador -->
            <div class="role-group">
                <!-- Se agrega el evento onclick con BASE_URL para redirigir al formulario -->
                <button class="role-btn" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/login/auth.php'">
                    Entrar
                </button>
                <p class="role-label">Control De Almacenamiento</p>
            </div>

            <!-- Grupo del botón Despacho -->
            <div class="role-group">
                <!-- Se agrega el evento onclick con BASE_URL para redirigir al formulario -->
                <button class="role-btn" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/login/auth.php'">
                    Entrar
                </button>
                <p class="role-label">Despacho</p>
            </div>

            <!-- Grupo del botón Notificador (registra la producción: productos + Formato Conciliador) -->
            <div class="role-group">
                <button class="role-btn" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/login/auth.php'">
                    Entrar
                </button>
                <p class="role-label">Notificador</p>
            </div>

        </div>

        <!-- Las marcas que se manejan en la bodega. Da contexto de qué mueve el sistema, y de paso
             cierra la tarjeta con algo de color en vez de terminar en un borde suelto. -->
        <div class="marcas-pie">
            <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_marcas.jpg"
                 alt="Marcas: Tostao, Bilac, Bary, Nature Baby, Doña Guayaba, Pompeya">
        </div>
    </div>

</body>
</html>