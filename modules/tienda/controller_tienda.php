<?php
// modules/tienda/controller_tienda.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_tienda.php';
require_once __DIR__ . '/../catalogo_sku/model_catalogo_sku.php';

$idActividad = registrarRendimientoAutomatico($conexion);

requierePermiso('modulo_tienda', BASE_URL . '/public/login.php');

$model = new TiendaModel();
$accion = $_GET['accion'] ?? $_POST['accion'] ?? 'index';
$redirectUrl = BASE_URL . '/modules/tienda/views/tienda.php';

// Protección CSRF: toda petición que modifique datos (POST, o los enlaces GET de eliminar) debe traer el token
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar_seccion' || $accion === 'eliminar') {
    validarCSRF();
}

// Arma una descripción humana y completa de un producto, para el registro de trazabilidad
function describirEstibaTienda($seccion, $ubicacion, $sku, $lote, $cantidadCajas, $estibaCompleta, $fechaVencimiento) {
    $partes = ["sección {$seccion}", "posición {$ubicacion}", "SKU {$sku}"];
    if (!empty($lote)) $partes[] = "lote {$lote}";
    $partes[] = $estibaCompleta ? "caja completa" : (!empty($cantidadCajas) ? "{$cantidadCajas} unidades" : "sin cantidad especificada");
    if (!empty($fechaVencimiento)) $partes[] = "vence " . date('d/m/Y', strtotime($fechaVencimiento));
    return implode(', ', $partes);
}

