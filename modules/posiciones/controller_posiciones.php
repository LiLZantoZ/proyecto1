<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/model_posiciones.php';

$idActividad = registrarRendimientoAutomatico($conexion);

$model = new PosicionModel();
$accion = $_GET['accion'] ?? $_POST['accion'] ?? 'index';

// Arma una descripción humana y completa de una estiba, para el registro de trazabilidad
function describirEstiba($ubicacion, $sku, $lote, $cantidadCajas, $estibaCompleta, $fechaVencimiento) {
    $partes = ["posición {$ubicacion}", "SKU {$sku}"];
    if (!empty($lote)) $partes[] = "lote {$lote}";
    $partes[] = $estibaCompleta ? "estiba completa" : (!empty($cantidadCajas) ? "{$cantidadCajas} cajas" : "sin cantidad especificada");
    if (!empty($fechaVencimiento)) $partes[] = "vence " . date('d/m/Y', strtotime($fechaVencimiento));
    return implode(', ', $partes);
}

// Identificar rol del usuario actual (por ID, no por el nombre del rol que puede cambiar)
$esElevador = (($_SESSION['usuario_rol'] ?? 0) == 3);

// ACCIONES RESTRINGIDAS PARA EL ELEVADOR (Solo Administrador)
$accionesRestringidasElevador = ['crear', 'eliminar', 'actualizar_detalle'];

if ($esElevador && in_array($accion, $accionesRestringidasElevador)) {
    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=acceso_denegado");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
}

switch ($accion) {

    // --- CREAR POSICIÓN ---
    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ubicacion   = trim($_POST['ubicacion'] ?? '');
            $id_producto = $_POST['id_producto'] ?? null;
            $estado      = $_POST['estado'] ?? 'Disponible';

            if (empty($ubicacion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            if ($model->existeUbicacion($ubicacion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=duplicado");
                exit();
            }

            if ($model->crear($ubicacion, $id_producto, $estado)) {
                actualizarDetalleActividad($pdo, $idActividad, "Creó la posición {$ubicacion} (estado: {$estado})");
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=creada");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- ACCIÓN: ELIMINAR DETALLE DE POSICIÓN ---
    case 'eliminar_detalle':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion = $_POST['id_posicion'] ?? null;

            if (empty($id_posicion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            // Se consulta la estiba ANTES de borrarla para poder describirla en la trazabilidad
            $estibaAEliminar = $model->obtenerDetallePorPosicion($id_posicion);

            if ($model->eliminarDetallePorPosicion($id_posicion)) {
                if ($estibaAEliminar) {
                    $detalle = "Sacó una estiba: " . describirEstiba(
                        $estibaAEliminar['ubicacion'],
                        $estibaAEliminar['sku_producto'],
                        $estibaAEliminar['lote'],
                        $estibaAEliminar['cantidad_cajas'],
                        $estibaAEliminar['estiba_completa'],
                        $estibaAEliminar['fecha_vencimiento']
                    );
                    actualizarDetalleActividad($pdo, $idActividad, $detalle);
                }
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=detalle_eliminado");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- ELIMINAR POSICIÓN ---
    case 'eliminar':
        $id_posicion = $_GET['id'] ?? $_POST['id_posicion'] ?? null;

        if (!empty($id_posicion)) {
            // Se consulta la posición ANTES de borrarla para poder describirla en la trazabilidad
            $posicionAEliminar = $model->obtenerPorId($id_posicion);

            if ($model->eliminar($id_posicion)) {
                if ($posicionAEliminar) {
                    actualizarDetalleActividad($pdo, $idActividad, "Eliminó la posición {$posicionAEliminar['ubicacion']}");
                }
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=eliminada");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
        } else {
            header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=invalid_id");
        }
        exit();
        break;

    // --- AGREGAR PRODUCTOS / DETALLE A POSICIÓN ---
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

            if (empty($id_posicion) || empty($sku_producto)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            if ($model->agregarProductos($id_posicion, $sku_producto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote, $id_usuario_registro)) {
                $posicionActual = $model->obtenerPorId($id_posicion);
                $ubicacionTexto = $posicionActual['ubicacion'] ?? "#{$id_posicion}";
                $detalle = "Agregó una estiba: " . describirEstiba($ubicacionTexto, $sku_producto, $lote, $cantidad_cajas, $estiba_completa, $fecha_vencimiento);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=detalle_registrado");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- ESTADÍSTICAS DE OCUPACIÓN (JSON para el panel en tiempo real) ---
    case 'estadisticas':
        header('Content-Type: application/json');
        echo json_encode($model->obtenerEstadisticas());
        exit();
        break;

    // --- RESUMEN DE CAJAS Y ESTIBAS SEGÚN EL BUSCADOR (JSON en tiempo real) ---
    case 'resumen_busqueda':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        echo json_encode($model->obtenerResumenCajasEstibas($busqueda));
        exit();

    // --- OBTENER DETALLE (JSON para modales) ---
    case 'obtener_detalle':
        header('Content-Type: application/json');
        $id_posicion = $_GET['id_posicion'] ?? 0;
        $detalle = $model->obtenerDetallePorPosicion($id_posicion);
        echo json_encode($detalle ? $detalle : []);
        exit();
        break;

    // --- ACCIÓN POR DEFECTO ---
    case 'index':
    default:
        $busqueda = $_GET['busqueda'] ?? '';
        $posiciones = $model->obtenerTodas($busqueda);
        break;

    // --- ACCIÓN: ACTUALIZAR DETALLE DE POSICIÓN (UPDATE) ---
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
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            if ($model->actualizarDetalle($id_posicion, $sku_producto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote)) {
                $posicionActual = $model->obtenerPorId($id_posicion);
                $ubicacionTexto = $posicionActual['ubicacion'] ?? "#{$id_posicion}";
                $detalle = "Editó una estiba: " . describirEstiba($ubicacionTexto, $sku_producto, $lote, $cantidad_cajas, $estiba_completa, $fecha_vencimiento);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=detalle_actualizado");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;
}
?>