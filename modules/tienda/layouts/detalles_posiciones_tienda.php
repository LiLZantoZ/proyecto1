<!-- MODAL DETALLES DE POSICIÓN (TIENDA) -->
<div id="modalDetallesPosicionTienda" class="modal-overlay">
    <div class="modal-container-detalles">

        <!-- CABECERA -->
        <div class="modal-header-detalles">
            <h3>Detalles de la Posición</h3>
            <button type="button" class="btn-close-detalles" onclick="cerrarModalDetallesTienda()">&times;</button>
        </div>

        <!-- FORMULARIO / CUERPO -->
        <form id="formAgregarProductoPosicionTienda" method="POST" action="../controller_tienda.php?accion=agregar_detalle">
            <?php campoCSRF(); ?>
            <input type="hidden" name="id_posicion" id="detalle_id_posicion_input_tienda">

            <div class="modal-body-detalles">

                <!-- ÍCONO Y CÓDIGO DE UBICACIÓN CENTRADOS -->
                <div class="posicion-header-info">
                    <div class="posicion-icon-wrapper">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <h2 id="detalle_ubicacion_tienda" class="posicion-codigo">T-BOC-01</h2>
                    <p id="detalle_agregado_por_tienda" class="posicion-agregado-por" style="display: none;"></p>
                </div>

                <!-- FORMULARIO DE PRODUCTOS -->
                <div class="form-detalles-container">

                    <!-- FILA 1: Agregar Productos -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Agregar Productos</label>
                        <div class="form-inputs-group">
                            <input type="text" name="sku_producto" id="sku_producto_tienda" class="input-detalles-box input-sku" placeholder="Sku Del Producto" required>
                            <input type="number" name="cantidad_cajas" id="cantidad_cajas_tienda" class="input-detalles-box input-cajas" placeholder="Cantidad De Unidades" min="1">

                            <label class="checkbox-estiba">
                                <span>¿Caja Completa?</span>
                                <input type="checkbox" name="estiba_completa" id="estiba_completa_tienda" value="1">
                                <span class="custom-checkbox"></span>
                            </label>
                        </div>
                    </div>

                    <!-- FILA 1.5: Lote -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Lote</label>
                        <div class="form-inputs-group">
                            <input type="text" name="lote" id="lote_tienda" class="input-detalles-box input-lote" placeholder="Lote del producto" required>
                        </div>
                    </div>

                    <!-- FILA 2: Fecha De Vencimiento -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Fecha De Vencimiento</label>
                        <div class="form-inputs-group">
                            <input type="date" name="fecha_vencimiento" id="fecha_vencimiento_tienda" class="input-detalles-box input-fecha" required>
                        </div>
                    </div>

                    <!-- FILA 3: Observaciones -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Observaciones</label>
                        <div class="form-inputs-group">
                            <textarea name="observaciones" id="observaciones_tienda" class="input-detalles-box textarea-observaciones" rows="3"></textarea>
                        </div>
                    </div>

                </div>

            </div>

            <!-- PIE DEL MODAL (BOTONES) -->
            <div class="modal-footer-detalles">
                <button type="button" class="btn-modal-cerrar" onclick="cerrarModalDetallesTienda()">Cerrar</button>
                <button type="button" class="btn-modal-editar" onclick="habilitarEdicionDetalleTienda()">Editar</button>
                <button type="button" class="btn-modal-eliminar-detalle" onclick="confirmarEliminarDetalleTienda()" style="display: none; background-color: #d32f2f; color: white;">Sacar Producto</button>
                <button type="button" class="btn-modal-agregar" onclick="enviarFormularioAgregarTienda()" style="display: inline-block;">Agregar Producto</button>
            </div>
        </form>

    </div>
</div>
