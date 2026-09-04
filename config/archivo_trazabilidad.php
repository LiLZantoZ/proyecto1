<?php
// config/archivo_trazabilidad.php
// Archivo mensual de la trazabilidad: cada mes CERRADO se guarda como un .xlsx propio en
// backups/trazabilidad/, y desde ahí se descarga cuando alguien lo necesite.
//
// POR QUÉ ESTÁ SEPARADO POR MES
// historial_actividades guarda una fila por cada acción de cada usuario. Con 6 personas
// dieron 10.470 acciones en un mes; con los 100 usuarios que va a tener el sistema son del
// orden de 175.000 al mes. Un único "Exportar Excel" de toda la tabla deja de ser algo que
// se pueda abrir, y peor: deja de ser algo que se pueda leer. Un mes es la unidad con la
// que se trabaja de verdad ("qué pasó en agosto"), así que esa es la unidad del archivo.
//
// POR QUÉ LO GENERA EL SERVIDOR Y NO EL NAVEGADOR
// Un proceso del servidor no puede "descargarle" un archivo a nadie: una descarga la dispara
// un navegador, con una persona del otro lado. Lo que sí puede hacer solo —y es lo que hace—
// es DEJAR EL ARCHIVO HECHO en una carpeta apenas el mes cierra, sin que nadie se acuerde de
// entrar. La pantalla de Trazabilidad lista lo archivado y cada archivo se baja de un clic.
//
// LOS DATOS NO SE BORRAN ACÁ
// Archivar y purgar son dos cosas distintas y a propósito. Este archivo solo COPIA el mes a
// un Excel; las filas siguen en la tabla y se borran recién al año, en purgar_historial.php.
// Así la búsqueda de la pantalla sigue alcanzando hacia atrás, que es de lo que sirve una
// trazabilidad. Lo único que este módulo le garantiza a la purga es que nada se borre sin
// haber quedado archivado antes (ver mesEstaArchivadoTrazabilidad()).

require_once __DIR__ . '/helper_xlsx.php';
require_once __DIR__ . '/../modules/trazabilidad/model_trazabilidad.php';

