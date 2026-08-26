<?php
// modules/despacho/views/pedidos.php
// Export crudo de SAP tal como lo entrega Mike ("Pedidos Local ..."), agrupado por código de
// pedido en tarjetas colapsables — mismo patrón visual que Administrar Tienda (secciones), pero
// cada "sección" es un pedido y adentro va el detalle de los productos que trae.
// Es de solo consulta: no alimenta Corte ni Programación (ver nota en
// scripts/crear_tablas_despacho.php).
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';
require_once __DIR__ . '/../layouts/helper_ubicacion.php';

requierePermiso('modulo_despacho_pedidos', BASE_URL . '/public/login.php');

$pedidos = obtenerPedidosAgrupados($pdo);
$resumen = obtenerResumenPedidos($pdo);

// Para recomendar vehículo al seleccionar pedidos (peso vs. capacidad útil de cada tipo)
$vehiculosDespacho = obtenerVehiculosDespacho($pdo);

// Dónde está guardado en bodega cada SKU del día. Una sola consulta para todos los pedidos (son
// ~90 SKU distintos), no una por línea.
$skusDelDia = [];
foreach ($pedidos as $ped) {
    foreach ($ped['lineas'] as $linea) { $skusDelDia[] = $linea['material']; }
}
$ubicaciones = ubicacionesPorSku($pdo, $skusDelDia);

$skusSinUbicar = count(array_diff(array_unique($skusDelDia), array_keys($ubicaciones)));

