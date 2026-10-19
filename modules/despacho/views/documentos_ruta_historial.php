<?php
// modules/despacho/views/documentos_ruta_historial.php
// Los Documentos de Ruta de UN despacho del Historial: Rutero, Planilla, Informe y Trazabilidad,
// para volver a verlos e imprimirlos después de que el camión salió.
//
// Documentos de Ruta calcula en vivo sobre el corte y la programación, y despachar borra las dos:
// un vehículo despachado desaparece de su selector. Acá los mismos papeles se rehacen desde el
// Formato A, que congeló los pedidos y el desglose por producto (ver rutaDeFormatoA y
// trazabilidadDeFormatoA en el modelo). Se reusan las MISMAS pestañas de Documentos de Ruta, así
// que el papel sale con el mismo encabezado y las mismas columnas que el día del despacho.
//
// Prioridades no está: es un papel de TODOS los vehículos del día, y un despacho del Historial es
// uno solo.
//
// Es de consulta: pide el permiso del Historial, igual que el resto de esa pantalla.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_historial', BASE_URL . '/public/login.php');

$rutaHistorial = BASE_URL . '/modules/despacho/views/historial.php';

$idFormatoA = (int) ($_GET['id'] ?? 0);
$formato    = $idFormatoA > 0 ? obtenerFormatoAPorId($pdo, $idFormatoA) : null;
if (!$formato) {
    header("Location: {$rutaHistorial}?error=invalid_id");
    exit();
}

$tabsValidas = ['rutero', 'planilla', 'informe', 'trazabilidad'];
$tabActiva   = in_array($_GET['tab'] ?? '', $tabsValidas, true) ? $_GET['tab'] : 'rutero';

// Lo que las pestañas esperan del archivo que las incluye (ver documentos_ruta.php), armado desde
// el Formato A en vez del corte del día.
$placaSeleccionada = $formato['placa'];
// Las pestañas lo usan solo para elegir el mensaje de "sin datos": con un vehículo adentro dicen
// que ese vehículo no tiene pedidos, que es lo que pasa acá si el control quedó vacío.
$placasProgramadas = [['placa' => $formato['placa']]];
$documentoDelHistorial = true;

// El día del despacho, no el de hoy: es la fecha que va en la Planilla y en el encabezado
$fechaDespacho = $formato['fecha_programacion'] ?: $formato['fecha_registro'];
$fechaRuta     = date('d/m/Y', strtotime($fechaDespacho));

$ruta        = rutaDeFormatoA($formato);
$totalesRuta = totalesRuta($ruta);
$trazabilidad = $placasTraza = null;
if ($tabActiva === 'trazabilidad') {
    $trazabilidad = trazabilidadDeFormatoA($formato);
    $placasTraza  = [$formato['placa']];
}

$tienePicking = !empty($formato['productos']);

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenRuta = rutaImagenPerfil($imagenBD);

$qsId = 'id=' . $idFormatoA;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documentos del Despacho - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <!-- "documentos-ruta" activa las mismas reglas de impresión que Documentos de Ruta -->
    <div class="card-productos-container documentos-ruta">

        <header class="productos-header">
            <h2>
                Documentos del Despacho
                <span style="font-weight: normal; font-size: 0.7em;">
                    — <?php echo htmlspecialchars($formato['placa']); ?> · <?php echo $fechaRuta; ?>
                </span>
                <?php if (!empty($formato['anulado'])): ?>
                    <span class="badge-estado sin-conciliar" style="margin-left: 6px; font-size: 0.5em;">Eliminado de Formato A</span>
                <?php endif; ?>
            </h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <?php if ($trazabilidad !== null): ?>
                    <span class="stat-pill stat-total">Líneas: <?php echo count($trazabilidad); ?></span>
                <?php else: ?>
                    <span class="stat-pill stat-total">Clientes: <?php echo (int) $totalesRuta['clientes']; ?></span>
                    <span class="stat-pill stat-libre">Peso: <?php echo number_format($totalesRuta['peso'], 1); ?> kg</span>
                    <span class="stat-pill stat-ocupado">Cajas: <?php echo number_format($totalesRuta['cajas'], 0); ?></span>
                <?php endif; ?>
                <a class="btn-cerrar" href="<?php echo $rutaHistorial; ?>" style="text-decoration: none;">
                    <i class="fa-solid fa-arrow-left"></i> Historial
                </a>
                <?php if ($tienePicking): ?>
                    <a class="btn-crear-producto"
                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=descargar_formato_p_historial&<?php echo $qsId; ?>"
                       style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-pdf"></i> Descargar Formato P
                    </a>
                <?php endif; ?>
                <button type="button" class="btn-crear-producto" onclick="window.print();">
                    <i class="fa-solid fa-print"></i> Imprimir
                </button>
            </div>
        </header>

        <nav class="tabs-inventario">
            <a href="?<?php echo $qsId; ?>&tab=rutero" class="tab-inventario<?php echo $tabActiva === 'rutero' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-route"></i> Rutero
            </a>
            <a href="?<?php echo $qsId; ?>&tab=planilla" class="tab-inventario<?php echo $tabActiva === 'planilla' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-file-signature"></i> Planilla
            </a>
            <a href="?<?php echo $qsId; ?>&tab=informe" class="tab-inventario<?php echo $tabActiva === 'informe' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-chart-line"></i> Informe
            </a>
            <a href="?<?php echo $qsId; ?>&tab=trazabilidad" class="tab-inventario<?php echo $tabActiva === 'trazabilidad' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-magnifying-glass-chart"></i> Trazabilidad
            </a>
        </nav>

        <?php
        $rutaPartials = __DIR__ . '/partials/';
        if ($tabActiva === 'rutero') {
            include $rutaPartials . 'tab_rutero.php';
        } elseif ($tabActiva === 'planilla') {
            include $rutaPartials . 'tab_planilla.php';
        } elseif ($tabActiva === 'informe') {
            include $rutaPartials . 'tab_informe.php';
        } else {
            include $rutaPartials . 'tab_trazabilidad.php';
        }
        ?>

    </div>

</body>
</html>
