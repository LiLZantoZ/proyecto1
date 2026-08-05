    <div class="table-container">
        <table class="styled-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Descripción</th>
                    <th>Stock SAP</th>
                    <th>Conteo #1 (pzas)</th>
                    <th>Conteo #2 (pzas)</th>
                    <th>Avance</th>
                    <th>Diferencia</th>
                    <th>¿Coinciden C1/C2?</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($reconciliacion)): ?>
                    <?php foreach ($reconciliacion as $r): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($r['sku']); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['descripcion'] ?? ''); ?></td>
                            <td><?php echo number_format($r['stock_total'], 0); ?></td>
                            <td><?php echo number_format($r['pzas_conteo1'], 0); ?></td>
                            <td><?php echo number_format($r['pzas_conteo2'], 0); ?></td>
                            <td>
                                <?php
                                    $avance = $r['avance_conteo1'];
                                    $color = ($avance >= 98 && $avance <= 102) ? '#1b4d1f' : '#b45309';
                                ?>
                                <span style="color: <?php echo $color; ?>; font-weight: 700;"><?php echo number_format($avance, 1); ?>%</span>
                            </td>
                            <td><?php echo number_format($r['diferencia_conteo1'], 0); ?></td>
                            <td class="text-center">
                                <?php if ($r['coinciden_conteos']): ?>
                                    <i class="fa-solid fa-check" style="color:#2e7d32;"></i>
                                <?php else: ?>
                                    <i class="fa-solid fa-triangle-exclamation" style="color:#d32f2f;" title="El conteo #1 y el #2 no coinciden"></i>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="8" style="text-align:center; padding:20px;">Aún no hay datos para reconciliar. Primero carga el stock de SAP en la pestaña "Cargar Stock SAP".</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
