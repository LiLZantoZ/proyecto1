<!-- MODAL: REGISTRAR CONTEO (#1 o #2) DE UNA POSICIÓN -->
<div id="modalConteo" class="modal-overlay">
    <div class="modal-container-detalles">

        <div class="modal-header-detalles">
            <h3 id="modalConteoTitulo">Registrar Conteo</h3>
            <button type="button" class="btn-close-detalles" onclick="cerrarModalConteo()">&times;</button>
        </div>

        <form id="formConteo" method="POST" action="<?php echo BASE_URL; ?>/modules/inventario/controller_conteo_inventario.php?accion=registrar_conteo">
            <?php campoCSRF(); ?>
            <input type="hidden" name="id_posicion" id="conteo_id_posicion">
            <input type="hidden" name="numero_conteo" id="conteo_numero_conteo">

            <div class="modal-body-detalles">
                <div class="posicion-header-info">
                    <div class="posicion-icon-wrapper"><i class="fa-solid fa-clipboard-list"></i></div>
                    <h2 id="conteo_ubicacion" class="posicion-codigo">AM1N1A1</h2>
                    <p id="conteo_dato_previo" class="posicion-agregado-por" style="display:none;"></p>
                </div>

                <!-- Solo visible al abrir el Conteo #3 de desempate: recuerda qué arrojaron el
                     Conteo #1 y #2 (que no coincidieron), para que la persona sepa qué está desempatando. -->
                <div id="conteo_contexto_desempate" class="info-conteo-inventario" style="display:none; background-color:#fffbeb; color:#92400e; border:1px solid #fde68a; border-radius:8px; padding:10px 12px; margin-bottom:14px;"></div>

                <div class="form-detalles-container">
                    <div class="form-group-row">
                        <label class="form-label-detalles">SKU Contado</label>
                        <div class="form-inputs-group">
                            <input type="text" name="sku_contado" id="conteo_sku" class="input-detalles-box input-sku" placeholder="Sku que encontraste físicamente" required>
                        </div>
                    </div>

                    <div class="form-group-row">
                        <label class="form-label-detalles">Estibas Contadas</label>
                        <div class="form-inputs-group">
                            <input type="number" name="estibas_contadas" id="conteo_estibas" class="input-detalles-box input-cajas" min="0" value="0">
                        </div>
                    </div>

                    <div class="form-group-row">
                        <label class="form-label-detalles">Cajas Contadas</label>
                        <div class="form-inputs-group">
                            <input type="number" name="cajas_contadas" id="conteo_cajas" class="input-detalles-box input-cajas" min="0" value="0">
                        </div>
                    </div>

                    <div class="form-group-row">
                        <label class="form-label-detalles">Pasillo</label>
                        <div class="form-inputs-group">
                            <!-- Opciones generadas por JS al abrir el modal: el pasillo real de la posición
                                 (predeterminado) + las dos zonas especiales "Comercializado" y "Piso". -->
                            <select name="pasillo_contado" id="conteo_pasillo_contado" class="input-detalles-box"></select>
                        </div>
                    </div>

                    <p id="conteo_pzas_preview" class="info-conteo-inventario"></p>
                    <p id="conteo_bloqueado_nota" class="info-conteo-inventario" style="display:none; color:#6b7280;">
                        <i class="fa-solid fa-lock"></i> Este conteo ya fue guardado y no se puede editar ni sobrescribir. Si necesitas corregirlo, elimínalo primero.
                    </p>
                </div>
            </div>

            <div class="modal-footer-detalles">
                <button type="button" class="btn-modal-cerrar" onclick="cerrarModalConteo()">Cerrar</button>
                <button type="button" id="btnEliminarConteo" class="btn-modal-eliminar-detalle" onclick="eliminarConteoActual()" style="display:none; background-color:#d32f2f; color:white;">Eliminar Conteo</button>
                <button type="button" class="btn-modal-agregar" onclick="guardarConteoActual()">Guardar Conteo</button>
            </div>
        </form>

    </div>
</div>
