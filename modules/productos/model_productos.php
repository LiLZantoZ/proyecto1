<?php

// Estados posibles de un producto. Es la UNICA fuente de verdad: la usan los <select> de
// Agregar/Editar y la validacion del controlador.
//
// OJO (bug corregido 2026-08-15): antes el formulario de AGREGAR guardaba valores internos
// distintos a la etiqueta que mostraba ('Liberado' guardaba 'Disponible', 'Bloqueado'
// guardaba 'Agotado', 'En Control De Calidad' guardaba 'Reservado') mientras que el de
// EDITAR guardaba la etiqueta tal cual. La misma opcion visible terminaba guardando dos
// valores distintos segun por donde se pasara. Ahora el valor guardado ES la etiqueta.
function obtenerEstadosProducto() {
    return ['Disponible', 'Bloqueado', 'En Control De Calidad', 'Defectuoso'];
}

require_once __DIR__ . '/../../config/config.php';

/**
 * Modelo para la gestión de Productos en la Base de Datos
 */

// Obtener todos los productos junto con su ubicación asignada, tanto en Bodega como en Tienda.
// Desde que detalle_posiciones/detalle_posiciones_tienda tienen id_producto (FK real a
// productos.id, ver migración en scripts/migrar_id_producto.php), cada fila de posición está
// enlazada a UNA fila de producto específica y sin ambigüedad — así que esto ya es un JOIN
// normal, no hace falta armar el cruce a mano en PHP. Un producto asignado a varias posiciones
// tiene, literalmente, una fila de `productos` por posición (cada una editable/eliminable por
// separado); un producto sin ninguna fila de detalle enlazada aparece una vez como "Libre".
function obtenerProductosConUbicacion($pdo) {
    try {
        // DATEDIFF(fecha_vencimiento, CURDATE()) = días de vida útil que le quedan al producto
        // (negativo si ya venció) — se calcula una sola vez acá para que el semáforo de la vista
        // y el refresco por AJAX (accion=posiciones_asignadas) usen siempre el mismo número.
        $sql = "SELECT p.*, CONCAT(pos.ubicacion, '-Bodega') AS posicion_texto, DATEDIFF(p.fecha_vencimiento, CURDATE()) AS dias_restantes
                FROM detalle_posiciones dp
                JOIN productos p ON dp.id_producto = p.id
                JOIN posiciones pos ON dp.id_posicion = pos.id_posicion

                UNION ALL

                SELECT p.*, CONCAT(pt.ubicacion, '-Tienda') AS posicion_texto, DATEDIFF(p.fecha_vencimiento, CURDATE()) AS dias_restantes
                FROM detalle_posiciones_tienda dpt
                JOIN productos p ON dpt.id_producto = p.id
                JOIN posiciones_tienda pt ON dpt.id_posicion = pt.id_posicion

                UNION ALL

                SELECT p.*, '' AS posicion_texto, DATEDIFF(p.fecha_vencimiento, CURDATE()) AS dias_restantes
                FROM productos p
                WHERE p.id NOT IN (SELECT id_producto FROM detalle_posiciones WHERE id_producto IS NOT NULL)
                  AND p.id NOT IN (SELECT id_producto FROM detalle_posiciones_tienda WHERE id_producto IS NOT NULL)

                ORDER BY (fecha_vencimiento IS NULL) ASC, fecha_vencimiento ASC, Sku ASC";

        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerProductosConUbicacion: " . $e->getMessage());
        return [];
    }
}

