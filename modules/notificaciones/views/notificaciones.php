<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';

// Defensa real: ocultar el enlace del menú no alcanza, la URL se puede escribir a mano.
requierePermiso('modulo_notificaciones', BASE_URL . '/public/login.php');

// Cargar el modelo de notificaciones
require_once __DIR__ . '/../model_notificaciones.php';
// clasificarSemaforoVencimiento() — mismo semáforo (rojo/amarillo/verde) que Administrar Productos
require_once __DIR__ . '/../../productos/model_productos.php';

// Alertas de vencimiento: las ve todo rol MENOS el Notificador, cuyo trabajo es pasar productos al
// Formato Conciliador y no vigilar vencimientos. Se resuelve con permiso (no comparando el rol) y
// ni siquiera se consulta cuando no corresponde. Para devolvérselas alcanza con otorgarle
// `notificaciones_vencimiento` — no se borró nada.
$verVencimientos = tienePermiso('notificaciones_vencimiento');
$notificaciones = $verVencimientos ? obtenerNotificacionesVencimiento($pdo) : [];

// Bandeja de productos nuevos pendientes de pasar al Formato Conciliador. Solo la ve quien tenga
// el permiso (hoy el rol Notificador): para el resto la sección no se consulta ni se renderiza,
// y Administrar Productos no cambia para nadie — el sombreado verde vive solo en esta pantalla.
$verProductosNuevos = tienePermiso('notificaciones_productos_nuevos');

