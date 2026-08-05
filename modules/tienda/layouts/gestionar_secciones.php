<!-- =========================================
     MODAL GESTIONAR SECCIONES (TIENDA)
     ========================================= -->
<div id="modalGestionarSecciones" class="modal-overlay">
    <div class="modal-container">

        <div class="modal-header">
            <h3>Gestionar Secciones</h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalSecciones()">&times;</button>
        </div>

        <div class="modal-body">
            <div class="lista-secciones">
                <?php if (!empty($secciones)): ?>
                    <?php foreach ($secciones as $sec): ?>
                        <form method="POST" action="<?php echo BASE_URL; ?>/modules/tienda/controller_tienda.php?accion=actualizar_seccion" class="fila-seccion">
                            <?php campoCSRF(); ?>
                            <input type="hidden" name="id_seccion" value="<?php echo (int) $sec['id_seccion']; ?>">
                            <input type="text" name="nombre_seccion" value="<?php echo htmlspecialchars($sec['nombre_seccion']); ?>" class="input-seccion-nombre" required>
                            <button type="submit" class="btn-icon-seccion btn-icon-guardar" title="Guardar nombre">
                                <i class="fa-solid fa-check"></i>
                            </button>
                            <button type="button" class="btn-icon-seccion btn-icon-eliminar" title="Eliminar sección"
                                    onclick="confirmarEliminarSeccion(<?php echo (int) $sec['id_seccion']; ?>, '<?php echo htmlspecialchars(addslashes($sec['nombre_seccion'])); ?>')">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="sin-registros">No hay secciones creadas todavía.</p>
                <?php endif; ?>
            </div>

            <hr class="separador-secciones">

            <form method="POST" action="<?php echo BASE_URL; ?>/modules/tienda/controller_tienda.php?accion=crear_seccion" class="fila-seccion-nueva">
                <?php campoCSRF(); ?>
                <input type="text" name="nombre_seccion" placeholder="Nombre de la nueva sección (ej: Lácteos)" required autocomplete="off">
                <button type="submit" class="btn-modal-submit">Agregar Sección</button>
            </form>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn-modal-cancel" onclick="cerrarModalSecciones()">Cerrar</button>
        </div>
    </div>
</div>
