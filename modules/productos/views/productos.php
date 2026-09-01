<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';

// Cargar el modelo de productos
require_once __DIR__ . '/../model_productos.php';
// Cargar el modelo del catálogo de SKU (botones "Agregar SKU" / "Ver SKUs")
require_once __DIR__ . '/../../catalogo_sku/model_catalogo_sku.php';

// Obtener roles para el select de los modales
$stmtRoles = $pdo->query("SELECT id_rol, nombre_rol FROM roles");
$roles = $stmtRoles->fetchAll(PDO::FETCH_ASSOC);

// 2. Consulta a la base de datos para obtener las posiciones existentes
$stmtPosiciones = $pdo->query("SELECT * FROM posiciones ORDER BY id_posicion ASC");
$posiciones = $stmtPosiciones->fetchAll(PDO::FETCH_ASSOC);

// 3. Consulta a la base de datos para obtener los productos con su ubicación asignada
$productos = obtenerProductosConUbicacion($pdo);

// 4. Consulta del catálogo de SKU (para el modal "Ver SKUs") — primera página, el resto
// (búsqueda y cambios de página) lo carga scripts_catalogo_sku.js por AJAX
$resultadoCatalogoSku = obtenerCatalogoSkuPaginado($pdo, '', 1);
$catalogoSku = $resultadoCatalogoSku['filas'];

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
    <title>Administrar Productos - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
