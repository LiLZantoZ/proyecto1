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

/* Encabezado: la píldora verde con la cajita Código/Versión metida en su hueco izquierdo y el
   logo en el derecho, como en la hoja original.
   Los dos huecos vienen recortados en el propio PNG del banner (son transparentes, no blancos).
   Medidos sobre esa imagen de 2217x188: el hueco izquierdo va del 0.86% al 13.35% del ancho y el
   derecho del 69.73% al 99.01%, los dos entre el 15.96% y el 82.98% del alto. Con la píldora a
   746pt (el ancho útil de una carta horizontal con estos márgenes) eso da 6.4..99.6pt y
   520.2..738.6pt en horizontal, y 10.1..52.5pt en vertical. Si se cambia el ancho de la píldora
   hay que rehacer esta cuenta o la cajita y el logo quedan montados sobre el verde — que es
   justo lo que pasaba antes: el logo arrancaba en 605pt y se salía por la punta derecha.
   El alto del contenedor (64pt) tiene que seguir siendo >= al del banner: con menos, el banner
   lo desborda y tapa la fila de PROCESO.
   La cajita va como TEXTO y no como imagen a propósito: el PNG que se recortó del Excel mide
   455x103 y, reducido a los ~19pt de alto que entran acá, quedaba borroso e ilegible. */
.fp-encabezado { position: relative; height: 64pt; margin-bottom: 6px; }
.fp-banner { position: absolute; left: 0; top: 0; width: 746pt; height: 63pt; }
/* Cajita centrada dentro del hueco (medido sobre el PDF ya renderizado, no calculado a ojo).
   Dos cosas que no son obvias:
   1) La punta izquierda del hueco es un semicírculo de 21.2pt de radio. A la altura de las
      esquinas de la cajita (±12.65pt del centro) el blanco aprovechable no empieza en 6.4pt sino
      en 10.7pt, así que "centrar" no es poner el left en la mitad del hueco: quedaría pegada a
      la curva. Con estas medidas el aire es de ~5.5pt contra la curva, 5pt contra el verde de la
      derecha y 8.3pt arriba y abajo.
   2) dompdf suma el relleno y el borde POR FUERA del width/height, así que la cajita mide
      72 + 5 de relleno + 1.5 de borde = 78.5pt de ancho, y 18 + 6 + 1.5 = 25.5pt de alto.
   El ancho útil para el texto (72pt) tiene que dejarle aire a "Código: NG-F-LOG-011", que a 6pt
   mide 63.7pt: con menos margen que ese, dompdf lo parte en dos renglones y el segundo se sale
   por debajo del borde. Si se cambia el texto, el tamaño de letra o el relleno, hay que rehacer
   las dos cuentas. */
.fp-codigo {
    position: absolute; left: 15.9pt; top: 18.3pt; width: 72pt; height: 18pt;
    border: 0.75pt solid #000; background: #fff;
    padding: 3pt 2pt 3pt 3pt; font-size: 6pt; line-height: 9pt; text-align: left;
}
.fp-logo { position: absolute; left: 550pt; top: 16pt; height: 30pt; }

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
/* 6pt en los datos y 5.5pt en los títulos: son las medidas más grandes con las que las 12
   columnas entran sin partir palabras por la mitad ("VENCIMIEN/TO", "FACTU/RAR"), que es como
   quedaba a 6.5pt. */
