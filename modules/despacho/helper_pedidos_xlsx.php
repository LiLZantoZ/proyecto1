<?php
// modules/despacho/helper_pedidos_xlsx.php
// Exporta la pantalla de Pedidos al mismo informe en Excel que se venía armando a mano
// (Libro2.xlsx, entregado por el usuario el 2026-08-26). Es un archivo de DOS SECCIONES, y cada
// una corresponde a una de las dos bandas de la pantalla:
//
//   1. "Informes Pedidos Nacionales Despachados El Día De Hoy <fecha>."
//      -> banda YA PROGRAMADOS. Lleva 12 columnas (incluye DIA PROYECTADO DE DESPACHO).
//   2. "Pedidos Pendientes Por Despachar Por Consecución De Vehículos."
//      -> banda PENDIENTES DE PROGRAMAR. Lleva 11 columnas (sin DIA PROYECTADO DE DESPACHO).
//
// Esa asimetría de columnas está en el archivo original y se respeta: en la sección 1 ya se sabe
// para qué día se proyectó el despacho, en la 2 todavía no (justamente falta el vehículo).
//
// Todo lo demás también está copiado del original, medido celda por celda: el verde FFA9D08E del
// encabezado, la fuente Aptos 12, los anchos de columna, las alturas de fila (30,05 el encabezado
// y 15,65 los datos), el formato de fecha m/d/yyyy, el resto de columnas en General, los datos
// centrados y las 5 filas de aire entre una sección y la otra.
//
// EL DOCUMENTO NO LLEVA FILA DE TOTALES y acá tampoco: se comprobó recorriendo las 93 filas del
// original buscando "total" y no aparece en ninguna.
//
// Se usa PhpSpreadsheet y no config/helper_xlsx.php porque ese helper escribe TODAS las celdas
// como texto (inlineStr) y este informe necesita fechas y números de verdad, como el original.
//
// El título va en una celda combinada y no en un cuadro de texto flotante (PhpSpreadsheet no los
// genera). Se ve igual: los huecos del banner son TRANSPARENTES —verificado leyendo el canal alfa
// del PNG—, así que el texto de la celda se ve a través, que es justo donde el original pone su
// cuadro de texto.
//
// Las dos imágenes del encabezado (assets/img/despacho_banner.png y nutrium_wordmark.png) son
// exactamente las mismas del archivo original — verificado por MD5 contra sus xl/media.

require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;

const PEDIDOS_XLSX_VERDE  = 'FFA9D08E';
// Fuente de las celdas de datos, y fuente POR DEFECTO del libro. No son la misma y las dos
// importan: el ancho de columna de Excel se mide en caracteres de la fuente por defecto, así que
// si esta no coincide con la del original todas las columnas salen de otro ancho aunque el número
// sea idéntico. En el original: por defecto Aptos Narrow 11, datos en Aptos 12.
const PEDIDOS_XLSX_FUENTE         = 'Aptos';
const PEDIDOS_XLSX_FUENTE_DEFECTO = 'Aptos Narrow';
// Solo estos encabezados llevan wrap en el original: son los que no entran de una línea en su
// columna. El resto va sin ajuste de texto.
const PEDIDOS_XLSX_ENCABEZADOS_CON_WRAP = [
    'FECHA DEL PEDIDO', 'FECHA DE LIBERACION', '# PEDIDO',
    'VALOR ANTES DE IMPUESTO', 'DIA PROYECTADO DE DESPACHO',
];
const PEDIDOS_XLSX_ANCHOS = [
    'A' => 11.55, 'B' => 27.33, 'C' => 15.89, 'D' => 20.78, 'E' => 19.78, 'F' => 17.55,
    'G' => 43.78, 'H' => 26.11, 'I' => 15.55, 'J' => 16.11, 'K' => 36.78, 'L' => 23.55,
    'M' => 30.89, 'N' => 11.55,
];

// Los datos van de la columna B a la M: la A queda como margen, igual que en el original.
const PEDIDOS_XLSX_ENCABEZADOS_LARGO = [
    'VENDEDOR', 'FECHA DEL PEDIDO', 'FECHA DE LIBERACION', '# PEDIDO', 'CODIGO SAP', 'CLIENTE',
    'CIUDAD', 'PESO', 'CAJAS', 'VALOR ANTES DE IMPUESTO', 'DIA PROYECTADO DE DESPACHO', 'CITA',
];
const PEDIDOS_XLSX_ENCABEZADOS_CORTO = [
    'VENDEDOR', 'FECHA DEL PEDIDO', 'FECHA DE LIBERACION', '# PEDIDO', 'CODIGO SAP', 'CLIENTE',
    'CIUDAD', 'PESO', 'CAJAS', 'VALOR ANTES DE IMPUESTO', 'CITA',
];