// La columna "Posición Asignada" es información del módulo de Posiciones. Se muestra con el MISMO
// permiso que la gobierna en Administrar Productos (productos_ver_posicion); si no, un rol como el
// Notificador —que no tiene nada que ver con Posiciones— la veía igual acá aunque allá esté oculta.
$verPosicionAsignada = tienePermiso('productos_ver_posicion');
$productosNuevos = $verProductosNuevos ? obtenerProductosNuevosSinConciliar($pdo) : [];
$pendientesConciliador = 0;
foreach ($productosNuevos as $pn) {
    if (empty($pn['en_conciliador'])) $pendientesConciliador++;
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

        <?php if ($verProductosNuevos): ?>
            <!-- BANDEJA DEL NOTIFICADOR: productos nuevos que todavía no se pasaron al conciliador.
                 Verde = pendiente; blanca = ya registrada. -->
            <header class="productos-header">
                <h2>Productos Nuevos</h2>
                <span class="stat-pill <?php echo $pendientesConciliador > 0 ? 'stat-estado-disponible' : 'stat-total'; ?>">
                    Pendientes de conciliar: <?php echo $pendientesConciliador; ?>
                </span>
            </header>

            <!-- Mismo buscador en partes que el Formato Conciliador, con los campos de esta tabla.
                 Acá filtra las filas ya renderizadas (la bandeja es corta: son los productos de los
                 últimos 30 días), a diferencia del conciliador que pagina contra el servidor. -->
            <section class="search-container-posiciones search-container-posiciones-grupo search-container-conciliador-grupo">
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-calendar-day search-icon-posiciones"></i>
                    <input type="date" id="pn-buscador-fecha" class="search-input-posiciones" title="Filtrar por fecha de creación">
                </div>
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-barcode search-icon-posiciones"></i>
                    <input type="text" id="pn-buscador-sku" class="search-input-posiciones" placeholder="Buscar por SKU...">
                </div>
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-hashtag search-icon-posiciones"></i>
                    <input type="text" id="pn-buscador-lote" class="search-input-posiciones" placeholder="Buscar por lote...">
                </div>
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-box search-icon-posiciones"></i>
                    <input type="text" id="pn-buscador-nombre" class="search-input-posiciones" placeholder="Buscar por producto...">
                </div>
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
                    <input type="text" id="pn-buscador-general" class="search-input-posiciones" placeholder="Vencimiento, cont. neto, responsable...">
                </div>
            </section>

            <section class="table-container-productos">
                <table class="tabla-productos" id="tabla-productos-nuevos">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Nombre del Producto</th>
                            <th>Lote</th>
                            <th>Fecha Vencimiento</th>
                            <th>Cont. Neto</th>
                            <th>Creado</th>
                            <th>Formato Conciliador</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($productosNuevos)): ?>
                            <?php foreach ($productosNuevos as $prod): ?>
                                <?php $pendiente = empty($prod['en_conciliador']); ?>
                                <tr class="<?php echo $pendiente ? 'fila-sin-conciliar' : ''; ?>"
                                    data-creado="<?php echo !empty($prod['fecha_creacion']) ? date('Y-m-d', strtotime($prod['fecha_creacion'])) : ''; ?>"
                                    data-sku="<?php echo htmlspecialchars($prod['Sku']); ?>"
                                    data-lote="<?php echo htmlspecialchars($prod['lote'] ?? ''); ?>"
                                    data-nombre="<?php echo htmlspecialchars($prod['nombre_producto']); ?>"
                                    data-general="<?php echo htmlspecialchars(
                                        (!empty($prod['fecha_vencimiento']) ? date('d/m/Y', strtotime($prod['fecha_vencimiento'])) : '') . ' ' .
                                        ($prod['cont_neto'] ?? '') . ' ' .
                                        ($pendiente ? 'Sin registrar' : 'Registrado') . ' ' .
                                        ($prod['responsable_conciliador'] ?? '')
                                    ); ?>">
                                    <td><strong><?php echo htmlspecialchars($prod['Sku']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($prod['nombre_producto']); ?></td>
                                    <td><?php echo htmlspecialchars(!empty($prod['lote']) ? $prod['lote'] : 'N/A'); ?></td>
                                    <td><?php echo !empty($prod['fecha_vencimiento']) ? date('d/m/Y', strtotime($prod['fecha_vencimiento'])) : 'N/A'; ?></td>
                                    <td><?php echo htmlspecialchars(!empty($prod['cont_neto']) ? $prod['cont_neto'] : 'N/A'); ?></td>
                                    <td><?php echo !empty($prod['fecha_creacion']) ? date('d/m/Y H:i', strtotime($prod['fecha_creacion'])) : 'N/A'; ?></td>
                                    <td class="text-center">
                                        <?php if ($pendiente): ?>
                                            <span class="badge-estado sin-conciliar">Sin registrar</span>
                                        <?php else: ?>
                                            <span class="badge-estado registrado">Registrado</span>
                                            <?php if (!empty($prod['responsable_conciliador'])): ?>
                                                <span class="responsable-conciliador"
                                                      title="<?php echo !empty($prod['fecha_conciliador']) ? 'Registrado el ' . date('d/m/Y H:i', strtotime($prod['fecha_conciliador'])) : ''; ?>">
                                                    por <?php echo htmlspecialchars($prod['responsable_conciliador']); ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="sin-registros">No hay productos nuevos en los últimos 30 días.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if ($verVencimientos): ?>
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
                        <?php if ($verPosicionAsignada): ?>
                            <th>Posición Asignada</th>
                        <?php endif; ?>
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
                                
                                <?php if ($verPosicionAsignada): ?>
                                    <td class="text-center">
                                        <?php if (!empty($prod['posicion_asignada'])): ?>
                                            <span class="badge-ubicacion" style="font-weight: 600; color: #2e7d32;">
                                                <?php echo htmlspecialchars($prod['posicion_asignada']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #999; font-style: italic;">Libre</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo 6 + ($verPosicionAsignada ? 1 : 0); ?>" class="sin-registros">No hay productos vencidos ni próximos a vencer (entre 6 meses y 1 año).</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
        <?php endif; ?>

    </div>

    <!-- JS GLOBAL Y FILTRADO EN TIEMPO REAL -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';

        // Filtro rápido de la tabla de vencimientos (ese buscador solo existe para los roles que
        // ven esa sección)
        document.getElementById('buscador-notificaciones')?.addEventListener('keyup', function() {
            const query = this.value.toLowerCase();
            document.querySelectorAll('#tabla-notificaciones tbody tr').forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
            });
        });

        // Buscador en 5 partes de la bandeja de Productos Nuevos. Cada caja mira SU propio
        // atributo data- de la fila y no el texto completo: así escribir un SKU no engancha filas
        // donde ese número aparece en el lote o en el contenido neto. Se combinan con AND, igual
        // que en el Formato Conciliador.
        (function () {
            const tabla = document.getElementById('tabla-productos-nuevos');
            if (!tabla) return;

            const campos = [
                { input: document.getElementById('pn-buscador-fecha'),   dato: 'creado', exacto: true },
                { input: document.getElementById('pn-buscador-sku'),     dato: 'sku' },
                { input: document.getElementById('pn-buscador-lote'),    dato: 'lote' },
                { input: document.getElementById('pn-buscador-nombre'),  dato: 'nombre' },
                { input: document.getElementById('pn-buscador-general'), dato: 'general' },
            ];

            const cuerpo = tabla.querySelector('tbody');
            let filaVacia = null;

            function mostrarSinResultados(mostrar) {
                if (mostrar && !filaVacia) {
                    filaVacia = document.createElement('tr');
                    filaVacia.innerHTML = '<td colspan="7" class="sin-registros">Ningún producto coincide con la búsqueda.</td>';
                    cuerpo.appendChild(filaVacia);
                } else if (!mostrar && filaVacia) {
                    filaVacia.remove();
                    filaVacia = null;
                }
            }

            function filtrar() {
                let visibles = 0;
                let filasReales = 0;

                cuerpo.querySelectorAll('tr').forEach(fila => {
                    if (fila === filaVacia) return;
                    // La fila de "no hay productos nuevos" no tiene datos: se deja como está
                    if (!fila.dataset.sku) return;
                    filasReales++;

                    const coincide = campos.every(campo => {
                        const buscado = (campo.input?.value || '').trim().toLowerCase();
                        if (!buscado) return true;
                        const valor = (fila.dataset[campo.dato] || '').toLowerCase();
                        return campo.exacto ? valor === buscado : valor.includes(buscado);
                    });

                    fila.style.display = coincide ? '' : 'none';
                    if (coincide) visibles++;
                });

                mostrarSinResultados(filasReales > 0 && visibles === 0);
            }

            campos.forEach(campo => campo.input?.addEventListener('input', filtrar));
        })();
    </script>

</body>
</html>