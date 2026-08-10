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
                        <label class="form-label-detalles">Colaborador</label>
                        <div class="form-inputs-group">
                            <select name="id_colaborador" id="conteo_colaborador" class="input-detalles-box">
                                <option value="">-- Yo (usuario del sistema) --</option>
                                <?php foreach ($colaboradores as $c): ?>
                                    <option value="<?php echo $c['id_colaborador']; ?>"><?php echo htmlspecialchars($c['nombre']); ?> (<?php echo htmlspecialchars($c['cargo'] ?? ''); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <p id="conteo_pzas_preview" class="info-conteo-inventario"></p>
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
