<!-- =========================================
     MODAL CREAR POSICIÓN (TIENDA)
     ========================================= -->
<div id="modalCrearPosicionTienda" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h3>Agregar Nueva Posición</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalCrearTienda()">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/tienda/controller_tienda.php" method="POST">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear">

            <div class="modal-body">
                <div class="form-row">

                    <div class="form-group">
                        <label for="ubicacion_tienda">Ubicación:</label>
                        <input type="text" id="ubicacion_tienda" name="ubicacion" placeholder="Ej: T-BOC-01" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="id_seccion_tienda">Sección:</label>
                        <select id="id_seccion_tienda" name="id_seccion" required>
                            <option value="" disabled selected>Selecciona sección</option>
                            <?php foreach ($secciones as $sec): ?>
                                <option value="<?php echo $sec['id_seccion']; ?>"><?php echo htmlspecialchars($sec['nombre_seccion']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="estado_tienda">Estado:</label>
                        <select id="estado_tienda" name="estado" required>
                            <option value="" disabled selected>Selecciona estado</option>
                            <option value="Disponible">Disponible</option>
                            <option value="Ocupado">Ocupado</option>
                        </select>
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalCrearTienda()">Cerrar</button>
                <button type="submit" class="btn-modal-submit">Agregar Posición</button>
            </div>
        </form>

    </div>
</div>
