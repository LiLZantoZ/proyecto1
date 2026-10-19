<?php
// modules/despacho/views/historial.php
// Historial de Pedidos: los controles de despacho ya registrados, de SOLO LECTURA.
//
// Es la misma información que Formato A (sale de las mismas tablas, no hay copia ni tabla nueva
// que mantener sincronizada), pero acá no se crea ni se edita. Formato A es la pantalla de
// trabajo del día; esta es la de consulta del histórico.
//
// La única excepción a "solo lectura" es RESTAURAR un control eliminado: es la contracara del
// borrado lógico y no tendría dónde vivir si no fuera acá, porque un Formato A eliminado ya no
// aparece en su propia pantalla. Pide el permiso de Formato A, no el de Historial: quien solo
// tenga la consulta del histórico sigue sin poder revivir nada.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_historial', BASE_URL . '/public/login.php');

// Restaurar toca un registro de Formato A: se exige ese permiso y no el de esta pantalla.
$puedeRestaurar = tienePermiso('modulo_despacho_formato_a');

// Qué controles siguen con TODOS sus pedidos en el flujo. Los que no —porque se despacharon
// (despachar los borra del corte y de la programación) o porque se eliminó el control— son los
// que se pueden rehacer.
$conPedidosEnFlujo = formatosAConPedidosEnElFlujo($pdo);

$busqueda = trim($_GET['busqueda'] ?? '');
$pagina   = (int) ($_GET['pagina'] ?? 1);

// true = incluir los eliminados desde Formato A. El Historial es el registro de lo que realmente
// se despachó: borrar en Formato A los saca de ESA pantalla, no de acá.
$resultado = obtenerFormatoAPaginado($pdo, $busqueda, $pagina, 20, true);

