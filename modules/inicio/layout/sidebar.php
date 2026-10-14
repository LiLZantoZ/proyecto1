<?php
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../../inventario/model_conteo_inventario.php';

// $esElevador y $esDespacho se conservan como comparación directa de rol porque enrutan
// (a qué dashboard va cada quien), no autorizan una acción de negocio — igual que en los
// controladores de login. La visibilidad de cada enlace del menú sí usa tienePermiso().
$esElevador  = (($_SESSION['usuario_rol'] ?? 0) == 3);
$esDespacho  = (($_SESSION['usuario_rol'] ?? 0) == 4);
$esVisitante = (($_SESSION['usuario_rol'] ?? 0) == 7);

// "Confirmar Inventario" también aparece sin el permiso 'modulo_inventario' si un administrador
// asignó a este usuario algún pasillo/sección de conteo (ver Asignación De Personal) — el acceso
// condicional se explica en modules/inventario/views/conteo_inventario.php.
$tieneAccesoInventario = tienePermiso('modulo_inventario');
if (!$tieneAccesoInventario) {
    $modeloSidebarInventario = new ConteoInventarioModel();
    $conteoSidebarActual = $modeloSidebarInventario->obtenerOCrearConteoActual();
    $tieneAccesoInventario = $modeloSidebarInventario->tieneAsignacionActiva($_SESSION['usuario_id'] ?? null, $conteoSidebarActual['id_conteo']);
}

// La ruta de Inicio sale de la misma función que decide a dónde va cada rol al entrar
// (config/config.php). Escribirla otra vez acá era pedir que un día el logo llevara a un
// panel y el login a otro.
$rutaInicio = panelDeInicioDelRol($_SESSION['usuario_rol'] ?? null)
           ?? BASE_URL . '/modules/inicio/admin/admin_dashboard.php';
?>

<!-- Estilos del Sidebar y CDN de FontAwesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>/modules/inicio/layout/style_sidebar.css?v=<?php echo assetVersion(ROOT_PATH . '/modules/inicio/layout/style_sidebar.css'); ?>">

<?php if ($esElevador): ?>
    <!-- Vista de tablet para Control De Almacenamiento. Se carga desde acá y no desde cada
         vista porque el sidebar lo incluyen todas: así queda cubierta cualquier pantalla que
         ese rol abra, incluidas las que se agreguen después. El archivo entero está dentro de
         un @media de 768–1366 px, así que desde un computador no cambia nada. -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/tablet_almacenamiento.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/tablet_almacenamiento.css'); ?>">
<?php endif; ?>

<!-- Campana de notificaciones flotante (visible en todos los módulos menos para el
     Visitante: es alguien de afuera, no participa de ningún flujo interno y la campana
     le quedaría siempre vacía). -->
<?php if (!$esVisitante): ?>
    <?php include __DIR__ . '/../../notificaciones/layout/campana_notificaciones.php'; ?>
<?php endif; ?>

<!-- Chatbot flotante con IA (visible en todos los módulos) -->
<?php include __DIR__ . '/../../chatbot/layouts/chat_widget.php'; ?>

<!-- Red de seguridad del navegador: deja en window las funciones leerJson() y
     avisarFalloDeOperacion() que usan los scripts de cada módulo, y atrapa los errores de
     JavaScript que nadie atrapó. Va acá, y no al final de cada vista, por dos motivos: tiene que
     estar definida ANTES que el script del módulo que la llama, y tiene que cargarse en todas las
     pantallas sin depender de que alguien se acuerde de agregarla. -->
<script src="<?php echo BASE_URL; ?>/assets/js/avisos.js?v=<?php echo assetVersion(ROOT_PATH . '/assets/js/avisos.js'); ?>"></script>

<!-- Aviso flotante del resultado de la última acción (guardado, error, permiso denegado...).
     Va acá porque el sidebar lo incluyen todas las vistas: así cualquier controlador que redirija
     con ?error= o ?exito= muestra el aviso sin que haya que tocar su pantalla. -->
<?php include __DIR__ . '/mensaje_sistema.php'; ?>

<?php if ($esElevador): ?>
    <!-- Solo se ven en tablet vertical (lo decide el CSS): ahí el menú se pliega fuera de
         pantalla porque sus 260 px se comen un tercio del ancho. En horizontal y en
         computador quedan ocultos y la barra sigue a la vista. -->
    <button type="button" class="btn-menu-tablet" id="btn-menu-tablet"
            aria-label="Abrir el menú" aria-expanded="false" aria-controls="sidebar-principal">
        <i class="fa-solid fa-bars"></i>
    </button>
    <div class="fondo-menu-tablet" id="fondo-menu-tablet"></div>
<?php endif; ?>

