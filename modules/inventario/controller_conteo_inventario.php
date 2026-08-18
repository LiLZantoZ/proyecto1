<?php
// modules/inventario/controller_conteo_inventario.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';
require_once __DIR__ . '/model_conteo_inventario.php';
require_once __DIR__ . '/../notificaciones/model_notificaciones.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$idActividad = registrarRendimientoAutomatico($conexion);

$model = new ConteoInventarioModel();
$accion = $_GET['accion'] ?? $_POST['accion'] ?? 'index';
$redirectUrl = BASE_URL . '/modules/inventario/views/conteo_inventario.php';

// Acceso: igual criterio que views/conteo_inventario.php — el permiso 'modulo_inventario' da
// acceso completo; sin él, solo se puede entrar si hay una asignación activa para el ciclo de
// conteo actual, y en ese caso las acciones quedan limitadas a las de la pestaña Conteo (ver
// $accionesSoloAsignacion más abajo).
$conteoParaAcceso = $model->obtenerOCrearConteoActual();
$accesoCompleto = tienePermiso('modulo_inventario');
if (!$accesoCompleto && !$model->tieneAsignacionActiva($_SESSION['usuario_id'] ?? null, $conteoParaAcceso['id_conteo'])) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}
$puedeEditarConteo = tienePermiso('inventario_editar_conteo');

// Acciones permitidas para un usuario que entró solo por asignación (sin 'modulo_inventario'):
// registrar/consultar conteos y ver estadísticas — nada de asignar personal, cargar SAP,
// exportar ni (salvo permiso aparte) eliminar/editar un conteo ya guardado.
$accionesSoloAsignacion = ['registrar_conteo', 'obtener_registro', 'estadisticas'];
if (!$accesoCompleto && !in_array($accion, $accionesSoloAsignacion, true)) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['exito' => false, 'error' => 'No tienes acceso a esta acción.']);
    exit();
}

// Protección CSRF: toda petición que modifique datos (POST, o el enlace GET de eliminar_asignacion) debe traer el token
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar_asignacion') {
    validarCSRF();
}

