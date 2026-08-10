<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// Cargar el modelo de trazabilidad
require_once __DIR__ . '/../model_trazabilidad.php';

// Exclusivo del rol Administrador (1) — Empleado ya no tiene acceso a trazabilidad
if (($_SESSION['usuario_rol'] ?? null) != 1) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

// Obtener el historial completo de acciones
$registros = obtenerTrazabilidad($pdo);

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
    <title>Trazabilidad - Proyecto Bodega</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- Área principal -->
    <div class="content-area-trazabilidad">

        <!-- Cabecera -->
        <div class="crud-header">
            <h2>Trazabilidad del Sistema</h2>
            <a href="<?php echo BASE_URL; ?>/modules/trazabilidad/controller_trazabilidad.php?accion=exportar_excel" class="btn-agregar" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-file-excel"></i> Exportar Excel
            </a>
        </div>

        <!-- Barra de Búsqueda -->
        <div class="search-container">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input type="text" id="buscador-trazabilidad" placeholder="Buscar por usuario, rol, módulo, acción o detalle..." class="search-input">
        </div>

        <!-- Tabla de Registros -->
        <div class="table-container">
            <table class="styled-table" id="tabla-trazabilidad">
                <thead>
                    <tr>
                        <th>Fecha y Hora</th>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Módulo</th>
                        <th>Acción</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($registros)): ?>
                        <?php foreach ($registros as $reg): ?>
                            <tr>
                                <td style="white-space: nowrap;"><?php echo htmlspecialchars($reg['fecha_formateada']); ?></td>
                                <td><?php echo htmlspecialchars($reg['nombre_usuario']); ?></td>
                                <td>
                                    <span style="display: inline-block; background-color: #e2e8f0; color: #2d3748; padding: 6px 10px; border-radius: 4px; font-weight: 600; font-size: 12px; line-height: 1.6;">
                                        <?php echo htmlspecialchars($reg['nombre_rol']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="background-color: #e8f5e9; color: #1b4d1f; padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 12px;">
                                        <?php echo htmlspecialchars($reg['modulo']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($reg['accion']); ?></td>
                                <td style="min-width: 320px; max-width: 480px; white-space: normal;">
                                    <?php echo !empty($reg['detalle']) ? htmlspecialchars($reg['detalle']) : '<span style="color:#999; font-style: italic;">&mdash;</span>'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 20px;">No hay actividad registrada todavía.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

    <!-- JS GLOBAL PARA LA RUTA -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';

        // Buscador en tiempo real sobre toda la fila (usuario, rol, módulo, acción, detalle)
        document.getElementById('buscador-trazabilidad')?.addEventListener('keyup', function () {
            const filtro = this.value.toLowerCase();
            const filas = document.querySelectorAll('#tabla-trazabilidad tbody tr');

            filas.forEach(fila => {
                const texto = fila.textContent.toLowerCase();
                fila.style.display = texto.includes(filtro) ? '' : 'none';
            });
        });
    </script>

</body>
</html>