// Una fila del informe a partir de un pedido de obtenerPedidosAgrupados().
//
// DIA PROYECTADO DE DESPACHO y CITA salen de la programación del viaje: se cargan en el modal
// "Modificar Medio De Transporte" y viajan en $ped['dia_proyectado'] / $ped['cita']. Antes iban
// vacías porque el sistema no tenía dónde guardarlas y se escribían a mano sobre el papel.
function filaPedidoParaXlsx(array $ped, bool $conDiaProyectado) {
    $fecha = function ($valor) {
        return !empty($valor) ? FechaExcel::PHPToExcel(new DateTime($valor)) : null;
    };

    $fila = [
        $ped['asesor_comercial'] ?? '',
        $fecha($ped['fecha_documento'] ?? null),
        $fecha($ped['creado_el'] ?? null),
        // Van como número, como en el original: así se pueden ordenar y buscar por código.
        is_numeric($ped['documento_comercial']) ? (float) $ped['documento_comercial'] : $ped['documento_comercial'],
        is_numeric($ped['solicitante']) ? (float) $ped['solicitante'] : $ped['solicitante'],
        $ped['cliente'] ?? '',
        $ped['municipio'] ?? '',
        round((float) $ped['peso'], 3),
        round((float) $ped['cajas'], 4),
        round((float) $ped['total_pedido'], 2),
    ];
    // El original escribe el día en español ("Lunes 24 De Agosto"), no como fecha de Excel.
    if ($conDiaProyectado) { $fila[] = mostrarDiaProyectado($ped['dia_proyectado'] ?? null); }
    $fila[] = $ped['cita'] ?? '';
    return $fila;
}

