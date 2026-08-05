<?php
/**
 * Modelo para gestionar las consultas de notificaciones y alertas de bodega
 */

function obtenerNotificacionesVencimiento($pdo) {
    // Consulta productos cuya fecha de vencimiento se encuentre entre hoy + 6 meses y hoy + 1 año
    $sql = "SELECT
                p.id,
                p.Sku,
                p.nombre_producto,
                p.lote,
                p.fecha_vencimiento,
                p.estado,
                p.cont_neto,
                GROUP_CONCAT(pos.ubicacion SEPARATOR ', ') AS posicion_asignada,
                DATEDIFF(p.fecha_vencimiento, CURDATE()) AS dias_restantes
            FROM productos p
            LEFT JOIN detalle_posiciones dp
                   ON p.Sku = dp.sku_producto
                  AND p.fecha_vencimiento = dp.fecha_vencimiento
            LEFT JOIN posiciones pos
                   ON dp.id_posicion = pos.id_posicion
            WHERE p.fecha_vencimiento IS NOT NULL
              AND p.fecha_vencimiento BETWEEN DATE_ADD(CURDATE(), INTERVAL 6 MONTH)
                                        AND DATE_ADD(CURDATE(), INTERVAL 1 YEAR)
            GROUP BY p.id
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
?>