$resumen = resumenHistorialDespacho($pdo);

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
    <title>Historial de Pedidos - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Historial de Pedidos</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <span class="stat-pill stat-total">Despachos: <?php echo (int) $resumen['registros']; ?></span>
                <span class="stat-pill stat-ocupado">Pedidos: <?php echo (int) $resumen['pedidos']; ?></span>
                <span class="stat-pill stat-libre">Peso: <?php echo number_format((float) $resumen['peso'], 1); ?> kg</span>
                <?php if ((int) $resumen['anulados'] > 0): ?>
                    <span class="stat-pill stat-estado-defectuoso" title="Se eliminaron de Formato A pero se conservan acá">
                        Eliminados de Formato A: <?php echo (int) $resumen['anulados']; ?>
                    </span>
                <?php endif; ?>
            </div>
        </header>

        <section class="search-container-productos">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-historial" class="search-input-productos"
                   value="<?php echo htmlspecialchars($busqueda); ?>"
                   placeholder="Buscar por pedido, cliente, destino o placa...">
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha">
                <thead>
                    <tr>
                        <th>Placa</th>
                        <!-- Los tres datos que identifican QUÉ salió en ese despacho, en vez de
                             conductor/transportadora, que casi siempre están vacíos porque se
                             llenan a mano sobre la hoja impresa. Mismo trío que la tabla de
                             clientes del Formato A. -->
                        <th>N° de Factura</th>
                        <th>Nombre del Cliente</th>
                        <th>Destino</th>
                        <th class="text-center">Pedidos</th>
                        <th class="text-center">Peso</th>
                        <th class="text-center">Cajas</th>
                        <th>Registrado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($resultado['filas'])): ?>
                        <?php foreach ($resultado['filas'] as $f): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($f['placa']); ?></strong>
                                    <?php if (!empty($f['anulado'])): ?>
                                        <span class="badge-estado sin-conciliar" style="margin-left: 6px;"
                                              title="Se eliminó de Formato A el <?php echo !empty($f['fecha_anulacion']) ? date('d/m/Y H:i', strtotime($f['fecha_anulacion'])) : 's/f'; ?>. Acá se conserva.">
                                            Eliminado
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <?php
                                // Un despacho lleva varios pedidos: cada celda apila una línea por
                                // pedido para que las tres columnas se lean en paralelo, igual que
                                // en la pantalla de Formato A.
                                $pedidosDelDespacho = $f['pedidos'] ?? [];
                                ?>
                                <td style="white-space: nowrap;">
                                    <?php foreach ($pedidosDelDespacho as $ped): ?>
                                        <div class="linea-pedido-fa"><strong><?php
                                            echo htmlspecialchars($ped['referencia'] . ($ped['parte'] !== '' ? '-' . $ped['parte'] : ''));
                                        ?></strong></div>
                                    <?php endforeach; ?>
                                    <?php if (empty($pedidosDelDespacho)): ?>—<?php endif; ?>
                                </td>
                                <td style="min-width: 200px;">
                                    <?php foreach ($pedidosDelDespacho as $ped): ?>
                                        <div class="linea-pedido-fa"><?php echo htmlspecialchars($ped['cliente'] ?? ''); ?></div>
                                    <?php endforeach; ?>
                                    <?php if (empty($pedidosDelDespacho)): ?>—<?php endif; ?>
                                </td>
                                <td>
                                    <?php foreach ($pedidosDelDespacho as $ped): ?>
                                        <div class="linea-pedido-fa"><?php echo htmlspecialchars($ped['destino'] ?? ''); ?></div>
                                    <?php endforeach; ?>
                                    <?php if (empty($pedidosDelDespacho)): ?>—<?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo (int) $f['cantidad_pedidos']; ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['peso_total'], 1); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['cajas_total'], 0); ?></td>
                                <td style="white-space: nowrap;"><?php echo date('d/m/Y H:i', strtotime($f['fecha_registro'])); ?></td>
                                <td class="actions-cell">
                                    <a href="#" class="btn-action btn-ver-formato-a" title="Ver / Imprimir" data-id="<?php echo (int) $f['id_formato_a']; ?>">
                                        <i class="fa-solid fa-eye"></i>
                                    </a>
                                    <?php
                                    // Los papeles de Picking y Documentos de Ruta de ESTE despacho. Esas
                                    // pantallas ya no los tienen una vez que el camión salió (despachar
                                    // borra el corte); acá se rehacen desde lo que congeló el Formato A.
                                    ?>
                                    <span class="separator">|</span>
                                    <a href="<?php echo BASE_URL; ?>/modules/despacho/views/documentos_ruta_historial.php?id=<?php echo (int) $f['id_formato_a']; ?>"
                                       class="btn-action" title="Documentos de Ruta: Rutero, Planilla, Informe y Trazabilidad">
                                        <i class="fa-solid fa-route"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <a href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=descargar_formato_p_historial&id=<?php echo (int) $f['id_formato_a']; ?>"
                                       class="btn-action" title="Descargar Formato P (Picking) en PDF">
                                        <i class="fa-solid fa-file-pdf"></i>
                                    </a>
                                    <?php
                                    // El botón sale cuando el despacho ya salió del flujo, sea porque se
                                    // despachó o porque se eliminó el control. En uno vigente y con sus
                                    // pedidos todavía en Programación no hay nada que rehacer.
                                    $fueraDelFlujo = !empty($f['anulado'])
                                        || !isset($conPedidosEnFlujo[(int) $f['id_formato_a']]);
                                    ?>
                                    <?php if ($fueraDelFlujo && $puedeRestaurar): ?>
                                        <span class="separator">|</span>
                                        <a href="#" class="btn-action btn-restaurar-formato-a"
                                           title="Rehacer el flujo: los pedidos vuelven al corte, a Programación y a Pedidos Pendientes"
                                           data-id="<?php echo (int) $f['id_formato_a']; ?>"
                                           data-placa="<?php echo htmlspecialchars($f['placa']); ?>"
                                           data-pedidos="<?php echo (int) $f['cantidad_pedidos']; ?>"
                                           data-anulado="<?php echo !empty($f['anulado']) ? '1' : '0'; ?>">
                                            <i class="fa-solid fa-rotate-left"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="sin-registros">
                                <?php echo $busqueda !== ''
                                    ? 'Ningún despacho coincide con esa búsqueda.'
                                    : 'Todavía no hay despachos en el historial. Aparecen acá en cuanto se registra un control en Formato A.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <div class="paginacion-container" style="display: flex; justify-content: center; align-items: center; gap: 14px; margin-top: 18px;">
            <?php $qs = 'busqueda=' . urlencode($busqueda); ?>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] <= 1 ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] - 1; ?>">&lsaquo; Anterior</a>
            <span>Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> registros)</span>
            <a class="btn-cerrar" style="<?php echo $resultado['pagina_actual'] >= $resultado['total_paginas'] ? 'pointer-events:none;opacity:.5;' : ''; ?>"
               href="?<?php echo $qs; ?>&pagina=<?php echo $resultado['pagina_actual'] + 1; ?>">Siguiente &rsaquo;</a>
        </div>

    </div>

