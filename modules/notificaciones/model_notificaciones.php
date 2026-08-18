<?php
/**
 * Modelo para gestionar las consultas de notificaciones y alertas de bodega
 */

function obtenerNotificacionesVencimiento($pdo) {
    // Consulta productos que están en rojo (ya vencidos) o en amarillo (entre 6 meses y 1 año
    // de vida útil) según el mismo semáforo de Administrar Productos — clasificarSemaforoVencimiento()
    // en modules/productos/model_productos.php usa exactamente los mismos umbrales (182/365 días),
    // así que un producto nunca debería salir "amarillo"/"rojo" en una pantalla y no aparecer en
    // la otra. Los productos "verde" (ni vencidos ni en ese rango) no generan notificación.
    // La posición asignada se arma igual que en modules/productos/model_productos.php
    // (obtenerProductosConUbicacion): con subconsultas separadas para Bodega y Tienda,
    // para no perder los productos que están en Tienda (antes solo se consultaba Bodega)
    // y para no inflar los resultados por producto cartesiano si un JOIN directo cubriera ambas.
    //
    // Ya NO se puede descartar una notificación de vencimiento a mano (a pedido del usuario) —
    // solo desaparece cuando el producto se elimina de verdad en Administrar Productos, porque
    // esto es una consulta en vivo sobre `productos`, no una tabla de notificaciones guardadas.
    // Por eso ya no recibe $idUsuario ni filtra contra notificaciones_vencimiento_descartadas
    // (esa tabla quedó sin usar, no se borró por si hace falta consultar el historial).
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
              AND (
                    DATEDIFF(p.fecha_vencimiento, CURDATE()) < 0
                    OR DATEDIFF(p.fecha_vencimiento, CURDATE()) BETWEEN 182 AND 365
              )
            ORDER BY p.fecha_vencimiento ASC";

    try {
        $stmt = $pdo->query($sql);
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