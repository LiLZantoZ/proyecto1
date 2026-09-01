<?php
// modules/rendimiento/exportar_excel.php
// Incluido desde controller_rendimiento.php (accion=exportar_excel), con $pdo, $idUsuario,
// $resumen y $tipoReporte ya resueltos por el controller.
// Para la mayoría de roles genera 3 hojas: Resumen, Acciones por Módulo (con gráfico de
// pastel) y Actividad por Día (con gráfico de línea). Para Control De Almacenamiento
// (Elevador, id_rol=3) y el Notificador (id_rol=5) generan en cambio el reporte diario de jornada,
// con un gráfico de barras (estibas) y uno de línea (horario de login).

// Este archivo NO es una pantalla: espera que el controlador ya haya validado la sesión y el
// permiso, y que le deje $pdo, $idUsuario, $resumen y $tipoReporte resueltos. Pero vive bajo el
// directorio web, así que se puede pedir por URL igual — y ahí esas variables no existen y el
// usuario recibe un error fatal de PHP en la cara, que además delata rutas del servidor.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    http_response_code(403);
    die('Este archivo no se abre directamente. Usá el botón Exportar Excel de Rendimiento.');
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

$spreadsheet = new Spreadsheet();

$colorTitulo = '1F4E78';
$colorEncabezadoFondo = 'F2F2F2';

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

function escribirHojaRendimiento($hoja, $titulo, $encabezados, $filas, $estiloTitulo, $estiloEncabezado, $estiloCelda) {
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

// Inserta un gráfico nativo de Excel en $hoja, leyendo los datos de la propia hoja (no del
// PHP): $colCategoria es la columna de las etiquetas del eje (ej. 'A'), $columnasSeries es un
// arreglo de columnas de datos (una sola = gráfico de una serie; dos = gráfico comparativo),
// cada serie toma su nombre de la celda de encabezado (fila 2) de su columna.
function agregarGraficoRendimiento($hoja, $nombreHoja, $tipo, $titulo, $colCategoria, array $columnasSeries, $filaInicio, $filaFin, $celdaSuperiorIzq, $celdaInferiorDer) {
    if ($filaFin < $filaInicio) {
        return; // sin filas de datos, no hay nada que graficar
    }

    $numFilas = $filaFin - $filaInicio + 1;
    $ref = "'{$nombreHoja}'";

    $categorias = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$ref}!\${$colCategoria}\${$filaInicio}:\${$colCategoria}\${$filaFin}", null, $numFilas)];

    $etiquetas = [];
    $valores = [];
    foreach ($columnasSeries as $col) {
        $etiquetas[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$ref}!\${$col}\$2", null, 1);
        $valores[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "{$ref}!\${$col}\${$filaInicio}:\${$col}\${$filaFin}", null, $numFilas);
    }

    $agrupacion = ($tipo === DataSeries::TYPE_BARCHART) ? DataSeries::GROUPING_CLUSTERED : null;

    $series = new DataSeries($tipo, $agrupacion, range(0, count($valores) - 1), $etiquetas, $categorias, $valores);
    if ($tipo === DataSeries::TYPE_BARCHART) {
        $series->setPlotDirection(DataSeries::DIRECTION_COL);
    }

    $plotArea = new PlotArea(null, [$series]);
    $legend = new Legend(Legend::POSITION_BOTTOM, null, false);
    $chart = new Chart(uniqid('grafico_'), new Title($titulo), $legend, $plotArea);
    $chart->setTopLeftPosition($celdaSuperiorIzq);
    $chart->setBottomRightPosition($celdaInferiorDer);

    $hoja->addChart($chart);
}

// ---------- HOJA 1: RESUMEN ----------
$hojaResumen = $spreadsheet->getActiveSheet();
$hojaResumen->setTitle('Resumen');

$filasResumen = [
    ['Nombre', $resumen['nombre']],
    ['Rol', $resumen['nombre_rol'] ?? 'Sin rol'],
    ['Total de Acciones', (string) $resumen['total_acciones']],
    ['Módulo Más Usado', $resumen['modulo_mas_usado']],
    ['Primera Actividad', !empty($resumen['primera_actividad']) ? date('d/m/Y H:i', strtotime($resumen['primera_actividad'])) : 'N/A'],
    ['Última Actividad', !empty($resumen['ultima_actividad']) ? date('d/m/Y H:i', strtotime($resumen['ultima_actividad'])) : 'N/A'],
];
escribirHojaRendimiento($hojaResumen, 'Rendimiento de ' . $resumen['nombre'], ['Campo', 'Valor'], $filasResumen, $estiloTitulo, $estiloEncabezado, $estiloCelda);

