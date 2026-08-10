<?php
// modules/productos/model_kardex.php
// Lectura del Kardex de movimientos (tabla `movimientos`) para un SKU específico.
// Solo lectura — la escritura vive en modules/posiciones/model_movimientos.php.

function obtenerKardexPorSku($pdo, $sku, $fechaInicio = null, $fechaFin = null) {
    $sql = "SELECT m.fecha_movimiento, m.tipo_movimiento, m.cantidad, m.observaciones,
                   p.ubicacion, u.nombreCompleto
            FROM movimientos m
            LEFT JOIN posiciones p ON m.id_posicion = p.id_posicion
            LEFT JOIN usuarios u ON m.id_usuario = u.id_usuario
            WHERE m.id_producto = :sku";
    $params = [':sku' => (int) $sku];

    if (!empty($fechaInicio)) {
        $sql .= " AND DATE(m.fecha_movimiento) >= :fecha_inicio";
        $params[':fecha_inicio'] = $fechaInicio;
    }
    if (!empty($fechaFin)) {
        $sql .= " AND DATE(m.fecha_movimiento) <= :fecha_fin";
        $params[':fecha_fin'] = $fechaFin;
    }

    $sql .= " ORDER BY m.fecha_movimiento ASC, m.id_movimiento ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // El saldo se calcula en orden cronológico (más viejo primero), aunque luego se muestre
    // al revés — el saldo acumulado de cada fila solo tiene sentido si se arrastra en ese orden.
    $saldo = 0;
    foreach ($filas as &$fila) {
        $saldo += ($fila['tipo_movimiento'] === 'Ingreso') ? (int) $fila['cantidad'] : -(int) $fila['cantidad'];
        $fila['saldo_acumulado'] = $saldo;
    }
    unset($fila);

    // Se muestra lo más nuevo primero
    $filas = array_reverse($filas);

    // Nombre del producto: el catálogo de SKU es la fuente canónica (una fila por SKU);
    // si el SKU no está catalogado, se usa el nombre de cualquier lote registrado en productos.
    $stmtNombre = $pdo->prepare("SELECT nombre_producto FROM catalogo_sku WHERE sku = :sku LIMIT 1");
    $stmtNombre->execute([':sku' => $sku]);
    $nombreProducto = $stmtNombre->fetchColumn();

    if (!$nombreProducto) {
        $stmtNombre = $pdo->prepare("SELECT nombre_producto FROM productos WHERE Sku = :sku LIMIT 1");
        $stmtNombre->execute([':sku' => (int) $sku]);
        $nombreProducto = $stmtNombre->fetchColumn();
    }

    return [
        'sku' => $sku,
        'nombre_producto' => $nombreProducto ?: null,
        'movimientos' => $filas,
        'saldo_actual' => $saldo,
    ];
}
?>
