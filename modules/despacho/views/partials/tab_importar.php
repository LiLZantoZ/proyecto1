    <div class="stock-sap-container">

        <form method="POST" action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=importar" enctype="multipart/form-data" class="form-nueva-asignacion">
            <?php campoCSRF(); ?>
            <div class="form-group" style="flex: 1; min-width: 180px;">
                <label for="semana">Semana</label>
                <input type="text" id="semana" name="semana" placeholder="Ej: Semana 32" required>
            </div>
            <div class="form-group" style="flex: 2;">
                <label for="archivo_despacho">Archivo Excel semanal (hojas "Maestra" y "0300")</label>
                <input type="file" id="archivo_despacho" name="archivo_despacho" accept=".xlsx,.xls" required>
            </div>
            <button type="submit" class="btn-crear-posicion">
                <i class="fa-solid fa-upload"></i> Importar
            </button>
        </form>

        <p class="info-conteo-inventario" style="margin-top: 12px;">
            El sistema lee la hoja <strong>"Maestra"</strong> (traslados: HUB, centro, SKU, cantidades, vehículo, día) y la hoja
            <strong>"0300"</strong> (stock disponible por SKU en la bodega de origen). Cada importación crea una semana nueva;
            no reemplaza semanas anteriores.
        </p>

        <?php if (!empty($lotes)): ?>
            <div class="table-container" style="margin-top: 24px;">
                <table class="styled-table">
                    <thead>
                        <tr>
                            <th>Semana</th>
                            <th>Archivo</th>
                            <th>Traslados</th>
                            <th>Importado por</th>
                            <th>Fecha</th>
                            <?php if ($esAdministrador): ?>
                                <th>Acciones</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lotes as $l): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($l['semana']); ?></strong></td>
                                <td><?php echo htmlspecialchars($l['nombre_archivo'] ?? ''); ?></td>
                                <td><?php echo (int) $l['total_traslados']; ?></td>
                                <td><?php echo htmlspecialchars($l['usuario_importa'] ?? 'N/A'); ?></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($l['fecha_importacion'])); ?></td>
                                <?php if ($esAdministrador): ?>
                                    <td class="acciones-cell">
                                        <button type="button" class="btn-accion-icon btn-eliminar" title="Eliminar lote" onclick="confirmarEliminarLote(<?php echo (int) $l['id_lote']; ?>, '<?php echo htmlspecialchars($l['semana'], ENT_QUOTES, 'UTF-8'); ?>')">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