// Carpeta donde viven los archivos mensuales. Cuelga de backups/ para heredar su .htaccess:
// nadie puede pedirlos por URL directa. La única puerta es el controlador, que antes exige
// el permiso de Trazabilidad.
function dirArchivosTrazabilidad() {
    $dir = __DIR__ . '/../backups/trazabilidad/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

function nombreArchivoMesTrazabilidad($mes) {
    return "trazabilidad_{$mes}.xlsx";
}

// Devuelve la ruta del archivo de un mes, o null si el mes no tiene el formato esperado.
// El null NO es un detalle: el mes viene de la URL y termina en un nombre de archivo, así
// que sin esta validación un "../../config/chatbot_config" sería una ruta válida.
function rutaArchivoMesTrazabilidad($mes) {
    if (!esMesTrazabilidadValido($mes)) {
        return null;
    }
    return dirArchivosTrazabilidad() . nombreArchivoMesTrazabilidad($mes);
}

function mesEstaArchivadoTrazabilidad($mes) {
    $ruta = rutaArchivoMesTrazabilidad($mes);
    return $ruta !== null && is_file($ruta) && filesize($ruta) > 0;
}

// El mes en curso NO se archiva: todavía le entran acciones, y un archivo a medio llenar
// que nadie vuelve a tocar es peor que no tenerlo.
function mesTrazabilidadEstaCerrado($mes) {
    return esMesTrazabilidadValido($mes) && $mes < date('Y-m');
}

// Genera (o regenera con $forzar) el .xlsx de UN mes.
// Devuelve ['mes', 'ruta', 'filas', 'ya_estaba'].
function archivarMesTrazabilidad($pdo, $mes, $forzar = false) {
    if (!esMesTrazabilidadValido($mes)) {
        throw new InvalidArgumentException("«{$mes}» no es un mes válido (se espera AAAA-MM).");
    }

    $ruta = rutaArchivoMesTrazabilidad($mes);

    if (!$forzar && mesEstaArchivadoTrazabilidad($mes)) {
        return ['mes' => $mes, 'ruta' => $ruta, 'filas' => null, 'ya_estaba' => true];
    }

    $totalFilas = contarTrazabilidadDelMes($pdo, $mes);
    if ($totalFilas === 0) {
        throw new RuntimeException("El mes {$mes} no tiene actividad registrada: no hay nada que archivar.");
    }

    // Las filas llegan de a una desde la base y se van escribiendo al XML: en ningún momento
    // está el mes entero en memoria. Van en orden cronológico (la pantalla las muestra al
    // revés, de lo más nuevo a lo más viejo) porque un archivo de un mes se lee como un
    // diario: del día 1 al 31.
    $filas = (function () use ($pdo, $mes) {
        foreach (recorrerTrazabilidadDelMes($pdo, $mes) as $reg) {
            yield [
                $reg['fecha_formateada'],
                $reg['nombre_usuario'],
                $reg['nombre_rol'],
                $reg['modulo'],
                $reg['accion'],
                $reg['detalle'] ?? '',
            ];
        }
    })();

    $logo = __DIR__ . '/../assets/img/logonutrium.png';

    // Se escribe primero a un temporal y recién al final se mueve al nombre definitivo.
    // Si el cron se corta a mitad (o al servidor se le acaba el disco), lo que queda es un
    // temporal roto y no un "trazabilidad_2026-08.xlsx" incompleto que parezca terminado —
    // que además haría que la purga se creyera con permiso para borrar el mes.
    $temporal = $ruta . '.parcial';

    escribirXlsxEnArchivo(
        $temporal,
        [[
            'nombreHoja'     => 'Trazabilidad',
            'titulo'         => 'Trazabilidad Del Sistema — ' . etiquetaMesTrazabilidad($mes),
            'encabezados'    => ['Fecha Y Hora', 'Usuario', 'Rol', 'Módulo', 'Acción', 'Detalle'],
            'filas'          => $filas,
            'anchosColumnas' => [0 => 18, 1 => 24, 2 => 20, 3 => 14, 4 => 28, 5 => 60],
        ]],
        file_exists($logo) ? $logo : null
    );

    if (!rename($temporal, $ruta)) {
        @unlink($temporal);
        throw new RuntimeException("No se pudo dejar el archivo del mes {$mes} en {$ruta}");
    }

    return ['mes' => $mes, 'ruta' => $ruta, 'filas' => $totalFilas, 'ya_estaba' => false];
}

// Meses ya cerrados que tienen actividad y todavía no tienen archivo.
//
// $mesesConActividad se puede pasar ya calculado. La pantalla de Trazabilidad lo necesita de
// todas formas para llenar el desplegable, y ese GROUP BY recorre el índice entero de fechas:
// 9 ms con 10.000 filas, pero cerca de dos segundos con el par de millones que va a haber al
// año. Hacerlo dos veces en la misma carga era regalar la mitad de eso.
function mesesPendientesDeArchivarTrazabilidad($pdo, $mesesConActividad = null) {
    $pendientes = [];
    foreach ($mesesConActividad ?? obtenerMesesConActividad($pdo) as $m) {
        if (mesTrazabilidadEstaCerrado($m['mes']) && !mesEstaArchivadoTrazabilidad($m['mes'])) {
            $pendientes[] = $m;
        }
    }
    return $pendientes;
}

// Archiva de una pasada todos los meses cerrados que falten. Es lo que corre el cron, y por
// eso recorre TODOS los pendientes y no solo el mes anterior: si el servidor estuvo apagado
// —o si la tarea se programa recién a los tres meses de uso— igual se pone al día sola.
function archivarMesesPendientesTrazabilidad($pdo) {
    $resultados = [];
    foreach (mesesPendientesDeArchivarTrazabilidad($pdo) as $m) {
        try {
            $resultados[] = archivarMesTrazabilidad($pdo, $m['mes']);
        } catch (Exception $e) {
            error_log("No se pudo archivar la trazabilidad de {$m['mes']}: " . $e->getMessage());
            $resultados[] = ['mes' => $m['mes'], 'ruta' => null, 'filas' => null,
                             'ya_estaba' => false, 'error' => $e->getMessage()];
        }
    }
    return $resultados;
}

// Lo que se muestra en la pantalla: qué meses hay guardados, cuánto pesan y de cuándo son.
function listarArchivosTrazabilidad() {
    $archivos = [];
    foreach (glob(dirArchivosTrazabilidad() . 'trazabilidad_*.xlsx') as $ruta) {
        $mes = substr(basename($ruta), strlen('trazabilidad_'), 7);
        if (!esMesTrazabilidadValido($mes)) {
            continue;
        }
        $archivos[] = [
            'mes'      => $mes,
            'etiqueta' => etiquetaMesTrazabilidad($mes),
            'bytes'    => filesize($ruta),
            'peso'     => pesoLegibleTrazabilidad(filesize($ruta)),
            'generado' => date('d/m/Y H:i', filemtime($ruta)),
        ];
    }

    // Del mes más reciente al más viejo, igual que la tabla de la pantalla
    usort($archivos, fn($a, $b) => strcmp($b['mes'], $a['mes']));
    return $archivos;
}

function pesoLegibleTrazabilidad($bytes) {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    return max(1, (int) round($bytes / 1024)) . ' KB';
}

// Comprueba que todos los meses que están por perder filas tengan su archivo mensual, y
// genera el que falte. Devuelve false si alguno quedó sin archivar.
//
// Esta es la única atadura entre archivar y purgar, y va en este sentido a propósito: la
// purga PREGUNTA antes de borrar. Si un mes no se pudo archivar, purgar_historial.php se
// abstiene de tocar esa tabla — es preferible una tabla que crece de más a un mes de
// auditoría que desaparece sin haber quedado en ningún lado.
function aseguraMesesArchivadosTrazabilidad($pdo, $diasConservados) {
    $stmt = $pdo->prepare(
        "SELECT DISTINCT DATE_FORMAT(fecha_hora, '%Y-%m') AS mes
         FROM historial_actividades
         WHERE fecha_hora < DATE_SUB(NOW(), INTERVAL :dias DAY)
         ORDER BY mes"
    );
    $stmt->bindValue(':dias', (int) $diasConservados, PDO::PARAM_INT);
    $stmt->execute();
    $meses = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $todoBien = true;
    foreach ($meses as $mes) {
        if (mesEstaArchivadoTrazabilidad($mes)) {
            continue;
        }
        try {
            $r = archivarMesTrazabilidad($pdo, $mes);
            echo "  -> {$mes} no estaba archivado: se archivó ahora ({$r['filas']} acciones)\n";
        } catch (Exception $e) {
            error_log("La purga no puede borrar {$mes}: no se pudo archivar — " . $e->getMessage());
            $todoBien = false;
        }
    }
    return $todoBien;
}