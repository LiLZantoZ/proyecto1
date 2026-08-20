<?php
// Configuración de errores y sesión
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_productos.php';
require_once __DIR__ . '/../catalogo_sku/model_catalogo_sku.php';
require_once __DIR__ . '/model_kardex.php';
// notificarProductoNuevo() — avisa al Notificador que hay un producto para pasar al conciliador
require_once __DIR__ . '/../notificaciones/model_notificaciones.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';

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

// Acciones de escritura: requieren el permiso productos_escribir (Administrador y Notificador)
$accionesDeEscritura = ['crear', 'guardar', 'editar', 'actualizar', 'eliminar'];

if (in_array($accion, $accionesDeEscritura)) {
    requierePermiso('productos_escribir', BASE_URL . '/modules/productos/views/productos.php');
}

// Eliminar exige ADEMÁS su propio permiso: el Notificador crea y edita productos, pero no los
// borra. Esta es la defensa real (ocultar el botón en la vista no alcanza: el borrado se dispara
// con un GET que se puede escribir a mano en la barra de direcciones).
if ($accion === 'eliminar') {
    requierePermiso('productos_eliminar', BASE_URL . '/modules/productos/views/productos.php');
}

// Exportar es de solo lectura, pero igual lleva su propio permiso: el Notificador entra al módulo
// a consultar y no debe poder bajarse la base entera de productos y SKU. Como el enlace es un GET,
// ocultar el botón no alcanza — hay que cortarlo también acá.
if ($accion === 'exportar_excel') {
    requierePermiso('productos_exportar', BASE_URL . '/modules/productos/views/productos.php');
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
            // El estado debe ser uno de obtenerEstadosProducto(). Se valida aca ademas del
            // `required` del HTML, porque ese se puede saltar mandando el POST a mano.
            if (empty($sku) || !in_array($estado, obtenerEstadosProducto(), true)) {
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

                // El producto queda pendiente de registrarse en el Formato Conciliador: se le avisa
                // a quien tenga ese trabajo a cargo. Va después de actualizar la actividad y nunca
                // corta el flujo — si el aviso fallara, el producto igual se creó.
                notificarProductoNuevo($pdo, $_SESSION['usuario_id'] ?? null, $sku, $nombre_producto, $lote);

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
            $lote              = trim($_POST['lote'] ?? '');
            $fecha_vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
            $estado            = trim($_POST['estado'] ?? '');

            $fecha_vencimiento = !empty($fecha_vencimiento) ? $fecha_vencimiento : null;

            // El estado debe ser uno de obtenerEstadosProducto(). Se valida aca ademas del
            // `required` del HTML, porque ese se puede saltar mandando el POST a mano.
            if (empty($id) || empty($sku) || !in_array($estado, obtenerEstadosProducto(), true)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit;
            }

            // Nombre y contenido neto se derivan del catálogo de SKU, igual que en 'crear': si se
            // cambia el SKU al editar, estos dos campos quedan sincronizados con el SKU nuevo y no
            // se confía en el valor de solo-lectura que mandó el navegador.
            $skuCatalogo = obtenerSkuPorCodigo($pdo, $sku);
            if (!$skuCatalogo) {
                header("Location: {$redirectUrl}?error=sku_no_catalogado");
                exit;
            }
            $nombre_producto = $skuCatalogo['nombre_producto'];
            $cont_neto       = $skuCatalogo['cont_neto'];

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
    // TABLA DE PRODUCTOS EN TIEMPO REAL (Bodega + Tienda) — una fila por posición asignada,
    // usado para refrescar la tabla completa por AJAX sin recargar la página
    // -------------------------------------------------------------
    case 'posiciones_asignadas':
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(obtenerProductosConUbicacion($pdo));
        exit;

    // -------------------------------------------------------------
    // EXPORTAR EXCEL (2 hojas: "Productos" -una fila por posición asignada, igual que la tabla-
    // y "Skus" -el catálogo completo, mismos datos que el modal "Ver SKUs")
    // -------------------------------------------------------------
    case 'exportar_excel':
        $registrosProductos = obtenerProductosConUbicacion($pdo);
        $registrosSkus      = obtenerCatalogoSku($pdo);
        $logoPath           = __DIR__ . '/../../assets/img/logonutrium.png';

        $filasProductos = [];
        foreach ($registrosProductos as $reg) {
            $filasProductos[] = [
                $reg['Sku'],
                $reg['nombre_producto'],
                $reg['lote'] ?? '',
                !empty($reg['fecha_vencimiento']) ? date('d/m/Y', strtotime($reg['fecha_vencimiento'])) : '',
                $reg['estado'] ?? '',
                $reg['cont_neto'] ?? '',
                !empty($reg['posicion_texto']) ? $reg['posicion_texto'] : 'Libre'
            ];
        }

        $filasSkus = [];
        foreach ($registrosSkus as $sku) {
            $filasSkus[] = [
                $sku['sku'],
                $sku['nombre_producto'],
                !empty($sku['cont_neto']) ? $sku['cont_neto'] : 'N/A',
                $sku['unidades_por_caja'] ?? 'N/A',
                $sku['cajas_por_estiba'] ?? 'N/A'
            ];
        }

        generarXlsxMultiHojaDescargable(
            'productos_' . date('Y-m-d_His') . '.xlsx',
            [
                [
                    'nombreHoja'     => 'Productos',
                    'titulo'         => 'Administrar Productos',
                    'encabezados'    => ['SKU', 'Nombre del Producto', 'Lote', 'Fecha Vencimiento', 'Estado', 'Cont. Neto', 'Posición Asignada'],
                    'filas'          => $filasProductos,
                    'anchosColumnas' => [0 => 12, 1 => 34, 2 => 16, 3 => 16, 4 => 14, 5 => 12, 6 => 22],
                ],
                [
                    'nombreHoja'     => 'Skus',
                    'titulo'         => 'Catálogo de SKU',
                    'encabezados'    => ['SKU', 'Nombre del Producto', 'Cont. Neto', 'Und. x Caja', 'Cajas x Estiba'],
                    'filas'          => $filasSkus,
                    'anchosColumnas' => [0 => 12, 1 => 34, 2 => 14, 3 => 14, 4 => 16],
                ],
            ],
            $logoPath
        );
        break;

    // -------------------------------------------------------------
    // KARDEX DE MOVIMIENTOS POR SKU (solo lectura, solo Administrador)
    // -------------------------------------------------------------
    case 'kardex_por_sku':
        header('Content-Type: application/json; charset=utf-8');
        if (!tienePermiso('productos_ver_kardex')) {
            echo json_encode(['success' => false, 'message' => 'No tienes permiso para ver el Kardex.']);
            exit();
        }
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