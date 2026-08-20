<?php
// modules/despacho/views/clientes.php
// Maestro de clientes (hoja "BD Clientes"). Es de donde la Programación saca la Zona, el
// Municipio y el Barrio de cada pedido, cruzando por el código de Solicitante del corte.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_clientes', BASE_URL . '/public/login.php');

$busqueda = trim($_GET['busqueda'] ?? '');
$pagina   = (int) ($_GET['pagina'] ?? 1);
$resultado = obtenerClientesDespachoPaginado($pdo, $busqueda, $pagina);

$totalClientes = (int) $pdo->query("SELECT COUNT(*) FROM despacho_clientes")->fetchColumn();
$totalZonas    = (int) $pdo->query("SELECT COUNT(DISTINCT denominacion) FROM despacho_clientes WHERE denominacion IS NOT NULL")->fetchColumn();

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
    <title>Clientes - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Clientes</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Clientes: <?php echo number_format($totalClientes); ?></span>
                <span class="stat-pill stat-libre">Zonas: <?php echo $totalZonas; ?></span>
                <a href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=exportar_clientes&busqueda=<?php echo urlencode($busqueda); ?>"
                   class="btn-crear-producto" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-file-excel"></i> Exportar Excel
                </a>
                <button type="button" class="btn-crear-producto" id="btn-abrir-crear-cliente">
                    <i class="fa-solid fa-plus"></i> Agregar Cliente
                </button>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-clientes" class="search-input-productos"
                   value="<?php echo htmlspecialchars($busqueda); ?>"
                   placeholder="Buscar por código, nombre, NIT, municipio, barrio o zona...">
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>NIT / Cédula</th>
                        <th>Nombre</th>
                        <th>Dirección</th>
                        <th>Municipio</th>
                        <th>Barrio</th>
                        <th>Zona</th>
                        <th>Teléfono</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($resultado['filas'])): ?>
                        <?php foreach ($resultado['filas'] as $c): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($c['deudor']); ?></strong></td>
                                <td><?php echo htmlspecialchars($c['nif'] ?? ''); ?></td>
                                <td style="min-width: 260px;"><?php echo htmlspecialchars(nombreClienteDespacho($c)); ?></td>
                                <td style="min-width: 160px;"><?php echo htmlspecialchars($c['calle'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($c['poblacion'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($c['distrito'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($c['denominacion'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($c['telefono'] ?? ''); ?></td>
                                <td class="actions-cell">
                                    <a href="#" class="btn-action btn-editar-cliente" title="Editar Cliente"
                                       data-deudor="<?php echo htmlspecialchars($c['deudor']); ?>"
                                       data-nif="<?php echo htmlspecialchars($c['nif'] ?? ''); ?>"
                                       data-nombre1="<?php echo htmlspecialchars($c['nombre1'] ?? ''); ?>"
                                       data-nombre2="<?php echo htmlspecialchars($c['nombre2'] ?? ''); ?>"
                                       data-calle="<?php echo htmlspecialchars($c['calle'] ?? ''); ?>"
                                       data-poblacion="<?php echo htmlspecialchars($c['poblacion'] ?? ''); ?>"
                                       data-distrito="<?php echo htmlspecialchars($c['distrito'] ?? ''); ?>"
                                       data-denominacion="<?php echo htmlspecialchars($c['denominacion'] ?? ''); ?>"
                                       data-telefono="<?php echo htmlspecialchars($c['telefono'] ?? ''); ?>"
                                       data-zona-transporte="<?php echo htmlspecialchars($c['zona_transporte'] ?? ''); ?>">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <a href="#" class="btn-action btn-delete btn-eliminar-cliente" title="Eliminar Cliente"
                                       data-deudor="<?php echo htmlspecialchars($c['deudor']); ?>"
                                       data-nombre="<?php echo htmlspecialchars(nombreClienteDespacho($c)); ?>">
                                        <i class="fa-solid fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" class="sin-registros">No hay clientes que coincidan con la búsqueda.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <div class="paginacion-container" style="display: flex; justify-content: center; align-items: center; gap: 14px; margin-top: 18px;">
            <?php $qs = 'busqueda=' . urlencode($busqueda); ?>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] <= 1 ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] - 1; ?>">&lsaquo; Anterior</a>
            <span>Página <?php echo $resultado['pagina_actual']; ?> de <?php echo number_format($resultado['total_paginas']); ?> (<?php echo number_format($resultado['total']); ?> clientes)</span>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] >= $resultado['total_paginas'] ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] + 1; ?>">Siguiente &rsaquo;</a>
        </div>

    </div>

<?php
include __DIR__ . '/../layouts/modal_agregar_cliente.php';
include __DIR__ . '/../layouts/modal_editar_cliente.php';
?>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    const DESPACHO_VEHICULOS = [];
</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>
<script>
    (function () {
        const buscador = document.getElementById('buscador-clientes');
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
