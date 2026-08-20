<?php
// scripts/consolidar_productos_libres.php
// Arrastre histórico del cambio del 2026-08-19: hasta esa fecha, ubicar una estiba SIEMPRE creaba
// una fila nueva en `productos`, aunque alguien ya hubiera dado de alta ese mismo producto a mano
// en Administrar Productos. Resultado: la fila creada a mano se quedaba en "Libre" para siempre y
// al lado aparecían copias con la ubicación.
//
// Desde ese cambio, agregarProductos() reutiliza la fila libre si existe (ver
// buscarProductoLibreParaUbicar() en model_posiciones.php), así que esto es solo para lo viejo.
//
// Qué hace con cada fila "Libre" que tenga una copia del MISMO producto (SKU + lote + vencimiento)
// ya ubicada:
//   1. Reapunta UNA de esas ubicaciones a la fila libre (la creada a mano, que es la que conserva
//      `origen` y por lo tanto la que aparece en la bandeja de Productos Nuevos del Notificador).
//   2. Borra la fila duplicada que quedó sin uso.
// El kardex NO se toca: `movimientos` referencia el SKU, no el id de la fila de producto.
//
// Por defecto solo SIMULA. Para aplicar de verdad:
//   C:\xampp\php\php.exe scripts\consolidar_productos_libres.php --aplicar

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

$aplicar = in_array('--aplicar', $argv, true);

// Filas sin ubicar que tienen al menos una copia del mismo producto ya ubicada.
$sql = "SELECT p.id, p.Sku, p.lote, p.fecha_vencimiento, p.origen
        FROM productos p
        WHERE NOT EXISTS (SELECT 1 FROM detalle_posiciones dp WHERE dp.id_producto = p.id)
          AND NOT EXISTS (SELECT 1 FROM detalle_posiciones_tienda dpt WHERE dpt.id_producto = p.id)
          AND EXISTS (
                SELECT 1 FROM productos p2
                JOIN detalle_posiciones dp2 ON dp2.id_producto = p2.id
                WHERE p2.Sku = p.Sku
                  AND TRIM(p2.lote) <=> TRIM(p.lote)
                  AND p2.fecha_vencimiento <=> p.fecha_vencimiento
          )
        ORDER BY p.Sku, p.id";

$libres = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

if (!$libres) {
    echo "No hay filas 'Libre' duplicadas. Nada que consolidar.\n";
    exit(0);
}

echo $aplicar ? "APLICANDO CAMBIOS\n\n" : "SIMULACIÓN (no se modifica nada; usa --aplicar para ejecutarlo)\n\n";

$stmtCopia = $pdo->prepare(
    "SELECT p2.id AS id_producto, dp2.id_posicion, pos.ubicacion
     FROM productos p2
     JOIN detalle_posiciones dp2 ON dp2.id_producto = p2.id
     JOIN posiciones pos ON pos.id_posicion = dp2.id_posicion
     WHERE p2.Sku = :sku
       AND TRIM(p2.lote) <=> TRIM(:lote)
       AND p2.fecha_vencimiento <=> :fecha
     ORDER BY p2.id ASC
     LIMIT 1"
);

$consolidadas = 0;

foreach ($libres as $libre) {
    $stmtCopia->execute([
        ':sku'   => $libre['Sku'],
        ':lote'  => $libre['lote'],
        ':fecha' => $libre['fecha_vencimiento'],
    ]);
    $copia = $stmtCopia->fetch(PDO::FETCH_ASSOC);
    if (!$copia) {
        continue;
    }

    printf(
        "SKU %s (lote %s, vence %s)\n  fila libre id=%s (origen=%s)\n  toma la ubicación %s, que hoy tiene la fila duplicada id=%s\n  -> se borra la fila id=%s\n\n",
        $libre['Sku'], $libre['lote'], $libre['fecha_vencimiento'],
        $libre['id'], var_export($libre['origen'], true),
        $copia['ubicacion'], $copia['id_producto'], $copia['id_producto']
    );

    if ($aplicar) {
        try {
            $pdo->beginTransaction();

            $pdo->prepare("UPDATE detalle_posiciones SET id_producto = :nuevo WHERE id_producto = :viejo")
                ->execute([':nuevo' => $libre['id'], ':viejo' => $copia['id_producto']]);

            $pdo->prepare("DELETE FROM productos WHERE id = :id")
                ->execute([':id' => $copia['id_producto']]);

            $pdo->commit();
            $consolidadas++;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            fwrite(STDERR, "  ERROR al consolidar el SKU {$libre['Sku']}: " . $e->getMessage() . "\n");
        }
    }
}

echo $aplicar
    ? "Listo: {$consolidadas} fila(s) consolidada(s).\n"
    : "Se consolidarían " . count($libres) . " fila(s). Volvé a correrlo con --aplicar para hacerlo.\n";
