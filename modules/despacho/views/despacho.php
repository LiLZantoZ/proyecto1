<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../model_despacho.php';

// Módulo exclusivo para Administrador (id_rol = 1) y Despacho (id_rol = 4)
$esAdministrador = (($_SESSION['usuario_rol'] ?? 0) == 1);
$esDespacho       = (($_SESSION['usuario_rol'] ?? 0) == 4);

if (!$esAdministrador && !$esDespacho) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$lotes = obtenerLotesDespacho($pdo);

$idLote = $_GET['id_lote'] ?? ($lotes[0]['id_lote'] ?? null);
$loteActual = $idLote ? obtenerLoteDespachoPorId($pdo, $idLote) : null;

$tabActiva = $_GET['tab'] ?? 'traslados';
if (!in_array($tabActiva, ['traslados', 'disponibilidad', 'importar'], true)) {
    $tabActiva = 'traslados';
}
// Sin lotes importados todavía: llevar directo a la pestaña de importar
if (empty($lotes) && $tabActiva !== 'importar') {
    $tabActiva = 'importar';
}

if ($loteActual) {
    if ($tabActiva === 'traslados') {
        $traslados = obtenerTrasladosDespacho($pdo, $idLote);
    } elseif ($tabActiva === 'disponibilidad') {
        $disponibilidad = obtenerDisponibilidadDespacho($pdo, $idLote);
    }
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';

$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    if (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0) {
        $imagenRuta = $imagenBD;
    } else {
        $imagenRuta = BASE_URL . '/' . ltrim($imagenBD, '/');
    }
} else {
    $imagenRuta = $imagenDefault;
}

// Incluir el sidebar
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Despacho - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <main class="content-area-tienda">

        <!-- 1. CABECERA -->
        <header class="posiciones-header">
            <div class="posiciones-titulo-stats">
                <h2>Despacho</h2>
                <?php if ($loteActual): ?>
                    <p class="info-conteo-inventario">
                        Semana: <strong><?php echo htmlspecialchars($loteActual['semana']); ?></strong>
                        · Importada el <?php echo date('d/m/Y H:i', strtotime($loteActual['fecha_importacion'])); ?>
                    </p>
                <?php endif; ?>
            </div>

            <?php if (count($lotes) > 1): ?>
                <form method="GET">
                    <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tabActiva); ?>">
                    <select name="id_lote" onchange="this.form.submit()" style="padding: 10px 14px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; color: #374151; background-color: #ffffff;">
                        <?php foreach ($lotes as $l): ?>
                            <option value="<?php echo $l['id_lote']; ?>" <?php echo ((string) $l['id_lote'] === (string) $idLote) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($l['semana']); ?> (<?php echo date('d/m/Y', strtotime($l['fecha_importacion'])); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
        </header>

        <!-- 2. PESTAÑAS -->
        <nav class="tabs-inventario">
            <a href="?tab=traslados&id_lote=<?php echo (int) $idLote; ?>" class="tab-inventario<?php echo $tabActiva === 'traslados' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-truck-fast"></i> Traslados
            </a>
            <a href="?tab=disponibilidad&id_lote=<?php echo (int) $idLote; ?>" class="tab-inventario<?php echo $tabActiva === 'disponibilidad' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-scale-balanced"></i> Disponibilidad
            </a>
            <a href="?tab=importar" class="tab-inventario<?php echo $tabActiva === 'importar' ? ' activa' : ''; ?>">
                <i class="fa-solid fa-upload"></i> Importar Semana
            </a>
        </nav>

        <?php if ($tabActiva === 'traslados'): ?>
            <?php include __DIR__ . '/partials/tab_traslados.php'; ?>
        <?php elseif ($tabActiva === 'disponibilidad'): ?>
            <?php include __DIR__ . '/partials/tab_disponibilidad.php'; ?>
        <?php elseif ($tabActiva === 'importar'): ?>
            <?php include __DIR__ . '/partials/tab_importar.php'; ?>
        <?php endif; ?>

    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    </script>
    <script src="<?php echo BASE_URL; ?>/modules/despacho/layout/scripts_despacho.js"></script>

</body>
</html>
