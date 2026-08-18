<!-- =========================================
     MODAL EDITAR POSICIÓN
     ========================================= -->
<div id="modalEditarPosicion" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h3>Editar Posición</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalEditar()">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/posiciones/controller_posiciones.php" method="POST">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="actualizar">
            <input type="hidden" name="id_posicion" id="editar_id_posicion">

            <div class="modal-body">
                <div class="form-row">

                    <div class="form-group">
                        <label for="editar_ubicacion">Ubicación:</label>
                        <input type="text" id="editar_ubicacion" name="ubicacion" placeholder="Ej: AM1N1A1" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="editar_estado">Estado:</label>
                        <select id="editar_estado" name="estado" required>
                            <option value="" disabled>Selecciona estado</option>
                            <option value="Disponible">Disponible</option>
                            <option value="Ocupado">Ocupado</option>
                        </select>
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label for="editar_pasillo">Pasillo:</label>
                        <input type="text" id="editar_pasillo" name="pasillo" placeholder="Ej: 12" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="editar_seccion">Sección:</label>
                        <input type="text" id="editar_seccion" name="seccion" placeholder="Ej: A" required autocomplete="off">
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalEditar()">Cerrar</button>
                <button type="submit" class="btn-modal-submit">Guardar Cambios</button>
            </div>
        </form>

    </div>
</div>
