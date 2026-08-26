<?php
// modules/despacho/views/formato_a.php
// Réplica de la hoja "FORMATO A" del Excel: control de despacho por vehículo. A diferencia de
// Programación (que calcula todo en vivo), acá SÍ se guarda — es un registro de auditoría de lo
// que pasó en cada despacho real (conductor, horas, temperatura, precintos), pedido explícito del
// usuario. El detalle de pedidos se congela al crear el registro (ver model_despacho.php).
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_formato_a', BASE_URL . '/public/login.php');

$busqueda = trim($_GET['busqueda'] ?? '');
$pagina   = (int) ($_GET['pagina'] ?? 1);
$resultado = obtenerFormatoAPaginado($pdo, $busqueda, $pagina);
$placas    = obtenerPlacasProgramadas($pdo);

// Sin contar los eliminados: acá se listan solo los vigentes (los anulados siguen en el Historial)
$totalRegistros = (int) $pdo->query("SELECT COUNT(*) FROM despacho_formato_a WHERE anulado = 0")->fetchColumn();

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
    <title>Formato A - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Formato A</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Registros: <?php echo $totalRegistros; ?></span>
                <span class="stat-pill <?php echo empty($placas) ? 'stat-estado-defectuoso' : 'stat-estado-disponible'; ?>">
                    Placas programadas: <?php echo count($placas); ?>
                </span>
                <button type="button" class="btn-crear-producto" id="btn-abrir-crear-formato-a">
                    <i class="fa-solid fa-plus"></i> Nuevo Control de Despacho
                </button>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-formato-a" class="search-input-productos"
                   value="<?php echo htmlspecialchars($busqueda); ?>"
                   placeholder="Buscar por placa, conductor o transportadora...">
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Placa</th>
                        <!-- Estas tres reemplazaron a Fecha de Cargue / Conductor / Transportadora
                             (pedido del usuario 2026-08-21): esos campos ya no se cargan desde el
                             sistema —se llenan a mano sobre la hoja impresa— así que la columna
                             mostraba siempre "—". Ahora se ven los pedidos que lleva el vehículo,
                             con los mismos rótulos de la hoja del Excel. -->
                        <th class="text-center">Número Clientes</th>
                        <th>N° de Factura</th>
                        <th>Nombre del Cliente</th>
                        <th class="text-center">Pedidos</th>
                        <th class="text-center">Peso</th>
                        <th class="text-center">Cajas</th>
                        <th>Registrado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($resultado['filas'])): ?>
                        <?php foreach ($resultado['filas'] as $f): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($f['placa']); ?></strong></td>
                                <?php
                                // Un control lleva varios pedidos: cada celda apila una línea por
                                // pedido para que las tres columnas se lean en paralelo.
                                $pedidosDelControl = $f['pedidos'] ?? [];
                                ?>
                                <td class="text-center">
                                    <?php foreach ($pedidosDelControl as $ped): ?>
                                        <div class="linea-pedido-fa"><?php echo $ped['consecutivo'] !== null ? (int) $ped['consecutivo'] : '—'; ?></div>
                                    <?php endforeach; ?>
                                </td>
                                <td style="white-space: nowrap;">
                                    <?php foreach ($pedidosDelControl as $ped): ?>
                                        <div class="linea-pedido-fa"><strong><?php
                                            echo htmlspecialchars($ped['referencia'] . ($ped['parte'] !== '' ? '-' . $ped['parte'] : ''));
                                        ?></strong></div>
                                    <?php endforeach; ?>
                                </td>
                                <td style="min-width: 200px;">
                                    <?php foreach ($pedidosDelControl as $ped): ?>
                                        <div class="linea-pedido-fa"><?php echo htmlspecialchars($ped['cliente'] ?? ''); ?></div>
                                    <?php endforeach; ?>
                                </td>
                                <td class="text-center"><?php echo (int) $f['cantidad_pedidos']; ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['peso_total'], 1); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['cajas_total'], 0); ?></td>
                                <td style="white-space: nowrap;"><?php echo date('d/m/Y H:i', strtotime($f['fecha_registro'])); ?></td>
                                <td class="actions-cell">
                                    <a href="#" class="btn-action btn-ver-formato-a" title="Ver / Imprimir" data-id="<?php echo (int) $f['id_formato_a']; ?>">
                                        <i class="fa-solid fa-eye"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <!-- Descarga directa: es un <a> normal, no pasa por JS -->
                                    <a class="btn-action btn-pdf-formato-a" title="Descargar PDF"
                                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=descargar_formato_a_pdf&id=<?php echo (int) $f['id_formato_a']; ?>">
                                        <i class="fa-solid fa-file-pdf"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <a href="#" class="btn-action btn-editar-formato-a" title="Editar"
                                       data-id="<?php echo (int) $f['id_formato_a']; ?>">
                                        <i class="fa-solid fa-pencil"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <a href="#" class="btn-action btn-delete btn-eliminar-formato-a" title="Eliminar"
                                       data-id="<?php echo (int) $f['id_formato_a']; ?>" data-placa="<?php echo htmlspecialchars($f['placa']); ?>">
                                        <i class="fa-solid fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" class="sin-registros">Todavía no hay controles de despacho registrados.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <div class="paginacion-container" style="display: flex; justify-content: center; align-items: center; gap: 14px; margin-top: 18px;">
            <?php $qs = 'busqueda=' . urlencode($busqueda); ?>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] <= 1 ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] - 1; ?>">&lsaquo; Anterior</a>
            <span>Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> registros)</span>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] >= $resultado['total_paginas'] ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] + 1; ?>">Siguiente &rsaquo;</a>
        </div>

    </div>

<?php
include __DIR__ . '/../layouts/modal_crear_formato_a.php';
include __DIR__ . '/../layouts/modal_editar_formato_a.php';
include __DIR__ . '/../layouts/modal_ver_formato_a.php';
?>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    const DESPACHO_VEHICULOS = [];
    const FORMATO_A_PLACAS = <?php echo json_encode($placas, JSON_UNESCAPED_UNICODE); ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>
<script>
    (function () {
        const buscador = document.getElementById('buscador-formato-a');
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
