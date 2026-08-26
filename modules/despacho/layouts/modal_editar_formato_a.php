<?php
// modules/despacho/layouts/modal_editar_formato_a.php
// Editar un Formato A ya registrado. Es el otro extremo del flujo real del muelle:
//
//   1. Se crea el control eligiendo solo la placa (modal_crear_formato_a.php) y se congelan los
//      pedidos que Programación tenía asignados a esa placa en ese momento.
//   2. Se imprime la hoja — réplica exacta de la pestaña FORMATO A del Excel.
//   3. Durante el cargue se llena a mano: conductor, horas, temperaturas, precintos, firmas.
//   4. Después se transcribe acá lo que se escribió, y el registro queda completo en el sistema.
//
// La PLACA no se edita: el detalle de pedidos es la foto de lo que estaba programado para ESE
// vehículo. Cambiarla dejaría esas líneas describiendo un camión que no es. Para corregir la
// placa hay que eliminar el control y crearlo de nuevo.
//
// Los campos se cargan por AJAX (accion=obtener_formato_a) al abrir, igual que el modal de ver:
// así la tabla del listado no tiene que traer la cabecera completa de todos los registros.
?>
<div id="modal-editar-formato-a" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h2>Editar Control de Despacho</h2>
            <button type="button" id="cerrar-modal-editar-formato-a" class="modal-close-btn">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="editar_formato_a">
            <input type="hidden" name="id_formato_a" id="efa_id">

            <div class="modal-body">

                <p style="margin: 0 0 16px; font-size: 15px;">
                    Placa <strong id="efa_titulo_placa"></strong>
                    <span style="color: #6b7280; font-size: 13px;">
                        · <span id="efa_titulo_pedidos"></span>
                    </span>
                </p>

                <!-- Solo Fecha de Programación y Observaciones (pedido del usuario 2026-08-20).
                     Conductor, horas, temperaturas, precintos, muelle, proceso, auditor y los
                     tipos de carga/carrocería se llenan A MANO sobre la hoja impresa y no se
                     transcriben: por eso ya no están acá ni en el modal de alta.

                     `actualizarFormatoA()` solo escribe las columnas que llegan en el POST, así
                     que sacar campos de este formulario NO borra lo que un registro viejo tenga
                     guardado en ellas. -->
                <div class="form-group">
                    <label for="efa_fecha_programacion">Fecha de Programación:</label>
                    <input type="date" id="efa_fecha_programacion" name="fecha_programacion">
                </div>

                <!-- Textarea y no input: crece hacia abajo en vez de correr el texto hacia la
                     derecha (ver nota en modal_crear_formato_a.php). -->
                <div class="form-group">
                    <label for="efa_observaciones">Observaciones:</label>
                    <textarea id="efa_observaciones" name="observaciones" class="textarea-form"
                              rows="3" maxlength="255" placeholder="Opcional"></textarea>
                </div>

                <small class="form-text">
                    La placa y los pedidos incluidos no se pueden cambiar: son la foto de lo que
                    estaba programado al crear el control. Si la placa quedó mal, eliminá el
                    registro y creá uno nuevo.
                </small>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn-cerrar" id="cancelar-modal-editar-formato-a">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Guardar cambios</button>
            </div>
        </form>

    </div>
</div>
