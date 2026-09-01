<?php
// modules/despacho/views/documentos_ruta.php
// Los cinco papeles que salen del despacho, cada uno en su pestaña: las hojas RUTERO, PLANILLAS,
// INFORME, PRIORIDADES y Trazabilidad del Excel (CONSOLIDADOS PLANILLA LOCALES).
//
// Van juntos en UNA pantalla con pestañas —mismo patrón que Confirmar Inventario— y no como cinco
// entradas del menú porque Despacho ya tiene nueve, y porque las tres primeras son literalmente la
// misma lista (los pedidos de un vehículo en orden de entrega) mostrada con distintas columnas
// según para quién es el papel: el conductor, el cliente que firma, o comercial.
//
// Rutero, Planilla e Informe son POR VEHÍCULO. Prioridades es de todos los vehículos del día.
// Trazabilidad admite filtrar por varios.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_documentos', BASE_URL . '/public/login.php');

$tabsValidas = ['rutero', 'planilla', 'informe', 'prioridades', 'trazabilidad'];
$tabActiva   = in_array($_GET['tab'] ?? '', $tabsValidas, true) ? $_GET['tab'] : 'rutero';

$placasProgramadas = obtenerPlacasProgramadas($pdo);

// Las pestañas por vehículo arrancan en la primera placa programada: entrar y ver la pantalla
// vacía no le sirve a nadie.
$placaSeleccionada = trim($_GET['placa'] ?? '');
if ($placaSeleccionada === '' && !empty($placasProgramadas)) {
    $placaSeleccionada = $placasProgramadas[0]['placa'];
}

// Cada pestaña carga SOLO lo suyo: trazabilidad puede ser de miles de filas y no tiene sentido
// calcularla cuando se está mirando el rutero.
$ruta = $totalesRuta = $prioridades = $trazabilidad = null;
if (in_array($tabActiva, ['rutero', 'planilla', 'informe'], true)) {
    $ruta        = obtenerRutaDeVehiculo($pdo, $placaSeleccionada);
    $totalesRuta = totalesRuta($ruta);
} elseif ($tabActiva === 'prioridades') {
    $prioridades = obtenerPrioridadesCargue($pdo);
} elseif ($tabActiva === 'trazabilidad') {
    $placasTraza  = array_values(array_filter((array) ($_GET['placas'] ?? []), 'strlen'));
    $trazabilidad = obtenerTrazabilidad($pdo, $placasTraza);
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    $imagenRuta = (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0)
        ? $imagenBD
        : BASE_URL . '/' . ltrim($imagenBD, '/');
} else {
    $imagenRuta = $imagenDefault;
}

// Los enlaces de pestaña arrastran la placa elegida para no perderla al cambiar de papel
$qsPlaca = $placaSeleccionada !== '' ? '&placa=' . urlencode($placaSeleccionada) : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documentos de Ruta - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <!-- La clase "documentos-ruta" la usan las reglas de @media print: acotan a ESTA pantalla el
         ocultar el encabezado de la app al imprimir, para no tocar las demás. -->
    <div class="card-productos-container documentos-ruta">

        <header class="productos-header">
            <h2>Documentos de Ruta</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <?php if ($ruta !== null): ?>
                    <span class="stat-pill stat-total">Clientes: <?php echo (int) $totalesRuta['clientes']; ?></span>
                    <span class="stat-pill stat-libre">Peso: <?php echo number_format($totalesRuta['peso'], 1); ?> kg</span>
                    <span class="stat-pill stat-ocupado">Cajas: <?php echo number_format($totalesRuta['cajas'], 0); ?></span>
                <?php elseif ($prioridades !== null): ?>
                    <span class="stat-pill stat-total">Vehículos: <?php echo count($prioridades); ?></span>
                <?php elseif ($trazabilidad !== null): ?>
                    <span class="stat-pill stat-total">Líneas: <?php echo count($trazabilidad); ?></span>
                <?php endif; ?>
                <button type="button" class="btn-crear-producto" onclick="window.print();">
                    <i class="fa-solid fa-print"></i> Imprimir
                </button>
            </div>
        </header>

        <nav class="tabs-inventario">
            <a href="?tab=rutero<?php echo $qsPlaca; ?>" class="tab-inventario<?php echo $tabActiva === 'rutero' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-route"></i> Rutero
            </a>
            <a href="?tab=planilla<?php echo $qsPlaca; ?>" class="tab-inventario<?php echo $tabActiva === 'planilla' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-file-signature"></i> Planilla
            </a>
            <a href="?tab=informe<?php echo $qsPlaca; ?>" class="tab-inventario<?php echo $tabActiva === 'informe' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-chart-line"></i> Informe
            </a>
            <a href="?tab=prioridades" class="tab-inventario<?php echo $tabActiva === 'prioridades' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-list-ol"></i> Prioridades
            </a>
            <a href="?tab=trazabilidad" class="tab-inventario<?php echo $tabActiva === 'trazabilidad' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-magnifying-glass-chart"></i> Trazabilidad
            </a>
        </nav>

        <?php if (in_array($tabActiva, ['rutero', 'planilla', 'informe'], true)): ?>
            <!-- Selector de vehículo: lo comparten las tres pestañas por vehículo -->
            <section class="filtro-picking-placa no-imprimir">
                <form method="GET" class="filtro-picking-placa-form">
                    <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tabActiva); ?>">
                    <label for="doc-placa">Vehículo:</label>
                    <select name="placa" id="doc-placa" onchange="this.form.submit()">
                        <?php if (empty($placasProgramadas)): ?>
                            <option value="">No hay vehículos programados todavía</option>
                        <?php else: ?>
                            <?php foreach ($placasProgramadas as $pl): ?>
                                <option value="<?php echo htmlspecialchars($pl['placa']); ?>"
                                        <?php echo $pl['placa'] === $placaSeleccionada ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($pl['placa']); ?>
                                    <?php echo !empty($pl['tipo_vehiculo']) ? ' — ' . htmlspecialchars($pl['tipo_vehiculo']) : ''; ?>
                                    (<?php echo (int) $pl['pedidos']; ?> pedido(s), <?php echo number_format($pl['peso'], 1); ?> kg)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </form>
            </section>
        <?php endif; ?>

        <?php
        $rutaPartials = __DIR__ . '/partials/';
        if ($tabActiva === 'rutero') {
            include $rutaPartials . 'tab_rutero.php';
        } elseif ($tabActiva === 'planilla') {
            include $rutaPartials . 'tab_planilla.php';
        } elseif ($tabActiva === 'informe') {
            include $rutaPartials . 'tab_informe.php';
        } elseif ($tabActiva === 'prioridades') {
            include $rutaPartials . 'tab_prioridades.php';
        } else {
            include $rutaPartials . 'tab_trazabilidad.php';
        }
        ?>

    </div>

</body>
</html>
