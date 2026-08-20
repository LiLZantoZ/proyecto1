<?php
// modules/despacho/layouts/modal_editar_cliente.php
// El código (deudor) se muestra pero NO se envía editable: es la clave que usa despacho_corte
// para engancharse al cliente (ver actualizarClienteDespacho() en el modelo).
?>
<div id="modal-editar-cliente" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h2>Editar Cliente</h2>
            <button type="button" id="cerrar-modal-editar-cliente" class="modal-close-btn">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="editar_cliente">
            <input type="hidden" name="deudor" id="ec_deudor_oculto">

            <div class="form-grid">
                <div class="form-column">
                    <div class="form-group">
                        <label for="ec_deudor">Código (Deudor):</label>
                        <input type="text" id="ec_deudor" disabled>
                    </div>
                    <div class="form-group">
                        <label for="ec_nif">NIT / Cédula:</label>
                        <input type="text" id="ec_nif" name="nif" maxlength="30" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_nombre1">Nombre: <span class="required">*</span></label>
                        <input type="text" id="ec_nombre1" name="nombre1" required autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_nombre2">Nombre comercial:</label>
                        <input type="text" id="ec_nombre2" name="nombre2" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_calle">Dirección:</label>
                        <input type="text" id="ec_calle" name="calle" autocomplete="off">
                    </div>
                </div>

                <div class="form-column">
                    <div class="form-group">
                        <label for="ec_poblacion">Municipio:</label>
                        <input type="text" id="ec_poblacion" name="poblacion" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_distrito">Barrio:</label>
                        <input type="text" id="ec_distrito" name="distrito" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_denominacion">Zona:</label>
                        <input type="text" id="ec_denominacion" name="denominacion" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_telefono">Teléfono:</label>
                        <input type="text" id="ec_telefono" name="telefono" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="ec_zona_transporte">Zona de transporte:</label>
                        <input type="text" id="ec_zona_transporte" name="zona_transporte" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-cerrar" id="cancelar-modal-editar-cliente">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Guardar Cambios</button>
            </div>
        </form>

    </div>
</div>
