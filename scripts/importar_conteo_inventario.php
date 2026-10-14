<?php
// scripts/importar_conteo_inventario.php
//
// Carga en las posiciones de bodega el resultado de un conteo físico de inventario, a partir del
// Excel que lo registra (hojas "CONTEO INV" y "BASE").
//
// POR QUÉ UN SCRIPT Y NO LA PANTALLA. "Agregar Estiba" exige lote y fecha de vencimiento, y además
// comprueba el cupo del Formato Conciliador (una estiba solo se ubica si ese producto está
// registrado ahí). Las dos cosas son correctas para la carga del día a día y las dos sobran acá:
// un conteo físico no trae lote ni vencimiento, y no está declarando una entrada a bodega —está
// diciendo qué hay HOY en cada posición. Pasar 4.000 estibas por ese formulario, además, no es una
// opción realista.
//
// QUÉ DICE CADA COLUMNA DEL EXCEL (deducido del archivo real y verificado con la columna PZAS):
//   Pasillo, seccion, UBICACIÓN → identifican la posición; juntos son únicos en `posiciones`.
//   SKU                          → 0 significa POSICIÓN VACÍA. En el archivo real, las 983 filas
//                                  con SKU 0 son exactamente las 983 que tienen todo en cero.
//   Estiba                       → 1 = estiba completa. 0 = no hay estiba entera.
//   Caja                         → cajas sueltas, además de la estiba si la hay.
//   Saldo                        → unidades sueltas (menos de una caja).
//   PZAS                         → total en piezas. Sirve de comprobación: en el archivo real da
//                                  Estiba×unidades_por_estiba + Caja×unidades_por_caja + Saldo.
//
// PARA QUÉ SE USA LA HOJA BASE. No para encontrar SKUs que falten —en el archivo real están los
// 148 en `catalogo_sku`—, sino para COMPLETAR los que están a medias: 148 de ellos tienen el
// código y el nombre pero ni unidades por caja ni cajas por estiba, y sin eso el Formato
// Conciliador no puede convertir cajas a unidades. Nunca pisa un dato ya cargado.
//
// SIMULA POR DEFECTO. Sin --aplicar no escribe nada: imprime exactamente lo que haría. Correrlo
// así primero es la forma de ver el resumen antes de tocar datos reales.
//
//   php scripts/importar_conteo_inventario.php "C:\ruta\al\Libro3.xlsx"
//   php scripts/importar_conteo_inventario.php "C:\ruta\al\Libro3.xlsx" --aplicar

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script se corre desde la línea de comandos.\n");
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$rutaExcel = $argv[1] ?? '';
$aplicar   = in_array('--aplicar', $argv, true);

if ($rutaExcel === '' || !is_file($rutaExcel)) {
    exit("Falta el Excel del conteo.\n  uso: php scripts/importar_conteo_inventario.php <archivo.xlsx> [--aplicar]\n");
}

// Marca con la que quedan los productos que crea esta carga. NO es 'administrar_productos' a
// propósito: ese valor es el que alimenta la bandeja de "Productos Nuevos" del Notificador, y un
// conteo de 4.000 estibas la dejaría inservible.
const ORIGEN_CONTEO = 'conteo_inventario';

echo $aplicar ? "=== APLICANDO CAMBIOS ===\n\n" : "=== SIMULACIÓN (no se escribe nada; agregá --aplicar) ===\n\n";

// =================================================================================================
// 1. Leer el Excel
// =================================================================================================

$libro = IOFactory::load($rutaExcel);

$hojaBase   = null;
$hojaConteo = null;
foreach ($libro->getSheetNames() as $i => $nombre) {
    $limpio = strtoupper(trim($nombre));
    if ($limpio === 'BASE')                      $hojaBase   = $libro->getSheet($i);
    if (strpos($limpio, 'CONTE') === 0)          $hojaConteo = $libro->getSheet($i);
}
if ($hojaConteo === null) exit("El archivo no tiene una hoja de conteo (se busca una que empiece con «CONTE»).\n");
if ($hojaBase === null)   echo "Aviso: el archivo no trae hoja BASE; no se completará el catálogo.\n\n";

// --- BASE: datos de empaque por SKU ---
$base = [];
if ($hojaBase !== null) {
    foreach ($hojaBase->toArray(null, false, false, false) as $i => $fila) {
        if ($i === 0) continue;
        $sku = trim((string) ($fila[0] ?? ''));
        if ($sku === '' || $sku === '0') continue;
        $base[$sku] = [
            'nombre'       => trim((string) ($fila[1] ?? '')),
            'und_caja'     => (int) ($fila[2] ?? 0),
            'cajas_estiba' => (int) ($fila[3] ?? 0),
            'und_estiba'   => (int) ($fila[4] ?? 0),
        ];
    }
}

