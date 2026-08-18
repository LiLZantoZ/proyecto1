<div id="modalCrearProducto" class="modal-overlay">
    <div class="modal-card">
        
        <div class="modal-header">
            <h3>Agregar Nuevo Producto</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalCrear()" title="Cerrar">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/productos/controller_productos.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear">

            <div class="form-grid">
                <!-- SKU (Cambiado a minúscula 'sku') -->
                <div class="form-group">
                    <label for="crear_sku">SKU: <span class="required">*</span></label>
                    <input type="text" id="crear_sku" name="sku" required placeholder="Ej: 18014" autocomplete="off">
                    <span id="crear_sku_estado" class="form-text"></span>
                </div>

                <!-- Nombre del Producto: se autocompleta desde el catálogo de SKU, no se escribe a mano -->
                <div class="form-group">
                    <label for="crear_nombre">Nombre del Producto: <span class="required">*</span></label>
                    <input type="text" id="crear_nombre" name="nombre_producto" required readonly placeholder="Se completa al escribir el SKU" autocomplete="off">
                </div>

                <!-- Lote -->
                <div class="form-group">
                    <label for="crear_lote">Lote:</label>
                    <input type="text" id="crear_lote" name="lote" placeholder="Ej: L-202607">
                </div>

                <!-- Fecha de Vencimiento -->
                <div class="form-group">
                    <label for="crear_fecha_vencimiento">Fecha de Vencimiento:</label>
                    <input type="date" id="crear_fecha_vencimiento" name="fecha_vencimiento">
                </div>

                <!-- Contenido Neto: se autocompleta desde el catálogo de SKU, no se escribe a mano -->
                <div class="form-group">
                    <label for="crear_cont_neto">Contenido Neto:</label>
                    <input type="text" id="crear_cont_neto" name="cont_neto" readonly placeholder="Se completa al escribir el SKU">
                </div>

                <!-- Estado -->
                <div class="form-group">
                    <label for="crear_estado">Estado: <span class="required">*</span></label>
                    <select id="crear_estado" name="estado" required>
                        <option value="" selected disabled hidden>Estado Del Producto</option>
                        <?php foreach (obtenerEstadosProducto() as $estadoOpcion): ?>
                            <option value="<?php echo htmlspecialchars($estadoOpcion); ?>"><?php echo htmlspecialchars($estadoOpcion); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancelar-modal" onclick="cerrarModalCrear()">Cerrar</button>
                <button type="submit" class="btn-guardar-modal">Agregar Producto</button>
            </div>
        </form>

    </div>
</div>