switch ($accion) {

    // -------------------------------------------------------------
    // SECCIONES
    // -------------------------------------------------------------
    case 'crear_seccion':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nombre = trim($_POST['nombre_seccion'] ?? '');

            if (empty($nombre)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }
            if ($model->existeNombreSeccion($nombre)) {
                header("Location: {$redirectUrl}?error=seccion_duplicada");
                exit();
            }

            if ($model->crearSeccion($nombre)) {
                actualizarDetalleActividad($pdo, $idActividad, "Creó la sección \"{$nombre}\" en Administrar Tienda");
                header("Location: {$redirectUrl}?exito=seccion_creada");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit();
        }
        break;

    case 'actualizar_seccion':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_seccion = $_POST['id_seccion'] ?? '';
            $nombre     = trim($_POST['nombre_seccion'] ?? '');

            if (empty($id_seccion) || empty($nombre)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }
            if ($model->existeNombreSeccion($nombre, $id_seccion)) {
                header("Location: {$redirectUrl}?error=seccion_duplicada");
                exit();
            }

            $seccionAnterior = $model->obtenerSeccionPorId($id_seccion);

            if ($model->actualizarSeccion($id_seccion, $nombre)) {
                $nombreAnterior = $seccionAnterior['nombre_seccion'] ?? '';
                actualizarDetalleActividad($pdo, $idActividad, "Renombró la sección \"{$nombreAnterior}\" a \"{$nombre}\" en Administrar Tienda");
                header("Location: {$redirectUrl}?exito=seccion_actualizada");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit();
        }
        break;

    case 'eliminar_seccion':
        $id_seccion = $_GET['id'] ?? $_POST['id_seccion'] ?? null;

        if (empty($id_seccion)) {
            header("Location: {$redirectUrl}?error=invalid_id");
            exit();
        }

        // Se consulta la sección ANTES de borrarla para poder describirla en la trazabilidad
        $seccionAEliminar = $model->obtenerSeccionPorId($id_seccion);

        if ($model->eliminarSeccion($id_seccion)) {
            if ($seccionAEliminar) {
                actualizarDetalleActividad($pdo, $idActividad, "Eliminó la sección \"{$seccionAEliminar['nombre_seccion']}\" (y todas sus posiciones y estibas) en Administrar Tienda");
            }
            header("Location: {$redirectUrl}?exito=seccion_eliminada");
        } else {
            header("Location: {$redirectUrl}?error=bd");
        }
        exit();

    // -------------------------------------------------------------
    // POSICIONES
    // -------------------------------------------------------------
    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ubicacion  = trim($_POST['ubicacion'] ?? '');
            $id_seccion = $_POST['id_seccion'] ?? null;
            $estado     = $_POST['estado'] ?? 'Disponible';

            if (empty($ubicacion) || empty($id_seccion)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }
            if ($model->existeUbicacion($ubicacion)) {
                header("Location: {$redirectUrl}?error=duplicado");
                exit();
            }

            if ($model->crearPosicion($ubicacion, $id_seccion, $estado)) {
                $seccion = $model->obtenerSeccionPorId($id_seccion);
                $nombreSeccion = $seccion['nombre_seccion'] ?? "#{$id_seccion}";
                actualizarDetalleActividad($pdo, $idActividad, "Creó la posición {$ubicacion} en la sección {$nombreSeccion} (estado: {$estado})");
                header("Location: {$redirectUrl}?exito=creada");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit();
        }
        break;

    case 'eliminar':
        $id_posicion = $_GET['id'] ?? $_POST['id_posicion'] ?? null;

        if (empty($id_posicion)) {
            header("Location: {$redirectUrl}?error=invalid_id");
            exit();
        }

        $posicionAEliminar = $model->obtenerPosicionPorId($id_posicion);

        if ($model->eliminarPosicion($id_posicion)) {
            if ($posicionAEliminar) {
                $nombreSeccion = $posicionAEliminar['nombre_seccion'] ?? '';
                actualizarDetalleActividad($pdo, $idActividad, "Eliminó la posición {$posicionAEliminar['ubicacion']} de la sección {$nombreSeccion}");
            }
            header("Location: {$redirectUrl}?exito=eliminada");
        } else {
            header("Location: {$redirectUrl}?error=bd");
        }
        exit();

    // -------------------------------------------------------------
    // DETALLE / ESTIBAS
    // -------------------------------------------------------------
    case 'agregar_detalle':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion       = $_POST['id_posicion'] ?? null;
            $sku_producto      = trim($_POST['sku_producto'] ?? '');
            $lote              = trim($_POST['lote'] ?? '');
            $cantidad_cajas    = intval($_POST['cantidad_cajas'] ?? 0);
            $estiba_completa   = isset($_POST['estiba_completa']) ? 1 : 0;
            $fecha_vencimiento = !empty($_POST['fecha_vencimiento']) ? $_POST['fecha_vencimiento'] : null;
            $observaciones     = trim($_POST['observaciones'] ?? '');
            $id_usuario_registro = $_SESSION['usuario_id'] ?? null;

            if (empty($id_posicion) || empty($sku_producto) || empty($lote) || empty($fecha_vencimiento)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }

            // El SKU debe existir en el catálogo: cada estiba nueva crea su propia fila de
            // producto (enlazada por id_producto), así que necesita nombre/cont. neto reales.
            $skuCatalogo = obtenerSkuPorCodigo($pdo, $sku_producto);
            if (!$skuCatalogo) {
                header("Location: {$redirectUrl}?error=sku_no_catalogado");
                exit();
            }

            if ($model->agregarDetalle($id_posicion, $sku_producto, $skuCatalogo['nombre_producto'], $skuCatalogo['cont_neto'], $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote, $id_usuario_registro)) {
                $posicionActual = $model->obtenerPosicionPorId($id_posicion);
                $ubicacionTexto = $posicionActual['ubicacion'] ?? "#{$id_posicion}";
                $seccionTexto = $posicionActual['nombre_seccion'] ?? '';
                $detalle = "Agregó un producto: " . describirEstibaTienda($seccionTexto, $ubicacionTexto, $sku_producto, $lote, $cantidad_cajas, $estiba_completa, $fecha_vencimiento);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: {$redirectUrl}?exito=detalle_registrado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit();
        }
        break;

    case 'actualizar_detalle':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion       = $_POST['id_posicion'] ?? null;
            $sku_producto      = trim($_POST['sku_producto'] ?? '');
            $lote              = trim($_POST['lote'] ?? '');
            $cantidad_cajas    = intval($_POST['cantidad_cajas'] ?? 0);
            $estiba_completa   = isset($_POST['estiba_completa']) ? 1 : 0;
            $fecha_vencimiento = !empty($_POST['fecha_vencimiento']) ? $_POST['fecha_vencimiento'] : null;
            $observaciones     = trim($_POST['observaciones'] ?? '');

            if (empty($id_posicion) || empty($sku_producto)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }

            $skuCatalogo = obtenerSkuPorCodigo($pdo, $sku_producto);
            if (!$skuCatalogo) {
                header("Location: {$redirectUrl}?error=sku_no_catalogado");
                exit();
            }

            if ($model->actualizarDetalle($id_posicion, $sku_producto, $skuCatalogo['nombre_producto'], $skuCatalogo['cont_neto'], $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote)) {
                $posicionActual = $model->obtenerPosicionPorId($id_posicion);
                $ubicacionTexto = $posicionActual['ubicacion'] ?? "#{$id_posicion}";
                $seccionTexto = $posicionActual['nombre_seccion'] ?? '';
                $detalle = "Editó un producto: " . describirEstibaTienda($seccionTexto, $ubicacionTexto, $sku_producto, $lote, $cantidad_cajas, $estiba_completa, $fecha_vencimiento);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: {$redirectUrl}?exito=detalle_actualizado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit();
        }
        break;

    case 'eliminar_detalle':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion = $_POST['id_posicion'] ?? null;

            if (empty($id_posicion)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }

            $estibaAEliminar = $model->obtenerDetallePorPosicion($id_posicion);

            if ($model->eliminarDetallePorPosicion($id_posicion)) {
                if ($estibaAEliminar) {
                    $posicionActual = $model->obtenerPosicionPorId($id_posicion);
                    $seccionTexto = $posicionActual['nombre_seccion'] ?? '';
                    $detalle = "Sacó un producto: " . describirEstibaTienda(
                        $seccionTexto,
                        $estibaAEliminar['ubicacion'],
                        $estibaAEliminar['sku_producto'],
                        $estibaAEliminar['lote'],
                        $estibaAEliminar['cantidad_cajas'],
                        $estibaAEliminar['estiba_completa'],
                        $estibaAEliminar['fecha_vencimiento']
                    );
                    actualizarDetalleActividad($pdo, $idActividad, $detalle);
                }
                header("Location: {$redirectUrl}?exito=detalle_eliminado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit();
        }
        break;

    // -------------------------------------------------------------
    // AJAX: ESTADÍSTICAS Y DETALLE
    // -------------------------------------------------------------
    case 'estadisticas':
        header('Content-Type: application/json');
        echo json_encode($model->obtenerEstadisticas());
        exit();

    case 'resumen_busqueda':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        echo json_encode($model->obtenerResumenCajasEstibas($busqueda));
        exit();

    case 'obtener_detalle':
        header('Content-Type: application/json');
        $id_posicion = $_GET['id_posicion'] ?? 0;
        $detalle = $model->obtenerDetallePorPosicion($id_posicion);
        echo json_encode($detalle ? $detalle : []);
        exit();

    // -------------------------------------------------------------
    // ACCIÓN POR DEFECTO
    // -------------------------------------------------------------
    case 'index':
    default:
        header("Location: {$redirectUrl}");
        exit();
}
?>
