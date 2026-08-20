<?php
require_once __DIR__ . '/../../config/config.php';

/**
 * Modelo para el módulo de Rendimiento (estadísticas de actividad por usuario,
 * calculadas sobre historial_actividades).
 */

// Ranking de los $limite usuarios más activos por total de acciones registradas (descendente).
// LEFT JOIN para que un usuario sin ninguna actividad todavía aparezca con total 0.
function obtenerRankingUsuarios($pdo, $limite = 10) {
    try {
        $sql = "SELECT
                    u.id_usuario,
                    COALESCE(u.nombreCompleto, u.nombre_usuario) AS nombre,
                    r.nombre_rol,
                    COUNT(ha.id) AS total_acciones
                FROM usuarios u
                LEFT JOIN roles r ON u.id_rol = r.id_rol
                LEFT JOIN historial_actividades ha ON ha.id_usuario = u.id_usuario
                GROUP BY u.id_usuario, u.nombreCompleto, u.nombre_usuario, r.nombre_rol
                ORDER BY total_acciones DESC, nombre ASC
                LIMIT :limite";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limite', (int) $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerRankingUsuarios: " . $e->getMessage());
        return [];
    }
}

// Cantidad de acciones agrupadas por módulo. Si se pasa $idUsuario, se filtra a ese usuario;
// si no, es el total agregado de todos los usuarios.
function obtenerAccionesPorModulo($pdo, $idUsuario = null) {
    try {
        $sql = "SELECT modulo, COUNT(*) AS total
                FROM historial_actividades";
        $params = [];
        if (!empty($idUsuario)) {
            $sql .= " WHERE id_usuario = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }
        $sql .= " GROUP BY modulo ORDER BY total DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerAccionesPorModulo: " . $e->getMessage());
        return [];
    }
}

// Cantidad de acciones por día, de los últimos $dias días. Igual que arriba, filtro
// opcional por usuario.
function obtenerActividadPorDia($pdo, $idUsuario = null, $dias = 30) {
    try {
        $sql = "SELECT DATE(fecha_hora) AS dia, COUNT(*) AS total
                FROM historial_actividades
                WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)";
        $params = [':dias' => $dias];
        if (!empty($idUsuario)) {
            $sql .= " AND id_usuario = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }
        $sql .= " GROUP BY DATE(fecha_hora) ORDER BY dia ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerActividadPorDia: " . $e->getMessage());
        return [];
    }
}

// Resumen de un usuario puntual: nombre, rol, total de acciones, primera/última actividad
// y módulo más usado (derivado de obtenerAccionesPorModulo).
function obtenerResumenUsuario($pdo, $idUsuario) {
    try {
        $stmt = $pdo->prepare(
            "SELECT u.id_usuario, u.id_rol, COALESCE(u.nombreCompleto, u.nombre_usuario) AS nombre, r.nombre_rol,
                    COUNT(ha.id) AS total_acciones,
                    MIN(ha.fecha_hora) AS primera_actividad,
                    MAX(ha.fecha_hora) AS ultima_actividad
             FROM usuarios u
             LEFT JOIN roles r ON u.id_rol = r.id_rol
             LEFT JOIN historial_actividades ha ON ha.id_usuario = u.id_usuario
             WHERE u.id_usuario = :id_usuario
             GROUP BY u.id_usuario, u.id_rol, u.nombreCompleto, u.nombre_usuario, r.nombre_rol"
        );
        $stmt->execute([':id_usuario' => $idUsuario]);
        $resumen = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$resumen) {
            return null;
        }

        $porModulo = obtenerAccionesPorModulo($pdo, $idUsuario);
        $resumen['modulo_mas_usado'] = !empty($porModulo) ? $porModulo[0]['modulo'] : 'N/A';

        return $resumen;
    } catch (PDOException $e) {
        error_log("Error en obtenerResumenUsuario: " . $e->getMessage());
        return null;
    }
}

