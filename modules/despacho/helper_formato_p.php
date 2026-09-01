<?php
// modules/despacho/helper_formato_p.php
// Genera el "FORMATO P" descargable en .xlsx: la hoja de alistamiento que se le entrega al picker.
//
// Réplica del archivo de referencia que entregó el usuario (2026-08-21): se leyó celda por celda
// con PhpSpreadsheet y se copiaron sus anchos de columna, altos de fila, fuentes, tamaños,
// rellenos, bordes, combinaciones y la posición exacta de las tres imágenes del encabezado.
//
// NOTA: hubo un intento de que esto se descargara en PDF, revertido el mismo día a pedido del
// usuario. Se descarta en su totalidad — la hoja está pensada para verse en Excel al 25% de zoom
// (fuentes de 20 a 48pt, filas de hasta 80pt), medidas que en un PDF, que siempre se renderiza al
// 100%, obligaban a escalar todo y a tocar el ancho de la columna D. En .xlsx no hace falta nada
// de eso y el archivo queda fiel a la referencia. El Formato A sí se descarga en PDF, con su
// propia maqueta HTML (ver helper_formato_a_pdf.php); son caminos separados a propósito.
//
// DECISIONES QUE SE APARTAN DEL ARCHIVO DE REFERENCIA (a propósito, no por omisión):
//
//  1. LOGO. El archivo de referencia trae "Nutrimenti"; acá va "Nutrium" porque el usuario ya
//     había elegido explícitamente mantener la marca del resto del software.
//
//  2. FILAS 17-31 DEL ORIGINAL. Son un bloque de fórmulas rotas (#REF!) y están OCULTAS en el
//     archivo. Al estar ocultas no ocupan alto, así que omitirlas da el MISMO resultado visual:
//     el encabezado queda pegado a la tabla igual que en el original.
//
//  3. VERDE DE LAS FILAS "Total". En el original ese verde no está en el estilo de la celda: sale
//     de un formato condicional (`H=""`, o sea "la fila no tiene TEXTO") con el color de tema 9 al
//     40% de tinte. Acá se pinta directo con su equivalente fijo (#A9D08E): mismo resultado,
//     sin depender de que el lector soporte formato condicional ni temas.
//
//  4. SIN <pageSetup>. El archivo de referencia no define ninguno (solo márgenes), así que acá
//     tampoco se fija orientación ni escala: se respeta lo que traiga la impresora.
//
// IMÁGENES: las tres salen del propio Excel del cliente y se versionan como assets para no
// depender del archivo fuente ni de fuentes del sistema en cada descarga:
//   assets/img/despacho_banner.png          -> franja verde tipo píldora, recortada de
//                                              xl/media/image1.png con el srcRect del propio Excel
//                                              (l=6.837% t=5.705% r=6.233% b=67.527%)
//   assets/img/nutrium_wordmark.png         -> logo Nutrium con texto
//   assets/img/despacho_codigo_version.png  -> la cajita Código/Versión. En el Excel es un EMF
//                                              (vectorial) que PhpSpreadsheet no puede incrustar,
//                                              así que se rasterizó una sola vez a PNG.
//
// Se construye con PhpSpreadsheet y NO con config/helper_xlsx.php: ese helper arma un XML plano de
// título + encabezados + filas, y acá hacen falta combinaciones, imágenes superpuestas, altos de
// fila y subtotales intercalados.

require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

// Colores tomados del archivo de referencia
const FORMATO_P_VERDE       = 'B4E5A2'; // rótulos y encabezados
const FORMATO_P_VERDE_TOTAL = 'A9D08E'; // filas "Total" (el del formato condicional del original)

// Anchos de columna, exactos del archivo de referencia. Ojo con D (158.109375, muy ancha para una
// columna que solo lleva la PLACA): así viene en el original —lo heredó de las filas 17-31, el
// bloque de fórmulas rotas que sí tenía contenido largo ahí— y se respeta para que el .xlsx quede
// idéntico. En Excel no molesta; solo era un problema al exportar a PDF, camino que ya no se usa.
const FORMATO_P_ANCHOS = [
    'A' => 1.5546875,  'B' => 3.33203125,  'C' => 26.6640625, 'D' => 158.109375,
    'E' => 26.6640625, 'F' => 22,          'G' => 53.44140625, 'H' => 135.33203125,
    'I' => 47.33203125,'J' => 45.33203125, 'K' => 46.109375,  'L' => 30.5546875,
    'M' => 34.88671875,'N' => 31.109375,
];