// Escribe una sección completa (banner + título + tabla) empezando en $filaInicio.
// Devuelve la primera fila libre después de la sección.
function escribirSeccionPedidosXlsx($hoja, int $filaInicio, string $titulo, array $pedidos, bool $conDiaProyectado) {
    $encabezados = $conDiaProyectado ? PEDIDOS_XLSX_ENCABEZADOS_LARGO : PEDIDOS_XLSX_ENCABEZADOS_CORTO;
    $ultimaCol   = $conDiaProyectado ? 'M' : 'L';

    // --- Encabezado gráfico: la píldora verde y el logotipo en su hueco derecho ---
    $banner = ROOT_PATH . '/assets/img/despacho_banner.png';
    if (file_exists($banner)) {
        $img = new Drawing();
        $img->setName('Banner');
        $img->setPath($banner);
        $img->setCoordinates('B' . $filaInicio);
        $img->setOffsetX(3);
        // Sin esto, setHeight() recalcula el ancho para conservar la proporción y el banner sale
        // más angosto que en el original. Las medidas exactas se toman del archivo del usuario.
        $img->setResizeProportional(false);
        $img->setWidthAndHeight(1823, 110);
        $img->setWorksheet($hoja);
    }
    $wordmark = ROOT_PATH . '/assets/img/nutrium_wordmark.png';
    if (file_exists($wordmark)) {
        $img2 = new Drawing();
        $img2->setName('Nutrium');
        $img2->setPath($wordmark);
        $img2->setCoordinates('I' . ($filaInicio + 1));
        $img2->setOffsetX(39);
        $img2->setOffsetY(15);
        $img2->setResizeProportional(false);
        $img2->setWidthAndHeight(306, 41);
        $img2->setWorksheet($hoja);
    }

    // El título ocupa B..C sobre el hueco transparente izquierdo del banner, igual que el cuadro
    // de texto del original: negro, 11 pt, sin negrita, anclado arriba.
    //
    // Es una celda combinada y no un cuadro de texto flotante porque PhpSpreadsheet no genera
    // cuadros de texto. Se ve igual: los huecos del banner son transparentes (medidos sobre el
    // PNG: el de la izquierda va de 16 a 243 px de los 1823 que mide en la hoja), así que el
    // texto de la celda se lee a través. La sangría reproduce el margen que el original le da a
    // su cuadro (~45 px desde el borde de la columna B).
    $filaTitulo = $filaInicio + 1;
    $hoja->mergeCells('B' . $filaTitulo . ':C' . ($filaTitulo + 3));
    $hoja->setCellValue('B' . $filaTitulo, $titulo);
    $hoja->getStyle('B' . $filaTitulo)->applyFromArray([
        'font'      => ['size' => 11, 'bold' => false],
        'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true, 'indent' => 3],
    ]);

    // --- Fila de encabezados ---
    $filaEnc = $filaInicio + 5;
    foreach ($encabezados as $i => $texto) {
        $hoja->setCellValue(chr(ord('B') + $i) . $filaEnc, $texto);
    }
    $hoja->getRowDimension($filaEnc)->setRowHeight(30.05);
    $hoja->getStyle('B' . $filaEnc . ':' . $ultimaCol . $filaEnc)->applyFromArray([
        'font'      => ['bold' => true, 'size' => 12],
        'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => PEDIDOS_XLSX_VERDE]],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical'   => Alignment::VERTICAL_CENTER, 'wrapText' => false],
        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
    ]);
    // El wrap va solo en los encabezados largos, como en el original (ver la constante).
    foreach ($encabezados as $i => $texto) {
        if (!in_array($texto, PEDIDOS_XLSX_ENCABEZADOS_CON_WRAP, true)) { continue; }
        $hoja->getStyle(chr(ord('B') + $i) . $filaEnc)->getAlignment()->setWrapText(true);
    }

    // --- Datos ---
    $fila = $filaEnc + 1;
    foreach ($pedidos as $ped) {
        foreach (filaPedidoParaXlsx($ped, $conDiaProyectado) as $i => $valor) {
            if ($valor === null) { continue; }   // fecha ausente: se deja la celda vacía
            $hoja->setCellValue(chr(ord('B') + $i) . $fila, $valor);
        }
        $hoja->getRowDimension($fila)->setRowHeight(15.65);
        $fila++;
    }

    if (empty($pedidos)) {
        // El original nunca tuvo una sección vacía; si pasa, se deja la fila en blanco con su
        // borde para que la tabla no quede sin cuerpo.
        $hoja->getRowDimension($fila)->setRowHeight(15.65);
        $fila++;
    }
    $ultimaFilaDatos = $fila - 1;
    $rango = 'B' . ($filaEnc + 1) . ':' . $ultimaCol . $ultimaFilaDatos;

    $hoja->getStyle($rango)->applyFromArray([
        'font'      => ['name' => PEDIDOS_XLSX_FUENTE, 'size' => 12],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical'   => Alignment::VERTICAL_CENTER],
        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
    ]);
    // Las únicas dos columnas con formato propio en el original; el resto queda en General.
    $hoja->getStyle('C' . ($filaEnc + 1) . ':D' . $ultimaFilaDatos)
         ->getNumberFormat()->setFormatCode('m/d/yyyy');

    // Cinco filas de aire antes de la sección siguiente, como en el original (sus datos terminan
    // en la fila 42 y el encabezado de la segunda sección arranca en la 48).
    return $ultimaFilaDatos + 1;
}

// Genera el informe completo y lo manda al navegador como descarga.
function generarPedidosXlsxDescargable(array $pedidosProgramados, array $pedidosPendientes) {
    $libro = new Spreadsheet();
    // Fuente por defecto: la misma del original. Es la unidad en la que Excel mide el ancho de
    // columna, así que si no coincide las columnas salen de otro tamaño.
    $libro->getDefaultStyle()->getFont()->setName(PEDIDOS_XLSX_FUENTE_DEFECTO)->setSize(11);

    $hoja = $libro->getActiveSheet();
    $hoja->setTitle('Hoja1');

    foreach (PEDIDOS_XLSX_ANCHOS as $col => $ancho) {
        $hoja->getColumnDimension($col)->setWidth($ancho);
    }

    $siguiente = escribirSeccionPedidosXlsx(
        $hoja, 1,
        'Informes Pedidos Nacionales Despachados El Día De Hoy ' . date('d/m/Y') . '.',
        $pedidosProgramados, true
    );
    escribirSeccionPedidosXlsx(
        $hoja, $siguiente,
        'Pedidos Pendientes Por Despachar Por Consecución De Vehículos.',
        $pedidosPendientes, false
    );

    $hoja->setSelectedCell('A1');

    $nombre = 'pedidos_' . date('Y-m-d_His') . '.xlsx';
    // Los headers van ANTES de escribir: PhpSpreadsheet manda el archivo por php://output.
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    (new Xlsx($libro))->save('php://output');
    $libro->disconnectWorksheets();
    unset($libro);
    exit();
}
