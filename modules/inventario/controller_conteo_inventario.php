<?php
// modules/inventario/controller_conteo_inventario.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';
require_once __DIR__ . '/model_conteo_inventario.php';
require_once __DIR__ . '/../notificaciones/model_notificaciones.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$idActividad = registrarRendimientoAutomatico($conexion);

// Este módulo es exclusivo del rol Administrador (id_rol = 1)
if (($_SESSION['usuario_rol'] ?? null) != 1) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$model = new ConteoInventarioModel();
$accion = $_GET['accion'] ?? $_POST['accion'] ?? 'index';
$redirectUrl = BASE_URL . '/modules/inventario/views/conteo_inventario.php';

// Protección CSRF: toda petición que modifique datos (POST, o el enlace GET de eliminar_asignacion) debe traer el token
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar_asignacion') {
    validarCSRF();
}

switch ($accion) {

    // -------------------------------------------------------------
    // REGISTRAR / ELIMINAR UN CONTEO (#1 o #2) DE UNA POSICIÓN
    // -------------------------------------------------------------
    case 'registrar_conteo':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_posicion   = $_POST['id_posicion'] ?? null;
            $numero_conteo = (int) ($_POST['numero_conteo'] ?? 0);
            $sku_contado   = trim($_POST['sku_contado'] ?? '');
            $estibas       = intval($_POST['estibas_contadas'] ?? 0);
            $cajas         = intval($_POST['cajas_contadas'] ?? 0);
            $id_colaborador = !empty($_POST['id_colaborador']) ? $_POST['id_colaborador'] : null;
            $id_usuario    = $_SESSION['usuario_id'] ?? null;

            if (empty($id_posicion) || !in_array($numero_conteo, [1, 2]) || empty($sku_contado)) {
                header('Content-Type: application/json');
                echo json_encode(['exito' => false, 'error' => 'Datos incompletos']);
                exit();
            }

            $conteo = $model->obtenerOCrearConteoActual();
            $resultado = $model->guardarRegistro($conteo['id_conteo'], $id_posicion, $numero_conteo, $sku_contado, $estibas, $cajas, $id_colaborador, $id_usuario);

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
            $id_posicion   = $_POST['id_posicion'] ?? null;
            $numero_conteo = (int) ($_POST['numero_conteo'] ?? 0);

            if (empty($id_posicion) || !in_array($numero_conteo, [1, 2])) {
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
            $id_usuario_asignado = $_POST['id_usuario'] ?? null;

            if (empty($pasillo) || empty($seccion) || !in_array($numero_conteo, [1, 2]) || empty($id_usuario_asignado)) {
                header("Location: {$redirectUrl}?tab=asignaciones&error=vacio");
                exit();
            }

            $conteo = $model->obtenerOCrearConteoActual();
            $resultado = $model->crearAsignacion($conteo['id_conteo'], $pasillo, $seccion, $numero_conteo, $id_usuario_asignado);

            if ($resultado) {
                $usuarios = $model->obtenerUsuariosActivos();
                $nombreUsuarioAsignado = '';
                foreach ($usuarios as $u) {
                    if ($u['id_usuario'] == $id_usuario_asignado) { $nombreUsuarioAsignado = $u['nombreCompleto']; break; }
                }
                actualizarDetalleActividad($pdo, $idActividad, "Asignó a {$nombreUsuarioAsignado} el Conteo #{$numero_conteo} del pasillo {$pasillo}, sección {$seccion}");

                crearNotificacion(
                    $pdo,
                    $_SESSION['usuario_id'] ?? null,
                    $id_usuario_asignado,
                    "Te asignaron el Conteo #{$numero_conteo} — Pasillo {$pasillo}, Sección {$seccion}",
                    'asignacion'
                );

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
                $filasCrudas = $hoja->toArray(null, true, true, false);

                if (empty($filasCrudas)) {
                    header("Location: {$redirectUrl}?tab=stock-sap&error=vacio");
                    exit();
                }

                // Detectar columnas por el texto del encabezado (flexible, ya que no conocemos
                // el formato exacto del archivo que SAP genera)
                $encabezados = array_map(function ($v) { return mb_strtolower(trim((string) $v)); }, $filasCrudas[0]);
                $colSku = null; $colStock = null; $colDescripcion = null;
                foreach ($encabezados as $i => $texto) {
                    if ($colSku === null && (str_contains($texto, 'material') || str_contains($texto, 'sku') || str_contains($texto, 'código') || str_contains($texto, 'codigo'))) {
                        $colSku = $i;
                    }
                    if ($colStock === null && (str_contains($texto, 'stock') || str_contains($texto, 'saldo') || str_contains($texto, 'cantidad'))) {
                        $colStock = $i;
                    }
                    if ($colDescripcion === null && (str_contains($texto, 'descripcion') || str_contains($texto, 'descripción') || str_contains($texto, 'texto'))) {
                        $colDescripcion = $i;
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
                        'sku'         => $sku,
                        'descripcion' => $colDescripcion !== null ? trim((string) ($fila[$colDescripcion] ?? '')) : null,
                        'stock'       => is_numeric($fila[$colStock] ?? null) ? (float) $fila[$colStock] : 0,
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
