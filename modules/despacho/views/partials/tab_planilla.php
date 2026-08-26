<?php
// Pestaña PLANILLA — hoja "PLANILLAS" del Excel.
// El papel que viaja con el conductor y firma cada cliente al recibir. Las tres últimas columnas
// (hora de inicio, hora final y firma) van VACÍAS a propósito: se llenan a mano en la entrega,
// igual que en la hoja. Por eso esta pestaña está pensada para imprimirse.
// Espera $ruta, $placaSeleccionada y $placasProgramadas del archivo que lo incluye.
?>
<section class="planilla-cabecera">
    <div class="planilla-campo">
        <span class="planilla-rotulo">FECHA RUTA</span>
        <span class="planilla-valor"><?php echo date('d/m/Y'); ?></span>
    </div>
    <div class="planilla-campo">
        <span class="planilla-rotulo">PLACA</span>
        <span class="planilla-valor"><?php echo htmlspecialchars($placaSeleccionada); ?></span>
    </div>
</section>

<section class="table-container-productos">
    <table class="tabla-productos tabla-ancha">
        <thead>
            <tr>
                <th class="text-center">Secuencia</th>
                <th>Razón Social</th>
                <th class="text-center">Hora Inicio</th>
                <th class="text-center">Hora Final</th>
                <th class="text-center">Firma Cliente</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($ruta)): ?>
                <?php foreach ($ruta as $p): ?>
                    <tr class="fila-planilla">
                        <td class="text-center"><strong><?php echo $p['consecutivo'] !== null ? (int) $p['consecutivo'] : '—'; ?></strong></td>
                        <td style="min-width: 260px;"><?php echo htmlspecialchars($p['cliente'] ?? ''); ?></td>
                        <!-- En blanco: se completan a mano durante la entrega -->
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" class="sin-registros">
                        <?php echo empty($placasProgramadas)
                            ? 'Todavía no hay vehículos programados. Asigná una placa en Programación.'
                            : 'Ese vehículo no tiene pedidos asignados.'; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
