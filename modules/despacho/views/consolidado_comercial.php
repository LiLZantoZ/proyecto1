<?php
// modules/despacho/views/consolidado_comercial.php
// Consolidado Comercial: réplica de la hoja "ConsolidadoComercia" del Excel.
//
// Es la vista complementaria del Picking. Picking abre el vehículo cliente por cliente (para armar
// la entrega); esto consolida POR SKU (para bajar cada producto del rack una sola vez con el total
// del camión). Mismas columnas que la hoja: Material · Denominación · PIEZAS · Total/CajaS, con
// filtro por placa que admite varias a la vez —el "(Varios elementos)" del Excel— y su fila de
// "Total general".
//
// Se calcula en vivo sobre el corte del día, igual que Picking: no se congela nada.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';
require_once __DIR__ . '/../layouts/helper_ubicacion.php';

requierePermiso('modulo_despacho_consolidado', BASE_URL . '/public/login.php');

$placasProgramadas = obtenerPlacasProgramadas($pdo);

// Sin nada tildado se muestran TODAS las placas: es el estado más útil al entrar, y equivale al
// "(Varios elementos)" con todo seleccionado del Excel.
$placasElegidas = array_values(array_filter((array) ($_GET['placas'] ?? []), 'strlen'));

$filas   = obtenerConsolidadoComercial($pdo, $placasElegidas);
$totales = totalesConsolidadoComercial($filas);

// Dónde está cada SKU en bodega: es justamente lo que hace accionable el consolidado (ir una vez
// por pasillo con el total del camión).
$ubicaciones = ubicacionesPorSku($pdo, array_column($filas, 'material'));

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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consolidado Comercial - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Consolidado Comercial</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">SKU: <?php echo (int) $totales['skus']; ?></span>
                <span class="stat-pill stat-ocupado">Piezas: <?php echo number_format($totales['piezas'], 0); ?></span>
                <span class="stat-pill stat-libre">Cajas: <?php echo number_format($totales['cajas'], 0); ?></span>
                <span class="stat-pill stat-total">Peso: <?php echo number_format($totales['peso'], 1); ?> kg</span>
                <?php if ($totales['sin_maestra'] > 0): ?>
                    <span class="stat-pill stat-estado-defectuoso" title="Esos SKU no están en la maestra de materiales, así que no aportan cajas ni peso al total">
                        SKU sin maestra: <?php echo (int) $totales['sin_maestra']; ?>
                    </span>
                <?php endif; ?>
            </div>
        </header>

        <!-- Filtro por placa. A diferencia de Picking (que es de a un vehículo), acá se pueden
             tildar varias: la hoja del Excel usa el filtro de placa en modo "Varios elementos". -->
        <section class="filtro-consolidado">
            <form method="GET" id="form-consolidado">
                <p class="filtro-consolidado-titulo">
                    Vehículos
                    <span class="filtro-consolidado-ayuda">— sin tildar ninguno se consolidan todos</span>
                </p>
                <?php if (empty($placasProgramadas)): ?>
                    <p class="sin-registros" style="margin: 0;">
                        Todavía no hay vehículos programados. Asigná una placa en Programación.
                    </p>
                <?php else: ?>
                    <div class="filtro-consolidado-placas">
                        <?php foreach ($placasProgramadas as $pl): ?>
                            <label class="chip-placa<?php echo in_array($pl['placa'], $placasElegidas, true) ? ' chip-placa-activo' : ''; ?>">
                                <input type="checkbox" name="placas[]"
                                       value="<?php echo htmlspecialchars($pl['placa']); ?>"
                                       onchange="document.getElementById('form-consolidado').submit();"
                                       <?php echo in_array($pl['placa'], $placasElegidas, true) ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($pl['placa']); ?>
                                <span class="chip-placa-detalle">
                                    <?php echo (int) $pl['pedidos']; ?> pedido(s) · <?php echo number_format($pl['peso'], 1); ?> kg
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <?php if (!empty($placasElegidas)): ?>
                            <a class="btn-cerrar" href="?" style="text-decoration: none;">Ver todas</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </form>
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Material</th>
                        <th>Denominación</th>
                        <th>EAN</th>
                        <th>Ubicación</th>
                        <th class="text-center">Piezas</th>
                        <th class="text-center">Cajas</th>
                        <th class="text-center">Peso (kg)</th>
                        <th class="text-center">Pedidos</th>
                        <th class="text-center">Vehículos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($filas)): ?>
                        <?php foreach ($filas as $f): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($f['material']); ?></strong></td>
                                <td style="min-width: 240px;"><?php echo htmlspecialchars($f['denominacion'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($f['ean13'] ?? ''); ?></td>
                                <td style="min-width: 130px;">
                                    <?php echo celdaUbicacionSku($ubicaciones[$f['material']] ?? []); ?>
                                </td>
                                <td class="text-center dato-destacado"><?php echo number_format((float) $f['piezas'], 0); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['cajas'], 0); ?></td>
                                <td class="text-center">
                                    <?php if ((int) $f['lineas_sin_maestra'] > 0): ?>
                                        <span title="Ese SKU no está en la maestra de materiales: no se le puede calcular el peso">—</span>
                                    <?php else: ?>
                                        <?php echo number_format((float) $f['peso'], 2); ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo (int) $f['pedidos']; ?></td>
                                <td class="text-center"><?php echo (int) $f['vehiculos']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <!-- Fila "Total general", como la de la hoja -->
                        <tr class="fila-total-picking">
                            <td colspan="4"><strong>TOTAL GENERAL</strong></td>
                            <td class="text-center"><strong><?php echo number_format($totales['piezas'], 0); ?></strong></td>
                            <td class="text-center"><strong><?php echo number_format($totales['cajas'], 0); ?></strong></td>
                            <td class="text-center"><strong><?php echo number_format($totales['peso'], 2); ?></strong></td>
                            <td colspan="2"></td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="sin-registros">
                                <?php echo empty($placasProgramadas)
                                    ? 'Todavía no hay vehículos programados, así que no hay nada que consolidar.'
                                    : 'Los vehículos seleccionados no tienen líneas en el corte.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

</body>
</html>
