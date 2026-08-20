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

                <div class="form-grid">
                    <div class="form-column">
                        <div class="form-group">
                            <label for="efa_conductor">Conductor:</label>
                            <input type="text" id="efa_conductor" name="conductor" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="efa_tipo_vehiculo">Tipo de Vehículo:</label>
                            <input type="text" id="efa_tipo_vehiculo" name="tipo_vehiculo" placeholder="Ej: Turbo" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="efa_empresa_transportadora">Empresa Transportadora:</label>
                            <input type="text" id="efa_empresa_transportadora" name="empresa_transportadora" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="efa_tipo_carga">Tipo de Carga:</label>
                            <select id="efa_tipo_carga" name="tipo_carga">
                                <option value="">—</option>
                                <option value="LOCAL">LOCAL</option>
                                <option value="NACIONAL">NACIONAL</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="efa_tipo_carroceria">Tipo de Carrocería:</label>
                            <!-- Las cuatro opciones de la hoja (E20), no solo dos -->
                            <select id="efa_tipo_carroceria" name="tipo_carroceria">
                                <option value="">—</option>
                                <option value="ESTACAS">ESTACAS</option>
                                <option value="FURGÓN">FURGÓN</option>
                                <option value="BOTELLERO">BOTELLERO</option>
                                <option value="PLANCHÓN">PLANCHÓN</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="efa_precintos_instalados">Precintos Instalados:</label>
                            <select id="efa_precintos_instalados" name="precintos_instalados">
                                <option value="">—</option>
                                <option value="SI">SI</option>
                                <option value="NO">NO</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="efa_muelle_cargue">Muelle de Cargue:</label>
                            <input type="text" id="efa_muelle_cargue" name="muelle_cargue" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="efa_proceso">Proceso:</label>
                            <input type="text" id="efa_proceso" name="proceso" autocomplete="off">
                        </div>
                    </div>

                    <div class="form-column">
                        <div class="form-group">
                            <label for="efa_fecha_programacion">Fecha de Programación:</label>
                            <input type="date" id="efa_fecha_programacion" name="fecha_programacion">
                        </div>
                        <div class="form-group">
                            <label for="efa_fecha_cargue">Fecha de Cargue:</label>
                            <input type="date" id="efa_fecha_cargue" name="fecha_cargue">
                        </div>
                        <div class="form-group">
                            <label for="efa_hora_inicio_cargue">Hora Inicio de Cargue:</label>
                            <input type="time" id="efa_hora_inicio_cargue" name="hora_inicio_cargue">
                        </div>
                        <div class="form-group">
                            <label for="efa_hora_fin_cargue">Hora Fin de Cargue:</label>
                            <input type="time" id="efa_hora_fin_cargue" name="hora_fin_cargue">
                        </div>
                        <div class="form-group">
                            <label for="efa_hora_despacho">Hora de Despacho:</label>
                            <input type="time" id="efa_hora_despacho" name="hora_despacho">
                        </div>
                        <div class="form-group">
                            <label for="efa_temperatura_entrada">Temperatura Entrada:</label>
                            <input type="text" id="efa_temperatura_entrada" name="temperatura_entrada" placeholder="Ej: 4°C" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="efa_temperatura_salida">Temperatura Salida:</label>
                            <input type="text" id="efa_temperatura_salida" name="temperatura_salida" placeholder="Ej: 4°C" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="efa_auditor">Auditor:</label>
                            <input type="text" id="efa_auditor" name="auditor" autocomplete="off">
                        </div>
                    </div>
                </div>

                <!-- Mismo textarea que el modal de alta: crecer hacia abajo en vez de correr el
                     texto hacia la derecha (ver nota en modal_crear_formato_a.php). -->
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
