<?php
// scripts/migrar_id_producto.php
// Script de UNA SOLA VEZ para poblar la columna detalle_posiciones.id_producto (y su equivalente
// detalle_posiciones_tienda.id_producto, agregada en esta misma pasada) que hasta ahora existía
// pero nunca se usaba. Antes de esto, el vínculo entre `productos` y las posiciones era un match
// "suave" por sku_producto + fecha_vencimiento — si un mismo producto estaba en varias posiciones,
// todas compartían la MISMA fila de `productos`, y editar/eliminar una afectaba a todas por igual.
//
// Esta migración usa esa misma lógica de match suave POR ÚLTIMA VEZ, para:
//   - Enlazar directo la primera fila de detalle que coincide con cada producto (UPDATE id_producto).
//   - Duplicar la fila de `productos` para cada coincidencia ADICIONAL (para que cada posición
//     tenga su propia fila, editable/eliminable de forma independiente), usando el lote/fecha de
//     esa fila de detalle específica (no los de `productos`, por si alguna vez llegaran a diferir).
//   - Dejar sin enlazar (id_producto NULL) las filas de detalle que hoy no coinciden con ningún
//     producto — mismo comportamiento invisible que ya tienen en Administrar Productos.
//
// NO se accede por navegador (scripts/ está bloqueada por .htaccess); se ejecuta con el binario de PHP:
//   C:\xampp\php\php.exe scripts\migrar_id_producto.php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

function migrarTabla(PDO $pdo, string $tablaDetalle): array {
    $resumen = ['enlazadas' => 0, 'duplicadas' => 0, 'sin_coincidencia' => 0];

    $productos = $pdo->query("SELECT id, Sku, nombre_producto, estado, cont_neto, fecha_vencimiento FROM productos ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

    $stmtBuscarDetalle = $pdo->prepare(
        "SELECT id, lote, fecha_vencimiento FROM {$tablaDetalle}
         WHERE sku_producto = :sku AND fecha_vencimiento <=> :fecha AND id_producto IS NULL
         ORDER BY id ASC"
    );
    $stmtEnlazar = $pdo->prepare("UPDATE {$tablaDetalle} SET id_producto = :id_producto WHERE id = :id_detalle");
    $stmtDuplicarProducto = $pdo->prepare(
        "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto)
         VALUES (:sku, :nombre, :lote, :fecha, :estado, :cont_neto)"
    );

    foreach ($productos as $prod) {
        $stmtBuscarDetalle->execute([':sku' => $prod['Sku'], ':fecha' => $prod['fecha_vencimiento']]);
        $filasDetalle = $stmtBuscarDetalle->fetchAll(PDO::FETCH_ASSOC);

        foreach ($filasDetalle as $i => $fila) {
            if ($i === 0) {
                // Primera coincidencia: se enlaza directo a la fila de producto existente
                $stmtEnlazar->execute([':id_producto' => $prod['id'], ':id_detalle' => $fila['id']]);
                $resumen['enlazadas']++;
            } else {
                // Coincidencias adicionales: cada una necesita su propia fila de producto
                $stmtDuplicarProducto->execute([
                    ':sku'       => $prod['Sku'],
                    ':nombre'    => $prod['nombre_producto'],
                    ':lote'      => $fila['lote'],
                    ':fecha'     => $fila['fecha_vencimiento'],
                    ':estado'    => $prod['estado'],
                    ':cont_neto' => $prod['cont_neto'],
                ]);
                $idNuevo = (int) $pdo->lastInsertId();
                $stmtEnlazar->execute([':id_producto' => $idNuevo, ':id_detalle' => $fila['id']]);
                $resumen['duplicadas']++;
            }
        }
    }

    $sinCoincidencia = $pdo->query("SELECT COUNT(*) FROM {$tablaDetalle} WHERE id_producto IS NULL")->fetchColumn();
    $resumen['sin_coincidencia'] = (int) $sinCoincidencia;

    return $resumen;
}

try {
    $pdo->beginTransaction();

    $resumenBodega = migrarTabla($pdo, 'detalle_posiciones');
    $resumenTienda = migrarTabla($pdo, 'detalle_posiciones_tienda');

    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Error durante la migración, se revirtió todo: " . $e->getMessage() . "\n");
    exit(1);
}

echo "Migración completa.\n";
echo "Bodega (detalle_posiciones):\n";
echo "  Enlazadas directo: {$resumenBodega['enlazadas']}\n";
echo "  Duplicadas:        {$resumenBodega['duplicadas']}\n";
echo "  Sin coincidencia:  {$resumenBodega['sin_coincidencia']}\n";
echo "Tienda (detalle_posiciones_tienda):\n";
echo "  Enlazadas directo: {$resumenTienda['enlazadas']}\n";
echo "  Duplicadas:        {$resumenTienda['duplicadas']}\n";
echo "  Sin coincidencia:  {$resumenTienda['sin_coincidencia']}\n";
