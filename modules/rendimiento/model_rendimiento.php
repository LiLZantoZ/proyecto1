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
                    MIN(ha.fecha_hora) AS inicio_jornada,
                    MAX(ha.fecha_hora) AS fin_jornada,
                    TIMESTAMPDIFF(MINUTE, MIN(ha.fecha_hora), MAX(ha.fecha_hora)) AS minutos_jornada,
                    COUNT(*) AS acciones_dia,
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

// LA JORNADA NO ES "PRIMER LOGIN -> ÚLTIMO LOGIN", y por eso van las dos cosas.
//
// Las columnas de login dicen a qué hora llegó y cuándo fue la última vez que volvió a entrar,
// que es un dato útil por sí mismo. Pero leídas como si fueran el turno mienten: hay un día
// real en la base con "07:36 -> 07:46" de login en el que la persona registró 111 acciones y
// siguió trabajando hasta las 08:02 — no volvió a loguearse porque nunca se fue.
//
// Por eso se agregan inicio/fin de jornada (primera y última acción DE CUALQUIER TIPO) y el
// total de acciones del día: así un día con 0 estibas se lee como lo que es —estuvo haciendo
// otra cosa— y no como un día perdido.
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
                    MIN(fecha_hora) AS inicio_jornada,
                    MAX(fecha_hora) AS fin_jornada,
                    TIMESTAMPDIFF(MINUTE, MIN(fecha_hora), MAX(fecha_hora)) AS minutos_jornada,
                    COUNT(*) AS acciones_dia,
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

// =====================================================================================
// ANÁLISIS DETALLADO (panel nuevo de la vista general)
//
// Todo lo de acá abajo mira una VENTANA de días, no la tabla entera, y por dos razones:
//
//   1. Rendimiento. Las tres consultas que ya había recorren historial_actividades
//      completa. Con los 100 usuarios que va a tener el sistema son unos dos millones de
//      filas al año, y sumarle seis agrupaciones más de tabla entera dejaría la pantalla
//      inusable. Acotando por fecha se usa idx_fecha_hora y solo se leen las del periodo.
//   2. Sentido. "A qué hora se trabaja" o "qué se hace más" son preguntas sobre cómo se
//      trabaja AHORA. Promediarlas contra el año entero esconde justamente los cambios que
//      uno quiere ver.
// =====================================================================================

// Ventanas que se pueden pedir desde la pantalla. Es una lista blanca y no un número libre:
// el valor viene de la URL y termina dentro de un INTERVAL.
const RENDIMIENTO_VENTANAS = [30, 90, 365];
const RENDIMIENTO_VENTANA_POR_DEFECTO = 90;

function ventanaRendimientoValida($dias) {
    return in_array((int) $dias, RENDIMIENTO_VENTANAS, true)
        ? (int) $dias
        : RENDIMIENTO_VENTANA_POR_DEFECTO;
}

