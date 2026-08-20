<?php
// modules/despacho/layouts/modal_crear_formato_a.php
// Sin style="display:none": .modal-overlay ya arranca oculto por CSS, se abre con .active
// (regla del proyecto — abrirlo con style.display lo deja invisible por la opacidad).
?>
<div id="modal-crear-formato-a" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h2>Nuevo Control de Despacho</h2>
            <button type="button" id="cerrar-modal-crear-formato-a" class="modal-close-btn">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear_formato_a">

            <div class="modal-body">

                <div class="form-group">
                    <label for="cfa_placa">Placa: <span class="required">*</span></label>
                    <select id="cfa_placa" name="placa" required>
                        <option value="" disabled selected>Selecciona un vehículo programado</option>
                    </select>
                    <small class="form-text">
                        Se congelan acá los pedidos que Programación tenga asignados a esa placa en este momento.
                    </small>
                </div>

                <!-- Vista previa de los pedidos de la placa elegida — de solo lectura, se llena por AJAX -->
                <div class="form-group" id="cfa_previa_wrap" style="display: none;">
                    <label>Pedidos que se van a incluir:</label>
                    <div class="table-container-productos" style="max-height: 220px; overflow-y: auto;">
                        <table class="tabla-productos">
                            <thead>
                                <tr>
                                    <th>Consec.</th>
                                    <th>Pedido</th>
                                    <th>Cliente</th>
                                    <th>Destino</th>
                                    <th class="text-center">Peso</th>
                                    <th class="text-center">Cajas</th>
                                </tr>
                            </thead>
                            <tbody id="cfa_previa_tbody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Conductor, horas, temperaturas, precintos, muelle, proceso y auditor SE SACARON
                     de acá (pedido del usuario 2026-08-20): desde que el Formato A se imprime como
                     réplica exacta de la hoja del Excel, todo eso se llena a mano en el muelle de
                     carga. Pedirlo dos veces no servía de nada.

                     Las columnas siguen existiendo en despacho_formato_a: los registros viejos
                     conservan sus datos y la hoja impresa los sigue mostrando si están cargados. -->

                <!-- El tipo de vehículo no se pregunta: ya viene con la placa elegida (lo trae
                     obtenerPlacasProgramadas y se ve en el propio desplegable). El JS lo copia acá
                     para que la hoja impresa salga con ese campo lleno. -->
                <input type="hidden" id="cfa_tipo_vehiculo" name="tipo_vehiculo" value="">

                <!-- Textarea y no input: escribiendo largo, el input corre el texto hacia la
                     derecha y se pierde de vista lo ya escrito. maxlength = el varchar(255) de la
                     columna, para que el navegador frene antes y MySQL no recorte por lo callado. -->
                <div class="form-group">
                    <label for="cfa_observaciones">Observaciones:</label>
                    <textarea id="cfa_observaciones" name="observaciones" class="textarea-form"
                              rows="3" maxlength="255" placeholder="Opcional"></textarea>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn-cerrar" id="cancelar-modal-crear-formato-a">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Guardar</button>
            </div>
        </form>

    </div>
</div>
