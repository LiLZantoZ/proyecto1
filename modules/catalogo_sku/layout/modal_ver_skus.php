<div id="modalVerSkus" class="modal-overlay">
    <div class="modal-card" style="max-width: 900px;">

        <div class="modal-header">
            <h3>Catálogo de SKU</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalVerSkus()" title="Cerrar">&times;</button>
        </div>

        <div class="modal-form">

            <?php if (tienePermiso('productos_escribir')): ?>
                <form action="<?php echo BASE_URL; ?>/modules/catalogo_sku/controller_catalogo_sku.php" method="POST" enctype="multipart/form-data" class="form-nueva-asignacion" style="margin-bottom: 18px;">
                    <?php campoCSRF(); ?>
                    <input type="hidden" name="accion" value="importar">
                    <div class="form-group" style="flex: 2;">
                        <label for="archivo_catalogo">Actualizar catálogo desde Excel (Maestro de Materiales)</label>
                        <input type="file" id="archivo_catalogo" name="archivo_catalogo" accept=".xlsx,.xls" required>
                    </div>
                    <button type="submit" class="btn-crear-posicion">
                        <i class="fa-solid fa-upload"></i> Importar
                    </button>
                </form>
            <?php endif; ?>

            <section class="search-container-productos" style="margin-bottom: 16px;">
                <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
                <input type="text" id="buscador-catalogo-sku" class="search-input-productos" placeholder="Buscar por SKU o nombre...">
            </section>

            <div class="table-container" style="max-height: 400px; overflow-y: auto;">
                <table class="styled-table" id="tabla-catalogo-sku">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Nombre del Producto</th>
                            <th>Cont. Neto</th>
                            <th>Und. x Caja</th>
                            <th>Cajas x Estiba</th>
                            <?php if (tienePermiso('productos_escribir')): ?>
                                <th>Acciones</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="tbody-catalogo-sku">
                        <?php if (!empty($catalogoSku)): ?>
                            <?php foreach ($catalogoSku as $s): ?>
                                <tr data-sku="<?php echo htmlspecialchars($s['sku'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <td><strong><?php echo htmlspecialchars($s['sku']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($s['nombre_producto']); ?></td>
                                    <td><?php echo htmlspecialchars(!empty($s['cont_neto']) ? $s['cont_neto'] : 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($s['unidades_por_caja'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($s['cajas_por_estiba'] ?? 'N/A'); ?></td>
                                    <?php if (tienePermiso('productos_escribir')): ?>
                                        <td class="acciones-cell">
                                            <button type="button" class="btn-accion-icon btn-editar btn-editar-sku" title="Editar SKU" data-sku="<?php echo htmlspecialchars($s['sku'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="<?php echo (tienePermiso('productos_escribir')) ? '6' : '5'; ?>" class="sin-registros">Todavía no hay SKU registrados.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="paginacion-controles" id="paginacion-catalogo-sku">
                <button type="button" id="btn-catalogo-pagina-anterior" disabled>
                    <i class="fa-solid fa-chevron-left"></i> Anterior
                </button>
                <span id="catalogo-paginacion-texto">Página <?php echo $resultadoCatalogoSku['pagina_actual']; ?> de <?php echo $resultadoCatalogoSku['total_paginas']; ?> (<?php echo $resultadoCatalogoSku['total']; ?> SKU)</span>
                <button type="button" id="btn-catalogo-pagina-siguiente" <?php echo $resultadoCatalogoSku['total_paginas'] <= 1 ? 'disabled' : ''; ?>>
                    Siguiente <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>
        </div>

        <div class="modal-actions" style="padding: 16px 26px;">
            <button type="button" class="btn-cancelar-modal" onclick="cerrarModalVerSkus()">Cerrar</button>
        </div>

    </div>
</div>
