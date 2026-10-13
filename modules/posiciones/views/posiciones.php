<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_posiciones.php';

// Obtener roles para el select de los modales
$stmtRoles = $pdo->query("SELECT id_rol, nombre_rol FROM roles");
$roles = $stmtRoles->fetchAll(PDO::FETCH_ASSOC);

// 2. Primera página de posiciones (más de 6000 filas reales tras la importación del layout de
// bodega — el JS de abajo vuelve a pedir por AJAX cada vez que se busca o se cambia de página)
$model = new PosicionModel();
$resultado = $model->obtenerTodasPaginado('', '', '', 'total', 1);
$posiciones = $resultado['filas'];

// Estadísticas de ocupación para mostrar junto al título (conteo global, no solo la página actual)
$estadisticas = $model->obtenerEstadisticas();
$totalPosiciones = $estadisticas['total'];
$ocupadas = $estadisticas['ocupadas'];
$libres = $estadisticas['libres'];
$porcentajeOcupadas = $estadisticas['porcentaje_ocupadas'];
$porcentajeLibres = $estadisticas['porcentaje_libres'];
// Conteo de posiciones ocupadas por estado del producto, para las píldoras que filtran por estado
$estadisticasPorEstado = $estadisticas['por_estado'] ?? [];

// Total de cajas sueltas y de estibas completas (se recalcula en tiempo real según el buscador)
$resumenCajas = $model->obtenerResumenCajasEstibas();
$totalCajas = $resumenCajas['cajas'];
$totalEstibas = $resumenCajas['estibas'];

// Pasillos y secciones para el selector del plano (ver "VISTA DE PLANO" más abajo). Es un
// GROUP BY sobre las 6.357 posiciones, no las posiciones mismas: la cuadrícula se pide por AJAX
// recién cuando se entra al plano, así que abrir Posiciones sigue costando lo mismo que antes.
$selectorPlano = $model->pasillosDelPlano();

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';

$imagenRuta = rutaImagenPerfil($imagenBD);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Posiciones De Bodega - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<script>
    // La vista elegida se aplica ANTES de pintar nada. Si se dejara para scripts_plano.js (que
    // corre con DOMContentLoaded, o sea después del primer dibujo), cada vuelta del servidor
    // —y hay una después de cargar o sacar cada estiba— mostraría la grilla de tarjetas por un
    // instante antes de saltar al plano.
    try {
        if (localStorage.getItem('posiciones_vista') === 'plano') {
            document.body.classList.add('vista-plano');
        }
    } catch (e) { /* almacenamiento bloqueado: se abre en tarjetas, que es el modo por defecto */ }
</script>


