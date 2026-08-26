<?php
// modules/despacho/helper_formato_p_pdf.php
// Descarga en PDF del "FORMATO P": la hoja de alistamiento que se le entrega al picker.
//
// POR QUÉ ESTE ARCHIVO EXISTE Y NO SE CONVIERTE EL .XLSX
// El primer intento de PDF (2026-08-21) pasaba el libro de helper_formato_p.php por el escritor
// Dompdf de PhpSpreadsheet y salía deforme: ese .xlsx está hecho para verse al 25% de zoom
// (fuentes de 20 a 48pt, filas de 80pt, la columna D de 158 caracteres de ancho), medidas que en un
// PDF —que siempre se renderiza al 100%— desbordaban la hoja y daban trece páginas. Se revirtió.
//
// Acá se hace como el Formato A: una maqueta HTML propia, pensada para papel, pasada por dompdf.
// La INFORMACIÓN y el ORDEN son los mismos del .xlsx (mismos rótulos, mismas 12 columnas, mismos
// subtotales, mismo bloque de auditoría); lo que cambia son las medidas, que acá son de impresión.
// El .xlsx sigue existiendo y se sigue generando con helper_formato_p.php: son caminos separados a
// propósito, cada uno con las medidas que le sirven a su formato.

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/helper_formato_p.php';   // reutiliza imagenesFormatoP() y los verdes

use Dompdf\Dompdf;
use Dompdf\Options;

// dompdf no resuelve rutas http de forma fiable: las imágenes del encabezado van como data URI.
function imagenesFormatoPDataUri() {
    $uris = [];
    foreach (imagenesFormatoP() as $clave => $ruta) {
        $uris[$clave] = is_file($ruta)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($ruta))
            : '';
    }
    return $uris;
}

// CSS de la hoja: solo lo que dompdf entiende, con medidas de impresión.
// Los verdes son los mismos del .xlsx (ver las constantes de helper_formato_p.php).
function cssFormatoPPdf() {
    $verde      = FORMATO_P_VERDE;
    $verdeTotal = FORMATO_P_VERDE_TOTAL;

    return <<<CSS
@page { margin: 10mm 8mm; }
body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; font-size: 7pt; }

/* Encabezado: la píldora verde con la cajita Código/Versión y el logo encima, como en el Excel.
   El original los superpone con anclas flotantes; acá van en position:absolute, que es lo que
   dompdf sí resuelve. La píldora ocupa todo el ancho útil (746pt en carta horizontal con estos márgenes) y su imagen
   es 2217x188, o sea 63pt de alto. El contenedor se fija a esa medida: si se le deja menos, el
   banner lo desborda y tapa la fila de PROCESO. La cajita y el logo se meten en los dos huecos
   blancos que la propia píldora deja (a ~2% y a ~77% de su ancho), como en el Excel. */
.fp-encabezado { position: relative; height: 64pt; margin-bottom: 6px; }
.fp-banner { position: absolute; left: 0; top: 0; width: 100%; height: 63pt; }
.fp-codigo { position: absolute; left: 16pt; top: 22pt; height: 19pt; }
.fp-logo   { position: absolute; left: 583pt; top: 18pt; height: 28pt; }

