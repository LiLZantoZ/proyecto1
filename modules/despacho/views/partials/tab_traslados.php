    <?php if (empty($loteActual)): ?>
        <p class="info-conteo-inventario">Aún no hay ninguna semana importada. Ve a la pestaña "Importar Semana" para cargar el primer archivo.</p>
    <?php else: ?>
        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-despacho-traslados" class="search-input-productos" placeholder="Buscar por HUB, centro, SKU, producto, vehículo...">
        </section>

        <div class="table-container">
            <table class="styled-table" id="tabla-despacho-traslados">
                <thead>
                    <tr>
                        <th>HUB</th>
                        <th>Centro Receptor</th>
                        <th>SKU</th>
                        <th>Producto</th>
                        <th>Programado (CJs)</th>
                        <th>Confirmado (CJs)</th>
                        <th>Confirmado (Kg)</th>
                        <th>Confirmado (pzas)</th>
                        <th>Vehículo</th>
                        <th>Día</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($traslados)): ?>
                        <?php foreach ($traslados as $t): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($t['hub'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($t['descripcion_centro'] ?? ''); ?></td>
                                <td><strong><?php echo htmlspecialchars($t['sku']); ?></strong></td>
                                <td><?php echo htmlspecialchars($t['texto_breve'] ?? ''); ?></td>
                                <td><?php echo number_format((float) $t['programado_cajas'], 2); ?></td>
                                <td><?php echo number_format((float) $t['confirmado_cajas'], 2); ?></td>
                                <td><?php echo number_format((float) $t['confirmado_kg'], 2); ?></td>
                                <td><?php echo number_format((float) $t['confirmado_pzas'], 0); ?></td>
                                <td><?php echo htmlspecialchars($t['vehiculo'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($t['dia'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="10" class="sin-registros">Esta semana no tiene traslados registrados.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
