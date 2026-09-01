<?php
// modules/login/auth.php
require_once __DIR__ . '/../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cabeceras Anti-Caché (evita que el botón atrás/adelante del navegador muestre
// una versión guardada de este formulario en vez de volver a consultar el servidor)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// EFECTO REBOTE: Si el usuario ya está logueado (y esa sesión sigue vigente) y llega
// aquí (p.ej. con el botón atrás), lo devolvemos a su Dashboard en vez de mostrarle el
// formulario de login otra vez. sesionUsuarioActiva() ya descarta sesiones vencidas
// por inactividad, así que en ese caso simplemente se muestra el formulario normal.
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

$error = $_GET['error'] ?? '';
$mensajeError = '';
switch ($error) {
    case 'campos_vacios':
        $mensajeError = 'Por favor completa la cédula y la contraseña.';
        break;
    case 'credenciales_incorrectas':
        $mensajeError = 'Cédula O Contraseña Incorrecta';
        break;
    case 'usuario_inactivo':
        $mensajeError = 'Este usuario está inactivo. Contacta a un administrador.';
        break;
    case 'rol_no_permitido':
        $mensajeError = 'Tu rol no tiene acceso a este sistema.';
        break;
    case 'demasiados_intentos':
        $minutos = (int) ($_GET['minutos'] ?? 15);
        $mensajeError = "Demasiados intentos fallidos. Intenta de nuevo en {$minutos} minuto(s).";
        break;
    case 'inactividad':
        $mensajeError = 'Tu sesión se cerró automáticamente por inactividad. Vuelve a iniciar sesión.';
        break;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema De Bodega</title>
    
    <!-- Enlace al archivo de estilos externo usando BASE_URL -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <!-- Necesario para el icono del aviso flotante: esta pantalla no carga el sidebar -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<!-- Aviso flotante para lo que $mensajeError de acá arriba no cubre — en particular, un token
     CSRF vencido justo en ESTE formulario: esa redirección no trae ?error= (usa el flash de
     sesión), así que sin este include el aviso nunca se mostraría en esta pantalla.
     $mensajeSistemaSoloFlash en true porque $mensajeError ya cubre todos los ?error= que esta
     pantalla misma genera — sin la bandera, ese mismo texto aparecería duplicado. -->
<?php $mensajeSistemaSoloFlash = true; include ROOT_PATH . '/modules/inicio/layout/mensaje_sistema.php'; ?>

    <div class="login-box">

        <!-- Misma identidad que la pantalla de selección de rol, para que el paso de una a otra no
             se sienta como cambiar de sistema. -->
        <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_logo_lema.jpg"
             alt="Nutrium — ¡Alimentos para disfrutar más la vida!" class="marca-logo-lema">

        <h2>Iniciar Sesión</h2>
        <p>Ingrese sus credenciales para continuar</p>

        <!-- 1. Añadir autocomplete="off" al form -->
        <form action="<?php echo BASE_URL; ?>/modules/login/controller/UsuarioController.php" method="POST" autocomplete="off">
            
            <?php if (!empty($mensajeError)): ?>
                <div style="background-color:#fdecea; color:#d32f2f; border:1px solid #f5c6cb; border-radius:6px; padding:10px 14px; margin-bottom:16px; font-size:14px; text-align:center;">
                    <?php echo htmlspecialchars($mensajeError); ?>
                </div>
            <?php endif; ?>

            <?php campoCSRF(); ?>

            <div class="input-group">
                <label for="cedula">Cédula:</label>
                <!-- 2. Añadir autocomplete="off" -->
                <input type="number" id="cedula" name="cedula_usuario" required placeholder="Ingrese su cédula" autocomplete="off">
            </div>

            <div class="input-group">
                <label for="password">Contraseña:</label>
                <!-- 3. Añadir autocomplete="new-password" (truco para engañar a Chrome/Edge) -->
                <input type="password" id="password" name="contrasena_usuario" required placeholder="Ingrese su contraseña" autocomplete="new-password">
            </div>

            <button type="submit" class="btn-login">Ingresar</button>
            <button type="button" class="btn-back" onclick="window.location.href='<?php echo BASE_URL; ?>/public/login.php'">Volver</button>
        </form>

        <!-- 4. Script para vaciar los campos forzosamente si se devuelve con la flecha -->
        <script>
            window.addEventListener('pageshow', function() {
                document.getElementById('cedula').value = '';
                document.getElementById('password').value = '';
            });
        </script>
        
    </div>

</body>
</html>