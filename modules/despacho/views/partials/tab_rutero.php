<?php
// Pestaña RUTERO — hoja "RUTERO" del Excel.
// El papel del conductor: a qué clientes va, en qué orden, dónde quedan y cuánto lleva para cada
// uno. Mismas columnas que la hoja, menos OBSEVACION (ver nota en obtenerConsolidadoComercial:
// ese campo sale de la columna "Categoria" de la hoja UB, que está vacía en los 898 SKU).
// Espera $ruta, $totalesRuta y $placaSeleccionada del archivo que lo incluye.
?>
<section class="table-container-productos">
    <table class="tabla-productos tabla-ancha">
        <thead>
            <tr>
                <th class="text-center">Secuencia</th>
                <th>Documento Comercial</th>
                <th>Razón Social</th>
                <th>Municipio</th>
                <th>Barrio</th>
                <th class="text-center">Peso (kg)</th>
                <th class="text-center">Cajas</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($ruta)): ?>
                <?php foreach ($ruta as $p): ?>
                    <tr>
                        <td class="text-center"><strong><?php echo $p['consecutivo'] !== null ? (int) $p['consecutivo'] : '—'; ?></strong></td>
                        <td><?php echo htmlspecialchars($p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '')); ?></td>
                        <td style="min-width: 220px;"><?php echo htmlspecialchars($p['cliente'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['municipio'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['barrio'] ?? ''); ?></td>
                        <td class="text-center dato-destacado"><?php echo number_format((float) $p['peso'], 2); ?></td>
                        <td class="text-center"><?php echo number_format((float) $p['cajas'], 0); ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fila-total-picking">
                    <td colspan="5"><strong>TOTAL VEHÍCULO <?php echo htmlspecialchars($placaSeleccionada); ?></strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['peso'], 2); ?></strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['cajas'], 0); ?></strong></td>
                </tr>
            <?php else: ?>
                <tr>
                    <td colspan="7" class="sin-registros">
                        <?php echo empty($placasProgramadas)
                            ? 'Todavía no hay vehículos programados. Asigná una placa en Programación.'
                            : 'Ese vehículo no tiene pedidos asignados.'; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
