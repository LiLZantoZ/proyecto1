<?php
// modules/despacho/controller_despacho.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/model_despacho.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$idActividad = registrarRendimientoAutomatico($conexion);

// Módulo exclusivo para Administrador (id_rol = 1) y Despacho (id_rol = 4)
$esAdministrador = (($_SESSION['usuario_rol'] ?? 0) == 1);
$esDespacho       = (($_SESSION['usuario_rol'] ?? 0) == 4);

if (!$esAdministrador && !$esDespacho) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';
$redirectUrl = BASE_URL . '/modules/despacho/views/despacho.php';

// Protección CSRF: toda petición que modifique datos (POST, o el enlace GET de eliminar_lote)
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar_lote') {
    validarCSRF();
}

// Detecta columnas por el texto del encabezado (flexible, igual que el import de stock SAP
// en modules/inventario), para no depender de que la letra de columna sea siempre la misma.
function detectarColumnasMaestra(array $filasCrudas) {
    $filaHeader = null;
    $limite = min(10, count($filasCrudas));
    for ($i = 0; $i < $limite; $i++) {
        foreach ($filasCrudas[$i] as $valor) {
            if (mb_strtolower(trim((string) $valor)) === 'sku') {
                $filaHeader = $i;
                break 2;
            }
        }
    }
    if ($filaHeader === null) {
        return null;
    }

    $encabezados = array_map(function ($v) { return mb_strtolower(trim((string) $v)); }, $filasCrudas[$filaHeader]);
    $col = [
        'hub' => null, 'descripcion_centro' => null, 'centro' => null, 'sku' => null,
        'texto_breve' => null, 'programado' => null, 'cobertura' => null, 'pallets' => null,
        'kg' => null, 'm3' => null, 'pzas' => null, 'cajas' => null, 'vehiculo' => null,
        'dia' => null, 'observacion' => null,
    ];

    foreach ($encabezados as $i => $texto) {
        if ($col['hub'] === null && $texto === 'hub') {
            $col['hub'] = $i;
        } elseif ($col['descripcion_centro'] === null && str_contains($texto, 'descrip') && str_contains($texto, 'centro')) {
            $col['descripcion_centro'] = $i;
        } elseif ($col['centro'] === null && $texto === 'centro') {
            $col['centro'] = $i;
        } elseif ($col['sku'] === null && $texto === 'sku') {
            $col['sku'] = $i;
        } elseif ($col['texto_breve'] === null && str_contains($texto, 'texto breve')) {
            $col['texto_breve'] = $i;
        } elseif ($col['programado'] === null && str_contains($texto, 'programad')) {
            $col['programado'] = $i;
        } elseif ($col['cobertura'] === null && str_contains($texto, 'cobertura')) {
            $col['cobertura'] = $i;
        } elseif ($col['pallets'] === null && str_contains($texto, 'pallet')) {
            $col['pallets'] = $i;
        } elseif ($col['kg'] === null && str_contains($texto, 'kg')) {
            $col['kg'] = $i;
        } elseif ($col['m3'] === null && str_contains($texto, 'm3')) {
            $col['m3'] = $i;
        } elseif ($col['pzas'] === null && (str_contains($texto, 'pzas') || str_contains($texto, 'piezas'))) {
            $col['pzas'] = $i;
        } elseif ($col['cajas'] === null && (str_contains($texto, 'cjs') || str_contains($texto, 'cajas'))) {
            $col['cajas'] = $i;
        } elseif ($col['vehiculo'] === null && str_contains($texto, 'vehicul')) {
            $col['vehiculo'] = $i;
        } elseif ($col['dia'] === null && ($texto === 'dia' || $texto === 'día')) {
            $col['dia'] = $i;
        } elseif ($col['observacion'] === null && str_contains($texto, 'observac')) {
            $col['observacion'] = $i;
        }
    }

    return ['fila_header' => $filaHeader, 'columnas' => $col];
}

function numeroOCero($valor) {
    return is_numeric($valor) ? (float) $valor : 0;
}