// Altos de fila del original
const FORMATO_P_ALTO_BLOQUE = 49.95; // encabezado y pie
const FORMATO_P_ALTO_TITULO = 99.55; // fila de encabezados de la tabla
const FORMATO_P_ALTO_DATO   = 79.85; // filas de datos

// Construye el libro en memoria. Está separado del envío al navegador a propósito: así se puede
// construir y revisar el archivo sin emitir cabeceras (que en CLI ensucian la salida con avisos y
// corrompen el .xlsx). $grupos viene de obtenerPickingPorPlaca().
function construirFormatoP($placa, array $grupos, array $imagenes = []) {
    $libro = new Spreadsheet();
    $h = $libro->getActiveSheet();
    $h->setTitle('Hoja1'); // igual que el archivo de referencia

    foreach (FORMATO_P_ANCHOS as $col => $ancho) { $h->getColumnDimension($col)->setWidth($ancho); }
    $h->getDefaultRowDimension()->setRowHeight(25.05);

    // Alias locales de los altos del original, para no repetir la constante en cada llamado
    $altoBloque = FORMATO_P_ALTO_BLOQUE; // encabezado y pie
    $altoTitulo = FORMATO_P_ALTO_TITULO; // fila de encabezados de la tabla
    $altoDato   = FORMATO_P_ALTO_DATO;   // filas de datos

    $bordeFino = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]]];
    $centrado  = ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER]];
    $verde     = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => FORMATO_P_VERDE]]];

    // Rótulo verde con tamaño de fuente variable (el original mezcla 48, 40, 30, 22 y 20)
    $rotulo = function ($tam) use ($verde, $centrado, $bordeFino) {
        return array_merge_recursive(
            ['font' => ['bold' => true, 'size' => $tam, 'name' => 'Arial']],
            $verde, $centrado, $bordeFino
        );
    };
    $valor = function ($tam, $negrita = true) use ($centrado, $bordeFino) {
        return array_merge_recursive(
            ['font' => ['bold' => $negrita, 'size' => $tam, 'name' => 'Arial']],
            $centrado, $bordeFino
        );
    };

    // ---------------- Encabezado con imágenes (filas 1-8) ----------------
    // La fila 1 es un filete fino y las 2 a 8 quedan vacías: sobre ellas flotan las tres imágenes.
    $h->getRowDimension(1)->setRowHeight(8.3);
    for ($f = 2; $f <= 8; $f++) { $h->getRowDimension($f)->setRowHeight($altoBloque); }

    // Posiciones y tamaños en píxeles, convertidos de los EMU del archivo original (1 px = 9525 EMU).
    //
    // La cajita Código/Versión va DENTRO del hueco izquierdo de la píldora y el logo dentro del
    // derecho: la imagen del banner trae los dos recortes ya hechos (son transparentes, no
    // blancos). Medidos sobre el PNG de 2217x188: el hueco izquierdo va del 0.86% al 13.35% del
    // ancho y el derecho del 69.73% al 99.01%, los dos entre el 15.96% y el 82.98% del alto.
    // Hubo un intento de sacar la cajita afuera, a la izquierda de la píldora (2026-08-27);
    // el usuario lo rechazó al verlo — va adentro, como en el archivo original.
    $anclas = [
        'banner'  => ['ruta' => $imagenes['banner']  ?? null, 'celda' => 'C3', 'x' => 32,  'y' => 64, 'w' => 4715, 'h' => 256],
        'logo'    => ['ruta' => $imagenes['logo']    ?? null, 'celda' => 'I4', 'x' => 408, 'y' => 59, 'w' => null, 'h' => 122],
        'codigo'  => ['ruta' => $imagenes['codigo']  ?? null, 'celda' => 'C5', 'x' => 160, 'y' => 20, 'w' => 455,  'h' => 103],
    ];
    // Orden importante: el banner primero, para que logo y cajita queden ENCIMA de él.
    foreach (['banner', 'logo', 'codigo'] as $clave) {
        $a = $anclas[$clave];
        if (!$a['ruta'] || !is_file($a['ruta'])) { continue; }

        $ancho = $a['w'];
        if ($ancho === null) {
            // El logo conserva su proporción: el wordmark de Nutrium no tiene la misma relación de
            // aspecto que el del archivo de referencia, y estirarlo lo deformaría.
            [$wOrig, $hOrig] = getimagesize($a['ruta']);
            $ancho = (int) round($a['h'] * $wOrig / $hOrig);
        }

        $dibujo = new Drawing();
        $dibujo->setPath($a['ruta']);
        $dibujo->setResizeProportional(false);
        $dibujo->setWidth($ancho);
        $dibujo->setHeight($a['h']);
        $dibujo->setCoordinates($a['celda']);
        $dibujo->setOffsetX($a['x']);
        $dibujo->setOffsetY($a['y']);
        $dibujo->setWorksheet($h);
    }

    // ---------------- PROCESO / FECHA DE PROGRAMACION (filas 9-11) ----------------
    for ($f = 9; $f <= 11; $f++) { $h->getRowDimension($f)->setRowHeight($altoBloque); }
    $h->mergeCells('C9:D11');
    $h->setCellValue('C9', 'PROCESO');
    $h->getStyle('C9:D11')->applyFromArray($rotulo(48));

    $h->mergeCells('E9:G11');
    $h->setCellValue('E9', 'PICKING');
    $h->getStyle('E9:G11')->applyFromArray($valor(48));

    $h->mergeCells('J9:L11');
    $h->setCellValue('J9', 'FECHA DE PROGRAMACION');
    $h->getStyle('J9:L11')->applyFromArray($rotulo(48));
    $h->getStyle('J9:L11')->getAlignment()->setWrapText(true);

    $h->mergeCells('M9:N11');
    $h->setCellValue('M9', date('d/m/Y'));
    $h->getStyle('M9:N11')->applyFromArray($valor(48));

    $h->getRowDimension(12)->setRowHeight($altoBloque);

    // ---------------- FECHA DE PICKING / ALISTADORES / HORAS / PASILLO (filas 13-15) ----------------
    // Los recuadros de valor van VACÍOS a propósito: se llenan a mano durante el alistamiento.
    $camposIzq = ['FECHA DE PICKING', 'ALISTADOR RESPONSABLE 1', 'ALISTADOR RESPONSABLE 2'];
    $camposMed = ['HORA DE INICIO', 'HORA FINAL', null];
    foreach ($camposIzq as $i => $etiqueta) {
        $f = 13 + $i;
        $h->getRowDimension($f)->setRowHeight($altoBloque);

        $h->mergeCells("C{$f}:G{$f}");
        $h->setCellValue("C{$f}", $etiqueta);
        $h->getStyle("C{$f}:G{$f}")->applyFromArray($rotulo(30));

        $h->getStyle("H{$f}")->applyFromArray($valor(30, false));

        if ($camposMed[$i] !== null) {
            $h->setCellValue("I{$f}", $camposMed[$i]);
            $h->getStyle("I{$f}")->applyFromArray($rotulo(30));
            $h->getStyle("I{$f}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        } else {
            $h->getStyle("I{$f}")->applyFromArray($bordeFino);
        }

        $h->mergeCells("J{$f}:L{$f}");
        $h->getStyle("J{$f}:L{$f}")->applyFromArray($valor(30));
    }
    // PASILLO / (Todas): un solo recuadro alto que cubre las tres filas
    $h->mergeCells('M13:M15');
    $h->setCellValue('M13', 'PASILLO');
    $h->getStyle('M13:M15')->applyFromArray($valor(40));
    $h->getStyle('M13:M15')->getAlignment()->setWrapText(true);
    $h->mergeCells('N13:N15');
    $h->setCellValue('N13', '(Todas)');
    $h->getStyle('N13:N15')->applyFromArray($valor(40));
    $h->getStyle('N13:N15')->getAlignment()->setWrapText(true);

    $h->getRowDimension(16)->setRowHeight($altoBloque);

    // ---------------- Tabla ----------------
    // Las 12 columnas C..N con los mismos nombres y en el mismo orden que el archivo de referencia.
    // En NACIONALES la quinta no es el EAN sino el nombre del cliente: así viene la hoja de esa
    // operación (pedido del usuario, 2026-08-28), donde un mismo vehículo lleva varios clientes y
    // el alistador necesita leer a quién va cada línea. Locales conserva el EAN, que es lo que
    // trae el Excel "CONSOLIDADOS PLANILLA LOCALES" del que salió esta hoja.
    $esNacionales = tipoDespachoActual() === 'Nacionales';
    $encabezados = ['CODIGO VEHICULO', 'PLACA', 'CLIENTE', 'SKU',
                    $esNacionales ? 'CLIENTE ' : 'EAN ',
                    'TEXTO', 'LOTE',
                    'FECHA DE VENCIMIENTO', 'UBICACIÓN', 'CAJAS X ESTIBAS', 'CAJAS SALDOS', 'UND X FACTURAR'];
    $filaTabla = 17;
    $h->getRowDimension($filaTabla)->setRowHeight($altoTitulo);
    foreach ($encabezados as $i => $texto) {
        $h->setCellValue(chr(ord('C') + $i) . $filaTabla, $texto);
    }
    // En el original la primera columna va un punto más chica que el resto del encabezado
    $h->getStyle("C{$filaTabla}")->applyFromArray($rotulo(20));
    $h->getStyle("D{$filaTabla}:N{$filaTabla}")->applyFromArray($rotulo(22));
    $h->getStyle("C{$filaTabla}:N{$filaTabla}")->getAlignment()->setWrapText(true);

    // Estilos de fila de datos: C y D en 20, el resto en 30 (así está en la referencia)
    $aplicarFilaDatos = function ($f, $verdeTotal = false) use ($h, $bordeFino, $centrado) {
        $base = array_merge_recursive(['font' => ['name' => 'Arial']], $centrado, $bordeFino);
        $h->getStyle("C{$f}:D{$f}")->applyFromArray(array_merge_recursive($base, ['font' => ['size' => 20]]));
        $h->getStyle("E{$f}:N{$f}")->applyFromArray(array_merge_recursive($base, ['font' => ['size' => 30]]));
        if ($verdeTotal) {
            $h->getStyle("C{$f}:N{$f}")->getFill()
                ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(FORMATO_P_VERDE_TOTAL);
        }
    };

    $fila = $filaTabla + 1;
    $totalEstibas = 0.0; $totalSaldos = 0.0; $totalUnidades = 0.0;

    foreach ($grupos as $grupo) {
        foreach ($grupo['lineas'] as $l) {
            $h->getRowDimension($fila)->setRowHeight($altoDato);
            // CODIGO VEHICULO (columna C) va vacío: en el archivo de referencia tampoco viene
            // cargado, se escribe a mano.
            $h->fromArray([
                '',
                $l['placa'],
                $grupo['consecutivo'],
                $l['material'],
                $esNacionales ? ($grupo['cliente'] ?? '') : $l['ean13'],
                $l['texto_breve'],
                $l['lote'],
                $l['fecha_vencimiento'] ? date('d/m/Y', strtotime($l['fecha_vencimiento'])) : '',
                $l['ubicacion'],
                $l['cajas_estibas'],
                $l['cajas_saldos'],
                $l['unidades'],
            ], null, 'C' . $fila);
            $aplicarFilaDatos($fila);
            $fila++;
        }

        // Subtotal del cliente: la placa se repite en D y el "Total N" va en E, como el original
        $h->getRowDimension($fila)->setRowHeight($altoDato);
        $h->setCellValue('D' . $fila, $grupo['lineas'][0]['placa'] ?? $placa);
        $h->setCellValue('E' . $fila, 'Total ' . $grupo['consecutivo']);
        $h->setCellValue('L' . $fila, $grupo['totales']['cajas_estibas']);
        $h->setCellValue('M' . $fila, $grupo['totales']['cajas_saldos']);
        $h->setCellValue('N' . $fila, $grupo['totales']['unidades']);
        $aplicarFilaDatos($fila, true);
        $fila++;

        $totalEstibas  += $grupo['totales']['cajas_estibas'];
        $totalSaldos   += $grupo['totales']['cajas_saldos'];
        $totalUnidades += $grupo['totales']['unidades'];
    }

    // Total del vehículo: "Total {placa}" en la columna D, igual que el original. El identificador
    // es el mismo que ya lleva cada línea (tipo + número + zona en Nacionales), no el parámetro
    // crudo con el que se pidió la hoja — así el pie coincide con lo que se vio arriba.
    $h->getRowDimension($fila)->setRowHeight($altoDato);
    $h->setCellValue('D' . $fila, 'Total ' . ($grupos[0]['placa'] ?? $placa));
    $h->setCellValue('L' . $fila, $totalEstibas);
    $h->setCellValue('M' . $fila, $totalSaldos);
    $h->setCellValue('N' . $fila, $totalUnidades);
    $aplicarFilaDatos($fila, true);
    $fila += 2;

    // ---------------- CAJAS · Total general ----------------
    $h->getRowDimension($fila)->setRowHeight($altoBloque);
    $h->setCellValue('L' . $fila, 'CAJAS');
    $h->setCellValue('M' . $fila, 'Total general');
    $h->setCellValue('N' . $fila, $totalEstibas + $totalSaldos);
    $h->getStyle("L{$fila}:M{$fila}")->applyFromArray($rotulo(20));
    $h->getStyle("N{$fila}")->applyFromArray($valor(20));
    $fila += 3;

    // ---------------- AUDITORIA ----------------
    $h->getRowDimension($fila)->setRowHeight($altoBloque);
    $h->mergeCells("C{$fila}:N{$fila}");
    $h->setCellValue("C{$fila}", 'AUDITORIA');
    $h->getStyle("C{$fila}:N{$fila}")->applyFromArray($rotulo(20));
    $fila++;

    $h->getRowDimension($fila)->setRowHeight($altoBloque);
    foreach ([['C', 'G', 'RESPONSABLE'], ['H', 'L', 'CAJAS'], ['M', 'N', 'FIRMA']] as [$ini, $fin, $texto]) {
        $h->mergeCells("{$ini}{$fila}:{$fin}{$fila}");
        $h->setCellValue("{$ini}{$fila}", $texto);
        $h->getStyle("{$ini}{$fila}:{$fin}{$fila}")->applyFromArray($rotulo(20));
    }
    $fila++;

    foreach (['ALISTADOR RESPONSABLE 1', 'ALISTADOR RESPONSABLE 2', 'Vo Bo ALMACENISTA'] as $responsable) {
        $h->getRowDimension($fila)->setRowHeight($altoBloque);
        $h->mergeCells("C{$fila}:G{$fila}");
        $h->setCellValue("C{$fila}", $responsable);
        $h->getStyle("C{$fila}:G{$fila}")->applyFromArray($rotulo(20));

        $h->mergeCells("H{$fila}:L{$fila}");
        $h->getStyle("H{$fila}:L{$fila}")->applyFromArray($valor(20, false));
        $h->mergeCells("M{$fila}:N{$fila}");
        $h->getStyle("M{$fila}:N{$fila}")->applyFromArray($valor(20, false));
        $fila++;
    }

    // El archivo de referencia se abre a 25% de zoom (las fuentes son enormes a propósito)
    $h->getSheetView()->setZoomScale(25)->setZoomScaleNormal(25);
    $h->setSelectedCell('C9');

    return $libro;
}

