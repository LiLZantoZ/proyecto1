<?php
// modules/despacho/helper_formato_a_pdf.php
// Descarga en PDF de un Formato A guardado.
//
// Renderiza la MISMA hoja que muestra el modal (layouts/hoja_formato_a.php) y la pasa por dompdf.
// No hay una segunda maqueta para el PDF: la hoja se incluye en "modo servidor" ($faDatos con los
// valores ya resueltos) en vez del modo interactivo que llena el JS.
//
// El CSS va incrustado y recortado a las reglas .fa-*: dompdf tiene que parsear todo lo que se le
// pase, y darle las hojas de assets/css/partes/ enteras (5.500+ líneas en total, con flexbox y variables que no
// entiende) lo vuelve lento y propenso a fallar.

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/model_despacho.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Convierte el registro que devuelve obtenerFormatoAPorId() en los textos que van en la hoja.
// Es el equivalente en PHP de lo que hace el JS del modal, y sigue sus mismas reglas:
//   · los campos sin dato quedan VACÍOS, no con "—" (la hoja se imprime para llenarse a mano)
//   · las horas se recortan a HH:MM (MySQL las devuelve como 06:30:00)
function datosHojaFormatoA(array $f) {
    $horaCorta = function ($h) { return $h ? substr((string) $h, 0, 5) : ''; };
    $fecha     = function ($d) { return $d ? date('d/m/Y', strtotime($d)) : ''; };

    $tEntrada = $f['temperatura_entrada'] ?? '';
    $tSalida  = $f['temperatura_salida'] ?? '';

    $datos = [
        'fa_v_fecha_registro'       => !empty($f['fecha_registro']) ? date('d/m/Y H:i', strtotime($f['fecha_registro'])) : '',
        'fa_v_proceso'              => $f['proceso'] ?? '',
        'fa_v_fecha_programacion'   => $fecha($f['fecha_programacion'] ?? null),
        'fa_v_codigo_vehiculo'      => '',   // se llena a mano, como en la hoja
        'fa_v_fecha_cargue'         => $fecha($f['fecha_cargue'] ?? null),
        'fa_v_hora_inicio_cargue'   => $horaCorta($f['hora_inicio_cargue'] ?? null),
        // En blanco a propósito, igual que en la pantalla (pedido del usuario, 2026-08-28): la
        // placa y el tipo se escriben a mano al cargar. El dato sigue en el registro; solo no se
        // imprime. Ojo: claseVehiculoFormatoA() de abajo SÍ los usa, y ese recuadro no cambia.
        'fa_v_placa'                => '',
        'fa_v_hora_fin_cargue'      => $horaCorta($f['hora_fin_cargue'] ?? null),
        // El recuadro grande J14:K17, bajo "CLASE DE VEHICULO". Para Nacionales es
        // TIPO + NÚMERO + ZONA; para Locales sigue siendo la placa (ver claseVehiculoFormatoA).
        'fa_v_placa_grande'         => claseVehiculoFormatoA($f),
        'tipo_despacho'             => $f['tipo_despacho'] ?? '',
        'fa_v_conductor'            => $f['conductor'] ?? '',
        'fa_v_hora_despacho'        => $horaCorta($f['hora_despacho'] ?? null),
        'fa_v_tipo_vehiculo'        => '',   // en blanco, se escribe a mano (ver nota en fa_v_placa)
        'fa_v_tipo_carga'           => $f['tipo_carga'] ?? '',
        'fa_v_precintos_instalados' => $f['precintos_instalados'] ?? '',
        'fa_v_empresa_transportadora' => $f['empresa_transportadora'] ?? '',
        'fa_v_temperaturas'         => ($tEntrada !== '' || $tSalida !== '') ? ($tEntrada . ' / ' . $tSalida) : '',
        'fa_v_muelle_cargue'        => $f['muelle_cargue'] ?? '',
        'fa_v_auditor'              => $f['auditor'] ?? '',
        'fa_v_observaciones'        => $f['observaciones'] ?? '',
    ];

    // E20: la lista con paréntesis. Se marca el tipo guardado y el paréntesis mantiene su ancho
    // esté marcado o no, para que la línea no se corra según cuál sea.
    $carroceria = strtoupper((string) ($f['tipo_carroceria'] ?? ''));
    $opciones = [];
    foreach (['ESTACAS', 'FURGÓN', 'BOTELLERO', 'PLANCHÓN'] as $opcion) {
        $marca = '<span class="fa-marca">' . ($opcion === $carroceria ? 'X' : '') . '</span>';
        $opciones[] = htmlspecialchars($opcion) . ' (' . $marca . ')';
    }
    $datos['fa_v_tipo_carroceria_html'] = implode(' - ', $opciones);

    // Tabla de pedidos + TOTAL PESO
    $lineas = is_array($f['lineas'] ?? null) ? $f['lineas'] : [];
    $filas = '';
    $totalPeso = 0.0;
    $totalCajas = 0.0;
    foreach ($lineas as $l) {
        $totalPeso  += (float) $l['peso'];
        $totalCajas += (float) $l['cajas'];
        $etiqueta = $l['referencia'] . ($l['parte'] !== '' ? '-' . $l['parte'] : '');
        $filas .= '<tr class="fa-linea">'
            . '<td colspan="3">' . htmlspecialchars((string) ($l['consecutivo'] ?? '')) . '</td>'
            . '<td>' . htmlspecialchars($etiqueta) . '</td>'
            . '<td colspan="2" class="fa-linea-texto">' . htmlspecialchars((string) $l['cliente']) . '</td>'
            . '<td colspan="2" class="fa-linea-texto">' . htmlspecialchars((string) $l['destino']) . '</td>'
            . '<td>' . number_format((float) $l['peso'], 1) . '</td>'
            . '<td>' . number_format((float) $l['cajas'], 0) . '</td>'
            . '</tr>';
    }
    $datos['fa_v_lineas_html'] = $filas ?: '<tr class="fa-linea"><td colspan="10">Sin pedidos.</td></tr>';
    $datos['fa_v_total_peso']  = number_format($totalPeso, 1);
    $datos['fa_v_total_cajas'] = number_format($totalCajas, 0);

    // Desglose de productos, agrupado por cliente con su fila "Total N"
    $productos = is_array($f['productos'] ?? null) ? $f['productos'] : [];
    $filasProd = '';
    $grupo = null; $subEstibas = 0.0; $subSaldos = 0.0; $subUnidades = 0.0;
    $cerrarGrupo = function () use (&$filasProd, &$grupo, &$subEstibas, &$subSaldos, &$subUnidades) {
        if ($grupo === null) { return; }
        $filasProd .= '<tr class="fa-total-cliente">'
            . '<th class="fa-rotulo fa-izq" colspan="7">Total ' . htmlspecialchars((string) $grupo) . '</th>'
            . '<td>' . number_format($subEstibas, 0) . '</td>'
            . '<td>' . number_format($subSaldos, 0) . '</td>'
            . '<td>' . number_format($subUnidades, 0) . '</td>'
            . '</tr>';
    };
    foreach ($productos as $p) {
        $cliente = $p['consecutivo'] ?? '';
        if ((string) $cliente !== (string) $grupo) {
            $cerrarGrupo();
            $grupo = $cliente;
            $subEstibas = $subSaldos = $subUnidades = 0.0;
        }
        $subEstibas  += (float) $p['cajas_estibas'];
        $subSaldos   += (float) $p['cajas_saldos'];
        $subUnidades += (float) $p['unidades'];

        $filasProd .= '<tr class="fa-linea">'
            . '<td>' . htmlspecialchars((string) $cliente) . '</td>'
            . '<td>' . htmlspecialchars((string) $p['material']) . '</td>'
            . '<td>' . htmlspecialchars((string) ($p['ean13'] ?? '')) . '</td>'
            . '<td class="fa-linea-texto">' . htmlspecialchars((string) ($p['texto_breve'] ?? '')) . '</td>'
            . '<td>' . htmlspecialchars((string) ($p['lote'] ?? '')) . '</td>'
            . '<td>' . ($p['fecha_vencimiento'] ? date('d/m/Y', strtotime($p['fecha_vencimiento'])) : '') . '</td>'
            . '<td>' . htmlspecialchars((string) ($p['ubicacion'] ?? '')) . '</td>'
            . '<td>' . number_format((float) $p['cajas_estibas'], 0) . '</td>'
            . '<td>' . number_format((float) $p['cajas_saldos'], 0) . '</td>'
            . '<td>' . number_format((float) $p['unidades'], 0) . '</td>'
            . '</tr>';
    }
    $cerrarGrupo();
    $datos['fa_v_productos_html'] = $filasProd
        ?: '<tr class="fa-linea"><td colspan="10">Este control no tiene desglose de productos guardado.</td></tr>';

    // dompdf no resuelve rutas http de forma fiable: el logo va como data URI
    $logo = __DIR__ . '/../../assets/img/logonutrium.png';
    $datos['logo_src'] = is_file($logo)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logo))
        : '';

    return $datos;
}