// Números de cabecera del panel: cuánto se movió el sistema en la ventana, cuánta gente lo
// usó y a qué ritmo. Va todo en UNA consulta con agregados condicionales en vez de cinco
// consultas sueltas: un solo recorrido del índice en lugar de cinco.
function obtenerResumenGeneral($pdo, $dias) {
    try {
        $stmt = $pdo->prepare(
            // Los usuarios se cuentan CON JOIN a usuarios, no como DISTINCT id_usuario a secas.
            // En la base hay 13 acciones de un id que ya no existe: la FK está declarada, pero
            // los volcados se restauran con FOREIGN_KEY_CHECKS=0 y por ahí se cuelan filas de
            // cuentas borradas después del respaldo. Contándolas, la tarjeta decía "6 usuarios
            // activos de 5", que parece un error del sistema. Las acciones sí se siguen
            // contando en total_acciones y aparecen bajo "Sin rol" en el gráfico por rol.
            "SELECT
                COUNT(*)                                                        AS total_acciones,
                COUNT(DISTINCT u.id_usuario)                                    AS usuarios_activos,
                COUNT(DISTINCT DATE(ha.fecha_hora))                             AS dias_con_actividad,
                SUM(CASE WHEN DATE(ha.fecha_hora) = CURDATE() THEN 1 ELSE 0 END) AS acciones_hoy,
                COUNT(DISTINCT CASE WHEN DATE(ha.fecha_hora) = CURDATE() THEN u.id_usuario END) AS usuarios_hoy
             FROM historial_actividades ha
             LEFT JOIN usuarios u ON u.id_usuario = ha.id_usuario
             WHERE ha.fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)"
        );
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();
        $resumen = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        foreach (['total_acciones', 'usuarios_activos', 'dias_con_actividad', 'acciones_hoy', 'usuarios_hoy'] as $campo) {
            $resumen[$campo] = (int) ($resumen[$campo] ?? 0);
        }

        // El promedio se divide por los días QUE TUVIERON actividad, no por los de la ventana.
        // Dividir por 90 cuando solo se trabajaron 60 da un promedio que no le pasó a nadie:
        // los fines de semana y los feriados arrastrarían la cifra hacia abajo.
        $resumen['promedio_por_dia'] = $resumen['dias_con_actividad'] > 0
            ? (int) round($resumen['total_acciones'] / $resumen['dias_con_actividad'])
            : 0;

        $resumen['total_usuarios'] = (int) $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();

        return $resumen;
    } catch (PDOException $e) {
        error_log("Error en obtenerResumenGeneral: " . $e->getMessage());
        return ['total_acciones' => 0, 'usuarios_activos' => 0, 'dias_con_actividad' => 0,
                'acciones_hoy' => 0, 'usuarios_hoy' => 0, 'promedio_por_dia' => 0, 'total_usuarios' => 0];
    }
}

// Mes en curso contra el anterior, cortando los dos el MISMO día del mes.
//
// Comparar los 4 días que van de septiembre contra los 31 completos de agosto diría siempre
// que la actividad se desplomó. Cortando el mes anterior en el mismo día, la comparación
// responde lo que se quiere saber: ¿vamos mejor o peor que el mes pasado a esta altura?
function obtenerComparativaMensual($pdo) {
    try {
        $diaDelMes      = (int) date('j');
        $inicioActual   = date('Y-m-01 00:00:00');
        $inicioAnterior = date('Y-m-01 00:00:00', strtotime('first day of last month'));

        // Corte del mes anterior: el final del mismo día del mes. Si el mes anterior es más
        // corto (31 de marzo contra febrero), se toma su último día.
        $ultimoDiaAnterior = (int) date('t', strtotime($inicioAnterior));
        $diaCorte = min($diaDelMes, $ultimoDiaAnterior);
        $corteAnterior = date('Y-m-d 00:00:00', strtotime(
            date('Y-m-', strtotime($inicioAnterior)) . sprintf('%02d', $diaCorte) . ' +1 day'
        ));

        $stmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN fecha_hora >= :inicio_actual THEN 1 ELSE 0 END) AS mes_actual,
                SUM(CASE WHEN fecha_hora >= :inicio_anterior2 AND fecha_hora < :corte_anterior
                         THEN 1 ELSE 0 END)                                   AS mes_anterior
             FROM historial_actividades
             WHERE fecha_hora >= :inicio_anterior"
        );
        $stmt->execute([
            ':inicio_actual'    => $inicioActual,
            ':inicio_anterior'  => $inicioAnterior,
            ':inicio_anterior2' => $inicioAnterior,
            ':corte_anterior'   => $corteAnterior,
        ]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $actual   = (int) ($fila['mes_actual'] ?? 0);
        $anterior = (int) ($fila['mes_anterior'] ?? 0);

        return [
            'mes_actual'    => $actual,
            'mes_anterior'  => $anterior,
            'dia_del_mes'   => $diaDelMes,
            // Sin base con la que comparar no hay variación que informar: null, no 0 ni 100.
            'variacion_pct' => $anterior > 0 ? (int) round((($actual - $anterior) / $anterior) * 100) : null,
        ];
    } catch (PDOException $e) {
        error_log("Error en obtenerComparativaMensual: " . $e->getMessage());
        return ['mes_actual' => 0, 'mes_anterior' => 0, 'dia_del_mes' => (int) date('j'), 'variacion_pct' => null];
    }
}

