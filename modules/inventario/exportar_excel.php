<?php
// modules/inventario/exportar_excel.php
// Incluido desde controller_conteo_inventario.php (accion=exportar_excel).
// Genera un .xlsx con 3 hojas: Conteo, Avance (reconciliación) y Asignaciones.

// Este archivo NO es una pantalla: espera que el controlador ya haya validado la sesión y el
// permiso, y que le deje $model listo. Pero vive bajo el directorio web, así que se puede pedir
// por URL igual — y ahí $model no existe y el usuario recibe un error fatal de PHP en la cara,
// que además delata rutas del servidor. Se corta antes.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    http_response_code(403);
    die('Este archivo no se abre directamente. Usá el botón Exportar Excel de Confirmación de Inventario.');
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$conteoActual = $model->obtenerOCrearConteoActual();
$idConteo = $conteoActual['id_conteo'];

$posiciones = $model->obtenerPosicionesConRegistros($idConteo);
$reconciliacion = $model->obtenerReconciliacion($idConteo);
$resumenReconciliacion = $model->obtenerResumenReconciliacion($idConteo);
$asignaciones = $model->obtenerAsignaciones($idConteo);

$spreadsheet = new Spreadsheet();

$colorVerde = '2E7D32';
$colorEncabezadoFondo = 'F2F2F2';
$colorTitulo = '1F4E78';

$estiloTitulo = [
    'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => $colorTitulo]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
];
$estiloEncabezado = [
    'font' => ['bold' => true, 'color' => ['rgb' => $colorTitulo]],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $colorEncabezadoFondo]],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
];
$estiloCelda = [
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
    'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
];

// Cuántas filas se miran para decidir el ancho de las columnas.
//
// setAutoSize(true) de PhpSpreadsheet mide el texto de TODAS las celdas de la columna con las
// métricas de la fuente. Con 6.357 posiciones y 16 columnas son 101.712 mediciones, y era la
// mitad de los 10,8 segundos que tardaba esta exportación.
//
// Mirando las primeras 200 filas el ancho sale prácticamente igual —los datos de una misma
// columna tienen largos parecidos— y el costo deja de crecer con el tamaño del conteo.
const EXPORT_FILAS_PARA_ANCHO = 200;

// Ancho por columna, en caracteres, a partir del encabezado y una muestra de las filas.
function anchosDeColumna(array $encabezados, array $filas): array {
    $anchos = [];
    foreach ($encabezados as $i => $texto) {
        $anchos[$i] = mb_strlen((string) $texto);
    }

    foreach (array_slice($filas, 0, EXPORT_FILAS_PARA_ANCHO) as $fila) {
        foreach (array_values($fila) as $i => $valor) {
            $largo = mb_strlen((string) $valor);
            if ($largo > ($anchos[$i] ?? 0)) {
                $anchos[$i] = $largo;
            }
        }
    }

    // Un margen para que el texto no toque el borde, un mínimo para que las columnas de una o
    // dos letras sigan siendo legibles, y un tope para que una observación larga no genere una
    // columna de 300 caracteres que rompe la hoja.
    foreach ($anchos as $i => $ancho) {
        $anchos[$i] = min(45, max(10, $ancho + 3));
    }
    return $anchos;
}

function escribirHoja($hoja, $titulo, $encabezados, $filas, $estiloTitulo, $estiloEncabezado, $estiloCelda) {
    $numColumnas = count($encabezados);
    $ultimaColumna = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($numColumnas);

    $hoja->setCellValue('A1', $titulo);
    $hoja->mergeCells("A1:{$ultimaColumna}1");
    $hoja->getStyle('A1')->applyFromArray($estiloTitulo);
    $hoja->getRowDimension(1)->setRowHeight(28);

    foreach ($encabezados as $i => $texto) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
        $hoja->setCellValue("{$col}2", $texto);
    }
    $hoja->getStyle("A2:{$ultimaColumna}2")->applyFromArray($estiloEncabezado);

    // Celda por celda con setCellValueExplicit(), y NO con fromArray().
    //
    // Se probó fromArray() esperando que escribir el bloque de una vez fuera más rápido: no lo
    // es (7,4 s contra 7,1 s, o sea nada), y encima pierde el TYPE_STRING. Sin ese forzado, Excel
    // interpreta como número una ubicación tipo "1E5" —y la muestra en notación científica— o le
    // come el cero inicial a un lote como "007". El dato queda mal escrito en el archivo que la
    // gente usa para contar inventario.
    $fila = 3;
    foreach ($filas as $datosFila) {
        foreach (array_values($datosFila) as $i => $valor) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $hoja->setCellValueExplicit("{$col}{$fila}", $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $fila++;
    }

    if ($fila > 3) {
        $hoja->getStyle("A3:{$ultimaColumna}" . ($fila - 1))->applyFromArray($estiloCelda);
    }

    // Ancho fijo calculado de una muestra, en vez de setAutoSize(). Ver anchosDeColumna().
    foreach (anchosDeColumna($encabezados, $filas) as $i => $ancho) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
        $hoja->getColumnDimension($col)->setWidth($ancho);
    }
}