<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
// Esta pantalla ya muestra los ?exito=/?error= con su propio SweetAlert (scripts_posiciones.js),
// así que el aviso flotante del sidebar se limita al flash de sesión — si no, el mismo
// mensaje aparecería dos veces (ver config/mensajes.php).
$mensajeSistemaSoloFlash = true;
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- CONTENEDOR PRINCIPAL -->
    <main class="content-area-posiciones">

        <!-- 1. CABECERA: Título y Botón Crear (Oculto para Elevador) -->
        <header class="posiciones-header">
            <div class="posiciones-titulo-stats">
                <h2>Posiciones De Bodega</h2>
                <div class="stats-posiciones" id="stats-posiciones">
                    <span class="stat-pill stat-total stat-clicable activo" data-filtro-estado="total">Total: <span id="stat-total"><?php echo $totalPosiciones; ?></span></span>
                    <span class="stat-pill stat-libre stat-clicable" data-filtro-estado="libre">Libres: <span id="stat-libres"><?php echo $libres; ?></span> (<span id="stat-libres-pct"><?php echo number_format($porcentajeLibres, 2); ?></span>%)</span>
                    <span class="stat-pill stat-ocupado stat-clicable" data-filtro-estado="ocupada">Ocupadas: <span id="stat-ocupadas"><?php echo $ocupadas; ?></span> (<span id="stat-ocupadas-pct"><?php echo number_format($porcentajeOcupadas, 2); ?></span>%)</span>
                    <?php
                    // Una píldora por estado de producto, en el orden de obtenerEstadosProducto().
                    // El slug es a la vez la clase de color y el valor que viaja al filtro, así que
                    // agregar un estado nuevo a esa lista lo suma acá solo (bloque CSS aparte).
                    foreach (PosicionModel::estadosGrilla() as $etiquetaEstado):
                        $slugEstado = PosicionModel::slugEstado($etiquetaEstado);
                    ?>
                        <span class="stat-pill stat-estado-<?php echo $slugEstado; ?> stat-clicable" data-filtro-estado="<?php echo $slugEstado; ?>"><?php echo htmlspecialchars($etiquetaEstado); ?>: <span id="stat-estado-<?php echo $slugEstado; ?>"><?php echo $estadisticasPorEstado[$slugEstado] ?? 0; ?></span></span>
                    <?php endforeach; ?>
                    <span class="stat-pill stat-cajas" id="pill-cajas" style="display: none;">Cajas: <span id="stat-cajas"><?php echo $totalCajas; ?></span></span>
                    <span class="stat-pill stat-estibas" id="pill-estibas" style="display: none;">Estibas: <span id="stat-estibas"><?php echo $totalEstibas; ?></span></span>
                </div>
            </div>

            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <!-- Tarjetas / Plano: las dos formas de ver las MISMAS posiciones. El plano no es
                     otra pantalla ni otro permiso, es la misma lista dibujada donde está cada
                     estiba en el rack. La elección se recuerda en el navegador, así que después de
                     cargar o sacar una estiba (que vuelve a esta vista) el plano sigue puesto. -->
                <div class="toggle-vista-posiciones" role="group" aria-label="Forma de ver las posiciones">
                    <button type="button" class="btn-toggle-vista" data-vista="tarjetas">
                        <i class="fa-solid fa-table-cells-large"></i> Tarjetas
                    </button>
                    <button type="button" class="btn-toggle-vista" data-vista="plano">
                        <i class="fa-solid fa-border-all"></i> Plano
                    </button>
                </div>
                <a href="<?php echo BASE_URL; ?>/modules/posiciones/controller_posiciones.php?accion=exportar_excel" class="btn-crear-posicion" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-file-excel"></i> Exportar Excel
                </a>
                <?php if (tienePermiso('posiciones_crear')): ?>
                    <button type="button" class="btn-crear-posicion" onclick="abrirModalImportar()">
                        <i class="fa-solid fa-file-excel"></i> Importar Excel
                    </button>
                    <button type="button" class="btn-crear-posicion" onclick="abrirModalCrear()">
                        <i class="fa-solid fa-plus"></i> Crear Posiciones
                    </button>
                <?php endif; ?>
            </div>
        </header>

        <!-- 2. BARRA DE BÚSQUEDA EN 3 PARTES: Pasillo / Sección / Ubicación (permitida para todos) -->
        <section class="search-container-posiciones search-container-posiciones-grupo">
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-road search-icon-posiciones"></i>
                <input type="text" id="buscador-pasillo" class="search-input-posiciones" placeholder="Buscar por pasillo...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-layer-group search-icon-posiciones"></i>
                <input type="text" id="buscador-seccion" class="search-input-posiciones" placeholder="Buscar por sección...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
                <input type="text" id="buscador-ubicacion" class="search-input-posiciones" placeholder="Buscar por ubicación o SKU...">
            </div>
        </section>

        <!-- 2.5 VISTA DE PLANO: el rack dibujado como cuadrícula nivel × módulo.
             Las coordenadas no son datos nuevos: ya estaban dentro del código de cada ubicación
             (HM5N1A2 = sección H, módulo 5, nivel 1, lado A, puesto 2), solo no se dibujaban.
             El contenido lo arma scripts_plano.js con lo que devuelve accion=plano. -->
        <section class="plano-posiciones" id="plano-posiciones">

            <div class="plano-controles">
                <div class="plano-pasillos" id="plano-pasillos" role="group" aria-label="Pasillo a dibujar">
                    <?php foreach ($selectorPlano['pasillos'] as $pasilloPlano): ?>
                        <button type="button" class="btn-pasillo-plano"
                                data-pasillo="<?php echo htmlspecialchars($pasilloPlano['pasillo']); ?>"
                                title="<?php echo (int) $pasilloPlano['total']; ?> posiciones · secciones <?php echo htmlspecialchars(implode(', ', $pasilloPlano['secciones'])); ?>">
                            Pasillo <?php echo htmlspecialchars($pasilloPlano['pasillo']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <label class="plano-seccion-wrap">
                    <span>Sección</span>
                    <select id="plano-seccion" class="plano-seccion-select">
                        <option value="">Todas</option>
                    </select>
                </label>
            </div>

            <!-- Mismos colores y mismos nombres que las píldoras de arriba y que las tarjetas:
                 la leyenda sale de estadosGrilla(), así que un estado nuevo aparece acá solo. -->
            <div class="plano-leyenda">
                <span class="plano-leyenda-item">
                    <span class="plano-muestra plano-muestra-libre"></span> Libre
                </span>
                <?php foreach (PosicionModel::estadosGrilla() as $etiquetaLeyenda): ?>
                    <span class="plano-leyenda-item">
                        <span class="plano-muestra plano-muestra-<?php echo PosicionModel::slugEstado($etiquetaLeyenda); ?>"></span>
                        <?php echo htmlspecialchars($etiquetaLeyenda); ?>
                    </span>
                <?php endforeach; ?>
                <span class="plano-leyenda-item">
                    <span class="plano-muestra plano-muestra-inexistente"></span> No existe en el layout
                </span>
            </div>

            <div class="plano-contenido" id="plano-contenido"></div>

            <?php if ($selectorPlano['sin_pasillo'] > 0): ?>
                <!-- Una posición sin pasillo no se puede ubicar en ninguna cuadrícula. Se avisa en
                     vez de dejarla desaparecer en silencio del plano. -->
                <p class="plano-aviso">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <?php echo (int) $selectorPlano['sin_pasillo']; ?> posición(es) sin pasillo asignado no entran al plano.
                    Se siguen viendo en la vista de tarjetas.
                </p>
            <?php endif; ?>

        </section>

        <!-- 3. GRID DE TARJETAS (ESTANTERÍAS DINÁMICAS) -->
        <section class="grid-posiciones" id="contenedor-posiciones">

            <?php if (!empty($posiciones)): ?>
                <?php foreach ($posiciones as $pos): ?>
                    <?php
                        $tieneDatos = !empty($pos['skus_asignados']);
                        // El color de la tarjeta y la marca de agua salen del estado del producto
                        // guardado en la posicion. 'Disponible' (o una posicion sin producto
                        // enlazado) mantiene el verde de siempre y no lleva marca de agua.
                        $estadoPos = $tieneDatos ? ($pos['estado_producto'] ?? '') : '';
                        $estadoPosAnormal = ($estadoPos !== '' && $estadoPos !== 'Disponible');
                        $claseEstadoPos = $estadoPosAnormal
                            ? ' estado-' . strtolower(str_replace(' ', '-', $estadoPos))
                            : '';
                    ?>
                    <article class="card-posicion<?php echo $tieneDatos ? ' ocupada' : ''; ?><?php echo $claseEstadoPos; ?>"
                             data-id="<?php echo (int) $pos['id_posicion']; ?>">
                        <?php if (tienePermiso('posiciones_crear')): ?>
                            <button type="button" class="btn-editar-posicion" title="Editar posición" data-id="<?php echo (int) $pos['id_posicion']; ?>">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                        <?php endif; ?>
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
                        <?php if ($estadoPosAnormal): ?>
                            <span class="marca-agua-estado" aria-hidden="true"><?php echo htmlspecialchars($estadoPos); ?></span>
                        <?php endif; ?>
                        <footer class="label-posicion">
                            <?php echo htmlspecialchars($pos['ubicacion']); ?>
                            <?php if (!empty($pos['pasillo']) || !empty($pos['seccion_fisica'])): ?>
                                <span class="label-posicion-pasillo">
                                    <?php
                                        $partesUbi = [];
                                        if (!empty($pos['pasillo'])) $partesUbi[] = 'Pasillo ' . htmlspecialchars($pos['pasillo']);
                                        if (!empty($pos['seccion_fisica'])) $partesUbi[] = 'Sección ' . htmlspecialchars($pos['seccion_fisica']);
                                        echo implode(' · ', $partesUbi);
                                    ?>
                                </span>
                            <?php endif; ?>
                        </footer>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="sin-registros">No hay posiciones registradas actualmente.</p>
            <?php endif; ?>

        </section>

        <div class="paginacion-controles" id="paginacion-posiciones">
            <button type="button" id="btn-pagina-anterior" disabled>
                <i class="fa-solid fa-chevron-left"></i> Anterior
            </button>
            <span id="paginacion-texto">Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> posiciones)</span>
            <button type="button" id="btn-pagina-siguiente" <?php echo $resultado['total_paginas'] <= 1 ? 'disabled' : ''; ?>>
                Siguiente <i class="fa-solid fa-chevron-right"></i>
            </button>
        </div>

    </main>

    <!-- 4. INCLUSIÓN DE MODALES -->
    <?php include __DIR__ . '/../layouts/agregar_posiciones.php'; ?>
    <?php include __DIR__ . '/../layouts/editar_posiciones.php'; ?>
    <?php include __DIR__ . '/../layouts/importar_posiciones.php'; ?>
    <?php include __DIR__ . '/../layouts/detalles_posiciones.php'; ?>

    <!-- JS GLOBAL PARA LA RUTA -->
    <script>
        // Los datos de la página que ya vino renderizada en PHP, para que el modal de detalles
        // no necesite un fetch extra en la primera carga (solo al buscar o cambiar de página)
        let POSICIONES_FILAS_ACTUALES = <?php echo json_encode($posiciones, JSON_UNESCAPED_UNICODE); ?>;
        const POSICIONES_PAGINA_ACTUAL = <?php echo (int) $resultado['pagina_actual']; ?>;
        const POSICIONES_TOTAL_PAGINAS = <?php echo (int) $resultado['total_paginas']; ?>;
        const POSICIONES_PUEDE_EDITAR = <?php echo tienePermiso('posiciones_crear') ? 'true' : 'false'; ?>;
        // Secciones de cada pasillo, para llenar el <select> del plano sin ir al servidor
        const PLANO_SECCIONES_POR_PASILLO = <?php echo json_encode(
            array_column($selectorPlano['pasillos'], 'secciones', 'pasillo'),
            JSON_UNESCAPED_UNICODE
        ); ?>;
    </script>

    <!-- 5. ARCHIVOS JAVASCRIPT EXTERNOS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/posiciones/layouts/scripts_posiciones.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/posiciones/layouts/scripts_posiciones.js'); ?>"></script>
    <script src="<?php echo BASE_URL; ?>/modules/posiciones/layouts/scripts_plano.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/posiciones/layouts/scripts_plano.js'); ?>"></script>

</body>
</html>