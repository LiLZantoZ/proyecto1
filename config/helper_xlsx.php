<?php
// config/helper_xlsx.php
// Generador reutilizable de archivos .xlsx reales (formato OOXML nativo de Excel,
// sin advertencias de "el formato no coincide con la extensión"), con título,
// logo embebido, encabezados en negrita y bordes en toda la tabla.
// Soporta una o varias hojas (generarXlsxDescargable = 1 hoja; generarXlsxMultiHojaDescargable
// = N hojas, ej. "Productos" + "Skus" en un mismo archivo).

// Escapa texto para insertarlo de forma segura dentro de XML (OOXML)
function xmlEscape($texto) {
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

// Convierte un índice de columna base 0 a su letra de Excel (0 => A, 1 => B, ..., 26 => AA)
function columnaExcel($indice) {
    $letra = '';
    $indice++;
    while ($indice > 0) {
        $resto = ($indice - 1) % 26;
        $letra = chr(65 + $resto) . $letra;
        $indice = intdiv($indice - 1, 26);
    }
    return $letra;
}

// Escribe el XML de UNA hoja (worksheets/sheetN.xml) directamente en $rutaSheet.
//
// ESCRIBE A DISCO EN VEZ DE DEVOLVER UNA CADENA, y no es un capricho.
//
// $filas acepta cualquier iterable, incluido un Generator que vaya leyendo de la base fila
// por fila. El archivo mensual de trazabilidad puede tener 175.000 acciones y el XML de una
// hoja así pesa unos 60 MB; juntarlo en una variable —más el arreglo de filas que lo
// alimenta— se lleva varios cientos de megas y choca contra el memory_limit de cualquier
// hosting compartido. Y choca de madrugada, en el cron, sin nadie mirando.
//
// Se escribe en dos pasadas porque el atributo <dimension> del encabezado necesita saber
// cuál fue la ÚLTIMA fila, y eso recién se sabe al terminar: primero las filas van a un
// archivo aparte, después se arma el definitivo copiando ese pedazo en el medio.
function escribirHojaXmlEnArchivo($rutaSheet, $titulo, $encabezados, $filas, $anchosColumnas, $conLogo) {
    $numColumnas = count($encabezados);
    $colLetras = [];
    for ($i = 0; $i < $numColumnas; $i++) {
        $colLetras[] = columnaExcel($i);
    }

    $colTituloFin = $numColumnas > 1 ? $colLetras[$numColumnas - 2] : $colLetras[0];
    $colLogo = $colLetras[$numColumnas - 1];

    $rutaFilas = $rutaSheet . '.filas';
    $fFilas = fopen($rutaFilas, 'w');
    if ($fFilas === false) {
        throw new RuntimeException("No se pudo escribir la hoja en {$rutaFilas}");
    }

    try {
        // Fila 1: título (combinado) + celda del logo en la última columna
        $cabecera = '<row r="1" ht="40" customHeight="1">'
            . '<c r="A1" t="inlineStr" s="1"><is><t xml:space="preserve">' . xmlEscape($titulo) . '</t></is></c>'
            . ($conLogo ? '<c r="' . $colLogo . '1" s="4"/>' : '')
            . '</row>';

        // Fila 2: encabezados de columna
        $cabecera .= '<row r="2">';
        foreach ($encabezados as $i => $texto) {
            $cabecera .= '<c r="' . $colLetras[$i] . '2" t="inlineStr" s="2"><is><t xml:space="preserve">' . xmlEscape($texto) . '</t></is></c>';
        }
        $cabecera .= '</row>';
        fwrite($fFilas, $cabecera);

        // Filas de datos
        $numFila = 3;
        foreach ($filas as $fila) {
            $xml = '<row r="' . $numFila . '">';
            foreach (array_values($fila) as $i => $valor) {
                if (!isset($colLetras[$i])) continue;
                $xml .= '<c r="' . $colLetras[$i] . $numFila . '" t="inlineStr" s="3"><is><t xml:space="preserve">' . xmlEscape($valor) . '</t></is></c>';
            }
            $xml .= '</row>';
            fwrite($fFilas, $xml);
            $numFila++;
        }

        if ($numFila === 3) {
            fwrite($fFilas, '<row r="3"><c r="A3" t="inlineStr" s="3"><is><t xml:space="preserve">No hay datos para exportar.</t></is></c></row>');
            $numFila++;
        }
    } finally {
        fclose($fFilas);
    }

    $ultimaFila = $numFila - 1;
    $ultimaColumna = $colLetras[$numColumnas - 1];

    $colsXml = '<cols>';
    for ($i = 0; $i < $numColumnas; $i++) {
        $ancho = $anchosColumnas[$i] ?? 20;
        $colsXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $ancho . '" customWidth="1"/>';
    }
    $colsXml .= '</cols>';

    $mergeXml = $numColumnas > 1
        ? '<mergeCells count="1"><mergeCell ref="A1:' . $colTituloFin . '1"/></mergeCells>'
        : '';

    $drawingRef = $conLogo ? '<drawing r:id="rId1"/>' : '';

    $fHoja = fopen($rutaSheet, 'w');
    if ($fHoja === false) {
        @unlink($rutaFilas);
        throw new RuntimeException("No se pudo escribir la hoja en {$rutaSheet}");
    }

    try {
        fwrite($fHoja, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $ultimaColumna . $ultimaFila . '"/>'
            . $colsXml
            . '<sheetData>');

        // stream_copy_to_stream copia de a pedazos: nunca tiene el XML entero en memoria
        $fLectura = fopen($rutaFilas, 'r');
        stream_copy_to_stream($fLectura, $fHoja);
        fclose($fLectura);

        fwrite($fHoja, '</sheetData>' . $mergeXml . $drawingRef . '</worksheet>');
    } finally {
        fclose($fHoja);
        @unlink($rutaFilas);
    }

    return $ultimaFila;
}

// Arma un .xlsx con UNA O VARIAS hojas y lo ESCRIBE EN $rutaDestino.
// $hojas: array de ['nombreHoja'=>, 'titulo'=>, 'encabezados'=>, 'filas'=>, 'anchosColumnas'=>(opcional)].
// $logoPath: ruta a una imagen (opcional), se incrusta solo en la PRIMERA hoja.
//
// Acá vive todo el armado. La versión descargable de más abajo es una envoltura que llama a
// esta con un archivo temporal y después lo manda al navegador. La separación existe porque
// el archivador mensual de Trazabilidad corre en un cron, sin navegador ni petición HTTP: no
// puede mandar cabeceras ni hacer exit(), necesita el archivo quieto en una carpeta.
// Por lo mismo acá se lanzan excepciones en vez de responder un HTTP 500: quien la llame
// decide si eso es una pantalla de error o una línea en el log del cron.
function escribirXlsxEnArchivo($rutaDestino, array $hojas, $logoPath = null) {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException("No se pudo generar el Excel: la extensión 'zip' de PHP no está habilitada en el servidor.");
    }
    if (empty($hojas)) {
        throw new InvalidArgumentException('No hay hojas para generar el Excel.');
    }
    $tieneLogo = !empty($logoPath) && file_exists($logoPath);

    // ---------- xl/styles.xml (compartido entre todas las hojas) ----------
    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="16"/><color rgb="FF1F4E78"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF1F4E78"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF2E7D32"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color indexed="64"/></left><right style="thin"><color indexed="64"/></right><top style="thin"><color indexed="64"/></top><bottom style="thin"><color indexed="64"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="5">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="1" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="2" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>'
        . '</cellXfs>'
        . '</styleSheet>';

    // ---------- una hoja por elemento de $hojas ----------
    $numHojas = count($hojas);
    $sheetsXml = '';
    $workbookRelsXml = '';
    $contentTypesSheets = '';

    foreach ($hojas as $i => $hoja) {
        $numHoja = $i + 1;
        $conLogoEstaHoja = $tieneLogo && $i === 0;

        $sheetsXml .= '<sheet name="' . xmlEscape($hoja['nombreHoja']) . '" sheetId="' . $numHoja . '" r:id="rId' . $numHoja . '"/>';
        $workbookRelsXml .= '<Relationship Id="rId' . $numHoja . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $numHoja . '.xml"/>';
        $contentTypesSheets .= '<Override PartName="/xl/worksheets/sheet' . $numHoja . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    // rId de styles.xml va después de todas las hojas
    $rIdStyles = $numHojas + 1;
    $workbookRelsXml .= '<Relationship Id="rId' . $rIdStyles . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $sheetsXml . '</sheets>'
        . '</workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $workbookRelsXml
        . '</Relationships>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="png" ContentType="image/png"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . $contentTypesSheets
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . ($tieneLogo ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : '')
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    // Relación e imagen del logo, solo para la hoja 1
    $primerHoja = $hojas[0];
    $numColumnasPrimerHoja = count($primerHoja['encabezados']);
    $colIndiceLogo = $numColumnasPrimerHoja - 1;

    $sheetRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
        . '</Relationships>';

    $drawingXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<xdr:oneCellAnchor>'
        . '<xdr:from><xdr:col>' . $colIndiceLogo . '</xdr:col><xdr:colOff>19050</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>19050</xdr:rowOff></xdr:from>'
        . '<xdr:ext cx="704850" cy="457200"/>'
        . '<xdr:pic>'
        . '<xdr:nvPicPr><xdr:cNvPr id="2" name="Logo"/><xdr:cNvPicPr/></xdr:nvPicPr>'
        . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
        . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="704850" cy="457200"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
        . '</xdr:pic>'
        . '<xdr:clientData/>'
        . '</xdr:oneCellAnchor>'
        . '</xdr:wsDr>';

    $drawingRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/image1.png"/>'
        . '</Relationships>';

    // ---------- armar el .xlsx (zip) ----------
    $zip = new ZipArchive();
    if ($zip->open($rutaDestino, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
        throw new RuntimeException("No se pudo crear el archivo Excel en {$rutaDestino}");
    }

    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/styles.xml', $stylesXml);

    // Cada hoja se escribe primero como archivo suelto y se mete al zip con addFile(), no con
    // addFromString(): así el XML de la hoja —que en un mes cargado de trazabilidad son unos
    // 60 MB— nunca pasa entero por memoria. ZipArchive lee esos archivos recién en close(),
    // por eso se borran después y no acá.
    $sheetsTemporales = [];
    foreach ($hojas as $i => $hoja) {
        $numHoja = $i + 1;
        $conLogoEstaHoja = $tieneLogo && $i === 0;

        $rutaSheet = $rutaDestino . '.sheet' . $numHoja;
        escribirHojaXmlEnArchivo(
            $rutaSheet,
            $hoja['titulo'],
            $hoja['encabezados'],
            $hoja['filas'],
            $hoja['anchosColumnas'] ?? [],
            $conLogoEstaHoja
        );
        $sheetsTemporales[] = $rutaSheet;
        $zip->addFile($rutaSheet, 'xl/worksheets/sheet' . $numHoja . '.xml');

        if ($conLogoEstaHoja) {
            $zip->addFromString('xl/worksheets/_rels/sheet' . $numHoja . '.xml.rels', $sheetRels);
        }
    }

    if ($tieneLogo) {
        $zip->addFromString('xl/drawings/drawing1.xml', $drawingXml);
        $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $drawingRels);
        $zip->addFile($logoPath, 'xl/media/image1.png');
    }

    $zip->close();

    foreach ($sheetsTemporales as $temporal) {
        @unlink($temporal);
    }

    return $rutaDestino;
}

// Genera y envía al navegador un .xlsx descargable con UNA O VARIAS hojas.
// Mismos parámetros que escribirXlsxEnArchivo, más el nombre con el que se descarga.
function generarXlsxMultiHojaDescargable($nombreArchivo, array $hojas, $logoPath = null) {
    $rutaTemporal = tempnam(sys_get_temp_dir(), 'xlsx');

    try {
        escribirXlsxEnArchivo($rutaTemporal, $hojas, $logoPath);
    } catch (Exception $e) {
        // Se mantiene el comportamiento de antes para las pantallas: un 500 con el motivo
        // en texto plano, en vez de una excepción sin manejar delante del usuario.
        @unlink($rutaTemporal);
        http_response_code(500);
        echo $e->getMessage();
        exit();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . filesize($rutaTemporal));
    header('Pragma: no-cache');
    header('Expires: 0');

    readfile($rutaTemporal);
    unlink($rutaTemporal);
    exit();
}

// Genera y envía al navegador un .xlsx descargable de UNA sola hoja (atajo sobre
// generarXlsxMultiHojaDescargable, se mantiene por compatibilidad con los llamadores existentes).
// $encabezados: array de nombres de columna.
// $filas: array de arrays (cada uno con la misma cantidad de valores que $encabezados).
// $logoPath: ruta a una imagen (opcional) que se incrusta en la última columna de la fila 1.
// $anchosColumnas: array opcional [indice => ancho] para ajustar el ancho de columnas.
function generarXlsxDescargable($nombreArchivo, $tituloHoja, $titulo, $encabezados, $filas, $logoPath = null, $anchosColumnas = []) {
    generarXlsxMultiHojaDescargable($nombreArchivo, [
        [
            'nombreHoja'     => $tituloHoja,
            'titulo'         => $titulo,
            'encabezados'    => $encabezados,
            'filas'          => $filas,
            'anchosColumnas' => $anchosColumnas,
        ],
    ], $logoPath);
}
?>
