<?php
// modules/citas/views/citas.php
// Agenda interna de citas, en forma de calendario semanal: los días en columnas y las horas en
// filas, con el mini calendario del mes al costado para saltar de semana.
//
// Antes era una lista del día. La semana completa es lo que se necesita para responder la
// pregunta que de verdad se hace quien recibe los camiones: "¿cuándo hay un hueco?". Con una
// lista de un día había que ir avanzando día por día hasta encontrarlo.
//
// Se dibuja entera en PHP. El JavaScript solo abre el detalle de una cita, dibuja la línea de la
// hora actual y avisa si la semana cambió — no pinta citas. Si supiera dibujarlas, el marcado
// viviría en dos lugares y tarde o temprano se separarían.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../../../config/csrf.php';
require_once __DIR__ . '/../model_citas.php';

requierePermiso('modulo_citas', BASE_URL . '/public/login.php');

// Buscador por código. Se resuelve ANTES que la semana porque, si encuentra algo, la agenda
// tiene que abrirse en la semana de esa cita y no en la que pidió la URL.
$codigoBuscado = trim($_GET['codigo'] ?? '');
$citaBuscada   = $codigoBuscado !== '' ? buscarCitaPorCodigo($pdo, $codigoBuscado) : null;

$fecha = trim($_GET['fecha'] ?? '');
if ($citaBuscada) {
    $fecha = $citaBuscada['fecha'];
}
if (!esFechaDeCitaValida($fecha)) {
    $fecha = date('Y-m-d');
}

$lunes   = lunesDeLaSemana($fecha);
$domingo = date('Y-m-d', strtotime($lunes . ' +6 days'));
$dias    = diasDeLaSemana($lunes);
$citas   = citasDeLaSemana($pdo, $lunes);
$franjas = franjasDeCitas();
$pendientes = contarCitasPendientes($pdo);
// A dónde lleva ese contador al tocarlo. Sale de la misma consulta filtrada, así que
// el número y el destino no se pueden desincronizar.
$proximaPendiente = $pendientes > 0 ? proximaCitaPendiente($pdo) : null;

// Mini calendario: el mes que se está mirando, o el del parámetro si alguien navegó por meses
$mes = preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? '') === 1 ? $_GET['mes'] : substr($fecha, 0, 7);
$semanasDelMes = cuadriculaDelMes($mes);
// Los códigos del mes agrupados por estado: es lo que despliega la leyenda del calendario.
$codigosPorEstado = codigosDelMesPorEstado($pdo, $mes);

$puntosPendientes = pendientesPorDia(
    $pdo,
    $semanasDelMes[0][0]['fecha'],
    $semanasDelMes[5][6]['fecha']
);

$meses = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
          7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];

// Título de la semana: "21 – 27 de septiembre de 2026", y con los dos meses cuando la semana
// cae entre dos ("29 de septiembre – 5 de octubre de 2026").
$mesLunes = (int) date('n', strtotime($lunes));
$mesDomingo = (int) date('n', strtotime($domingo));
$tituloSemana = $mesLunes === $mesDomingo
    ? sprintf('%d – %d de %s de %s', (int) date('j', strtotime($lunes)), (int) date('j', strtotime($domingo)),
              $meses[$mesLunes], date('Y', strtotime($domingo)))
    : sprintf('%d de %s – %d de %s de %s', (int) date('j', strtotime($lunes)), $meses[$mesLunes],
              (int) date('j', strtotime($domingo)), $meses[$mesDomingo], date('Y', strtotime($domingo)));

$urlSemana = fn($f, $m = null) => BASE_URL . '/modules/citas/views/citas.php?fecha=' . $f
    . ($m ? '&mes=' . $m : '');

