<?php
/**
 * Modelo para gestionar las consultas de notificaciones y alertas de bodega
 */

function obtenerNotificacionesVencimiento($pdo) {
    // Consulta productos cuya fecha de vencimiento se encuentre entre hoy + 6 meses y hoy + 1 año.
    // La posición asignada se arma igual que en modules/productos/model_productos.php
    // (obtenerProductosConUbicacion): con subconsultas separadas para Bodega y Tienda,
    // para no perder los productos que están en Tienda (antes solo se consultaba Bodega)
    // y para no inflar los resultados por producto cartesiano si un JOIN directo cubriera ambas.
    $sql = "SELECT
                p.id,
                p.Sku,
                p.nombre_producto,
                p.lote,
                p.fecha_vencimiento,
                p.estado,
                p.cont_neto,
                CONCAT_WS(', ',
                    (
                        SELECT GROUP_CONCAT(DISTINCT CONCAT(pos.ubicacion, '-Bodega') SEPARATOR ', ')
                        FROM detalle_posiciones dp
                        JOIN posiciones pos ON dp.id_posicion = pos.id_posicion
                        WHERE dp.sku_producto = p.Sku
                          AND dp.fecha_vencimiento <=> p.fecha_vencimiento
                    ),
                    (
                        SELECT GROUP_CONCAT(DISTINCT CONCAT(pt.ubicacion, '-Tienda') SEPARATOR ', ')
                        FROM detalle_posiciones_tienda dpt
                        JOIN posiciones_tienda pt ON dpt.id_posicion = pt.id_posicion
                        WHERE dpt.sku_producto = p.Sku
                          AND dpt.fecha_vencimiento <=> p.fecha_vencimiento
                    )
                ) AS posicion_asignada,
                DATEDIFF(p.fecha_vencimiento, CURDATE()) AS dias_restantes
            FROM productos p
            WHERE p.fecha_vencimiento IS NOT NULL
              AND p.fecha_vencimiento BETWEEN DATE_ADD(CURDATE(), INTERVAL 6 MONTH)
                                        AND DATE_ADD(CURDATE(), INTERVAL 1 YEAR)
            ORDER BY p.fecha_vencimiento ASC";
            
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // En caso de error de SQL, devolvemos un arreglo vacío para no romper la vista
        error_log("Error en obtenerNotificacionesVencimiento: " . $e->getMessage());
        return [];
    }
}

// Crea una notificación dirigida a un usuario específico (tabla `notificaciones`, antes sin
// usar). Genérica a propósito: sirve para "asignación" hoy y para cualquier otro tipo futuro.
function crearNotificacion($pdo, $idEmisor, $idReceptor, $mensaje, $tipo = 'interes') {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO notificaciones (id_usuario_emisor, id_usuario_receptor, mensaje, tipo_notificacion)
             VALUES (:emisor, :receptor, :mensaje, :tipo)"
        );
        return $stmt->execute([
            ':emisor'   => $idEmisor,
            ':receptor' => $idReceptor,
            ':mensaje'  => $mensaje,
            ':tipo'     => $tipo,
        ]);
    } catch (PDOException $e) {
        error_log("Error en crearNotificacion: " . $e->getMessage());
        return false;
    }
}

// Notificaciones personales no leídas de un usuario (a diferencia de las de vencimiento,
// que son ambientales y no tienen un destinatario específico)
function obtenerNotificacionesPersonales($pdo, $idUsuario) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, mensaje, tipo_notificacion, fecha
             FROM notificaciones
             WHERE id_usuario_receptor = :id_usuario AND leido = 0
             ORDER BY fecha DESC"
        );
        $stmt->execute([':id_usuario' => $idUsuario]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerNotificacionesPersonales: " . $e->getMessage());
        return [];
    }
}

// El filtro por id_usuario_receptor evita que alguien marque como leída una notificación ajena
function marcarNotificacionLeida($pdo, $idNotificacion, $idUsuario) {
    try {
        $stmt = $pdo->prepare(
            "UPDATE notificaciones SET leido = 1 WHERE id = :id AND id_usuario_receptor = :id_usuario"
        );
        return $stmt->execute([':id' => $idNotificacion, ':id_usuario' => $idUsuario]);
    } catch (PDOException $e) {
        error_log("Error en marcarNotificacionLeida: " . $e->getMessage());
        return false;
    }
}
?>