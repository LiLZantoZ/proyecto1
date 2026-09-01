<?php
// Sin <link> a style.css: posiciones.php —la única vista que incluye este modal— ya la carga
// en su <head>. Repetirla acá la volvía a insertar DESPUÉS del sidebar, y esa segunda copia
// pisaba cualquier hoja cargada en el medio (fue lo que dejaba sin efecto la vista de tablet
// del rol Control De Almacenamiento). Además se descargaba dos veces.
?>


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

                    <!-- LLEVAR A PICKING: la estiba sale de la posición Y del listado de productos.
                         Además del permiso de mover estibas pide el suyo propio, porque borrar el
                         producto es lo que hace de más respecto de "Sacar Estiba". Se muestra/oculta
                         junto al botón rojo (solo con una estiba cargada), lo maneja el mismo JS. -->
                    <?php if (tienePermiso('posiciones_llevar_a_picking')): ?>
                        <!-- El color y la forma salen de la hoja de estilos, junto con los de
                             "Sacar Estiba": acá solo queda el display, que lo maneja el JS. -->
                        <button type="button" class="btn-modal-llevar-picking" onclick="confirmarLlevarAPicking()"
                                style="display: none;">Llevar a Picking</button>
                    <?php endif; ?>

                    <button type="button" class="btn-modal-agregar" onclick="enviarFormularioAgregar()" style="display: inline-block;">Agregar Estiba</button>
                <?php endif; ?>
            </div>
        </form>

    </div>
</div>