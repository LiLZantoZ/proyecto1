<?php
// modules/trazabilidad/model_trazabilidad.php
//
// PRIMER MÓDULO MIGRADO A ELOQUENT. Sirve de plantilla para los otros 44 archivos que todavía
// tienen SQL crudo, así que vale la pena leer cómo está hecho antes de migrar el siguiente.
//
// LAS FIRMAS DE LAS FUNCIONES NO CAMBIARON, y eso es deliberado. Siguen recibiendo $pdo como
// primer parámetro aunque ya no lo usen, y siguen devolviendo arrays con las mismas claves.
// Así los 6 archivos que llaman a este modelo (el controlador, la vista, el archivador mensual,
// el script de purga, las herramientas del chatbot y las pruebas) no se tocan, las URLs no
// cambian, y las 94 pruebas siguen pasando durante toda la migración. Cuando ya no quede
// ningún llamador con $pdo en la mano, el parámetro se saca de un tirón.
//
// SE USA EL CONSTRUCTOR DE CONSULTAS, NO LOS MODELOS, para los informes. Eloquent son dos
// cosas: los modelos (Actividad::find(3)) y el constructor de consultas (Capsule::table(...)).
// Estas funciones devuelven filas planas con columnas de tres tablas unidas y campos
// calculados; forzarlas a ser modelos no aportaría nada. Los modelos de app/Modelos/ están
// para cuando se guarda o se recorre una entidad de verdad.
//
// LO QUE SE GANÓ CONCRETAMENTE ACÁ:
//   · Desapareció el bug de los parámetros repetidos. La versión anterior tenía que declarar
//     :busqueda1 ... :busqueda5 con el MISMO valor cinco veces, porque con
//     ATTR_EMULATE_PREPARES=false MySQL rechaza reutilizar un parámetro con nombre
//     (SQLSTATE[HY093]). El constructor usa parámetros posicionales y el problema no existe.
//   · El LIMIT/OFFSET ya no se interpola a mano en la cadena SQL.
//   · Las condiciones se agregan con if, sin armar trozos de WHERE con implode.

require_once __DIR__ . '/../../config/config.php';

use App\Modelos\Actividad;
use Illuminate\Database\Capsule\Manager as Capsule;

