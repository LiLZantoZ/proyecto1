<!-- VENTANA MODAL PARA AGREGAR USUARIO -->
<div id="modal-agregar" class="modal-overlay" style="display: none;">
    <div class="modal-container">
        
        <!-- Cabecera del Modal -->
        <div class="modal-header">
            <h2>Agregar Nuevo Usuario</h2>
            <button type="button" id="modal-close" class="modal-close-btn">&times;</button>
        </div>

        <!-- Formulario CRUD (Crear) -->
        <form action="../controller_usuarios.php" method="POST" enctype="multipart/form-data" class="modal-form">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="crear">

            <div class="form-grid">
                <!-- Columna Izquierda -->
                <div class="form-column">
                    <div class="form-group">
                        <label for="nombreCompleto">Nombre Completo:</label>
                        <input type="text" id="nombreCompleto" name="nombreCompleto" placeholder="Nombre completo" required>
                    </div>

                    <div class="form-group">
                        <label for="nombre_usuario">Nombre de Usuario:</label>
                        <input type="text" id="nombre_usuario" name="nombre_usuario" placeholder="Nombre de usuario" required>
                    </div>

                    <div class="form-group">
                        <label for="cedula_usuario">Cédula:</label>
                        <input type="text" id="cedula_usuario" name="cedula_usuario" placeholder="Número de cédula" required>
                    </div>

                    <div class="form-group">
                        <label for="telefono_usuario">Teléfono:</label>
                        <input type="text" id="telefono_usuario" name="telefono_usuario" placeholder="Teléfono" required>
                    </div>
                </div>

                <!-- Columna Derecha -->
                <div class="form-column">
                    <div class="form-group">
                        <label for="estado">Estado:</label>
                        <select id="estado" name="estado" required>
                            <option value="">Selecciona estado</option>
                            <option value="Activo">Activo</option>
                            <option value="Inactivo">Inactivo</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="id_rol">Rol:</label>
                        <select id="id_rol" name="id_rol" required>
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
                    <div class="form-group" id="tipo_despacho_grupo" style="display: none;">
                        <label for="tipo_despacho">Tipo de Despacho:</label>
                        <select id="tipo_despacho" name="tipo_despacho">
                            <option value="">Selecciona el tipo</option>
                            <option value="Nacionales">Nacionales</option>
                            <option value="Locales">Locales</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="contrasena_usuario">Contraseña:</label>
                        <input type="password" id="contrasena_usuario" name="contrasena_usuario" placeholder="Contraseña" minlength="8" required>
                    </div>

                    <div class="form-group">
                        <label for="imagen_url_usuario">Imagen de Perfil:</label>
                        <input type="file" id="imagen_url_usuario" name="imagen_url_usuario" accept="image/png, image/jpeg, image/jpg, image/gif" required>
                        <small class="form-text">Formatos permitidos: JPG, PNG, GIF.</small>
                    </div>
                </div>
            </div>

            <!-- Botones de Acción -->
            <div class="modal-footer">
                <button type="button" id="btn-cerrar-modal" class="btn-cerrar">Cerrar</button>
                <button type="submit" class="btn-agregar-usuario">Agregar Usuario</button>
            </div>
        </form>

    </div>
</div>