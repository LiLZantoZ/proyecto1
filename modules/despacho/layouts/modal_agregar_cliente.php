<?php
// modules/despacho/layouts/modal_agregar_cliente.php
// Sin style="display:none": .modal-overlay ya arranca oculto por CSS, se abre con .active
// (regla del proyecto — abrirlo con style.display lo deja invisible por la opacidad).
?>
<div id="modal-crear-cliente" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h2>Agregar Cliente</h2>
            <button type="button" id="cerrar-modal-crear-cliente" class="modal-close-btn">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear_cliente">

            <div class="form-grid">
                <div class="form-column">
                    <div class="form-group">
                        <label for="cc_deudor">Código (Deudor): <span class="required">*</span></label>
                        <input type="text" id="cc_deudor" name="deudor" required maxlength="20" placeholder="Ej: 1001981932" autocomplete="off">
                        <small class="form-text">Es la clave del cliente: los pedidos del corte lo enganchan por este código. No se puede cambiar después.</small>
                    </div>
                    <div class="form-group">
                        <label for="cc_nif">NIT / Cédula:</label>
                        <input type="text" id="cc_nif" name="nif" maxlength="30" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_nombre1">Nombre: <span class="required">*</span></label>
                        <input type="text" id="cc_nombre1" name="nombre1" required autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_nombre2">Nombre comercial:</label>
                        <input type="text" id="cc_nombre2" name="nombre2" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_calle">Dirección:</label>
                        <input type="text" id="cc_calle" name="calle" autocomplete="off">
                    </div>
                </div>

                <div class="form-column">
                    <div class="form-group">
                        <label for="cc_poblacion">Municipio:</label>
                        <input type="text" id="cc_poblacion" name="poblacion" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_distrito">Barrio:</label>
                        <input type="text" id="cc_distrito" name="distrito" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_denominacion">Zona:</label>
                        <input type="text" id="cc_denominacion" name="denominacion" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_telefono">Teléfono:</label>
                        <input type="text" id="cc_telefono" name="telefono" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="cc_zona_transporte">Zona de transporte:</label>
                        <input type="text" id="cc_zona_transporte" name="zona_transporte" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-cerrar" id="cancelar-modal-crear-cliente">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Agregar Cliente</button>
            </div>
        </form>

    </div>
</div>
