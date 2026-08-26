<?php
// modules/despacho/layouts/modal_transporte.php
// Modal "Modificar medio de transporte" de la Programación.
// Sin style="display:none": .modal-overlay ya arranca oculto por CSS y se abre agregando .active
// (regla del proyecto — abrirlo con style.display lo deja invisible por la opacidad).
?>
<div id="modal-transporte" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h2>Modificar Medio De Transporte</h2>
            <button type="button" class="modal-close-btn" id="cerrar-modal-transporte">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="guardar_programacion">
            <input type="hidden" name="referencia" id="mt_referencia">
            <input type="hidden" name="parte" id="mt_parte">

            <div class="modal-body">

                <p style="margin: 0 0 14px; font-size: 15px;">
                    Pedido <strong id="mt_titulo_pedido"></strong> ·
                    Peso <strong id="mt_titulo_peso"></strong>
                </p>

                <div class="form-grid">
                    <div class="form-column">

                        <div class="form-group">
                            <label for="mt_id_vehiculo">Tipo de vehículo:</label>
                            <select id="mt_id_vehiculo" name="id_vehiculo">
                                <option value="">Sin asignar</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="mt_cantidad_vehiculos">Cantidad de vehículos:</label>
                            <div class="stepper-cantidad">
                                <button type="button" class="stepper-btn" id="mt_menos" aria-label="Restar un vehículo">&minus;</button>
                                <input type="number" id="mt_cantidad_vehiculos" name="cantidad_vehiculos" min="1" max="20" value="1" required>
                                <button type="button" class="stepper-btn" id="mt_mas" aria-label="Sumar un vehículo">+</button>
                            </div>
                        </div>

                        <!-- Aviso de capacidad: compara el peso del pedido contra lo que puede
                             cargar el vehículo elegido, descontando el margen de seguridad. -->
                        <div class="form-group">
                            <span id="mt_aviso_capacidad" class="texto-cupo-conciliador"></span>
                        </div>

                    </div>

                    <div class="form-column">

                        <!-- Dos formas del mismo campo, según quién esté mirando:
                             · LOCALES elige de la flota registrada en "Gestionar Vehículos", así
                               no entran placas con typos ni variantes de la misma ("WMP 883" /
                               "wmp883"). El JS lo llena desde DESPACHO_VEHICULOS y, si un pedido
                               viejo trae una placa que ya no está en la flota, la agrega igual
                               para no borrarla al guardar.
                             · NACIONALES la escribe a mano: no hay flota propia, el camión lo pone
                               el transportador y su placa recién se sabe el día del despacho. -->
                        <div class="form-group">
                            <label for="mt_placa">Placa:</label>
                            <?php if (esDespachoNacionales()): ?>
                                <input type="text" id="mt_placa" name="placa" maxlength="20"
                                       autocomplete="off" placeholder="Ej: WMP883">
                            <?php else: ?>
                                <select id="mt_placa" name="placa">
                                    <option value="">Sin asignar</option>
                                </select>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="mt_consecutivo">Consecutivo:</label>
                            <input type="number" id="mt_consecutivo" name="consecutivo" min="1" placeholder="Orden de entrega">
                        </div>

                        <div class="form-group">
                            <label for="mt_observacion">Observación:</label>
                            <input type="text" id="mt_observacion" name="observacion" placeholder="Opcional">
                        </div>

                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-cerrar" id="cancelar-modal-transporte">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Guardar</button>
            </div>
        </form>

        <!-- Dividir el pedido va en su PROPIO formulario, no en el de arriba: es otra acción y no
             debe arrastrar los campos de programación. Solo se muestra cuando el pedido no entra
             en el vehículo elegido (lo decide el JS). -->
        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST"
              id="form-dividir-pedido" style="display: none; padding: 0 24px 20px;">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="dividir_pedido">
            <input type="hidden" name="referencia" id="mtd_referencia">
            <input type="hidden" name="id_vehiculo" id="mtd_id_vehiculo">
            <button type="submit" class="btn-crear-producto" style="width: 100%;">
                <i class="fa-solid fa-scissors"></i>
                Dividir el pedido en <span id="mtd_cantidad_envios">2</span> envíos para este vehículo
            </button>
        </form>

    </div>
</div>