// Consulta base de los informes: las acciones con el nombre de la persona y su rol.
//
// Los LEFT JOIN son a propósito: una acción de una cuenta que después se borró tiene que
// seguir apareciendo (con "Usuario eliminado"), porque de eso se trata una trazabilidad. Con
// INNER JOIN esas filas desaparecerían justo cuando más importan.
function consultaBaseTrazabilidad() {
    return Capsule::table('historial_actividades as ha')
        ->leftJoin('usuarios as u', 'u.id_usuario', '=', 'ha.id_usuario')
        ->leftJoin('roles as r', 'r.id_rol', '=', 'u.id_rol')
        ->selectRaw("ha.id,
                     ha.fecha_hora,
                     DATE_FORMAT(ha.fecha_hora, '%d/%m/%Y %H:%i') AS fecha_formateada,
                     ha.modulo,
                     ha.accion,
                     ha.detalle,
                     COALESCE(u.nombreCompleto, u.nombre_usuario, 'Usuario eliminado') AS nombre_usuario,
                     COALESCE(r.nombre_rol, 'Sin rol') AS nombre_rol");
}

// Aplica el filtro de mes a una consulta, si el mes es válido. Por RANGO de fechas y no con
// DATE_FORMAT(fecha_hora, '%Y-%m') = '2026-08', que sería lo obvio de escribir: envolver la
// columna en una función obliga a MySQL a calcularla fila por fila, descarta idx_fecha_hora y
// recorre la tabla entera. Con 175.000 acciones por mes eso se nota en cada carga.
function aplicarMesTrazabilidad($consulta, $mes, $columna = 'ha.fecha_hora') {
    $rango = rangoDelMesTrazabilidad($mes);
    if ($rango) {
        $consulta->where($columna, '>=', $rango[':desde'])
                 ->where($columna, '<', $rango[':hasta']);
    }
    return $consulta;
}

// Obtiene el historial COMPLETO de acciones (con usuario y rol), sin límite — usado por
// exportar_excel, que necesita el reporte entero, no solo lo que se ve en pantalla.
// El "detalle" viene ya armado como frase humana desde cada controlador (productos, posiciones, usuarios).
function obtenerTrazabilidad($pdo, $mes = '') {
    try {
        $consulta = consultaBaseTrazabilidad();
        aplicarMesTrazabilidad($consulta, $mes);

        return $consulta->orderByDesc('ha.fecha_hora')
                        ->get()
                        ->map(fn($fila) => (array) $fila)
                        ->all();
    } catch (Exception $e) {
        error_log("Error en obtenerTrazabilidad: " . $e->getMessage());
        return [];
    }
}

// Página de la tabla en pantalla: antes se cargaban solo las 500 filas más recientes de
// golpe (con 4347+ filas reales, el resto era invisible e imposible de buscar). Ahora la
// búsqueda también corre en el servidor, no solo sobre lo ya cargado en el HTML.
function obtenerTrazabilidadPaginada($pdo, $busqueda, $pagina, $porPagina = 50, $mes = '') {
    $pagina = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);

    try {
        $consulta = consultaBaseTrazabilidad();
        aplicarMesTrazabilidad($consulta, $mes);

        if (!empty($busqueda)) {
            $comodin = '%' . $busqueda . '%';
            // El where() con clausura agrupa los OR entre paréntesis. Sin eso, un OR suelto se
            // mezclaría con el AND del filtro de mes y la búsqueda traería filas de otros meses.
            $consulta->where(function ($q) use ($comodin) {
                $q->whereRaw("COALESCE(u.nombreCompleto, u.nombre_usuario, '') LIKE ?", [$comodin])
                  ->orWhereRaw("COALESCE(r.nombre_rol, '') LIKE ?", [$comodin])
                  ->orWhere('ha.modulo', 'like', $comodin)
                  ->orWhere('ha.accion', 'like', $comodin)
                  ->orWhere('ha.detalle', 'like', $comodin);
            });
        }

        // El total se cuenta sobre la MISMA consulta, clonada antes de paginar. Antes eran dos
        // sentencias SQL escritas aparte, y cualquier condición que se agregara a una y no a la
        // otra hacía que el contador de páginas dejara de coincidir con lo que se ve.
        $total = (clone $consulta)->getCountForPagination();

        $filas = $consulta->orderByDesc('ha.fecha_hora')
                          ->forPage($pagina, $porPagina)
                          ->get()
                          ->map(fn($fila) => (array) $fila)
                          ->all();

        return [
            'filas' => $filas,
            'total' => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (Exception $e) {
        error_log("Error en obtenerTrazabilidadPaginada: " . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
    }
}

// Un mes de trazabilidad se identifica SIEMPRE con la cadena 'YYYY-MM'. Se valida en un solo
// lugar porque ese mismo texto viaja en la URL, entra a una consulta y termina siendo parte
// del nombre de un archivo en disco: si alguien manda "../../config", tiene que rebotar acá.
function esMesTrazabilidadValido($mes) {
    return is_string($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) === 1;
}

// Traduce '2026-08' al rango [primer instante del mes, primer instante del siguiente), que es
// como se filtra por mes en las consultas. Devuelve null si el mes no es válido.
function rangoDelMesTrazabilidad($mes) {
    if (!esMesTrazabilidadValido($mes)) {
        return null;
    }
    $primerDia = $mes . '-01';
    return [
        ':desde' => $primerDia . ' 00:00:00',
        // El límite superior es EXCLUSIVO (<, no <=): así entra todo el último día del mes,
        // incluidos los segundos después de las 23:59:59, sin tener que calcular cuántos días
        // tiene el mes ni acordarse de los años bisiestos.
        ':hasta' => date('Y-m-01 00:00:00', strtotime($primerDia . ' +1 month')),
    ];
}

// Meses que tienen actividad registrada, del más reciente al más viejo, con cuántas acciones
// tiene cada uno. Es lo que llena el desplegable de la pantalla y lo que recorre el archivador
// para saber qué meses hay que guardar.
//
// Este DATE_FORMAT sí es inevitable: la pregunta es "qué meses existen", así que hay que
// agrupar por mes. MySQL lo resuelve recorriendo idx_fecha_hora, que es un índice cubriente
// para esta consulta, no la tabla entera.
function obtenerMesesConActividad($pdo) {
    try {
        $meses = Actividad::selectRaw("DATE_FORMAT(fecha_hora, '%Y-%m') AS mes,
                                       COUNT(*) AS total,
                                       MIN(fecha_hora) AS desde,
                                       MAX(fecha_hora) AS hasta")
            ->groupBy('mes')
            ->orderByDesc('mes')
            ->get();

        return $meses->map(fn($m) => [
            'mes'      => $m->mes,
            'total'    => (int) $m->total,
            'desde'    => $m->desde,
            'hasta'    => $m->hasta,
            'etiqueta' => etiquetaMesTrazabilidad($m->mes),
        ])->all();
    } catch (Exception $e) {
        error_log("Error en obtenerMesesConActividad: " . $e->getMessage());
        return [];
    }
}

// '2026-08' => 'Agosto 2026'. En español y sin depender de la configuración regional del
// servidor (strftime está obsoleto y IntlDateFormatter necesita la extensión intl, que no
// siempre viene habilitada en un hosting compartido).
function etiquetaMesTrazabilidad($mes) {
    static $nombres = [
        '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo',      '04' => 'Abril',
        '05' => 'Mayo',  '06' => 'Junio',   '07' => 'Julio',      '08' => 'Agosto',
        '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
    ];
    if (!esMesTrazabilidadValido($mes)) {
        return (string) $mes;
    }
    [$anio, $numeroMes] = explode('-', $mes);
    return $nombres[$numeroMes] . ' ' . $anio;
}

// Cuántas acciones tiene un mes, sin traérselas. Sirve para decidir si hay algo que archivar
// antes de abrir el cursor de lectura.
function contarTrazabilidadDelMes($pdo, $mes) {
    if (!esMesTrazabilidadValido($mes)) {
        return 0;
    }
    return Actividad::delMes($mes)->count();
}

// Recorre las acciones de un mes DE A UNA, sin cargarlas todas.
//
// ESTA FUNCIÓN SE QUEDA EN PDO CRUDO A PROPÓSITO, y es la excepción que conviene entender
// antes de migrar los otros archivos.
//
// El archivo mensual son 175.000 filas cuando el sistema tenga sus 100 usuarios. Para que la
// memoria quede plana hay que apagar el BÚFER DEL DRIVER de MySQL
// (MYSQL_ATTR_USE_BUFFERED_QUERY = false): sin eso, el driver se trae el resultado entero a
// memoria antes de devolver la primera fila, y leer de a una no sirve de nada.
//
// El cursor() de Eloquent resuelve la mitad del problema —no arma una colección con todo—
// pero no toca el búfer del driver, así que el consumo seguiría creciendo con el tamaño del
// mes. Y apagar el búfer sobre la conexión compartida es peligroso: mientras una consulta sin
// búfer está abierta, NINGUNA otra puede correr por esa misma conexión, y Eloquent lanza
// consultas propias sin avisar.
//
// Así que acá se baja al nivel del driver, que es justo lo que Eloquent abstrae. Está bien:
// migrar no es pasar todo a Eloquent por decreto, es usarlo donde suma. La prueba
// test_archivar_no_carga_el_mes_entero_en_memoria vigila que esto no se rompa.
//
// OJO: mientras se está recorriendo NO se puede lanzar otra consulta por la misma conexión.
// Quien lo consuma que solo escriba.
function recorrerTrazabilidadDelMes($pdo, $mes) {
    $rango = rangoDelMesTrazabilidad($mes);
    if (!$rango) {
        return;
    }

    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    try {
        $stmt = $pdo->prepare(
            "SELECT
                DATE_FORMAT(ha.fecha_hora, '%d/%m/%Y %H:%i') AS fecha_formateada,
                ha.modulo, ha.accion, ha.detalle,
                COALESCE(u.nombreCompleto, u.nombre_usuario, 'Usuario eliminado') AS nombre_usuario,
                COALESCE(r.nombre_rol, 'Sin rol') AS nombre_rol
             FROM historial_actividades ha
             LEFT JOIN usuarios u ON ha.id_usuario = u.id_usuario
             LEFT JOIN roles r ON u.id_rol = r.id_rol
             WHERE ha.fecha_hora >= :desde AND ha.fecha_hora < :hasta
             ORDER BY ha.fecha_hora ASC"
        );
        $stmt->execute($rango);

        while ($fila = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $fila;
        }
        $stmt->closeCursor();
    } finally {
        // Se restaura siempre —incluso si quien consume el generador corta a mitad—: dejar
        // la conexión sin búfer rompería cualquier consulta posterior de la misma petición.
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    }
}