// Qué reporte diario le corresponde a cada rol, o null si le toca el resumen genérico de
// módulos/actividad. Centralizado acá porque lo consultan la vista por AJAX y la exportación a
// Excel, y si se separaran, el Excel podría traer columnas distintas a las de la pantalla.
function tipoReporteDiarioPorRol($idRol) {
    switch ((int) $idRol) {
        case 3: return 'elevador';      // Control De Almacenamiento: mueve estibas
        case 5: return 'notificador';   // Notificador: carga registros en el Formato Conciliador
        default: return null;
    }
}

// Reporte diario del rol Notificador (id_rol=5): la misma jornada que el del Elevador (primera y
// última hora de login) pero con la métrica que le corresponde — cuántos registros cargó ese día
// en el Formato Conciliador. Ese conteo sale de la tabla real y no del texto de
// historial_actividades: es el dato exacto y no depende de cómo esté redactado el mensaje de
// actividad (que ya tiene dos formatos históricos, ver obtenerReporteElevador).
// Los días salen de historial_actividades para que un día trabajado sin cargar nada aparezca
// igual, con 0 registros.
function obtenerReporteNotificador($pdo, $idUsuario, $dias = 1) {
    try {
        $sql = "SELECT
                    DATE(ha.fecha_hora) AS dia,
                    MIN(CASE WHEN ha.modulo = 'Login' THEN ha.fecha_hora END) AS primer_login,
                    MAX(CASE WHEN ha.modulo = 'Login' THEN ha.fecha_hora END) AS ultimo_login,
                    COALESCE(MAX(fc.registros), 0) AS registros_agregados
                FROM historial_actividades ha
                LEFT JOIN (
                    SELECT DATE(fecha_creacion) AS dia, id_usuario_registro, COUNT(*) AS registros
                    FROM formato_conciliador
                    GROUP BY DATE(fecha_creacion), id_usuario_registro
                ) fc ON fc.dia = DATE(ha.fecha_hora) AND fc.id_usuario_registro = ha.id_usuario
                WHERE ha.id_usuario = :id_usuario
                  AND ha.fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias_atras DAY)
                GROUP BY DATE(ha.fecha_hora)
                ORDER BY dia DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_usuario' => $idUsuario,
            ':dias_atras' => max(0, (int) $dias - 1),
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerReporteNotificador: " . $e->getMessage());
        return [];
    }
}

// Reporte especializado para el rol Control De Almacenamiento (Elevador, id_rol=3): por cada
// día dentro del rango, primera y última hora de inicio de sesión (modulo='Login', ver
// UsuarioController.php) y cantidad de estibas agregadas/sacadas (modulo='Posiciones'). El
// texto de 'accion' tiene dos formatos históricos en la BD (uno antiguo "Ejecutó acción
// [GET]: agregar_detalle" y el actual "Agregó una estiba a una posición"), por eso se
// verifican ambos patrones con LIKE en vez de una igualdad exacta.
// $dias = cuántos días hacia atrás CONTANDO hoy (1 = solo hoy, 7 = última semana, 30 = último mes).
function obtenerReporteElevador($pdo, $idUsuario, $dias = 1) {
    try {
        $sql = "SELECT
                    DATE(fecha_hora) AS dia,
                    MIN(CASE WHEN modulo = 'Login' THEN fecha_hora END) AS primer_login,
                    MAX(CASE WHEN modulo = 'Login' THEN fecha_hora END) AS ultimo_login,
                    SUM(CASE WHEN modulo = 'Posiciones' AND (accion LIKE '%agregar_detalle%' OR accion LIKE 'Agreg%estiba%') THEN 1 ELSE 0 END) AS estibas_agregadas,
                    SUM(CASE WHEN modulo = 'Posiciones' AND (accion LIKE '%eliminar_detalle%' OR accion LIKE 'Sac%estiba%') THEN 1 ELSE 0 END) AS estibas_sacadas
                FROM historial_actividades
                WHERE id_usuario = :id_usuario
                  AND fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias_atras DAY)
                GROUP BY DATE(fecha_hora)
                ORDER BY dia DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_usuario'  => $idUsuario,
            ':dias_atras'  => max(0, (int) $dias - 1),
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerReporteElevador: " . $e->getMessage());
        return [];
    }
}
