<!-- VENTANA MODAL PARA AGREGAR REGISTRO EN FORMATO CONCILIADOR -->
<!-- Sin style="display:none" inline: .modal-overlay ya arranca oculto por CSS, y un display
     inline obligaría a que el .active tenga que ganarle con !important para poder mostrarse. -->
<div id="modal-agregar-fc" class="modal-overlay">
    <div class="modal-container">

        <!-- Cabecera del Modal -->
        <div class="modal-header">
            <h2>Agregar Registro</h2>
            <button type="button" id="modal-close-fc" class="modal-close-btn">&times;</button>
        </div>

        <!-- Formulario CRUD (Crear) -->
        <form action="../controller_formato_conciliador.php" method="POST" class="modal-form" id="form-agregar-fc">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear">

            <div class="form-grid">
                <!-- Columna Izquierda -->
                <div class="form-column">
                    <div class="form-group">
                        <label for="fc_sku">SKU:</label>
                        <input type="text" id="fc_sku" name="sku" placeholder="Código SKU" required>
                    </div>

                    <div class="form-group">
                        <label for="fc_lote">Lote:</label>
                        <input type="text" id="fc_lote" name="lote" placeholder="Lote del producto" required>
                    </div>

                    <div class="form-group">
                        <label for="fc_descripcion">Descripción:</label>
                        <input type="text" id="fc_descripcion" name="descripcion" placeholder="Se completa automáticamente con el SKU y el lote" required>
                        <small class="form-text" id="fc_mensaje_busqueda"></small>
                    </div>

                    <div class="form-group">
                        <label for="fc_fecha_vencimiento">Fecha De Vencimiento:</label>
                        <input type="date" id="fc_fecha_vencimiento" name="fecha_vencimiento">
                    </div>

                    <!-- La cantidad se registra desglosada: cajas completas + SALDOS (las unidades
                         que no alcanzan a formar una caja para ese SKU). Los dos campos van siempre
                         visibles porque la novedad es justamente cuando la última caja queda
                         incompleta. El total en unidades lo calcula el servidor con unidades_por_caja
                         de la maestra; acá solo se muestra en vivo para revisarlo antes de guardar. -->
                    <div class="form-group">
                        <label for="fc_cajas">Cajas:</label>
                        <input type="number" id="fc_cajas" name="cajas" placeholder="Cajas completas" min="0" value="0" required>
                    </div>

                    <div class="form-group">
                        <label for="fc_saldos">Saldos:</label>
                        <input type="number" id="fc_saldos" name="saldos" placeholder="Unidades que no completan una caja" min="0" value="0" required>
                        <small class="form-text" id="fc_total_unidades"></small>
                    </div>
                </div>

                <!-- Columna Derecha -->
                <div class="form-column">
                    <div class="form-group">
                        <label for="fc_fecha">Fecha:</label>
                        <input type="date" id="fc_fecha" name="fecha" required>
                    </div>

                    <!-- Responsable/Código Responsable/Turno ya no se eligen a mano: Responsable y
                         su código salen de quién está logueado (99 = Administrador), y el turno de
                         la hora del servidor al guardar. Esto es solo informativo, no se envía —
                         el servidor vuelve a calcular todo por su cuenta al recibir el formulario. -->
                    <div class="form-group">
                        <label>Responsable:</label>
                        <input type="text" value="<?php echo htmlspecialchars($nombreUsuario . ' — ' . obtenerCodigoResponsablePorRol($rolUsuario)); ?>" disabled>
                    </div>

                    <div class="form-group">
                        <label>Turno:</label>
                        <input type="text" value="Turno <?php echo calcularTurnoActual(); ?> (según la hora actual)" disabled>
                    </div>

                    <div class="form-group">
                        <label for="fc_novedades">Novedades:</label>
                        <input type="text" id="fc_novedades" name="novedades" placeholder="Opcional">
                    </div>

                    <!-- Cuántas estibas idénticas salieron de esta producción. El servidor crea una
                         fila por estiba con exactamente estos mismos datos. El tope sale de
                         maxEstibasPorRegistro(), el mismo que valida el controlador. -->
                    <div class="form-group">
                        <label for="fc_cantidad_estibas">Cantidad de estibas:</label>
                        <div class="stepper-cantidad">
                            <button type="button" class="stepper-btn" id="fc_estibas_menos" aria-label="Restar una estiba">&minus;</button>
                            <input type="number" id="fc_cantidad_estibas" name="cantidad_estibas"
                                   min="1" max="<?php echo maxEstibasPorRegistro(); ?>" value="1" required>
                            <button type="button" class="stepper-btn" id="fc_estibas_mas" aria-label="Sumar una estiba">+</button>
                        </div>
                        <small class="form-text" id="fc_estibas_ayuda">Se creará 1 fila con estos datos.</small>
                    </div>

                    <div class="form-group">
                        <label for="fc_estado">Estado:</label>
                        <select id="fc_estado" name="estado" required>
                            <option value="" disabled selected>Selecciona estado</option>
                            <?php foreach (obtenerEstadosFormatoConciliador() as $estadoOpcion): ?>
                                <option value="<?php echo htmlspecialchars($estadoOpcion); ?>"><?php echo htmlspecialchars($estadoOpcion); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Botones de Acción -->
            <div class="modal-footer">
                <button type="button" id="btn-cerrar-modal-fc" class="btn-cerrar">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Agregar Registro</button>
            </div>
        </form>

    </div>
</div>
