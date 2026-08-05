<div id="modalEditarProducto" class="modal-overlay">
    <div class="modal-card">
        
        <div class="modal-header">
            <h3>Editar Producto</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalEditar()" title="Cerrar">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/productos/controller_productos.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="id" id="edit_id">

            <div class="form-grid">
                <!-- SKU -->
                <div class="form-group">
                    <label for="edit_sku">SKU: <span class="required">*</span></label>
                    <input type="text" id="edit_sku" name="sku" required placeholder="Ej: PROD-001" autocomplete="off">
                </div>

                <!-- Nombre del Producto -->
                <div class="form-group">
                    <label for="edit_nombre_producto">Nombre del Producto: <span class="required">*</span></label>
                    <input type="text" id="edit_nombre_producto" name="nombre_producto" required placeholder="Ej: Leche Entera 1L" autocomplete="off">
                </div>

                <!-- Lote -->
                <div class="form-group">
                    <label for="edit_lote">Lote:</label>
                    <input type="text" id="edit_lote" name="lote" placeholder="Ej: L-202607">
                </div>

                <!-- Fecha de Vencimiento -->
                <div class="form-group">
                    <label for="edit_fecha_vencimiento">Fecha de Vencimiento:</label>
                    <input type="date" id="edit_fecha_vencimiento" name="fecha_vencimiento">
                </div>

                <!-- Contenido Neto -->
                <div class="form-group">
                    <label for="edit_cont_neto">Contenido Neto:</label>
                    <input type="text" id="edit_cont_neto" name="cont_neto" placeholder="Ej: 1000 ml / 500 g">
                </div>

                <!-- Estado -->
                <div class="form-group">
                    <label for="edit_estado">Estado: <span class="required">*</span></label>
                    <select id="edit_estado" name="estado" required>
                        <option value="" disabled hidden>Selecciona Estado</option>
                        <option value="Liberado">Liberado</option>
                        <option value="Bloqueado">Bloqueado</option>
                        <option value="En Control De Calidad">En Control De Calidad</option>
                    </select>
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancelar-modal" onclick="cerrarModalEditar()">Cancelar</button>
                <button type="submit" class="btn-guardar-modal">Guardar Cambios</button>
            </div>
        </form>

    </div>
</div>