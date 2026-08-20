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
                    <?php if (!empty($pendientes)): ?>
                        <?php foreach ($pendientes as $p):
                            $etiqueta = $p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '');
                        ?>
                            <tr class="<?php echo $p['atrasado'] ? 'fila-semaforo-rojo' : ''; ?>">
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
                                <td class="text-center">
                                    <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" style="display: inline;">
                                        <?php campoCSRF(); ?>
                                        <input type="hidden" name="accion" value="marcar_despachado">
                                        <input type="hidden" name="referencia" value="<?php echo htmlspecialchars($p['referencia']); ?>">
                                        <input type="hidden" name="parte" value="<?php echo htmlspecialchars($p['parte']); ?>">
                                        <input type="hidden" name="despachado" value="1">
                                        <button type="submit" class="btn-accion-icon" title="Marcar como despachado">
                                            <i class="fa-solid fa-circle-check"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="10" class="sin-registros">No queda ningún pedido pendiente. Todo despachado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

</body>
</html>