switch ($accion) {

    // -------------------------------------------------------------
    // REGISTRAR / ELIMINAR UN CONTEO (#1, #2, o #3 de desempate) DE UNA POSICIÓN
    // -------------------------------------------------------------
    case 'registrar_conteo':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion   = $_POST['id_posicion'] ?? null;
            $numero_conteo = (int) ($_POST['numero_conteo'] ?? 0);
            $sku_contado   = trim($_POST['sku_contado'] ?? '');
            $estibas       = intval($_POST['estibas_contadas'] ?? 0);
            $cajas         = intval($_POST['cajas_contadas'] ?? 0);
            $pasillo_contado = trim($_POST['pasillo_contado'] ?? '');
            $pasillo_contado = $pasillo_contado !== '' ? $pasillo_contado : null;
            $id_usuario    = $_SESSION['usuario_id'] ?? null;

            if (empty($id_posicion) || !in_array($numero_conteo, [1, 2, 3]) || empty($sku_contado)) {
                header('Content-Type: application/json');
                echo json_encode(['exito' => false, 'error' => 'Datos incompletos']);
                exit();
            }

            $conteo = $model->obtenerOCrearConteoActual();
            $resultado = $model->guardarRegistro($conteo['id_conteo'], $id_posicion, $numero_conteo, $sku_contado, $estibas, $cajas, $pasillo_contado, $id_usuario, $puedeEditarConteo);

            // Un conteo ya guardado no se puede editar ni sobrescribir (ver comentario en
            // guardarRegistro) — 'ya_existe' no es un error de base de datos, es el resultado
            // esperado de intentar reenviar el formulario de un conteo que ya se guardó antes.
            if ($resultado === 'ya_existe') {
                header('Content-Type: application/json');
                echo json_encode(['exito' => false, 'error' => 'Este conteo ya fue guardado y no se puede editar ni sobrescribir. Si necesitas corregirlo, elimínalo primero.']);
                exit();
            }

            $registroGuardado = null;
            if ($resultado) {
                $posicion = $model->obtenerPosicionPorId($id_posicion);
                $pzas = $model->calcularPiezas($sku_contado, $estibas, $cajas);
                if ($posicion) {
                    $detalle = "Registró el Conteo #{$numero_conteo} de la posición {$posicion['ubicacion']}: SKU {$sku_contado}, {$estibas} estibas, {$cajas} cajas ({$pzas} pzas)";
                    actualizarDetalleActividad($pdo, $idActividad, $detalle);
                }
                $registroGuardado = $model->obtenerRegistro($conteo['id_conteo'], $id_posicion, $numero_conteo);
            }

            header('Content-Type: application/json');
            echo json_encode(['exito' => (bool) $resultado, 'registro' => $registroGuardado]);
            exit();
        }
        break;

    case 'eliminar_registro':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$puedeEditarConteo) {
                header('Content-Type: application/json');
                echo json_encode(['exito' => false, 'error' => 'No tienes permiso para eliminar conteos.']);
                exit();
            }

            $id_posicion   = $_POST['id_posicion'] ?? null;
            $numero_conteo = (int) ($_POST['numero_conteo'] ?? 0);

            if (empty($id_posicion) || !in_array($numero_conteo, [1, 2, 3])) {
                header('Content-Type: application/json');
                echo json_encode(['exito' => false]);
                exit();
            }

            $conteo = $model->obtenerOCrearConteoActual();
            $posicion = $model->obtenerPosicionPorId($id_posicion);
            $resultado = $model->eliminarRegistro($conteo['id_conteo'], $id_posicion, $numero_conteo);

            if ($resultado && $posicion) {
                actualizarDetalleActividad($pdo, $idActividad, "Eliminó el Conteo #{$numero_conteo} de la posición {$posicion['ubicacion']}");
            }

            header('Content-Type: application/json');
            echo json_encode(['exito' => (bool) $resultado]);
            exit();
        }
        break;

    case 'obtener_registro':
        header('Content-Type: application/json');
        $id_posicion = $_GET['id_posicion'] ?? null;
        $numero_conteo = (int) ($_GET['numero_conteo'] ?? 0);
        $conteo = $model->obtenerOCrearConteoActual();
        $registro = $model->obtenerRegistro($conteo['id_conteo'], $id_posicion, $numero_conteo);
        echo json_encode($registro ? $registro : []);
        exit();

    // -------------------------------------------------------------
    // ASIGNACIÓN DE PERSONAL POR ZONA
    // -------------------------------------------------------------
    case 'asignar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $pasillo = trim($_POST['pasillo'] ?? '');
            $seccion = trim($_POST['seccion_fisica'] ?? '');
            $numero_conteo = (int) ($_POST['numero_conteo'] ?? 0);
            $id_usuario_asignado  = $_POST['id_usuario'] ?? null;
            $id_usuario_asignado2 = $_POST['id_usuario_2'] ?? null;

            if (empty($pasillo) || empty($seccion) || !in_array($numero_conteo, [1, 2]) || empty($id_usuario_asignado) || empty($id_usuario_asignado2)) {
                header("Location: {$redirectUrl}?tab=asignaciones&error=vacio");
                exit();
            }

            // Cada zona se asigna a DOS personas DISTINTAS a propósito (para que el doble
            // conteo lo hagan de verdad dos personas trabajando juntas, no una sola marcada dos veces).
            if ((string) $id_usuario_asignado === (string) $id_usuario_asignado2) {
                header("Location: {$redirectUrl}?tab=asignaciones&error=misma_persona");
                exit();
            }

            $conteo = $model->obtenerOCrearConteoActual();
            $resultado = $model->crearAsignacion($conteo['id_conteo'], $pasillo, $seccion, $numero_conteo, $id_usuario_asignado, $id_usuario_asignado2);

            if ($resultado) {
                $usuarios = $model->obtenerUsuariosActivos();
                $nombreUsuarioAsignado = '';
                $nombreUsuarioAsignado2 = '';
                foreach ($usuarios as $u) {
                    if ($u['id_usuario'] == $id_usuario_asignado) { $nombreUsuarioAsignado = $u['nombreCompleto']; }
                    if ($u['id_usuario'] == $id_usuario_asignado2) { $nombreUsuarioAsignado2 = $u['nombreCompleto']; }
                }
                actualizarDetalleActividad($pdo, $idActividad, "Asignó a {$nombreUsuarioAsignado} y {$nombreUsuarioAsignado2} el Conteo #{$numero_conteo} del pasillo {$pasillo}, sección {$seccion}");

                foreach ([$id_usuario_asignado, $id_usuario_asignado2] as $idDestinatario) {
                    crearNotificacion(
                        $pdo,
                        $_SESSION['usuario_id'] ?? null,
                        $idDestinatario,
                        "Te asignaron el Conteo #{$numero_conteo} — Pasillo {$pasillo}, Sección {$seccion}",
                        'asignacion'
                    );
                }

                header("Location: {$redirectUrl}?tab=asignaciones&exito=asignado");
            } else {
                header("Location: {$redirectUrl}?tab=asignaciones&error=bd");
            }
            exit();
        }
        break;

    case 'completar_asignacion':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_asignacion = $_POST['id_asignacion'] ?? null;
            $completado = !empty($_POST['completado']) ? 1 : 0;

            if (empty($id_asignacion)) {
                header('Content-Type: application/json');
                echo json_encode(['exito' => false]);
                exit();
            }

            $resultado = $model->marcarAsignacionCompletada($id_asignacion, $completado);
            if ($resultado) {
                actualizarDetalleActividad($pdo, $idActividad, $completado ? "Marcó una zona de conteo como completada" : "Marcó una zona de conteo como pendiente");
            }

            header('Content-Type: application/json');
            echo json_encode(['exito' => (bool) $resultado]);
            exit();
        }
        break;

    case 'eliminar_asignacion':
        $id_asignacion = $_GET['id'] ?? $_POST['id_asignacion'] ?? null;
        if (!empty($id_asignacion)) {
            $model->eliminarAsignacion($id_asignacion);
            actualizarDetalleActividad($pdo, $idActividad, "Eliminó una asignación de zona de conteo");
        }
        header("Location: {$redirectUrl}?tab=asignaciones&exito=eliminada");
        exit();

    // -------------------------------------------------------------
    // CARGA DE STOCK SAP (archivo Excel)
    // -------------------------------------------------------------
    case 'cargar_stock_sap':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_FILES['archivo_sap']) || $_FILES['archivo_sap']['error'] !== UPLOAD_ERR_OK) {
                header("Location: {$redirectUrl}?tab=stock-sap&error=archivo");
                exit();
            }

            $extension = strtolower(pathinfo($_FILES['archivo_sap']['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xlsx', 'xls'], true)) {
                header("Location: {$redirectUrl}?tab=stock-sap&error=formato");
                exit();
            }

            try {
                $spreadsheet = IOFactory::load($_FILES['archivo_sap']['tmp_name']);
                $hoja = $spreadsheet->getActiveSheet();
                // formatData=false: se necesita el número crudo (20830), no el texto que Excel
                // muestra con el formato de la celda aplicado ("20,830" o "$ 20,830"). Con
                // formatData=true, cualquier columna con separador de miles o símbolo "$" en su
                // formato (típico de un export real de SAP) rompía is_numeric() más abajo y esa
                // columna se guardaba en 0/NULL para casi todas las filas — bug real confirmado
                // con el archivo real: solo pasaban los valores menores a 1000 (sin coma).
                $filasCrudas = $hoja->toArray(null, true, false, false);

                if (empty($filasCrudas)) {
                    header("Location: {$redirectUrl}?tab=stock-sap&error=vacio");
                    exit();
                }

                // Detectar columnas por el texto del encabezado (flexible, ya que no conocemos
                // el formato exacto del archivo que SAP genera)
                $encabezados = array_map(function ($v) { return mb_strtolower(trim((string) $v)); }, $filasCrudas[0]);
                $colSku = null; $colStock = null; $colDescripcion = null; $colValorUnitario = null;

                // Primera pasada: solo coincidencias fuertes de "stock". El export real de SAP trae
                // varias columnas de valor monetario que también contienen la palabra "stock"
                // ("Valor stock CtrlCal.", "Valor stock bloq.") ANTES que la columna de cantidad real
                // ("stock total") — si se aceptara cualquier substring "stock" en una sola pasada, se
                // terminaba cargando un valor monetario (pesos) como si fuera la cantidad de unidades.
                foreach ($encabezados as $i => $texto) {
                    if ($colSku === null && (str_contains($texto, 'material') || str_contains($texto, 'sku') || str_contains($texto, 'código') || str_contains($texto, 'codigo'))) {
                        $colSku = $i;
                    }
                    if ($colStock === null && (str_contains($texto, 'stock total') || str_contains($texto, 'total stock') || str_contains($texto, 'saldo') || str_contains($texto, 'cantidad'))) {
                        $colStock = $i;
                    }
                    if ($colDescripcion === null && (str_contains($texto, 'descripcion') || str_contains($texto, 'descripción') || str_contains($texto, 'texto'))) {
                        $colDescripcion = $i;
                    }
                    // "valor unitario" (costo por unidad, usado para la Reconciliación en $) — no
                    // confundir con las otras columnas "valor ..." del export de SAP (esas son
                    // montos totales, no unitarios).
                    if ($colValorUnitario === null && str_contains($texto, 'valor unitario')) {
                        $colValorUnitario = $i;
                    }
                }

                // Segunda pasada (último recurso): si ninguna columna tuvo una coincidencia fuerte
                // de stock, se acepta cualquiera que solo mencione "stock" (comportamiento anterior).
                if ($colStock === null) {
                    foreach ($encabezados as $i => $texto) {
                        if (str_contains($texto, 'stock')) {
                            $colStock = $i;
                            break;
                        }
                    }
                }

                // Si no se detectan por nombre, se asume: columna A = SKU, columna B = Stock
                if ($colSku === null) $colSku = 0;
                if ($colStock === null) $colStock = 1;

                $filasParaGuardar = [];
                foreach ($filasCrudas as $i => $fila) {
                    if ($i === 0) continue;
                    $sku = trim((string) ($fila[$colSku] ?? ''));
                    if ($sku === '') continue;
                    $filasParaGuardar[] = [
                        'sku'            => $sku,
                        'descripcion'    => $colDescripcion !== null ? trim((string) ($fila[$colDescripcion] ?? '')) : null,
                        'stock'          => is_numeric($fila[$colStock] ?? null) ? (float) $fila[$colStock] : 0,
                        'valor_unitario' => ($colValorUnitario !== null && is_numeric($fila[$colValorUnitario] ?? null)) ? (float) $fila[$colValorUnitario] : null,
                    ];
                }

                $conteo = $model->obtenerOCrearConteoActual();
                $insertados = $model->reemplazarStockSap($conteo['id_conteo'], $filasParaGuardar, $_SESSION['usuario_id'] ?? null);

                if ($insertados !== false) {
                    actualizarDetalleActividad($pdo, $idActividad, "Cargó el stock de SAP: {$insertados} SKUs para el conteo actual");
                    header("Location: {$redirectUrl}?tab=stock-sap&exito=cargado&filas={$insertados}");
                } else {
                    header("Location: {$redirectUrl}?tab=stock-sap&error=bd");
                }
            } catch (\Throwable $e) {
                error_log("Error al procesar archivo SAP: " . $e->getMessage());
                header("Location: {$redirectUrl}?tab=stock-sap&error=lectura");
            }
            exit();
        }
        break;

    // -------------------------------------------------------------
    // AJAX: ESTADÍSTICAS
    // -------------------------------------------------------------
    case 'estadisticas':
        header('Content-Type: application/json');
        $conteo = $model->obtenerOCrearConteoActual();
        $stats = $model->obtenerEstadisticasConteo($conteo['id_conteo']);
        $stats['info_conteo'] = $model->obtenerInfoConteo($conteo);
        echo json_encode($stats);
        exit();

    // -------------------------------------------------------------
    // EXPORTAR A EXCEL (.xlsx multi-hoja con PhpSpreadsheet)
    // -------------------------------------------------------------
    case 'exportar_excel':
        require_once __DIR__ . '/exportar_excel.php';
        break;

    case 'index':
    default:
        header("Location: {$redirectUrl}");
        exit();
}
?>