// Semáforo de vencimiento para la tabla de Administrar Productos, a partir de los días de vida
// útil que le quedan al producto (ver dias_restantes en obtenerProductosConUbicacion). Rangos
// pedidos explícitamente por el usuario: rojo = ya vencido; amarillo = de 6 meses a 1 año de
// vida útil (182 a 365 días, aproximando el mes a 30.4 días); verde = cualquier otro caso que
// no esté vencido (incluye tanto "todavía falta más de un año" como "falta menos de 6 meses" —
// así lo pidió el usuario, no es un descuido). Sin fecha_vencimiento no hay semáforo (null).
function clasificarSemaforoVencimiento($diasRestantes) {
    if ($diasRestantes === null) {
        return null;
    }
    if ($diasRestantes < 0) {
        return 'rojo';
    }
    if ($diasRestantes >= 182 && $diasRestantes <= 365) {
        return 'amarillo';
    }
    return 'verde';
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
        // `origen` marca que el alta se hizo a mano desde Administrar Productos. Las otras dos
        // pantallas que insertan en `productos` (agregar estiba en Posiciones y en Tienda) lo dejan
        // en NULL, y así la bandeja "Productos Nuevos" del Notificador puede excluirlas: a ese rol
        // no le compete nada de Posiciones, por lo que una estiba nueva no es trabajo suyo.
        $sql = "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto, origen) 
                VALUES (:sku, :nombre_producto, :lote, :fecha_vencimiento, :estado, :cont_neto, 'administrar_productos')";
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

// Actualizar un producto existente utilizando su ID único. Cada fila de producto está enlazada
// (a lo sumo) a UNA fila de detalle de posición por id_producto (FK real), así que la
// propagación de sku/lote/fecha hacia esa fila es exacta — no puede tocar por error la fila de
// otra posición que comparta el mismo SKU (como sí podía pasar antes, cuando el emparejamiento
// era por sku_producto + fecha_vencimiento).
function actualizarProducto($pdo, $id, $sku, $nombre_producto, $lote, $fecha_vencimiento, $estado, $cont_neto) {
    try {
        $fecha_vencimiento = !empty($fecha_vencimiento) ? $fecha_vencimiento : null;
        $lote = !empty($lote) ? $lote : null;

        $pdo->beginTransaction();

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
            ':lote'             => $lote,
            ':fecha_vencimiento'=> $fecha_vencimiento,
            ':estado'           => $estado,
            ':cont_neto'        => !empty($cont_neto) ? $cont_neto : null
        ]);

        if (!$exito) {
            $error = $stmt->errorInfo();
            error_log("Error SQL al actualizar producto [ID: $id]: " . ($error[2] ?? 'Error desconocido'));
            $pdo->rollBack();
            return false;
        }

        foreach (['detalle_posiciones', 'detalle_posiciones_tienda'] as $tablaDetalle) {
            $sqlSync = "UPDATE {$tablaDetalle}
                        SET sku_producto = :sku_nuevo, lote = :lote_nuevo, fecha_vencimiento = :fecha_nueva
                        WHERE id_producto = :id_producto";
            $stmtSync = $pdo->prepare($sqlSync);
            $stmtSync->execute([
                ':sku_nuevo'   => $sku,
                ':lote_nuevo'  => $lote,
                ':fecha_nueva' => $fecha_vencimiento,
                ':id_producto' => $id,
            ]);
        }

        $pdo->commit();
        return true;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Excepción al actualizar el producto [ID: $id]: " . $e->getMessage());
        return false;
    }
}

// Eliminar un producto específico por su ID. Antes de borrarlo, libera la posición (Bodega o
// Tienda) que lo tuviera asignado — a lo sumo una de cada, por id_producto (FK real, ver
// obtenerProductosConUbicacion). Como cada fila de producto es propia de una sola posición desde
// la migración a id_producto, esto ya no afecta a ninguna otra posición que comparta el mismo SKU.
// El historial de Kardex (tabla `movimientos`) no se toca ni se bloquea por esto: la columna
// movimientos.id_producto guarda el SKU como dato histórico (no una fila puntual de productos),
// y desde que se quitó su FK contra productos(Sku) puede seguir apuntando a un SKU aunque ya no
// quede ninguna fila de producto con ese SKU en el catálogo — obtenerKardexPorSku() no depende de
// que esa fila siga existiendo (resuelve el nombre del producto vía catalogo_sku).
function eliminarProducto($pdo, $id) {
    try {
        $pdo->beginTransaction();

        $pdo->prepare("DELETE FROM detalle_posiciones WHERE id_producto = :id")->execute([':id' => $id]);
        $pdo->prepare("DELETE FROM detalle_posiciones_tienda WHERE id_producto = :id")->execute([':id' => $id]);

        $stmt = $pdo->prepare("DELETE FROM productos WHERE id = :id");
        $exito = $stmt->execute([':id' => $id]);

        if (!$exito) {
            $error = $stmt->errorInfo();
            error_log("Error SQL al eliminar producto [ID: $id]: " . ($error[2] ?? 'Error desconocido'));
            $pdo->rollBack();
            return false;
        }

        $pdo->commit();
        return true;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Excepción al eliminar el producto [ID: $id]: " . $e->getMessage());
        return false;
    }
}