// Los datos que viajan al detalle. Se arman acá y no dentro de la cuadrícula porque los usan
// dos caminos —el bloque que se toca y el resultado del buscador— y una ficha que se llenara
// distinto según por dónde se abrió sería un error imposible de ver leyendo.
$fichaDeCita = fn($cita) => [
    'id'            => (int) $cita['id_cita'],
    'codigo'        => $cita['codigo'],
    'fecha'         => $cita['fecha_legible'],
    'hora'          => $cita['hora_corta'],
    'tipo'          => $cita['tipo'],
    'producto'      => $cita['producto'],
    'nombre'        => $cita['nombre_solicitante'],
    'empresa'       => $cita['empresa'],
    'telefono'      => $cita['telefono'],
    'placa'         => $cita['placa'] ?? '',
    'observaciones' => $cita['observaciones'] ?? '',
    'estado'        => $cita['estado'],
    'gestion'       => $cita['gestionada_por'] ?? '',
    'motivo'        => $cita['motivo_gestion'] ?? '',
];

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenRuta    = rutaImagenPerfil($imagenBD);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda de Citas - Proyecto Bodega</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="content-area-citas">

        <div class="crud-header">
            <h2>Agenda de Citas</h2>
            <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php" target="_blank" class="btn-agregar"
               style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-up-right-from-square"></i> Ver la pantalla del proveedor
            </a>
        </div>

        <p class="citas-hay-cambios" id="citas-hay-cambios" hidden>
            <i class="fa-solid fa-rotate"></i>
            La agenda de esta semana cambió.
            <a href="<?php echo $urlSemana($fecha, $mes); ?>">Actualizar</a>
        </p>

        <div class="citas-layout">

            <!-- ================= Columna lateral: mini calendario ================= -->
            <aside class="citas-lateral">

                <!-- ================= Buscador por código =================
                     Encuentra la cita en cualquier estado, y por eso existe: una rechazada
                     libera su franja, así que puede quedar tapada en la cuadrícula por la que
                     tomó su lugar. Por el código aparece igual.

                     No abre una pantalla aparte: salta a la semana de la cita y le abre la
                     misma ficha de siempre, con los mismos botones de responder. -->
                <form method="GET" class="citas-buscador">
                    <label for="citas-buscar-codigo">Buscar por código</label>
                    <div class="citas-buscador-fila">
                        <input type="text" id="citas-buscar-codigo" name="codigo" maxlength="12"
                               placeholder="C-AB12CD" autocomplete="off"
                               value="<?php echo htmlspecialchars($codigoBuscado); ?>">
                        <button type="submit" title="Buscar esta cita">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </button>
                    </div>
                </form>

                <?php if ($codigoBuscado !== '' && !$citaBuscada): ?>
                    <p class="citas-buscador-aviso citas-buscador-nada">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        No hay ninguna cita con el código
                        <strong><?php echo htmlspecialchars($codigoBuscado); ?></strong>.
                    </p>
                <?php elseif ($citaBuscada): ?>
                    <p class="citas-buscador-aviso citas-buscador-hallada">
                        <i class="fa-solid fa-location-crosshairs"></i>
                        <strong><?php echo htmlspecialchars($citaBuscada['codigo']); ?></strong> ·
                        <?php echo htmlspecialchars($citaBuscada['estado']); ?> ·
                        <?php echo htmlspecialchars($citaBuscada['fecha_legible']); ?>
                        <a href="<?php echo $urlSemana(date('Y-m-d'), date('Y-m')); ?>">Quitar la búsqueda</a>
                    </p>
                <?php endif; ?>

                <div class="citas-mes-cabecera">
                    <span><?php echo ucfirst($meses[(int) substr($mes, 5, 2)]) . ' de ' . substr($mes, 0, 4); ?></span>
                    <span class="citas-mes-flechas">
                        <a href="<?php echo $urlSemana($fecha, date('Y-m', strtotime($mes . '-01 -1 month'))); ?>"
                           title="Mes anterior"><i class="fa-solid fa-chevron-left"></i></a>
                        <a href="<?php echo $urlSemana($fecha, date('Y-m', strtotime($mes . '-01 +1 month'))); ?>"
                           title="Mes siguiente"><i class="fa-solid fa-chevron-right"></i></a>
                    </span>
                </div>

                <table class="citas-mini-mes">
                    <thead>
                        <tr><?php foreach (['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $inicial): ?>
                            <th><?php echo $inicial; ?></th>
                        <?php endforeach; ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($semanasDelMes as $semana): ?>
                            <tr>
                                <?php foreach ($semana as $dia):
                                    $enLaSemanaVista = $dia['fecha'] >= $lunes && $dia['fecha'] <= $domingo;
                                    $clases = [];
                                    if ($dia['otro_mes']) { $clases[] = 'otro-mes'; }
                                    if ($dia['es_hoy'])   { $clases[] = 'es-hoy'; }
                                    if ($enLaSemanaVista) { $clases[] = 'en-la-semana'; }
                                ?>
                                    <td class="<?php echo implode(' ', $clases); ?>">
                                        <a href="<?php echo $urlSemana($dia['fecha'], substr($dia['fecha'], 0, 7)); ?>">
                                            <?php echo $dia['numero']; ?>
                                            <?php if (!empty($puntosPendientes[$dia['fecha']])): ?>
                                                <span class="citas-punto" title="Citas pendientes"></span>
                                            <?php endif; ?>
                                        </a>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($pendientes > 0 && $proximaPendiente): ?>
                    <!-- El contador lleva a la primera cita sin responder, con la ficha abierta.
                         Responderla y volver a tocarlo lleva a la siguiente: la fila se recorre
                         desde acá hasta que el contador desaparece. -->
                    <a class="citas-lateral-pendientes"
                       href="<?php echo BASE_URL; ?>/modules/citas/views/citas.php?codigo=<?php echo urlencode($proximaPendiente['codigo']); ?>">
                        <span class="citas-pendientes-linea">
                            <i class="fa-solid fa-bell"></i>
                            <strong><?php echo $pendientes; ?></strong>
                            <?php echo $pendientes === 1 ? 'cita pendiente' : 'citas pendientes'; ?> de responder
                        </span>
                        <span class="citas-pendientes-ir">
                            <?php echo $pendientes === 1 ? 'Responderla' : 'Responder la más próxima'; ?>
                            (<?php echo htmlspecialchars($proximaPendiente['dia_corto'] . ' · ' . $proximaPendiente['hora_corta']); ?>)
                            <i class="fa-solid fa-arrow-right"></i>
                        </span>
                    </a>
                <?php endif; ?>

                <!-- ================= Leyenda desplegable =================
                     Cada color abre la lista de citas que tiene ese estado. El mes va en el
                     rótulo de arriba y no dentro de cada lista: repetido tres veces sería ruido,
                     y omitido se leería como "todas las citas que existen", que no es lo que
                     muestra.

                     Cada código es un enlace a ?codigo=..., el mismo camino del buscador: lleva a
                     la semana de esa cita y le abre la ficha. Así no hay dos formas distintas de
                     llegar a lo mismo, que tarde o temprano se comportarían distinto. -->
                <p class="citas-leyenda-titulo">
                    Citas de <?php echo $meses[(int) substr($mes, 5, 2)] . ' de ' . substr($mes, 0, 4); ?>
                </p>

                <div class="citas-leyenda">
                    <?php foreach (['Pendiente', 'Confirmada', 'Rechazada'] as $estado):
                        $clase = strtolower($estado);
                        $lista = $codigosPorEstado[$estado];
                    ?>
                        <details class="citas-leyenda-grupo" data-estado="<?php echo $clase; ?>">
                            <summary>
                                <i class="citas-muestra citas-muestra-<?php echo $clase; ?>"></i>
                                <span class="citas-leyenda-nombre"><?php echo $estado; ?></span>
                                <span class="citas-leyenda-cuenta"><?php echo count($lista); ?></span>
                                <i class="fa-solid fa-chevron-down citas-leyenda-flecha"></i>
                            </summary>

                            <?php if (!$lista): ?>
                                <p class="citas-leyenda-vacia">Ninguna este mes.</p>
                            <?php else: ?>
                                <ul class="citas-leyenda-lista">
                                    <?php foreach ($lista as $item):
                                        $esLaBuscada = $citaBuscada && $citaBuscada['codigo'] === $item['codigo'];
                                    ?>
                                        <li>
                                            <a href="<?php echo BASE_URL; ?>/modules/citas/views/citas.php?codigo=<?php echo urlencode($item['codigo']); ?>"
                                               class="<?php echo $esLaBuscada ? 'es-la-buscada' : ''; ?>">
                                                <span class="citas-leyenda-codigo"><?php echo htmlspecialchars($item['codigo']); ?></span>
                                                <span class="citas-leyenda-cuando">
                                                    <?php echo htmlspecialchars($item['dia_corto'] . ' · ' . $item['hora_corta']); ?>
                                                </span>
                                                <span class="citas-leyenda-empresa"><?php echo htmlspecialchars($item['empresa']); ?></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </details>
                    <?php endforeach; ?>
                </div>

                <p class="citas-horario-nota">
                    Se atiende de lunes a sábado, de
                    <?php echo sprintf('%02d:00', CITAS_HORA_INICIO); ?> a
                    <?php echo sprintf('%02d:00', CITAS_HORA_FIN); ?>.
                </p>
            </aside>

            <!-- ================= Calendario de la semana ================= -->
            <section class="citas-semana">

                <div class="citas-barra">
                    <a class="citas-flecha" href="<?php echo $urlSemana(date('Y-m-d', strtotime($lunes . ' -7 days')), $mes); ?>"
                       title="Semana anterior"><i class="fa-solid fa-chevron-left"></i></a>
                    <a class="citas-flecha" href="<?php echo $urlSemana(date('Y-m-d', strtotime($lunes . ' +7 days')), $mes); ?>"
                       title="Semana siguiente"><i class="fa-solid fa-chevron-right"></i></a>
                    <a class="citas-boton-hoy" href="<?php echo $urlSemana(date('Y-m-d'), date('Y-m')); ?>">Hoy</a>

                    <h3 class="citas-titulo-semana"><?php echo $tituloSemana; ?></h3>

                    <form method="GET" class="citas-ir-a">
                        <input type="date" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>"
                               onchange="this.form.submit()" title="Ir a una fecha">
                    </form>
                </div>

                <!-- La cuadrícula es una sola rejilla CSS: la primera columna son las horas y
                     las otras siete, los días. Así las líneas de hora cruzan derecho todas las
                     columnas sin tener que alinear siete listas por separado. -->
                <div class="citas-rejilla" id="citas-rejilla">

                    <div class="citas-esquina"></div>
                    <?php foreach ($dias as $dia): ?>
                        <div class="citas-cabecera-dia <?php echo $dia['es_hoy'] ? 'es-hoy' : ''; ?> <?php echo $dia['habil'] ? '' : 'cerrado'; ?>">
                            <span class="citas-dia-nombre"><?php echo $dia['nombre']; ?></span>
                            <a class="citas-dia-numero" href="<?php echo $urlSemana($dia['fecha'], substr($dia['fecha'], 0, 7)); ?>">
                                <?php echo $dia['numero']; ?>
                            </a>
                        </div>
                    <?php endforeach; ?>

                    <?php foreach ($franjas as $hora): ?>
                        <div class="citas-hora-etiqueta"><?php echo substr($hora, 0, 5); ?></div>

                        <?php foreach ($dias as $dia):
                            $cita = $citas[$dia['fecha']][$hora] ?? null;
                            $clasesCelda = ['citas-celda'];
                            if (!$dia['habil'])  { $clasesCelda[] = 'cerrada'; }
                            if ($dia['es_hoy'])  { $clasesCelda[] = 'columna-hoy'; }
                        ?>
                            <div class="<?php echo implode(' ', $clasesCelda); ?>">
                                <?php if ($cita): ?>
                                    <?php
                                    // Los datos de la cita viajan en el propio botón: al abrir el
                                    // detalle no hace falta volver a preguntarle al servidor.
                                    $datosCita = $fichaDeCita($cita);
                                    $esLaBuscada = $citaBuscada && (int) $citaBuscada['id_cita'] === $datosCita['id'];
                                    ?>
                                    <button type="button"
                                            class="citas-bloque citas-estado-<?php echo strtolower($cita['estado']); ?><?php echo $esLaBuscada ? ' citas-bloque-buscado' : ''; ?>"
                                            data-cita="<?php echo htmlspecialchars(json_encode($datosCita, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>">
                                        <span class="citas-bloque-empresa"><?php echo htmlspecialchars($cita['empresa']); ?></span>
                                        <span class="citas-bloque-producto"><?php echo htmlspecialchars($cita['producto']); ?></span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>

                    <!-- Línea de la hora actual. La coloca el JavaScript, que es quien sabe qué
                         hora es en el equipo de quien mira. -->
                    <div class="citas-linea-ahora" id="citas-linea-ahora" hidden><span></span></div>
                </div>
            </section>
        </div>
    </div>

    <?php if ($citaBuscada): ?>
        <!-- La ficha se abre sola al cargar: quien buscó un código quiere ver esa cita, no
             tener que encontrarla otra vez en la cuadrícula. Y si está tapada por otra que
             tomó su franja, este es el único camino que la muestra. -->
        <span id="citas-buscada" hidden
              data-cita="<?php echo htmlspecialchars(json_encode($fichaDeCita($citaBuscada), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>"></span>
    <?php endif; ?>

    <!-- ================= Detalle de una cita ================= -->
    <!--
        NO usa .modal-overlay del sistema a propósito: hay tres bloques con ese nombre compitiendo
        entre sí y el que gana trae opacity:0, así que abrirlo mal deja un modal invisible. Esta
        ventana tiene sus propias clases y se abre agregando .activo.
    -->
    <div class="citas-modal" id="citas-modal" hidden>
        <div class="citas-modal-fondo" data-cerrar></div>

        <div class="citas-modal-caja" role="dialog" aria-modal="true" aria-labelledby="citas-modal-empresa">
            <button type="button" class="citas-modal-cerrar" data-cerrar title="Cerrar">
                <i class="fa-solid fa-xmark"></i>
            </button>

            <span class="citas-etiqueta-estado" id="citas-modal-estado"></span>
            <h3 id="citas-modal-empresa"></h3>
            <p class="citas-modal-cuando" id="citas-modal-cuando"></p>

            <dl class="citas-modal-datos">
                <dt>Viene a</dt><dd id="citas-modal-tipo"></dd>
                <dt>Producto</dt><dd id="citas-modal-producto"></dd>
                <dt>Contacto</dt><dd id="citas-modal-contacto"></dd>
                <dt>Placa</dt><dd id="citas-modal-placa"></dd>
                <dt>Código</dt><dd id="citas-modal-codigo"></dd>
            </dl>

            <p class="citas-observaciones" id="citas-modal-observaciones" hidden></p>
            <p class="citas-gestion" id="citas-modal-gestion" hidden></p>

            <!--
                Lo que se escriba acá LO LEE EL PROVEEDOR en public/estado_cita.php, no es una
                nota interna. Por eso el rechazo pide motivo obligatorio: sin él la persona ve
                que le negaron la cita y no sabe si puede pedir otra hora o si el problema es
                otro. La nota al confirmar sí es opcional; sirve para instrucciones ("entra por
                el muelle 2").
            -->
            <div class="citas-modal-acciones" id="citas-modal-acciones" hidden>
                <form method="POST" action="<?php echo BASE_URL; ?>/modules/citas/controller_citas.php?accion=gestionar"
                      class="citas-form-gestion">
                    <?php campoCSRF(); ?>
                    <input type="hidden" name="id_cita" id="citas-confirmar-id">
                    <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>">
                    <input type="hidden" name="estado" value="Confirmada">
                    <input type="text" name="motivo" maxlength="255"
                           placeholder="Indicación para el proveedor (opcional)">
                    <button type="submit" class="citas-btn-confirmar">
                        <i class="fa-solid fa-check"></i> Confirmar
                    </button>
                </form>

                <form method="POST" action="<?php echo BASE_URL; ?>/modules/citas/controller_citas.php?accion=gestionar"
                      class="citas-form-gestion">
                    <?php campoCSRF(); ?>
                    <input type="hidden" name="id_cita" id="citas-rechazar-id">
                    <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>">
                    <input type="hidden" name="estado" value="Rechazada">
                    <input type="text" name="motivo" maxlength="255" required
                           placeholder="¿Por qué? El proveedor lo va a leer">
                    <button type="submit" class="citas-btn-rechazar">
                        <i class="fa-solid fa-xmark"></i> Rechazar
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const CITAS_LUNES = '<?php echo $lunes; ?>';
        const CITAS_HORA_INICIO = <?php echo CITAS_HORA_INICIO; ?>;
        const CITAS_HORA_FIN = <?php echo CITAS_HORA_FIN; ?>;
    </script>
    <script src="<?php echo BASE_URL; ?>/modules/citas/layout/scripts_citas.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/citas/layout/scripts_citas.js'); ?>"></script>

</body>
</html>
