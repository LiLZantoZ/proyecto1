<?php
// modules/trazabilidad/controller_trazabilidad.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/helper_actividades.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';
require_once __DIR__ . '/../../config/archivo_trazabilidad.php';
require_once __DIR__ . '/model_trazabilidad.php';

requierePermiso('modulo_trazabilidad', BASE_URL . '/public/login.php');

$accion = $_GET['accion'] ?? '';
$vista  = BASE_URL . '/modules/trazabilidad/views/trazabilidad.php';

switch ($accion) {

    // -------------------------------------------------------------
    // AJAX: PÁGINA DE LA TABLA (con búsqueda y mes, server-side)
    // -------------------------------------------------------------
    case 'obtener_pagina':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        $pagina = (int) ($_GET['pagina'] ?? 1);
        $mes = trim($_GET['mes'] ?? '');
        echo json_encode(obtenerTrazabilidadPaginada($pdo, $busqueda, $pagina, 50, $mes));
        exit();

    // -------------------------------------------------------------
    // EXPORTAR A EXCEL (.xlsx real: título, logo y bordes)
    // Con ?mes=AAAA-MM sale solo ese mes; sin él, el historial completo.
    // -------------------------------------------------------------
    case 'exportar_excel':
        $mes = trim($_GET['mes'] ?? '');
        $registros = obtenerTrazabilidad($pdo, $mes);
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

        $esDeUnMes = esMesTrazabilidadValido($mes);

        generarXlsxDescargable(
            $esDeUnMes ? nombreArchivoMesTrazabilidad($mes)
                       : 'trazabilidad_' . date('Y-m-d_His') . '.xlsx',
            'Trazabilidad',
            $esDeUnMes ? 'Trazabilidad Del Sistema — ' . etiquetaMesTrazabilidad($mes)
                       : 'Trazabilidad Del Sistema',
            $encabezados,
            $filas,
            $logoPath,
            [0 => 18, 1 => 24, 2 => 20, 3 => 14, 4 => 28, 5 => 60]
        );
        break;

    // -------------------------------------------------------------
    // DESCARGAR EL ARCHIVO YA GENERADO DE UN MES
    //
    // Los archivos viven en backups/trazabilidad/, que está bloqueada por el .htaccess de
    // backups/ — a propósito. Se bajan solo por acá, después de que requierePermiso() haya
    // comprobado que quien pide tiene acceso a Trazabilidad.
    // -------------------------------------------------------------
    case 'descargar_archivo_mes':
        $mes = trim($_GET['mes'] ?? '');
        $ruta = rutaArchivoMesTrazabilidad($mes);

        // rutaArchivoMesTrazabilidad() devuelve null si el mes no es AAAA-MM: sin eso, el
        // texto de la URL entraría directo en una ruta de archivo.
        if ($ruta === null || !is_file($ruta)) {
            header('Location: ' . $vista . '?error=archivo_mes_no_existe');
            exit();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . nombreArchivoMesTrazabilidad($mes) . '"');
        header('Content-Length: ' . filesize($ruta));
        header('Pragma: no-cache');
        header('Expires: 0');
        readfile($ruta);
        exit();

    // -------------------------------------------------------------
    // ARCHIVAR UN MES A MANO
    //
    // Lo normal es que esto lo haga solo la tarea programada (scripts/archivar_trazabilidad.php).
    // El botón existe para el caso en que la tarea todavía no esté configurada —una instalación
    // nueva, o XAMPP local— para que el mes cerrado no se quede sin archivo esperando a nadie.
    // -------------------------------------------------------------
    case 'archivar_mes':
        validarCSRF();
        $mes = trim($_POST['mes'] ?? '');

        if (!mesTrazabilidadEstaCerrado($mes)) {
            header('Location: ' . $vista . '?error=mes_en_curso');
            exit();
        }

        try {
            archivarMesTrazabilidad($pdo, $mes);
            registrarActividad($pdo, $_SESSION['usuario_id'], 'Trazabilidad', 'Archivar mes',
                'Generó el archivo mensual de ' . etiquetaMesTrazabilidad($mes));
            header('Location: ' . $vista . '?exito=mes_archivado');
        } catch (Exception $e) {
            error_log('Error al archivar la trazabilidad de ' . $mes . ': ' . $e->getMessage());
            header('Location: ' . $vista . '?error=archivo_mes_fallo');
        }
        exit();

    default:
        header("Location: " . $vista);
        exit();
}
?>
