<?php
// modules/despacho/views/programacion.php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_programacion', BASE_URL . '/public/login.php');

$pedidos   = obtenerPedidosDespacho($pdo);
$vehiculos = obtenerVehiculosDespacho($pdo);

// Para el panel "Gestionar Vehículos" hacen falta TODOS, también los inactivos (si no, dar de baja
// un vehículo lo haría desaparecer del panel y no habría forma de reactivarlo).
$vehiculosFlota = obtenerVehiculosDespacho($pdo, false);

// Tipos ya usados con su capacidad, para autocompletar el formulario de alta.
$tiposVehiculo = [];
foreach ($vehiculosFlota as $v) {
    if (!isset($tiposVehiculo[$v['tipo']])) { $tiposVehiculo[$v['tipo']] = (float) $v['capacidad_kg']; }
}

// La pantalla se parte en dos: lo que falta por programar y lo que ya tiene vehículo. Antes iba
// todo mezclado y la única pista era el fondo verde de las filas sin placa; separarlos deja ver de
// un vistazo cuánto trabajo queda. El corte es por PLACA asignada, no por "despachado" (ese otro
// estado se maneja en Pedidos Pendientes).
$grupos = agruparPedidosPorProgramacion($pedidos);

// Totales del día
$totalPedidos = count($pedidos);
$sinPlaca     = count($grupos['pendientes']['pedidos']);
$pesoTotal    = $grupos['pendientes']['peso']  + $grupos['programados']['peso'];
$cajasTotal   = $grupos['pendientes']['cajas'] + $grupos['programados']['cajas'];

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
    <title>Programación de Despacho - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar DESPUÉS de <body> — evita el Quirks Mode (ver nota en formato_conciliador.php)
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Programación de Despacho</h2>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Pedidos: <?php echo $totalPedidos; ?></span>
                <span class="stat-pill <?php echo $sinPlaca > 0 ? 'stat-estado-defectuoso' : 'stat-estado-disponible'; ?>">
                    Sin vehículo: <?php echo $sinPlaca; ?>
                </span>
                <span class="stat-pill stat-libre">Peso: <?php echo number_format($pesoTotal, 1); ?> kg</span>
                <span class="stat-pill stat-ocupado">Cajas: <?php echo number_format($cajasTotal, 0); ?></span>
                <?php if (!empty($pedidos)): ?>
                    <!-- Descarga directa: es un <a> normal, no pasa por JS (mismo botón que Picking) -->
                    <a class="btn-crear-producto"
                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=descargar_programacion_pdf"
                       style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-pdf"></i> Descargar Programación
                    </a>
                <?php endif; ?>
                <button type="button" class="btn-crear-producto" id="btn-abrir-vehiculos">
                    <i class="fa-solid fa-truck"></i> Gestionar Vehículos
                </button>
            </div>
        </header>

        <!-- Búsqueda en partes, mismo patrón que Posiciones y Formato Conciliador -->
        <section class="search-container-posiciones search-container-posiciones-grupo search-container-conciliador-grupo">
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-hashtag search-icon-posiciones"></i>
                <input type="text" id="dp-buscador-pedido" class="search-input-posiciones" placeholder="Buscar por pedido...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-user search-icon-posiciones"></i>
                <input type="text" id="dp-buscador-cliente" class="search-input-posiciones" placeholder="Buscar por cliente...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-map-location-dot search-icon-posiciones"></i>
                <input type="text" id="dp-buscador-barrio" class="search-input-posiciones" placeholder="Buscar por barrio...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-truck search-icon-posiciones"></i>
                <input type="text" id="dp-buscador-placa" class="search-input-posiciones" placeholder="Buscar por placa...">
            </div>
            <div class="search-input-posiciones-wrap">
                <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
                <input type="text" id="dp-buscador-general" class="search-input-posiciones" placeholder="Vendedor, municipio, observación...">
            </div>
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha" id="tabla-programacion">
                <thead>
                    <tr>
                        <th>Barrio</th>
                        <th>Vendedor</th>
                        <th>M. Pago</th>
                        <th>Fecha De Liberación</th>
                        <th>Pedido</th>
                        <th>Código</th>
                        <th>Cliente</th>
                        <th>Municipio</th>
                        <th class="text-center">Peso (kg)</th>
                        <th class="text-center">Cajas</th>
                        <th class="text-center">Valor</th>
                        <th>Placa</th>
                        <th class="text-center">Consec.</th>
                        <th>Observación</th>
                        <th class="text-center">Transporte</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($pedidos)): ?>
                        <?php
                        // Los dos grupos comparten el mismo <table> (una sola tabla mantiene las
                        // columnas alineadas y deja que el buscador siga trabajando sobre todas las
                        // filas de una sola pasada).
                        $bloques = [
                            ['clave' => 'pendientes',  'titulo' => 'Pendientes de Programar',
                             'icono' => 'fa-circle-exclamation',
                             'vacio' => 'No queda ningún pedido sin vehículo: está todo programado.'],
                            ['clave' => 'programados', 'titulo' => 'Ya Programados',
                             'icono' => 'fa-circle-check',
                             'vacio' => 'Todavía no se programó ningún pedido.'],
                        ];
                        ?>
                        <?php foreach ($bloques as $bloque): ?>
                            <?php $g = $grupos[$bloque['clave']]; ?>
                            <tr class="fila-grupo-despacho fila-grupo-<?php echo $bloque['clave']; ?>"
                                data-grupo="<?php echo $bloque['clave']; ?>">
                                <td colspan="15">
                                    <span class="grupo-despacho-titulo">
                                        <i class="fa-solid <?php echo $bloque['icono']; ?>"></i>
                                        <?php echo $bloque['titulo']; ?>
                                    </span>
                                    <span class="grupo-despacho-resumen" data-grupo-resumen="<?php echo $bloque['clave']; ?>">
                                        <?php echo count($g['pedidos']); ?> pedido(s)
                                        · <?php echo number_format($g['peso'], 1); ?> kg
                                        · <?php echo number_format($g['cajas'], 0); ?> cajas
                                    </span>
                                </td>
                            </tr>

                            <?php if (empty($g['pedidos'])): ?>
                                <tr class="fila-grupo-vacia" data-grupo-vacio="<?php echo $bloque['clave']; ?>">
                                    <td colspan="15" class="sin-registros"><?php echo $bloque['vacio']; ?></td>
                                </tr>
                            <?php endif; ?>

                            <?php foreach ($g['pedidos'] as $p):
                                $sinMaestra = (int) $p['lineas_sin_maestra'] > 0;
                                $etiquetaPedido = $p['referencia'] . ($p['parte'] !== '' ? '-' . $p['parte'] : '');
                            ?>
                                <tr data-pedido="<?php echo htmlspecialchars($etiquetaPedido); ?>"
                                    data-cliente="<?php echo htmlspecialchars($p['cliente'] ?? ''); ?>"
                                    data-barrio="<?php echo htmlspecialchars($p['barrio'] ?? ''); ?>"
                                    data-placa="<?php echo htmlspecialchars($p['placa'] ?? ''); ?>"
                                    data-pertenece="<?php echo $bloque['clave']; ?>"
