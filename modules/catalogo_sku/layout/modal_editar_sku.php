<div id="modalEditarSku" class="modal-overlay">
    <div class="modal-card">

        <div class="modal-header">
            <h3>Editar SKU</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalEditarSku()" title="Cerrar">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/catalogo_sku/controller_catalogo_sku.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" id="editar_sku_original" name="sku">

            <div class="form-grid">
                <div class="form-group">
                    <label for="editar_sku_sku">SKU:</label>
                    <input type="text" id="editar_sku_sku" readonly>
                </div>

                <div class="form-group">
                    <label for="editar_sku_nombre">Nombre del Producto: <span class="required">*</span></label>
                    <input type="text" id="editar_sku_nombre" name="nombre_producto" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="editar_sku_cont_neto">Contenido Neto:</label>
                    <input type="text" id="editar_sku_cont_neto" name="cont_neto" placeholder="Ej: 1000 ml / 500 g">
                </div>

                <div class="form-group">
                    <label for="editar_sku_negocio">Negocio:</label>
                    <input type="text" id="editar_sku_negocio" name="negocio" placeholder="Ej: TOMATE, MOSTAZA, ATUN">
                </div>

                <div class="form-group">
                    <label for="editar_sku_marca">Marca:</label>
                    <input type="text" id="editar_sku_marca" name="marca" placeholder="Ej: Bary, Pompeya">
                </div>

                <div class="form-group">
                    <label for="editar_sku_und_caja">Unidades por Caja:</label>
                    <input type="number" id="editar_sku_und_caja" name="unidades_por_caja" min="0">
                </div>

                <div class="form-group">
                    <label for="editar_sku_cajas_estiba">Cajas por Estiba:</label>
                    <input type="number" id="editar_sku_cajas_estiba" name="cajas_por_estiba" min="0">
                </div>

                <div class="form-group">
                    <label for="editar_sku_und_estiba">Unidades por Estiba:</label>
                    <input type="number" id="editar_sku_und_estiba" name="unidades_por_estiba" min="0">
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancelar-modal" onclick="cerrarModalEditarSku()">Cerrar</button>
                <button type="submit" class="btn-guardar-modal">Guardar Cambios</button>
            </div>
        </form>

    </div>
</div>
