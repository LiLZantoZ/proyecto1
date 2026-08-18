<?php
// scripts/importar_ubicaciones.php
// Wrapper CLI de PosicionModel::importarUbicaciones() para cargar el layout de bodega (pasillo,
// sección, ubicación) desde un Excel sin pasar por el navegador. La lógica de upsert vive en el
// modelo (modules/posiciones/model_posiciones.php) para que la UI ("Importar Excel" en Posiciones)
// y este script usen exactamente el mismo código. NO se accede por navegador (scripts/ está
// bloqueada por .htaccess); se ejecuta directamente con el binario de PHP.
//
// Uso:
//   C:\xampp\php\php.exe scripts\importar_ubicaciones.php "C:\ruta\al\archivo.xlsx"

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../modules/posiciones/model_posiciones.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$rutaArchivo = $argv[1] ?? null;
if (empty($rutaArchivo) || !file_exists($rutaArchivo)) {
    fwrite(STDERR, "Uso: php importar_ubicaciones.php \"ruta\\al\\archivo.xlsx\"\n");
    exit(1);
}

try {
    $spreadsheet = IOFactory::load($rutaArchivo);
    $hoja = $spreadsheet->getActiveSheet();
    $filasCrudas = $hoja->toArray(null, false, true, false);
} catch (\Throwable $e) {
    fwrite(STDERR, "Error al leer el Excel: " . $e->getMessage() . "\n");
    exit(1);
}

if (empty($filasCrudas)) {
    fwrite(STDERR, "El archivo no tiene filas.\n");
    exit(1);
}

$filas = [];
foreach ($filasCrudas as $i => $fila) {
    if ($i === 0) {
        continue; // encabezado
    }
    $ubicacion = trim((string) ($fila[2] ?? ''));
    if ($ubicacion === '') {
        continue; // fila separadora vacía
    }
    $filas[] = [
        'pasillo'   => trim((string) ($fila[0] ?? '')),
        'seccion'   => trim((string) ($fila[1] ?? '')),
        'ubicacion' => $ubicacion,
    ];
}

$model = new PosicionModel();
$resultado = $model->importarUbicaciones($filas);

if ($resultado === false) {
    fwrite(STDERR, "Error durante la importación (revisa el log de PHP para el detalle).\n");
    exit(1);
}

echo "Importación completa.\n";
echo "  Insertadas:   {$resultado['insertadas']}\n";
echo "  Actualizadas: {$resultado['actualizadas']} (posiciones legacy que solo tenían ubicación)\n";
echo "  Ya existían:  {$resultado['ya_existian']}\n";
echo "  Filas vacías/omitidas: " . (count($filasCrudas) - 1 - count($filas)) . "\n";
