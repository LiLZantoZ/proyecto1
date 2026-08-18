<?php
// scripts/importar_maestra_materiales.php
//
// Importa la "Maestra de Materiales" (Excel de SAP) hacia `catalogo_sku`.
//
// La maestra trae, por cada SKU: dimensiones de la caja (largo/ancho/alto en cm), peso bruto,
// volumen (cm3 y m3) y la jerarquía de empaque (unidades por caja / cajas por estiba /
// unidades por estiba). Esa jerarquía es la que permite convertir entre unidades, cajas y
// estibas — por ejemplo, para saber cuántas CAJAS son las unidades notificadas en el
// Formato Conciliador (ver modules/formato_conciliador).
//
// NO crea una tabla nueva: `catalogo_sku` ya era el catálogo maestro de SKU del sistema y ya
// tenía unidades_por_caja/cajas_por_estiba/unidades_por_estiba. Este script las completa y
// agrega las columnas dimensionales.
//
// Uso (solo por consola):
//     php scripts/importar_maestra_materiales.php "C:\ruta\Maestra_Materiales.xlsx"
//     php scripts/importar_maestra_materiales.php "C:\ruta\Maestra_Materiales.xlsx" --simular
//
// --simular  : no escribe nada, solo informa qué haría (recomendado la primera vez).

// Mismo patrón de guardia que scripts/cron_backup.php: este script no se puede ejecutar
// desde el navegador, solo desde la línea de comandos.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la consola.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$rutaExcel = $argv[1] ?? '';
$simular   = in_array('--simular', $argv, true);

if ($rutaExcel === '' || !file_exists($rutaExcel)) {
    exit("Falta la ruta del Excel o el archivo no existe.\n"
       . "Uso: php scripts/importar_maestra_materiales.php \"ruta\\Maestra_Materiales.xlsx\" [--simular]\n");
}

echo "Leyendo: {$rutaExcel}\n";
if ($simular) {
    echo "MODO SIMULACIÓN: no se va a escribir nada en la base de datos.\n";
}

$hoja  = IOFactory::load($rutaExcel)->getActiveSheet();
$filas = $hoja->toArray(null, false, true, false);

// Columnas esperadas (mismo orden que el Excel de SAP):
// 0 Material | 1 Texto breve | 2 Longitud | 3 Anchura | 4 Altura | 5 Peso bruto
// 6 VOLUMENCM3 | 7 MT3 | 8 Unidades por caja | 9 Cja por estiba | 10 Unidad por estiba
const COL_SKU = 0, COL_NOMBRE = 1, COL_LARGO = 2, COL_ANCHO = 3, COL_ALTO = 4,
      COL_PESO = 5, COL_VOL_CM3 = 6, COL_VOL_M3 = 7,
      COL_UND_CAJA = 8, COL_CAJA_ESTIBA = 9, COL_UND_ESTIBA = 10;

// Convierte a número o null (celdas vacías o no numéricas quedan en NULL, no en 0 —
// un 0 en "unidades por caja" rompería cualquier división posterior).
function aNumero($valor) {
    if ($valor === null || $valor === '') return null;
    if (!is_numeric($valor)) return null;
    return $valor + 0;
}

$stmtExiste = $pdo->prepare('SELECT COUNT(*) FROM catalogo_sku WHERE sku = :sku');

$stmtActualizar = $pdo->prepare(
    'UPDATE catalogo_sku SET
        nombre_producto     = COALESCE(:nombre, nombre_producto),
        largo_cm            = :largo,
        ancho_cm            = :ancho,
        alto_cm             = :alto,
        peso_bruto_kg       = :peso,
        volumen_cm3         = :vol_cm3,
        volumen_m3          = :vol_m3,
        unidades_por_caja   = COALESCE(:und_caja, unidades_por_caja),
        cajas_por_estiba    = COALESCE(:caja_estiba, cajas_por_estiba),
        unidades_por_estiba = COALESCE(:und_estiba, unidades_por_estiba)
     WHERE sku = :sku'
);

