<?php
// Pestaña PRIORIDADES — hoja "PRIORIDADES" del Excel ("PRIORIDADES PARA CARGUE").
// El papel del muelle: en qué orden se cargan los vehículos del día.
//
// "Orden de cargue" y "Auxiliares" van EN BLANCO a propósito: en el Excel se escriben a mano y no
// se pueden deducir (el orden del archivo real no sigue ni el peso ni las cajas — el TTQ189 con
// 3.220 kg va primero y el WMP883 con 7.074 kg segundo — así que es criterio del encargado).
// "Destino" sí se deduce: el municipio que concentra más peso del vehículo.
// Espera $prioridades del archivo que lo incluye.
$tituloDocumento = 'PRIORIDADES PARA CARGUE';
// Este papel es del DÍA y no de un vehículo —lista los tres o cuatro que cargan hoy—, así que
// donde los otros documentos ponen la placa, acá va la fecha.
$datosDocumento  = ['Fecha' => date('d/m/Y')];
?>
<!-- La banda de título es la de PANTALLA y por eso no se imprime: en el papel el mismo título
     ya lo pone el encabezado de marca, y salían los dos, uno debajo del otro. -->
<section class="prioridades-titulo no-imprimir">
    <span class="prioridades-titulo-texto">PRIORIDADES PARA CARGUE</span>
    <span class="prioridades-fecha">Fecha: <?php echo date('d/m/Y'); ?></span>
</section>

<section class="table-container-productos">
    <table class="tabla-productos tabla-ancha">
        <thead>
            <?php include __DIR__ . '/../../layouts/encabezado_documento_ruta.php'; ?>
            <tr>
                <th class="text-center">Orden de Cargue</th>
                <th>Placa</th>
                <th>Tipo</th>
                <th>Auxiliares</th>
                <th>Destino</th>
                <th class="text-center">Cajas</th>
                <th class="text-center">Peso (kg)</th>
                <th class="text-center">Pedidos</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($prioridades)): ?>
                <?php
                $totalCajas = 0.0;
                $totalPeso  = 0.0;
                ?>
                <?php foreach ($prioridades as $v): ?>
                    <?php
                    $totalCajas += (float) $v['cajas'];
                    $totalPeso  += (float) $v['peso'];
                    ?>
                    <tr class="fila-planilla">
                        <!-- En blanco: lo decide el encargado del muelle sobre el papel impreso -->
                        <td></td>
                        <td><strong><?php echo htmlspecialchars($v['placa']); ?></strong></td>
                        <td><?php echo htmlspecialchars($v['tipo_vehiculo'] ?? ''); ?></td>
                        <td></td>
                        <td>
                            <?php echo htmlspecialchars($v['destino']); ?>
                            <?php if ((int) $v['destinos_distintos'] > 1): ?>
                                <span class="badge-estado sin-conciliar"
                                      title="Este vehículo reparte en <?php echo (int) $v['destinos_distintos']; ?> municipios; se muestra el que concentra más peso">
                                    +<?php echo (int) $v['destinos_distintos'] - 1; ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?php echo number_format((float) $v['cajas'], 0); ?></td>
                        <td class="text-center dato-destacado"><?php echo number_format((float) $v['peso'], 1); ?></td>
                        <td class="text-center"><?php echo (int) $v['pedidos']; ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fila-total-picking">
                    <td colspan="5"><strong>TOTAL DEL DÍA</strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalCajas, 0); ?></strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalPeso, 1); ?></strong></td>
                    <td></td>
                </tr>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="sin-registros">
                        Todavía no hay vehículos programados para hoy. Asigná placas en Programación.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="prioridades-observaciones">
    <span class="prioridades-rotulo">OBSERVACIONES</span>
    <div class="prioridades-caja"></div>
</section>
