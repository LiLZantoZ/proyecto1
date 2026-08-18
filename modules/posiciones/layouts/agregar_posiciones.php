<!-- =========================================
     MODAL CREAR POSICIÓN
     ========================================= -->
<div id="modalCrearPosicion" class="modal-overlay">
    <div class="modal-container">
        
        <div class="modal-header">
            <h3>Agregar Nueva Posición</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalCrear()">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/posiciones/controller_posiciones.php" method="POST">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear">

            <div class="modal-body">
                <div class="form-row">

                    <div class="form-group">
                        <label for="ubicacion">Ubicación:</label>
                        <input type="text" id="ubicacion" name="ubicacion" placeholder="Ej: AM1N1A1" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="estado">Estado:</label>
                        <select id="estado" name="estado" required>
                            <option value="" disabled selected>Selecciona estado</option>
                            <option value="Disponible">Disponible</option>
                            <option value="Ocupado">Ocupado</option>
                        </select>
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label for="pasillo">Pasillo:</label>
                        <input type="text" id="pasillo" name="pasillo" placeholder="Ej: 12" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="seccion">Sección:</label>
                        <input type="text" id="seccion" name="seccion" placeholder="Ej: A" required autocomplete="off">
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalCrear()">Cerrar</button>
                <button type="submit" class="btn-modal-submit">Agregar Posición</button>
            </div>
        </form>

    </div>
</div>