if ($tipoReporte) {
    // ---------- HOJA 2: REPORTE DIARIO ----------
    // Elevador: jornada + estibas agregadas/sacadas. Notificador: jornada + registros cargados en
    // el Formato Conciliador. Las columnas salen de la misma configuración que usa la pantalla
    // (ver REPORTES_DIARIOS en scripts_rendimiento.js) para que el Excel no diga otra cosa.
    $dias = diasPorRangoRendimiento($rango);

    if ($tipoReporte === 'notificador') {
        $reporteDiario   = obtenerReporteNotificador($pdo, $idUsuario, $dias);
        $columnasMetrica = ['registros_agregados'];
        $encabezadosMetrica = ['Registros Agregados'];
        $tituloGrafico   = 'Registros Agregados';
    } else {
        $reporteDiario   = obtenerReporteElevador($pdo, $idUsuario, $dias);
        $columnasMetrica = ['estibas_agregadas', 'estibas_sacadas'];
        $encabezadosMetrica = ['Estibas Agregadas', 'Estibas Sacadas'];
        $tituloGrafico   = 'Estibas Agregadas / Sacadas';
    }

    $etiquetasRango = ['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes'];
    $etiquetaRango = $etiquetasRango[$rango] ?? 'Día';

    $hojaDiario = $spreadsheet->createSheet();
    $hojaDiario->setTitle('Reporte Diario');

    $filasDiario = [];
    foreach ($reporteDiario as $d) {
        $fila = [
            date('d/m/Y', strtotime($d['dia'])),
            !empty($d['primer_login']) ? date('H:i', strtotime($d['primer_login'])) : 'N/A',
            !empty($d['ultimo_login']) ? date('H:i', strtotime($d['ultimo_login'])) : 'N/A',
        ];
        foreach ($columnasMetrica as $campo) {
            $fila[] = (string) ($d[$campo] ?? 0);
        }
        $filasDiario[] = $fila;
    }
    escribirHojaRendimiento(
        $hojaDiario,
        "Reporte Diario de {$resumen['nombre']} ({$etiquetaRango})",
        array_merge(['Día', 'Primera Hora Login', 'Última Hora Login'], $encabezadosMetrica),
        $filasDiario,
        $estiloTitulo,
        $estiloEncabezado,
        $estiloCelda
    );

    // Columnas auxiliares (G/H) con la hora de login en decimal: un gráfico de Excel no puede
    // graficar directamente un texto tipo "10:12", así que se calcula aparte para el gráfico.
    // Las auxiliares van dos columnas a la derecha de la última métrica, así no las pisan cuando
    // el reporte trae una sola (Notificador) o dos (Elevador).
    $colAux1 = chr(ord('A') + 3 + count($columnasMetrica) + 1);
    $colAux2 = chr(ord($colAux1) + 1);
    $colGrafico = chr(ord($colAux2) + 2);

    $hojaDiario->setCellValue("{$colAux1}2", 'Primera Hora (decimal)');
    $hojaDiario->setCellValue("{$colAux2}2", 'Última Hora (decimal)');
    $hojaDiario->getStyle("{$colAux1}2:{$colAux2}2")->applyFromArray($estiloEncabezado);

    $filaAux = 3;
    foreach ($reporteDiario as $d) {
        foreach ([['primer_login', $colAux1], ['ultimo_login', $colAux2]] as [$campo, $col]) {
            $valor = null;
            if (!empty($d[$campo])) {
                $ts = strtotime($d[$campo]);
                $valor = round(((int) date('H', $ts)) + ((int) date('i', $ts)) / 60, 2);
            }
            $hojaDiario->setCellValue("{$col}{$filaAux}", $valor);
        }
        $filaAux++;
    }
    $hojaDiario->getColumnDimension($colAux1)->setAutoSize(true);
    $hojaDiario->getColumnDimension($colAux2)->setAutoSize(true);

    // Columnas donde quedaron las métricas: la primera es la D (después de Día/Primera/Última)
    $columnasGrafico = [];
    foreach ($columnasMetrica as $i => $campo) {
        $columnasGrafico[] = chr(ord('D') + $i);
    }

    $filaFinDiario = 2 + count($filasDiario);
    agregarGraficoRendimiento($hojaDiario, 'Reporte Diario', DataSeries::TYPE_BARCHART, $tituloGrafico, 'A', $columnasGrafico, 3, $filaFinDiario, "{$colGrafico}2", 'S20');
    agregarGraficoRendimiento($hojaDiario, 'Reporte Diario', DataSeries::TYPE_LINECHART, 'Horario de Login', 'A', [$colAux1, $colAux2], 3, $filaFinDiario, "{$colGrafico}22", 'S40');
} else {
    // ---------- HOJA 2: ACCIONES POR MÓDULO ----------
    $porModulo = obtenerAccionesPorModulo($pdo, $idUsuario);
    $hojaModulo = $spreadsheet->createSheet();
    $hojaModulo->setTitle('Acciones por Módulo');

    $filasModulo = [];
    foreach ($porModulo as $m) {
        $filasModulo[] = [$m['modulo'], (string) $m['total']];
    }
    escribirHojaRendimiento($hojaModulo, 'Acciones por Módulo', ['Módulo', 'Total'], $filasModulo, $estiloTitulo, $estiloEncabezado, $estiloCelda);
    agregarGraficoRendimiento($hojaModulo, 'Acciones por Módulo', DataSeries::TYPE_PIECHART, 'Acciones por Módulo', 'A', ['B'], 3, 2 + count($filasModulo), 'D2', 'M20');

    // ---------- HOJA 3: ACTIVIDAD POR DÍA ----------
    $porDia = obtenerActividadPorDia($pdo, $idUsuario);
    $hojaDia = $spreadsheet->createSheet();
    $hojaDia->setTitle('Actividad por Día');

    $filasDia = [];
    foreach ($porDia as $d) {
        $filasDia[] = [date('d/m/Y', strtotime($d['dia'])), (string) $d['total']];
    }
    escribirHojaRendimiento($hojaDia, 'Actividad por Día (últimos 30 días)', ['Día', 'Total'], $filasDia, $estiloTitulo, $estiloEncabezado, $estiloCelda);
    agregarGraficoRendimiento($hojaDia, 'Actividad por Día', DataSeries::TYPE_LINECHART, 'Actividad por Día', 'A', ['B'], 3, 2 + count($filasDia), 'D2', 'M20');
}

$spreadsheet->setActiveSheetIndex(0);

$nombreArchivoLimpio = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $resumen['nombre']);
$nombreArchivo = "Rendimiento_{$nombreArchivoLimpio}_" . date('Y-m-d_His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->setIncludeCharts(true);
$writer->save('php://output');
exit();
