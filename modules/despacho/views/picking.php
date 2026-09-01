<?php
// modules/despacho/views/picking.php
// Picking: la lista de alistamiento de UN vehículo, réplica de la dinámica "Formato PIKING" del
// Excel — agrupada por cliente (la secuencia de entrega) con su subtotal.
//
// Se calcula EN VIVO sobre el corte del día, no se congela: el picking se arma antes de despachar
// y si alguien corrige una línea del corte, la lista tiene que reflejarlo enseguida. (Formato A sí
// congela, porque es el acta de lo que ya salió.)
//
// El botón de descarga entrega el "FORMATO P" en PDF: la misma información en el documento
// imprimible que se le pasa al alistador, con los campos de fecha, horas y responsables en blanco
// para llenar a mano (ver helper_formato_p_pdf.php). El .xlsx sigue disponible por la acción
// descargar_formato_p del controlador, pero el botón visible es el PDF.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_picking', BASE_URL . '/public/login.php');

$placas = obtenerPlacasProgramadas($pdo);

// Sin placa elegida se muestra la primera programada: entrar y ver la pantalla vacía no sirve.
$placaSeleccionada = trim($_GET['placa'] ?? '');
if ($placaSeleccionada === '' && !empty($placas)) {
    $placaSeleccionada = $placas[0]['placa'];
}

$grupos  = $placaSeleccionada !== '' ? obtenerPickingPorPlaca($pdo, $placaSeleccionada) : [];
$totales = totalesPicking($grupos);