// --- CONTEO INV: qué hay en cada posición ---
$conteo = [];
$vacias = 0;
$anomalias = [];
foreach ($hojaConteo->toArray(null, false, false, false) as $i => $fila) {
    if ($i === 0) continue;

    $ubicacion = strtoupper(trim((string) ($fila[2] ?? '')));
    if ($ubicacion === '') continue;

    $sku    = trim((string) ($fila[3] ?? ''));
    $estiba = (float) ($fila[5] ?? 0);
    $caja   = (float) ($fila[6] ?? 0);
    $saldo  = (float) ($fila[7] ?? 0);
    $pzas   = (float) ($fila[8] ?? 0);

    // Posición vacía: SKU 0 (o en blanco) y nada contado.
    if (($sku === '' || $sku === '0') && $estiba == 0 && $caja == 0 && $saldo == 0 && $pzas == 0) {
        $vacias++;
        continue;
    }

    // Una posición no puede tener más de una estiba completa. Cuando aparece un número mayor es
    // que se escribió ahí otra cosa —en el archivo real, las CAJAS POR ESTIBA del producto—, así
    // que se corrige a 1 y se deja constancia fila por fila en vez de cargar un dato imposible.
    if ($estiba > 1) {
        $anomalias[] = sprintf('%-10s SKU %-7s Estiba=%g → se carga como 1 estiba + %g cajas (PZAS del archivo: %g)',
            $ubicacion, $sku, $estiba, $caja, $pzas);
        $estiba = 1;
    }

    $conteo[] = [
        'fila'      => $i + 1,
        'pasillo'   => trim((string) ($fila[0] ?? '')),
        'seccion'   => trim((string) ($fila[1] ?? '')),
        'ubicacion' => $ubicacion,
        'sku'       => $sku,
        'estiba'    => $estiba,
        'caja'      => (int) $caja,
        'saldo'     => (int) $saldo,
        'pzas'      => (int) $pzas,
    ];
}

printf("Excel: %d posiciones con mercancía, %d vacías (quedan libres)\n", count($conteo), $vacias);
if ($anomalias) {
    printf("\nFilas corregidas (%d):\n", count($anomalias));
    foreach ($anomalias as $a) echo "  {$a}\n";
}

// =================================================================================================
// 2. Completar el catálogo de SKU con la hoja BASE
// =================================================================================================
// Solo rellena lo que está vacío. Si el catálogo ya tiene un valor, ese manda: puede haberse
// corregido a mano después de que se armó el Excel.

$completarCatalogo = $pdo->prepare(
    "UPDATE catalogo_sku
        SET unidades_por_caja   = COALESCE(NULLIF(unidades_por_caja, 0), :uc),
            cajas_por_estiba    = COALESCE(NULLIF(cajas_por_estiba, 0), :ce),
            unidades_por_estiba = COALESCE(NULLIF(unidades_por_estiba, 0), :ue)
      WHERE sku = :sku
        AND (unidades_por_caja IS NULL OR unidades_por_caja = 0
          OR cajas_por_estiba IS NULL OR cajas_por_estiba = 0
          OR unidades_por_estiba IS NULL OR unidades_por_estiba = 0)"
);

