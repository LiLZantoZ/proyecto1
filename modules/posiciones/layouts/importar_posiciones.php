<!-- =========================================
     MODAL IMPORTAR POSICIONES DESDE EXCEL
     ========================================= -->
<div id="modalImportarPosiciones" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h3>Importar Posiciones desde Excel</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalImportar()">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/posiciones/controller_posiciones.php" method="POST" enctype="multipart/form-data">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="importar">

            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="archivo_ubicaciones">Archivo (columnas: Pasillo, Sección, Ubicación):</label>
                        <input type="file" id="archivo_ubicaciones" name="archivo_ubicaciones" accept=".xlsx,.xls" required>
                    </div>
                </div>
                <p style="color:#6b7280; font-size:13px; margin: 10px 0 0;">
                    Las posiciones que ya existan se actualizan (pasillo/sección); las que no existan se crean. No se elimina ninguna posición.
                </p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalImportar()">Cerrar</button>
                <button type="submit" class="btn-modal-submit"><i class="fa-solid fa-upload"></i> Importar</button>
            </div>
        </form>

    </div>
</div>
