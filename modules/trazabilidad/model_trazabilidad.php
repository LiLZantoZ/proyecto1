<?php
// modules/trazabilidad/model_trazabilidad.php

// Obtiene el historial COMPLETO de acciones (con usuario y rol), sin límite — usado por
// exportar_excel, que necesita el reporte entero, no solo lo que se ve en pantalla.
// El "detalle" viene ya armado como frase humana desde cada controlador (productos, posiciones, usuarios).
function obtenerTrazabilidad($pdo) {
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
                ORDER BY ha.fecha_hora DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerTrazabilidad: " . $e->getMessage());
        return [];
    }
}

// Página de la tabla en pantalla: antes se cargaban solo las 500 filas más recientes de
// golpe (con 4347+ filas reales, el resto era invisible e imposible de buscar). Ahora la
// búsqueda también corre en el servidor, no solo sobre lo ya cargado en el HTML.
function obtenerTrazabilidadPaginada($pdo, $busqueda, $pagina, $porPagina = 50) {
    $pagina = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset = ($pagina - 1) * $porPagina;

    // OJO: con PDO::ATTR_EMULATE_PREPARES=false (config/config.php), MySQL no permite
    // reutilizar el mismo parámetro con nombre varias veces en una consulta preparada
    // real (SQLSTATE[HY093]) — por eso va un placeholder distinto por cada columna, no
    // uno solo repetido 5 veces.
    $condicionBusqueda = '';
    $params = [];
    if (!empty($busqueda)) {
        $condicionBusqueda = "WHERE (COALESCE(u.nombreCompleto, u.nombre_usuario, '') LIKE :busqueda1
            OR COALESCE(r.nombre_rol, '') LIKE :busqueda2
            OR ha.modulo LIKE :busqueda3
            OR ha.accion LIKE :busqueda4
            OR ha.detalle LIKE :busqueda5)";
        $comodin = '%' . $busqueda . '%';
        $params = [':busqueda1' => $comodin, ':busqueda2' => $comodin, ':busqueda3' => $comodin, ':busqueda4' => $comodin, ':busqueda5' => $comodin];
    }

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
?>
