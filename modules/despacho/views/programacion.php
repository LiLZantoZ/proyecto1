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

        <!-- Barra de armado de ruta. Nace oculta y la muestra el JS al tildar el primer pedido:
             mientras no se está armando nada, no tiene nada que decir.
             Se tildan los pedidos en orden de entrega, se identifica el vehículo UNA vez acá
             arriba y al aplicar quedan asignados y numerados 1..N de una (pedido del usuario,
             2026-08-28).
             LOS CAMPOS CAMBIAN según el despacho, porque el vehículo se identifica distinto:
               · Locales    -> desplegable con las placas reales de la flota (UBP588, TEO231...).
               · Nacionales -> la flota son TIPOS sin placa (el camión lo pone el transportador),
                               así que va el tipo + el número escrito a mano + la zona, que es lo
                               que arma el "TIPO NÚMERO ZONA" del Formato A. -->
        <section class="barra-numerar" id="barra-numerar" hidden>
            <div class="barra-numerar-texto">
                <i class="fa-solid fa-list-ol"></i>
                <span>Armando una ruta</span>
                <span class="barra-numerar-detalle" id="numerar-detalle"></span>
                <!-- Peso de lo tildado + qué camión alcanza. Lo llena el JS a medida que se
                     tilda, para decidir el vehículo con el dato a la vista y no de memoria. -->
                <span class="barra-numerar-peso" id="numerar-peso"></span>
            </div>
            <!-- Los campos y los botones van en GRUPOS separados: antes compartían la misma fila
                 flex y, con los cinco campos de Nacionales, los botones se comprimían hasta
                 partir su texto en tres renglones ("Empezar / de / nuevo"). Ahora los campos se
                 acomodan solos y los botones quedan a la derecha, sin achicarse. -->
            <div class="barra-numerar-campos">
                <label class="barra-numerar-placa">
                    <span><?php echo esDespachoNacionales() ? 'Tipo:' : 'Placa:'; ?></span>
                    <select id="numerar-vehiculo" class="sel-vehiculo-ruta">
                        <option value="">Elegí el vehículo</option>
                        <?php foreach ($vehiculos as $v): ?>
                            <option value="<?php echo (int) $v['id_vehiculo']; ?>"
                                    data-numerados="<?php echo (int) pedidosNumeradosDelVehiculo($pdo, $v['id_vehiculo']); ?>"
