<?php
// modules/despacho/helper_programacion_pdf.php
// Descarga en PDF de la Programación del día, partida en los mismos dos grupos que muestra la
// pantalla: lo que todavía no tiene vehículo y lo que ya está programado.
//
// Sigue el camino del Formato A y del Formato P: maqueta HTML propia pensada para papel, pasada por
// dompdf. A diferencia de esos dos, esta pantalla NO replica ninguna hoja del Excel del cliente —
// es una vista del software— así que el encabezado no lleva la cajita de Código/Versión (ese código
// identifica al formato de picking, ponerlo acá sería atribuirle a este papel un código que no es).
//
// El agrupado y los totales salen de agruparPedidosPorProgramacion(), el mismo que usa la vista:
// si el PDF y la pantalla difirieran, no habría forma de saber cuál de los dos miente.

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/model_despacho.php';
require_once __DIR__ . '/helper_formato_p.php';   // reutiliza imagenesFormatoP() y los verdes

use Dompdf\Dompdf;
use Dompdf\Options;

function cssProgramacionPdf() {
    $verde      = FORMATO_P_VERDE;
    $verdeTotal = FORMATO_P_VERDE_TOTAL;
    $ambar      = 'FDEBC8';   // el mismo tono con el que la pantalla marca lo pendiente

    return <<<CSS
@page { margin: 10mm 8mm; }
body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; font-size: 7pt; }

/* Mismo encabezado que el Formato P: la píldora ocupa el ancho útil (746pt en carta horizontal con
   estos márgenes) y su imagen es 2217x188, o sea 63pt de alto. Si al contenedor se le da menos, el
   banner lo desborda y tapa la primera fila. */
.pr-encabezado { position: relative; height: 64pt; margin-bottom: 8px; }
.pr-banner { position: absolute; left: 0; top: 0; width: 100%; height: 63pt; }
.pr-logo   { position: absolute; left: 583pt; top: 18pt; height: 28pt; }
/* La píldora deja dos huecos blancos. En el Formato P el de la izquierda lleva la cajita de
   Código/Versión; acá va la fecha, que es el dato que identifica a esta hoja. */
.pr-fecha {
    position: absolute; left: 14pt; top: 24pt; width: 84pt;
    text-align: center; font-size: 8.5pt; font-weight: bold;
}
.pr-titulo {
    position: absolute; left: 120pt; top: 22pt; width: 400pt;
    text-align: center; color: #fff; font-size: 13pt; font-weight: bold;
}

table { width: 100%; border-collapse: collapse; table-layout: fixed; }

