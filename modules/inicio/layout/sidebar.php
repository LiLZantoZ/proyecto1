<?php
// Identificar el rol por ID (no por el nombre del rol, que puede cambiar)
$esElevador = (($_SESSION['usuario_rol'] ?? 0) == 3);
$esAdministrador = (($_SESSION['usuario_rol'] ?? 0) == 1);
$esDespacho = (($_SESSION['usuario_rol'] ?? 0) == 4);
$esEmpleado = (($_SESSION['usuario_rol'] ?? 0) == 2);

// Definir dinámicamente la ruta de Inicio según el rol
if ($esElevador) {
    $rutaInicio = BASE_URL . '/modules/inicio/elevador/elevador_dashboard.php';
} else if ($esDespacho) {
    $rutaInicio = BASE_URL . '/modules/inicio/despacho/despacho_dashboard.php';
} else {
    $rutaInicio = BASE_URL . '/modules/inicio/admin/admin_dashboard.php';
}
?>

<!-- Estilos del Sidebar y CDN de FontAwesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>/modules/inicio/layout/style_sidebar.css">

<!-- Campana de notificaciones flotante (visible en todos los módulos) -->
<?php include __DIR__ . '/../../notificaciones/layout/campana_notificaciones.php'; ?>

<main class="body-bg">
    <aside class="sidebar">
        <!-- Cabecera / Logo -->
        <div class="sidebar-header">
            <div class="logo-box">
                <img src="<?php echo BASE_URL; ?>/assets/img/logonutrium.png" alt="Logo Nutrium">
            </div>
            <span class="logo-text">Menu Principal</span>
        </div>

        <!-- Opciones de Navegación -->
        <nav class="sidebar-nav">
            <a href="<?php echo $rutaInicio; ?>" class="nav-link">
                <i class="fa-solid fa-house"></i>
                <span>Inicio</span>
            </a>

            <!-- Opción oculta para los roles Elevador, Despacho y Empleado (solo Administrador) -->
            <?php if (!$esElevador && !$esDespacho && !$esEmpleado): ?>
                <a href="<?php echo BASE_URL; ?>/modules/usuarios/views/usuarios.php" class="nav-link">
                    <!-- Cambiado por un ícono coherente para usuarios -->
                    <i class="fa-solid fa-users"></i>
                    <span>Administrar Usuarios</span>
                </a>
            <?php endif; ?>

            <!-- Oculto para Despacho hasta que se definan sus permisos -->
            <?php if (!$esDespacho): ?>
                <a href="<?php echo BASE_URL; ?>/modules/posiciones/views/posiciones.php" class="nav-link">
                    <i class="fa-solid fa-location-dot"></i>
                    <span>Administrar Posiciones</span>
                </a>

                <a href="<?php echo BASE_URL; ?>/modules/productos/views/productos.php" class="nav-link">
                    <i class="fa-regular fa-chart-bar"></i>
                    <span>Administrar Productos</span>
                </a>
            <?php endif; ?>

            <!-- Opción exclusiva para el rol Administrador -->
            <?php if ($esAdministrador): ?>
                <a href="<?php echo BASE_URL; ?>/modules/tienda/views/tienda.php" class="nav-link">
                    <i class="fa-solid fa-store"></i>
                    <span>Administrar Tienda</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/modules/inventario/views/conteo_inventario.php" class="nav-link">
                    <i class="fa-solid fa-clipboard-check"></i>
                    <span>Confirmar Inventario</span>
                </a>
            <?php endif; ?>

            <!-- Nuevo Módulo de Notificaciones accesible para todos -->
            <a href="<?php echo BASE_URL; ?>/modules/notificaciones/views/notificaciones.php" class="nav-link">
                <i class="fa-solid fa-bell"></i>
                <span>Notificaciones</span>
            </a>

            <!-- Opción oculta para los roles Control De Almacenamiento, Despacho y Empleado (solo Administrador) -->
            <?php if (!$esElevador && !$esDespacho && !$esEmpleado): ?>
                <a href="<?php echo BASE_URL; ?>/modules/trazabilidad/views/trazabilidad.php" class="nav-link">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Trazabilidad</span>
                </a>
            <?php endif; ?>

            <!-- Estadísticas de rendimiento: exclusivo Administrador -->
            <?php if ($esAdministrador): ?>
                <a href="<?php echo BASE_URL; ?>/modules/rendimiento/views/rendimiento.php" class="nav-link">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>Rendimiento</span>
                </a>
            <?php endif; ?>

            <a href="<?php echo BASE_URL; ?>/modules/login/controller/logout.php" class="nav-link nav-link-logout">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Cerrar Sesión</span>
            </a>
        </nav>

        <!-- Perfil de Usuario al Pie -->
        <div class="sidebar-footer">
            <img src="<?php echo htmlspecialchars($imagenRuta ?? ''); ?>" 
                alt="Avatar de <?php echo htmlspecialchars($nombreUsuario ?? 'Usuario'); ?>" 
                class="user-avatar">
                
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($nombreUsuario ?? 'Usuario'); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($rolUsuario ?? 'Rol'); ?></span>

                <!-- Botón oculto para el rol Elevador -->
                <?php if (!$esElevador): ?>
                    <a href="<?php echo BASE_URL; ?>/modules/perfil/controller_perfil.php?accion=ver" class="btn-edit-profile">
                        Editar Perfil
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </aside>
</main>

<!-- Cierre de sesión automático por inactividad (respaldado también por el servidor en config/auth_guard.php) -->
<script>
    (function () {
        var URL_LOGOUT_INACTIVIDAD = '<?php echo BASE_URL; ?>/modules/login/controller/logout.php?motivo=inactividad';
        var LIMITE_INACTIVIDAD_MS = <?php echo TIEMPO_INACTIVIDAD_SEGUNDOS * 1000; ?>;
        var temporizadorInactividad;

        function cerrarSesionPorInactividad() {
            window.location.href = URL_LOGOUT_INACTIVIDAD;
        }

        function reiniciarTemporizadorInactividad() {
            clearTimeout(temporizadorInactividad);
            temporizadorInactividad = setTimeout(cerrarSesionPorInactividad, LIMITE_INACTIVIDAD_MS);
        }

        ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (evento) {
            document.addEventListener(evento, reiniciarTemporizadorInactividad, { passive: true });
        });

        reiniciarTemporizadorInactividad();
    })();
</script>