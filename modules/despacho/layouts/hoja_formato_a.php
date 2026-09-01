<?php
// modules/despacho/layouts/hoja_formato_a.php
// LA hoja del Formato A: réplica de la pestaña "FORMATO A" del Excel (CONSOLIDADOS PLANILLA
// LOCALES). Mismo orden de campos, mismos rótulos literales (incluidas sus rarezas: "NÚMERO
// CLIENTES" sobre la columna del consecutivo, "Firma Condcutor" con la errata), el verde #C5E0B4
// y la grilla de 10 columnas (las B..K de la hoja). Las combinaciones del Excel se replican con
// colspan/rowspan y los anchos van proporcionales a los reales (ver <colgroup>).
//
// ESTE ARCHIVO ES LA ÚNICA COPIA DEL LAYOUT. Lo usan dos caminos distintos:
//
//   $faDatos = null   -> modo interactivo: emite los `id` vacíos que llena por AJAX el modal de
//                        Ver/Imprimir (modal_ver_formato_a.php + scripts_despacho.js).
//   $faDatos = array  -> modo servidor: incrusta los valores ya resueltos. Lo usa el generador de
//                        PDF (helper_formato_a_pdf.php), que no puede depender de JavaScript.
//
// Tener un solo archivo evita que la hoja de pantalla y la del PDF se desincronicen.
//
// Los bloques que en el Excel se llenan a mano después de imprimir (personal responsable,
// verificación higiénico-sanitaria, firmas) van vacíos a propósito: el formato se completa en el
// muelle de carga.

$faDatos   = $faDatos ?? null;
$faModoPdf = is_array($faDatos);

// En modo interactivo la celda lleva el id que busca el JS; en modo servidor no hace falta.
$faId = function ($id) use ($faModoPdf) {
    return $faModoPdf ? '' : ' id="' . $id . '"';
};
// Valor listo para imprimir. Vacío en modo interactivo (lo pone el JS).
$faVal = function ($clave) use ($faModoPdf, $faDatos) {
    return $faModoPdf ? htmlspecialchars((string) ($faDatos[$clave] ?? '')) : '';
};

// Control documental del formato (esquina superior derecha). En el Excel vive dentro de una imagen
// del encabezado, así que no se puede leer de ninguna celda: se transcribe acá. Si el formato se
// revisa, se cambia la versión en esta línea y listo — no hay otro lugar donde esté.
$codigoFormatoA  = 'NG-F-LOG-011';
$versionFormatoA = '002';

