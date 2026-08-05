<?php
// modules/login/auth.php
require_once __DIR__ . '/../../config/config.php';

$error = $_GET['error'] ?? '';
$mensajeError = '';
switch ($error) {
    case 'campos_vacios':
        $mensajeError = 'Por favor completa la cédula y la contraseña.';
        break;
    case 'credenciales_incorrectas':
        $mensajeError = 'Cédula o contraseña incorrectas.';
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
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema De Bodega</title>
    
    <!-- Enlace al archivo de estilos externo usando BASE_URL -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>
<body>

    <div class="login-box">
        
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