<?php
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../../inventario/model_conteo_inventario.php';

// $esElevador y $esDespacho se conservan como comparación directa de rol porque enrutan
// (a qué dashboard va cada quien), no autorizan una acción de negocio — igual que en los
// controladores de login. La visibilidad de cada enlace del menú sí usa tienePermiso().
$esElevador = (($_SESSION['usuario_rol'] ?? 0) == 3);
$esDespacho = (($_SESSION['usuario_rol'] ?? 0) == 4);

// "Confirmar Inventario" también aparece sin el permiso 'modulo_inventario' si un administrador
// asignó a este usuario algún pasillo/sección de conteo (ver Asignación De Personal) — el acceso
// condicional se explica en modules/inventario/views/conteo_inventario.php.
$tieneAccesoInventario = tienePermiso('modulo_inventario');
if (!$tieneAccesoInventario) {
    $modeloSidebarInventario = new ConteoInventarioModel();
    $conteoSidebarActual = $modeloSidebarInventario->obtenerOCrearConteoActual();
    $tieneAccesoInventario = $modeloSidebarInventario->tieneAsignacionActiva($_SESSION['usuario_id'] ?? null, $conteoSidebarActual['id_conteo']);
}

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
<link rel="stylesheet" href="<?php echo BASE_URL; ?>/modules/inicio/layout/style_sidebar.css?v=<?php echo assetVersion(ROOT_PATH . '/modules/inicio/layout/style_sidebar.css'); ?>">

<!-- Campana de notificaciones flotante (visible en todos los módulos) -->
<?php include __DIR__ . '/../../notificaciones/layout/campana_notificaciones.php'; ?>

<!-- Aviso flotante del resultado de la última acción (guardado, error, permiso denegado...).
     Va acá porque el sidebar lo incluyen todas las vistas: así cualquier controlador que redirija
     con ?error= o ?exito= muestra el aviso sin que haya que tocar su pantalla. -->