table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.fp-bloque { margin-bottom: 4px; }
.fp-bloque th, .fp-bloque td {
    border: 1px solid #000; padding: 3px 4px; text-align: center; vertical-align: middle;
    word-wrap: break-word;
}
.fp-rotulo { background: #{$verde}; font-weight: bold; font-size: 7.5pt; }
.fp-valor  { background: #fff; font-weight: bold; height: 18px; }
/* Los recuadros que se llenan a mano durante el alistamiento van vacíos, con más aire para escribir */
.fp-manual { background: #fff; height: 22px; }
.fp-destacado { font-size: 10pt; font-weight: bold; }

/* Tabla de picking. El <thead> se repite solo en cada página nueva: la lista de un vehículo puede
   pasar de una hoja y el alistador necesita los títulos de columna en todas. */
.fp-tabla { margin-bottom: 6px; }
.fp-tabla th, .fp-tabla td {
    border: 1px solid #000; padding: 2px 3px; text-align: center; vertical-align: middle;
    word-wrap: break-word; font-size: 6.5pt;
}
.fp-tabla thead th { background: #{$verde}; font-weight: bold; font-size: 6.5pt; }
.fp-tabla td { height: 15px; }
.fp-texto { text-align: left; }
.fp-total td, .fp-total th { background: #{$verdeTotal}; font-weight: bold; }
.fp-total-vehiculo td, .fp-total-vehiculo th { background: #{$verdeTotal}; font-weight: bold; font-size: 7.5pt; }

/* CAJAS · Total general: alineado a la derecha, como en el Excel */
.fp-cajas { width: 42%; margin: 0 0 10px auto; }
.fp-cajas th, .fp-cajas td {
    border: 1px solid #000; padding: 3px 4px; text-align: center; vertical-align: middle;
}

.fp-auditoria th, .fp-auditoria td {
    border: 1px solid #000; padding: 3px 4px; text-align: center; vertical-align: middle;
}
.fp-auditoria .fp-firma { height: 26px; background: #fff; }
CSS;
}

// Arma el documento HTML completo. $grupos viene de obtenerPickingPorPlaca().
function htmlFormatoPParaPdf($placa, array $grupos) {
    $img = imagenesFormatoPDataUri();
    $esc = function ($v) { return htmlspecialchars((string) $v); };

    // ---------------- Encabezado ----------------
    $html = '<div class="fp-encabezado">';
    if ($img['banner'] !== '') { $html .= '<img class="fp-banner" src="' . $img['banner'] . '">'; }
    if ($img['codigo'] !== '') { $html .= '<img class="fp-codigo" src="' . $img['codigo'] . '">'; }
    if ($img['logo']   !== '') { $html .= '<img class="fp-logo" src="' . $img['logo'] . '">'; }
    $html .= '</div>';

    // ---------------- PROCESO / FECHA DE PROGRAMACION ----------------
    $html .= '<table class="fp-bloque">'
        . '<colgroup><col style="width:18%"><col style="width:32%"><col style="width:22%"><col style="width:28%"></colgroup>'
        . '<tr>'
        . '<th class="fp-rotulo">PROCESO</th>'
        . '<td class="fp-valor fp-destacado">PICKING</td>'
        . '<th class="fp-rotulo">FECHA DE PROGRAMACION</th>'
        . '<td class="fp-valor fp-destacado">' . date('d/m/Y') . '</td>'
        . '</tr></table>';

    // ---------------- Datos del alistamiento (se llenan a mano) ----------------
    // PASILLO / (Todas) es un solo recuadro alto que cubre las tres filas, como en el Excel.
    $filasIzq = ['FECHA DE PICKING', 'ALISTADOR RESPONSABLE 1', 'ALISTADOR RESPONSABLE 2'];
    $filasMed = ['HORA DE INICIO', 'HORA FINAL', ''];

    $html .= '<table class="fp-bloque">'
        . '<colgroup><col style="width:18%"><col style="width:22%"><col style="width:13%">'
        . '<col style="width:17%"><col style="width:15%"><col style="width:15%"></colgroup>';
    foreach ($filasIzq as $i => $etiqueta) {
        $html .= '<tr>'
            . '<th class="fp-rotulo">' . $esc($etiqueta) . '</th>'
            . '<td class="fp-manual"></td>';
        $html .= $filasMed[$i] !== ''
            ? '<th class="fp-rotulo">' . $esc($filasMed[$i]) . '</th>'
            : '<td class="fp-manual"></td>';
        $html .= '<td class="fp-manual"></td>';
        if ($i === 0) {
            $html .= '<th class="fp-rotulo" rowspan="3">PASILLO</th>'
                . '<td class="fp-valor fp-destacado" rowspan="3">(Todas)</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</table>';

    // ---------------- Tabla de picking ----------------
    // Las mismas 12 columnas y en el mismo orden que el .xlsx.
    $anchos = ['7%', '7%', '5%', '5%', '9%', '21%', '7%', '8%', '8%', '8%', '7%', '8%'];
    $encabezados = ['CODIGO VEHICULO', 'PLACA', 'CLIENTE', 'SKU', 'EAN', 'TEXTO', 'LOTE',
                    'FECHA DE VENCIMIENTO', 'UBICACIÓN', 'CAJAS X ESTIBAS', 'CAJAS SALDOS',
                    'UND X FACTURAR'];

    $html .= '<table class="fp-tabla"><colgroup>';
    foreach ($anchos as $a) { $html .= '<col style="width:' . $a . '">'; }
    $html .= '</colgroup><thead><tr>';
    foreach ($encabezados as $texto) { $html .= '<th>' . $esc($texto) . '</th>'; }
    $html .= '</tr></thead><tbody>';

    $totalEstibas = 0.0; $totalSaldos = 0.0; $totalUnidades = 0.0;

    foreach ($grupos as $grupo) {
        foreach ($grupo['lineas'] as $l) {
            // CODIGO VEHICULO va vacío: en el archivo de referencia tampoco viene cargado.
            $html .= '<tr>'
                . '<td></td>'
                . '<td>' . $esc($l['placa']) . '</td>'
                . '<td>' . $esc($grupo['consecutivo']) . '</td>'
                . '<td>' . $esc($l['material']) . '</td>'
                . '<td>' . $esc($l['ean13'] ?? '') . '</td>'
                . '<td class="fp-texto">' . $esc($l['texto_breve'] ?? '') . '</td>'
                . '<td>' . $esc($l['lote'] ?? '') . '</td>'
                . '<td>' . (!empty($l['fecha_vencimiento']) ? date('d/m/Y', strtotime($l['fecha_vencimiento'])) : '') . '</td>'
                . '<td>' . $esc($l['ubicacion'] ?? '') . '</td>'
                . '<td>' . number_format((float) $l['cajas_estibas'], 0) . '</td>'
                . '<td>' . number_format((float) $l['cajas_saldos'], 0) . '</td>'
                . '<td>' . number_format((float) $l['unidades'], 0) . '</td>'
                . '</tr>';
        }

        // Subtotal del cliente: la placa se repite y el "Total N" al lado, como el original
        $html .= '<tr class="fp-total">'
            . '<td></td>'
            . '<td>' . $esc($grupo['lineas'][0]['placa'] ?? $placa) . '</td>'
            . '<td colspan="7" class="fp-texto">Total ' . $esc($grupo['consecutivo'])
            . ' &nbsp;&mdash;&nbsp; ' . $esc($grupo['cliente'] ?? '') . '</td>'
            . '<td>' . number_format((float) $grupo['totales']['cajas_estibas'], 0) . '</td>'
            . '<td>' . number_format((float) $grupo['totales']['cajas_saldos'], 0) . '</td>'
            . '<td>' . number_format((float) $grupo['totales']['unidades'], 0) . '</td>'
            . '</tr>';

        $totalEstibas  += (float) $grupo['totales']['cajas_estibas'];
        $totalSaldos   += (float) $grupo['totales']['cajas_saldos'];
        $totalUnidades += (float) $grupo['totales']['unidades'];
    }

    if (empty($grupos)) {
        $html .= '<tr><td colspan="12">Este vehículo no tiene líneas de picking.</td></tr>';
    }

    $html .= '<tr class="fp-total-vehiculo">'
        . '<td colspan="9" class="fp-texto">Total ' . $esc($placa) . '</td>'
        . '<td>' . number_format($totalEstibas, 0) . '</td>'
        . '<td>' . number_format($totalSaldos, 0) . '</td>'
        . '<td>' . number_format($totalUnidades, 0) . '</td>'
        . '</tr></tbody></table>';

    // ---------------- CAJAS · Total general ----------------
    $html .= '<table class="fp-cajas"><tr>'
        . '<th class="fp-rotulo">CAJAS</th>'
        . '<th class="fp-rotulo">Total general</th>'
        . '<td class="fp-valor">' . number_format($totalEstibas + $totalSaldos, 0) . '</td>'
        . '</tr></table>';

    // ---------------- AUDITORIA ----------------
    $html .= '<table class="fp-auditoria">'
        . '<colgroup><col style="width:40%"><col style="width:36%"><col style="width:24%"></colgroup>'
        . '<tr><th class="fp-rotulo" colspan="3">AUDITORIA</th></tr>'
        . '<tr><th class="fp-rotulo">RESPONSABLE</th><th class="fp-rotulo">CAJAS</th>'
        . '<th class="fp-rotulo">FIRMA</th></tr>';
    foreach (['ALISTADOR RESPONSABLE 1', 'ALISTADOR RESPONSABLE 2', 'Vo Bo ALMACENISTA'] as $responsable) {
        $html .= '<tr>'
            . '<th class="fp-rotulo">' . $esc($responsable) . '</th>'
            . '<td class="fp-firma"></td><td class="fp-firma"></td>'
            . '</tr>';
    }
    $html .= '</table>';

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>'
        . cssFormatoPPdf() . '</style></head><body>' . $html . '</body></html>';
}

function nombreArchivoFormatoPPdf($placa) {
    return 'FORMATO_P_' . preg_replace('/[^A-Za-z0-9]/', '', (string) $placa) . '_' . date('Y-m-d') . '.pdf';
}

// Construye el PDF en memoria. Separado del envío al navegador a propósito: así se puede generar y
// revisar el archivo sin emitir cabeceras (que en CLI ensucian la salida y corrompen el binario).
function construirFormatoPPdf($placa, array $grupos) {
    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);   // las imágenes van como data URI, no hace falta red
    $opciones->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml(htmlFormatoPParaPdf($placa, $grupos), 'UTF-8');
    // Horizontal, como el Formato A: en vertical las 12 columnas quedan ilegibles
    $dompdf->setPaper('letter', 'landscape');
    $dompdf->render();

    return $dompdf;
}

// Genera el PDF y lo manda al navegador como descarga.
function generarFormatoPPdfDescargable($placa, array $grupos) {
    $dompdf = construirFormatoPPdf($placa, $grupos);

    // Cualquier byte emitido antes (un aviso, un espacio suelto) corrompe el PDF
    while (ob_get_level() > 0) { ob_end_clean(); }

    $dompdf->stream(nombreArchivoFormatoPPdf($placa), ['Attachment' => true]);
}
