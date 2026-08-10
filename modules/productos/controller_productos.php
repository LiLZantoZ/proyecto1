<?php
// Configuración de errores y sesión
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/model_productos.php';
require_once __DIR__ . '/../catalogo_sku/model_catalogo_sku.php';
require_once __DIR__ . '/model_kardex.php';

$idActividad = registrarRendimientoAutomatico($conexion);

// Arma una descripción humana y completa de un producto, para el registro de trazabilidad
function describirProducto($sku, $nombre, $lote, $fechaVencimiento, $estado, $contNeto) {
    $partes = ["SKU {$sku}", "\"{$nombre}\""];
    if (!empty($lote)) $partes[] = "lote {$lote}";
    if (!empty($fechaVencimiento)) $partes[] = "vence " . date('d/m/Y', strtotime($fechaVencimiento));
    if (!empty($estado)) $partes[] = "estado {$estado}";
    if (!empty($contNeto)) $partes[] = "cont. neto {$contNeto}";
    return implode(', ', $partes);
}

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';
// Identificar rol del usuario actual (por ID, no por el nombre del rol que puede cambiar)
$esElevador = (($_SESSION['usuario_rol'] ?? 0) == 3);
$esDespacho = (($_SESSION['usuario_rol'] ?? 0) == 4);
$esEmpleado = (($_SESSION['usuario_rol'] ?? 0) == 2);

// ACCIONES RESTRINGIDAS PARA EL ELEVADOR, DESPACHO Y EMPLEADO (Solo Administrador) — Empleado tiene solo lectura
$accionesRestringidasElevador = ['crear', 'guardar', 'editar', 'actualizar', 'eliminar'];

if (($esElevador || $esDespacho || $esEmpleado) && in_array($accion, $accionesRestringidasElevador)) {
    header("Location: " . BASE_URL . "/modules/productos/views/productos.php?error=acceso_denegado");
    exit();
}

// Protección CSRF: toda petición que modifique datos (POST, o el enlace GET de eliminar) debe traer el token
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar') {
    validarCSRF();
}

// Ruta a la vista principal de productos
$redirectUrl = BASE_URL . '/modules/productos/views/productos.php';

switch ($accion) {

    // -------------------------------------------------------------
    // CREAR PRODUCTO
    // -------------------------------------------------------------
    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $sku               = trim($_POST['sku'] ?? $_POST['Sku'] ?? '');
            $lote              = trim($_POST['lote'] ?? '');
            $fecha_vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
            $estado            = trim($_POST['estado'] ?? '');

            $fecha_vencimiento = !empty($fecha_vencimiento) ? $fecha_vencimiento : null;

            // Validación obligatoria
            if (empty($sku) || empty($estado)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit;
            }

            // Nombre y contenido neto YA NO se toman del formulario: se derivan del catálogo de
            // SKU (única fuente de esos datos), tanto para que el navegador los autocomplete como
            // para que el servidor no confíe en un valor que pudo manipularse en el HTML.
            $skuCatalogo = obtenerSkuPorCodigo($pdo, $sku);
            if (!$skuCatalogo) {
                header("Location: {$redirectUrl}?error=sku_no_catalogado");
                exit;
            }
            $nombre_producto = $skuCatalogo['nombre_producto'];
            $cont_neto       = $skuCatalogo['cont_neto'];

            // Insertar en base de datos (Sin validar duplicidad de SKU para permitir múltiples registros)
            $resultado = crearProducto($pdo, $sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto);

            if ($resultado) {
                $detalle = "Creó el producto: " . describirProducto($sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: {$redirectUrl}?exito=creado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit;
        }
        break;

    // -------------------------------------------------------------
    // EDITAR / ACTUALIZAR PRODUCTO
    // -------------------------------------------------------------
    case 'editar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id                = trim($_POST['id'] ?? '');
            $sku               = trim($_POST['sku'] ?? $_POST['Sku'] ?? '');
            $nombre_producto   = trim($_POST['nombre_producto'] ?? '');
            $lote              = trim($_POST['lote'] ?? '');
            $fecha_vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
            $estado            = trim($_POST['estado'] ?? '');
            $cont_neto         = trim($_POST['cont_neto'] ?? '');

            $fecha_vencimiento = !empty($fecha_vencimiento) ? $fecha_vencimiento : null;

            if (empty($id) || empty($sku) || empty($nombre_producto) || empty($estado)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit;
            }

            $resultado = actualizarProducto($pdo, $id, $sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto);

            if ($resultado) {
                $detalle = "Editó el producto: " . describirProducto($sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: {$redirectUrl}?exito=editado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit;
        }
        break;

    // -------------------------------------------------------------
    // ELIMINAR PRODUCTO
    // -------------------------------------------------------------
    case 'eliminar':
        $id = trim($_GET['id'] ?? $_POST['id'] ?? '');

        if (empty($id)) {
            header("Location: {$redirectUrl}?error=invalid_id");
            exit;
        }

        // Se consulta el producto ANTES de borrarlo para poder describirlo en la trazabilidad
        $productoAEliminar = obtenerProductoPorId($pdo, $id);
        $resultado = eliminarProducto($pdo, $id);

        if ($resultado) {
            if ($productoAEliminar) {
                $detalle = "Eliminó el producto: " . describirProducto(
                    $productoAEliminar['Sku'],
                    $productoAEliminar['nombre_producto'],
                    $productoAEliminar['lote'],
                    $productoAEliminar['fecha_vencimiento'],
                    $productoAEliminar['estado'],
                    $productoAEliminar['cont_neto']
                );
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
            }
            header("Location: {$redirectUrl}?exito=eliminado");
        } else {
            header("Location: {$redirectUrl}?error=bd");
        }
        exit;

    // -------------------------------------------------------------
    // CONSULTA AJAX
    // -------------------------------------------------------------
    case 'obtener_json':
        header('Content-Type: application/json; charset=utf-8');
        $id = trim($_GET['id'] ?? '');
        
        if (!empty($id)) {
            $producto = obtenerProductoPorId($pdo, $id);
            echo json_encode($producto ? $producto : ['error' => 'No encontrado']);
        } else {
            echo json_encode(['error' => 'ID no especificado']);
        }
        exit;

    // -------------------------------------------------------------
    // POSICIONES ASIGNADAS EN TIEMPO REAL (Bodega + Tienda)
    // -------------------------------------------------------------
    case 'posiciones_asignadas':
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(obtenerPosicionesAsignadasPorProducto($pdo));
        exit;

    // -------------------------------------------------------------
    // KARDEX DE MOVIMIENTOS POR SKU (solo lectura, sin restricción de rol)
    // -------------------------------------------------------------
    case 'kardex_por_sku':
        header('Content-Type: application/json; charset=utf-8');
        $sku = trim($_GET['sku'] ?? '');
        $fechaInicio = trim($_GET['fecha_inicio'] ?? '');
        $fechaFin = trim($_GET['fecha_fin'] ?? '');

        if (empty($sku)) {
            echo json_encode(['success' => false, 'message' => 'SKU no especificado']);
            exit;
        }

        try {
            $kardex = obtenerKardexPorSku($pdo, $sku, $fechaInicio ?: null, $fechaFin ?: null);
            echo json_encode(['success' => true] + $kardex);
        } catch (Exception $e) {
            error_log("Error en kardex_por_sku: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'No se pudo cargar el kardex del producto.']);
        }
        exit;

    default:
        header("Location: {$redirectUrl}");
        exit;
}