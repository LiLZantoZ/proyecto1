<?php
// modules/trazabilidad/controller_trazabilidad.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';
require_once __DIR__ . '/model_trazabilidad.php';

requierePermiso('modulo_trazabilidad', BASE_URL . '/public/login.php');

$accion = $_GET['accion'] ?? '';

switch ($accion) {

    // -------------------------------------------------------------
    // AJAX: PÁGINA DE LA TABLA (con búsqueda server-side)
    // -------------------------------------------------------------
    case 'obtener_pagina':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        $pagina = (int) ($_GET['pagina'] ?? 1);
        echo json_encode(obtenerTrazabilidadPaginada($pdo, $busqueda, $pagina));
        exit();

    // -------------------------------------------------------------
    // EXPORTAR A EXCEL (.xlsx real: título, logo y bordes)
    // -------------------------------------------------------------
    case 'exportar_excel':
        $registros = obtenerTrazabilidad($pdo);
        $logoPath  = __DIR__ . '/../../assets/img/logonutrium.png';

        $encabezados = ['Fecha Y Hora', 'Usuario', 'Rol', 'Módulo', 'Acción', 'Detalle'];
        $filas = [];
        foreach ($registros as $reg) {
            $filas[] = [
                $reg['fecha_formateada'],
                $reg['nombre_usuario'],
                $reg['nombre_rol'],
                $reg['modulo'],
                $reg['accion'],
                $reg['detalle'] ?? ''
            ];
        }

        generarXlsxDescargable(
            'trazabilidad_' . date('Y-m-d_His') . '.xlsx',
            'Trazabilidad',
            'Trazabilidad Del Sistema',
            $encabezados,
            $filas,
            $logoPath,
            [0 => 18, 1 => 24, 2 => 20, 3 => 14, 4 => 28, 5 => 60]
        );
        break;

    default:
        header("Location: " . BASE_URL . "/modules/trazabilidad/views/trazabilidad.php");
        exit();
}
?>
