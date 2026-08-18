    <div class="asignaciones-container">

        <!-- FORMULARIO NUEVA ASIGNACIÓN — cada zona se asigna a DOS personas (no una), para
             que el doble conteo lo hagan de verdad dos personas trabajando juntas esa zona. -->
        <form method="POST" action="<?php echo BASE_URL; ?>/modules/inventario/controller_conteo_inventario.php?accion=asignar" class="form-nueva-asignacion" id="formNuevaAsignacion">
            <?php campoCSRF(); ?>
            <div class="form-group">
                <label for="asig_pasillo">Pasillo</label>
                <input type="text" id="asig_pasillo" name="pasillo" placeholder="Ej: 5" required>
            </div>
            <div class="form-group">
                <label for="asig_seccion">Sección</label>
                <input type="text" id="asig_seccion" name="seccion_fisica" placeholder="Ej: H" required>
            </div>
            <div class="form-group">
                <label for="asig_numero">Conteo</label>
                <select id="asig_numero" name="numero_conteo" required>
                    <option value="1">Conteo #1</option>
                    <option value="2">Conteo #2</option>
                </select>
            </div>
            <div class="form-group" style="flex: 2;">
                <label for="asig_usuario">Persona 1</label>
                <select id="asig_usuario" name="id_usuario" required>
                    <option value="" disabled selected>Selecciona persona</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?php echo $u['id_usuario']; ?>"><?php echo htmlspecialchars($u['nombreCompleto']); ?> (<?php echo htmlspecialchars($u['nombre_rol'] ?? ''); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex: 2;">
                <label for="asig_usuario_2">Persona 2</label>
                <select id="asig_usuario_2" name="id_usuario_2" required>
                    <option value="" disabled selected>Selecciona persona</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?php echo $u['id_usuario']; ?>"><?php echo htmlspecialchars($u['nombreCompleto']); ?> (<?php echo htmlspecialchars($u['nombre_rol'] ?? ''); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-crear-posicion">
                <i class="fa-solid fa-plus"></i> Asignar
            </button>
        </form>

        <!-- TABLA DE ASIGNACIONES -->
        <div class="table-container">
            <table class="styled-table">
                <thead>
                    <tr>
                        <th>Pasillo</th>
                        <th>Sección</th>
                        <th>Conteo</th>
                        <th>Persona 1</th>
                        <th>Rol 1</th>
                        <th>Persona 2</th>
                        <th>Rol 2</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($asignaciones)): ?>
                        <?php foreach ($asignaciones as $a): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($a['pasillo']); ?></td>
                                <td><?php echo htmlspecialchars($a['seccion_fisica']); ?></td>
                                <td>Conteo #<?php echo (int) $a['numero_conteo']; ?></td>
                                <td><?php echo htmlspecialchars($a['usuario_nombre'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($a['usuario_rol'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($a['usuario2_nombre'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($a['usuario2_rol'] ?? ''); ?></td>
                                <td>
                                    <label class="checkbox-estiba" style="display:inline-flex;">
                                        <input type="checkbox" onchange="toggleAsignacionCompletada(<?php echo $a['id']; ?>, this.checked)" <?php echo $a['completado'] ? 'checked' : ''; ?>>
                                        <span class="custom-checkbox"></span>
                                        <span style="margin-left:6px;"><?php echo $a['completado'] ? 'Completado' : 'Pendiente'; ?></span>
                                    </label>
                                </td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/modules/inventario/controller_conteo_inventario.php?accion=eliminar_asignacion&id=<?php echo $a['id']; ?>&csrf_token=<?php echo urlencode(generarTokenCSRF()); ?>"
                                       class="btn-action btn-delete"
                                       onclick="return confirm('¿Eliminar esta asignación?');">
                                        <i class="fa-solid fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" style="text-align:center; padding:20px;">No hay asignaciones registradas todavía.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Persona 1 y Persona 2 no pueden ser la misma — el servidor también lo valida
        // (error=misma_persona), esto solo evita el viaje de ida y vuelta cuando se puede.
        document.getElementById('formNuevaAsignacion')?.addEventListener('submit', function (e) {
            const p1 = document.getElementById('asig_usuario').value;
            const p2 = document.getElementById('asig_usuario_2').value;
            if (p1 && p2 && p1 === p2) {
                e.preventDefault();
                if (window.Swal) {
                    Swal.fire({ icon: 'warning', title: 'Atención', text: 'Persona 1 y Persona 2 deben ser distintas.', confirmButtonColor: '#d33' });
                } else {
                    alert('Persona 1 y Persona 2 deben ser distintas.');
                }
            }
        });
    </script>
