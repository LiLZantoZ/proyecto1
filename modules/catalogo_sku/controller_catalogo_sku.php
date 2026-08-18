<?php
// modules/catalogo_sku/controller_catalogo_sku.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_catalogo_sku.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$idActividad = registrarRendimientoAutomatico($conexion);

// Acciones de escritura del catálogo de SKU (igual que en Administrar Productos)
$accionesDeEscritura = ['crear', 'editar', 'importar'];

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

if (in_array($accion, $accionesDeEscritura)) {
    requierePermiso('productos_escribir', BASE_URL . '/modules/productos/views/productos.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
}

$redirectUrl = BASE_URL . '/modules/productos/views/productos.php';

// Detecta columnas del Excel maestro de materiales por el texto del encabezado, igual que
// el import de stock SAP (modules/inventario) y el de traslados de Despacho.
function detectarColumnasCatalogoSku(array $encabezadosCrudos) {
    $encabezados = array_map(function ($v) { return mb_strtolower(trim((string) $v)); }, $encabezadosCrudos);
    $col = ['sku' => null, 'nombre' => null, 'unidades_por_caja' => null, 'cajas_por_estiba' => null, 'unidades_por_estiba' => null];

    foreach ($encabezados as $i => $texto) {
        if ($col['sku'] === null && (str_contains($texto, 'material') || $texto === 'sku')) {
            $col['sku'] = $i;
        } elseif ($col['nombre'] === null && (str_contains($texto, 'texto breve') || str_contains($texto, 'descripcion') || str_contains($texto, 'descripción'))) {
            $col['nombre'] = $i;
        } elseif ($col['unidades_por_caja'] === null && str_contains($texto, 'unidades por caja')) {
            $col['unidades_por_caja'] = $i;
        } elseif ($col['cajas_por_estiba'] === null && (str_contains($texto, 'caja por estiba') || str_contains($texto, 'cja por estiba') || str_contains($texto, 'cajas por estiba'))) {
            $col['cajas_por_estiba'] = $i;
        } elseif ($col['unidades_por_estiba'] === null && (str_contains($texto, 'unidad por estiba') || str_contains($texto, 'unidades por estiba'))) {
            $col['unidades_por_estiba'] = $i;
        }
    }

    return $col;
}

switch ($accion) {

    // -------------------------------------------------------------
    // CREAR SKU (sku + nombre + contenido neto)
    // -------------------------------------------------------------
    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $sku             = trim($_POST['sku'] ?? '');
            $nombre_producto = trim($_POST['nombre_producto'] ?? '');
            $cont_neto       = trim($_POST['cont_neto'] ?? '');

            if (empty($sku) || empty($nombre_producto)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit;
            }

            $resultado = crearSku($pdo, $sku, $nombre_producto, $cont_neto);

            if ($resultado === true) {
                actualizarDetalleActividad($pdo, $idActividad, "Creó el SKU {$sku}: \"{$nombre_producto}\"" . (!empty($cont_neto) ? ", cont. neto {$cont_neto}" : ''));
                header("Location: {$redirectUrl}?exito=sku_creado");
            } else if ($resultado === 'duplicado') {
                header("Location: {$redirectUrl}?error=sku_duplicado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit;
        }
        break;

    // -------------------------------------------------------------
    // EDITAR SKU (nombre, contenido neto y datos de empaque; el sku no se puede renombrar)
    // -------------------------------------------------------------
    case 'editar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $sku                 = trim($_POST['sku'] ?? '');
            $nombre_producto     = trim($_POST['nombre_producto'] ?? '');
            $cont_neto           = trim($_POST['cont_neto'] ?? '');
            $unidades_por_caja   = trim($_POST['unidades_por_caja'] ?? '');
            $cajas_por_estiba    = trim($_POST['cajas_por_estiba'] ?? '');
            $unidades_por_estiba = trim($_POST['unidades_por_estiba'] ?? '');
            $negocio             = trim($_POST['negocio'] ?? '');
            $marca               = trim($_POST['marca'] ?? '');

            if (empty($sku) || empty($nombre_producto)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit;
            }

            if (!obtenerSkuPorCodigo($pdo, $sku)) {
                header("Location: {$redirectUrl}?error=sku_no_existe");
                exit;
            }

            $resultado = actualizarSku($pdo, $sku, $nombre_producto, $cont_neto, $unidades_por_caja, $cajas_por_estiba, $unidades_por_estiba, $negocio, $marca);

            if ($resultado) {
                actualizarDetalleActividad($pdo, $idActividad, "Editó el SKU {$sku}: \"{$nombre_producto}\"" . (!empty($cont_neto) ? ", cont. neto {$cont_neto}" : ''));
                header("Location: {$redirectUrl}?exito=sku_editado");
            } else {
                header("Location: {$redirectUrl}?error=bd");
            }
            exit;
        }
        break;

    // -------------------------------------------------------------
    // IMPORTAR CATÁLOGO DE SKU (Excel maestro de materiales)
    // -------------------------------------------------------------
    case 'importar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_FILES['archivo_catalogo']) || $_FILES['archivo_catalogo']['error'] !== UPLOAD_ERR_OK) {
                header("Location: {$redirectUrl}?error=archivo");
                exit();
            }

            $extension = strtolower(pathinfo($_FILES['archivo_catalogo']['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xlsx', 'xls'], true)) {
                header("Location: {$redirectUrl}?error=formato");
                exit();
            }

            try {
                $spreadsheet = IOFactory::load($_FILES['archivo_catalogo']['tmp_name']);
                $hoja = $spreadsheet->getActiveSheet();
                $filasCrudas = $hoja->toArray(null, false, true, false);

                if (empty($filasCrudas)) {
                    header("Location: {$redirectUrl}?error=vacio");
                    exit();
                }

                $col = detectarColumnasCatalogoSku($filasCrudas[0]);

                if ($col['sku'] === null) {
                    header("Location: {$redirectUrl}?error=encabezados");
                    exit();
                }

                $filas = [];
                foreach ($filasCrudas as $i => $fila) {
                    if ($i === 0) {
                        continue;
                    }
                    $sku = trim((string) ($fila[$col['sku']] ?? ''));
                    if ($sku === '' || !is_numeric($sku)) {
                        continue;
                    }
                    $filas[] = [
                        'sku'                 => $sku,
                        'nombre_producto'     => $col['nombre'] !== null ? trim((string) ($fila[$col['nombre']] ?? '')) : '',
                        'unidades_por_caja'   => $col['unidades_por_caja'] !== null && is_numeric($fila[$col['unidades_por_caja']] ?? null) ? (int) $fila[$col['unidades_por_caja']] : null,
                        'cajas_por_estiba'    => $col['cajas_por_estiba'] !== null && is_numeric($fila[$col['cajas_por_estiba']] ?? null) ? (int) $fila[$col['cajas_por_estiba']] : null,
                        'unidades_por_estiba' => $col['unidades_por_estiba'] !== null && is_numeric($fila[$col['unidades_por_estiba']] ?? null) ? (int) $fila[$col['unidades_por_estiba']] : null,
                    ];
                }

                if (empty($filas)) {
                    header("Location: {$redirectUrl}?error=sin_datos");
                    exit();
                }

                $procesados = importarCatalogoSku($pdo, $filas);

                if ($procesados !== false) {
                    actualizarDetalleActividad($pdo, $idActividad, "Importó el catálogo de SKU: {$procesados} registros");
                    header("Location: {$redirectUrl}?exito=catalogo_importado&filas={$procesados}");
                } else {
                    header("Location: {$redirectUrl}?error=bd");
                }
            } catch (\Throwable $e) {
                error_log("Error al importar el catálogo de SKU: " . $e->getMessage());
                header("Location: {$redirectUrl}?error=lectura");
            }
            exit();
        }
        break;

    // -------------------------------------------------------------
    // AJAX: PÁGINA DEL CATÁLOGO (con búsqueda server-side)
    // -------------------------------------------------------------
    case 'obtener_pagina':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        $pagina = (int) ($_GET['pagina'] ?? 1);
        echo json_encode(obtenerCatalogoSkuPaginado($pdo, $busqueda, $pagina));
        exit();

    // -------------------------------------------------------------
    // CONSULTA AJAX
    // -------------------------------------------------------------
    case 'obtener_json':
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(obtenerCatalogoSku($pdo));
        exit;

    // -------------------------------------------------------------
    // CONSULTA AJAX: datos de un SKU puntual (autocompletar "Agregar Producto")
    // -------------------------------------------------------------
    case 'obtener_por_sku':
        header('Content-Type: application/json; charset=utf-8');
        $sku = trim($_GET['sku'] ?? '');
        $datos = $sku !== '' ? obtenerSkuPorCodigo($pdo, $sku) : false;

        if ($datos) {
            echo json_encode([
                'encontrado'      => true,
                'nombre_producto' => $datos['nombre_producto'],
                'cont_neto'       => $datos['cont_neto'],
            ]);
        } else {
            echo json_encode(['encontrado' => false]);
        }
        exit;

    default:
        header("Location: {$redirectUrl}");
        exit;
}
