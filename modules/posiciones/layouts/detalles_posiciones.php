<link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">


<!-- MODAL DETALLES DE POSICIÓN -->
<div id="modalDetallesPosicion" class="modal-overlay">
    <div class="modal-container-detalles">
        
        <!-- CABECERA -->
        <div class="modal-header-detalles">
            <h3>Detalles de la Posición</h3>
            <button type="button" class="btn-close-detalles" onclick="cerrarModalDetalles()">&times;</button>
        </div>

        <!-- FORMULARIO / CUERPO -->
        <form id="formAgregarProductoPosicion" method="POST" action="../controller_posiciones.php?accion=agregar_detalle">
            <?php campoCSRF(); ?>
            <input type="hidden" name="id_posicion" id="detalle_id_posicion_input">

            <div class="modal-body-detalles">
                
                <!-- ÍCONO Y CÓDIGO DE UBICACIÓN CENTRADOS -->
                <div class="posicion-header-info">
                    <div class="posicion-icon-wrapper">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <h2 id="detalle_ubicacion" class="posicion-codigo">AM1N1A1</h2>
                    <p id="detalle_agregado_por" class="posicion-agregado-por" style="display: none;"></p>
                </div>

                <!-- FORMULARIO DE PRODUCTOS -->
                <div class="form-detalles-container">

                    <!-- FILA 1: Agregar Productos -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Agregar Productos</label>
                        <div class="form-inputs-group">
                            <input type="text" name="sku_producto" id="sku_producto" class="input-detalles-box input-sku" placeholder="Sku Del Producto" required>
                            <input type="number" name="cantidad_cajas" id="cantidad_cajas" class="input-detalles-box input-cajas" placeholder="Cantidad De Cajas" min="1">

                            <label class="checkbox-estiba">
                                <span>¿Estiba Completa?</span>
                                <input type="checkbox" name="estiba_completa" id="estiba_completa" value="1">
                                <span class="custom-checkbox"></span>
                            </label>
                        </div>
                    </div>

                    <!-- FILA 1.5: Lote -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Lote</label>
                        <div class="form-inputs-group">
                            <input type="text" name="lote" id="lote" class="input-detalles-box input-lote" placeholder="Lote del producto" required>
                        </div>
                    </div>

                    <!-- FILA 2: Fecha De Vencimiento -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Fecha De Vencimiento</label>
                        <div class="form-inputs-group">
                            <input type="date" name="fecha_vencimiento" id="fecha_vencimiento" class="input-detalles-box input-fecha" required>
                        </div>
                    </div>

                    <!-- Cupo disponible según el Formato Conciliador. Se consulta al completar
                         SKU + lote + vencimiento, para avisar antes de guardar en vez de dejar que
                         el usuario descubra el rechazo recién al enviar el formulario. -->
                    <div class="form-group-row" id="fila-cupo-conciliador" style="display: none;">
                        <label class="form-label-detalles">Cupo</label>
                        <div class="form-inputs-group">
                            <span id="texto-cupo-conciliador" class="texto-cupo-conciliador"></span>
                        </div>
                    </div>

                    <!-- FILA 3: Observaciones -->
                    <div class="form-group-row">
                        <label class="form-label-detalles">Observaciones</label>
                        <div class="form-inputs-group">
                            <textarea name="observaciones" id="observaciones" class="input-detalles-box textarea-observaciones" rows="3"></textarea>
                        </div>
                    </div>

                </div>

            </div>

            <!-- PIE DEL MODAL (BOTONES) -->
            <div class="modal-footer-detalles">
                <button type="button" class="btn-modal-cerrar" onclick="cerrarModalDetalles()">Cerrar</button>
                
                <!-- BOTÓN EDITAR: requiere poder editar el detalle de una estiba -->
                <?php if (tienePermiso('posiciones_editar_detalle')): ?>
                    <button type="button" class="btn-modal-editar" onclick="habilitarEdicionDetalle()">Editar</button>
                <?php endif; ?>

                <!-- SACAR/AGREGAR ESTIBA: requiere poder mover estibas (Administrador, Elevador, Despacho) -->
                <?php if (tienePermiso('posiciones_mover_estibas')): ?>
                    <button type="button" class="btn-modal-eliminar-detalle" onclick="confirmarEliminarDetalle()" style="display: none; background-color: #d32f2f; color: white;">Sacar Estiba</button>
                    <button type="button" class="btn-modal-agregar" onclick="enviarFormularioAgregar()" style="display: inline-block;">Agregar Estiba</button>
                <?php endif; ?>
            </div>
        </form>

    </div>
</div>