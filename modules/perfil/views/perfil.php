<?php
if (!isset($usuario)) {
    header("Location: ../controller_perfil.php?accion=ver");
    exit;
}
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

$imagenRuta    = !empty($usuario['imagen_url_Usuario']) ? $usuario['imagen_url_Usuario'] : 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
$nombreUsuario = $usuario['nombreCompleto'] ?? $usuario['nombre_usuario'] ?? 'Usuario';
$rolUsuario    = $usuario['nombre_rol'] ?? 'Administrador';

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - Proyecto Bodega</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">    
    <script>
        window.addEventListener('pageshow', function (event) {
            const navegacionAtras = event.persisted || 
                (window.performance && window.performance.navigation.type === 2) ||
                (performance.getEntriesByType && performance.getEntriesByType("navigation")[0]?.type === "back_forward");
            if (navegacionAtras) { window.location.reload(); }
        });
    </script>
</head>
<body class="body-bg profile-standalone">

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <main class="profile-main-container">

        <!-- TARJETA 1: FOTO DE PERFIL -->
        <div class="profile-card">
            <h2 class="profile-title">Foto de perfil</h2>
            <p class="profile-desc">Sube tu foto de perfil, un retrato en primer plano es ideal. No pongas un logo, queremos verte la cara.</p>
            
            <form action="<?php echo BASE_URL; ?>/modules/perfil/controller_perfil.php?accion=actualizar_foto" method="POST" enctype="multipart/form-data" class="profile-photo-form">
                <?php campoCSRF(); ?>
                <div class="photo-upload-container">
                    <img src="<?php echo htmlspecialchars($imagenRuta); ?>" alt="Foto actual" class="profile-avatar-preview">
                    
                    <div class="photo-upload-actions">
                        <label for="imagen" class="btn-upload-photo">SUBIR FOTO DE PERFIL</label>
                        <input type="file" id="imagen" name="imagen" accept="image/*" style="display: none;" onchange="this.form.submit()">
                        <span class="upload-hint">*Mínimo 500 x 500px</span>
                    </div>
                </div>
            </form>
        </div>

        <!-- TARJETA 2: DATOS DE USUARIO -->
        <div class="profile-card">
            <h2 class="profile-title">Datos de usuario</h2>
            <p class="profile-desc">Añade tus datos personales y de contacto.</p>
            
            <hr class="profile-divider">

            <form action="<?php echo BASE_URL; ?>/modules/perfil/controller_perfil.php?accion=actualizar_datos" method="POST" class="profile-data-form" autocomplete="off">
                <?php campoCSRF(); ?>
                <div class="profile-form-grid">
                    <!-- Nombre Completo -->
                    <input type="text" name="nombreCompleto" class="profile-input" value="<?php echo htmlspecialchars($usuario['nombreCompleto'] ?? ''); ?>" placeholder="Nombre Completo" required>
                    
                    <!-- Nombre de Usuario (Login) -->
                    <input type="text" name="nombre_usuario" class="profile-input" value="<?php echo htmlspecialchars($usuario['nombre_usuario'] ?? ''); ?>" placeholder="Nombre de Usuario" required>
                    
                    <!-- Cédula -->
                    <input type="text" name="cedula_usuario" class="profile-input" value="<?php echo htmlspecialchars($usuario['cedula_usuario'] ?? ''); ?>" placeholder="Cédula" required>
                    
                    <!-- Teléfono -->
                    <input type="tel" name="telefono_usuario" class="profile-input" value="<?php echo htmlspecialchars($usuario['telefono_usuario'] ?? ''); ?>" placeholder="Teléfono">
                    
                    <!-- Contraseña Nueva -->
                    <input type="password" name="nueva_contrasena" class="profile-input" placeholder="Contraseña (dejar en blanco para no cambiar)" autocomplete="new-password" minlength="8">
                </div>

                <div class="profile-form-actions">
                    <a href="<?php echo BASE_URL; ?>/modules/inicio/admin/admin_dashboard.php" class="btn-back-profile">Atrás</a>
                    <button type="submit" class="btn-save-profile">Guardar Cambios</button>
                </div>
            </form>
        </div>

    </main>

    <!-- Librería SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Notificaciones con SweetAlert2 -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const urlParams = new URLSearchParams(window.location.search);
            const exitoParam = urlParams.get('exito');
            const errorParam = urlParams.get('error');

            // Recibir variables dinámicas enviadas por el controlador PHP si existen
            const msgPhp = <?php echo !empty($msg) ? json_encode($msg) : 'null'; ?>;
            const errorPhp = <?php echo !empty($error) ? json_encode($error) : 'null'; ?>;

            // --- MANEJO DE ÉXITO ---
            if (exitoParam || msgPhp) {
                let mensajeExito = msgPhp || 'Cambios guardados correctamente.';

                if (exitoParam === 'foto_actualizada') {
                    mensajeExito = 'Foto de perfil actualizada con éxito.';
                } else if (exitoParam === 'datos_actualizados') {
                    mensajeExito = 'Datos personales actualizados correctamente.';
                }

                Swal.fire({
                    icon: 'success',
                    title: '¡Operación Exitosa!',
                    text: mensajeExito,
                    confirmButtonColor: '#2e7d32',
                    timer: 2500,
                    timerProgressBar: true
                });
            }

            // --- MANEJO DE ERROR ---
            if (errorParam || errorPhp) {
                let mensajeError = errorPhp || 'Ocurrió un error al procesar la solicitud.';

                if (errorParam === 'error_subida') {
                    mensajeError = 'No se pudo subir la imagen. Intenta nuevamente.';
                } else if (errorParam === 'formato_invalido') {
                    mensajeError = 'Formato de imagen no permitido. Usa JPG, PNG o GIF.';
                } else if (errorParam === 'campos_vacios') {
                    mensajeError = 'Por favor completa todos los campos requeridos.';
                } else if (errorParam === 'error_bd') {
                    mensajeError = 'Hubo un problema al guardar los cambios en la base de datos.';
                }

                Swal.fire({
                    icon: 'error',
                    title: 'Atención',
                    text: mensajeError,
                    confirmButtonColor: '#d33'
                });
            }

            // Limpieza de parámetros en la URL después de mostrar la alerta
            if (exitoParam || errorParam) {
                const newUrl = window.location.pathname;
                window.history.replaceState({}, document.title, newUrl);
            }
        });
    </script>
</body>
</html>