// Rutas de las tres imágenes del encabezado, en un solo lugar para no repetirlas en cada llamador.
function imagenesFormatoP() {
    $base = __DIR__ . '/../../assets/img/';
    return [
        'banner' => $base . 'despacho_banner.png',
        'logo'   => $base . 'nutrium_wordmark.png',
        'codigo' => $base . 'despacho_codigo_version.png',
    ];
}

function nombreArchivoFormatoP($placa) {
    return 'FORMATO_P_' . preg_replace('/[^A-Za-z0-9]/', '', (string) $placa) . '_' . date('Y-m-d') . '.xlsx';
}

// Construye el FORMATO P y lo envía al navegador como descarga .xlsx.
function generarFormatoPDescargable($placa, array $grupos, array $imagenes = null) {
    $libro = construirFormatoP($placa, $grupos, $imagenes ?? imagenesFormatoP());

    // Cualquier byte emitido antes de las cabeceras (un aviso, un espacio suelto) queda dentro del
    // .xlsx y lo deja ilegible: se descarta lo que haya en los búferes abiertos.
    while (ob_get_level() > 0) { ob_end_clean(); }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . nombreArchivoFormatoP($placa) . '"');
    header('Cache-Control: max-age=0');

    (new Xlsx($libro))->save('php://output');
    $libro->disconnectWorksheets();
}
