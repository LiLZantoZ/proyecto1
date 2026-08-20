<?php
// modules/despacho/views/historial.php
// Historial de Pedidos: los controles de despacho ya registrados, de SOLO LECTURA.
//
// Es la misma información que Formato A (sale de las mismas tablas, no hay copia ni tabla nueva
// que mantener sincronizada), pero acá no se crea, no se edita y no se elimina: la única acción
// es el botón azul de ver/imprimir. Formato A es la pantalla de trabajo del día; esta es la de
// consulta del histórico.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_historial', BASE_URL . '/public/login.php');

$busqueda = trim($_GET['busqueda'] ?? '');
$pagina   = (int) ($_GET['pagina'] ?? 1);
$resultado = obtenerFormatoAPaginado($pdo, $busqueda, $pagina);

$resumen = $pdo->query(
    "SELECT COUNT(DISTINCT f.id_formato_a) AS registros,
            COUNT(d.id_detalle)            AS pedidos,
            COALESCE(SUM(d.peso), 0)       AS peso
     FROM despacho_formato_a f
     LEFT JOIN despacho_formato_a_detalle d ON d.id_formato_a = f.id_formato_a"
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
    <title>Historial de Pedidos - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Historial de Pedidos</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Despachos: <?php echo (int) $resumen['registros']; ?></span>
                <span class="stat-pill stat-ocupado">Pedidos: <?php echo (int) $resumen['pedidos']; ?></span>
                <span class="stat-pill stat-libre">Peso: <?php echo number_format((float) $resumen['peso'], 1); ?> kg</span>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-historial" class="search-input-productos"
                   value="<?php echo htmlspecialchars($busqueda); ?>"
                   placeholder="Buscar por placa, conductor o transportadora...">
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Placa</th>
                        <th>Fecha de Cargue</th>
                        <th>Conductor</th>
                        <th>Transportadora</th>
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
                                <td style="white-space: nowrap;"><?php echo !empty($f['fecha_cargue']) ? date('d/m/Y', strtotime($f['fecha_cargue'])) : '—'; ?></td>
                                <td><?php echo htmlspecialchars($f['conductor'] ?? '—'); ?></td>
                                <td><?php echo htmlspecialchars($f['empresa_transportadora'] ?? '—'); ?></td>
                                <td class="text-center"><?php echo (int) $f['cantidad_pedidos']; ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['peso_total'], 1); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['cajas_total'], 0); ?></td>
                                <td style="white-space: nowrap;"><?php echo date('d/m/Y H:i', strtotime($f['fecha_registro'])); ?></td>
                                <td class="actions-cell">
                                    <!-- Solo el botón azul: acá no se edita ni se elimina nada -->
                                    <a href="#" class="btn-action btn-ver-formato-a" title="Ver / Imprimir" data-id="<?php echo (int) $f['id_formato_a']; ?>">
                                        <i class="fa-solid fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="sin-registros">
                                <?php echo $busqueda !== ''
                                    ? 'Ningún despacho coincide con esa búsqueda.'
                                    : 'Todavía no hay despachos en el historial. Aparecen acá en cuanto se registra un control en Formato A.'; ?>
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
            <span>Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> registros)</span>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] >= $resultado['total_paginas'] ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] + 1; ?>">Siguiente &rsaquo;</a>
        </div>

    </div>

<?php
// Solo el modal de ver/imprimir. Los de crear y editar NO se incluyen a propósito: sin ellos en
// el DOM, el JS que los maneja no se engancha y esta pantalla queda de lectura por construcción,
// no solo por no haber puesto los botones.
include __DIR__ . '/../layouts/modal_ver_formato_a.php';
?>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const DESPACHO_VEHICULOS = [];
    const FORMATO_A_PLACAS = [];
</script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>
<script>
    (function () {
        const buscador = document.getElementById('buscador-historial');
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