<main class="body-bg">
    <aside class="sidebar" id="sidebar-principal">
        <!-- Cabecera / Logo.
             La marca completa en su banda verde, en vez del isotipo suelto junto al texto "Menu
             Principal": el sidebar es blanco, así que la banda verde de la imagen le da el color
             de la marca y ya identifica al sistema sin necesitar la etiqueta. -->
        <div class="sidebar-header">
            <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_wordmark_verde.jpg"
                 alt="Nutrium" class="sidebar-marca">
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
            <?php if (tienePermiso('modulo_citas')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/citas/views/citas.php" class="nav-link">
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>Agenda de Citas</span>
                </a>
            <?php endif; ?>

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

            <!-- Módulo Despacho: replica el flujo del Excel "CONSOLIDADOS PLANILLA LOCALES".
                 Cada pantalla tiene su propio permiso, hoy otorgados al Administrador y al rol
                 Despacho.
                 El ORDEN de estas entradas lo fijó el usuario (2026-08-25) y sigue el recorrido
                 real de un pedido: llega de SAP (Pedidos), se anexa al Corte, se le asigna
                 vehículo (Programación), se controla lo que falta salir (Pedidos Pendientes), se
                 alista (Picking) y se cierra el control de despacho (Formato A). Lo de después son
                 pantallas de consulta. -->

            <!-- Export crudo de SAP tal como lo entrega Mike, sin normalizar en la pestaña CORTE
                 (ver nota en scripts/crear_tablas_despacho.php). Es solo de consulta. -->
            <?php if (tienePermiso('modulo_despacho_pedidos')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/pedidos.php" class="nav-link">
                    <i class="fa-solid fa-cart-shopping"></i>
                    <span>Pedidos</span>
                </a>
            <?php endif; ?>

            <?php if (tienePermiso('modulo_despacho_corte')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/corte.php" class="nav-link">
                    <i class="fa-solid fa-scissors"></i>
                    <span>Corte</span>
                </a>
            <?php endif; ?>

            <!-- Facturación: la hoja motor del Excel, una fila por LÍNEA de pedido. Va después de
                 Corte porque es lo que el archivo calcula a partir de él. -->
            <?php if (tienePermiso('modulo_despacho_facturacion')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/facturacion.php" class="nav-link">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span>Facturación</span>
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

            <!-- Picking: la lista de alistamiento de un vehículo (hoja "Formato PIKING" del Excel),
                 de donde se descarga el FORMATO P que se le entrega al alistador. -->
            <?php if (tienePermiso('modulo_despacho_picking')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/picking.php" class="nav-link">
                    <i class="fa-solid fa-boxes-packing"></i>
                    <span>Picking</span>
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

            <!-- Consolidado Comercial: la hoja "ConsolidadoComercia" del Excel — el mismo despacho
                 que Picking pero totalizado por SKU en vez de abierto por cliente. -->
            <?php if (tienePermiso('modulo_despacho_consolidado')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/consolidado_comercial.php" class="nav-link">
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Consolidado Comercial</span>
                </a>
            <?php endif; ?>

            <!-- Documentos de Ruta: las hojas RUTERO, PLANILLAS, INFORME, PRIORIDADES y
                 Trazabilidad, en una sola pantalla con pestañas (ver la nota de documentos_ruta.php
                 sobre por qué no son cinco entradas del menú). -->
            <?php if (tienePermiso('modulo_despacho_documentos')): ?>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/documentos_ruta.php" class="nav-link">
                    <i class="fa-solid fa-route"></i>
                    <span>Documentos de Ruta</span>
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

        <script>
            // Marca en qué pantalla está parado el usuario. La clase .nav-link.active existía en
            // la hoja de estilos desde siempre pero nadie se la ponía a ningún enlace, así que los
            // 15 ítems se veían idénticos y no había forma de saber dónde uno estaba.
            //
            // Se resuelve acá y no en PHP para no tener que tocar los 15 <a> uno por uno: así
            // cualquier módulo que se agregue al menú después queda cubierto sin hacer nada.
            (function () {
                const actual = window.location.pathname.replace(/\/+$/, '');
                document.querySelectorAll('.sidebar-nav .nav-link').forEach(function (enlace) {
                    // Cerrar Sesión no es una pantalla: nunca se queda marcado.
                    if (enlace.classList.contains('nav-link-logout')) { return; }
                    const destino = new URL(enlace.href, window.location.origin).pathname.replace(/\/+$/, '');
                    if (destino === actual) { enlace.classList.add('active'); }
                });
            })();
        </script>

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
<?php if ($esElevador): ?>
<script>
    // Menú plegable de la vista de tablet (solo aplica en vertical; en horizontal el botón está
    // oculto por CSS y este código no llega a hacer nada). No usa ninguna librería: es abrir y
    // cerrar una clase.
    (function () {
        const boton   = document.getElementById('btn-menu-tablet');
        const menu    = document.getElementById('sidebar-principal');
        const cortina = document.getElementById('fondo-menu-tablet');
        if (!boton || !menu || !cortina) { return; }

        function abrir(mostrar) {
            menu.classList.toggle('sidebar-abierto', mostrar);
            cortina.classList.toggle('activo', mostrar);
            boton.setAttribute('aria-expanded', mostrar ? 'true' : 'false');
        }

        boton.addEventListener('click', function () {
            abrir(!menu.classList.contains('sidebar-abierto'));
        });
        // Tocar fuera cierra: en una tablet es más natural que buscar un botón de cerrar
        cortina.addEventListener('click', function () { abrir(false); });
        // Al elegir una opción el menú se va solo, si no tapa la pantalla que se acaba de abrir
        menu.querySelectorAll('.nav-link').forEach(function (enlace) {
            enlace.addEventListener('click', function () { abrir(false); });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { abrir(false); }
        });
        // Si gira la tablet a horizontal, el menú vuelve a estar fijo: se limpia el estado para
        // que la cortina no quede tapando la pantalla.
        window.matchMedia('(orientation: landscape)').addEventListener('change', function (e) {
            if (e.matches) { abrir(false); }
        });
    })();
</script>
<?php endif; ?>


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