// CSS de la hoja, recortado a lo que dompdf necesita y entiende.
// Los colores y medidas son los mismos que las reglas .fa-* de assets/css/partes/14-despacho.css.
function cssHojaFormatoAPdf() {
    return <<<'CSS'
@page { margin: 8mm; }
body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
.fa-hoja { background: #fff; }
/* dompdf no soporta flexbox: el encabezado se arma con inline-block y anchos fijos en vez de
   con `display:flex` como en pantalla. Se ve igual, pero con reglas que dompdf sí entiende. */
.fa-encabezado {
    border: 1px solid #4e8c33; border-radius: 4px; padding: 3px 5px; margin-bottom: 4px;
    width: 100%;
}
.fa-logo { height: 30px; width: 30px; display: inline-block; vertical-align: middle; }
.fa-encabezado-banda {
    display: inline-block; width: 72%; vertical-align: middle;
    background: #4e8c33; color: #fff; font-size: 11px; font-weight: bold;
    text-align: center; padding: 5px 6px;
}
.fa-encabezado-control {
    display: inline-block; width: 20%; vertical-align: middle;
    border: 1px solid #4e8c33; border-radius: 3px; font-size: 8px;
}
.fa-control-linea { padding: 2px 5px; }
.fa-control-linea + .fa-control-linea { border-top: 1px solid #4e8c33; }
.fa-control-etiqueta { font-weight: bold; }
.fa-registrado { margin: 0 0 6px; font-size: 8px; color: #555; text-align: right; }

.fa-grilla { width: 100%; border-collapse: collapse; font-size: 7px; table-layout: fixed; }
.fa-grilla th, .fa-grilla td {
    border: 1px solid #000; padding: 2px 3px; vertical-align: middle;
    font-family: Arial, Helvetica, sans-serif; word-wrap: break-word;
}
.fa-grilla td { text-align: center; }
.fa-rotulo { background: #C5E0B4; font-weight: bold; text-align: center; }
.fa-rotulo-gris { background: #E7E6E6; font-weight: normal; text-align: center; }
.fa-izq { text-align: left; }
.fa-banda { font-size: 8px; padding: 3px; }
.fa-dato { background: #fff; text-align: center; height: 14px; }
.fa-dato-grande { font-size: 11px; font-weight: bold; }
.fa-dato-fuerte { font-weight: bold; font-size: 9px; }
.fa-dato-placa { font-size: 13px; font-weight: bold; }
.fa-hueco { border: none; background: #fff; }
.fa-separador td { border: none; height: 6px; }
.fa-fila-alta td, .fa-fila-alta th { height: 30px; }
.fa-fila-media td, .fa-fila-media th { height: 22px; }
.fa-fila-firma td, .fa-fila-firma th { height: 16px; }
.fa-fila-observaciones td { height: 60px; }
.fa-observaciones { text-align: center; vertical-align: middle; }
.fa-carroceria { font-size: 9px; font-weight: bold; }
.fa-marca { color: #1b5e20; }
.fa-pregunta { background: #E7E6E6; font-weight: normal; font-size: 6px; text-align: center; height: 60px; }
.fa-sino { color: #8497B0; }
.fa-linea td { height: 14px; font-weight: bold; }
.fa-linea .fa-linea-texto { font-weight: normal; }
.fa-total-cliente td, .fa-total-cliente th { background: #C5E0B4; font-weight: bold; }
CSS;
}

// Arma el documento HTML completo que se le pasa a dompdf.
function htmlFormatoAParaPdf(array $formato) {
    $faDatos = datosHojaFormatoA($formato);

    ob_start();
    include __DIR__ . '/layouts/hoja_formato_a.php';
    $hoja = ob_get_clean();

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>'
        . cssHojaFormatoAPdf() . '</style></head><body>' . $hoja . '</body></html>';
}

function nombreArchivoFormatoAPdf(array $formato) {
    return 'FORMATO_A_' . preg_replace('/[^A-Za-z0-9]/', '', (string) $formato['placa'])
        . '_' . date('Y-m-d', strtotime($formato['fecha_registro'] ?? 'now')) . '.pdf';
}

// Genera el PDF y lo manda al navegador como descarga.
function generarFormatoAPdfDescargable(array $formato) {
    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);   // el logo va como data URI, no hace falta red
    $opciones->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml(htmlFormatoAParaPdf($formato), 'UTF-8');
    // Horizontal, como la hoja del Excel: en vertical las 10 columnas quedan ilegibles
    $dompdf->setPaper('letter', 'landscape');
    $dompdf->render();

    // Cualquier byte emitido antes (un aviso, un espacio suelto) corrompe el PDF
    while (ob_get_level() > 0) { ob_end_clean(); }

    $dompdf->stream(nombreArchivoFormatoAPdf($formato), ['Attachment' => true]);
}
