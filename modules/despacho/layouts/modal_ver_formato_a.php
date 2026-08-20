<?php
// modules/despacho/layouts/modal_ver_formato_a.php
// Vista + impresión de un Formato A guardado. El contenido lo llena el JS (fetch a
// accion=obtener_formato_a) al abrir, así la lista no tiene que cargar el detalle de todos.
//
// La hoja de acá abajo es una RÉPLICA de la pestaña "FORMATO A" del Excel
// (CONSOLIDADOS PLANILLA LOCALES), pedido explícito del usuario: mismo orden de campos, mismos
// rótulos textuales (incluidas sus rarezas: "NÚMERO CLIENTES" sobre la columna del consecutivo,
// "Firma Condcutor" con la errata), mismo verde de encabezado (#C5E0B4) y misma grilla de 10
// columnas (las B..K de la hoja). Las combinaciones del Excel se replican con colspan/rowspan:
//   B..K  ->  10 columnas   |   anchos proporcionales a los de la hoja (ver <colgroup>)
//
// Los bloques que en el Excel se llenan a mano después de imprimir (personal responsable,
// verificación higiénico-sanitaria, firmas, observaciones) van vacíos a propósito: el formato se
// imprime y se completa en el muelle, igual que hoy.
?>
<div id="modal-ver-formato-a" class="modal-overlay">
    <div class="modal-container modal-container-formato-a">

        <div class="modal-header">
            <h2>Control de Despacho</h2>
            <button type="button" id="cerrar-modal-ver-formato-a" class="modal-close-btn">&times;</button>
        </div>

        <div class="modal-body">
            <!-- Todo lo de acá adentro es lo que se mueve a #formato-a-print-area al imprimir -->
            <div id="fa_hoja" class="fa-hoja">

                <!-- ENCABEZADO (filas 1-8 de la hoja: banner + logo) -->
                <div class="fa-encabezado">
                    <img src="<?php echo BASE_URL; ?>/assets/img/logonutrium.png" alt="Nutrium" class="fa-logo">
                    <div class="fa-encabezado-titulo">
                        <span class="fa-encabezado-nombre">FORMATO A</span>
                        <span class="fa-encabezado-sub">Control de Despacho de Vehículos</span>
                    </div>
                    <div class="fa-encabezado-meta">
                        Registrado el <strong id="fa_v_fecha_registro"></strong>
                    </div>
                </div>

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
                            <td class="fa-dato fa-dato-grande" colspan="2" id="fa_v_proceso"></td>
                            <td class="fa-hueco"></td>
                            <th class="fa-rotulo">FECHA DE PROGRAMACION</th>
                            <td class="fa-dato" id="fa_v_fecha_programacion"></td>
                            <td class="fa-hueco" colspan="2"></td>
                            <th class="fa-rotulo">CODIGO DEL VEHICULO</th>
                            <td class="fa-dato" id="fa_v_codigo_vehiculo"></td>
                        </tr>

                        <tr class="fa-separador"><td colspan="10"></td></tr>

                        <!-- Filas 13-17: dos columnas de campos + el recuadro de la placa -->
                        <tr>
                            <th class="fa-rotulo fa-izq" colspan="3">FECHA DE CARGUE AA/MM/DD</th>
                            <td class="fa-dato" id="fa_v_fecha_cargue"></td>
                            <th class="fa-rotulo fa-izq">HORA INICIO DE CARGUE</th>
                            <td class="fa-dato" colspan="3" id="fa_v_hora_inicio_cargue"></td>
                            <th class="fa-rotulo" colspan="2">CLASE DE VEHICULO</th>
                        </tr>
                        <tr>
                            <th class="fa-rotulo fa-izq" colspan="3">PLACA VEHÍCULO</th>
                            <td class="fa-dato" id="fa_v_placa"></td>
                            <th class="fa-rotulo fa-izq">HORA FIN DE CARGUE</th>
                            <td class="fa-dato" colspan="3" id="fa_v_hora_fin_cargue"></td>
                            <!-- En la hoja J14:K17 es un solo recuadro grande con la placa -->
                            <td class="fa-dato fa-dato-placa" colspan="2" rowspan="4" id="fa_v_placa_grande"></td>
                        </tr>
                        <tr>
                            <th class="fa-rotulo fa-izq" colspan="3">CONDUCTOR</th>
                            <td class="fa-dato" id="fa_v_conductor"></td>
                            <th class="fa-rotulo fa-izq">HORA DE DESPACHO</th>
                            <td class="fa-dato" colspan="3" id="fa_v_hora_despacho"></td>
                        </tr>
                        <tr>
                            <th class="fa-rotulo fa-izq" colspan="3">TIPO DE VEHÍCULO</th>
                            <td class="fa-dato" id="fa_v_tipo_vehiculo"></td>
                            <th class="fa-rotulo fa-izq">TIPO DE CARGUE (LOCAL /NACIONAL)</th>
                            <td class="fa-dato" colspan="3" id="fa_v_tipo_carga"></td>
                        </tr>
                        <tr>
                            <th class="fa-rotulo fa-izq" colspan="3">PRECINTOS INSTALADOS (SI / NO)</th>
                            <td class="fa-dato" id="fa_v_precintos_instalados"></td>
                            <th class="fa-rotulo fa-izq">EMPRESA TRANSPORTADORA</th>
                            <td class="fa-dato" colspan="3" id="fa_v_empresa_transportadora"></td>
                        </tr>

                        <!-- Filas 18-19 -->
                        <tr class="fa-fila-media">
                            <th class="fa-rotulo fa-izq" colspan="3">TEMPERATURA ENTRADA/SALIDA VEHÍCULO REFRIGERADO (PULPAS)</th>
                            <td class="fa-dato" colspan="5" id="fa_v_temperaturas"></td>
                            <th class="fa-rotulo">MUELLE DE CARGUE</th>
                            <td class="fa-dato" id="fa_v_muelle_cargue"></td>
                        </tr>

                        <!-- Fila 20 -->
                        <tr>
                            <th class="fa-rotulo" colspan="3">TIPO DE CARROCERIA (Marcar con una X)</th>
                            <td class="fa-dato fa-carroceria" colspan="7" id="fa_v_tipo_carroceria"></td>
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
                    <tbody id="fa_v_lineas_tbody"></tbody>
                    <tbody>
                        <!-- Fila 330: TOTAL PESO -->
                        <tr>
                            <td class="fa-hueco" colspan="8"></td>
                            <th class="fa-rotulo">TOTAL PESO</th>
                            <td class="fa-dato fa-dato-fuerte" id="fa_v_total_peso"></td>
                        </tr>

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
                        <?php
                        // Los 9 renglones fijos de la hoja, en su orden. El único que el sistema
                        // puede prellenar es el auditor; el resto se firma a mano en el muelle.
                        $actividadesFormatoA = [
                            'HACER PICKING'                => null,
                            'CARGUE DE VEHICULO/AUDITOR 1' => 'fa_v_auditor',
                            'CARGUE DE VEHICULO/AUDITOR 2' => null,
                            'LLENADO DE VEHICULO'          => null,
                            'CUBICACION'                   => null,
                            'REGISTRO FOTOGRAFICO'         => null,
                            'INSTALACION SISTEMA SUJECION' => null,
                            'VERIFICAR INTRUCCIONES/ CONTEO' => null,
                            'VERIFICAR CARGUE/ ALMACENISTA'  => null,
                        ];
                        foreach ($actividadesFormatoA as $actividad => $idNombre): ?>
                            <tr class="fa-fila-firma">
                                <th class="fa-rotulo fa-izq" colspan="3"><?php echo htmlspecialchars($actividad); ?></th>
                                <td class="fa-dato"<?php echo $idNombre ? ' id="' . $idNombre . '"' : ''; ?>></td>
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
                            <td class="fa-dato fa-observaciones" colspan="10" id="fa_v_observaciones"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn-cerrar" id="cancelar-modal-ver-formato-a">Cerrar</button>
            <button type="button" class="btn-agregar-usuario" id="btn-imprimir-formato-a">
                <i class="fa-solid fa-print"></i> Imprimir
            </button>
        </div>

    </div>
</div>
