<?php
// Pestaña INFORME — hoja "INFORME" del Excel.
// La misma ruta que el Rutero pero con la mirada comercial: agrega el vendedor y el VALOR de cada
// pedido, y cierra con el "Total general" de la hoja.
// Espera $ruta, $totalesRuta, $placaSeleccionada y $placasProgramadas del archivo que lo incluye.
$tituloDocumento = 'INFORME DE DESPACHO';
$placaDocumento  = $placaSeleccionada;
?>
<section class="table-container-productos">
    <table class="tabla-productos tabla-ancha">
        <thead>
            <?php include __DIR__ . '/../../layouts/encabezado_documento_ruta.php'; ?>
            <tr>
                <th>Fecha de Liberación</th>
                <th>Documento Comercial</th>
                <th>Razón Social</th>
                <th>Municipio</th>
                <th>Vendedor</th>
                <th class="text-center">Peso (kg)</th>
                <th class="text-center">Cajas</th>
                <th class="text-center">Venta</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($ruta)): ?>
                <?php foreach ($ruta as $p): ?>
                    <tr>
                        <td style="white-space: nowrap;">
                            <?php echo !empty($p['fecha_liberacion']) ? date('d/m/Y', strtotime($p['fecha_liberacion'])) : ''; ?>
                        </td>
                        <td><?php echo htmlspecialchars($p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '')); ?></td>
                        <td style="min-width: 220px;"><?php echo htmlspecialchars($p['cliente'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['municipio'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['vendedor'] ?? ''); ?></td>
                        <td class="text-center"><?php echo number_format((float) $p['peso'], 2); ?></td>
                        <td class="text-center"><?php echo number_format((float) $p['cajas'], 0); ?></td>
                        <td class="text-center dato-destacado"><?php echo number_format((float) $p['valor_pedido'], 0); ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fila-total-picking">
                    <td colspan="5"><strong>TOTAL GENERAL</strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['peso'], 2); ?></strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['cajas'], 0); ?></strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['valor'], 0); ?></strong></td>
                </tr>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="sin-registros">
                        <?php echo empty($placasProgramadas)
                            ? 'Todavía no hay vehículos programados. Asigná una placa en Programación.'
                            : 'Ese vehículo no tiene pedidos asignados.'; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
