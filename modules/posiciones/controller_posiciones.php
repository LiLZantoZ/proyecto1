<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_posiciones.php';
require_once __DIR__ . '/model_movimientos.php';
require_once __DIR__ . '/../catalogo_sku/model_catalogo_sku.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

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

// Cada acción de escritura exige su propio permiso — agregar_detalle/eliminar_detalle usan
// un permiso distinto de crear/eliminar/actualizar_detalle porque Elevador y Despacho SÍ
// pueden mover estibas (es su trabajo) aunque no puedan crear/eliminar posiciones ni editar
// una estiba ya registrada; Empleado no tiene ninguno de los dos.
$permisoRequeridoPorAccion = [
    'crear'              => 'posiciones_crear',
    'actualizar'         => 'posiciones_crear',
    'importar'           => 'posiciones_crear',
    'eliminar'           => 'posiciones_eliminar',
    'actualizar_detalle' => 'posiciones_editar_detalle',
    'agregar_detalle'    => 'posiciones_mover_estibas',
    'eliminar_detalle'   => 'posiciones_mover_estibas',
    // Llevar a picking mueve la estiba Y borra un producto: se exige el permiso de mover
    // estibas acá y, además, el suyo propio justo antes de ejecutar (abajo).
    'llevar_a_picking'   => 'posiciones_mover_estibas',
];

