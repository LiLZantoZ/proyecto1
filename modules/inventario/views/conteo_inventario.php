<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../model_conteo_inventario.php';

// Este módulo es exclusivo del rol Administrador (id_rol = 1)
if (($_SESSION['usuario_rol'] ?? null) != 1) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$model = new ConteoInventarioModel();

// Conteo (ciclo de 20 días) vigente; se crea uno nuevo automáticamente si el anterior ya venció
$conteo = $model->obtenerOCrearConteoActual();
$infoConteo = $model->obtenerInfoConteo($conteo);
$colaboradores = $model->obtenerColaboradores();
$usuarios = $model->obtenerUsuariosActivos();

$tabActiva = $_GET['tab'] ?? 'conteo';
if (!in_array($tabActiva, ['conteo', 'asignaciones', 'stock-sap', 'reconciliacion'], true)) {
    $tabActiva = 'conteo';
}

// Datos específicos de cada pestaña
if ($tabActiva === 'conteo') {
    $posiciones = $model->obtenerPosicionesConRegistros($conteo['id_conteo']);
    $stats = $model->obtenerEstadisticasConteo($conteo['id_conteo']);
} elseif ($tabActiva === 'asignaciones') {
    $asignaciones = $model->obtenerAsignaciones($conteo['id_conteo']);
} elseif ($tabActiva === 'stock-sap') {
    $ultimaCarga = $model->obtenerUltimaCargaStock($conteo['id_conteo']);
} elseif ($tabActiva === 'reconciliacion') {
    $reconciliacion = $model->obtenerReconciliacion($conteo['id_conteo']);
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';

$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    if (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0) {
        $imagenRuta = $imagenBD;
    } else {
        $imagenRuta = BASE_URL . '/' . ltrim($imagenBD, '/');
    }
} else {
    $imagenRuta = $imagenDefault;
}

// Incluir el sidebar
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmación De Inventario - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <main class="content-area-tienda">

        <!-- 1. CABECERA -->
        <header class="posiciones-header">
            <div class="posiciones-titulo-stats">
                <h2>Confirmación De Inventario</h2>
                <p class="info-conteo-inventario">
                    Conteo iniciado el <?php echo date('d/m/Y', strtotime($conteo['fecha_inicio'])); ?>
                    · Se reinicia en <span id="dias-restantes-conteo"><?php echo $infoConteo['dias_restantes']; ?></span> día(s)
                </p>
            </div>

            <a href="<?php echo BASE_URL; ?>/modules/inventario/controller_conteo_inventario.php?accion=exportar_excel" class="btn-crear-posicion" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-file-excel"></i> Exportar Excel
            </a>
        </header>

        <!-- 2. PESTAÑAS -->
        <nav class="tabs-inventario">
            <a href="?tab=conteo" class="tab-inventario<?php echo $tabActiva === 'conteo' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-clipboard-check"></i> Conteo
            </a>
            <a href="?tab=asignaciones" class="tab-inventario<?php echo $tabActiva === 'asignaciones' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-users"></i> Asignación De Personal
            </a>
            <a href="?tab=stock-sap" class="tab-inventario<?php echo $tabActiva === 'stock-sap' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-upload"></i> Cargar Stock SAP
            </a>
            <a href="?tab=reconciliacion" class="tab-inventario<?php echo $tabActiva === 'reconciliacion' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-scale-balanced"></i> Reconciliación
            </a>
        </nav>

        <?php if ($tabActiva === 'conteo'): ?>
            <?php include __DIR__ . '/partials/tab_conteo.php'; ?>
        <?php elseif ($tabActiva === 'asignaciones'): ?>
            <?php include __DIR__ . '/partials/tab_asignaciones.php'; ?>
        <?php elseif ($tabActiva === 'stock-sap'): ?>
            <?php include __DIR__ . '/partials/tab_stock_sap.php'; ?>
        <?php elseif ($tabActiva === 'reconciliacion'): ?>
            <?php include __DIR__ . '/partials/tab_reconciliacion.php'; ?>
        <?php endif; ?>

    </main>

    <?php if ($tabActiva === 'conteo'): ?>
        <?php include __DIR__ . '/../layouts/modal_conteo.php'; ?>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    </script>
    <script src="<?php echo BASE_URL; ?>/modules/inventario/layouts/scripts_conteo_inventario.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/inventario/layouts/scripts_conteo_inventario.js'); ?>"></script>

</body>
</html>