// Acciones por hora del día (0..23). Las horas sin actividad van en 0 y no se omiten: que a
// las 12:00 baje y a las 17:00 se corte ES el dato — muestra el almuerzo y el fin del turno.
function obtenerActividadPorHora($pdo, $dias) {
    try {
        $stmt = $pdo->prepare(
            "SELECT HOUR(fecha_hora) AS hora, COUNT(*) AS total
             FROM historial_actividades
             WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY hora"
        );
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $totales = array_fill(0, 24, 0);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $totales[(int) $fila['hora']] = (int) $fila['total'];
        }

        $salida = [];
        for ($hora = 0; $hora < 24; $hora++) {
            $salida[] = [
                'hora'     => $hora,
                'etiqueta' => sprintf('%02d:00', $hora),
                'total'    => $totales[$hora],
            ];
        }
        return $salida;
    } catch (PDOException $e) {
        error_log("Error en obtenerActividadPorHora: " . $e->getMessage());
        return [];
    }
}

// Acciones por día de la semana, de lunes a domingo y en español (DAYNAME devuelve el nombre
// en inglés, y DAYOFWEEK empieza a contar el domingo; WEEKDAY empieza el lunes en 0).
function obtenerActividadPorDiaSemana($pdo, $dias) {
    $nombres = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves',
                5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
    try {
        $stmt = $pdo->prepare(
            "SELECT WEEKDAY(fecha_hora) + 1 AS dia_semana, COUNT(*) AS total,
                    COUNT(DISTINCT DATE(fecha_hora)) AS fechas
             FROM historial_actividades
             WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY dia_semana"
        );
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $porDia = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $porDia[(int) $fila['dia_semana']] = $fila;
        }

        $salida = [];
        foreach ($nombres as $numero => $nombre) {
            $total  = (int) ($porDia[$numero]['total'] ?? 0);
            $fechas = (int) ($porDia[$numero]['fechas'] ?? 0);
            $salida[] = [
                'dia_semana' => $numero,
                'etiqueta'   => $nombre,
                'total'      => $total,
                // Promedio por vez que cayó ese día: en 90 días hay unos 13 lunes, y si la
                // ventana arranca un miércoles el total crudo le daría ventaja a unos días
                // sobre otros por puro calendario.
                'promedio'   => $fechas > 0 ? (int) round($total / $fechas) : 0,
            ];
        }
        return $salida;
    } catch (PDOException $e) {
        error_log("Error en obtenerActividadPorDiaSemana: " . $e->getMessage());
        return [];
    }
}

// Acciones por rol, con cuánta gente de ese rol estuvo activa. El total suelto no dice mucho
// —un rol con 8 personas debería sumar más que uno con 1—, así que va también el promedio por
// persona, que es lo comparable.
function obtenerAccionesPorRol($pdo, $dias) {
    try {
        $stmt = $pdo->prepare(
            "SELECT COALESCE(r.nombre_rol, 'Sin rol') AS rol,
                    COUNT(*) AS total,
                    COUNT(DISTINCT ha.id_usuario) AS usuarios
             FROM historial_actividades ha
             LEFT JOIN usuarios u ON u.id_usuario = ha.id_usuario
             LEFT JOIN roles r ON r.id_rol = u.id_rol
             WHERE ha.fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY rol
             ORDER BY total DESC"
        );
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['total']    = (int) $fila['total'];
            $fila['usuarios'] = (int) $fila['usuarios'];
            $fila['promedio_por_usuario'] = $fila['usuarios'] > 0
                ? (int) round($fila['total'] / $fila['usuarios'])
                : 0;
        }
        return $filas;
    } catch (PDOException $e) {
        error_log("Error en obtenerAccionesPorRol: " . $e->getMessage());
        return [];
    }
}