$skusUsados = array_values(array_unique(array_column($conteo, 'sku')));
$catalogo = [];
if ($skusUsados) {
    $marcadores = implode(',', array_fill(0, count($skusUsados), '?'));
    $stmt = $pdo->prepare("SELECT sku, nombre_producto, cont_neto, unidades_por_caja, cajas_por_estiba, unidades_por_estiba
                             FROM catalogo_sku WHERE sku IN ({$marcadores})");
    $stmt->execute($skusUsados);
    foreach ($stmt as $f) $catalogo[trim((string) $f['sku'])] = $f;
}

$sinCatalogo = array_values(array_filter($skusUsados, fn($s) => !isset($catalogo[$s])));
if ($sinCatalogo) {
    echo "\nSKUs del conteo que NO están en el catálogo (" . count($sinCatalogo) . "): "
       . implode(', ', array_slice($sinCatalogo, 0, 30)) . "\n";
    echo "No se pueden cargar sin nombre de producto. Agregalos al catálogo y volvé a correr.\n";
    exit(1);
}

$catalogoCompletados = 0;
foreach ($skusUsados as $sku) {
    $b = $base[$sku] ?? null;
    if ($b === null || ($b['und_caja'] === 0 && $b['cajas_estiba'] === 0)) continue;

    $c = $catalogo[$sku];
    $faltaAlgo = empty($c['unidades_por_caja']) || empty($c['cajas_por_estiba']) || empty($c['unidades_por_estiba']);
    if (!$faltaAlgo) continue;

    if ($aplicar) {
        $completarCatalogo->execute([
            ':uc'  => $b['und_caja'] ?: null,
            ':ce'  => $b['cajas_estiba'] ?: null,
            // Si BASE no trae el total por estiba (pasa en varios), se deduce de los otros dos.
            ':ue'  => $b['und_estiba'] ?: ($b['und_caja'] * $b['cajas_estiba'] ?: null),
            ':sku' => $sku,
        ]);
    }
    $catalogoCompletados++;
}
printf("\nCatálogo: %d SKUs a los que se les completan las unidades/cajas vacías\n", $catalogoCompletados);

// =================================================================================================
// 3. Emparejar cada fila con su posición
// =================================================================================================
// Por ubicación + pasillo + sección, que es la combinación única de la tabla: una misma ubicación
// se repite bajo pasillos distintos (ver el índice uq_ubicacion_pasillo_seccion).

$posiciones = [];
foreach ($pdo->query("SELECT id_posicion, ubicacion, pasillo, seccion_fisica FROM posiciones") as $f) {
    $clave = strtoupper($f['ubicacion']) . '|' . trim((string) $f['pasillo']) . '|' . trim((string) $f['seccion_fisica']);
    $posiciones[$clave] = (int) $f['id_posicion'];
}

$aCargar = [];
$sinPosicion = [];
foreach ($conteo as $fila) {
    $clave = $fila['ubicacion'] . '|' . $fila['pasillo'] . '|' . $fila['seccion'];
    if (!isset($posiciones[$clave])) {
        $sinPosicion[] = sprintf('fila %d: %s (pasillo %s, sección %s)', $fila['fila'], $fila['ubicacion'], $fila['pasillo'], $fila['seccion']);
        continue;
    }
    $fila['id_posicion'] = $posiciones[$clave];
    $aCargar[] = $fila;
}

printf("Posiciones: %d emparejadas, %d sin correspondencia en el software\n", count($aCargar), count($sinPosicion));
foreach (array_slice($sinPosicion, 0, 15) as $s) echo "  {$s}\n";

// =================================================================================================
// 4. Qué se va a reemplazar
// =================================================================================================

$idsDestino = array_column($aCargar, 'id_posicion');
$ocupadasAntes = [];
if ($idsDestino) {
    $marcadores = implode(',', array_fill(0, count($idsDestino), '?'));
    $stmt = $pdo->prepare(
        "SELECT d.id_posicion, d.sku_producto, p.ubicacion
           FROM detalle_posiciones d JOIN posiciones p ON p.id_posicion = d.id_posicion
          WHERE d.id_posicion IN ({$marcadores})"
    );
    $stmt->execute($idsDestino);
    foreach ($stmt as $f) $ocupadasAntes[(int) $f['id_posicion']] = $f;
}
printf("\nPosiciones de destino que ya tenían estiba y se reemplazan: %d\n", count($ocupadasAntes));
foreach (array_slice($ocupadasAntes, 0, 15) as $f) echo "  {$f['ubicacion']}: tenía SKU {$f['sku_producto']}\n";

if (!$aplicar) {
    echo "\n--- fin de la simulación: no se escribió nada ---\n";
    exit(0);
}

// =================================================================================================
// 5. Escribir
// =================================================================================================
// Todo en una transacción: o entra el conteo completo o no entra nada. Una carga a medias sobre
// 4.000 posiciones sería peor que no haberla hecho, porque no habría forma de saber dónde cortó.

$pdo->beginTransaction();
try {
    // 5.1 Limpiar el detalle de las posiciones de destino, y los productos que colgaban de él.
    //     Se borra por `id_producto` (la fila exacta), nunca por SKU: un mismo SKU tiene una fila
    //     de `productos` por estiba, y borrar por SKU se llevaría las de otras posiciones.
    $borrados = 0;
    if ($idsDestino) {
        foreach (array_chunk($idsDestino, 500) as $lote) {
            $marcadores = implode(',', array_fill(0, count($lote), '?'));

            $stmt = $pdo->prepare("SELECT id_producto FROM detalle_posiciones
                                    WHERE id_posicion IN ({$marcadores}) AND id_producto IS NOT NULL");
            $stmt->execute($lote);
            $idsProducto = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $stmt = $pdo->prepare("DELETE FROM detalle_posiciones WHERE id_posicion IN ({$marcadores})");
            $stmt->execute($lote);
            $borrados += $stmt->rowCount();

            foreach ($idsProducto as $idProducto) {
                $pdo->prepare("DELETE FROM productos WHERE id = ?")->execute([$idProducto]);
            }
        }
    }

    // 5.2 Crear, por cada estiba contada, su fila en `productos` y su fila de detalle enlazada.
    //     Es exactamente lo que hace "Agregar Estiba" desde la pantalla: una fila de producto por
    //     posición ocupada (ver agregarProductos() en model_posiciones.php).
    //
    //     Lote y vencimiento quedan en NULL porque el conteo no los trae. Son opcionales en la
    //     base; lo que se pierde es el semáforo de vencimiento y el cruce con el Conciliador, que
    //     empareja por SKU + lote + vencimiento.
    $insProducto = $pdo->prepare(
        "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto, origen)
         VALUES (:sku, :nombre, NULL, NULL, 'Disponible', :cont_neto, :origen)"
    );
    $insDetalle = $pdo->prepare(
        "INSERT INTO detalle_posiciones
            (id_posicion, id_producto, sku_producto, lote, cantidad_cajas, estiba_completa, fecha_vencimiento, observaciones)
         VALUES (:id_posicion, :id_producto, :sku, NULL, :cajas, :estiba, NULL, :observaciones)"
    );

    $insertados = 0;
    $mixtas = 0;
    foreach ($aCargar as $fila) {
        $c = $catalogo[$fila['sku']];

        $insProducto->execute([
            ':sku'       => (int) $fila['sku'],
            ':nombre'    => $c['nombre_producto'] !== null && $c['nombre_producto'] !== ''
                                ? $c['nombre_producto']
                                : ($base[$fila['sku']]['nombre'] ?? ('SKU ' . $fila['sku'])),
            ':cont_neto' => $c['cont_neto'],
            ':origen'    => ORIGEN_CONTEO,
        ]);
        $idProducto = (int) $pdo->lastInsertId();

        // Una posición puede tener estiba completa Y cajas sueltas encima. La tarjeta muestra
        // "Estiba completa" y no las cajas, así que esas se dejan dichas en las observaciones:
        // el dato está, y queda a la vista de quien abra el detalle.
        $observaciones = 'Cargado del conteo de inventario.';
        if ($fila['estiba'] > 0 && $fila['caja'] > 0) {
            $observaciones .= sprintf(' Además de la estiba completa hay %d caja(s) suelta(s).', $fila['caja']);
            $mixtas++;
        }
        if ($fila['saldo'] > 0) {
            $observaciones .= sprintf(' Saldo suelto: %d unidad(es).', $fila['saldo']);
        }

        $insDetalle->execute([
            ':id_posicion'   => $fila['id_posicion'],
            ':id_producto'   => $idProducto,
            ':sku'           => $fila['sku'],
            ':cajas'         => $fila['caja'] > 0 ? $fila['caja'] : null,
            ':estiba'        => $fila['estiba'] > 0 ? 1 : 0,
            ':observaciones' => $observaciones,
        ]);
        $insertados++;
    }

    // 5.3 `posiciones.estado` es espejo de la ocupación real (ver sincronizarEstado()). Se
    //     recalcula para TODAS, no solo las cargadas: así quedan corregidas de paso las que
    //     hubieran quedado marcadas como ocupadas sin tener nada.
    $sincronizadas = $pdo->exec(
        "UPDATE posiciones p
            SET p.estado = CASE
                    WHEN EXISTS (SELECT 1 FROM detalle_posiciones d WHERE d.id_posicion = p.id_posicion)
                        THEN 'Ocupado' ELSE 'Disponible'
                END"
    );

    $pdo->commit();

    echo "\n--- hecho ---\n";
    printf("  estibas borradas (reemplazadas):      %d\n", $borrados);
    printf("  estibas cargadas:                     %d\n", $insertados);
    printf("  de ellas, con estiba + cajas sueltas: %d (queda dicho en las observaciones)\n", $mixtas);
    printf("  SKUs completados en el catálogo:      %d\n", $catalogoCompletados);
    printf("  posiciones con el estado recalculado: %d\n", $sincronizadas);

} catch (Throwable $e) {
    $pdo->rollBack();
    echo "\nNO SE CARGÓ NADA. La base quedó como estaba.\n";
    echo "Motivo: " . $e->getMessage() . "\n";
    exit(1);
}
