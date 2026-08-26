<!-- VENTANA MODAL PARA EDITAR USUARIO -->
<div id="modal-editar" class="modal-overlay" style="display: none;">
    <div class="modal-container">
        
        <!-- Cabecera del Modal -->
        <div class="modal-header">
            <h2>Editar Usuario</h2>
            <button type="button" id="modal-editar-close" class="modal-close-btn">&times;</button>
        </div>

        <!-- Formulario CRUD (Actualizar) - Se usa la clase .modal-form para el scroll y padding -->
        <form action="../controller_usuarios.php" method="POST" enctype="multipart/form-data" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="actualizar">
            <input type="hidden" id="edit_id_usuario" name="id_usuario">
            <!-- Campo oculto para conservar la foto actual si no se sube una nueva -->
            <input type="hidden" id="edit_imagen_actual" name="imagen_actual">

            <div class="form-grid">
                <!-- Columna Izquierda -->
                <div class="form-column">
                    <div class="form-group">
                        <label for="edit_nombreCompleto">Nombre Completo:</label>
                        <input type="text" id="edit_nombreCompleto" name="nombreCompleto" placeholder="Nombre completo" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_nombre_usuario">Nombre de Usuario:</label>
                        <input type="text" id="edit_nombre_usuario" name="nombre_usuario" placeholder="Nombre de usuario" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_cedula_usuario">Cédula:</label>
                        <input type="text" id="edit_cedula_usuario" name="cedula_usuario" placeholder="Número de cédula" required>
                    </div>

                    <div class="form-group">
                        <label for="edit_telefono_usuario">Teléfono:</label>
                        <input type="text" id="edit_telefono_usuario" name="telefono_usuario" placeholder="Teléfono">
                    </div>
                </div>

                <!-- Columna Derecha -->
                <div class="form-column">
                    <div class="form-group">
                        <label for="edit_estado">Estado:</label>
                        <select id="edit_estado" name="estado" required>
                            <option value="">Selecciona estado</option>
                            <option value="Activo">Activo</option>
                            <option value="Inactivo">Inactivo</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="edit_id_rol">Rol:</label>
                        <select id="edit_id_rol" name="id_rol" required>
                            <option value="">Selecciona un rol</option>
                            <?php if (!empty($roles)): ?>
                                <?php foreach ($roles as $rol): ?>
                                    <option value="<?php echo $rol['id_rol']; ?>"
                                            data-despacho="<?php echo $rol['nombre_rol'] === 'Despacho' ? '1' : '0'; ?>">
                                        <?php echo htmlspecialchars($rol['nombre_rol']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <!-- Solo para el rol Despacho: un usuario de despacho atiende Nacionales o
                         Locales. Nace oculto y el JS lo muestra al elegir ese rol; también le
                         pone y le quita el required, porque un campo required escondido bloquea
                         el envío del formulario sin decir por qué. -->
                    <div class="form-group" id="edit_tipo_despacho_grupo" style="display: none;">
                        <label for="edit_tipo_despacho">Tipo de Despacho:</label>
                        <select id="edit_tipo_despacho" name="tipo_despacho">
                            <option value="">Selecciona el tipo</option>
                            <option value="Nacionales">Nacionales</option>
                            <option value="Locales">Locales</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="edit_contrasena_usuario">Contraseña (Opcional):</label>
                        <input type="password" id="edit_contrasena_usuario" name="contrasena_usuario" placeholder="Dejar en blanco para mantener la actual" minlength="8">
                        <small class="form-text">Solo llena este campo si deseas cambiar la contraseña.</small>
                    </div>

                    <div class="form-group">
                        <label for="edit_imagen_url_usuario">Imagen de Perfil:</label>
                        
                        <!-- Vista previa de la imagen actual cargada en BD -->
                        <div style="margin: 10px 0; text-align: center;">
                            <img id="edit_preview_imagen" src="" alt="Vista previa" style="max-width: 110px; max-height: 110px; border-radius: 8px; object-fit: cover; border: 1px solid #ccc; display: none; margin: 0 auto;">
                            <p id="edit_texto_imagen_actual" style="font-size: 12px; color: #666; margin-top: 5px;"></p>
                        </div>

                        <!-- Campo para seleccionar una nueva imagen -->
                        <input type="file" id="edit_imagen_url_usuario" name="imagen_url_usuario" accept="image/png, image/jpeg, image/jpg, image/gif">
                        <small class="form-text">Si seleccionas un archivo nuevo, reemplazará la imagen actual.</small>
                    </div>
                </div>
            </div>

            <!-- Botones de Acción dentro del flujo del form o separados, pero con la clase .modal-footer -->
            <div class="modal-footer">
                <button type="button" id="btn-cerrar-modal-editar" class="btn-cerrar">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Guardar Cambios</button>
            </div>
        </form>

    </div>
</div>