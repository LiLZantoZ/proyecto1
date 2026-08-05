<?php
// modules/inventario/exportar_excel.php
// Incluido desde controller_conteo_inventario.php (accion=exportar_excel).
// Genera un .xlsx con 3 hojas: Conteo, Avance (reconciliación) y Asignaciones.

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$conteoActual = $model->obtenerOCrearConteoActual();
$idConteo = $conteoActual['id_conteo'];

$posiciones = $model->obtenerPosicionesConRegistros($idConteo);
$reconciliacion = $model->obtenerReconciliacion($idConteo);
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

    foreach (range(1, $numColumnas) as $i) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $hoja->getColumnDimension($col)->setAutoSize(true);
    }
}

// ---------- HOJA 1: CONTEO ----------
$hojaConteo = $spreadsheet->getActiveSheet();
$hojaConteo->setTitle('Conteo');

$encabezadosConteo = [
    'Pasillo', 'Sección', 'Ubicación', 'SKU Sistema',
    'C1 SKU', 'C1 Estibas', 'C1 Cajas', 'C1 Pzas', 'C1 Colaborador', 'C1 Fecha',
    'C2 SKU', 'C2 Estibas', 'C2 Cajas', 'C2 Pzas', 'C2 Colaborador', 'C2 Fecha',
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
        $pos['c1_colaborador'] ?? '',
        !empty($pos['c1_fecha']) ? date('d/m/Y H:i', strtotime($pos['c1_fecha'])) : '',
        $pos['c2_sku'] ?? '',
        $pos['c2_estibas'] ?? '',
        $pos['c2_cajas'] ?? '',
        $pos['c2_pzas'] ?? '',
        $pos['c2_colaborador'] ?? '',
        !empty($pos['c2_fecha']) ? date('d/m/Y H:i', strtotime($pos['c2_fecha'])) : '',
    ];
}
escribirHoja($hojaConteo, 'Conteo De Inventario', $encabezadosConteo, $filasConteo, $estiloTitulo, $estiloEncabezado, $estiloCelda);

// ---------- HOJA 2: AVANCE (RECONCILIACIÓN) ----------
$hojaAvance = $spreadsheet->createSheet();
$hojaAvance->setTitle('Avance');

$encabezadosAvance = ['SKU', 'Descripción', 'Stock SAP', 'Conteo 1 (pzas)', 'Conteo 2 (pzas)', 'Avance %', 'Diferencia', 'Coinciden C1/C2'];
$filasAvance = [];
foreach ($reconciliacion as $r) {
    $filasAvance[] = [
        $r['sku'],
        $r['descripcion'] ?? '',
        $r['stock_total'],
        $r['pzas_conteo1'],
        $r['pzas_conteo2'],
        number_format($r['avance_conteo1'], 1) . '%',
        $r['diferencia_conteo1'],
        $r['coinciden_conteos'] ? 'Sí' : 'No',
    ];
}
escribirHoja($hojaAvance, 'Avance Del Conteo (Vs. Stock SAP)', $encabezadosAvance, $filasAvance, $estiloTitulo, $estiloEncabezado, $estiloCelda);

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