<?php // El buscador recalcula el resumen de cada grupo con estos dos, para que los kg y las
     // cajas del encabezado no contradigan lo que quedó visible tras filtrar ?>
                                    data-peso="<?php echo (float) $p['peso']; ?>"
                                    data-cajas="<?php echo (float) $p['cajas']; ?>"
<?php // La zona salió de su columna propia (ahora muestra el barrio) pero sigue siendo buscable acá ?>
                                    data-general="<?php echo htmlspecialchars(($p['codigo_cliente'] ?? '') . ' ' . ($p['vendedor'] ?? '') . ' ' . ($p['municipio'] ?? '') . ' ' . ($p['zona'] ?? '') . ' ' . ($p['observacion'] ?? '')); ?>"
                                    class="<?php echo empty($p['placa']) ? 'fila-sin-conciliar' : ''; ?>">
                                    <td><?php echo htmlspecialchars($p['barrio'] ?? 'Sin barrio'); ?></td>
                                    <td><?php echo htmlspecialchars($p['vendedor'] ?? ''); ?></td>
                                    <td class="text-center"><?php echo htmlspecialchars($p['medio_pago'] ?? ''); ?></td>
                                    <td style="white-space: nowrap;"><?php echo !empty($p['fecha_liberacion']) ? date('d/m/Y', strtotime($p['fecha_liberacion'])) : ''; ?></td>
                                    <td><strong><?php echo htmlspecialchars($etiquetaPedido); ?></strong></td>
                                    <td><?php echo htmlspecialchars($p['codigo_cliente'] ?? ''); ?></td>
                                    <td style="min-width: 200px;">
                                        <?php echo htmlspecialchars($p['cliente'] ?? ''); ?>
                                        <?php if ($sinMaestra): ?>
                                            <span class="badge-estado sin-conciliar" title="Hay <?php echo (int) $p['lineas_sin_maestra']; ?> línea(s) cuyo SKU no está en la maestra: su peso no se pudo calcular">
                                                <i class="fa-solid fa-triangle-exclamation"></i> SKU sin maestra
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($p['municipio'] ?? ''); ?></td>
                                    <td class="text-center dato-destacado"><?php echo number_format((float) $p['peso'], 2); ?></td>
                                    <td class="text-center"><?php echo number_format((float) $p['cajas'], 0); ?></td>
                                    <td class="text-center"><?php echo number_format((float) $p['valor_pedido'], 0); ?></td>
                                    <td><?php echo htmlspecialchars($p['placa'] ?? '—'); ?></td>
                                    <td class="text-center"><?php echo $p['consecutivo'] !== null ? (int) $p['consecutivo'] : ''; ?></td>
                                    <td style="min-width: 160px;"><?php echo htmlspecialchars($p['observacion'] ?? ''); ?></td>
                                    <td class="text-center">
                                        <button type="button" class="btn-accion-icon btn-transporte"
                                                title="Modificar medio de transporte"
                                                data-referencia="<?php echo htmlspecialchars($p['referencia']); ?>"
                                                data-parte="<?php echo htmlspecialchars($p['parte']); ?>"
                                                data-peso="<?php echo (float) $p['peso']; ?>"
                                                data-placa="<?php echo htmlspecialchars($p['placa'] ?? ''); ?>"
                                                data-consecutivo="<?php echo $p['consecutivo'] !== null ? (int) $p['consecutivo'] : ''; ?>"
                                                data-observacion="<?php echo htmlspecialchars($p['observacion'] ?? ''); ?>"
                                                data-vehiculo="<?php echo (int) ($p['id_vehiculo'] ?? 0); ?>"
                                                data-cantidad="<?php echo (int) $p['cantidad_vehiculos']; ?>">
                                            <i class="fa-solid fa-truck-fast"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="15" class="sin-registros">
                                No hay pedidos cargados. Importá el corte del día desde la pantalla de Corte.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

<?php include __DIR__ . '/../layouts/modal_transporte.php'; ?>
<?php include __DIR__ . '/../layouts/modal_vehiculos.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    const DESPACHO_VEHICULOS = <?php echo json_encode($vehiculos, JSON_UNESCAPED_UNICODE); ?>;
    // Guardar un vehículo recarga la página; el controlador vuelve con ?gestion=vehiculos para
    // que el panel se reabra donde estaba en vez de dejar al usuario en la tabla.
    const ABRIR_GESTION_VEHICULOS = <?php echo (($_GET['gestion'] ?? '') === 'vehiculos') ? 'true' : 'false'; ?>;
</script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>

</body>
</html>
