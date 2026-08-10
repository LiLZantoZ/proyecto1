<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// Cargar el modelo de productos
require_once __DIR__ . '/../model_productos.php';
// Cargar el modelo del catálogo de SKU (botones "Agregar SKU" / "Ver SKUs")
require_once __DIR__ . '/../../catalogo_sku/model_catalogo_sku.php';

// Identificar el rol por ID (no por el nombre del rol, que puede cambiar)
$esElevador = (($_SESSION['usuario_rol'] ?? 0) == 3);
$esEmpleado = (($_SESSION['usuario_rol'] ?? 0) == 2);

// Obtener roles para el select de los modales
$stmtRoles = $pdo->query("SELECT id_rol, nombre_rol FROM roles");
$roles = $stmtRoles->fetchAll(PDO::FETCH_ASSOC);

// 2. Consulta a la base de datos para obtener las posiciones existentes
$stmtPosiciones = $pdo->query("SELECT * FROM posiciones ORDER BY id_posicion ASC");
$posiciones = $stmtPosiciones->fetchAll(PDO::FETCH_ASSOC);

// 3. Consulta a la base de datos para obtener los productos con su ubicación asignada
$productos = obtenerProductosConUbicacion($pdo);

// 4. Consulta del catálogo de SKU (para el modal "Ver SKUs")
$catalogoSku = obtenerCatalogoSku($pdo);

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

// Incluir el sidebar
include __DIR__ . '/../../inicio/layout/sidebar.php';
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

    <!-- TARJETA CONTENEDORA FLOTANTE -->
    <div class="card-productos-container">

        <!-- 1. CABECERA: Título y Botón Crear (Oculto para el rol Elevador) -->
        <header class="productos-header">
            <h2>Administrar Productos</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <?php if (!$esElevador && !$esEmpleado): ?>
                    <button type="button" class="btn-crear-producto" onclick="abrirModalCrear()">
                        Agregar Nuevo Producto
                    </button>
                    <button type="button" class="btn-crear-producto" onclick="abrirModalAgregarSku()">
                        Agregar SKU
                    </button>
                <?php endif; ?>
                <button type="button" class="btn-crear-producto" onclick="abrirModalVerSkus()">
                    Ver SKUs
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
                        <th>Posición Asignada</th>
                        <th>Kardex</th>
                        <?php if (!$esElevador && !$esEmpleado): ?>
                            <th>Acciones</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($productos)): ?>
                        <?php foreach ($productos as $prod): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($prod['Sku']); ?></strong></td>
                                <td><?php echo htmlspecialchars($prod['nombre_producto']); ?></td>
                                <td><?php echo htmlspecialchars(!empty($prod['lote']) ? $prod['lote'] : 'N/A'); ?></td>
                                <td>
                                    <?php 
                                        echo !empty($prod['fecha_vencimiento']) 
                                            ? date('d/m/Y', strtotime($prod['fecha_vencimiento'])) 
                                            : 'N/A'; 
                                    ?>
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

                                <td class="text-center celda-posicion-asignada" data-producto-id="<?php echo (int) $prod['id']; ?>">
                                    <?php if (!empty($prod['posicion_asignada'])): ?>
                                        <span class="badge-ubicacion" style="font-weight: 600; color: #2e7d32;">
                                            <?php echo htmlspecialchars($prod['posicion_asignada']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999; font-style: italic;">Libre</span>
                                    <?php endif; ?>
                                </td>

                                <!-- COLUMNA DE KARDEX: SIEMPRE VISIBLE, es de solo lectura -->
                                <td class="text-center">
                                    <button type="button" class="btn-accion-icon" title="Ver Kardex" onclick="abrirModalKardex('<?php echo htmlspecialchars($prod['Sku'], ENT_QUOTES, "UTF-8"); ?>', '<?php echo htmlspecialchars(addslashes($prod['nombre_producto']), ENT_QUOTES, "UTF-8"); ?>')">
                                        <i class="fa-solid fa-clock-rotate-left"></i>
                                    </button>
                                </td>

                                <!-- COLUMNA DE ACCIONES: OCULTA PARA ELEVADOR Y EMPLEADO (solo lectura) -->
                                <?php if (!$esElevador && !$esEmpleado): ?>
                                    <td class="acciones-cell">
                                        <button type="button" class="btn-accion-icon btn-editar" title="Editar Producto" onclick='abrirModalEditar(<?php echo htmlspecialchars(json_encode($prod), ENT_QUOTES, "UTF-8"); ?>)'>
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>

                                        <span class="divider-acciones">|</span>

                                        <button type="button" class="btn-accion-icon btn-eliminar" title="Eliminar Producto" onclick="confirmarEliminar(<?php echo $prod['id']; ?>, '<?php echo htmlspecialchars($prod['Sku'], ENT_QUOTES, "UTF-8"); ?>')">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <!-- Ajusta el colspan dinámicamente si la columna de acciones está oculta -->
                            <td colspan="<?php echo (!$esElevador && !$esEmpleado) ? '9' : '8'; ?>" class="sin-registros">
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