// Cuánta gente distinta usó el sistema cada día. Es otra pregunta que "cuántas acciones hubo":
// un pico de acciones puede ser una sola persona importando un archivo, y esto lo distingue.
function obtenerUsuariosActivosPorDia($pdo, $dias) {
    try {
        $stmt = $pdo->prepare(
            "SELECT DATE(fecha_hora) AS dia,
                    COUNT(DISTINCT id_usuario) AS usuarios,
                    COUNT(*) AS acciones
             FROM historial_actividades
             WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY dia
             ORDER BY dia ASC"
        );
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['usuarios'] = (int) $fila['usuarios'];
            $fila['acciones'] = (int) $fila['acciones'];
        }
        return $filas;
    } catch (PDOException $e) {
        error_log("Error en obtenerUsuariosActivosPorDia: " . $e->getMessage());
        return [];
    }
}

// Las acciones concretas más repetidas. Los otros gráficos dicen en qué módulo pasan las
// cosas; este dice QUÉ cosa se hace, que es lo que hace falta para saber qué vale la pena
// agilizar.
function obtenerTopAcciones($pdo, $dias, $limite = 10) {
    try {
        // El LIMIT se interpola ya casteado a entero: MySQL no lo admite como parámetro de una
        // consulta preparada real (EMULATE_PREPARES está en false, ver config.php).
        $stmt = $pdo->prepare(
            "SELECT accion, modulo, COUNT(*) AS total,
                    COUNT(DISTINCT id_usuario) AS usuarios
             FROM historial_actividades
             WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY accion, modulo
             ORDER BY total DESC
             LIMIT " . max(1, (int) $limite)
        );
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['total']    = (int) $fila['total'];
            $fila['usuarios'] = (int) $fila['usuarios'];
        }
        return $filas;
    } catch (PDOException $e) {
        error_log("Error en obtenerTopAcciones: " . $e->getMessage());
        return [];
    }
}

// Todo el panel de una sola llamada, que es como lo pide la pantalla.
function obtenerAnalisisDetallado($pdo, $dias) {
    $dias = ventanaRendimientoValida($dias);

    return [
        'dias'              => $dias,
        'resumen'           => obtenerResumenGeneral($pdo, $dias),
        'comparativa'       => obtenerComparativaMensual($pdo),
        'por_hora'          => obtenerActividadPorHora($pdo, $dias),
        'por_dia_semana'    => obtenerActividadPorDiaSemana($pdo, $dias),
        'por_rol'           => obtenerAccionesPorRol($pdo, $dias),
        'usuarios_por_dia'  => obtenerUsuariosActivosPorDia($pdo, $dias),
        'top_acciones'      => obtenerTopAcciones($pdo, $dias, 10),
    ];
}

// =====================================================================================
// ANÁLISIS DETALLADO DE UN USUARIO
//
// Lo que había respondía "cuántas acciones hizo y en qué módulos". Lo de acá abajo responde
// las preguntas que quedaban afuera y que son las que uno se hace mirando a una persona:
// a qué hora trabaja, qué días, cuánto dura su jornada, qué hace exactamente y cómo se
// compara con los demás de su mismo rol.
//
// Igual que el panel general, mira una VENTANA de días para no recorrer la tabla entera.
// =====================================================================================

// Días con actividad, jornada y ritmo. Una sola consulta agrupada por día, de la que después
// se sacan los promedios en PHP: son cinco números sobre las mismas filas.
function obtenerResumenJornadaUsuario($pdo, $idUsuario, $dias) {
    try {
        $stmt = $pdo->prepare(
            "SELECT DATE(fecha_hora) AS dia,
                    MIN(fecha_hora) AS inicio,
                    MAX(fecha_hora) AS fin,
                    TIMESTAMPDIFF(MINUTE, MIN(fecha_hora), MAX(fecha_hora)) AS minutos,
                    COUNT(*) AS acciones
             FROM historial_actividades
             WHERE id_usuario = :id_usuario
               AND fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY dia
             ORDER BY dia DESC"
        );
        $stmt->bindValue(':id_usuario', $idUsuario);
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();
        $porDia = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $diasActivos   = count($porDia);
        $totalAcciones = array_sum(array_column($porDia, 'acciones'));

        // La jornada promedio solo cuenta los días en que la persona estuvo más de un rato.
        // Un día en que entró, miró una pantalla y se fue da 0 minutos, y meterlo al promedio
        // hunde la cifra sin que eso signifique que trabajó menos: significa que ese día no
        // usó el sistema.
        $jornadas = array_filter(array_column($porDia, 'minutos'), fn($m) => (int) $m > 0);

        return [
            'dias_activos'         => $diasActivos,
            'total_acciones'       => (int) $totalAcciones,
            'promedio_por_dia'     => $diasActivos > 0 ? (int) round($totalAcciones / $diasActivos) : 0,
            'jornada_promedio_min' => $jornadas ? (int) round(array_sum($jornadas) / count($jornadas)) : 0,
            'dias_con_jornada'     => count($jornadas),
            'dia_mas_movido'       => $porDia ? maximoPorCampo($porDia, 'acciones') : null,
        ];
    } catch (PDOException $e) {
        error_log("Error en obtenerResumenJornadaUsuario: " . $e->getMessage());
        return ['dias_activos' => 0, 'total_acciones' => 0, 'promedio_por_dia' => 0,
                'jornada_promedio_min' => 0, 'dias_con_jornada' => 0, 'dia_mas_movido' => null];
    }
}

