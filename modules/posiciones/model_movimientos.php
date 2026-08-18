<?php
// modules/posiciones/model_movimientos.php
// Registra el Kardex de movimientos de inventario (tabla `movimientos`) para las posiciones
// de Bodega. Tienda usa tablas separadas (posiciones_tienda/detalle_posiciones_tienda) que no
// son compatibles con la FK de movimientos.id_posicion, así que no se registra desde ahí.

// id_producto tiene FK contra productos(Sku) — si el producto ya fue eliminado del catálogo
// (ej. una estiba que quedó huérfana), el INSERT falla por integridad referencial. Se trata
// como registro de Kardex "best effort": si falla, se loguea y no se registra el movimiento,
// pero no debe tumbar la operación de posiciones que lo dispara (agregar/sacar estiba).
function registrarMovimiento($pdo, $idUsuario, $idPosicion, $sku, $tipo, $cantidad, $observaciones = null) {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO movimientos (id_usuario, id_posicion, id_producto, tipo_movimiento, cantidad, observaciones)
             VALUES (:id_usuario, :id_posicion, :id_producto, :tipo, :cantidad, :observaciones)"
        );
        return $stmt->execute([
            ':id_usuario'    => $idUsuario,
            ':id_posicion'   => $idPosicion,
            ':id_producto'   => (int) $sku,
            ':tipo'          => $tipo,
            ':cantidad'      => $cantidad,
            ':observaciones' => $observaciones,
        ]);
    } catch (PDOException $e) {
        error_log("Error en registrarMovimiento [SKU: {$sku}]: " . $e->getMessage());
        return false;
    }
}
?>
