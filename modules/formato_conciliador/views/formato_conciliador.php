<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';

require_once __DIR__ . '/../model_formato_conciliador.php';

requierePermiso('modulo_formato_conciliador', BASE_URL . '/public/login.php');

// Primera página, sin búsqueda, para que la pantalla no cargue vacía — el JS de abajo
// vuelve a pedir por AJAX cada vez que se busca o se cambia de página.
$resultado = obtenerFormatoConciliadorPaginado($pdo, [], 1);
$registros = $resultado['filas'];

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
    <title>Formato Conciliador - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Incluir el sidebar — DESPUÉS de <body> a propósito: sidebar.php manda HTML real (los <link>
// del propio sidebar, la campana de notificaciones) y si esto se incluye ANTES del <!DOCTYPE
// html> de arriba, el navegador recibe contenido antes del doctype y cae en Quirks Mode para
// TODA la página — rompe el box model y puede volver inconsistente el hit-testing de elementos
// position:fixed como los modales. Bug real encontrado 2026-08-14, corregido en las 11 vistas
// que compartían este mismo patrón (ver [[project_bogeda_quirks_mode_doctype]]).
// Esta pantalla ya muestra los ?exito=/?error= con su propio SweetAlert (scripts_formato_conciliador.js),
// así que el aviso flotante del sidebar se limita al flash de sesión — si no, el mismo
// mensaje aparecería dos veces (ver config/mensajes.php).
$mensajeSistemaSoloFlash = true;
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- Área principal -->
    <div class="content-area-trazabilidad">

        <!-- Cabecera -->
        <div class="crud-header">
            <h2>Formato Conciliador</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="button" id="btn-abrir-modal-fc" class="btn-agregar">
                    <i class="fa-solid fa-plus"></i> Agregar Registro
                </button>
                <a href="#" class="btn-agregar" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-file-excel"></i> Exportar Excel
                </a>
            </div>
        </div>

        <!-- Barra de Búsqueda en 5 partes: los cuatro campos de la izquierda apuntan a una columna
             concreta y el último barre el resto de la tabla. Se combinan con AND, así que llenar
             dos cajas afina la búsqueda. Reutiliza el grupo de Posiciones (mismo patrón visual). -->
        <section class="search-container-posiciones search-container-posiciones-grupo search-container-conciliador-grupo">
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-calendar-day search-icon-posiciones"></i>
                <input type="date" id="buscador-fecha" class="search-input-posiciones" title="Buscar por fecha del registro">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-barcode search-icon-posiciones"></i>
                <input type="text" id="buscador-sku" class="search-input-posiciones" placeholder="Buscar por SKU...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-hashtag search-icon-posiciones"></i>
                <input type="text" id="buscador-lote" class="search-input-posiciones" placeholder="Buscar por lote...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-user search-icon-posiciones"></i>
                <input type="text" id="buscador-responsable" class="search-input-posiciones" placeholder="Buscar por responsable...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
                <input type="text" id="buscador-general" class="search-input-posiciones" placeholder="Descripción, vence, cajas, saldos, turno, novedades, estado...">
            </div>
        </section>

        <!-- Tabla de Registros (con barra de desplazamiento horizontal propia — .table-container) -->
        <div class="table-container">
            <table class="styled-table" id="tabla-formato-conciliador">
                <thead>
                    <tr>
                        <th>Cons</th>
                        <th>Fecha</th>
                        <th>SKU</th>
                        <th>Descripción</th>
                        <th>Lote</th>
                        <th>Fecha Vencimiento</th>
                        <th>Cajas</th>
                        <th>Saldos</th>
                        <th>Total Unid.</th>
                        <th>Responsable</th>
                        <th>Código Responsable</th>
                        <th>Turno</th>
                        <th>Novedades</th>
                        <th>Estado</th>
                        <th>Generar Rótulo</th>
                    </tr>
                </thead>
                <tbody id="tbody-formato-conciliador">
                    <?php if (!empty($registros)): ?>
                        <?php foreach ($registros as $reg): ?>
                            <tr>
                                <td style="white-space: nowrap;"><?php echo (int) $reg['id']; ?></td>
                                <td style="white-space: nowrap;"><?php echo !empty($reg['fecha']) ? date('d/m/Y', strtotime($reg['fecha'])) : 'N/A'; ?></td>
                                <td style="white-space: nowrap;"><?php echo htmlspecialchars($reg['sku']); ?></td>
                                <td style="min-width: 220px;"><?php echo htmlspecialchars($reg['descripcion']); ?></td>
                                <td style="white-space: nowrap;"><?php echo htmlspecialchars($reg['lote']); ?></td>
                                <td style="white-space: nowrap;"><?php echo !empty($reg['fecha_vencimiento']) ? date('d/m/Y', strtotime($reg['fecha_vencimiento'])) : 'N/A'; ?></td>
                                <td style="white-space: nowrap; text-align: right;"><?php echo (int) $reg['cajas']; ?></td>
                                <td style="white-space: nowrap; text-align: right;"><?php echo (int) $reg['saldos']; ?></td>
                                <td style="white-space: nowrap; text-align: right;" title="<?php echo !empty($reg['unidades_por_caja']) ? (int) $reg['unidades_por_caja'] . ' unidades por caja' : 'Sin unidades por caja en la maestra'; ?>"><?php echo (int) $reg['cantidad']; ?></td>
                                <td style="white-space: nowrap;"><?php echo htmlspecialchars($reg['responsable']); ?></td>
                                <td style="white-space: nowrap; text-align: center;"><?php echo (int) $reg['codigo_responsable']; ?></td>
                                <td style="white-space: nowrap; text-align: center;"><?php echo htmlspecialchars($reg['turno']); ?></td>
                                <td style="min-width: 160px;"><?php echo !empty($reg['novedades']) ? htmlspecialchars($reg['novedades']) : ''; ?></td>
                                <td style="white-space: nowrap;"><?php echo !empty($reg['estado']) ? htmlspecialchars($reg['estado']) : ''; ?></td>
                                <td style="white-space: nowrap; text-align: center;">
                                    <button type="button" class="btn-rotulo"
                                            data-sku="<?php echo htmlspecialchars($reg['sku']); ?>"
                                            data-descripcion="<?php echo htmlspecialchars($reg['descripcion']); ?>"
                                            data-lote="<?php echo htmlspecialchars($reg['lote']); ?>"
                                            data-vencimiento="<?php echo htmlspecialchars($reg['fecha_vencimiento'] ?? ''); ?>"
                                            data-cajas="<?php echo isset($reg['cajas']) && $reg['cajas'] !== null ? (int) $reg['cajas'] : ''; ?>">
                                        <i class="fa-solid fa-tag"></i> Generar Rótulo
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="15" style="text-align: center; padding: 20px;">Todavía no hay registros en el Formato Conciliador.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="paginacion-controles" id="paginacion-formato-conciliador">
            <button type="button" id="btn-pagina-anterior" disabled>
                <i class="fa-solid fa-chevron-left"></i> Anterior
            </button>
            <span id="paginacion-texto">Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> registros)</span>
            <button type="button" id="btn-pagina-siguiente" <?php echo $resultado['total_paginas'] <= 1 ? 'disabled' : ''; ?>>
                Siguiente <i class="fa-solid fa-chevron-right"></i>
            </button>
        </div>

    </div>

    <?php include __DIR__ . '/../layouts/modal_agregar_registro.php'; ?>
    <?php include __DIR__ . '/../layouts/modal_rotulo.php'; ?>

    <!-- JS GLOBAL PARA LA RUTA -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const FORMATO_CONCILIADOR_PAGINA_ACTUAL = <?php echo (int) $resultado['pagina_actual']; ?>;
        const FORMATO_CONCILIADOR_TOTAL_PAGINAS = <?php echo (int) $resultado['total_paginas']; ?>;
    </script>
    <script src="<?php echo BASE_URL; ?>/modules/formato_conciliador/layouts/scripts_formato_conciliador.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/formato_conciliador/layouts/scripts_formato_conciliador.js'); ?>"></script>

</body>
</html>