.fp-tabla th, .fp-tabla td {
    border: 1px solid #000; padding: 2px 3px; text-align: center; vertical-align: middle;
    word-wrap: break-word; font-size: 6pt;
}
.fp-tabla thead th { background: #{$verde}; font-weight: bold; font-size: 5.5pt; }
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

// Arma el documento HTML completo. $grupos viene de obtenerPickingPorPlaca() o, para un
// despacho que ya salió, de pickingDeFormatoA().
//
// $opciones solo hace falta al rehacer la hoja desde el Historial:
//   'fecha'      -> la fecha de programación del control (AAAA-MM-DD) en vez de la de hoy, para
//                   que la hoja reimpresa diga el día en que se armó y no el día en que se bajó.
//   'nacionales' -> el tipo del control. Sin esto manda el de la sesión, que para quien ve los
//                   dos tipos (Administrador) no dice nada del despacho que se está reimprimiendo.
function htmlFormatoPParaPdf($placa, array $grupos, array $opciones = []) {
    $img = imagenesFormatoPDataUri();
    $esc = function ($v) { return htmlspecialchars((string) $v); };

    // ---------------- Encabezado ----------------
    // El código y la versión son los del control documental de la empresa, los mismos que ya
    // muestra el Formato A (ver hoja_formato_a.php): se escriben acá y no se leen de la imagen.
    $html = '<div class="fp-encabezado">';
    if ($img['banner'] !== '') { $html .= '<img class="fp-banner" src="' . $img['banner'] . '">'; }
    $html .= '<div class="fp-codigo">Código: NG-F-LOG-011<br>Versión: 002</div>';
    if ($img['logo'] !== '') { $html .= '<img class="fp-logo" src="' . $img['logo'] . '">'; }
    $html .= '</div>';

    // ---------------- PROCESO / FECHA DE PROGRAMACION ----------------
    $html .= '<table class="fp-bloque">'
        . '<colgroup><col style="width:18%"><col style="width:32%"><col style="width:22%"><col style="width:28%"></colgroup>'
        . '<tr>'
        . '<th class="fp-rotulo">PROCESO</th>'
        . '<td class="fp-valor fp-destacado">PICKING</td>'
        . '<th class="fp-rotulo">FECHA DE PROGRAMACION</th>'
        . '<td class="fp-valor fp-destacado">' . fechaFormatoPPdf($opciones, 'd/m/Y') . '</td>'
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
    //
    // En NACIONALES la quinta columna no es el EAN sino el nombre del cliente: así viene la hoja
    // de esa operación (pedido del usuario, 2026-08-28), donde el alistador arma varios clientes
    // en el mismo vehículo y necesita leer a quién va cada línea. La hoja de Locales salió del
    // Excel "CONSOLIDADOS PLANILLA LOCALES", que sí trae EAN, y se deja como estaba.
    //
    // Los anchos salen de medir la hoja de referencia columna por columna. Importan: con los
    // anteriores, PLACA (7%) y TEXTO (21%) partían su contenido en tres renglones y las filas
    // quedaban altísimas. Con PLACA al 20% y TEXTO al 21% cada línea entra en un solo renglón.
    $esNacionales = $opciones['nacionales'] ?? (tipoDespachoActual() === 'Nacionales');
    $anchos = $esNacionales
        ? ['5%', '20%', '4%', '4%', '14%', '20%', '6%', '6%', '7%', '5%', '4%', '5%']
        : ['7%', '7%',  '5%', '5%', '9%',  '21%', '7%', '8%', '8%', '8%', '7%', '8%'];
    $encabezados = ['CODIGO VEHICULO', 'PLACA', 'CLIENTE', 'SKU',
                    $esNacionales ? 'CLIENTE' : 'EAN',
                    'TEXTO', 'LOTE', 'FECHA DE VENCIMIENTO', 'UBICACIÓN', 'CAJAS X ESTIBAS',
                    'CAJAS SALDOS', 'UND X FACTURAR'];

    // El ancho va en cada <th> y NO en un <colgroup>: dompdf ignora el width de los <col> y
    // repartía las 12 columnas en partes iguales, que es lo que dejaba PLACA y TEXTO tan angostas
    // que partían el contenido en cuatro renglones. Con table-layout:fixed, mandan estos <th>.
    $html .= '<table class="fp-tabla"><thead><tr>';
    foreach ($encabezados as $i => $texto) {
        $html .= '<th style="width:' . $anchos[$i] . '">' . $esc($texto) . '</th>';
    }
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
                . '<td>' . $esc($esNacionales ? ($grupo['cliente'] ?? '') : ($l['ean13'] ?? '')) . '</td>'
                // La hoja de Nacionales centra la descripción; la de Locales la alinea a la
                // izquierda porque ahí la columna es más angosta y el texto sí parte en renglones.
                . '<td' . ($esNacionales ? '' : ' class="fp-texto"') . '>' . $esc($l['texto_breve'] ?? '') . '</td>'
                . '<td>' . $esc($l['lote'] ?? '') . '</td>'
                . '<td>' . (!empty($l['fecha_vencimiento']) ? date('d/m/Y', strtotime($l['fecha_vencimiento'])) : '') . '</td>'
                . '<td>' . $esc($l['ubicacion'] ?? '') . '</td>'
                . '<td>' . number_format((float) $l['cajas_estibas'], 0) . '</td>'
                . '<td>' . number_format((float) $l['cajas_saldos'], 0) . '</td>'
                . '<td>' . number_format((float) $l['unidades'], 0) . '</td>'
                . '</tr>';
        }

        // Subtotal del cliente: la placa se repite y el "Total N" cae en la columna CLIENTE, que
        // es donde lo pone la dinámica original. En Nacionales el nombre del cliente queda en su
        // propia columna (la quinta), no pegado al "Total N".
        $html .= '<tr class="fp-total">'
            . '<td></td>'
            . '<td>' . $esc($grupo['lineas'][0]['placa'] ?? $placa) . '</td>';
        $html .= $esNacionales
            ? '<td>Total ' . $esc($grupo['consecutivo']) . '</td>'
                . '<td></td>'
                . '<td>' . $esc($grupo['cliente'] ?? '') . '</td>'
                . '<td colspan="4"></td>'
            : '<td colspan="7" class="fp-texto">Total ' . $esc($grupo['consecutivo'])
                . ' &nbsp;&mdash;&nbsp; ' . $esc($grupo['cliente'] ?? '') . '</td>';
        $html .= '<td>' . number_format((float) $grupo['totales']['cajas_estibas'], 0) . '</td>'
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

    // El identificador es el mismo que ya lleva cada línea (tipo + número + zona en Nacionales),
    // no el parámetro crudo con el que se pidió la hoja — así el pie coincide con lo de arriba.
    // $grupos podría venir vacío (caso ya cubierto arriba con su propio aviso): ahí se cae al
    // parámetro crudo, que es lo único que hay.
    $html .= '<tr class="fp-total-vehiculo">'
        . '<td colspan="9" class="fp-texto">Total ' . $esc($grupos[0]['placa'] ?? $placa) . '</td>'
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

// La fecha que lleva la hoja: la del control si se rehace desde el Historial, si no la de hoy.
function fechaFormatoPPdf(array $opciones, $formato) {
    $fecha = !empty($opciones['fecha']) ? strtotime($opciones['fecha']) : false;
    return date($formato, $fecha !== false ? $fecha : time());
}

function nombreArchivoFormatoPPdf($placa, array $opciones = []) {
    return 'FORMATO_P_' . preg_replace('/[^A-Za-z0-9]/', '', (string) $placa) . '_' . fechaFormatoPPdf($opciones, 'Y-m-d') . '.pdf';
}

// Construye el PDF en memoria. Separado del envío al navegador a propósito: así se puede generar y
// revisar el archivo sin emitir cabeceras (que en CLI ensucian la salida y corrompen el binario).
function construirFormatoPPdf($placa, array $grupos, array $opcionesHoja = []) {
    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);   // las imágenes van como data URI, no hace falta red
    $opciones->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml(htmlFormatoPParaPdf($placa, $grupos, $opcionesHoja), 'UTF-8');
    // Horizontal, como el Formato A: en vertical las 12 columnas quedan ilegibles
    $dompdf->setPaper('letter', 'landscape');
    $dompdf->render();

    return $dompdf;
}

// Genera el PDF y lo manda al navegador como descarga.
function generarFormatoPPdfDescargable($placa, array $grupos, array $opciones = []) {
    $dompdf = construirFormatoPPdf($placa, $grupos, $opciones);

    // Cualquier byte emitido antes (un aviso, un espacio suelto) corrompe el PDF
    while (ob_get_level() > 0) { ob_end_clean(); }

    $dompdf->stream(nombreArchivoFormatoPPdf($placa, $opciones), ['Attachment' => true]);
}
