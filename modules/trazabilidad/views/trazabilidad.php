<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';

// Cargar el modelo de trazabilidad
require_once __DIR__ . '/../model_trazabilidad.php';

requierePermiso('modulo_trazabilidad', BASE_URL . '/public/login.php');

// Primera página, sin búsqueda, para que la pantalla no cargue vacía — el JS de abajo
// vuelve a pedir por AJAX cada vez que se busca o se cambia de página.
$resultado = obtenerTrazabilidadPaginada($pdo, '', 1);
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
    <title>Trazabilidad - Proyecto Bodega</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- Área principal -->
    <div class="content-area-trazabilidad">

        <!-- Cabecera -->
        <div class="crud-header">
            <h2>Trazabilidad del Sistema</h2>
            <a href="<?php echo BASE_URL; ?>/modules/trazabilidad/controller_trazabilidad.php?accion=exportar_excel" class="btn-agregar" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-file-excel"></i> Exportar Excel
            </a>
        </div>

        <!-- Barra de Búsqueda -->
        <div class="search-container">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input type="text" id="buscador-trazabilidad" placeholder="Buscar por usuario, rol, módulo, acción o detalle..." class="search-input">
        </div>

        <!-- Tabla de Registros -->
        <div class="table-container">
            <table class="styled-table" id="tabla-trazabilidad">
                <thead>
                    <tr>
                        <th>Fecha y Hora</th>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Módulo</th>
                        <th>Acción</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody id="tbody-trazabilidad">
                    <?php if (!empty($registros)): ?>
                        <?php foreach ($registros as $reg): ?>
                            <tr>
                                <td style="white-space: nowrap;"><?php echo htmlspecialchars($reg['fecha_formateada']); ?></td>
                                <td><?php echo htmlspecialchars($reg['nombre_usuario']); ?></td>
                                <td>
                                    <span style="display: inline-block; background-color: #e2e8f0; color: #2d3748; padding: 6px 10px; border-radius: 4px; font-weight: 600; font-size: 12px; line-height: 1.6;">
                                        <?php echo htmlspecialchars($reg['nombre_rol']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="background-color: #e8f5e9; color: #1b4d1f; padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 12px;">
                                        <?php echo htmlspecialchars($reg['modulo']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($reg['accion']); ?></td>
                                <td style="min-width: 320px; max-width: 480px; white-space: normal;">
                                    <?php echo !empty($reg['detalle']) ? htmlspecialchars($reg['detalle']) : '<span style="color:#999; font-style: italic;">&mdash;</span>'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 20px;">No hay actividad registrada todavía.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="paginacion-controles" id="paginacion-trazabilidad">
            <button type="button" id="btn-pagina-anterior" disabled>
                <i class="fa-solid fa-chevron-left"></i> Anterior
            </button>
            <span id="paginacion-texto">Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> registros)</span>
            <button type="button" id="btn-pagina-siguiente" <?php echo $resultado['total_paginas'] <= 1 ? 'disabled' : ''; ?>>
                Siguiente <i class="fa-solid fa-chevron-right"></i>
            </button>
        </div>

    </div>

    <!-- JS GLOBAL PARA LA RUTA -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';

        (function () {
            const tbody = document.getElementById('tbody-trazabilidad');
            const buscador = document.getElementById('buscador-trazabilidad');
            const textoPaginacion = document.getElementById('paginacion-texto');
            const btnAnterior = document.getElementById('btn-pagina-anterior');
            const btnSiguiente = document.getElementById('btn-pagina-siguiente');

            // Arrancan sincronizadas con lo que ya renderizó PHP (no en 1/1 a secas) — si no,
            // "Siguiente" no hace nada la primera vez porque paginaActual < totalPaginas da falso.
            let paginaActual = <?php echo (int) $resultado['pagina_actual']; ?>;
            let totalPaginas = <?php echo (int) $resultado['total_paginas']; ?>;
            let temporizadorBusqueda;

            function escaparHtml(texto) {
                const div = document.createElement('div');
                div.textContent = texto ?? '';
                return div.innerHTML;
            }

            function renderizarFilas(filas) {
                if (!filas.length) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 20px;">No hay actividad que coincida con la búsqueda.</td></tr>';
                    return;
                }

                tbody.innerHTML = filas.map(reg => `
                    <tr>
                        <td style="white-space: nowrap;">${escaparHtml(reg.fecha_formateada)}</td>
                        <td>${escaparHtml(reg.nombre_usuario)}</td>
                        <td>
                            <span style="display: inline-block; background-color: #e2e8f0; color: #2d3748; padding: 6px 10px; border-radius: 4px; font-weight: 600; font-size: 12px; line-height: 1.6;">
                                ${escaparHtml(reg.nombre_rol)}
                            </span>
                        </td>
                        <td>
                            <span style="background-color: #e8f5e9; color: #1b4d1f; padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 12px;">
                                ${escaparHtml(reg.modulo)}
                            </span>
                        </td>
                        <td>${escaparHtml(reg.accion)}</td>
                        <td style="min-width: 320px; max-width: 480px; white-space: normal;">
                            ${reg.detalle ? escaparHtml(reg.detalle) : '<span style="color:#999; font-style: italic;">&mdash;</span>'}
                        </td>
                    </tr>
                `).join('');
            }

            function cargarPagina(pagina) {
                const params = new URLSearchParams({ accion: 'obtener_pagina', pagina: pagina, busqueda: buscador.value.trim() });

                fetch(`${BASE_URL}/modules/trazabilidad/controller_trazabilidad.php?${params.toString()}`)
                    .then(response => response.json())
                    .then(data => {
                        paginaActual = data.pagina_actual;
                        totalPaginas = data.total_paginas;

                        renderizarFilas(data.filas);
                        textoPaginacion.textContent = `Página ${paginaActual} de ${totalPaginas} (${data.total} registros)`;
                        btnAnterior.disabled = paginaActual <= 1;
                        btnSiguiente.disabled = paginaActual >= totalPaginas;
                    })
                    .catch(error => console.error('Error al cargar la trazabilidad:', error));
            }

            buscador?.addEventListener('input', function () {
                clearTimeout(temporizadorBusqueda);
                temporizadorBusqueda = setTimeout(() => cargarPagina(1), 300);
            });

            btnAnterior?.addEventListener('click', function () {
                if (paginaActual > 1) cargarPagina(paginaActual - 1);
            });

            btnSiguiente?.addEventListener('click', function () {
                if (paginaActual < totalPaginas) cargarPagina(paginaActual + 1);
            });
        })();
    </script>

</body>
</html>
