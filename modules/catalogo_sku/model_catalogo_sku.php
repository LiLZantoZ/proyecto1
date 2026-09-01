<?php
require_once __DIR__ . '/../../config/config.php';

/**
 * Modelo para la gestión del Catálogo de SKU (modules/catalogo_sku)
 */

// Cuántos SKU tiene el catálogo de cada marca. La usa la galería del portafolio para que las
// tarjetas de marca no sean solo una decoración: dicen cuánto hay cargado de cada una.
//
// Se devuelve indexado en MAYÚSCULAS porque la columna trae la misma marca escrita de varias
// formas ('BARY', 'Hatsu', 'Doña Guayaba'), y quien consulta no tiene por qué adivinar cuál.
function conteoSkuPorMarca($pdo) {
    try {
        $stmt = $pdo->query(
            "SELECT marca, COUNT(*) AS total
             FROM catalogo_sku
             WHERE NULLIF(TRIM(marca), '') IS NOT NULL
             GROUP BY marca"
        );
        $conteo = [];
        foreach ($stmt as $fila) {
            $clave = mb_strtoupper(trim($fila['marca']), 'UTF-8');
            $conteo[$clave] = ($conteo[$clave] ?? 0) + (int) $fila['total'];
        }
        return $conteo;
    } catch (PDOException $e) {
        error_log('Error en conteoSkuPorMarca: ' . $e->getMessage());
        return [];
    }
}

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

// Página del catálogo con búsqueda server-side (483+ filas reales — antes se cargaban todas
// de una vez y el buscador solo filtraba lo ya cargado en el HTML del modal)
function obtenerCatalogoSkuPaginado($pdo, $busqueda, $pagina, $porPagina = 50) {
    $pagina = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset = ($pagina - 1) * $porPagina;

    // Placeholders distintos por columna: con PDO::ATTR_EMULATE_PREPARES=false, MySQL no
    // permite reutilizar el mismo parámetro con nombre varias veces (SQLSTATE[HY093]).
    $condicionBusqueda = '';
    $params = [];
    if (!empty($busqueda)) {
        $condicionBusqueda = "WHERE (sku LIKE :b1 OR nombre_producto LIKE :b2)";
        $comodin = '%' . $busqueda . '%';
        $params = [':b1' => $comodin, ':b2' => $comodin];
    }

    try {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM catalogo_sku {$condicionBusqueda}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT * FROM catalogo_sku {$condicionBusqueda} ORDER BY sku ASC LIMIT {$porPagina} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'filas' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (PDOException $e) {
        error_log("Error en obtenerCatalogoSkuPaginado: " . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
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
function actualizarSku($pdo, $sku, $nombreProducto, $contNeto, $unidadesPorCaja, $cajasPorEstiba, $unidadesPorEstiba, $negocio = null, $marca = null) {
    try {
        $sql = "UPDATE catalogo_sku
                SET nombre_producto = :nombre_producto,
                    cont_neto = :cont_neto,
                    unidades_por_caja = :unidades_por_caja,
                    cajas_por_estiba = :cajas_por_estiba,
                    unidades_por_estiba = :unidades_por_estiba,
                    negocio = :negocio,
                    marca = :marca
                WHERE sku = :sku";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':sku'                 => $sku,
            ':nombre_producto'     => $nombreProducto,
            ':cont_neto'           => !empty($contNeto) ? $contNeto : null,
            ':unidades_por_caja'   => $unidadesPorCaja !== '' ? $unidadesPorCaja : null,
            ':cajas_por_estiba'    => $cajasPorEstiba !== '' ? $cajasPorEstiba : null,
            ':unidades_por_estiba' => $unidadesPorEstiba !== '' ? $unidadesPorEstiba : null,
            ':negocio'             => !empty($negocio) ? $negocio : null,
            ':marca'               => !empty($marca) ? $marca : null,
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