// Nacionales usa el juego de columnas de su propia dinámica de Excel (pedido del usuario,
// 2026-08-28): ORDEN DE VEHÍCULO trae el número que se le asignó en Programación, PLACA pasa a
// traer la descripción completa del viaje (tipo + número + zona), SECUENCIA toma el lugar que
// tenía M. Pago —que ahí no se usa— y se suman POSICIÓN y LOTE, que el alistador necesita para
// ir directo al hueco. Locales se queda con sus columnas de siempre: su vehículo se identifica
// por la placa real y no tiene ni zona de destino ni número de orden que mostrar.
$pickingNacionales = tipoDespachoActual() === 'Nacionales';
$columnasPicking   = $pickingNacionales ? 12 : 10;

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
    <title>Picking - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Picking</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Clientes: <?php echo (int) $totales['clientes']; ?></span>
                <span class="stat-pill stat-ocupado">Líneas: <?php echo (int) $totales['lineas']; ?></span>
                <span class="stat-pill stat-libre">Unidades: <?php echo number_format($totales['unidades'], 0); ?></span>
                <?php if ($placaSeleccionada !== '' && !empty($grupos)): ?>
                    <a class="btn-crear-producto"
                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=descargar_formato_p_pdf&placa=<?php echo urlencode($placaSeleccionada); ?>"
                       style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-pdf"></i> Descargar Formato P
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <!-- Filtro por placa: el picking siempre se arma para UN vehículo.
             Sin el ícono de camión (quedaba flotando solo arriba de la palabra "Vehículo" porque
             .search-icon-productos se posiciona esperando un <input>, no un <select> con label
             al lado) y con el select estilado como el resto de los formularios de la app
             (.form-group select), no con la apariencia por defecto del navegador. -->
        <section class="filtro-picking-placa">
            <form method="GET" class="filtro-picking-placa-form">
                <label for="picking-placa">Vehículo:</label>
                <select name="placa" id="picking-placa" onchange="this.form.submit()">
                    <?php if (empty($placas)): ?>
                        <option value="">No hay vehículos programados todavía</option>
                    <?php else: ?>
                        <?php foreach ($placas as $pl): ?>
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

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <?php if ($pickingNacionales): ?>
                            <th class="text-center">Orden De Vehículo</th>
                            <th>Placa</th>
                            <th class="text-center">Secuencia</th>
                            <th class="text-center">Posición</th>
                            <th class="text-center">Lote</th>
                        <?php else: ?>
                            <th>Placa</th>
                            <th class="text-center">Secuencia</th>
                            <th class="text-center">M. Pago</th>
                        <?php endif; ?>
                        <th>Material</th>
                        <th>Denominación</th>
                        <th>Ubicación</th>
                        <th>Razón Social</th>
                        <th class="text-center">Estibas Completas</th>
                        <th class="text-center">Saldos</th>
                        <th class="text-center">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($grupos)): ?>
                        <?php foreach ($grupos as $grupo): ?>
                            <?php foreach ($grupo['lineas'] as $l): ?>
                                <tr>
                                    <?php if ($pickingNacionales): ?>
                                        <td class="text-center"><?php echo htmlspecialchars((string) ($l['orden_vehiculo'] ?? '')); ?></td>
                                        <td style="min-width: 160px;"><?php echo htmlspecialchars($l['placa'] ?? ''); ?></td>
                                        <td class="text-center"><strong><?php echo htmlspecialchars((string) $grupo['consecutivo']); ?></strong></td>
                                        <td class="text-center"><?php echo htmlspecialchars((string) ($l['posicion'] ?? '')); ?></td>
                                        <td class="text-center"><?php echo htmlspecialchars((string) ($l['lote'] ?? '')); ?></td>
                                    <?php else: ?>
                                        <td><?php echo htmlspecialchars($l['placa'] ?? ''); ?></td>
                                        <td class="text-center"><strong><?php echo htmlspecialchars((string) $grupo['consecutivo']); ?></strong></td>
                                        <td class="text-center"><?php echo htmlspecialchars((string) ($l['medio_pago'] ?? '')); ?></td>
                                    <?php endif; ?>
                                    <td><?php echo htmlspecialchars($l['material']); ?></td>
                                    <td style="min-width: 220px;"><?php echo htmlspecialchars($l['texto_breve'] ?? ''); ?></td>
                                    <td>
                                        <?php if (!empty($l['ubicacion'])): ?>
                                            <span class="badge-ubicacion"><?php echo htmlspecialchars($l['ubicacion']); ?></span>
                                        <?php else: ?>
                                            <span class="badge-estado sin-conciliar" title="Este SKU no está ubicado en bodega">Sin ubicar</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width: 190px;"><?php echo htmlspecialchars($l['razon_social'] ?? ''); ?></td>
                                    <td class="text-center"><?php echo number_format($l['cajas_estibas'], 0); ?></td>
                                    <td class="text-center"><?php echo number_format($l['cajas_saldos'], 0); ?></td>
                                    <td class="text-center dato-destacado"><?php echo number_format($l['unidades'], 0); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <!-- Subtotal del cliente, como la fila "Total N" de la dinámica.
                                 En Nacionales la placa se repite en su columna y el "Total N" cae
                                 bajo Secuencia, igual que en la dinámica de Excel. -->
                            <tr class="fila-total-picking">
                                <?php if ($pickingNacionales): ?>
                                    <td></td>
                                    <td><?php echo htmlspecialchars($grupo['placa'] ?? ''); ?></td>
                                    <td class="text-center"><strong>Total <?php echo htmlspecialchars((string) $grupo['consecutivo']); ?></strong></td>
                                    <td colspan="6"><?php echo htmlspecialchars($grupo['cliente'] ?? ''); ?></td>
                                <?php else: ?>
                                    <td></td>
                                    <td class="text-center"><strong>Total <?php echo htmlspecialchars((string) $grupo['consecutivo']); ?></strong></td>
                                    <td colspan="5"><?php echo htmlspecialchars($grupo['cliente'] ?? ''); ?></td>
                                <?php endif; ?>
                                <td class="text-center"><strong><?php echo number_format($grupo['totales']['cajas_estibas'], 0); ?></strong></td>
                                <td class="text-center"><strong><?php echo number_format($grupo['totales']['cajas_saldos'], 0); ?></strong></td>
                                <td class="text-center"><strong><?php echo number_format($grupo['totales']['unidades'], 0); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="fila-total-picking">
                            <!-- El identificador es el mismo que muestran las filas de arriba
                                 (tipo + número + zona en Nacionales), no el número crudo del filtro -->
                            <td colspan="<?php echo $columnasPicking - 3; ?>"><strong>TOTAL VEHÍCULO <?php echo htmlspecialchars($grupos[0]['placa'] ?? $placaSeleccionada); ?></strong></td>
                            <td class="text-center"><strong><?php echo number_format($totales['cajas_estibas'], 0); ?></strong></td>
                            <td class="text-center"><strong><?php echo number_format($totales['cajas_saldos'], 0); ?></strong></td>
                            <td class="text-center"><strong><?php echo number_format($totales['unidades'], 0); ?></strong></td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $columnasPicking; ?>" class="sin-registros">
                                <?php echo empty($placas)
                                    ? 'Todavía no hay vehículos programados. Asigná una placa en Programación para poder armar el picking.'
                                    : 'Ese vehículo no tiene líneas de picking: sus pedidos no tienen productos en el corte.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

</body>
</html>