$stmtInsertar = $pdo->prepare(
    'INSERT INTO catalogo_sku
        (sku, nombre_producto, largo_cm, ancho_cm, alto_cm, peso_bruto_kg, volumen_cm3, volumen_m3,
         unidades_por_caja, cajas_por_estiba, unidades_por_estiba)
     VALUES
        (:sku, :nombre, :largo, :ancho, :alto, :peso, :vol_cm3, :vol_m3,
         :und_caja, :caja_estiba, :und_estiba)'
);

$actualizados = 0;
$insertados   = 0;
$omitidos     = 0;
$incoherentes = [];

$pdo->beginTransaction();
try {
    foreach ($filas as $indice => $fila) {
        // La primera fila es el encabezado
        if ($indice === 0) continue;

        $sku = trim((string) ($fila[COL_SKU] ?? ''));
        if ($sku === '' || !ctype_digit($sku)) { $omitidos++; continue; }

        $undCaja   = aNumero($fila[COL_UND_CAJA] ?? null);
        $cajaEst   = aNumero($fila[COL_CAJA_ESTIBA] ?? null);
        $undEstiba = aNumero($fila[COL_UND_ESTIBA] ?? null);

        // Chequeo de coherencia: unidades/estiba debería ser unidades/caja * cajas/estiba.
        // Si no cuadra, se importa igual (el dato de SAP manda) pero se reporta al final.
        if ($undCaja && $cajaEst && $undEstiba && ($undCaja * $cajaEst) != $undEstiba) {
            $incoherentes[] = "SKU {$sku}: {$undCaja} u/caja x {$cajaEst} cajas/estiba = "
                            . ($undCaja * $cajaEst) . ", pero la maestra dice {$undEstiba} u/estiba";
        }

        $parametros = [
            ':sku'         => $sku,
            ':nombre'      => trim((string) ($fila[COL_NOMBRE] ?? '')) ?: null,
            ':largo'       => aNumero($fila[COL_LARGO] ?? null),
            ':ancho'       => aNumero($fila[COL_ANCHO] ?? null),
            ':alto'        => aNumero($fila[COL_ALTO] ?? null),
            ':peso'        => aNumero($fila[COL_PESO] ?? null),
            ':vol_cm3'     => aNumero($fila[COL_VOL_CM3] ?? null),
            ':vol_m3'      => aNumero($fila[COL_VOL_M3] ?? null),
            ':und_caja'    => $undCaja,
            ':caja_estiba' => $cajaEst,
            ':und_estiba'  => $undEstiba,
        ];

        $stmtExiste->execute([':sku' => $sku]);
        $yaEstaba = (int) $stmtExiste->fetchColumn() > 0;

        if (!$simular) {
            $yaEstaba ? $stmtActualizar->execute($parametros) : $stmtInsertar->execute($parametros);
        }
        $yaEstaba ? $actualizados++ : $insertados++;
    }

    $simular ? $pdo->rollBack() : $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    exit("Error importando la maestra: " . $e->getMessage() . "\n");
}

echo "\n--- Resumen ---\n";
echo "  SKUs actualizados : {$actualizados}\n";
echo "  SKUs nuevos       : {$insertados}\n";
echo "  Filas omitidas    : {$omitidos}  (sin SKU numérico)\n";

if ($incoherentes) {
    echo "\n  Avisos de coherencia (" . count($incoherentes) . ") — se importaron igual:\n";
    foreach (array_slice($incoherentes, 0, 15) as $aviso) echo "    - {$aviso}\n";
    if (count($incoherentes) > 15) echo "    ... y " . (count($incoherentes) - 15) . " más.\n";
}

echo $simular ? "\nSimulación terminada: no se escribió nada.\n" : "\nImportación terminada.\n";