<?php
// Solo el modal de ver/imprimir. Los de crear y editar NO se incluyen a propósito: sin ellos en
// el DOM, el JS que los maneja no se engancha y esta pantalla queda de lectura por construcción,
// no solo por no haber puesto los botones.
include __DIR__ . '/../layouts/modal_ver_formato_a.php';
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    const DESPACHO_VEHICULOS = [];
    const FORMATO_A_PLACAS = [];
</script>
<script src="<?php echo BASE_URL; ?>/modules/despacho/layouts/scripts_despacho.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/despacho/layouts/scripts_despacho.js'); ?>"></script>
<script>
    // Restaurar: deshace el borrado lógico. Se avisa lo que arrastra (los pedidos vuelven a
    // Pedidos Pendientes) porque no es solo "des-eliminar" una fila.
    (function () {
        document.querySelectorAll('.btn-restaurar-formato-a').forEach(function (enlace) {
            enlace.addEventListener('click', function (e) {
                e.preventDefault();   // es un <a href="#">, si no la página salta arriba

                const id       = this.dataset.id;
                const placa    = this.dataset.placa || ('#' + id);
                const pedidos  = parseInt(this.dataset.pedidos, 10) || 0;
                const anulado  = this.dataset.anulado === '1';

                Swal.fire({
                    title: '¿Rehacer el flujo de este despacho?',
                    html: (pedidos === 1
                            ? 'El <strong>pedido</strong> de la placa <strong>' + placa + '</strong> vuelve '
                            : 'Los <strong>' + pedidos + ' pedidos</strong> de la placa <strong>' + placa + '</strong> vuelven ')
                        + 'al corte, a <strong>Programación</strong> y a <strong>Pedidos Pendientes</strong>, '
                        + 'con la placa y el consecutivo que tenían.'
                        + (anulado ? '<br><br>El control además vuelve a <strong>Formato A</strong>.' : ''),
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#2e7d32',
                    cancelButtonColor: '#6e7881',
                    confirmButtonText: 'Sí, rehacer',
                    cancelButtonText: 'Cancelar',
                }).then(function (resultado) {
                    if (resultado.isConfirmed) {
                        window.location.href = BASE_URL + '/modules/despacho/controller_despacho.php?accion=restaurar_formato_a&id='
                            + encodeURIComponent(id) + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN);
                    }
                });
            });
        });
    })();

    (function () {
        const buscador = document.getElementById('buscador-historial');
        let temporizador;
        buscador?.addEventListener('input', function () {
            clearTimeout(temporizador);
            const valor = this.value.trim();
            temporizador = setTimeout(function () {
                window.location = '?busqueda=' + encodeURIComponent(valor);
            }, 500);
        });
    })();
</script>

</body>
</html>
