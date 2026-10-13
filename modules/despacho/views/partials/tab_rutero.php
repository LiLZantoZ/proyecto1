<?php
// Pestaña RUTERO — hoja "RUTERO" del Excel.
// El papel del conductor: a qué clientes va, en qué orden, dónde quedan y cuánto lleva para cada
// uno.
//
// La columna OBSERVACION había quedado afuera porque se la buscaba en la columna "Categoria" de
// la hoja UB, que está vacía en los 898 SKU. Volvió el 2026-08-28, al comparar con la hoja
// impresa real: el dato que lleva es la OBSERVACIÓN DEL PEDIDO, la que se escribe en el modal de
// Programación (despacho_programacion.observacion), no nada del catálogo.
//
// Espera $ruta, $totalesRuta y $placaSeleccionada del archivo que lo incluye.
$tituloDocumento = 'RUTERO DE ENTREGA';
$placaDocumento  = $placaSeleccionada;
?>
<section class="table-container-productos">
    <table class="tabla-productos tabla-ancha">
        <thead>
            <?php include __DIR__ . '/../../layouts/encabezado_documento_ruta.php'; ?>
            <tr>
                <th class="text-center">Secuencia</th>
                <th>Observación</th>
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
                        <td><?php echo htmlspecialchars($p['observacion'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '')); ?></td>
                        <td style="min-width: 220px;"><?php echo htmlspecialchars($p['cliente'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['municipio'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($p['barrio'] ?? ''); ?></td>
                        <td class="text-center dato-destacado"><?php echo number_format((float) $p['peso'], 2); ?></td>
                        <td class="text-center"><?php echo number_format((float) $p['cajas'], 0); ?></td>
                    </tr>
                <?php endforeach; ?>
                <!-- "Total general", como la hoja: la placa ya va en el encabezado, así que la
                     fila no necesita repetirla. -->
                <tr class="fila-total-picking">
                    <td colspan="6"><strong>Total general</strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['peso'], 2); ?></strong></td>
                    <td class="text-center"><strong><?php echo number_format($totalesRuta['cajas'], 0); ?></strong></td>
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
