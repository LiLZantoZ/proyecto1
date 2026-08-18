<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// Cargar el modelo de notificaciones
require_once __DIR__ . '/../model_notificaciones.php';
// clasificarSemaforoVencimiento() — mismo semáforo (rojo/amarillo/verde) que Administrar Productos
require_once __DIR__ . '/../../productos/model_productos.php';

// Obtener los productos que están a 6 meses - 1 año de vencer
$notificaciones = obtenerNotificacionesVencimiento($pdo);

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

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificaciones - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- TARJETA CONTENEDORA FLOTANTE -->
    <div class="card-productos-container">

        <!-- 1. CABECERA: Título (Sin botón de agregar) -->
        <header class="productos-header">
            <h2>Notificaciones de Vencimiento</h2>
        </header>

        <!-- 2. BARRA DE BÚSQUEDA -->
        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-notificaciones" class="search-input-productos" placeholder="Buscar por SKU, nombre, lote...">
        </section>

        <!-- 3. TABLA DE NOTIFICACIONES -->
        <section class="table-container-productos">
            <table class="tabla-productos" id="tabla-notificaciones">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Nombre del Producto</th>
                        <th>Lote</th>
                        <th>Fecha Vencimiento</th>
                        <th>Estado</th>
                        <th>Cont. Neto</th>
                        <th>Posición Asignada</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($notificaciones)): ?>
                        <?php foreach ($notificaciones as $prod): ?>
                            <?php $semaforo = clasificarSemaforoVencimiento($prod['dias_restantes'] ?? null); ?>
                            <tr class="<?php echo $semaforo ? 'fila-semaforo-' . $semaforo : ''; ?>">
                                <td><strong><?php echo htmlspecialchars($prod['Sku']); ?></strong></td>
                                <td><?php echo htmlspecialchars($prod['nombre_producto']); ?></td>
                                <td><?php echo htmlspecialchars(!empty($prod['lote']) ? $prod['lote'] : 'N/A'); ?></td>
                                <td>
                                    <?php if (!empty($prod['fecha_vencimiento'])): ?>
                                        <span class="semaforo-vencimiento <?php echo $semaforo; ?>" title="<?php echo $prod['dias_restantes'] < 0 ? 'Vencido' : 'Vence en ' . $prod['dias_restantes'] . ' día(s)'; ?>"></span>
                                        <?php echo date('d/m/Y', strtotime($prod['fecha_vencimiento'])); ?>
                                        <span class="dias-restantes-vencimiento">
                                            (<?php echo $prod['dias_restantes'] < 0 ? abs($prod['dias_restantes']) . ' días vencido' : $prod['dias_restantes'] . ' días'; ?>)
                                        </span>
                                    <?php else: ?>
                                        N/A
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php 
                                        $estadoVal = !empty(trim($prod['estado'] ?? '')) ? $prod['estado'] : 'Sin Estado';
                                        $claseEstado = strtolower(str_replace(' ', '-', $estadoVal));
                                    ?>
                                    <span class="badge-estado <?php echo htmlspecialchars($claseEstado); ?>">
                                        <?php echo htmlspecialchars($estadoVal); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars(!empty($prod['cont_neto']) ? $prod['cont_neto'] : 'N/A'); ?></td>
                                
                                <td class="text-center">
                                    <?php if (!empty($prod['posicion_asignada'])): ?>
                                        <span class="badge-ubicacion" style="font-weight: 600; color: #2e7d32;">
                                            <?php echo htmlspecialchars($prod['posicion_asignada']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999; font-style: italic;">Libre</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="sin-registros">No hay productos vencidos ni próximos a vencer (entre 6 meses y 1 año).</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

    </div>

    <!-- JS GLOBAL Y FILTRADO EN TIEMPO REAL -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';

        // Filtro rápido de búsqueda para la tabla
        document.getElementById('buscador-notificaciones')?.addEventListener('keyup', function() {
            const query = this.value.toLowerCase();
            const rows = document.querySelectorAll('#tabla-notificaciones tbody tr');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    </script>

</body>
</html>