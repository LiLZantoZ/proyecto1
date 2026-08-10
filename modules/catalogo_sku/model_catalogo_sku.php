<?php
require_once __DIR__ . '/../../config/config.php';

/**
 * Modelo para la gestión del Catálogo de SKU (modules/catalogo_sku)
 */

// Obtener todos los SKU del catálogo, más reciente primero por nombre
function obtenerCatalogoSku($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM catalogo_sku ORDER BY sku ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerCatalogoSku: " . $e->getMessage());
        return [];
    }
}

function obtenerSkuPorCodigo($pdo, $sku) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM catalogo_sku WHERE sku = :sku LIMIT 1");
        $stmt->execute([':sku' => $sku]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al consultar el SKU por código: " . $e->getMessage());
        return false;
    }
}

// Crear un nuevo SKU en el catálogo (sku, nombre y contenido neto).
// Devuelve true en éxito, false en error de BD, o 'duplicado' si el SKU ya existe.
function crearSku($pdo, $sku, $nombreProducto, $contNeto) {
    if (obtenerSkuPorCodigo($pdo, $sku)) {
        return 'duplicado';
    }
    try {
        $sql = "INSERT INTO catalogo_sku (sku, nombre_producto, cont_neto)
                VALUES (:sku, :nombre_producto, :cont_neto)";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':sku'             => $sku,
            ':nombre_producto' => $nombreProducto,
            ':cont_neto'       => !empty($contNeto) ? $contNeto : null,
        ]);
    } catch (PDOException $e) {
        error_log("Excepción al crear el SKU [SKU: $sku]: " . $e->getMessage());
        return false;
    }
}

// Actualizar los datos de un SKU existente (el sku en sí, al ser la clave primaria, no se
// puede cambiar desde aquí — solo se editan sus datos: nombre, contenido neto y empaque).
function actualizarSku($pdo, $sku, $nombreProducto, $contNeto, $unidadesPorCaja, $cajasPorEstiba, $unidadesPorEstiba) {
    try {
        $sql = "UPDATE catalogo_sku
                SET nombre_producto = :nombre_producto,
                    cont_neto = :cont_neto,
                    unidades_por_caja = :unidades_por_caja,
                    cajas_por_estiba = :cajas_por_estiba,
                    unidades_por_estiba = :unidades_por_estiba
                WHERE sku = :sku";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':sku'                 => $sku,
            ':nombre_producto'     => $nombreProducto,
            ':cont_neto'           => !empty($contNeto) ? $contNeto : null,
            ':unidades_por_caja'   => $unidadesPorCaja !== '' ? $unidadesPorCaja : null,
            ':cajas_por_estiba'    => $cajasPorEstiba !== '' ? $cajasPorEstiba : null,
            ':unidades_por_estiba' => $unidadesPorEstiba !== '' ? $unidadesPorEstiba : null,
        ]);
    } catch (PDOException $e) {
        error_log("Excepción al actualizar el SKU [SKU: $sku]: " . $e->getMessage());
        return false;
    }
}

// Inserción/actualización masiva desde el Excel maestro de materiales. Actualiza nombre y
// datos de empaque para los SKU que ya existían; NUNCA toca cont_neto (el Excel no lo trae,
// así que no debe borrar lo que se haya cargado a mano con crearSku()).
function importarCatalogoSku($pdo, array $filas) {
    if (empty($filas)) {
        return 0;
    }
    try {
        $sql = "INSERT INTO catalogo_sku (sku, nombre_producto, unidades_por_caja, cajas_por_estiba, unidades_por_estiba)
                VALUES (:sku, :nombre_producto, :unidades_por_caja, :cajas_por_estiba, :unidades_por_estiba)
                ON DUPLICATE KEY UPDATE
                    nombre_producto = VALUES(nombre_producto),
                    unidades_por_caja = VALUES(unidades_por_caja),
                    cajas_por_estiba = VALUES(cajas_por_estiba),
                    unidades_por_estiba = VALUES(unidades_por_estiba)";
        $stmt = $pdo->prepare($sql);

        $procesados = 0;
        foreach ($filas as $f) {
            $stmt->execute([
                ':sku'                 => $f['sku'],
                ':nombre_producto'     => $f['nombre_producto'],
                ':unidades_por_caja'   => $f['unidades_por_caja'],
                ':cajas_por_estiba'    => $f['cajas_por_estiba'],
                ':unidades_por_estiba' => $f['unidades_por_estiba'],
            ]);
            $procesados++;
        }
        return $procesados;
    } catch (PDOException $e) {
        error_log("Error al importar el catálogo de SKU: " . $e->getMessage());
        return false;
    }
}