.pr-resumen { margin-bottom: 8px; }
.pr-resumen th, .pr-resumen td {
    border: 1px solid #000; padding: 3px 5px; text-align: center; vertical-align: middle;
}
.pr-resumen th { background: #{$verde}; font-weight: bold; font-size: 7.5pt; }
.pr-resumen td { font-size: 9pt; font-weight: bold; }

/* Franja de grupo: ámbar lo que falta programar, verde lo que ya está, igual que en pantalla */
.pr-grupo { margin-top: 4px; }
.pr-grupo td {
    border: 1px solid #000; padding: 5px 6px; font-size: 9pt; font-weight: bold;
    letter-spacing: 0.04em;
}
.pr-grupo-pendientes td  { background: #{$ambar}; }
.pr-grupo-programados td { background: #{$verde}; }
.pr-grupo-resumen { font-weight: normal; font-size: 7.5pt; }

.pr-tabla { margin-bottom: 10px; }
.pr-tabla th, .pr-tabla td {
    border: 1px solid #000; padding: 2px 3px; text-align: center; vertical-align: middle;
    word-wrap: break-word; font-size: 6.5pt;
}
.pr-tabla thead th { background: #{$verde}; font-weight: bold; }
.pr-tabla td { height: 14px; }
.pr-izq { text-align: left; }
.pr-total td { background: #{$verdeTotal}; font-weight: bold; font-size: 7.5pt; }
.pr-vacio td { font-style: italic; padding: 6px; }

.pr-pie { margin-top: 4px; font-size: 6.5pt; color: #555; text-align: right; }
CSS;
}

// Arma el documento HTML completo. $pedidos viene de obtenerPedidosDespacho().
function htmlProgramacionParaPdf(array $pedidos) {
    $grupos = agruparPedidosPorProgramacion($pedidos);
    $esc = function ($v) { return htmlspecialchars((string) $v); };
    $fecha = function ($d) { return !empty($d) ? date('d/m/Y', strtotime($d)) : ''; };

    // dompdf no resuelve rutas http de forma fiable: las imágenes van como data URI
    $rutas = imagenesFormatoP();
    $dataUri = function ($clave) use ($rutas) {
        return isset($rutas[$clave]) && is_file($rutas[$clave])
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($rutas[$clave]))
            : '';
    };

    // ---------------- Encabezado ----------------
    $html = '<div class="pr-encabezado">';
    if (($b = $dataUri('banner')) !== '') { $html .= '<img class="pr-banner" src="' . $b . '">'; }
    $html .= '<div class="pr-fecha">' . date('d/m/Y') . '</div>';
    $html .= '<div class="pr-titulo">PROGRAMACIÓN DE DESPACHO</div>';
    if (($l = $dataUri('logo')) !== '') { $html .= '<img class="pr-logo" src="' . $l . '">'; }
    $html .= '</div>';

    // ---------------- Resumen del día ----------------
    $totalPeso  = $grupos['pendientes']['peso']  + $grupos['programados']['peso'];
    $totalCajas = $grupos['pendientes']['cajas'] + $grupos['programados']['cajas'];

    $html .= '<table class="pr-resumen">'
        . '<tr><th>FECHA</th><th>PEDIDOS DEL DÍA</th><th>SIN VEHÍCULO</th>'
        . '<th>PROGRAMADOS</th><th>PESO TOTAL (kg)</th><th>CAJAS TOTALES</th></tr>'
        . '<tr>'
        . '<td>' . date('d/m/Y') . '</td>'
        . '<td>' . count($pedidos) . '</td>'
        . '<td>' . count($grupos['pendientes']['pedidos']) . '</td>'
        . '<td>' . count($grupos['programados']['pedidos']) . '</td>'
        . '<td>' . number_format($totalPeso, 1) . '</td>'
        . '<td>' . number_format($totalCajas, 0) . '</td>'
        . '</tr></table>';

    // ---------------- Los dos grupos ----------------
    $anchos = ['9%', '18%', '10%', '11%', '11%', '8%', '7%', '6%', '9%', '11%'];
    $encabezados = ['Pedido', 'Cliente', 'Municipio', 'Barrio', 'Vendedor', 'F. Liberación',
                    'Peso (kg)', 'Cajas', 'Placa / Sec.', 'Observación'];

    $bloques = [
        ['clave' => 'pendientes',  'titulo' => 'PENDIENTES DE PROGRAMAR',
         'vacio' => 'No queda ningún pedido sin vehículo: está todo programado.'],
        ['clave' => 'programados', 'titulo' => 'YA PROGRAMADOS',
         'vacio' => 'Todavía no se programó ningún pedido.'],
    ];

    foreach ($bloques as $bloque) {
        $g = $grupos[$bloque['clave']];

        $html .= '<table class="pr-grupo pr-grupo-' . $bloque['clave'] . '"><tr><td>'
            . $bloque['titulo']
            . ' <span class="pr-grupo-resumen">&nbsp;&mdash;&nbsp;' . count($g['pedidos']) . ' pedido(s) · '
            . number_format($g['peso'], 1) . ' kg · ' . number_format($g['cajas'], 0) . ' cajas</span>'
            . '</td></tr></table>';

        $html .= '<table class="pr-tabla"><colgroup>';
        foreach ($anchos as $a) { $html .= '<col style="width:' . $a . '">'; }
        $html .= '</colgroup><thead><tr>';
        foreach ($encabezados as $t) { $html .= '<th>' . $esc($t) . '</th>'; }
        $html .= '</tr></thead><tbody>';

        if (empty($g['pedidos'])) {
            $html .= '<tr class="pr-vacio"><td colspan="10">' . $esc($bloque['vacio']) . '</td></tr>';
        }

        foreach ($g['pedidos'] as $p) {
            // En los pendientes la columna Placa/Sec. queda en blanco por definición; se deja igual
            // en los dos grupos para que las columnas coincidan y el papel se lea de corrido.
            $placa = trim((string) ($p['placa'] ?? ''));
            $sec   = $p['consecutivo'] !== null ? (int) $p['consecutivo'] : null;
            $placaSec = $placa === '' ? '' : ($placa . ($sec !== null ? ' / ' . $sec : ''));

            $html .= '<tr>'
                . '<td>' . $esc($p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '')) . '</td>'
                . '<td class="pr-izq">' . $esc($p['cliente'] ?? '') . '</td>'
                . '<td class="pr-izq">' . $esc($p['municipio'] ?? '') . '</td>'
                . '<td class="pr-izq">' . $esc($p['barrio'] ?? '') . '</td>'
                . '<td class="pr-izq">' . $esc($p['vendedor'] ?? '') . '</td>'
                . '<td>' . $fecha($p['fecha_liberacion'] ?? null) . '</td>'
                . '<td>' . number_format((float) $p['peso'], 1) . '</td>'
                . '<td>' . number_format((float) $p['cajas'], 0) . '</td>'
                . '<td>' . $esc($placaSec) . '</td>'
                . '<td class="pr-izq">' . $esc($p['observacion'] ?? '') . '</td>'
                . '</tr>';
        }

        if (!empty($g['pedidos'])) {
            $html .= '<tr class="pr-total">'
                . '<td colspan="6" class="pr-izq">TOTAL ' . $esc($bloque['titulo']) . '</td>'
                . '<td>' . number_format($g['peso'], 1) . '</td>'
                . '<td>' . number_format($g['cajas'], 0) . '</td>'
                . '<td colspan="2"></td>'
                . '</tr>';
        }
        $html .= '</tbody></table>';
    }

    $html .= '<div class="pr-pie">Generado el ' . date('d/m/Y H:i') . '</div>';

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>'
        . cssProgramacionPdf() . '</style></head><body>' . $html . '</body></html>';
}

function nombreArchivoProgramacionPdf() {
    return 'PROGRAMACION_' . date('Y-m-d') . '.pdf';
}

// Construye el PDF en memoria. Separado del envío al navegador a propósito: así se puede generar y
// revisar el archivo sin emitir cabeceras (que en CLI ensucian la salida y corrompen el binario).
function construirProgramacionPdf(array $pedidos) {
    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);   // las imágenes van como data URI, no hace falta red
    $opciones->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml(htmlProgramacionParaPdf($pedidos), 'UTF-8');
    $dompdf->setPaper('letter', 'landscape');
    $dompdf->render();

    return $dompdf;
}

// Genera el PDF y lo manda al navegador como descarga.
function generarProgramacionPdfDescargable(array $pedidos) {
    $dompdf = construirProgramacionPdf($pedidos);

    // Cualquier byte emitido antes (un aviso, un espacio suelto) corrompe el PDF
    while (ob_get_level() > 0) { ob_end_clean(); }

    $dompdf->stream(nombreArchivoProgramacionPdf(), ['Attachment' => true]);
}
