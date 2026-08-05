<?php
// modules/trazabilidad/controller_trazabilidad.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';
require_once __DIR__ . '/model_trazabilidad.php';

// Solo Administrador (1) y Empleado (2) pueden exportar la trazabilidad
if (($_SESSION['usuario_rol'] ?? null) != 1 && ($_SESSION['usuario_rol'] ?? null) != 2) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$accion = $_GET['accion'] ?? '';

switch ($accion) {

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