// Devuelve la fila con el valor más alto en $campo (o null si no hay filas).
function maximoPorCampo(array $filas, $campo) {
    $mejor = null;
    foreach ($filas as $fila) {
        if ($mejor === null || (int) $fila[$campo] > (int) $mejor[$campo]) {
            $mejor = $fila;
        }
    }
    return $mejor;
}

// Acciones del usuario por hora del día (0..23), con las horas vacías en cero. Es lo que
// muestra su turno real, que puede no ser el del resto.
function obtenerActividadPorHoraUsuario($pdo, $idUsuario, $dias) {
    try {
        $stmt = $pdo->prepare(
            "SELECT HOUR(fecha_hora) AS hora, COUNT(*) AS total
             FROM historial_actividades
             WHERE id_usuario = :id_usuario
               AND fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY hora"
        );
        $stmt->bindValue(':id_usuario', $idUsuario);
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $totales = array_fill(0, 24, 0);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $totales[(int) $fila['hora']] = (int) $fila['total'];
        }

        $salida = [];
        for ($hora = 0; $hora < 24; $hora++) {
            $salida[] = ['hora' => $hora, 'etiqueta' => sprintf('%02d:00', $hora), 'total' => $totales[$hora]];
        }
        return $salida;
    } catch (PDOException $e) {
        error_log("Error en obtenerActividadPorHoraUsuario: " . $e->getMessage());
        return [];
    }
}

// Acciones del usuario por día de la semana, de lunes a domingo.
function obtenerActividadPorDiaSemanaUsuario($pdo, $idUsuario, $dias) {
    $nombres = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves',
                5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
    try {
        $stmt = $pdo->prepare(
            "SELECT WEEKDAY(fecha_hora) + 1 AS dia_semana, COUNT(*) AS total,
                    COUNT(DISTINCT DATE(fecha_hora)) AS fechas
             FROM historial_actividades
             WHERE id_usuario = :id_usuario
               AND fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY dia_semana"
        );
        $stmt->bindValue(':id_usuario', $idUsuario);
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $porDia = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $porDia[(int) $fila['dia_semana']] = $fila;
        }

        $salida = [];
        foreach ($nombres as $numero => $nombre) {
            $salida[] = [
                'dia_semana' => $numero,
                'etiqueta'   => $nombre,
                'total'      => (int) ($porDia[$numero]['total'] ?? 0),
                'fechas'     => (int) ($porDia[$numero]['fechas'] ?? 0),
            ];
        }
        return $salida;
    } catch (PDOException $e) {
        error_log("Error en obtenerActividadPorDiaSemanaUsuario: " . $e->getMessage());
        return [];
    }
}