<?php // El tipo lo usa el JS para saber su capacidad útil y avisar si la carga no le entra ?>
                                    data-tipo="<?php echo htmlspecialchars($v['tipo']); ?>">
                                <?php echo htmlspecialchars(trim(($v['placa'] ?? '') . ' — ' . $v['tipo'], ' —')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php if (esDespachoNacionales()): ?>
                    <label class="barra-numerar-placa">
                        <span>N.º:</span>
                        <input type="text" id="numerar-numero" class="inp-ruta-corto"
                               placeholder="Ej: 5" maxlength="20">
                    </label>
                    <!-- Los tres campos que el modal de transporte pide por pedido, acá una sola
                         vez para toda la ruta (pedido del usuario, 2026-08-28). Los tres son
                         OPCIONALES: en blanco no se tocan, así que no pisan lo que un pedido ya
                         tuviera cargado.
                         Los `list` apuntan a los datalist que YA emite modal_transporte.php, que
                         se incluye en esta misma pantalla: repetirlos acá sería mantener dos
                         listas de lo mismo, que tarde o temprano se desincronizan. -->
                    <label class="barra-numerar-placa">
                        <span>Zona:</span>
                        <input type="text" id="numerar-zona" class="inp-ruta-zona"
                               placeholder="Ej: VALLEDUPAR" maxlength="120"
                               list="lista_zonas_destino" autocomplete="off">
                    </label>
                    <label class="barra-numerar-placa">
                        <span>Día:</span>
                        <input type="text" id="numerar-dia" class="inp-ruta-zona"
                               placeholder="Ej: Lunes 24 De Agosto" maxlength="60"
                               list="lista_dias_proyectados" autocomplete="off">
                    </label>
                    <label class="barra-numerar-placa">
                        <span>Cita:</span>
                        <input type="text" id="numerar-cita" class="inp-ruta-zona"
                               placeholder="Ej: Miércoles 07:00 am" maxlength="60"
                               list="lista_citas" autocomplete="off">
                    </label>
                <?php endif; ?>
            </div>
            <div class="barra-numerar-acciones">
                <button type="button" class="btn-cerrar" id="btn-numerar-limpiar">Empezar de nuevo</button>
                <button type="button" class="btn-crear-producto" id="btn-numerar-aplicar">
                    <i class="fa-solid fa-check"></i> Aplicar ruta
                </button>
            </div>
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha" id="tabla-programacion">
                <thead>
                    <tr>
                        <!-- Columna de numeración por orden de selección. No lleva el típico
                             "marcar todos": acá el ORDEN en que se tilda es el dato, y marcar
                             todos de un golpe no tendría orden que respetar. -->
                        <th class="text-center" title="Tildá los pedidos en el orden en que los vas a entregar">N.º</th>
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
                        <!-- Mismo criterio que el modal: Locales ve "Placa", Nacionales el número
                             de vehículo, y solo Nacionales lleva la columna de zona de destino. -->
                        <th><?php echo esDespachoNacionales() ? 'N.º vehículo' : 'Placa'; ?></th>
                        <?php if (esDespachoNacionales()): ?>
                            <th>Zona de destino</th>
                        <?php endif; ?>
                        <th class="text-center">Consec.</th>
                        <?php if (esDespachoNacionales()): ?>
                            <!-- Las dos últimas columnas del informe de Pedidos NACIONALES en
                                 Excel. Solo Nacionales las puede llenar (ver modal_transporte.php,
                                 pedido del usuario 2026-08-27: Locales vuelve al formulario simple),
                                 así que mostrarlas acá para Locales sería una columna eternamente
                                 vacía. -->
                            <th>Día Proyectado</th>
                            <th>Cita</th>
                        <?php endif; ?>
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
                                <td colspan="<?php echo esDespachoNacionales() ? 19 : 16; ?>">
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
                                    <td colspan="<?php echo esDespachoNacionales() ? 19 : 16; ?>" class="sin-registros"><?php echo $bloque['vacio']; ?></td>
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
<?php // Si alguna línea no tiene su SKU en la maestra, ese peso está POR DEBAJO del real: la
     // barra de ruta lo marca para no recomendar un camión con un número corto ?>
                                    data-peso-incompleto="<?php echo $sinMaestra ? '1' : '0'; ?>"
<?php // La zona salió de su columna propia (ahora muestra el barrio) pero sigue siendo buscable acá ?>
                                    data-general="<?php echo htmlspecialchars(($p['codigo_cliente'] ?? '') . ' ' . ($p['vendedor'] ?? '') . ' ' . ($p['municipio'] ?? '') . ' ' . ($p['zona'] ?? '') . ' ' . ($p['observacion'] ?? '')); ?>"
                                    class="<?php echo empty($p['placa']) ? 'fila-sin-conciliar' : ''; ?>">
                                    <td class="text-center celda-numerar">
                                        <?php
                                            // Se tilda en "Pendientes de Programar", que es donde se arma
                                            // la ruta: el vehículo lo identifica la barra verde, así que
                                            // el pedido no necesita tenerlo todavía. Los que ya están
                                            // programados no llevan casilla — ya tienen camión y orden.
                                            $puedeNumerar = $bloque['clave'] === 'pendientes';
                                        ?>
                                        <?php if ($puedeNumerar): ?>
                                            <label class="numerar-marca">
                                                <input type="checkbox" class="chk-numerar"
                                                       data-referencia="<?php echo htmlspecialchars($p['referencia']); ?>"
                                                       data-parte="<?php echo htmlspecialchars($p['parte']); ?>"
                                                       data-placa="<?php echo htmlspecialchars($p['placa'] ?? ''); ?>">
                                                <span class="numerar-orden"></span>
                                            </label>
                                        <?php else: ?>
                                            <span class="numerar-sin-placa" title="Ya tiene vehículo y orden de entrega">—</span>
                                        <?php endif; ?>
                                    </td>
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
                                    <?php if (esDespachoNacionales()): ?>
                                        <td><?php echo htmlspecialchars($p['zona_destino'] ?? ''); ?></td>
                                    <?php endif; ?>
                                    <td class="text-center"><?php echo $p['consecutivo'] !== null ? (int) $p['consecutivo'] : ''; ?></td>
                                    <?php if (esDespachoNacionales()): ?>
                                        <td style="min-width: 150px;"><?php echo htmlspecialchars(mostrarDiaProyectado($p['dia_proyectado'] ?? null)); ?></td>
                                        <td style="min-width: 150px;"><?php echo htmlspecialchars($p['cita'] ?? ''); ?></td>
                                    <?php endif; ?>
                                    <td style="min-width: 160px;"><?php echo htmlspecialchars($p['observacion'] ?? ''); ?></td>
                                    <td class="text-center">
                                        <button type="button" class="btn-accion-icon btn-transporte"
                                                title="Modificar medio de transporte"
                                                data-referencia="<?php echo htmlspecialchars($p['referencia']); ?>"
                                                data-parte="<?php echo htmlspecialchars($p['parte']); ?>"
                                                data-peso="<?php echo (float) $p['peso']; ?>"
                                                data-placa="<?php echo htmlspecialchars($p['placa'] ?? ''); ?>"
                                                data-zona-destino="<?php echo htmlspecialchars($p['zona_destino'] ?? ''); ?>"
<?php // Vuelve al campo TAL CUAL se guardó, para poder corregirlo sin que se reformatee solo ?>
                                                data-dia-proyectado="<?php echo htmlspecialchars($p['dia_proyectado'] ?? ''); ?>"
                                                data-cita="<?php echo htmlspecialchars($p['cita'] ?? ''); ?>"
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
                            <td colspan="<?php echo esDespachoNacionales() ? 19 : 16; ?>" class="sin-registros">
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
