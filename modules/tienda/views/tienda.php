<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_tienda.php';

requierePermiso('modulo_tienda', BASE_URL . '/public/login.php');

$model = new TiendaModel();

// Secciones con sus posiciones agrupadas, para pintar cada caja colapsable
$secciones = $model->obtenerTodoAgrupado();

// Estadísticas de ocupación para mostrar junto al título
$stats = $model->obtenerEstadisticas();
$totalPosiciones    = $stats['total'];
$libres             = $stats['libres'];
$ocupadas           = $stats['ocupadas'];
$porcentajeLibres   = $stats['porcentaje_libres'];
$porcentajeOcupadas = $stats['porcentaje_ocupadas'];

// Total de unidades sueltas y de cajas completas
$resumenCajas = $model->obtenerResumenCajasEstibas();
$totalCajas   = $resumenCajas['cajas'];
$totalEstibas = $resumenCajas['estibas'];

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

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrar Tienda - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
// Esta pantalla ya muestra los ?exito=/?error= con su propio SweetAlert (scripts_tienda.js),
// así que el aviso flotante del sidebar se limita al flash de sesión — si no, el mismo
// mensaje aparecería dos veces (ver config/mensajes.php).
$mensajeSistemaSoloFlash = true;
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- CONTENEDOR PRINCIPAL -->
    <main class="content-area-tienda">

        <!-- 1. CABECERA: Título, estadísticas y botones -->
        <header class="posiciones-header">
            <div class="posiciones-titulo-stats">
                <h2>Posiciones De Tienda</h2>
                <div class="stats-posiciones" id="stats-tienda">
                    <span class="stat-pill stat-total stat-clicable activo" data-filtro-estado="total">Total: <span id="stat-total-tienda"><?php echo $totalPosiciones; ?></span></span>
                    <span class="stat-pill stat-libre stat-clicable" data-filtro-estado="libre">Libres: <span id="stat-libres-tienda"><?php echo $libres; ?></span> (<span id="stat-libres-pct-tienda"><?php echo number_format($porcentajeLibres, 2); ?></span>%)</span>
                    <span class="stat-pill stat-ocupado stat-clicable" data-filtro-estado="ocupada">Ocupadas: <span id="stat-ocupadas-tienda"><?php echo $ocupadas; ?></span> (<span id="stat-ocupadas-pct-tienda"><?php echo number_format($porcentajeOcupadas, 2); ?></span>%)</span>
                    <span class="stat-pill stat-cajas" id="pill-cajas-tienda" style="display: none;">Cajas: <span id="stat-cajas-tienda"><?php echo $totalCajas; ?></span></span>
                    <span class="stat-pill stat-estibas" id="pill-estibas-tienda" style="display: none;">Estibas: <span id="stat-estibas-tienda"><?php echo $totalEstibas; ?></span></span>
                </div>
            </div>

            <div class="botones-header-tienda">
                <button type="button" class="btn-crear-posicion btn-secundario-tienda" onclick="abrirModalSecciones()">
                    <i class="fa-solid fa-layer-group"></i> Gestionar Secciones
                </button>
                <button type="button" class="btn-crear-posicion" onclick="abrirModalCrearTienda()">
                    <i class="fa-solid fa-plus"></i> Crear Posiciones
                </button>
            </div>
        </header>

        <!-- 2. BARRA DE BÚSQUEDA -->
        <section class="search-container-posiciones">
            <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
            <input type="text" id="buscador-tienda" class="search-input-posiciones" placeholder="Buscar por ubicación o SKU...">
        </section>

        <!-- 3. SECCIONES (cada una es una caja colapsable con su grid de posiciones) -->
        <div id="contenedor-secciones-tienda">
            <?php if (!empty($secciones)): ?>
                <?php foreach ($secciones as $sec): ?>
                    <section class="seccion-tienda" data-id-seccion="<?php echo $sec['id_seccion']; ?>">
                        <header class="seccion-tienda-header" onclick="toggleSeccion(this)">
                            <span>Sección De <?php echo htmlspecialchars($sec['nombre_seccion']); ?></span>
                            <i class="fa-solid fa-chevron-down seccion-tienda-chevron"></i>
                        </header>
                        <div class="seccion-tienda-body">
                            <?php if (!empty($sec['posiciones'])): ?>
                                <div class="grid-posiciones">
                                    <?php foreach ($sec['posiciones'] as $pos): ?>
                                        <?php $tieneDatos = !empty($pos['skus_asignados']); ?>
                                        <article class="card-posicion<?php echo $tieneDatos ? ' ocupada' : ''; ?>"
                                                 data-sku="<?php echo htmlspecialchars(strtolower($pos['skus_asignados'] ?? '')); ?>"
                                                 style="cursor: pointer;" onclick='abrirModalDetallesTienda(<?php echo htmlspecialchars(json_encode($pos), ENT_QUOTES, "UTF-8"); ?>)'>
                                            <div class="slots-grid">
                                                <div class="slot-box slot-dato">
                                                    <?php if ($tieneDatos): ?>
                                                        <span class="slot-label">SKU</span>
                                                        <span class="slot-valor"><?php echo htmlspecialchars($pos['skus_asignados']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="slot-box slot-dato">
                                                    <?php if ($tieneDatos): ?>
                                                        <span class="slot-label">Unidades</span>
                                                        <span class="slot-valor">
                                                            <?php
                                                                if ($pos['estiba_completa'] == 1) {
                                                                    echo 'Caja completa';
                                                                } else {
                                                                    echo !empty($pos['cantidad_cajas']) ? htmlspecialchars($pos['cantidad_cajas']) : 'N/A';
                                                                }
                                                            ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="slot-box slot-dato">
                                                    <?php if ($tieneDatos): ?>
                                                        <span class="slot-label">Lote</span>
                                                        <span class="slot-valor"><?php echo htmlspecialchars(!empty($pos['lote']) ? $pos['lote'] : 'N/A'); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="slot-box slot-dato">
                                                    <?php if ($tieneDatos): ?>
                                                        <span class="slot-label">Vence</span>
                                                        <span class="slot-valor">
                                                            <?php echo !empty($pos['fecha_vencimiento']) ? date('d/m/Y', strtotime($pos['fecha_vencimiento'])) : 'N/A'; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <footer class="label-posicion">
                                                <?php echo htmlspecialchars($pos['ubicacion']); ?>
                                            </footer>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="sin-registros">Todavía no hay posiciones en esta sección.</p>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="sin-registros">No hay secciones creadas todavía. Empieza creando una desde "Gestionar Secciones".</p>
            <?php endif; ?>
        </div>

    </main>

    <!-- 4. INCLUSIÓN DE MODALES -->
    <?php include __DIR__ . '/../layouts/agregar_posiciones_tienda.php'; ?>
    <?php include __DIR__ . '/../layouts/detalles_posiciones_tienda.php'; ?>
    <?php include __DIR__ . '/../layouts/gestionar_secciones.php'; ?>

    <!-- 5. ARCHIVOS JAVASCRIPT EXTERNOS -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    </script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/tienda/layouts/scripts_tienda.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/tienda/layouts/scripts_tienda.js'); ?>"></script>

</body>
</html>
