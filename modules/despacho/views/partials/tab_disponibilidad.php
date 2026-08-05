    <?php if (empty($loteActual)): ?>
        <p class="info-conteo-inventario">Aún no hay ninguna semana importada. Ve a la pestaña "Importar Semana" para cargar el primer archivo.</p>
    <?php else: ?>
        <p class="info-conteo-inventario" style="margin-bottom: 16px;">
            Compara el total de piezas requeridas por SKU en toda la semana (todos los HUB y días juntos) contra el stock disponible en la bodega de origen.
            Las filas en rojo tienen diferencia negativa (posible agotado).
        </p>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-despacho-disponibilidad" class="search-input-productos" placeholder="Buscar por SKU o producto...">
        </section>

        <div class="table-container">
            <table class="styled-table" id="tabla-despacho-disponibilidad">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Producto</th>
                        <th>Requerido (pzas)</th>
                        <th>Disponible</th>
                        <th>Diferencia</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($disponibilidad)): ?>
                        <?php foreach ($disponibilidad as $d): ?>
                            <?php $agotado = (float) $d['diferencia'] < 0; ?>
                            <tr<?php echo $agotado ? ' class="fila-agotado"' : ''; ?>>
                                <td><strong><?php echo htmlspecialchars($d['sku']); ?></strong></td>
                                <td><?php echo htmlspecialchars($d['texto_breve'] ?? ''); ?></td>
                                <td><?php echo number_format((float) $d['requerido_pzas'], 0); ?></td>
                                <td><?php echo number_format((float) $d['disponible'], 0); ?></td>
                                <td>
                                    <span style="color: <?php echo $agotado ? '#d32f2f' : '#1b4d1f'; ?>; font-weight: 700;">
                                        <?php echo number_format((float) $d['diferencia'], 0); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="sin-registros">No hay datos de disponibilidad para esta semana.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
