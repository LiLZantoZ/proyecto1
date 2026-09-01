<?php
// modules/despacho/layouts/modal_vehiculos.php
// Panel "Gestionar Vehículos" de la Programación: la flota con la que se despacha.
//
// Un solo modal hace el alta Y la edición (el formulario de arriba cambia de modo al tocar el
// lápiz de una fila) en vez de abrir un modal sobre otro: los .modal-overlay apilados se pisan
// entre sí y quedan a medio camino. Guardar recarga la página, por eso el controlador vuelve con
// ?gestion=vehiculos y el JS reabre este panel.
//
// Para Despacho NACIONALES no se muestra nada de placas: a ellos les llega cualquier camión del
// tipo contratado, así que esta pantalla es un catálogo de TIPOS con su capacidad. Los registros
// quedan con placa NULL, que es el "vehículo genérico" que la tabla ya contemplaba.
//
// Espera $vehiculosFlota (TODOS, incluidos los inactivos) y $tiposVehiculo del que lo incluye.
$mvSinPlaca = esDespachoNacionales();
?>
<div id="modal-vehiculos" class="modal-overlay">
    <div class="modal-container modal-container-ancho">

        <div class="modal-header">
            <h2>Gestionar Vehículos</h2>
            <button type="button" class="modal-close-btn" id="cerrar-modal-vehiculos">&times;</button>
        </div>

        <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form" id="form-vehiculo">
            <?php campoCSRF(); ?>
            <!-- El JS cambia esta acción a editar_vehiculo y rellena mv_id al editar una fila -->
            <input type="hidden" name="accion" value="crear_vehiculo" id="mv_accion">
            <input type="hidden" name="id_vehiculo" value="" id="mv_id">

            <div class="modal-body">

                <p style="margin: 0 0 14px; font-size: 15px; font-weight: 600;" id="mv_titulo_form">
                    Agregar vehículo
                </p>

                <div class="form-grid">
                    <?php if (!$mvSinPlaca): ?>
                    <div class="form-column">
                        <div class="form-group">
                            <label for="mv_placa">Placa:</label>
                            <input type="text" id="mv_placa" name="placa" placeholder="Ej: WMP883"
                                   maxlength="20" autocomplete="off" required>
                            <small class="form-text">Se guarda en mayúsculas y sin espacios ni guiones.</small>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-column">
                        <div class="form-group">
                            <label for="mv_tipo">Tipo:</label>
                            <input type="text" id="mv_tipo" name="tipo" list="lista-tipos-vehiculo"
                                   placeholder="Ej: Turbo" maxlength="60" autocomplete="off" required>
                            <!-- Sugiere los tipos que ya existen, pero deja escribir uno nuevo -->
                            <datalist id="lista-tipos-vehiculo">
                                <?php foreach ($tiposVehiculo as $tipo => $capacidad): ?>
                                    <option value="<?php echo htmlspecialchars($tipo); ?>"
                                            data-capacidad="<?php echo (float) $capacidad; ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>

                    <div class="form-column">
                        <div class="form-group">
                            <label for="mv_capacidad">Capacidad (kg):</label>
                            <input type="number" id="mv_capacidad" name="capacidad_kg" min="1" step="0.01"
                                   placeholder="Ej: 5500" required>
                            <!-- El margen depende del tipo, así que el aviso NO queda fijo: el JS
                                 lo reescribe a medida que se escribe el tipo (ver
                                 actualizarAvisoMargen en scripts_despacho.js). Este texto, con el
                                 margen por defecto, es el que se ve antes de elegir tipo y el que
                                 queda si el JS no llega a correr. -->
                            <small class="form-text" id="mv_aviso_margen">
                                Se le descuentan <?php echo number_format(margenSeguridadDespachoKg(), 0); ?> kg
                                de margen al calcular si un pedido entra.
                            </small>
                        </div>
                    </div>

                    <div class="form-column">
                        <div class="form-group">
                            <label class="checkbox-estiba" style="display: flex; align-items: center; gap: 10px; margin-top: 26px;">
                                <input type="checkbox" id="mv_activo" name="activo" value="1" checked>
                                <span>Disponible para programar</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-bottom: 22px;">
                    <button type="button" class="btn-cerrar" id="mv_cancelar_edicion" style="display: none;">
                        Cancelar edición
                    </button>
                    <button type="submit" class="btn-agregar-usuario" id="mv_guardar">
                        <i class="fa-solid fa-plus"></i> Agregar vehículo
                    </button>
                </div>

                <div class="table-container-productos">
                    <table class="tabla-productos">
                        <thead>
                            <tr>
                                <?php if (!$mvSinPlaca): ?><th>Placa</th><?php endif; ?>
                                <th>Tipo</th>
                                <th class="text-center">Capacidad (kg)</th>
                                <th class="text-center">Carga útil (kg)</th>
                                <th class="text-center">Estado</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($vehiculosFlota)): ?>
                                <?php foreach ($vehiculosFlota as $v): ?>
                                    <tr>
                                        <?php if (!$mvSinPlaca): ?>
                                        <td>
                                            <?php if (!empty($v['placa'])): ?>
                                                <strong><?php echo htmlspecialchars($v['placa']); ?></strong>
                                            <?php else: ?>
                                                <span style="color: #9ca3af;" title="Vehículo genérico: solo aporta su capacidad para calcular si un pedido entra">
                                                    Sin placa
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <?php endif; ?>
                                        <td><?php echo htmlspecialchars($v['tipo']); ?></td>
                                        <td class="text-center"><?php echo number_format((float) $v['capacidad_kg'], 0); ?></td>
                                        <td class="text-center dato-destacado">
                                            <?php echo number_format(capacidadUtilDespacho($v['capacidad_kg'], $v['tipo']), 0); ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ((int) $v['activo'] === 1): ?>
                                                <span class="badge-estado registrado">Disponible</span>
                                            <?php else: ?>
                                                <span class="badge-estado sin-conciliar">Inactivo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="actions-cell">
                                            <a href="#" class="btn-action btn-editar-vehiculo"
                                               title="Editar vehículo"
                                               data-id="<?php echo (int) $v['id_vehiculo']; ?>"
                                               data-placa="<?php echo htmlspecialchars($v['placa'] ?? ''); ?>"
                                               data-tipo="<?php echo htmlspecialchars($v['tipo']); ?>"
                                               data-capacidad="<?php echo (float) $v['capacidad_kg']; ?>"
                                               data-activo="<?php echo (int) $v['activo']; ?>">
                                                <i class="fa-solid fa-pencil"></i>
                                            </a>
                                            <span class="separator">|</span>
                                            <a href="#" class="btn-action btn-delete btn-eliminar-vehiculo"
                                               title="Eliminar vehículo"
                                               data-id="<?php echo (int) $v['id_vehiculo']; ?>"
                                               data-etiqueta="<?php echo htmlspecialchars($v['placa'] ?: $v['tipo']); ?>"
                                               data-en-uso="<?php echo pedidosUsandoVehiculo($pdo, $v['id_vehiculo']); ?>">
                                                <i class="fa-solid fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?php echo $mvSinPlaca ? 5 : 6; ?>" class="sin-registros">
                                        Todavía no hay vehículos cargados. Agregá el primero con el formulario de arriba.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </form>

        <div class="modal-footer">
            <button type="button" class="btn-cerrar" id="cancelar-modal-vehiculos">Cerrar</button>
        </div>

    </div>
</div>
