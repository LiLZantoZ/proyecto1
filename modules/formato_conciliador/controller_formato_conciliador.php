<?php
// modules/formato_conciliador/controller_formato_conciliador.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_formato_conciliador.php';

requierePermiso('modulo_formato_conciliador', BASE_URL . '/public/login.php');

$idActividad = registrarRendimientoAutomatico($conexion);

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
}

switch ($accion) {

    // -------------------------------------------------------------
    // AJAX: buscar un producto ya existente en Administrar Productos
    // por Sku+lote exacto, para autocompletar el modal "Agregar Registro"
    // -------------------------------------------------------------
    case 'buscar_producto':
        header('Content-Type: application/json');
        $sku  = trim($_GET['sku'] ?? '');
        $lote = trim($_GET['lote'] ?? '');

        if (empty($sku) || empty($lote)) {
            echo json_encode(['encontrado' => false]);
            exit();
        }

        $producto = buscarProductoParaFormatoConciliador($pdo, $sku, $lote);
        if ($producto) {
            echo json_encode([
                'encontrado'        => true,
                'descripcion'       => $producto['nombre_producto'],
                'fecha_vencimiento' => $producto['fecha_vencimiento'],
            ]);
        } else {
            echo json_encode(['encontrado' => false]);
        }
        exit();

    // -------------------------------------------------------------
    // AJAX: página de la tabla (con búsqueda server-side)
    // -------------------------------------------------------------
    case 'obtener_pagina':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        $pagina = (int) ($_GET['pagina'] ?? 1);
        echo json_encode(obtenerFormatoConciliadorPaginado($pdo, $busqueda, $pagina));
        exit();

    // -------------------------------------------------------------
    // CREAR REGISTRO
    // -------------------------------------------------------------
    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $fecha             = trim($_POST['fecha'] ?? '');
            $sku               = trim($_POST['sku'] ?? '');
            $descripcion       = trim($_POST['descripcion'] ?? '');
            $lote              = trim($_POST['lote'] ?? '');
            $fecha_vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
            $cantidad          = (int) ($_POST['cantidad'] ?? 0);
            $novedades         = trim($_POST['novedades'] ?? '');
            $estado            = trim($_POST['estado'] ?? '');
            $id_usuario_registro = $_SESSION['usuario_id'] ?? null;

            // Responsable/Código Responsable/Turno ya NO se escriben a mano en el modal: salen
            // de quién está logueado y de la hora del servidor al momento de guardar — nunca se
            // confían al cliente.
            $responsable         = $_SESSION['usuario_nombre'] ?? 'Desconocido';
            $codigo_responsable  = obtenerCodigoResponsablePorRol($_SESSION['nombre_rol'] ?? '');
            $turno               = calcularTurnoActual();

            // El estado ahora es obligatorio y debe ser uno de la lista del modelo. Se valida
            // aca ademas del `required` del HTML, porque ese se puede saltar enviando el POST
            // a mano; asi nunca entra a la base un estado fuera de los tres permitidos.
            if (empty($fecha) || empty($sku) || empty($descripcion) || empty($lote) || $cantidad <= 0
                || !in_array($estado, obtenerEstadosFormatoConciliador(), true)) {
                header("Location: " . BASE_URL . "/modules/formato_conciliador/views/formato_conciliador.php?error=vacio");
                exit();
            }

            $exito = crearRegistroFormatoConciliador(
                $pdo, $fecha, $sku, $descripcion, $lote, $fecha_vencimiento, $cantidad,
                $responsable, $codigo_responsable, $turno, $novedades, $estado, $id_usuario_registro
            );

            if ($exito) {
                actualizarDetalleActividad($pdo, $idActividad, "Registró en Formato Conciliador: SKU {$sku}, lote {$lote}, {$cantidad} unidades, responsable {$responsable}");
                header("Location: " . BASE_URL . "/modules/formato_conciliador/views/formato_conciliador.php?exito=creado");
            } else {
                header("Location: " . BASE_URL . "/modules/formato_conciliador/views/formato_conciliador.php?error=bd");
            }
            exit();
        }
        break;

    default:
        header("Location: " . BASE_URL . "/modules/formato_conciliador/views/formato_conciliador.php");
        exit();
}
?>