<?php include __DIR__ . '/mensaje_sistema.php'; ?>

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
            <?php if (tienePermiso('modulo_usuarios')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/usuarios/views/usuarios.php" class="nav-link">
                    <!-- Cambiado por un ícono coherente para usuarios -->
                    <i class="fa-solid fa-users"></i>
                    <span>Administrar Usuarios</span>
                </a>
            <?php endif; ?>

            <!-- Antes ambos enlaces colgaban de un mismo `if (!$esDespacho)`. Ahora cada uno tiene
                 su permiso, porque el rol Notificador necesita Productos pero NO Posiciones.
                 modulo_posiciones/modulo_productos se otorgaron a Administrador, Empleado y
                 Control De Almacenamiento, así que para esos roles no cambia nada. -->
            <?php if (tienePermiso('modulo_posiciones')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/posiciones/views/posiciones.php" class="nav-link">
                    <i class="fa-solid fa-location-dot"></i>
                    <span>Administrar Posiciones</span>
                </a>
            <?php endif; ?>

            <?php if (tienePermiso('modulo_productos')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/productos/views/productos.php" class="nav-link">
                    <i class="fa-regular fa-chart-bar"></i>
                    <span>Administrar Productos</span>
                </a>
            <?php endif; ?>

            <!-- Notificaciones: lo ven todos MENOS Despacho, que no trabaja ni vencimientos ni
                 productos nuevos (pedido del usuario 2026-08-19). La campana flotante sigue
                 apareciendo para todos; esto solo saca el enlace del menú. Va justo debajo de
                 Administrar Productos (pedido del usuario 2026-08-19, segunda pasada). -->
            <?php if (tienePermiso('modulo_notificaciones')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/notificaciones/views/notificaciones.php" class="nav-link">
                    <i class="fa-solid fa-bell"></i>
                    <span>Notificaciones</span>
                </a>
            <?php endif; ?>

            <!-- Cada enlace verifica su propio permiso de módulo, hoy ambos solo Administrador -->
            <?php if (tienePermiso('modulo_tienda')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/tienda/views/tienda.php" class="nav-link">
                    <i class="fa-solid fa-store"></i>
                    <span>Administrar Tienda</span>
                </a>
            <?php endif; ?>
            <?php if ($tieneAccesoInventario): ?>
                <a href="<?php echo BASE_URL; ?>/modules/inventario/views/conteo_inventario.php" class="nav-link">
                    <i class="fa-solid fa-clipboard-check"></i>
                    <span>Confirmar Inventario</span>
                </a>
            <?php endif; ?>

            <!-- Opción oculta para los roles Control De Almacenamiento, Despacho y Empleado (solo Administrador) -->
            <?php if (tienePermiso('modulo_trazabilidad')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/trazabilidad/views/trazabilidad.php" class="nav-link">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Trazabilidad</span>
                </a>
            <?php endif; ?>

            <!-- Estadísticas de rendimiento: exclusivo Administrador -->
            <?php if (tienePermiso('modulo_rendimiento')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/rendimiento/views/rendimiento.php" class="nav-link">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>Rendimiento</span>
                </a>
            <?php endif; ?>

            <!-- Formato Conciliador (notificación de producción): exclusivo Administrador -->
            <?php if (tienePermiso('modulo_formato_conciliador')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/formato_conciliador/views/formato_conciliador.php" class="nav-link">
                    <i class="fa-solid fa-file-signature"></i>
                    <span>Formato Conciliador</span>
                </a>
            <?php endif; ?>

            <!-- Módulo Despacho: replica el flujo del Excel "CONSOLIDADOS PLANILLA LOCALES"
                 (Corte -> Programación). Cada pantalla tiene su propio permiso, hoy otorgados al
                 Administrador y al rol Despacho. -->
            <?php if (tienePermiso('modulo_despacho_corte')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/corte.php" class="nav-link">
                    <i class="fa-solid fa-scissors"></i>
                    <span>Corte</span>
                </a>
            <?php endif; ?>

            <!-- Export crudo de SAP tal como lo entrega Mike, sin normalizar en la pestaña CORTE
                 (ver nota en scripts/crear_tablas_despacho.php). Es solo de consulta. -->
            <?php if (tienePermiso('modulo_despacho_pedidos')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/pedidos.php" class="nav-link">
                    <i class="fa-solid fa-cart-shopping"></i>
                    <span>Pedidos</span>
                </a>
            <?php endif; ?>

            <?php if (tienePermiso('modulo_despacho_programacion')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/programacion.php" class="nav-link">
                    <i class="fa-solid fa-truck-fast"></i>
                    <span>Programación</span>
                </a>
            <?php endif; ?>

            <?php if (tienePermiso('modulo_despacho_programacion')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/pendientes.php" class="nav-link">
                    <i class="fa-solid fa-clipboard-list"></i>
                    <span>Pedidos Pendientes</span>
                </a>
            <?php endif; ?>

            <!-- Réplica de la hoja "FORMATO A": control de despacho por vehículo (conductor,
                 horas, temperatura, precintos). A diferencia de Programación, esto SÍ se guarda
                 como registro de auditoría. -->
            <?php if (tienePermiso('modulo_despacho_formato_a')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/formato_a.php" class="nav-link">
                    <i class="fa-solid fa-truck-ramp-box"></i>
                    <span>Formato A</span>
                </a>
            <?php endif; ?>

            <!-- Historial de Pedidos: los mismos controles de despacho de Formato A pero de solo
                 lectura (única acción: ver/imprimir). Permiso propio para poder dar la consulta
                 del histórico sin dejar crear ni borrar. -->
            <?php if (tienePermiso('modulo_despacho_historial')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/historial.php" class="nav-link">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Historial de Pedidos</span>
                </a>
            <?php endif; ?>

            <?php if (tienePermiso('modulo_despacho_clientes')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/clientes.php" class="nav-link">
                    <i class="fa-solid fa-address-book"></i>
                    <span>Clientes</span>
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