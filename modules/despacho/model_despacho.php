<?php
require_once __DIR__ . '/../../config/config.php';

/**
 * Modelo para la gestión de Despacho (traslados semanales y disponibilidad de stock de origen)
 */

// Crear un nuevo lote (una carga semanal de Excel) y devolver su ID
function crearLoteDespacho($pdo, $semana, $nombreArchivo, $idUsuario) {
    try {
        $sql = "INSERT INTO despacho_lotes (semana, nombre_archivo, id_usuario_importa)
                VALUES (:semana, :nombre_archivo, :id_usuario)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':semana'         => $semana,
            ':nombre_archivo' => $nombreArchivo,
            ':id_usuario'     => $idUsuario,
        ]);
        return (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log("Error al crear lote de despacho: " . $e->getMessage());
        return false;
    }
}

// Inserción masiva de traslados (filas de la hoja "Maestra") para un lote dado
function insertarTrasladosDespacho($pdo, $idLote, array $traslados) {
    if (empty($traslados)) {
        return 0;
    }
    try {
        $sql = "INSERT INTO despacho_traslados
                    (id_lote, hub, centro, descripcion_centro, sku, texto_breve,
                     programado_cajas, confirmado_cajas, confirmado_pallets, confirmado_kg,
                     confirmado_m3, confirmado_pzas, cobertura_dias, vehiculo, dia, observacion)
                VALUES
                    (:id_lote, :hub, :centro, :descripcion_centro, :sku, :texto_breve,
                     :programado_cajas, :confirmado_cajas, :confirmado_pallets, :confirmado_kg,
                     :confirmado_m3, :confirmado_pzas, :cobertura_dias, :vehiculo, :dia, :observacion)";
        $stmt = $pdo->prepare($sql);

        $insertados = 0;
        foreach ($traslados as $t) {
            $stmt->execute([
                ':id_lote'            => $idLote,
                ':hub'                => $t['hub'],
                ':centro'             => $t['centro'],
                ':descripcion_centro' => $t['descripcion_centro'],
                ':sku'                => $t['sku'],
                ':texto_breve'        => $t['texto_breve'],
                ':programado_cajas'   => $t['programado_cajas'],
                ':confirmado_cajas'   => $t['confirmado_cajas'],
                ':confirmado_pallets' => $t['confirmado_pallets'],
                ':confirmado_kg'      => $t['confirmado_kg'],
                ':confirmado_m3'      => $t['confirmado_m3'],
                ':confirmado_pzas'    => $t['confirmado_pzas'],
                ':cobertura_dias'     => $t['cobertura_dias'],
                ':vehiculo'           => $t['vehiculo'],
                ':dia'                => $t['dia'],
                ':observacion'        => $t['observacion'],
            ]);
            $insertados++;
        }
        return $insertados;
    } catch (PDOException $e) {
        error_log("Error al insertar traslados de despacho: " . $e->getMessage());
        return false;
    }
}

// Inserción masiva del stock de origen (hoja "0300") para un lote dado
function insertarStockOrigenDespacho($pdo, $idLote, array $stock) {
    if (empty($stock)) {
        return 0;
    }
    try {
        $sql = "INSERT INTO despacho_stock_origen (id_lote, sku, cantidad_disponible)
                VALUES (:id_lote, :sku, :cantidad_disponible)";
        $stmt = $pdo->prepare($sql);

        $insertados = 0;
        foreach ($stock as $s) {
            $stmt->execute([
                ':id_lote'             => $idLote,
                ':sku'                 => $s['sku'],
                ':cantidad_disponible' => $s['cantidad_disponible'],
            ]);
            $insertados++;
        }
        return $insertados;
    } catch (PDOException $e) {
        error_log("Error al insertar stock de origen de despacho: " . $e->getMessage());
        return false;
    }
}

// Listado de lotes (semanas) importados, más reciente primero
function obtenerLotesDespacho($pdo) {
    try {
        $sql = "SELECT dl.*, u.nombre_usuario AS usuario_importa,
                       (SELECT COUNT(*) FROM despacho_traslados dt WHERE dt.id_lote = dl.id_lote) AS total_traslados
                FROM despacho_lotes dl
                LEFT JOIN usuarios u ON dl.id_usuario_importa = u.id_usuario
                ORDER BY dl.fecha_importacion DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al obtener lotes de despacho: " . $e->getMessage());
        return [];
    }
}

function obtenerLoteDespachoPorId($pdo, $idLote) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM despacho_lotes WHERE id_lote = :id_lote LIMIT 1");
        $stmt->execute([':id_lote' => $idLote]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al obtener lote de despacho por ID: " . $e->getMessage());
        return false;
    }
}

// Traslados de un lote, para la pestaña "Traslados"
function obtenerTrasladosDespacho($pdo, $idLote) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM despacho_traslados WHERE id_lote = :id_lote ORDER BY hub, descripcion_centro, sku");
        $stmt->execute([':id_lote' => $idLote]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al obtener traslados de despacho: " . $e->getMessage());
        return [];
    }
}

// Disponibilidad por SKU: total de piezas confirmadas en el lote (todos los HUB/días) vs stock de origen
// Simplificación del MVP: no filtra por día/HUB (eso queda para la futura programación de vehículos)
function obtenerDisponibilidadDespacho($pdo, $idLote) {
    try {
        $sql = "SELECT
                    req.sku,
                    req.texto_breve,
                    req.requerido_pzas,
                    COALESCE(s.cantidad_disponible, 0) AS disponible,
                    COALESCE(s.cantidad_disponible, 0) - req.requerido_pzas AS diferencia
                FROM (
                    SELECT sku, MAX(texto_breve) AS texto_breve, SUM(confirmado_pzas) AS requerido_pzas
                    FROM despacho_traslados
                    WHERE id_lote = :id_lote
                    GROUP BY sku
                ) req
                LEFT JOIN despacho_stock_origen s ON s.sku = req.sku AND s.id_lote = :id_lote2
                ORDER BY diferencia ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id_lote' => $idLote, ':id_lote2' => $idLote]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al obtener disponibilidad de despacho: " . $e->getMessage());
        return [];
    }
}

// Elimina un lote completo (cascada borra traslados y stock asociados)
function eliminarLoteDespacho($pdo, $idLote) {
    try {
        $stmt = $pdo->prepare("DELETE FROM despacho_lotes WHERE id_lote = :id_lote");
        return $stmt->execute([':id_lote' => $idLote]);
    } catch (PDOException $e) {
        error_log("Error al eliminar lote de despacho: " . $e->getMessage());
        return false;
    }
}
