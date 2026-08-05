<?php
require_once __DIR__ . '/../../config/config.php';

/**
 * Modelo para la gestión de Productos en la Base de Datos
 */

// Obtener todos los productos junto con su ubicación asignada, tanto en Bodega como en Tienda.
// Se usan subconsultas (no JOIN directo) para que un producto presente en ambas zonas
// no infle los resultados por producto cartesiano entre las dos relaciones.
function obtenerProductosConUbicacion($pdo) {
    try {
        $sql = "SELECT
                    p.*,
                    (
                        SELECT GROUP_CONCAT(DISTINCT CONCAT(pos.ubicacion, '-Bodega') SEPARATOR ', ')
                        FROM detalle_posiciones dp
                        JOIN posiciones pos ON dp.id_posicion = pos.id_posicion
                        WHERE dp.sku_producto = p.Sku
                          AND dp.fecha_vencimiento <=> p.fecha_vencimiento
                    ) AS posiciones_bodega,
                    (
                        SELECT GROUP_CONCAT(DISTINCT CONCAT(pt.ubicacion, '-Tienda') SEPARATOR ', ')
                        FROM detalle_posiciones_tienda dpt
                        JOIN posiciones_tienda pt ON dpt.id_posicion = pt.id_posicion
                        WHERE dpt.sku_producto = p.Sku
                          AND dpt.fecha_vencimiento <=> p.fecha_vencimiento
                    ) AS posiciones_tienda
                FROM productos p
                ORDER BY p.Sku ASC, p.fecha_vencimiento ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($productos as &$prod) {
            $prod['posicion_asignada'] = combinarPosicionesAsignadas($prod['posiciones_bodega'], $prod['posiciones_tienda']);
        }

        return $productos;
    } catch (PDOException $e) {
        error_log("Error en obtenerProductosConUbicacion: " . $e->getMessage());
        return [];
    }
}

// Une las posiciones de bodega y tienda de un producto en un solo texto: "AM1N1A1-Bodega, Piso1-Tienda"
function combinarPosicionesAsignadas($posicionesBodega, $posicionesTienda) {
    $partes = array_filter([$posicionesBodega, $posicionesTienda]);
    return !empty($partes) ? implode(', ', $partes) : '';
}

// Versión ligera (solo id => posición asignada) para refrescar la columna en tiempo real vía AJAX
function obtenerPosicionesAsignadasPorProducto($pdo) {
    try {
        $sql = "SELECT
                    p.id,
                    (
                        SELECT GROUP_CONCAT(DISTINCT CONCAT(pos.ubicacion, '-Bodega') SEPARATOR ', ')
                        FROM detalle_posiciones dp
                        JOIN posiciones pos ON dp.id_posicion = pos.id_posicion
                        WHERE dp.sku_producto = p.Sku
                          AND dp.fecha_vencimiento <=> p.fecha_vencimiento
                    ) AS posiciones_bodega,
                    (
                        SELECT GROUP_CONCAT(DISTINCT CONCAT(pt.ubicacion, '-Tienda') SEPARATOR ', ')
                        FROM detalle_posiciones_tienda dpt
                        JOIN posiciones_tienda pt ON dpt.id_posicion = pt.id_posicion
                        WHERE dpt.sku_producto = p.Sku
                          AND dpt.fecha_vencimiento <=> p.fecha_vencimiento
                    ) AS posiciones_tienda
                FROM productos p";

        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $resultado = [];
        foreach ($filas as $fila) {
            $resultado[$fila['id']] = combinarPosicionesAsignadas($fila['posiciones_bodega'], $fila['posiciones_tienda']);
        }
        return $resultado;
    } catch (PDOException $e) {
        error_log("Error en obtenerPosicionesAsignadasPorProducto: " . $e->getMessage());
        return [];
    }
}

// Obtener un producto por su ID único
function obtenerProductoPorId($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM productos WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al consultar el producto por ID: " . $e->getMessage());
        return false;
    }
}

// Crear un nuevo producto (Permite SKUs repetidos)
function crearProducto($pdo, $sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto) {
    try {
        $sql = "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto) 
                VALUES (:sku, :nombre_producto, :lote, :fecha_vencimiento, :estado, :cont_neto)";
        $stmt = $pdo->prepare($sql);
        
        $exito = $stmt->execute([
            ':sku'              => $sku,
            ':nombre_producto'  => $nombre_producto,
            ':lote'             => !empty($lote) ? $lote : null,
            ':fecha_vencimiento'=> !empty($fecha_vencimiento) ? $fecha_vencimiento : null,
            ':estado'           => $estado,
            ':cont_neto'        => !empty($cont_neto) ? $cont_neto : null
        ]);

        if (!$exito) {
            $error = $stmt->errorInfo();
            error_log("Error SQL al crear producto [SKU: $sku]: " . ($error[2] ?? 'Error desconocido'));
        }

        return $exito;
    } catch (PDOException $e) {
        error_log("Excepción al crear el producto [SKU: $sku]: " . $e->getMessage());
        return false;
    }
}

// Actualizar un producto existente utilizando su ID único
function actualizarProducto($pdo, $id, $sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto) {
    try {
        $sql = "UPDATE productos 
                SET Sku = :sku,
                    nombre_producto = :nombre_producto, 
                    lote = :lote, 
                    fecha_vencimiento = :fecha_vencimiento, 
                    estado = :estado, 
                    cont_neto = :cont_neto 
                WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        
        $exito = $stmt->execute([
            ':id'               => $id,
            ':sku'              => $sku,
            ':nombre_producto'  => $nombre_producto,
            ':lote'             => !empty($lote) ? $lote : null,
            ':fecha_vencimiento'=> !empty($fecha_vencimiento) ? $fecha_vencimiento : null,
            ':estado'           => $estado,
            ':cont_neto'        => !empty($cont_neto) ? $cont_neto : null
        ]);

        if (!$exito) {
            $error = $stmt->errorInfo();
            error_log("Error SQL al actualizar producto [ID: $id]: " . ($error[2] ?? 'Error desconocido'));
        }

        return $exito;
    } catch (PDOException $e) {
        error_log("Excepción al actualizar el producto [ID: $id]: " . $e->getMessage());
        return false;
    }
}

// Eliminar un producto específico por su ID
function eliminarProducto($pdo, $id) {
    try {
        $stmt = $pdo->prepare("DELETE FROM productos WHERE id = :id");
        $exito = $stmt->execute([':id' => $id]);

        if (!$exito) {
            $error = $stmt->errorInfo();
            error_log("Error SQL al eliminar producto [ID: $id]: " . ($error[2] ?? 'Error desconocido'));
        }

        return $exito;
    } catch (PDOException $e) {
        error_log("Excepción al eliminar el producto [ID: $id]: " . $e->getMessage());
        return false;
    }
}