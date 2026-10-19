<?php
// Pestaña TRAZABILIDAD — hoja "Trazabilidad" del Excel.
// El detalle más fino del despacho: una fila por (vehículo, cliente, producto). Responde "este
// producto, ¿en qué camión salió y para qué cliente?", que es lo que se pregunta cuando hay un
// reclamo o una devolución. Admite filtrar por varios vehículos a la vez, como el Excel.
// Espera $trazabilidad, $placasProgramadas y $placasTraza del archivo que lo incluye.
$tituloDocumento = 'TRAZABILIDAD DE DESPACHO';
// Esta pestaña admite varios vehículos a la vez. Si se filtró, el papel dice cuáles —sin eso,
// una hoja filtrada y una completa salen idénticas y no hay forma de distinguirlas después—.
// Sin filtro no se escribe nada: son todos, y enumerarlos ocuparía el encabezado entero.
$datosDocumento  = !empty($placasTraza)
    ? ['Vehículos' => implode(', ', $placasTraza)]
    : [];
include __DIR__ . '/../../layouts/encabezado_documento_ruta.php';
?>
<?php // Desde el Historial el documento es de UN despacho ya cerrado: no hay vehículos que elegir ?>
<?php if (empty($documentoDelHistorial)): ?>
<section class="filtro-consolidado no-imprimir">
    <form method="GET" id="form-trazabilidad">
        <input type="hidden" name="tab" value="trazabilidad">
        <p class="filtro-consolidado-titulo">
            Vehículos
            <span class="filtro-consolidado-ayuda">— sin tildar ninguno se muestran todos</span>
        </p>
        <?php if (empty($placasProgramadas)): ?>
            <p class="sin-registros" style="margin: 0;">
                Todavía no hay vehículos programados. Asigná una placa en Programación.
            </p>
        <?php else: ?>
            <div class="filtro-consolidado-placas">
                <?php foreach ($placasProgramadas as $pl): ?>
                    <label class="chip-placa<?php echo in_array($pl['placa'], $placasTraza, true) ? ' chip-placa-activo' : ''; ?>">
                        <input type="checkbox" name="placas[]"
                               value="<?php echo htmlspecialchars($pl['placa']); ?>"
                               onchange="document.getElementById('form-trazabilidad').submit();"
                               <?php echo in_array($pl['placa'], $placasTraza, true) ? 'checked' : ''; ?>>
                        <?php echo htmlspecialchars($pl['placa']); ?>
                        <span class="chip-placa-detalle">
                            <?php echo (int) $pl['pedidos']; ?> pedido(s) · <?php echo number_format($pl['peso'], 1); ?> kg
                        </span>
                    </label>
                <?php endforeach; ?>
                <?php if (!empty($placasTraza)): ?>
                    <a class="btn-cerrar" href="?tab=trazabilidad" style="text-decoration: none;">Ver todos</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </form>
</section>
<?php endif; ?>

<section class="search-container-productos no-imprimir">
    <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
    <input type="text" id="buscador-trazabilidad" class="search-input-productos"
           placeholder="Buscar por SKU, producto, cliente o pedido...">
</section>

<section class="table-container-productos">
    <table class="tabla-productos tabla-ancha" id="tabla-trazabilidad">
        <thead>
            <tr>
                <th>Placa</th>
                <th class="text-center">Secuencia</th>
                <th>Pedido</th>
                <th>Material</th>
                <th>Denominación</th>
                <th>Razón Social</th>
                <th class="text-center">Estibas Completas</th>
                <th class="text-center">Saldos</th>
                <th class="text-center">Cantidad</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($trazabilidad)): ?>
                <?php foreach ($trazabilidad as $t): ?>
                    <?php
                    // Texto plano para el buscador en vivo, así no hay que releer cada celda
                    $busqueda = strtolower($t['material'] . ' ' . ($t['denominacion'] ?? '') . ' '
                        . ($t['cliente'] ?? '') . ' ' . $t['referencia'] . ' ' . $t['placa']);
                    ?>
                    <tr data-busqueda="<?php echo htmlspecialchars($busqueda); ?>">
                        <td><strong><?php echo htmlspecialchars($t['placa']); ?></strong></td>
                        <td class="text-center"><?php echo $t['consecutivo'] !== null ? (int) $t['consecutivo'] : '—'; ?></td>
                        <td><?php echo htmlspecialchars($t['referencia'] . ($t['parte'] !== '' ? '-' . $t['parte'] : '')); ?></td>
                        <td><?php echo htmlspecialchars($t['material']); ?></td>
                        <td style="min-width: 240px;"><?php echo htmlspecialchars($t['denominacion'] ?? ''); ?></td>
                        <td style="min-width: 200px;"><?php echo htmlspecialchars($t['cliente'] ?? ''); ?></td>
                        <td class="text-center"><?php echo number_format((float) $t['cajas_estibas'], 0); ?></td>
                        <td class="text-center"><?php echo number_format((float) $t['cajas_saldos'], 0); ?></td>
                        <td class="text-center dato-destacado"><?php echo number_format((float) $t['unidades'], 0); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" class="sin-registros">
                        <?php echo empty($placasProgramadas)
                            ? 'Todavía no hay vehículos programados, así que no hay nada que trazar.'
                            : 'Los vehículos seleccionados no tienen líneas en el corte.'; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<script>
    // Buscador en vivo sobre las filas ya renderizadas: son cientos, no miles, así que no hace
    // falta ir al servidor por cada tecla.
    (function () {
        const buscador = document.getElementById('buscador-trazabilidad');
        const tabla = document.getElementById('tabla-trazabilidad');
        if (!buscador || !tabla) { return; }

        const filas = tabla.querySelectorAll('tbody tr[data-busqueda]');
        buscador.addEventListener('input', function () {
            const filtro = this.value.trim().toLowerCase();
            filas.forEach(function (fila) {
                fila.style.display = (filtro === '' || (fila.dataset.busqueda || '').includes(filtro)) ? '' : 'none';
            });
        });
    })();
</script>
