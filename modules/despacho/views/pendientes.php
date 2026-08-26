<?php
// modules/despacho/views/pendientes.php
// Los pedidos que todavía no salieron. Es la pantalla a la que apunta el aviso que le llega al
// usuario cuando inicia sesión.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_programacion', BASE_URL . '/public/login.php');

$pendientes = obtenerPedidosPendientes($pdo);
$resumen    = resumenPedidosPendientes($pdo);
// Qué pedidos ya tienen Formato A. Se trae el conjunto entero de una vez y no se pregunta por
// cada fila: son decenas de filas y sería una consulta por cada una para el mismo dato.
$conFormatoA = pedidosConFormatoARegistrado($pdo);
// Un camión sale UNA vez con todos sus pedidos adentro: la columna de acción se agrupa por
// placa con un solo botón, en vez de repetir el mismo clic por cada cliente de la ruta.
$gruposPendientes = agruparPendientesPorPlaca($pendientes, $conFormatoA);

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    $imagenRuta = (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0)
        ? $imagenBD
        : BASE_URL . '/' . ltrim($imagenBD, '/');
} else {
    $imagenRuta = $imagenDefault;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos Pendientes - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Pedidos Pendientes</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Pendientes: <?php echo $resumen['total']; ?></span>
                <span class="stat-pill <?php echo $resumen['atrasados'] > 0 ? 'stat-estado-defectuoso' : 'stat-estado-disponible'; ?>">
                    De días anteriores: <?php echo $resumen['atrasados']; ?>
                </span>
                <span class="stat-pill stat-libre">Peso: <?php echo number_format($resumen['peso'], 1); ?> kg</span>
            </div>
        </header>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Pedido</th>
                        <th>Liberación</th>
                        <th>Cliente</th>
                        <th>Zona</th>
                        <th>Municipio</th>
                        <th class="text-center">Peso (kg)</th>
                        <th class="text-center">Cajas</th>
                        <th>Placa</th>
                        <th>Observación</th>
                        <th class="text-center">Despachado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($gruposPendientes)): ?>
                        <?php $indiceFila = 0; ?>
                        <?php foreach ($gruposPendientes as $g):
                            $indiceFila++;
                            // Para el modal: la placa si la hay, si no el tipo contratado (así trabaja
                            // Nacionales, que no conoce la placa hasta el día del despacho).
                            $textoVehiculo = $g['placa'] !== ''
                                ? $g['placa'] . (!empty($g['tipo_vehiculo']) ? ' — ' . $g['tipo_vehiculo'] : '')
                                : ($g['tipo_vehiculo'] ?? 'Sin asignar');

                            // Qué se le muestra al confirmar: un pedido o la lista del vehículo
                            $etiquetasPedidos = [];
                            foreach ($g['pedidos'] as $pg) {
                                $etiquetasPedidos[] = $pg['referencia'] . ($pg['parte'] !== '' ? '-' . $pg['parte'] : '');
                            }
                            $textoClientes = count($g['clientes']) === 1
                                ? $g['clientes'][0]
                                : count($g['clientes']) . ' clientes';
                        ?>
                            <?php foreach ($g['pedidos'] as $indiceEnGrupo => $p):
                                $etiqueta = $p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '');
                            ?>
                            <tr class="<?php echo $p['atrasado'] ? 'fila-semaforo-rojo' : ''; ?><?php echo $g['cantidad'] > 1 ? ' fila-grupo-placa' : ''; ?>">
                                <td><strong><?php echo htmlspecialchars($etiqueta); ?></strong></td>
                                <td style="white-space: nowrap;">
                                    <?php echo !empty($p['fecha_liberacion']) ? date('d/m/Y', strtotime($p['fecha_liberacion'])) : ''; ?>
                                    <?php if ($p['atrasado']): ?>
                                        <span class="badge-estado sin-conciliar" title="Este pedido es de un día anterior y todavía no salió">atrasado</span>
                                    <?php endif; ?>
                                </td>
                                <td style="min-width: 200px;"><?php echo htmlspecialchars($p['cliente'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($p['zona'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($p['municipio'] ?? ''); ?></td>
                                <td class="text-center dato-destacado"><?php echo number_format((float) $p['peso'], 2); ?></td>
                                <td class="text-center"><?php echo number_format((float) $p['cajas'], 0); ?></td>
                                <td><?php echo htmlspecialchars($p['placa'] ?: '—'); ?></td>
                                <td style="min-width: 150px;"><?php echo htmlspecialchars($p['observacion'] ?? ''); ?></td>
                                <?php if ($indiceEnGrupo === 0): ?>
                                <!-- Una sola celda para todo el vehículo: el rowspan la estira sobre sus filas
                                     y deja UN botón por camión, no uno por cliente. -->
                                <td class="text-center celda-despachar-grupo" rowspan="<?php echo $g['cantidad']; ?>">
                                    <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST"
                                          style="display: inline;" id="form-despachar-<?php echo $indiceFila; ?>">
                                        <?php campoCSRF(); ?>
                                        <input type="hidden" name="accion" value="marcar_despachado">
                                        <input type="hidden" name="despachado" value="1">
                                        <?php if ($g['placa'] !== ''): ?>
                                            <!-- Por placa: el controlador marca todos los pendientes de ese vehículo -->
                                            <input type="hidden" name="placa" value="<?php echo htmlspecialchars($g['placa']); ?>">
                                        <?php else: ?>
                                            <!-- Sin placa el pedido no se agrupa con nadie: viaja identificado por sí mismo -->
                                            <input type="hidden" name="referencia" value="<?php echo htmlspecialchars($p['referencia']); ?>">
                                            <input type="hidden" name="parte" value="<?php echo htmlspecialchars($p['parte']); ?>">
                                        <?php endif; ?>
                                        <?php if ($g['tiene_vehiculo']): ?>
                                            <!-- type="button": NO envía. Abre el modal, y el modal envía este form.
                                                 Marcar despachado saca los pedidos de esta lista y hay trabajo que
                                                 hacer en otras pantallas, así que no puede ser un clic al descuido. -->
                                            <button type="button" class="btn-despachar btn-abrir-despachar"
                                                    data-form="form-despachar-<?php echo $indiceFila; ?>"
                                                    data-cantidad="<?php echo (int) $g['cantidad']; ?>"
                                                    data-pedido="<?php echo htmlspecialchars(implode(', ', $etiquetasPedidos)); ?>"
                                                    data-cliente="<?php echo htmlspecialchars($textoClientes); ?>"
                                                    data-vehiculo="<?php echo htmlspecialchars($textoVehiculo); ?>"
                                                    data-peso="<?php echo number_format($g['peso'], 2); ?>"
                                                    data-cajas="<?php echo number_format($g['cajas'], 0); ?>"
                                                    data-formato-a="<?php echo $g['con_formato_a'] ? '1' : '0'; ?>"
                                                    data-sin-formato-a="<?php echo (int) $g['sin_formato_a']; ?>">
                                                <i class="fa-solid fa-truck-ramp-box"></i>
                                                <?php echo $g['cantidad'] > 1 ? 'Despachar ' . $g['cantidad'] : 'Despachar'; ?>
                                            </button>
                                        <?php else: ?>
                                            <!-- Sin vehículo no hay nada que despachar. Se deja el botón a la vista
                                                 pero apagado, con el motivo: esconderlo dejaría la columna vacía y
                                                 sin explicación de por qué esta fila no se puede cerrar. -->
                                            <button type="button" class="btn-despachar btn-despachar-bloqueado" disabled
                                                    title="Este pedido todavía no tiene vehículo asignado. Asignáselo en Programación.">
                                                <i class="fa-solid fa-ban"></i> Sin vehículo
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="10" class="sin-registros">No queda ningún pedido pendiente. Todo despachado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

<?php include __DIR__ . '/../layouts/modal_confirmar_despacho.php'; ?>

</body>
</html>