// Cuáles ya se pasaron al corte: esos no se pueden volver a anexar (duplicaría sus líneas), así
// que se muestran con badge en vez de botón.
$documentosEnCorte = documentosYaEnCorte($pdo, array_column($pedidos, 'documento_comercial'));
$pendientesDeAnexar = count($pedidos) - count($documentosEnCorte);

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
    <title>Pedidos - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Pedidos</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Pedidos: <?php echo $resumen['pedidos']; ?></span>
                <span class="stat-pill stat-ocupado">Líneas: <?php echo $resumen['lineas']; ?></span>
                <span class="stat-pill stat-libre">Valor: <?php echo number_format($resumen['total'], 0); ?></span>
                <?php if ($skusSinUbicar > 0): ?>
                    <span class="stat-pill stat-estado-defectuoso" title="Esos SKU no están en ninguna posición de bodega, así que no se puede indicar dónde buscarlos">
                        SKU sin ubicar: <?php echo $skusSinUbicar; ?>
                    </span>
                <?php endif; ?>
                <button type="button" class="btn-crear-producto" onclick="document.getElementById('modal-importar-pedidos').classList.add('active')">
                    <i class="fa-solid fa-file-excel"></i> Importar Excel
                </button>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-pedidos" class="search-input-productos" placeholder="Buscar por código de pedido, cliente o producto...">
        </section>

        <!-- ANEXAR A CORTE: el corte ya no se importa de un Excel propio, se arma eligiendo acá los
             pedidos del día. Un solo form envuelve las tarjetas para poder mandar varios juntos;
             el botón de cada tarjeta manda solo el suyo por su propio `name`. -->
        <form id="form-anexar-corte" action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="anexar_a_corte">

            <?php if ($pendientesDeAnexar > 0): ?>
                <div class="barra-anexar" style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 12px 16px; margin-bottom: 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px;">
                    <label style="display: flex; align-items: center; gap: 10px; font-size: 14px; color: #374151; cursor: pointer;">
                        <input type="checkbox" id="chk-anexar-todos">
                        <span>Seleccionar todos los pedidos que faltan pasar al corte (<?php echo $pendientesDeAnexar; ?>)</span>
                    </label>
                    <button type="submit" id="btn-anexar-seleccionados" class="btn-crear-producto" disabled>
                        <i class="fa-solid fa-scissors"></i> Anexar seleccionados a Corte
                    </button>
                </div>

                <!-- Peso de lo tildado + vehículo recomendado. Oculto hasta que haya al menos un
                     pedido seleccionado (lo muestra/oculta scripts_despacho.js). -->
                <div id="resumen-seleccion-pedidos" style="display: none; align-items: center; gap: 14px; flex-wrap: wrap; padding: 10px 16px; margin-bottom: 16px; background: #eef4fb; border: 1px solid #c2d6ea; border-radius: 10px; font-size: 14px;">
                    <span id="resumen-peso-seleccion" style="font-weight: 600; color: #2c4a68;"></span>
                    <span id="resumen-vehiculo-recomendado" style="color: #2c4a68;"></span>
                </div>
            <?php endif; ?>

        <!-- TARJETAS COLAPSABLES (una por pedido) — mismas clases que Administrar Tienda -->
        <div id="contenedor-pedidos">
            <?php if (!empty($pedidos)): ?>
                <?php foreach ($pedidos as $ped): ?>
                    <?php
                        // El barrio y el municipio entran en el texto de búsqueda: agrupar los
                        // pedidos de una misma zona es justo lo que se hace al armar la ruta.
                        $textoBusqueda = strtolower($ped['documento_comercial'] . ' ' . $ped['cliente'] . ' ' .
                            ($ped['barrio'] ?? '') . ' ' . ($ped['municipio'] ?? '') . ' ' .
                            implode(' ', array_column($ped['lineas'], 'material')) . ' ' .
                            implode(' ', array_column($ped['lineas'], 'denominacion')));
                        $enCorte = in_array((string) $ped['documento_comercial'], $documentosEnCorte, true);
                    ?>
                    <section class="seccion-tienda colapsada" data-id-seccion="<?php echo htmlspecialchars($ped['documento_comercial']); ?>"
                             data-busqueda="<?php echo htmlspecialchars($textoBusqueda); ?>">
                        <header class="seccion-tienda-header" onclick="toggleSeccionPedido(this)">
                            <span>
                                <?php if (!$enCorte): ?>
                                    <!-- stopPropagation: sin esto, tildar el pedido también colapsaría la tarjeta -->
                                    <input type="checkbox" class="chk-anexar" name="documentos[]"
                                           value="<?php echo htmlspecialchars($ped['documento_comercial']); ?>"
                                           data-peso="<?php echo (float) $ped['peso']; ?>"
                                           data-peso-incompleto="<?php echo $ped['peso_incompleto'] ? '1' : '0'; ?>"
                                           onclick="event.stopPropagation();"
                                           style="margin-right: 10px; vertical-align: middle;"
                                           title="Elegir este pedido para anexarlo al corte">
                                <?php endif; ?>
                                Pedido <?php echo htmlspecialchars($ped['documento_comercial']); ?>
                                <span style="font-weight: 500; color: #6b7280;">— <?php echo htmlspecialchars($ped['cliente'] ?: $ped['solicitante']); ?></span>
                                <?php if (!empty($ped['barrio'])): ?>
                                    <!-- El barrio (BD Clientes lo llama "distrito") es lo que ubica la
                                         entrega dentro del municipio, así que va junto al cliente. -->
                                    <span class="badge-barrio" title="Barrio del cliente<?php echo !empty($ped['municipio']) ? ' · ' . htmlspecialchars($ped['municipio']) : ''; ?>">
                                        <i class="fa-solid fa-location-dot"></i>
                                        <?php echo htmlspecialchars($ped['barrio']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($ped['estado'])): ?>
                                    <span class="badge-estado <?php echo strtolower($ped['estado']) === 'liberado' ? 'registrado' : 'sin-conciliar'; ?>" style="margin-left: 8px;">
                                        <?php echo htmlspecialchars($ped['estado']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($enCorte): ?>
                                    <span class="badge-estado registrado" style="margin-left: 8px;" title="Este pedido ya está en el corte, así que ya viaja por Programación">
                                        <i class="fa-solid fa-check"></i> En corte
                                    </span>
                                <?php endif; ?>
                            </span>
                            <span style="display: flex; align-items: center; gap: 16px;">
                                <span style="font-weight: 500; font-size: 14px; color: #374151;"
                                      <?php if ($ped['peso_incompleto']): ?>title="Hay SKU sin maestra de materiales: el peso real es mayor a este"<?php endif; ?>>
                                    <?php echo $ped['cantidad_lineas']; ?> producto(s) · <?php echo number_format($ped['total_pedido'], 0); ?>
                                    · <?php echo number_format($ped['peso'], 1); ?> kg<?php echo $ped['peso_incompleto'] ? '+' : ''; ?>
                                </span>
                                <i class="fa-solid fa-chevron-down seccion-tienda-chevron"></i>
                            </span>
                        </header>
                        <div class="seccion-tienda-body">

                            <p style="margin: 0 0 14px; font-size: 14px; color: #6b7280;">
                                Solicitante: <strong><?php echo htmlspecialchars($ped['solicitante']); ?></strong>
                                &nbsp;·&nbsp; Fecha: <strong><?php echo !empty($ped['fecha_documento']) ? date('d/m/Y', strtotime($ped['fecha_documento'])) : '—'; ?></strong>
                                &nbsp;·&nbsp; Asesor: <strong><?php echo htmlspecialchars($ped['asesor_comercial'] ?? '—'); ?></strong>
                                <?php if (!empty($ped['condicion_pago'])): ?>
                                    &nbsp;·&nbsp; Cond. Pago: <strong><?php echo htmlspecialchars($ped['condicion_pago']); ?></strong>
                                <?php endif; ?>
                            </p>

                            <div class="table-container-productos" style="border: none;">
                                <table class="tabla-productos">
                                    <thead>
                                        <tr>
                                            <th>SKU</th>
                                            <th>Descripción</th>
                                            <th>Ubicación</th>
                                            <th class="text-center">Cantidad</th>
                                            <th class="text-center">Precio Neto</th>
                                            <th class="text-center">Total</th>
                                            <th class="text-center">Unidades Disponibles</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ped['lineas'] as $linea): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($linea['material']); ?></td>
                                                <td style="min-width: 220px;"><?php echo htmlspecialchars($linea['denominacion'] ?? ''); ?></td>
                                                <td style="min-width: 130px;">
                                                    <?php echo celdaUbicacionSku($ubicaciones[$linea['material']] ?? []); ?>
                                                </td>
                                                <td class="text-center"><?php echo number_format((float) $linea['cantidad'], 0); ?></td>
                                                <td class="text-center"><?php echo $linea['precio_neto'] !== null ? number_format((float) $linea['precio_neto'], 2) : '—'; ?></td>
                                                <td class="text-center dato-destacado"><?php echo number_format((float) $linea['total'], 0); ?></td>
                                                <!-- Reemplaza a la vieja columna "Agotado" (que solo repetía la marca
                                                     de SAP): ahora dice cuántas unidades hay realmente en bodega.
                                                     La marca de SAP no se perdió, sigue apareciendo como novedad. -->
                                                <td class="text-center" style="min-width: 120px;">
                                                    <?php echo celdaUnidadesDisponibles(
                                                        $ubicaciones[$linea['material']] ?? [],
                                                        $linea['agotado'] ?? null
                                                    ); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div style="display: flex; justify-content: flex-end; align-items: center; margin-top: 14px;">
                                <?php if ($enCorte): ?>
                                    <span style="font-size: 14px; color: #6b7280;">
                                        <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i>
                                        Ya anexado al corte — seguí en <a href="<?php echo BASE_URL; ?>/modules/despacho/views/programacion.php">Programación</a>.
                                    </span>
                                <?php else: ?>
                                    <button type="submit" name="documento_individual"
                                            value="<?php echo htmlspecialchars($ped['documento_comercial']); ?>"
                                            class="btn-crear-producto">
                                        <i class="fa-solid fa-scissors"></i> Anexar a Corte
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="sin-registros" style="text-align: center; padding: 30px;">
                    Todavía no hay pedidos cargados. Usá "Importar Excel" para subir el archivo del día.
                </p>
            <?php endif; ?>
        </div>
        </form>

    </div>

    <!-- MODAL IMPORTAR -->
    <div id="modal-importar-pedidos" class="modal-overlay">
        <div class="modal-container">
            <div class="modal-header">
                <h2>Importar Pedidos</h2>
                <button type="button" class="modal-close-btn" onclick="document.getElementById('modal-importar-pedidos').classList.remove('active')">&times;</button>
            </div>
            <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" enctype="multipart/form-data" class="modal-form">
                <?php campoCSRF(); ?>
                <input type="hidden" name="accion" value="importar_pedidos">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="archivo_pedidos">Archivo de Excel (.xlsx):</label>
                        <input type="file" id="archivo_pedidos" name="archivo" accept=".xlsx,.xls" required>
                        <small class="form-text">
                            Se lee la <strong>primera hoja</strong> del archivo tal cual lo entrega SAP —
                            no hace falta pegarlo antes en la pestaña CORTE del Excel grande.
                        </small>
                    </div>
                    <div class="form-group">
                        <label class="checkbox-estiba" style="display: flex; align-items: center; gap: 10px;">
                            <input type="checkbox" name="reemplazar" value="1" checked>
                            <span>Reemplazar los pedidos actuales (el archivo del día es la foto completa)</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cerrar" onclick="document.getElementById('modal-importar-pedidos').classList.remove('active')">Cerrar</button>
                    <button type="submit" class="btn-agregar-usuario">Importar</button>
                </div>
            </form>
        </div>
    </div>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const DESPACHO_VEHICULOS = <?php echo json_encode($vehiculosDespacho, JSON_UNESCAPED_UNICODE); ?>;
</script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>

</body>
</html>
