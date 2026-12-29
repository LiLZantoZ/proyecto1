<?php
// modules/despacho/views/pedidos.php
// Export crudo de SAP tal como lo entrega Mike ("Pedidos Local ..."), agrupado por código de
// pedido en tarjetas colapsables — mismo patrón visual que Administrar Tienda (secciones), pero
// cada "sección" es un pedido y adentro va el detalle de los productos que trae.
// Es de solo consulta: no alimenta Corte ni Programación (ver nota en
// scripts/crear_tablas_despacho.php).
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';
require_once __DIR__ . '/../layouts/helper_ubicacion.php';

requierePermiso('modulo_despacho_pedidos', BASE_URL . '/public/login.php');

$pedidos = obtenerPedidosAgrupados($pdo);
$resumen = obtenerResumenPedidos($pdo);

// Para recomendar vehículo al seleccionar pedidos (peso vs. capacidad útil de cada tipo)
$vehiculosDespacho = obtenerVehiculosDespacho($pdo);

// Dónde está guardado en bodega cada SKU del día. Una sola consulta para todos los pedidos (son
// ~90 SKU distintos), no una por línea.
$skusDelDia = [];
foreach ($pedidos as $ped) {
    foreach ($ped['lineas'] as $linea) { $skusDelDia[] = $linea['material']; }
}
$ubicaciones = ubicacionesPorSku($pdo, $skusDelDia);

$skusSinUbicar = count(array_diff(array_unique($skusDelDia), array_keys($ubicaciones)));

// Cuáles ya se pasaron al corte: esos no se pueden volver a anexar (duplicaría sus líneas), así
// que se muestran con badge en vez de botón.
$documentosEnCorte = documentosYaEnCorte($pdo, array_column($pedidos, 'documento_comercial'));
$pendientesDeAnexar = count($pedidos) - count($documentosEnCorte);

// Las dos bandas de la pantalla. La regla vive en el modelo porque la exportación a Excel usa
// exactamente la misma (ver clasificarPedidosPorProgramacion).
$clasificados = clasificarPedidosPorProgramacion($pdo, $pedidos);
$pedidosPendientesProgramar = $clasificados['pendientes'];
$pedidosYaProgramados       = $clasificados['programados'];
$conFormatoAVigente         = $clasificados['formato_a_vigente'];
// Lo que se programó del viaje (día proyectado y cita), para mostrarlo también en la tarjeta.
$programacionPorPedido      = $clasificados['programacion'];