// Lo que esta persona hace en concreto. Es la respuesta a la pregunta que deja la tabla de
// jornada cuando un día aparece con 0 estibas: no estuvo sin hacer nada, estuvo haciendo
// otra cosa, y acá se ve cuál.
function obtenerTopAccionesUsuario($pdo, $idUsuario, $dias, $limite = 8) {
    try {
        $stmt = $pdo->prepare(
            "SELECT accion, modulo, COUNT(*) AS total, MAX(fecha_hora) AS ultima_vez
             FROM historial_actividades
             WHERE id_usuario = :id_usuario
               AND fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
             GROUP BY accion, modulo
             ORDER BY total DESC
             LIMIT " . max(1, (int) $limite)
        );
        $stmt->bindValue(':id_usuario', $idUsuario);
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['total'] = (int) $fila['total'];
        }
        return $filas;
    } catch (PDOException $e) {
        error_log("Error en obtenerTopAccionesUsuario: " . $e->getMessage());
        return [];
    }
}

// Cómo se compara con los demás de su MISMO rol. Comparar contra el promedio de todo el
// sistema no sirve: un Administrador y un Control De Almacenamiento no hacen el mismo
// trabajo ni tienen por qué generar la misma cantidad de registros.
//
// Se compara acciones por día activo, no acciones totales: quien estuvo de vacaciones media
// ventana no es menos productivo, es que trabajó menos días.
function obtenerComparativaConSuRol($pdo, $idUsuario, $dias) {
    try {
        $stmt = $pdo->prepare(
            "SELECT u.id_usuario,
                    COUNT(*) AS acciones,
                    COUNT(DISTINCT DATE(ha.fecha_hora)) AS dias_activos
             FROM historial_actividades ha
             JOIN usuarios u ON u.id_usuario = ha.id_usuario
             WHERE ha.fecha_hora >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
               AND u.id_rol = (SELECT id_rol FROM usuarios WHERE id_usuario = :id_usuario)
             GROUP BY u.id_usuario"
        );
        $stmt->bindValue(':id_usuario', $idUsuario);
        $stmt->bindValue(':dias', (int) $dias, PDO::PARAM_INT);
        $stmt->execute();

        $ritmoPropio = null;
        $ritmosAjenos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $dias_ = max(1, (int) $fila['dias_activos']);
            $ritmo = (int) $fila['acciones'] / $dias_;
            if ((string) $fila['id_usuario'] === (string) $idUsuario) {
                $ritmoPropio = $ritmo;
            } else {
                $ritmosAjenos[] = $ritmo;
            }
        }

        // Con una sola persona activa en el rol no hay con quién comparar, y decir "0%" o
        // "igual al promedio" sería inventar una referencia que no existe.
        if ($ritmoPropio === null || empty($ritmosAjenos)) {
            return [
                'companeros_activos'   => count($ritmosAjenos),
                'ritmo_propio'         => $ritmoPropio !== null ? (int) round($ritmoPropio) : 0,
                'ritmo_companeros'     => null,
                'diferencia_pct'       => null,
            ];
        }

        $promedioAjeno = array_sum($ritmosAjenos) / count($ritmosAjenos);

        return [
            'companeros_activos' => count($ritmosAjenos),
            'ritmo_propio'       => (int) round($ritmoPropio),
            'ritmo_companeros'   => (int) round($promedioAjeno),
            'diferencia_pct'     => $promedioAjeno > 0
                ? (int) round((($ritmoPropio - $promedioAjeno) / $promedioAjeno) * 100)
                : null,
        ];
    } catch (PDOException $e) {
        error_log("Error en obtenerComparativaConSuRol: " . $e->getMessage());
        return ['companeros_activos' => 0, 'ritmo_propio' => 0, 'ritmo_companeros' => null, 'diferencia_pct' => null];
    }
}

// Todo el panel de un usuario, de una sola llamada.
function obtenerAnalisisUsuario($pdo, $idUsuario, $dias) {
    $dias = ventanaRendimientoValida($dias);

    return [
        'dias'            => $dias,
        'jornada'         => obtenerResumenJornadaUsuario($pdo, $idUsuario, $dias),
        'por_hora'        => obtenerActividadPorHoraUsuario($pdo, $idUsuario, $dias),
        'por_dia_semana'  => obtenerActividadPorDiaSemanaUsuario($pdo, $idUsuario, $dias),
        'top_acciones'    => obtenerTopAccionesUsuario($pdo, $idUsuario, $dias, 8),
        'comparativa_rol' => obtenerComparativaConSuRol($pdo, $idUsuario, $dias),
    ];
}
