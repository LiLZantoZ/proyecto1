<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// Identificar el rol por ID (no por el nombre del rol, que puede cambiar)
$esElevador = (($_SESSION['usuario_rol'] ?? 0) == 3);
$esEmpleado = (($_SESSION['usuario_rol'] ?? 0) == 2);

// Obtener roles para el select de los modales
$stmtRoles = $pdo->query("SELECT id_rol, nombre_rol FROM roles");
$roles = $stmtRoles->fetchAll(PDO::FETCH_ASSOC);

// 2. Consulta a la base de datos para obtener las posiciones existentes
$stmtPosiciones = $pdo->query(
    "SELECT
        pos.*,
        GROUP_CONCAT(DISTINCT dp.sku_producto SEPARATOR ', ') AS skus_asignados,
        MAX(dp.cantidad_cajas) AS cantidad_cajas,
        MAX(dp.lote) AS lote,
        MAX(dp.fecha_vencimiento) AS fecha_vencimiento,
        MAX(dp.estiba_completa) AS estiba_completa
    FROM posiciones pos
    LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
    GROUP BY pos.id_posicion
    ORDER BY pos.id_posicion ASC"
);
$posiciones = $stmtPosiciones->fetchAll(PDO::FETCH_ASSOC);

// Estadísticas de ocupación para mostrar junto al título
$totalPosiciones = count($posiciones);
$ocupadas = 0;
foreach ($posiciones as $pos) {
    if (!empty($pos['skus_asignados'])) {
        $ocupadas++;
    }
}
$libres = $totalPosiciones - $ocupadas;
$porcentajeOcupadas = $totalPosiciones > 0 ? round(($ocupadas / $totalPosiciones) * 100) : 0;
$porcentajeLibres = $totalPosiciones > 0 ? round(($libres / $totalPosiciones) * 100) : 0;

// Total de cajas sueltas y de estibas completas (se recalcula en tiempo real según el buscador)
$resumenCajas = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN estiba_completa = 0 THEN cantidad_cajas ELSE 0 END), 0) AS total_cajas,
        COALESCE(SUM(CASE WHEN estiba_completa = 1 THEN 1 ELSE 0 END), 0) AS total_estibas
    FROM detalle_posiciones"
)->fetch(PDO::FETCH_ASSOC);
$totalCajas = (int) $resumenCajas['total_cajas'];
$totalEstibas = (int) $resumenCajas['total_estibas'];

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
    <title>Posiciones De Bodega - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- CONTENEDOR PRINCIPAL -->
    <main class="content-area-posiciones">

        <!-- 1. CABECERA: Título y Botón Crear (Oculto para Elevador) -->
        <header class="posiciones-header">
            <div class="posiciones-titulo-stats">
                <h2>Posiciones De Bodega</h2>
                <div class="stats-posiciones" id="stats-posiciones">
                    <span class="stat-pill stat-total stat-clicable activo" data-filtro-estado="total">Total: <span id="stat-total"><?php echo $totalPosiciones; ?></span></span>
                    <span class="stat-pill stat-libre stat-clicable" data-filtro-estado="libre">Libres: <span id="stat-libres"><?php echo $libres; ?></span> (<span id="stat-libres-pct"><?php echo $porcentajeLibres; ?></span>%)</span>
                    <span class="stat-pill stat-ocupado stat-clicable" data-filtro-estado="ocupada">Ocupadas: <span id="stat-ocupadas"><?php echo $ocupadas; ?></span> (<span id="stat-ocupadas-pct"><?php echo $porcentajeOcupadas; ?></span>%)</span>
                    <span class="stat-pill stat-cajas" id="pill-cajas" style="display: none;">Cajas: <span id="stat-cajas"><?php echo $totalCajas; ?></span></span>
                    <span class="stat-pill stat-estibas" id="pill-estibas" style="display: none;">Estibas: <span id="stat-estibas"><?php echo $totalEstibas; ?></span></span>
                </div>
            </div>

            <?php if (!$esElevador && !$esEmpleado): ?>
                <button type="button" class="btn-crear-posicion" onclick="abrirModalCrear()">
                    <i class="fa-solid fa-plus"></i> Crear Posiciones
                </button>
            <?php endif; ?>
        </header>

        <!-- 2. BARRA DE BÚSQUEDA (Permitida para todos) -->
        <section class="search-container-posiciones">
            <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
            <input type="text" id="buscador-posiciones" class="search-input-posiciones" placeholder="Buscar por ubicación o SKU...">
        </section>

        <!-- 3. GRID DE TARJETAS (ESTANTERÍAS DINÁMICAS) -->
        <section class="grid-posiciones" id="contenedor-posiciones">

            <?php if (!empty($posiciones)): ?>
                <?php foreach ($posiciones as $pos): ?>
                    <article class="card-posicion<?php echo !empty($pos['skus_asignados']) ? ' ocupada' : ''; ?>"
                             data-sku="<?php echo htmlspecialchars(strtolower($pos['skus_asignados'] ?? '')); ?>"
                             style="cursor: pointer;" onclick='abrirModalDetalles(<?php echo htmlspecialchars(json_encode($pos), ENT_QUOTES, "UTF-8"); ?>)'>
                        <?php $tieneDatos = !empty($pos['skus_asignados']); ?>
                        <div class="slots-grid">
                            <div class="slot-box slot-dato">
                                <?php if ($tieneDatos): ?>
                                    <span class="slot-label">SKU</span>
                                    <span class="slot-valor"><?php echo htmlspecialchars($pos['skus_asignados']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="slot-box slot-dato">
                                <?php if ($tieneDatos): ?>
                                    <span class="slot-label">Cajas</span>
                                    <span class="slot-valor">
                                        <?php
                                            if ($pos['estiba_completa'] == 1) {
                                                echo 'Estiba completa';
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
            <?php else: ?>
                <p class="sin-registros">No hay posiciones registradas actualmente.</p>
            <?php endif; ?>

        </section>

    </main>

    <!-- 4. INCLUSIÓN DE MODALES -->
    <?php include __DIR__ . '/../layouts/agregar_posiciones.php'; ?>
    <?php include __DIR__ . '/../layouts/detalles_posiciones.php'; ?>

    <!-- 5. ARCHIVOS JAVASCRIPT EXTERNOS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/posiciones/layouts/scripts_posiciones.js"></script>

</body>
</html>