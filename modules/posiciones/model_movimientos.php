<?php
// modules/posiciones/model_movimientos.php
// Registra el Kardex de movimientos de inventario (tabla `movimientos`) para las posiciones
// de Bodega. Tienda usa tablas separadas (posiciones_tienda/detalle_posiciones_tienda) que no
// son compatibles con la FK de movimientos.id_posicion, así que no se registra desde ahí.

function registrarMovimiento($pdo, $idUsuario, $idPosicion, $sku, $tipo, $cantidad, $observaciones = null) {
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
}
?>