// ---------- HOJA 1: CONTEO ----------
$hojaConteo = $spreadsheet->getActiveSheet();
$hojaConteo->setTitle('Conteo');

$encabezadosConteo = [
    'Pasillo', 'Sección', 'Ubicación', 'SKU Sistema',
    'C1 SKU', 'C1 Estibas', 'C1 Cajas', 'C1 Pzas', 'C1 Pasillo Contado', 'C1 Fecha',
    'C2 SKU', 'C2 Estibas', 'C2 Cajas', 'C2 Pzas', 'C2 Pasillo Contado', 'C2 Fecha',
];
$filasConteo = [];
foreach ($posiciones as $pos) {
    $filasConteo[] = [
        $pos['pasillo'] ?? '',
        $pos['seccion_fisica'] ?? '',
        $pos['ubicacion'],
        $pos['skus_asignados'] ?? '',
        $pos['c1_sku'] ?? '',
        $pos['c1_estibas'] ?? '',
        $pos['c1_cajas'] ?? '',
        $pos['c1_pzas'] ?? '',
        $pos['c1_pasillo'] ?? '',
        !empty($pos['c1_fecha']) ? date('d/m/Y H:i', strtotime($pos['c1_fecha'])) : '',
        $pos['c2_sku'] ?? '',
        $pos['c2_estibas'] ?? '',
        $pos['c2_cajas'] ?? '',
        $pos['c2_pzas'] ?? '',
        $pos['c2_pasillo'] ?? '',
        !empty($pos['c2_fecha']) ? date('d/m/Y H:i', strtotime($pos['c2_fecha'])) : '',
    ];
}
escribirHoja($hojaConteo, 'Conteo De Inventario', $encabezadosConteo, $filasConteo, $estiloTitulo, $estiloEncabezado, $estiloCelda);

// ---------- HOJA 2: AVANCE (RECONCILIACIÓN) ----------
// No usa escribirHoja() porque necesita un bloque de resumen (dashboard) arriba de la tabla
// de detalle, en vez de solo un título — escribirHoja() asume que la fila 1 es el título y la
// 2 los encabezados, así que este bloque se arma a mano y la tabla de detalle empieza más abajo.
$hojaAvance = $spreadsheet->createSheet();
$hojaAvance->setTitle('Avance');

$r = $resumenReconciliacion;

$hojaAvance->setCellValue('A1', 'Avance Del Conteo (Vs. Stock SAP)');
$hojaAvance->mergeCells('A1:O1');
$hojaAvance->getStyle('A1')->applyFromArray($estiloTitulo);
$hojaAvance->getRowDimension(1)->setRowHeight(28);

