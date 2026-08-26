<?php
// modules/despacho/views/corte.php
// El CORTE es la única entrada manual del flujo: lo que llega de Mike se importa acá y de ahí
// sale todo lo demás (peso, cajas y la programación se calculan sobre estas líneas).
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';
require_once __DIR__ . '/../layouts/helper_ubicacion.php';

requierePermiso('modulo_despacho_corte', BASE_URL . '/public/login.php');

$busqueda = trim($_GET['busqueda'] ?? '');
$pagina   = (int) ($_GET['pagina'] ?? 1);
$resultado = obtenerCortePaginado($pdo, $busqueda, $pagina);

// Solo los SKU de la página que se está viendo: el corte pagina de a 100 líneas
$ubicaciones = ubicacionesPorSku($pdo, array_column($resultado['filas'], 'material'));

// Totales de TODO el corte cargado (no solo de la página que se está viendo)
$totales = $pdo->query(
    "SELECT COUNT(*) AS lineas,
            COUNT(DISTINCT CONCAT(c.referencia, '|', c.parte)) AS pedidos,
            COALESCE(SUM(CASE WHEN cs.unidades_por_caja > 0
                              THEN (c.cantidad / cs.unidades_por_caja) * cs.peso_bruto_kg END), 0) AS peso,
            SUM(CASE WHEN cs.sku IS NULL THEN 1 ELSE 0 END) AS sin_maestra
     FROM despacho_corte c
     LEFT JOIN catalogo_sku cs ON cs.sku = c.material"
)->fetch(PDO::FETCH_ASSOC);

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
    <title>Corte - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Corte</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Líneas: <?php echo (int) $totales['lineas']; ?></span>
                <span class="stat-pill stat-ocupado">Pedidos: <?php echo (int) $totales['pedidos']; ?></span>
                <span class="stat-pill stat-libre">Peso: <?php echo number_format((float) $totales['peso'], 1); ?> kg</span>
                <?php if ((int) $totales['sin_maestra'] > 0): ?>
                    <span class="stat-pill stat-estado-defectuoso" title="Esas líneas no suman peso porque su SKU no está en la maestra de materiales">
                        SKU sin maestra: <?php echo (int) $totales['sin_maestra']; ?>
                    </span>
                <?php endif; ?>
                <!-- El corte ya no se importa de un Excel propio: se arma desde Pedidos con el
                     botón "Anexar a Corte" (pedido del usuario 2026-08-20). -->
                <a href="<?php echo BASE_URL; ?>/modules/despacho/views/pedidos.php" class="btn-crear-producto">
                    <i class="fa-solid fa-cart-shopping"></i> Ir a Pedidos
                </a>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-corte" class="search-input-productos"
                   value="<?php echo htmlspecialchars($busqueda); ?>"
                   placeholder="Buscar por pedido, material, descripción o cliente...">
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Pedido</th>
                        <th>Fecha Doc.</th>
                        <th>Cliente</th>
                        <th>Material</th>
                        <th>Descripción</th>
                        <th>Ubicación</th>
                        <th class="text-center">Cantidad</th>
                        <th class="text-center">Cajas</th>
                        <th class="text-center">Peso (kg)</th>
                        <th class="text-center">Valor</th>
                        <th>Asesor</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($resultado['filas'])): ?>
                        <?php foreach ($resultado['filas'] as $l): ?>
                            <tr class="<?php echo $l['peso'] === null ? 'fila-semaforo-rojo' : ''; ?>">
                                <td><strong><?php echo htmlspecialchars($l['referencia'] . ($l['parte'] !== '' ? '-' . $l['parte'] : '')); ?></strong></td>
                                <td style="white-space: nowrap;"><?php echo !empty($l['fecha_documento']) ? date('d/m/Y', strtotime($l['fecha_documento'])) : ''; ?></td>
                                <td style="min-width: 190px;"><?php echo htmlspecialchars($l['razon_social'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($l['material']); ?></td>
                                <td style="min-width: 200px;"><?php echo htmlspecialchars($l['texto_breve'] ?? ''); ?></td>
                                <td style="min-width: 130px;">
                                    <?php echo celdaUbicacionSku($ubicaciones[$l['material']] ?? []); ?>
                                </td>
                                <td class="text-center"><?php echo number_format((float) $l['cantidad'], 0); ?></td>
                                <td class="text-center"><?php echo $l['cajas'] !== null ? number_format((float) $l['cajas'], 2) : '—'; ?></td>
                                <td class="text-center dato-destacado">
                                    <?php if ($l['peso'] !== null): ?>
                                        <?php echo number_format((float) $l['peso'], 3); ?>
                                    <?php else: ?>
                                        <span title="Ese SKU no está en la maestra de materiales, así que no se puede calcular su peso">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo number_format((float) $l['valor_neto'], 0); ?></td>
                                <td><?php echo htmlspecialchars($l['asesor_comercial'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="11" class="sin-registros">
                                Todavía no hay corte cargado. Andá a <strong>Pedidos</strong> y usá
                                "Anexar a Corte" en los pedidos que se van a despachar hoy.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <div class="paginacion-container" style="display: flex; justify-content: center; align-items: center; gap: 14px; margin-top: 18px;">
            <?php $qs = 'busqueda=' . urlencode($busqueda); ?>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] <= 1 ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] - 1; ?>">&lsaquo; Anterior</a>
            <span>Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> líneas)</span>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] >= $resultado['total_paginas'] ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] + 1; ?>">Siguiente &rsaquo;</a>
        </div>

    </div>

<script>
    // Buscar recarga la página con el término (la tabla pagina en el servidor)
    (function () {
        const buscador = document.getElementById('buscador-corte');
        let temporizador;
        buscador?.addEventListener('input', function () {
            clearTimeout(temporizador);
            const valor = this.value.trim();
            temporizador = setTimeout(function () {
                window.location = '?busqueda=' + encodeURIComponent(valor);
            }, 500);
        });
    })();
</script>

</body>
</html>
