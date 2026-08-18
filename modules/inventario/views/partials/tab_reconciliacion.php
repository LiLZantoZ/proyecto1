<?php
    $r = $resumenReconciliacion ?? ['total_sku' => 0, 'total_sku_sin_diferencias' => 0, 'sobrante_unidades' => 0, 'faltante_unidades' => 0, 'diferencia_unidades' => 0, 'sobrante_costo' => 0, 'faltante_costo' => 0, 'diferencia_costo' => 0, 'total_und_sap' => 0, 'total_und_fisico' => 0, 'total_valor_sap' => 0, 'total_valor_fisico' => 0, 'ira' => 0, 'indicador_unidades' => 0, 'indicador_costo' => 0];
?>
    <!-- DASHBOARD DE RECONCILIACIÓN — réplica exacta de la cuadrícula de la hoja "ORIGINAL" del
         Excel real (Formato_Resultados_Nutrimenti): 5 grupos de columnas (UNIDADES/COSTO/SAP/
         FÍSICO/INDICADOR) + Total SKU a la derecha, en las mismas 3 filas de datos. -->
    <div class="table-container">
        <table class="styled-table reconciliacion-dashboard-excel">
            <thead>
                <tr>
                    <th colspan="2">UNIDADES</th>
                    <th colspan="2">COSTO</th>
                    <th colspan="2">SAP</th>
                    <th colspan="2">FÍSICO</th>
                    <th colspan="2">INDICADOR</th>
                    <th>TOTAL SKU</th>
                    <th><?php echo $r['total_sku']; ?></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>SOBRANTE</td>
                    <td class="celda-positiva"><?php echo number_format($r['sobrante_unidades'], 0); ?></td>
                    <td>SOBRANTE</td>
                    <td class="celda-positiva">$<?php echo number_format($r['sobrante_costo'], 2); ?></td>
                    <td>TOTAL UND SAP</td>
                    <td><?php echo number_format($r['total_und_sap'], 0); ?></td>
                    <td>TOTAL UND</td>
                    <td><?php echo number_format($r['total_und_fisico'], 0); ?></td>
                    <td>IRA</td>
                    <td class="celda-indicador"><?php echo number_format($r['ira'] * 100, 4); ?>%</td>
                    <td>TOTAL SKU SIN DIFERENCIAS</td>
                    <td><?php echo $r['total_sku_sin_diferencias']; ?></td>
                </tr>
                <tr>
                    <td>FALTANTE</td>
                    <td class="celda-negativa"><?php echo number_format($r['faltante_unidades'], 0); ?></td>
                    <td>FALTANTE</td>
                    <td class="celda-negativa">$<?php echo number_format($r['faltante_costo'], 2); ?></td>
                    <td>TOTAL VALOR</td>
                    <td>$<?php echo number_format($r['total_valor_sap'], 2); ?></td>
                    <td>TOTAL VALOR</td>
                    <td>$<?php echo number_format($r['total_valor_fisico'], 2); ?></td>
                    <td>UNIDADES</td>
                    <td class="celda-indicador"><?php echo number_format($r['indicador_unidades'] * 100, 4); ?>%</td>
                    <td></td>
                    <td></td>
                </tr>
                <tr>
                    <td>DIFERENCIA</td>
                    <td class="celda-diferencia"><?php echo number_format($r['diferencia_unidades'], 0); ?></td>
                    <td>DIFERENCIA</td>
                    <td class="celda-diferencia">$<?php echo number_format($r['diferencia_costo'], 2); ?></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td>COSTO</td>
                    <td class="celda-indicador"><?php echo number_format($r['indicador_costo'] * 100, 4); ?>%</td>
                    <td></td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php if (!empty($stats['conflictos_pendientes'])): ?>
        <p class="info-conteo-inventario" style="background-color:#fffbeb; color:#92400e; border:1px solid #fde68a; border-radius:8px; padding:10px 12px; margin:14px 0;">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Hay <?php echo $stats['conflictos_pendientes']; ?> posición(es) con Conteo #1 y #2 en conflicto, todavía sin Conteo #3 de desempate.
            El "Total Físico" de esos SKU está incompleto hasta que se resuelvan (pestaña "Conteo").
        </p>
    <?php endif; ?>

    <!-- TABLA DETALLE POR SKU — mismas 17 columnas, mismo orden, que la hoja "ORIGINAL" del Excel real. -->
    <div class="table-container" style="margin-top: 14px;">
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Reg</th>
                    <th>SKU</th>
                    <th>Descripción</th>
                    <th>Total SAP (PZA)</th>
                    <th>Total Físico (PZA)</th>
                    <th>Diferencia (PZA)</th>
                    <th>Diferencia (CJA)</th>
                    <th>Diferencia (ETBA)</th>
                    <th>Vlor Unt.</th>
                    <th>Vlor Dif.</th>
                    <th>Observación</th>
                    <th>Justificación</th>
                    <th>Valor Total SAP</th>
                    <th>Total Inventario</th>
                    <th>Diferencia (%)</th>
                    <th>Marca</th>
                    <th>Presentación</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($reconciliacion)): ?>
                    <?php $reg = 1; ?>
                    <?php foreach ($reconciliacion as $f): ?>
                        <?php $claseObs = 'badge-observacion ' . strtolower($f['observacion']); ?>
                        <tr>
                            <td><?php echo $reg++; ?></td>
                            <td><strong><?php echo htmlspecialchars($f['sku']); ?></strong></td>
                            <td><?php echo htmlspecialchars($f['descripcion'] ?? ''); ?></td>
                            <td><?php echo number_format($f['stock_total'], 0); ?></td>
                            <td><?php echo number_format($f['total_fisico'], 0); ?></td>
                            <td class="<?php echo $f['diferencia_pza'] > 0 ? 'valor-positivo' : ($f['diferencia_pza'] < 0 ? 'valor-negativo' : ''); ?>"><?php echo number_format($f['diferencia_pza'], 0); ?></td>
                            <td><?php echo $f['diferencia_cja'] !== null ? number_format($f['diferencia_cja'], 2) : 'N/A'; ?></td>
                            <td><?php echo $f['diferencia_etba'] !== null ? number_format($f['diferencia_etba'], 4) : 'N/A'; ?></td>
                            <td><?php echo $f['valor_unitario'] !== null ? '$' . number_format($f['valor_unitario'], 2) : 'N/A'; ?></td>
                            <td class="<?php echo $f['valor_dif'] > 0 ? 'valor-positivo' : ($f['valor_dif'] < 0 ? 'valor-negativo' : ''); ?>"><?php echo $f['valor_dif'] !== null ? '$' . number_format($f['valor_dif'], 2) : 'N/A'; ?></td>
                            <td class="text-center"><span class="<?php echo $claseObs; ?>"><?php echo $f['observacion']; ?></span></td>
                            <td><?php echo htmlspecialchars($f['justificacion'] ?? ''); ?></td>
                            <td><?php echo $f['valor_total_sap'] !== null ? '$' . number_format($f['valor_total_sap'], 2) : 'N/A'; ?></td>
                            <td><?php echo $f['total_inventario'] !== null ? '$' . number_format($f['total_inventario'], 2) : 'N/A'; ?></td>
                            <td class="<?php echo $f['diferencia_porcentual'] > 0 ? 'valor-positivo' : ($f['diferencia_porcentual'] < 0 ? 'valor-negativo' : ''); ?>"><?php echo $f['diferencia_porcentual'] !== null ? number_format($f['diferencia_porcentual'] * 100, 2) . '%' : 'N/A'; ?></td>
                            <td><?php echo htmlspecialchars($f['marca'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($f['presentacion'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="17" style="text-align:center; padding:20px;">Aún no hay datos para reconciliar. Primero carga el stock de SAP en la pestaña "Cargar Stock SAP".</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