// Los 9 renglones fijos del bloque de responsables, en su orden. El único que el sistema puede
// prellenar es el auditor; el resto se firma a mano.
$actividadesFormatoA = [
    'HACER PICKING'                  => null,
    'CARGUE DE VEHICULO/AUDITOR 1'   => 'fa_v_auditor',
    'CARGUE DE VEHICULO/AUDITOR 2'   => null,
    'LLENADO DE VEHICULO'            => null,
    'CUBICACION'                     => null,
    'REGISTRO FOTOGRAFICO'           => null,
    'INSTALACION SISTEMA SUJECION'   => null,
    'VERIFICAR INTRUCCIONES/ CONTEO' => null,
    'VERIFICAR CARGUE/ ALMACENISTA'  => null,
];
?>
<div<?php echo $faModoPdf ? '' : ' id="fa_hoja"'; ?> class="fa-hoja">

    <!-- ENCABEZADO (filas 1-8 de la hoja: logo + banda del título + control documental) -->
    <div class="fa-encabezado">
        <img src="<?php echo $faModoPdf ? ($faDatos['logo_src'] ?? '') : BASE_URL . '/assets/img/logonutrium.png'; ?>" alt="Nutrium" class="fa-logo">
        <div class="fa-encabezado-banda">
            PREPARACIÓN DE CARGUE Y DESPACHO DE PRODUCTO TERMINADO
        </div>
        <div class="fa-encabezado-control">
            <div class="fa-control-linea">
                <span class="fa-control-etiqueta">Código:</span>
                <?php echo htmlspecialchars($codigoFormatoA); ?>
            </div>
            <div class="fa-control-linea">
                <span class="fa-control-etiqueta">Versión:</span>
                <?php echo htmlspecialchars($versionFormatoA); ?>
            </div>
        </div>
    </div>

    <!-- Dato del sistema, no de la hoja: cuándo se registró este control concreto -->
    <p class="fa-registrado">
        Registrado el <strong<?php echo $faId('fa_v_fecha_registro'); ?>><?php echo $faVal('fa_v_fecha_registro'); ?></strong>
    </p>

    <table class="fa-grilla">
        <colgroup>
            <!-- Proporciones tomadas de los anchos reales de la hoja (B..K) -->
            <col style="width: 5.4%">  <!-- B -->
            <col style="width: 5.4%">  <!-- C -->
            <col style="width: 8.5%">  <!-- D -->
            <col style="width: 23.7%"> <!-- E -->
            <col style="width: 11.6%"> <!-- F -->
            <col style="width: 9.9%">  <!-- G -->
            <col style="width: 9.5%">  <!-- H -->
            <col style="width: 7.8%">  <!-- I -->
            <col style="width: 11.1%"> <!-- J -->
            <col style="width: 7.1%">  <!-- K -->
        </colgroup>
        <tbody>

            <!-- Filas 9-11: PROCESO · FECHA DE PROGRAMACION · CODIGO DEL VEHICULO -->
            <tr class="fa-fila-alta">
                <th class="fa-rotulo">PROCESO</th>
                <td class="fa-dato fa-dato-grande" colspan="2"<?php echo $faId('fa_v_proceso'); ?>><?php echo $faVal('fa_v_proceso'); ?></td>
                <td class="fa-hueco"></td>
                <th class="fa-rotulo">FECHA DE PROGRAMACION</th>
                <td class="fa-dato"<?php echo $faId('fa_v_fecha_programacion'); ?>><?php echo $faVal('fa_v_fecha_programacion'); ?></td>
                <td class="fa-hueco" colspan="2"></td>
                <th class="fa-rotulo">CODIGO DEL VEHICULO</th>
                <td class="fa-dato"<?php echo $faId('fa_v_codigo_vehiculo'); ?>><?php echo $faVal('fa_v_codigo_vehiculo'); ?></td>
            </tr>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Filas 13-17: dos columnas de campos + el recuadro de la placa -->
            <tr>
                <th class="fa-rotulo fa-izq" colspan="3">FECHA DE CARGUE AA/MM/DD</th>
                <td class="fa-dato"<?php echo $faId('fa_v_fecha_cargue'); ?>><?php echo $faVal('fa_v_fecha_cargue'); ?></td>
                <th class="fa-rotulo fa-izq">HORA INICIO DE CARGUE</th>
                <td class="fa-dato" colspan="3"<?php echo $faId('fa_v_hora_inicio_cargue'); ?>><?php echo $faVal('fa_v_hora_inicio_cargue'); ?></td>
                <th class="fa-rotulo" colspan="2">CLASE DE VEHICULO</th>
            </tr>
            <tr>
                <th class="fa-rotulo fa-izq" colspan="3">PLACA VEHÍCULO</th>
                <td class="fa-dato"<?php echo $faId('fa_v_placa'); ?>><?php echo $faVal('fa_v_placa'); ?></td>
                <th class="fa-rotulo fa-izq">HORA FIN DE CARGUE</th>
                <td class="fa-dato" colspan="3"<?php echo $faId('fa_v_hora_fin_cargue'); ?>><?php echo $faVal('fa_v_hora_fin_cargue'); ?></td>
                <!-- En la hoja J14:K17 es un solo recuadro grande con la placa -->
                <td class="fa-dato fa-dato-placa" colspan="2" rowspan="4"<?php echo $faId('fa_v_placa_grande'); ?>><?php echo $faVal('fa_v_placa_grande'); ?></td>
            </tr>
            <tr>
                <th class="fa-rotulo fa-izq" colspan="3">CONDUCTOR</th>
                <td class="fa-dato"<?php echo $faId('fa_v_conductor'); ?>><?php echo $faVal('fa_v_conductor'); ?></td>
                <th class="fa-rotulo fa-izq">HORA DE DESPACHO</th>
                <td class="fa-dato" colspan="3"<?php echo $faId('fa_v_hora_despacho'); ?>><?php echo $faVal('fa_v_hora_despacho'); ?></td>
            </tr>
            <tr>
                <th class="fa-rotulo fa-izq" colspan="3">TIPO DE VEHÍCULO</th>
                <td class="fa-dato"<?php echo $faId('fa_v_tipo_vehiculo'); ?>><?php echo $faVal('fa_v_tipo_vehiculo'); ?></td>
                <th class="fa-rotulo fa-izq">TIPO DE CARGUE (LOCAL /NACIONAL)</th>
                <td class="fa-dato" colspan="3"<?php echo $faId('fa_v_tipo_carga'); ?>><?php echo $faVal('fa_v_tipo_carga'); ?></td>
            </tr>
            <tr>
                <th class="fa-rotulo fa-izq" colspan="3">PRECINTOS INSTALADOS (SI / NO)</th>
                <td class="fa-dato"<?php echo $faId('fa_v_precintos_instalados'); ?>><?php echo $faVal('fa_v_precintos_instalados'); ?></td>
                <th class="fa-rotulo fa-izq">EMPRESA TRANSPORTADORA</th>
                <td class="fa-dato" colspan="3"<?php echo $faId('fa_v_empresa_transportadora'); ?>><?php echo $faVal('fa_v_empresa_transportadora'); ?></td>
            </tr>

            <!-- Filas 18-19 -->
            <tr class="fa-fila-media">
                <th class="fa-rotulo fa-izq" colspan="3">TEMPERATURA ENTRADA/SALIDA VEHÍCULO REFRIGERADO (PULPAS)</th>
                <td class="fa-dato" colspan="5"<?php echo $faId('fa_v_temperaturas'); ?>><?php echo $faVal('fa_v_temperaturas'); ?></td>
                <th class="fa-rotulo">MUELLE DE CARGUE</th>
                <td class="fa-dato"<?php echo $faId('fa_v_muelle_cargue'); ?>><?php echo $faVal('fa_v_muelle_cargue'); ?></td>
            </tr>

            <!-- Fila 20. El HTML de la carrocería ya viene armado (lleva la X marcada) -->
            <tr>
                <th class="fa-rotulo" colspan="3">TIPO DE CARROCERIA (Marcar con una X)</th>
                <td class="fa-dato fa-carroceria" colspan="7"<?php echo $faId('fa_v_tipo_carroceria'); ?>><?php
                    echo $faModoPdf ? ($faDatos['fa_v_tipo_carroceria_html'] ?? '') : '';
                ?></td>
            </tr>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Fila 22: encabezado de la tabla de pedidos.
                 "NÚMERO CLIENTES" y "N° DE FACTURA" son los rótulos literales de la
                 hoja aunque debajo vayan el consecutivo y el número de pedido. -->
            <tr>
                <th class="fa-rotulo" colspan="3">NÚMERO CLIENTES</th>
                <th class="fa-rotulo">N° DE FACTURA</th>
                <th class="fa-rotulo" colspan="2">NOMBRE DEL CLIENTE</th>
                <th class="fa-rotulo" colspan="2">DESTINO</th>
                <th class="fa-rotulo">PESO</th>
                <th class="fa-rotulo">CAJAS</th>
            </tr>
        </tbody>
        <tbody<?php echo $faModoPdf ? '' : ' id="fa_v_lineas_tbody"'; ?>><?php
            echo $faModoPdf ? ($faDatos['fa_v_lineas_html'] ?? '') : '';
        ?></tbody>
        <tbody>
            <!-- Totales de la tabla de clientes. En el Excel son K405/K406:
                 TOTAL CAJAS = SUM(L23:L42) y TOTAL PESO = SUM(K23:K42), o sea la suma de las dos
                 últimas columnas de esa tabla — no del desglose de productos de más abajo.
                 Va para los dos tipos de despacho (pedido del usuario, 2026-08-27 — antes solo
                 aparecía en la hoja de Nacionales). -->
            <tr>
                <td class="fa-hueco" colspan="8"></td>
                <th class="fa-rotulo">TOTAL CAJAS</th>
                <td class="fa-dato fa-dato-fuerte"<?php echo $faId('fa_v_total_cajas'); ?>><?php echo $faVal('fa_v_total_cajas'); ?></td>
            </tr>
            <tr>
                <td class="fa-hueco" colspan="8"></td>
                <th class="fa-rotulo">TOTAL PESO</th>
                <td class="fa-dato fa-dato-fuerte"<?php echo $faId('fa_v_total_peso'); ?>><?php echo $faVal('fa_v_total_peso'); ?></td>
            </tr>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Desglose producto por producto (hoja "Formato Auditor" del Excel):
                 la lista con la que se arma el picking. Va agrupada por CLIENTE (el
                 consecutivo de la ruta) con su subtotal, igual que la hoja. -->
            <tr><th class="fa-rotulo fa-banda" colspan="10">DETALLE DE PRODUCTOS POR CLIENTE</th></tr>
            <!-- Las 10 columnas de la hoja caen 1:1 sobre las 10 de la grilla, y así
                 TEXTO queda justo sobre la columna ancha (E, 23.7%). -->
            <tr>
                <th class="fa-rotulo">CLIENTE</th>
                <th class="fa-rotulo">SKU</th>
                <th class="fa-rotulo">EAN</th>
                <th class="fa-rotulo">TEXTO</th>
                <th class="fa-rotulo">LOTE</th>
                <th class="fa-rotulo">FECHA DE VENCIMIENTO</th>
                <th class="fa-rotulo">UBICACIÓN</th>
                <th class="fa-rotulo">CAJAS X ESTIBAS</th>
                <th class="fa-rotulo">CAJAS SALDOS</th>
                <th class="fa-rotulo">UND X FACTURAR</th>
            </tr>
        </tbody>
        <tbody<?php echo $faModoPdf ? '' : ' id="fa_v_productos_tbody"'; ?>><?php
            echo $faModoPdf ? ($faDatos['fa_v_productos_html'] ?? '') : '';
        ?></tbody>
        <tbody>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Filas 332-342: PERSONAL RESPONSABLE DE CARGUE -->
            <tr><th class="fa-rotulo fa-banda" colspan="10">PERSONAL RESPONSABLE DE CARGUE</th></tr>
            <tr>
                <th class="fa-rotulo" colspan="3">ACTIVIDAD</th>
                <th class="fa-rotulo">NOMBRE</th>
                <th class="fa-rotulo">FIRMA</th>
                <th class="fa-rotulo">CARGO</th>
                <th class="fa-rotulo" colspan="4">OBSERVACIONES/ CAJAS</th>
            </tr>
            <?php foreach ($actividadesFormatoA as $actividad => $idNombre): ?>
                <tr class="fa-fila-firma">
                    <th class="fa-rotulo fa-izq" colspan="3"><?php echo htmlspecialchars($actividad); ?></th>
                    <td class="fa-dato"<?php echo $idNombre ? $faId($idNombre) : ''; ?>><?php echo $idNombre ? $faVal($idNombre) : ''; ?></td>
                    <td class="fa-dato"></td>
                    <td class="fa-dato"></td>
                    <td class="fa-dato" colspan="4"></td>
                </tr>
            <?php endforeach; ?>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Filas 344-348: verificación higiénico sanitaria -->
            <tr><th class="fa-rotulo fa-banda" colspan="10">VERIFICACIÓN HIGIÉNICO SANITARIA DE VEHÍCULOS DE PRODUCTO TERMINADO (SI/NO)</th></tr>
            <tr class="fa-fila-preguntas">
                <th class="fa-pregunta" colspan="2">¿El vehículo cuenta con certificado de sanidad emitido por la secretaria de salud correspondiente?</th>
                <th class="fa-pregunta">¿Es adecuada la presentación Higiénica del conductor?</th>
                <th class="fa-pregunta">¿El piso, carrocería, compuertas, carpa o cortinas (botelleros) presenta algún tipo de avería?</th>
                <th class="fa-pregunta">¿El vehículo cuenta con leyenda visible de transporte de alimentos?</th>
                <th class="fa-pregunta">¿Se encuentra el vehículo en perfecto orden y aseo?</th>
                <th class="fa-pregunta">¿Presenta plagas, olores extraño o fuertes que puedan contaminar la carga?</th>
                <th class="fa-pregunta">¿Se identifican residuos orgánicos o químicos que puedan contaminar la carga?</th>
                <th class="fa-pregunta" colspan="2">¿El vehículo cuenta con sistema de sujeción o amarres suficientes para asegurar la carga?</th>
            </tr>
            <tr>
                <td class="fa-dato fa-sino" colspan="2">Si / No</td>
                <td class="fa-dato fa-sino">Si / No</td>
                <td class="fa-dato fa-sino">Si / No</td>
                <td class="fa-dato fa-sino">Si / No</td>
                <td class="fa-dato fa-sino">Si / No</td>
                <td class="fa-dato fa-sino">Si / No</td>
                <td class="fa-dato fa-sino">Si / No</td>
                <td class="fa-dato fa-sino" colspan="2">Si / No</td>
            </tr>
            <tr class="fa-fila-firma">
                <td class="fa-dato" colspan="2"></td>
                <td class="fa-dato"></td><td class="fa-dato"></td><td class="fa-dato"></td>
                <td class="fa-dato"></td><td class="fa-dato"></td><td class="fa-dato"></td>
                <td class="fa-dato" colspan="2"></td>
            </tr>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Filas 350-351: conformidad y firmas -->
            <tr class="fa-fila-firma">
                <th class="fa-rotulo-gris fa-izq" colspan="5">Las condiciones higiénico sanitarias del vehículo son aptas y se puede proceder con el cargue del producto? (SI / NO)</th>
                <td class="fa-dato" colspan="2"></td>
                <td class="fa-hueco"></td>
                <th class="fa-rotulo-gris" colspan="2">Firma Condcutor</th>
            </tr>
            <tr class="fa-fila-firma">
                <th class="fa-rotulo-gris fa-izq" colspan="5">Firma responsable de verificación de condiciones higiénico sanitarias</th>
                <td class="fa-dato" colspan="2"></td>
                <td class="fa-hueco"></td>
                <td class="fa-dato" colspan="2"></td>
            </tr>

            <tr class="fa-separador"><td colspan="10"></td></tr>

            <!-- Filas 353-360: observaciones -->
            <tr><th class="fa-rotulo fa-banda" colspan="10">OBSERVACIONES</th></tr>
            <tr class="fa-fila-observaciones">
                <td class="fa-dato fa-observaciones" colspan="10"<?php echo $faId('fa_v_observaciones'); ?>><?php echo $faVal('fa_v_observaciones'); ?></td>
            </tr>
        </tbody>
    </table>
</div>
