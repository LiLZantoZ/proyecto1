<?php
// modules/trazabilidad/model_trazabilidad.php

// Obtiene el historial COMPLETO de acciones (con usuario y rol), sin límite — usado por
// exportar_excel, que necesita el reporte entero, no solo lo que se ve en pantalla.
// El "detalle" viene ya armado como frase humana desde cada controlador (productos, posiciones, usuarios).
function obtenerTrazabilidad($pdo, $mes = '') {
    $rango = rangoDelMesTrazabilidad($mes);
    $condicionMes = $rango ? 'WHERE ha.fecha_hora >= :desde AND ha.fecha_hora < :hasta' : '';

    try {
        $sql = "SELECT
                    ha.id,
                    ha.fecha_hora,
                    DATE_FORMAT(ha.fecha_hora, '%d/%m/%Y %H:%i') AS fecha_formateada,
                    ha.modulo,
                    ha.accion,
                    ha.detalle,
                    COALESCE(u.nombreCompleto, u.nombre_usuario, 'Usuario eliminado') AS nombre_usuario,
                    COALESCE(r.nombre_rol, 'Sin rol') AS nombre_rol
                FROM historial_actividades ha
                LEFT JOIN usuarios u ON ha.id_usuario = u.id_usuario
                LEFT JOIN roles r ON u.id_rol = r.id_rol
                {$condicionMes}
                ORDER BY ha.fecha_hora DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($rango ?: []);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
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
    $offset = ($pagina - 1) * $porPagina;

    // OJO: con PDO::ATTR_EMULATE_PREPARES=false (config/config.php), MySQL no permite
    // reutilizar el mismo parámetro con nombre varias veces en una consulta preparada
    // real (SQLSTATE[HY093]) — por eso va un placeholder distinto por cada columna, no
    // uno solo repetido 5 veces.
    $condiciones = [];
    $params = [];
    if (!empty($busqueda)) {
        $condiciones[] = "(COALESCE(u.nombreCompleto, u.nombre_usuario, '') LIKE :busqueda1
            OR COALESCE(r.nombre_rol, '') LIKE :busqueda2
            OR ha.modulo LIKE :busqueda3
            OR ha.accion LIKE :busqueda4
            OR ha.detalle LIKE :busqueda5)";
        $comodin = '%' . $busqueda . '%';
        $params = [':busqueda1' => $comodin, ':busqueda2' => $comodin, ':busqueda3' => $comodin, ':busqueda4' => $comodin, ':busqueda5' => $comodin];
    }

    // El mes se filtra por RANGO de fechas y no con DATE_FORMAT(fecha_hora, '%Y-%m') = '2026-08',
    // que sería lo obvio de escribir. La diferencia: envolver la columna en una función obliga a
    // MySQL a calcularla fila por fila, así que descarta idx_fecha_hora y recorre la tabla entera.
    // Con 175.000 acciones por mes eso se nota en cada carga de la pantalla; con el rango, el
    // índice se usa y solo se leen las filas del mes.
    $rango = rangoDelMesTrazabilidad($mes);
    if ($rango) {
        $condiciones[] = 'ha.fecha_hora >= :desde AND ha.fecha_hora < :hasta';
        $params += $rango;
    }

    $condicionBusqueda = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

    try {
        $stmtTotal = $pdo->prepare(
            "SELECT COUNT(*) FROM historial_actividades ha
             LEFT JOIN usuarios u ON ha.id_usuario = u.id_usuario
             LEFT JOIN roles r ON u.id_rol = r.id_rol
             {$condicionBusqueda}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        // LIMIT/OFFSET se interpolan directo (no como parámetro): ya están castados a (int)
        // arriba, así que no hay riesgo de inyección.
        $stmt = $pdo->prepare(
            "SELECT
                ha.id,
                DATE_FORMAT(ha.fecha_hora, '%d/%m/%Y %H:%i') AS fecha_formateada,
                ha.modulo, ha.accion, ha.detalle,
                COALESCE(u.nombreCompleto, u.nombre_usuario, 'Usuario eliminado') AS nombre_usuario,
                COALESCE(r.nombre_rol, 'Sin rol') AS nombre_rol
             FROM historial_actividades ha
             LEFT JOIN usuarios u ON ha.id_usuario = u.id_usuario
             LEFT JOIN roles r ON u.id_rol = r.id_rol
             {$condicionBusqueda}
             ORDER BY ha.fecha_hora DESC
             LIMIT {$porPagina} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'filas' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (PDOException $e) {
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
function obtenerMesesConActividad($pdo) {
    try {
        $sql = "SELECT DATE_FORMAT(fecha_hora, '%Y-%m') AS mes,
                       COUNT(*) AS total,
                       MIN(fecha_hora) AS desde,
                       MAX(fecha_hora) AS hasta
                FROM historial_actividades
                GROUP BY mes
                ORDER BY mes DESC";
        $meses = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($meses as &$m) {
            $m['etiqueta'] = etiquetaMesTrazabilidad($m['mes']);
            $m['total'] = (int) $m['total'];
        }
        return $meses;
    } catch (PDOException $e) {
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
    $rango = rangoDelMesTrazabilidad($mes);
    if (!$rango) {
        return 0;
    }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM historial_actividades
         WHERE fecha_hora >= :desde AND fecha_hora < :hasta"
    );
    $stmt->execute($rango);
    return (int) $stmt->fetchColumn();
}

// Recorre las acciones de un mes DE A UNA, sin cargarlas todas.
//
// obtenerTrazabilidad() hace fetchAll() y está bien para lo que se ve en pantalla, pero el
// archivo mensual son 175.000 filas cuando el sistema tenga sus 100 usuarios: ese arreglo,
// más el XML que se arma con él, se lleva cientos de megas. Con este generador la memoria
// queda plana sin importar el tamaño del mes.
//
// OJO: mientras se está recorriendo NO se puede lanzar otra consulta por la misma conexión
// (es una consulta sin búfer). Quien lo consuma que solo escriba.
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