if (isset($permisoRequeridoPorAccion[$accion])) {
    requierePermiso($permisoRequeridoPorAccion[$accion], BASE_URL . '/modules/posiciones/views/posiciones.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar') {
    validarCSRF();
}

switch ($accion) {

    // --- CREAR POSICIÓN ---
    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ubicacion   = trim($_POST['ubicacion'] ?? '');
            $pasillo     = trim($_POST['pasillo'] ?? '');
            $seccion     = trim($_POST['seccion'] ?? '');
            $id_producto = $_POST['id_producto'] ?? null;
            $estado      = $_POST['estado'] ?? 'Disponible';

            if (empty($ubicacion) || empty($pasillo) || empty($seccion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            if ($model->existeUbicacion($ubicacion, $pasillo, $seccion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=duplicado");
                exit();
            }

            if ($model->crear($ubicacion, $pasillo, $seccion, $id_producto, $estado)) {
                actualizarDetalleActividad($pdo, $idActividad, "Creó la posición {$ubicacion} (pasillo {$pasillo}, sección {$seccion}, estado: {$estado})");
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=creada");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- EDITAR POSICIÓN (ubicación/pasillo/sección/estado de una posición ya creada) ---
    case 'actualizar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion = $_POST['id_posicion'] ?? null;
            $ubicacion   = trim($_POST['ubicacion'] ?? '');
            $pasillo     = trim($_POST['pasillo'] ?? '');
            $seccion     = trim($_POST['seccion'] ?? '');
            $estado      = $_POST['estado'] ?? 'Disponible';

            if (empty($id_posicion) || empty($ubicacion) || empty($pasillo) || empty($seccion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            if ($model->existeUbicacion($ubicacion, $pasillo, $seccion, $id_posicion)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=duplicado");
                exit();
            }

            if ($model->actualizar($id_posicion, $ubicacion, $pasillo, $seccion, $estado)) {
                actualizarDetalleActividad($pdo, $idActividad, "Editó la posición #{$id_posicion}: ahora {$ubicacion} (pasillo {$pasillo}, sección {$seccion}, estado: {$estado})");
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=actualizada");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- IMPORTAR POSICIONES DESDE EXCEL (crea las que faltan, actualiza pasillo/sección de las existentes) ---
    case 'importar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (empty($_FILES['archivo_ubicaciones']['tmp_name'])) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=archivo");
                exit();
            }

            $extension = strtolower(pathinfo($_FILES['archivo_ubicaciones']['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xlsx', 'xls'], true)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=formato");
                exit();
            }

            try {
                $spreadsheet = IOFactory::load($_FILES['archivo_ubicaciones']['tmp_name']);
                $hoja = $spreadsheet->getActiveSheet();
                $filasCrudas = $hoja->toArray(null, false, true, false);

                if (empty($filasCrudas)) {
                    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                    exit();
                }

                $filas = [];
                foreach ($filasCrudas as $i => $fila) {
                    if ($i === 0) {
                        continue; // encabezado: Pasillo / Sección / Ubicación
                    }
                    $ubicacion = trim((string) ($fila[2] ?? ''));
                    if ($ubicacion === '') {
                        continue; // fila separadora vacía
                    }
                    $filas[] = [
                        'pasillo'   => trim((string) ($fila[0] ?? '')),
                        'seccion'   => trim((string) ($fila[1] ?? '')),
                        'ubicacion' => $ubicacion,
                    ];
                }

                if (empty($filas)) {
                    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=sin_datos");
                    exit();
                }

                $resultado = $model->importarUbicaciones($filas);

                if ($resultado !== false) {
                    actualizarDetalleActividad($pdo, $idActividad, "Importó ubicaciones desde Excel: {$resultado['insertadas']} creadas, {$resultado['actualizadas']} actualizadas, {$resultado['ya_existian']} sin cambios");
                    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=ubicaciones_importadas&creadas={$resultado['insertadas']}&actualizadas={$resultado['actualizadas']}");
                } else {
                    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
                }
            } catch (\Throwable $e) {
                error_log("Error al importar ubicaciones: " . $e->getMessage());
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=lectura");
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

                    $cantidadMovimiento = $estibaAEliminar['estiba_completa'] ? 1 : ($estibaAEliminar['cantidad_cajas'] > 0 ? $estibaAEliminar['cantidad_cajas'] : 1);
                    registrarMovimiento($pdo, $_SESSION['usuario_id'] ?? null, $id_posicion, $estibaAEliminar['sku_producto'], 'Salida', $cantidadMovimiento, describirEstiba(
                        $estibaAEliminar['ubicacion'],
                        $estibaAEliminar['sku_producto'],
                        $estibaAEliminar['lote'],
                        $estibaAEliminar['cantidad_cajas'],
                        $estibaAEliminar['estiba_completa'],
                        $estibaAEliminar['fecha_vencimiento']
                    ));
                }
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=detalle_eliminado");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- LLEVAR A PICKING: la estiba sale de la posición Y del listado de productos ---
    case 'llevar_a_picking':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        // Borra un registro de Administrar Productos, así que además del permiso de mover
        // estibas exige el suyo propio. NO se apoya en `productos_eliminar`: ese es el permiso
        // del botón de borrar del catálogo, y quien manda estibas a picking no tiene por qué
        // poder borrar productos a mano (es el caso de Control De Almacenamiento).
        requierePermiso('posiciones_llevar_a_picking', BASE_URL . '/modules/posiciones/views/posiciones.php');

        $id_posicion = $_POST['id_posicion'] ?? null;
        if (empty($id_posicion)) {
            header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
            exit();
        }

        $estiba = $model->obtenerDetallePorPosicion($id_posicion);
        if (!$estiba) {
            header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=sin_estiba");
            exit();
        }

        $descripcion = describirEstiba(
            $estiba['ubicacion'], $estiba['sku_producto'], $estiba['lote'],
            $estiba['cantidad_cajas'], $estiba['estiba_completa'], $estiba['fecha_vencimiento']
        );
        $cantidadMovimiento = $estiba['estiba_completa']
            ? 1
            : ($estiba['cantidad_cajas'] > 0 ? $estiba['cantidad_cajas'] : 1);

        // El Kardex se registra ANTES de borrar, no después: movimientos.id_producto tiene FK
        // contra productos(Sku), así que si esta era la última estiba de ese SKU el INSERT
        // fallaría por integridad referencial y el movimiento se perdería en silencio (el
        // registro es "best effort", ver model_movimientos.php). Si el borrado no sale, se
        // deshace el movimiento para no dejar dicho que salió stock que sigue en la posición.
        $movimientoOk = registrarMovimiento($pdo, $_SESSION['usuario_id'] ?? null, $id_posicion,
            $estiba['sku_producto'], 'Salida', $cantidadMovimiento, 'A picking — ' . $descripcion);
        $idMovimiento = $movimientoOk ? (int) $pdo->lastInsertId() : 0;

        $resultadoPicking = $model->llevarEstibaAPicking($id_posicion);

        if (isset($resultadoPicking['error'])) {
            if ($idMovimiento > 0) {
                $pdo->prepare("DELETE FROM movimientos WHERE id_movimiento = :id")
                    ->execute([':id' => $idMovimiento]);
            }
            header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error={$resultadoPicking['codigo']}");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Llevó una estiba a picking: {$descripcion}"
            . ($resultadoPicking['productos_borrados'] > 0 ? '; salió del listado de productos' : ''));

        header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=llevado_a_picking");
        exit();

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

    // --- CONSULTA DEL CUPO DEL CONCILIADOR (AJAX, para avisar en el modal ANTES de guardar) ---
    // Es solo de lectura y devuelve conteos, no datos del producto. La validación de verdad está
    // en 'agregar_detalle' / 'actualizar_detalle': esto es para no hacerle perder el viaje al
    // usuario, no la barrera.
    case 'consultar_cupo':
        header('Content-Type: application/json');
        echo json_encode($model->cupoConciliador(
            trim($_GET['sku'] ?? ''),
            trim($_GET['lote'] ?? ''),
            !empty($_GET['fecha_vencimiento']) ? $_GET['fecha_vencimiento'] : null
        ));
        exit();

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

            if (empty($id_posicion) || empty($sku_producto) || empty($lote) || empty($fecha_vencimiento)) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=vacio");
                exit();
            }

            // El SKU debe existir en el catálogo: cada estiba nueva crea su propia fila de
            // producto (enlazada por id_producto), así que necesita nombre/cont. neto reales.
            $skuCatalogo = obtenerSkuPorCodigo($pdo, $sku_producto);
            if (!$skuCatalogo) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=sku_no_catalogado");
                exit();
            }

            // Una estiba solo se puede ubicar si ese producto exacto (SKU + lote + vencimiento) fue
            // registrado en el Formato Conciliador, y como máximo tantas veces como registros tenga
            // ahí. Ver cupoConciliador() en el modelo para el detalle de la regla.
            $cupo = $model->cupoConciliador($sku_producto, $lote, $fecha_vencimiento);
            if ($cupo['cupo'] === 0) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=sin_registro_conciliador");
                exit();
            }
            if ($cupo['disponibles'] <= 0) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=cupo_conciliador_agotado");
                exit();
            }

            if ($model->agregarProductos($id_posicion, $sku_producto, $skuCatalogo['nombre_producto'], $skuCatalogo['cont_neto'], $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote, $id_usuario_registro)) {
                $posicionActual = $model->obtenerPorId($id_posicion);
                $ubicacionTexto = $posicionActual['ubicacion'] ?? "#{$id_posicion}";
                $detalle = "Agregó una estiba: " . describirEstiba($ubicacionTexto, $sku_producto, $lote, $cantidad_cajas, $estiba_completa, $fecha_vencimiento);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);

                $cantidadMovimiento = $estiba_completa ? 1 : ($cantidad_cajas > 0 ? $cantidad_cajas : 1);
                registrarMovimiento($pdo, $id_usuario_registro, $id_posicion, $sku_producto, 'Ingreso', $cantidadMovimiento, describirEstiba($ubicacionTexto, $sku_producto, $lote, $cantidad_cajas, $estiba_completa, $fecha_vencimiento));

                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?exito=detalle_registrado");
            } else {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=bd");
            }
            exit();
        }
        break;

    // --- EXPORTAR EXCEL (todas las posiciones, sin filtrar ni paginar) ---
    case 'exportar_excel':
        $registros = $model->obtenerTodasParaExportar();
        $logoPath  = __DIR__ . '/../../assets/img/logonutrium.png';

        $encabezados = ['Pasillo', 'Sección', 'Ubicación', 'Estado', 'SKU', 'Cajas', 'Lote', 'Vence'];
        $filas = [];
        foreach ($registros as $reg) {
            $cajasTexto = $reg['estiba_completa'] == 1
                ? 'Estiba completa'
                : (!empty($reg['cantidad_cajas']) ? $reg['cantidad_cajas'] : '');
            $filas[] = [
                $reg['pasillo'] ?? '',
                $reg['seccion_fisica'] ?? '',
                $reg['ubicacion'],
                $reg['estado'],
                $reg['skus_asignados'] ?? '',
                $cajasTexto,
                $reg['lote'] ?? '',
                !empty($reg['fecha_vencimiento']) ? date('d/m/Y', strtotime($reg['fecha_vencimiento'])) : ''
            ];
        }

        generarXlsxDescargable(
            'posiciones_' . date('Y-m-d_His') . '.xlsx',
            'Posiciones',
            'Posiciones De Bodega',
            $encabezados,
            $filas,
            $logoPath,
            [0 => 10, 1 => 10, 2 => 16, 3 => 14, 4 => 16, 5 => 16, 6 => 18, 7 => 14]
        );
        break;

    // --- ESTADÍSTICAS DE OCUPACIÓN (JSON para el panel en tiempo real) ---
    case 'estadisticas':
        header('Content-Type: application/json');
        echo json_encode($model->obtenerEstadisticas());
        exit();
        break;

    // --- RESUMEN DE CAJAS Y ESTIBAS SEGÚN LOS 3 BUSCADORES + ESTADO (JSON en tiempo real) ---
    case 'resumen_busqueda':
        header('Content-Type: application/json');
        $busquedaPasillo   = trim($_GET['pasillo'] ?? '');
        $busquedaSeccion   = trim($_GET['seccion'] ?? '');
        $busquedaUbicacion = trim($_GET['ubicacion'] ?? '');
        $estadoFiltro      = trim($_GET['estado'] ?? 'total');
        echo json_encode($model->obtenerResumenCajasEstibas($busquedaPasillo, $busquedaSeccion, $busquedaUbicacion, $estadoFiltro));
        exit();

    // --- PÁGINA DE POSICIONES SEGÚN LOS 3 BUSCADORES + ESTADO (JSON para la grilla AJAX) ---
    case 'obtener_pagina':
        header('Content-Type: application/json');
        $busquedaPasillo   = trim($_GET['pasillo'] ?? '');
        $busquedaSeccion   = trim($_GET['seccion'] ?? '');
        $busquedaUbicacion = trim($_GET['ubicacion'] ?? '');
        $estadoFiltro      = trim($_GET['estado'] ?? 'total');
        $pagina            = $_GET['pagina'] ?? 1;
        echo json_encode($model->obtenerTodasPaginado($busquedaPasillo, $busquedaSeccion, $busquedaUbicacion, $estadoFiltro, $pagina));
        exit();

    // --- PLANO DE UN PASILLO (JSON para la vista de cuadrícula) ---
    // Solo lectura, igual que 'obtener_pagina': no lleva permiso propio porque el plano no
    // muestra ni habilita nada que la grilla de tarjetas no muestre ya.
    case 'plano':
        header('Content-Type: application/json');
        $pasilloPlano = trim($_GET['pasillo'] ?? '');
        $seccionPlano = trim($_GET['seccion'] ?? '');
        echo json_encode($model->obtenerPlano($pasilloPlano, $seccionPlano));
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

            $skuCatalogo = obtenerSkuPorCodigo($pdo, $sku_producto);
            if (!$skuCatalogo) {
                header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=sku_no_catalogado");
                exit();
            }

            // El cupo del conciliador solo se revisa si la edición CAMBIA el producto (SKU, lote o
            // vencimiento): esa fila ya ocupa su lugar, así que corregir cajas u observaciones no
            // tiene por qué pedir cupo. Sin esta distinción, las estibas anteriores a esta regla
            // —que no tienen registro en el conciliador— quedarían imposibles de editar.
            $detalleActual = $model->obtenerDetallePorPosicion($id_posicion);
            $cambioDeProducto = !$detalleActual
                || (string) $detalleActual['sku_producto'] !== (string) $sku_producto
                || trim((string) $detalleActual['lote']) !== trim((string) $lote)
                || (string) $detalleActual['fecha_vencimiento'] !== (string) $fecha_vencimiento;

            if ($cambioDeProducto) {
                $cupo = $model->cupoConciliador($sku_producto, $lote, $fecha_vencimiento, $id_posicion);
                if ($cupo['cupo'] === 0) {
                    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=sin_registro_conciliador");
                    exit();
                }
                if ($cupo['disponibles'] <= 0) {
                    header("Location: " . BASE_URL . "/modules/posiciones/views/posiciones.php?error=cupo_conciliador_agotado");
                    exit();
                }
            }

            if ($model->actualizarDetalle($id_posicion, $sku_producto, $skuCatalogo['nombre_producto'], $skuCatalogo['cont_neto'], $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote)) {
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