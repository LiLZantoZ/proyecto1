<div id="modalAgregarSku" class="modal-overlay">
    <div class="modal-card">

        <div class="modal-header">
            <h3>Agregar SKU</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalAgregarSku()" title="Cerrar">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/catalogo_sku/controller_catalogo_sku.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear">

            <div class="form-grid">
                <div class="form-group">
                    <label for="sku_nuevo_sku">SKU: <span class="required">*</span></label>
                    <input type="text" id="sku_nuevo_sku" name="sku" required placeholder="Ej: 18014" autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="sku_nuevo_nombre">Nombre del Producto: <span class="required">*</span></label>
                    <input type="text" id="sku_nuevo_nombre" name="nombre_producto" required placeholder="Ej: Leche Entera 1L" autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="sku_nuevo_cont_neto">Contenido Neto:</label>
                    <input type="text" id="sku_nuevo_cont_neto" name="cont_neto" placeholder="Ej: 1000 ml / 500 g">
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancelar-modal" onclick="cerrarModalAgregarSku()">Cerrar</button>
                <button type="submit" class="btn-guardar-modal">Agregar SKU</button>
            </div>
        </form>

    </div>
</div>