// Los totales de cada banda salen de las mismas tarjetas que van a aparecer debajo — no de
// Programación, que ya no alcanza a describir todo lo que puede caer en "ya programados" (un
// pedido despachado no tiene fila en despacho_programacion).
$resumenBandaPedidos = [
    'pendientes'  => ['pedidos' => count($pedidosPendientesProgramar),
                       'peso'   => array_sum(array_column($pedidosPendientesProgramar, 'peso')),
                       'cajas'  => array_sum(array_column($pedidosPendientesProgramar, 'cajas'))],
    'programados' => ['pedidos' => count($pedidosYaProgramados),
                       'peso'   => array_sum(array_column($pedidosYaProgramados, 'peso')),
                       'cajas'  => array_sum(array_column($pedidosYaProgramados, 'cajas'))],
];

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenRuta = rutaImagenPerfil($imagenBD);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Pedidos</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Pedidos: <?php echo $resumen['pedidos']; ?></span>
                <span class="stat-pill stat-ocupado">Líneas: <?php echo $resumen['lineas']; ?></span>
                <span class="stat-pill stat-libre">Valor: <?php echo number_format($resumen['total'], 0); ?></span>
                <?php if ($skusSinUbicar > 0): ?>
                    <span class="stat-pill stat-estado-defectuoso" title="Esos SKU no están en ninguna posición de bodega, así que no se puede indicar dónde buscarlos">
                        SKU sin ubicar: <?php echo $skusSinUbicar; ?>
                    </span>
                <?php endif; ?>
                <?php if (!empty($pedidos)): ?>
                    <!-- Descarga directa: es un <a> normal, no pasa por JS. Baja el informe de dos
                         secciones (despachados / pendientes) con las mismas dos bandas de abajo. -->
                    <a class="btn-crear-producto"
                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=exportar_pedidos"
                       style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-excel"></i> Exportar Excel
                    </a>
                <?php endif; ?>
                <?php
                // Datos para los libros de Excel con macros (excel_despacho/*.xlsm). Va siempre, aunque
                // no haya pedidos: también lleva la maestra, los clientes, la flota y el Historial.
                // Quien no tiene tipo (Administrador) elige cuál bajar, porque cada libro es de uno.
                $tiposExcelMacros = tipoDespachoActual() !== null ? [tipoDespachoActual()] : ['Nacionales', 'Locales'];
                foreach ($tiposExcelMacros as $tipoExcel): ?>
                    <a class="btn-crear-producto"
                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=exportar_para_excel&tipo=<?php echo urlencode($tipoExcel); ?>"
                       title="Baja un archivo con la maestra, ubicaciones, clientes, vehículos, pedidos, corte, programación y Formatos A, para cargarlo en el Excel con macros con el botón «Importar datos del software»"
                       style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-arrow-down"></i> Datos para Excel con macros<?php echo count($tiposExcelMacros) > 1 ? ' (' . htmlspecialchars($tipoExcel) . ')' : ''; ?>
                    </a>
                <?php endforeach; ?>
                <button type="button" class="btn-crear-producto" onclick="document.getElementById('modal-importar-pedidos').classList.add('active')">
                    <i class="fa-solid fa-file-excel"></i> Importar Excel
                </button>
                <?php if (!empty($pedidos)): ?>
                    <!-- Solo aparece cuando hay algo que borrar. Un botón rojo que no hace nada
                         enseña a la gente que los botones rojos no hacen nada. -->
                    <button type="button" class="btn-eliminar-todo"
                            onclick="document.getElementById('modal-vaciar-pedidos').classList.add('active')">
                        <i class="fa-solid fa-trash-can"></i> Vaciar
                    </button>
                <?php endif; ?>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-pedidos" class="search-input-productos" placeholder="Buscar por código de pedido, cliente o producto...">
        </section>

        <!-- ANEXAR A CORTE: el corte ya no se importa de un Excel propio, se arma eligiendo acá los
             pedidos del día. Un solo form envuelve las tarjetas para poder mandar varios juntos;
             el botón de cada tarjeta manda solo el suyo por su propio `name`. -->
        <form id="form-anexar-corte" action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST">
            <?php campoCSRF(); ?>
            <input type="hidden" name="accion" value="anexar_a_corte">

            <?php if ($pendientesDeAnexar > 0): ?>
                <div class="barra-anexar" style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 12px 16px; margin-bottom: 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px;">
                    <label style="display: flex; align-items: center; gap: 10px; font-size: 14px; color: #374151; cursor: pointer;">
                        <input type="checkbox" id="chk-anexar-todos">
                        <span>Seleccionar todos los pedidos que faltan pasar al corte (<?php echo $pendientesDeAnexar; ?>)</span>
                    </label>
                    <button type="submit" id="btn-anexar-seleccionados" class="btn-crear-producto" disabled>
                        <i class="fa-solid fa-scissors"></i> Anexar seleccionados a Corte
                    </button>
                </div>

                <!-- Peso de lo tildado + vehículo recomendado. Oculto hasta que haya al menos un
                     pedido seleccionado (lo muestra/oculta scripts_despacho.js). -->
                <div id="resumen-seleccion-pedidos" style="display: none; align-items: center; gap: 14px; flex-wrap: wrap; padding: 10px 16px; margin-bottom: 16px; background: #eef4fb; border: 1px solid #c2d6ea; border-radius: 10px; font-size: 14px;">
                    <span id="resumen-peso-seleccion" style="font-weight: 600; color: #2c4a68;"></span>
                    <span id="resumen-vehiculo-recomendado" style="color: #2c4a68;"></span>
                </div>
            <?php endif; ?>

        <!-- TARJETAS COLAPSABLES (una por pedido) — mismas clases que Administrar Tienda, ahora
             partidas en dos bandas: pendiente de vehículo (se haya anexado al corte o no) y ya
             programado (vehículo asignado, o ya con Formato A aunque haya salido del corte al
             despacharse). Mismos colores que usa Programación para el mismo par de estados. -->
        <div id="contenedor-pedidos">
            <?php if (!empty($pedidos)): ?>
                <div class="banda-grupo-pedidos banda-grupo-pendientes">
                    <span class="grupo-despacho-titulo">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        Pendientes de Programar
                    </span>
                    <span class="grupo-despacho-resumen">
                        <?php echo $resumenBandaPedidos['pendientes']['pedidos']; ?> pedido(s)
                        · <?php echo number_format($resumenBandaPedidos['pendientes']['peso'], 1); ?> kg
                        · <?php echo number_format($resumenBandaPedidos['pendientes']['cajas'], 0); ?> cajas
                    </span>
                </div>
                <?php if (empty($pedidosPendientesProgramar)): ?>
                    <p class="banda-grupo-pedidos-vacia">No queda ningún pedido sin vehículo: está todo programado.</p>
                <?php else: ?>
                    <?php foreach ($pedidosPendientesProgramar as $ped): ?>
                        <?php include __DIR__ . '/../layouts/tarjeta_pedido.php'; ?>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="banda-grupo-pedidos banda-grupo-programados">
                    <span class="grupo-despacho-titulo">
                        <i class="fa-solid fa-circle-check"></i>
                        Ya Programados
                    </span>
                    <span class="grupo-despacho-resumen">
                        <?php echo $resumenBandaPedidos['programados']['pedidos']; ?> pedido(s)
                        · <?php echo number_format($resumenBandaPedidos['programados']['peso'], 1); ?> kg
                        · <?php echo number_format($resumenBandaPedidos['programados']['cajas'], 0); ?> cajas
                    </span>
                </div>
                <?php if (empty($pedidosYaProgramados)): ?>
                    <p class="banda-grupo-pedidos-vacia">Todavía no se programó ningún pedido.</p>
                <?php else: ?>
                    <?php foreach ($pedidosYaProgramados as $ped): ?>
                        <?php include __DIR__ . '/../layouts/tarjeta_pedido.php'; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php else: ?>
                <p class="sin-registros" style="text-align: center; padding: 30px;">
                    Todavía no hay pedidos cargados. Usá "Importar Excel" para subir el archivo del día.
                </p>
            <?php endif; ?>
        </div>
        </form>

    </div>

    <!-- MODAL IMPORTAR -->
    <div id="modal-importar-pedidos" class="modal-overlay">
        <div class="modal-container">
            <div class="modal-header">
                <h2>Importar Pedidos</h2>
                <button type="button" class="modal-close-btn" onclick="document.getElementById('modal-importar-pedidos').classList.remove('active')">&times;</button>
            </div>
            <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" enctype="multipart/form-data" class="modal-form">
                <?php campoCSRF(); ?>
                <input type="hidden" name="accion" value="importar_pedidos">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="archivo_pedidos">Archivo de Excel (.xlsx):</label>
                        <input type="file" id="archivo_pedidos" name="archivo" accept=".xlsx,.xls" required>
                        <small class="form-text">
                            Se lee la <strong>primera hoja</strong> del archivo tal cual lo entrega SAP —
                            no hace falta pegarlo antes en la pestaña CORTE del Excel grande.
                        </small>
                    </div>
                    <div class="form-group">
                        <label class="checkbox-estiba" style="display: flex; align-items: center; gap: 10px;">
                            <input type="checkbox" name="reemplazar" value="1" checked>
                            <span>Reemplazar los pedidos actuales (el archivo del día es la foto completa)</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cerrar" onclick="document.getElementById('modal-importar-pedidos').classList.remove('active')">Cerrar</button>
                    <button type="submit" class="btn-agregar-usuario">Importar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL VACIAR -->
    <!--
        Pide la contraseña de quien está adentro, no una clave del sistema. Una sesión abierta no
        prueba quién está en el teclado, y esto borra el trabajo del día para toda la bodega.

        Se abre con .active, nunca con style.display: hay tres .modal-overlay compitiendo en las
        hojas de estilo y el que gana trae opacity:0, así que abrirlo de la otra forma deja un
        modal invisible.
    -->
    <div id="modal-vaciar-pedidos" class="modal-overlay">
        <div class="modal-container">
            <div class="modal-header">
                <h2>Vaciar los pedidos cargados</h2>
                <button type="button" class="modal-close-btn" onclick="document.getElementById('modal-vaciar-pedidos').classList.remove('active')">&times;</button>
            </div>
            <form action="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php" method="POST" class="modal-form">
                <?php campoCSRF(); ?>
                <input type="hidden" name="accion" value="vaciar_pedidos">
                <div class="modal-body">
                    <p class="aviso-peligro">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        Se van a borrar <strong><?php echo $resumen['lineas']; ?></strong>
                        línea<?php echo $resumen['lineas'] === 1 ? '' : 's'; ?> de
                        <strong><?php echo $resumen['pedidos']; ?></strong>
                        pedido<?php echo $resumen['pedidos'] === 1 ? '' : 's'; ?>.
                        La pantalla queda en blanco para todos, no solo para vos.
                    </p>
                    <p class="form-text" style="margin-bottom: 16px;">
                        Se puede deshacer volviendo a importar el Excel del día: ese archivo es la
                        foto completa. Lo que ya pasó al corte, a programación o a un Formato A no
                        se toca.
                    </p>
                    <div class="form-group">
                        <label for="vaciar_contrasena">Escribí tu contraseña para confirmar:</label>
                        <input type="password" id="vaciar_contrasena" name="contrasena"
                               autocomplete="current-password" required>
                        <small class="form-text">
                            La misma con la que entraste al sistema. Queda registrado en
                            Trazabilidad quién hizo el borrado.
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cerrar" onclick="document.getElementById('modal-vaciar-pedidos').classList.remove('active')">Cancelar</button>
                    <button type="submit" class="btn-eliminar-todo">
                        <i class="fa-solid fa-trash-can"></i> Borrar los pedidos
                    </button>
                </div>
            </form>
        </div>
    </div>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const DESPACHO_VEHICULOS = <?php echo json_encode($vehiculosDespacho, JSON_UNESCAPED_UNICODE); ?>;
</script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>

</body>
</html>