// Esta pantalla ya muestra los ?exito=/?error= con su propio SweetAlert (scripts_productos.js + scripts_catalogo_sku.js),
// así que el aviso flotante del sidebar se limita al flash de sesión — si no, el mismo
// mensaje aparecería dos veces (ver config/mensajes.php).
$mensajeSistemaSoloFlash = true;
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- TARJETA CONTENEDORA FLOTANTE -->
    <div class="card-productos-container">

        <!-- 1. CABECERA: Título y Botón Crear (Oculto para el rol Elevador) -->
        <header class="productos-header">
            <h2>Administrar Productos</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <?php if (tienePermiso('productos_escribir')): ?>
                    <button type="button" class="btn-crear-producto" onclick="abrirModalCrear()">
                        Agregar Nuevo Producto
                    </button>
                    <button type="button" class="btn-crear-producto" onclick="abrirModalAgregarSku()">
                        Agregar SKU
                    </button>
                    <span class="separador-botones-header"></span>
                <?php endif; ?>
                <button type="button" class="btn-crear-producto" onclick="abrirModalVerSkus()">
                    Ver SKUs
                </button>
                <?php if (tienePermiso('productos_exportar')): ?>
                    <a href="<?php echo BASE_URL; ?>/modules/productos/controller_productos.php?accion=exportar_excel" class="btn-crear-producto" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-excel"></i> Exportar Excel
                    </a>
                <?php endif; ?>
                <button type="button" class="btn-filtro-semaforo rojo" id="btn-filtro-rojo" onclick="filtrarPorSemaforo('rojo')" title="Mostrar solo productos vencidos">
                    Vencidos
                </button>
                <button type="button" class="btn-filtro-semaforo amarillo" id="btn-filtro-amarillo" onclick="filtrarPorSemaforo('amarillo')" title="Mostrar solo productos por vencer (6 meses a 1 año)">
                    Por Vencer
                </button>
                <button type="button" class="btn-filtro-semaforo verde" id="btn-filtro-verde" onclick="filtrarPorSemaforo('verde')" title="Mostrar solo productos con buena vida útil">
                    Buena Vida Útil
                </button>
            </div>
        </header>

        <!-- 2. BARRA DE BÚSQUEDA (Permitida para todos) -->
        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-productos" class="search-input-productos" placeholder="Buscar por SKU, nombre, lote...">
        </section>

        <!-- 3. TABLA DE PRODUCTOS -->
        <section class="table-container-productos">
            <table class="tabla-productos" id="tabla-productos">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Nombre del Producto</th>
                        <th>Lote</th>
                        <th>Fecha Vencimiento</th>
                        <th>Estado</th>
                        <th>Cont. Neto</th>
                        <?php if (tienePermiso('productos_ver_posicion')): ?>
                            <th>Posición Asignada</th>
                        <?php endif; ?>
                        <?php if (tienePermiso('productos_ver_kardex')): ?>
                            <th>Kardex</th>
                        <?php endif; ?>
                        <?php if (tienePermiso('productos_escribir')): ?>
                            <th>Acciones</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($productos)): ?>
                        <?php foreach ($productos as $prod): ?>
                            <?php $semaforo = clasificarSemaforoVencimiento($prod['dias_restantes'] ?? null); ?>
                            <tr data-id="<?php echo (int) $prod['id']; ?>" class="<?php echo $semaforo ? 'fila-semaforo-' . $semaforo : ''; ?>">
                                <td><strong><?php echo htmlspecialchars($prod['Sku']); ?></strong></td>
                                <td><?php echo htmlspecialchars($prod['nombre_producto']); ?></td>
                                <td><?php echo htmlspecialchars(!empty($prod['lote']) ? $prod['lote'] : 'N/A'); ?></td>
                                <td>
                                    <?php if (!empty($prod['fecha_vencimiento'])): ?>
                                        <span class="semaforo-vencimiento <?php echo $semaforo; ?>" title="<?php echo $prod['dias_restantes'] < 0 ? 'Vencido' : 'Vence en ' . $prod['dias_restantes'] . ' día(s)'; ?>"></span>
                                        <?php echo date('d/m/Y', strtotime($prod['fecha_vencimiento'])); ?>
                                        <span class="dias-restantes-vencimiento">
                                            (<?php echo $prod['dias_restantes'] < 0 ? abs($prod['dias_restantes']) . ' días vencido' : $prod['dias_restantes'] . ' días'; ?>)
                                        </span>
                                    <?php else: ?>
                                        N/A
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                        $estadoVal = !empty(trim($prod['estado'] ?? '')) ? $prod['estado'] : 'Sin Estado';
                                        $claseEstado = strtolower(str_replace(' ', '-', $estadoVal));
                                    ?>
                                    <span class="badge-estado <?php echo htmlspecialchars($claseEstado); ?>">
                                        <?php echo htmlspecialchars($estadoVal); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars(!empty($prod['cont_neto']) ? $prod['cont_neto'] : 'N/A'); ?></td>

                                <!-- COLUMNA POSICIÓN ASIGNADA: oculta para el rol Notificador,
                                     que registra producción y no maneja ubicaciones de bodega -->
                                <?php if (tienePermiso('productos_ver_posicion')): ?>
                                    <td class="text-center">
                                        <?php if (!empty($prod['posicion_texto'])): ?>
                                            <span class="badge-ubicacion" style="font-weight: 600; color: #2e7d32;">
                                                <?php echo htmlspecialchars($prod['posicion_texto']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #999; font-style: italic;">Libre</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>

                                <!-- COLUMNA DE KARDEX: solo Administrador (permiso productos_ver_kardex) -->
                                <?php if (tienePermiso('productos_ver_kardex')): ?>
                                    <td class="text-center">
                                        <!-- Los datos viajan en atributos data-, no incrustados en un onclick:
                                             ahí adentro un apóstrofo en el nombre del producto cierra la cadena
                                             de JavaScript y el botón deja de funcionar. Lo engancha el listener
                                             delegado de scripts_productos.js. -->
                                        <button type="button" class="btn-accion-icon btn-kardex" title="Ver Kardex"
                                                data-sku="<?php echo htmlspecialchars($prod['Sku'], ENT_QUOTES, "UTF-8"); ?>"
                                                data-nombre="<?php echo htmlspecialchars($prod['nombre_producto'], ENT_QUOTES, "UTF-8"); ?>">
                                            <i class="fa-solid fa-clock-rotate-left"></i>
                                        </button>
                                    </td>
                                <?php endif; ?>

                                <!-- COLUMNA DE ACCIONES: OCULTA PARA ELEVADOR Y EMPLEADO (solo lectura).
                                     El botón Eliminar va aparte: el Notificador puede editar pero NO eliminar. -->
                                <?php if (tienePermiso('productos_escribir')): ?>
                                    <td class="acciones-cell">
                                        <button type="button" class="btn-accion-icon btn-editar" title="Editar Producto" data-id="<?php echo (int) $prod['id']; ?>">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>

                                        <?php if (tienePermiso('productos_eliminar')): ?>
                                            <span class="divider-acciones">|</span>

                                            <button type="button" class="btn-accion-icon btn-eliminar" title="Eliminar Producto"
                                                    data-id="<?php echo (int) $prod['id']; ?>"
                                                    data-sku="<?php echo htmlspecialchars($prod['Sku'], ENT_QUOTES, "UTF-8"); ?>">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <!-- Ajusta el colspan dinámicamente según qué columnas opcionales
                                 (Posición Asignada, Kardex, Acciones) estén visibles -->
                            <?php $colspanSinRegistros = 6
                                + (tienePermiso('productos_ver_posicion') ? 1 : 0)
                                + (tienePermiso('productos_ver_kardex') ? 1 : 0)
                                + (tienePermiso('productos_escribir') ? 1 : 0); ?>
                            <td colspan="<?php echo $colspanSinRegistros; ?>" class="sin-registros">
                                No hay productos registrados actualmente.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

    <!-- 4. INCLUSIÓN DE MODALES -->
    <?php include __DIR__ . '/../layout/agregar_productos.php'; ?>
    <?php include __DIR__ . '/../layout/editar_productos.php'; ?>
    <?php include __DIR__ . '/../../catalogo_sku/layout/modal_agregar_sku.php'; ?>
    <?php include __DIR__ . '/../../catalogo_sku/layout/modal_editar_sku.php'; ?>
    <?php include __DIR__ . '/../../catalogo_sku/layout/modal_ver_skus.php'; ?>
    <?php include __DIR__ . '/../layout/modal_kardex.php'; ?>

    <!-- JS GLOBAL PARA LA RUTA -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
        const PRODUCTOS_PUEDE_ESCRIBIR = <?php echo tienePermiso('productos_escribir') ? 'true' : 'false'; ?>;
        const PRODUCTOS_PUEDE_VER_KARDEX = <?php echo tienePermiso('productos_ver_kardex') ? 'true' : 'false'; ?>;
        const PRODUCTOS_PUEDE_ELIMINAR = <?php echo tienePermiso('productos_eliminar') ? 'true' : 'false'; ?>;
        const PRODUCTOS_PUEDE_VER_POSICION = <?php echo tienePermiso('productos_ver_posicion') ? 'true' : 'false'; ?>;
        // Filas ya expandidas (una por posición asignada) que renderizó PHP, para que "Editar"
        // no necesite un fetch extra en la primera carga; el refresco periódico (cada 15s) las
        // reemplaza por la versión más reciente que devuelve accion=posiciones_asignadas.
        let PRODUCTOS_FILAS_ACTUALES = <?php echo json_encode($productos, JSON_UNESCAPED_UNICODE); ?>;
        // Datos de la primera página del catálogo de SKU, para que "Editar SKU" no necesite un
        // fetch extra al abrir el modal (el resto de páginas/búsquedas sí se piden por AJAX)
        let CATALOGO_SKU_FILAS_ACTUALES = <?php echo json_encode($catalogoSku, JSON_UNESCAPED_UNICODE); ?>;
        const CATALOGO_SKU_PAGINA_ACTUAL = <?php echo (int) $resultadoCatalogoSku['pagina_actual']; ?>;
        const CATALOGO_SKU_TOTAL_PAGINAS = <?php echo (int) $resultadoCatalogoSku['total_paginas']; ?>;
        // Esta pantalla la comparten scripts_productos.js y scripts_catalogo_sku.js, y ambos
        // leen "?exito=/?error=" de la URL. Se captura UNA sola vez aquí, antes que cualquiera
        // de los dos borre la query string con history.replaceState(); si cada script leyera
        // window.location.search por su cuenta, el que corra primero se la borraría al otro.
        const URL_PARAMS_INICIALES = new URLSearchParams(window.location.search);
    </script>

    <!-- SCRIPTS LIBRERÍAS Y MODULO -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/productos/layout/scripts_productos.js?v=<?php echo assetVersion(__DIR__ . '/../layout/scripts_productos.js'); ?>"></script>
    <script src="<?php echo BASE_URL; ?>/modules/catalogo_sku/layout/scripts_catalogo_sku.js?v=<?php echo assetVersion(__DIR__ . '/../../catalogo_sku/layout/scripts_catalogo_sku.js'); ?>"></script>

</body>
</html>