$filasResumen = [
    ['IRA (SKU sin diferencias)', number_format($r['ira'] * 100, 4) . '%', 'Total SKU', $r['total_sku'], 'SKU sin diferencias', $r['total_sku_sin_diferencias']],
    ['Indicador Unidades', number_format($r['indicador_unidades'] * 100, 4) . '%', 'Total SAP (PZA)', number_format($r['total_und_sap'], 0), 'Total Físico (PZA)', number_format($r['total_und_fisico'], 0)],
    ['Indicador Costo', number_format($r['indicador_costo'] * 100, 4) . '%', 'Valor Total SAP', number_format($r['total_valor_sap'], 2), 'Valor Total Físico', number_format($r['total_valor_fisico'], 2)],
    ['Sobrante (Unidades)', number_format($r['sobrante_unidades'], 0), 'Faltante (Unidades)', number_format($r['faltante_unidades'], 0), 'Diferencia (Unidades)', number_format($r['diferencia_unidades'], 0)],
    ['Sobrante (Costo $)', number_format($r['sobrante_costo'], 2), 'Faltante (Costo $)', number_format($r['faltante_costo'], 2), 'Diferencia (Costo $)', number_format($r['diferencia_costo'], 2)],
];
$filaResumen = 2;
foreach ($filasResumen as $datosFila) {
    $col = 'A';
    foreach ($datosFila as $i => $valor) {
        $hojaAvance->setCellValueExplicit("{$col}{$filaResumen}", $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        if ($i % 2 === 0) {
            $hojaAvance->getStyle("{$col}{$filaResumen}")->getFont()->setBold(true);
        }
        $col++;
    }
    $filaResumen++;
}

$filaTabla = $filaResumen + 1;
$encabezadosAvance = ['SKU', 'Descripción', 'Marca', 'Presentación', 'Total SAP (PZA)', 'Total Físico (PZA)', 'Diferencia (PZA)', 'Diferencia (CJA)', 'Diferencia (ETBA)', 'Valor Unt.', 'Valor Total SAP', 'Total Inventario', 'Valor Diferencia', 'Observación', 'Justificación'];
$ultimaColumnaAvance = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($encabezadosAvance));
foreach ($encabezadosAvance as $i => $texto) {
    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
    $hojaAvance->setCellValue("{$col}{$filaTabla}", $texto);
}
$hojaAvance->getStyle("A{$filaTabla}:{$ultimaColumnaAvance}{$filaTabla}")->applyFromArray($estiloEncabezado);

$fila = $filaTabla + 1;
foreach ($reconciliacion as $f) {
    $datosFila = [
        $f['sku'], $f['descripcion'] ?? '', $f['marca'] ?? '', $f['presentacion'] ?? '',
        $f['stock_total'], $f['total_fisico'], $f['diferencia_pza'],
        $f['diferencia_cja'] ?? 'N/A', $f['diferencia_etba'] ?? 'N/A',
        $f['valor_unitario'] ?? 'N/A', $f['valor_total_sap'] ?? 'N/A', $f['total_inventario'] ?? 'N/A', $f['valor_dif'] ?? 'N/A',
        $f['observacion'], $f['justificacion'] ?? '',
    ];
    foreach ($datosFila as $i => $valor) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
        $hojaAvance->setCellValueExplicit("{$col}{$fila}", $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }
    $fila++;
}
if ($fila > $filaTabla + 1) {
    $hojaAvance->getStyle("A" . ($filaTabla + 1) . ":{$ultimaColumnaAvance}" . ($fila - 1))->applyFromArray($estiloCelda);
}
// Mismo criterio que las otras hojas: ancho de una muestra, no setAutoSize(). Esta hoja hoy
// tiene pocas filas, pero crece con el catálogo y no hay motivo para dejarla con el método lento.
foreach (anchosDeColumna($encabezadosAvance, $reconciliacion) as $i => $ancho) {
    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
    $hojaAvance->getColumnDimension($col)->setWidth($ancho);
}

// ---------- HOJA 3: ASIGNACIONES ----------
$hojaAsig = $spreadsheet->createSheet();
$hojaAsig->setTitle('Asignaciones');

$encabezadosAsig = ['Pasillo', 'Sección', 'Conteo', 'Colaborador', 'Cargo', 'Completado', 'Fecha Completado'];
$filasAsig = [];
foreach ($asignaciones as $a) {
    $filasAsig[] = [
        $a['pasillo'],
        $a['seccion_fisica'],
        'Conteo #' . $a['numero_conteo'],
        $a['colaborador_nombre'] ?? '',
        $a['colaborador_cargo'] ?? '',
        $a['completado'] ? 'Sí' : 'No',
        !empty($a['fecha_completado']) ? date('d/m/Y H:i', strtotime($a['fecha_completado'])) : '',
    ];
}
escribirHoja($hojaAsig, 'Asignación De Personal', $encabezadosAsig, $filasAsig, $estiloTitulo, $estiloEncabezado, $estiloCelda);

$spreadsheet->setActiveSheetIndex(0);

$nombreArchivo = 'conteo_inventario_' . date('Y-m-d_His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit();
?>
