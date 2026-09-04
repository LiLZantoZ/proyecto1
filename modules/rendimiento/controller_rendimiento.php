<?php
// modules/rendimiento/controller_rendimiento.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_rendimiento.php';

$idActividad = registrarRendimientoAutomatico($conexion);

requierePermiso('modulo_rendimiento', BASE_URL . '/public/login.php');

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

// Traduce el selector de rango (Día/Semana/Mes) a cantidad de días hacia atrás,
// contando hoy. Usado tanto por la consulta AJAX como por la exportación a Excel,
// para que ambas muestren siempre el mismo periodo.
function diasPorRangoRendimiento($rango) {
    if ($rango === 'semana') return 7;
    if ($rango === 'mes') return 30;
    return 1; // 'dia' (o cualquier valor no reconocido)
}

switch ($accion) {

    // -------------------------------------------------------------
    // AJAX: panel de análisis detallado de la vista general
    //
    // Va por AJAX y no embebido en la página como los otros dos gráficos porque son seis
    // agrupaciones más: así la pantalla aparece igual de rápido que antes y el panel se
    // completa un instante después, además de poder cambiarle la ventana sin recargar.
    // -------------------------------------------------------------
    case 'analisis_detallado':
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            obtenerAnalisisDetallado($pdo, $_GET['dias'] ?? RENDIMIENTO_VENTANA_POR_DEFECTO),
            JSON_UNESCAPED_UNICODE
        );
        exit;

    // -------------------------------------------------------------
    // AJAX: panel de detalle de un usuario (hora, día de la semana, qué hace,
    // jornada y comparación con su propio rol)
    //
    // Endpoint aparte del de arriba y con su propia ventana de días: así el selector del
    // panel vuelve a pedir solo esto, sin rearmar la tabla de jornada ni los gráficos que
    // dependen del rango Día/Semana/Mes, que es otra pregunta.
    // -------------------------------------------------------------
    case 'analisis_usuario':
        header('Content-Type: application/json; charset=utf-8');
        $idUsuario = $_GET['id_usuario'] ?? '';

        if (empty($idUsuario)) {
            echo json_encode(['error' => 'ID de usuario no especificado']);
            exit;
        }

        echo json_encode(
            obtenerAnalisisUsuario($pdo, $idUsuario, $_GET['dias'] ?? RENDIMIENTO_VENTANA_POR_DEFECTO),
            JSON_UNESCAPED_UNICODE
        );
        exit;

    // -------------------------------------------------------------
    // AJAX: estadísticas de un usuario puntual (buscador)
    // -------------------------------------------------------------
    case 'estadisticas_usuario':
        header('Content-Type: application/json; charset=utf-8');
        $idUsuario = $_GET['id_usuario'] ?? '';
        $rango = $_GET['rango'] ?? 'dia';

        if (empty($idUsuario)) {
            echo json_encode(['error' => 'ID de usuario no especificado']);
            exit;
        }

        $resumen = obtenerResumenUsuario($pdo, $idUsuario);
        if (!$resumen) {
            echo json_encode(['error' => 'Usuario no encontrado']);
            exit;
        }

        // Elevador y Notificador tienen reporte por día (jornada + su métrica propia) en vez del
        // resumen genérico de módulos/actividad. Ver tipoReporteDiarioPorRol() en el modelo.
        $tipoReporte = tipoReporteDiarioPorRol($resumen['id_rol']);

        $respuesta = [
            'resumen'      => $resumen,
            'tipo_reporte' => $tipoReporte,
            'rango'        => $rango,
        ];

        if ($tipoReporte === 'elevador') {
            $respuesta['reporte_diario'] = obtenerReporteElevador($pdo, $idUsuario, diasPorRangoRendimiento($rango));
        } elseif ($tipoReporte === 'notificador') {
            $respuesta['reporte_diario'] = obtenerReporteNotificador($pdo, $idUsuario, diasPorRangoRendimiento($rango));
        } else {
            $respuesta['por_modulo'] = obtenerAccionesPorModulo($pdo, $idUsuario);
            $respuesta['por_dia']    = obtenerActividadPorDia($pdo, $idUsuario);
        }

        echo json_encode($respuesta);
        exit;

    // -------------------------------------------------------------
    // EXPORTAR A EXCEL el rendimiento de un usuario puntual
    // -------------------------------------------------------------
    case 'exportar_excel':
        $idUsuario = $_GET['id_usuario'] ?? '';
        $rango = $_GET['rango'] ?? 'dia';
        $resumen = !empty($idUsuario) ? obtenerResumenUsuario($pdo, $idUsuario) : null;

        if (!$resumen) {
            header("Location: " . BASE_URL . "/modules/rendimiento/views/rendimiento.php?error=usuario_no_encontrado");
            exit();
        }

        $tipoReporte = tipoReporteDiarioPorRol($resumen['id_rol']);

        require_once __DIR__ . '/../../vendor/autoload.php';
        actualizarDetalleActividad($pdo, $idActividad, "Exportó el rendimiento de \"{$resumen['nombre']}\" a Excel");
        require __DIR__ . '/exportar_excel.php';
        exit();

    default:
        header("Location: " . BASE_URL . "/modules/rendimiento/views/rendimiento.php");
        exit;
}