switch ($accion) {

    // -------------------------------------------------------------
    // IMPORTAR EXCEL SEMANAL (hojas "Maestra" y "0300")
    // -------------------------------------------------------------
    case 'importar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $semana = trim($_POST['semana'] ?? '');

            if (empty($semana)) {
                header("Location: {$redirectUrl}?error=vacio");
                exit();
            }

            if (!isset($_FILES['archivo_despacho']) || $_FILES['archivo_despacho']['error'] !== UPLOAD_ERR_OK) {
                header("Location: {$redirectUrl}?error=archivo");
                exit();
            }

            $extension = strtolower(pathinfo($_FILES['archivo_despacho']['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xlsx', 'xls'], true)) {
                header("Location: {$redirectUrl}?error=formato");
                exit();
            }

            try {
                // El archivo real tiene 12 hojas (varias con miles de celdas y fórmulas);
                // solo necesitamos "Maestra" y "0300", así que se limita la carga a esas dos
                // (setLoadSheetsOnly) y se omiten estilos/fórmulas (setReadDataOnly / calculateFormulas=false)
                // para que la importación no exceda el tiempo máximo de ejecución de PHP.
                $reader = IOFactory::createReaderForFile($_FILES['archivo_despacho']['tmp_name']);
                $reader->setReadDataOnly(true);
                $reader->setLoadSheetsOnly(['Maestra', '0300']);
                $spreadsheet = $reader->load($_FILES['archivo_despacho']['tmp_name']);

                $hojaMaestra = $spreadsheet->getSheetByName('Maestra');
                $hojaStock   = $spreadsheet->getSheetByName('0300');

                if (!$hojaMaestra || !$hojaStock) {
                    header("Location: {$redirectUrl}?error=hojas_faltantes");
                    exit();
                }

                // --- Hoja "Maestra": traslados (calculateFormulas=false: la fila de totales usa
                // SUM(), pero se descarta igualmente al empezar la lectura después del encabezado) ---
                $filasCrudas = $hojaMaestra->toArray(null, false, true, false);
                $deteccion = detectarColumnasMaestra($filasCrudas);

                if ($deteccion === null || $deteccion['columnas']['sku'] === null) {
                    header("Location: {$redirectUrl}?error=encabezados");
                    exit();
                }

                $col = $deteccion['columnas'];
                $traslados = [];
                foreach ($filasCrudas as $i => $fila) {
                    if ($i <= $deteccion['fila_header']) {
                        continue;
                    }
                    $sku = trim((string) ($fila[$col['sku']] ?? ''));
                    if ($sku === '' || !is_numeric($sku)) {
                        continue;
                    }
                    $traslados[] = [
                        'hub'                => $col['hub'] !== null ? trim((string) ($fila[$col['hub']] ?? '')) : null,
                        'centro'             => $col['centro'] !== null && is_numeric($fila[$col['centro']] ?? null) ? (int) $fila[$col['centro']] : null,
                        'descripcion_centro' => $col['descripcion_centro'] !== null ? trim((string) ($fila[$col['descripcion_centro']] ?? '')) : null,
                        'sku'                => (int) $sku,
                        'texto_breve'        => $col['texto_breve'] !== null ? trim((string) ($fila[$col['texto_breve']] ?? '')) : null,
                        'programado_cajas'   => $col['programado'] !== null ? numeroOCero($fila[$col['programado']] ?? null) : 0,
                        'confirmado_cajas'   => $col['cajas'] !== null ? numeroOCero($fila[$col['cajas']] ?? null) : 0,
                        'confirmado_pallets' => $col['pallets'] !== null ? numeroOCero($fila[$col['pallets']] ?? null) : 0,
                        'confirmado_kg'      => $col['kg'] !== null ? numeroOCero($fila[$col['kg']] ?? null) : 0,
                        'confirmado_m3'      => $col['m3'] !== null ? numeroOCero($fila[$col['m3']] ?? null) : 0,
                        'confirmado_pzas'    => $col['pzas'] !== null ? (int) numeroOCero($fila[$col['pzas']] ?? null) : 0,
                        'cobertura_dias'     => $col['cobertura'] !== null && is_numeric($fila[$col['cobertura']] ?? null) ? (float) $fila[$col['cobertura']] : null,
                        'vehiculo'           => $col['vehiculo'] !== null ? trim((string) ($fila[$col['vehiculo']] ?? '')) : null,
                        'dia'                => $col['dia'] !== null ? trim((string) ($fila[$col['dia']] ?? '')) : null,
                        'observacion'        => $col['observacion'] !== null ? trim((string) ($fila[$col['observacion']] ?? '')) : null,
                    ];
                }

                if (empty($traslados)) {
                    header("Location: {$redirectUrl}?error=sin_datos");
                    exit();
                }

                // --- Hoja "0300": stock de origen (sin encabezados, columna A = SKU, columna B = cantidad) ---
                $filasStock = $hojaStock->toArray(null, false, true, false);
                $stockOrigen = [];
                foreach ($filasStock as $fila) {
                    $sku = trim((string) ($fila[0] ?? ''));
                    if ($sku === '' || !is_numeric($sku)) {
                        continue;
                    }
                    $stockOrigen[] = [
                        'sku'                 => (int) $sku,
                        'cantidad_disponible' => numeroOCero($fila[1] ?? null),
                    ];
                }

                // --- Persistencia en una transacción ---
                $pdo->beginTransaction();

                $idLote = crearLoteDespacho($pdo, $semana, $_FILES['archivo_despacho']['name'], $_SESSION['usuario_id'] ?? null);
                if ($idLote === false) {
                    throw new \RuntimeException('No se pudo crear el lote de despacho.');
                }

                $totalTraslados = insertarTrasladosDespacho($pdo, $idLote, $traslados);
                $totalStock     = insertarStockOrigenDespacho($pdo, $idLote, $stockOrigen);

                if ($totalTraslados === false || $totalStock === false) {
                    throw new \RuntimeException('No se pudieron insertar los datos del lote de despacho.');
                }

                $pdo->commit();

                actualizarDetalleActividad($pdo, $idActividad, "Importó la semana \"{$semana}\": {$totalTraslados} traslados y {$totalStock} SKUs de stock de origen");
                header("Location: {$redirectUrl}?exito=importado&id_lote={$idLote}");
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Error al importar Excel de despacho: " . $e->getMessage());
                header("Location: {$redirectUrl}?error=lectura");
            }
            exit();
        }
        break;

    // -------------------------------------------------------------
    // ELIMINAR LOTE (solo Administrador)
    // -------------------------------------------------------------
    case 'eliminar_lote':
        if (!$esAdministrador) {
            header("Location: {$redirectUrl}?error=acceso_denegado");
            exit();
        }

        $idLote = trim($_GET['id_lote'] ?? $_POST['id_lote'] ?? '');
        if (empty($idLote)) {
            header("Location: {$redirectUrl}?error=invalid_id");
            exit();
        }

        $lote = obtenerLoteDespachoPorId($pdo, $idLote);
        $resultado = eliminarLoteDespacho($pdo, $idLote);

        if ($resultado) {
            if ($lote) {
                actualizarDetalleActividad($pdo, $idActividad, "Eliminó el lote de despacho de la semana \"{$lote['semana']}\"");
            }
            header("Location: {$redirectUrl}?exito=eliminado");
        } else {
            header("Location: {$redirectUrl}?error=bd");
        }
        exit();

    default:
        header("Location: {$redirectUrl}");
        exit();
}
