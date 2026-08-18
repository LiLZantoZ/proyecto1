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

                    <div class="form-group">
                        <label for="fc_cantidad">Cantidad:</label>
                        <input type="number" id="fc_cantidad" name="cantidad" placeholder="Cantidad" min="1" required>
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
