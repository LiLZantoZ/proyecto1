<?php
// Pestaña PLANILLA — hoja "PLANILLAS" del Excel.
// El papel que viaja con el conductor y firma cada cliente al recibir. Las tres últimas columnas
// (hora de inicio, hora final y firma) van VACÍAS a propósito: se llenan a mano en la entrega,
// igual que en la hoja. Por eso esta pestaña está pensada para imprimirse.
// Espera $ruta, $placaSeleccionada y $placasProgramadas del archivo que lo incluye.
//
// En la hoja impresa este papel NO se llama "planilla": el encabezado dice SEGUIMIENTO ENTREGAS.
// La pestaña sigue diciendo "Planilla" porque así lo nombra la gente de despacho; el nombre
// formal aparece en el papel, que es donde importa.
$tituloDocumento = 'SEGUIMIENTO ENTREGAS';
$placaDocumento  = $placaSeleccionada;
include __DIR__ . '/../../layouts/encabezado_documento_ruta.php';
?>
<section class="planilla-cabecera">
    <div class="planilla-campo">
        <span class="planilla-rotulo">FECHA RUTA</span>
        <!-- $fechaRuta la pone el Historial con el día del despacho; en vivo la ruta es la de hoy -->
        <span class="planilla-valor"><?php echo htmlspecialchars($fechaRuta ?? date('d/m/Y')); ?></span>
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
                <!-- La hoja cierra con "Total general" aunque no sume nada: le da un borde al
                     bloque de firmas para que no quede la última fila abierta. -->
                <tr class="fila-total-picking">
                    <td colspan="2"><strong>Total general</strong></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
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
