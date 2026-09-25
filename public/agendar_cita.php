<?php
// public/agendar_cita.php
// Pantalla PÚBLICA para agendar una cita de cargue o descargue. Es la única del sistema que no
// exige iniciar sesión: la usan proveedores y transportadores que no tienen cuenta.
//
// QUÉ SE HACE DISTINTO POR SER PÚBLICA
//
//   · Toda validación se repite en el servidor (model_citas.php). Lo que valida el navegador es
//     una comodidad; cualquiera puede mandar la petición sin pasar por esta pantalla.
//   · Token CSRF igual que en el resto del sistema, aunque no haya sesión iniciada: la sesión
//     anónima alcanza para eso.
//   · Tope de citas por dirección de internet al día (CITAS_MAX_POR_IP_DIA): sin eso, una sola
//     persona puede ocupar todas las franjas de los próximos dos meses en un minuto.
//   · Las franjas se devuelven diciendo solo si están libres u ocupadas. Quién reservó, de qué
//     empresa y con qué producto es información de la bodega, y no se publica.
//
// El formulario se manda a sí mismo (no hay un controlador aparte) para poder volver a pintarlo
// con lo que la persona ya había escrito cuando algo falla. Un formulario que se vacía al
// primer error es un formulario que se abandona.

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/csrf.php';
// obtenerIpCliente() vive acá. El archivo se llama "login" porque nació para el límite de
// intentos de acceso, pero solo define funciones: incluirlo no tiene ningún efecto. Se
// reutiliza en vez de leer $_SERVER a mano para que el sistema entero decida igual cuál es
// la dirección del cliente.
require_once __DIR__ . '/../config/login_rate_limit.php';
require_once __DIR__ . '/../modules/citas/model_citas.php';

// LA SESIÓN SE ARRANCA ACÁ, antes de imprimir una sola línea.
//
// Si no, la primera llamada a session_start() la hace generarTokenCSRF() al pintar el campo
// oculto del formulario — y para entonces las cabeceras ya salieron, PHP la rechaza y no se
// emite la cookie: el token viaja en el formulario pero no queda guardado en ninguna sesión, así
// que al enviarlo NUNCA coincide y no se puede agendar.
//
// Esto antes "funcionaba" por casualidad. PHP tiene un búfer de salida de 4.096 bytes: mientras
// lo impreso no lo llene, las cabeceras todavía no se mandaron y session_start() alcanza a
// pasar. La versión anterior de esta pantalla imprimía ~1.700 bytes antes del token y entraba
// justo; al rediseñarla pasó a ~4.200 y dejó de entrar. Agregar un párrafo la rompía.
//
// public/login.php, la otra pantalla pública, ya lo hacía así.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// ---------------------------------------------------------------------------------
// Consulta de franjas libres (la pide el JavaScript al elegir una fecha)
// ---------------------------------------------------------------------------------
if (($_GET['accion'] ?? '') === 'franjas') {
    header('Content-Type: application/json; charset=utf-8');
    $fecha = trim($_GET['fecha'] ?? '');

    if (!esFechaDeCitaValida($fecha)) {
        echo json_encode(['error' => 'Fecha inválida']);
        exit;
    }

    // El tercer parámetro en false es deliberado: sin él se publicarían los datos de quien
    // reservó cada franja.
    echo json_encode([
        'fecha'   => $fecha,
        'habil'   => esDiaHabilDeCitas($fecha),
        'franjas' => franjasDelDia($pdo, $fecha, false),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rango = rangoDeFechasDeCitas();
$errores = [];
$datos = [
    'fecha' => '', 'hora' => '', 'tipo' => '', 'producto' => '',
    'nombre_solicitante' => '', 'empresa' => '', 'telefono' => '', 'placa' => '', 'observaciones' => '',
];
$citaCreada = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();

    $resultado = crearCita($pdo, $_POST, obtenerIpCliente());
    if ($resultado['exito']) {
        $citaCreada = $resultado['cita'];
    } else {
        $errores = $resultado['errores'];
        $datos = $resultado['datos'] ?? $datos;
    }
}

// Ayuda para volver a pintar un campo con lo que la persona escribió
function valorCampo($datos, $campo) {
    return htmlspecialchars($datos[$campo] ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agendar cita de cargue y descargue - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="cita-publica-body">

<main class="cita-caja">

    <!-- ===================== Panel de marca (columna izquierda) =====================
         Mismo recurso visual que el formulario de acceso: la foto vertical de la estantería con
         un degradado verde encima. Pasar del sistema a esta pantalla no tiene que sentirse como
         cambiar de empresa. -->
    <aside class="cita-panel">
        <div class="cita-panel-contenido">
            <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_wordmark.png"
                 alt="Nutrium" class="cita-panel-marca">

            <h1 class="cita-panel-titulo">Agenda tu cita</h1>
            <p class="cita-panel-texto">
                Reserva tu hora para cargar o descargar producto en la bodega de Nutrium.
            </p>

            <ol class="cita-pasos-resumen">
                <li><span>1</span> Eliges el día y la hora libre</li>
                <li><span>2</span> Nos dices qué traes y quién viene</li>
                <li><span>3</span> Te damos un código y la bodega confirma</li>
            </ol>

            <p class="cita-panel-horario">
                <i class="fa-regular fa-clock"></i>
                Lunes a sábado, de
                <?php echo sprintf('%02d:00', CITAS_HORA_INICIO); ?> a
                <?php echo sprintf('%02d:00', CITAS_HORA_FIN); ?>
            </p>
        </div>
    </aside>

    <!-- ===================== Cuerpo (columna derecha) ===================== -->
    <div class="cita-cuerpo">

        <?php
        // Las dos reglas de operación. Se arman una sola vez y se muestran en los DOS momentos
        // que importan: antes de agendar, para que nadie reserve sin saberlas, y en la pantalla
        // de confirmación, que es la que el conductor guarda o fotografía para el día del viaje.
        $avisosOperacion = function () { ?>
            <section class="cita-avisos" role="alert">
                <h2><i class="fa-solid fa-triangle-exclamation"></i> Antes de venir, dos cosas importantes</h2>

                <div class="cita-aviso">
                    <i class="fa-solid fa-route"></i>
                    <div>
                        <strong>Primero Bello, después Nutrium.</strong>
                        Si también tienes descargue pendiente en <strong>Bello</strong>, descarga allá
                        primero y luego ven acá. Un vehículo que todavía trae producto para Bello no se
                        recibe en Nutrium.
                    </div>
                </div>

                <div class="cita-aviso">
                    <i class="fa-solid fa-ban"></i>
                    <div>
                        <strong>El producto tiene que estar libre para descargar.</strong>
                        No se recibe la carga si dentro del vehículo hay producto —u otra cosa— que
                        estorbe el descargue de lo que traes para Nutrium.
                    </div>
                </div>
            </section>
        <?php }; ?>

        <?php if ($citaCreada): ?>

            <!-- ===================== Confirmación ===================== -->
            <section class="cita-confirmada">
                <div class="cita-confirmada-icono"><i class="fa-solid fa-check"></i></div>
                <h2>Tu cita quedó registrada</h2>
                <p class="cita-confirmada-ayuda">Guarda este código: con él preguntas por tu cita.</p>

                <p class="cita-codigo"><?php echo htmlspecialchars($citaCreada['codigo']); ?></p>

                <dl class="cita-resumen">
                    <dt>Día</dt>
                    <dd><?php echo htmlspecialchars($citaCreada['fecha_legible']); ?></dd>
                    <dt>Hora</dt>
                    <dd><?php echo htmlspecialchars($citaCreada['hora_corta']); ?></dd>
                    <dt>Vienes a</dt>
                    <dd><?php echo mb_strtolower(htmlspecialchars($citaCreada['tipo'])); ?>
                        <?php echo htmlspecialchars($citaCreada['producto']); ?></dd>
                    <dt>Empresa</dt>
                    <dd><?php echo htmlspecialchars($citaCreada['empresa']); ?></dd>
                </dl>

                <p class="cita-aviso-pendiente">
                    <i class="fa-solid fa-hourglass-half"></i>
                    La bodega ya recibió el aviso y va a confirmar tu cita.
                </p>

                <?php $avisosOperacion(); ?>

                <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php" class="cita-boton-secundario">
                    <i class="fa-solid fa-plus"></i> Agendar otra cita
                </a>
            </section>

        <?php else: ?>

            <?php $avisosOperacion(); ?>

            <form method="POST" class="cita-formulario" id="formulario-cita" novalidate>
                <?php campoCSRF(); ?>

                <?php if (!empty($errores['general'])): ?>
                    <p class="cita-error-general">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <?php echo htmlspecialchars($errores['general']); ?>
                    </p>
                <?php endif; ?>

                <!-- ---------- Paso 1 ---------- -->
                <section class="cita-paso">
                    <h2><span class="cita-paso-numero">1</span> ¿Cuándo vienes?</h2>

                    <div class="cita-campo">
                        <label for="fecha">Fecha</label>
                        <div class="cita-campo-icono">
                            <i class="fa-regular fa-calendar"></i>
                            <input type="date" id="fecha" name="fecha"
                                   value="<?php echo valorCampo($datos, 'fecha'); ?>"
                                   min="<?php echo $rango['desde']; ?>" max="<?php echo $rango['hasta']; ?>" required>
                        </div>
                        <?php if (!empty($errores['fecha'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['fecha']); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cita-campo">
                        <label>Hora disponible</label>
                        <!-- Las franjas las pinta el JavaScript al elegir la fecha, porque hay que
                             preguntarle al servidor cuáles siguen libres. El campo oculto es el
                             que viaja en el formulario. -->
                        <div class="cita-franjas" id="franjas-disponibles">
                            <p class="cita-franjas-vacio">
                                <i class="fa-regular fa-hand-point-up"></i> Elige primero una fecha
                            </p>
                        </div>
                        <input type="hidden" name="hora" id="hora" value="<?php echo valorCampo($datos, 'hora'); ?>">
                        <?php if (!empty($errores['hora'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['hora']); ?></span>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- ---------- Paso 2 ---------- -->
                <section class="cita-paso">
                    <h2><span class="cita-paso-numero">2</span> ¿A qué vienes?</h2>

                    <div class="cita-campo">
                        <div class="cita-opciones">
                            <?php foreach ([
                                'Descargar' => ['fa-download', 'Descargar', 'Traigo producto'],
                                'Cargar'    => ['fa-upload', 'Cargar', 'Vengo a recoger'],
                            ] as $valor => [$icono, $titulo, $ayuda]): ?>
                                <label class="cita-opcion">
                                    <input type="radio" name="tipo" value="<?php echo $valor; ?>"
                                        <?php echo ($datos['tipo'] ?? '') === $valor ? 'checked' : ''; ?>>
                                    <i class="fa-solid <?php echo $icono; ?>"></i>
                                    <span class="cita-opcion-titulo"><?php echo $titulo; ?></span>
                                    <span class="cita-opcion-ayuda"><?php echo $ayuda; ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!empty($errores['tipo'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['tipo']); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cita-campo">
                        <label for="producto">¿Qué producto?</label>
                        <div class="cita-campo-icono">
                            <i class="fa-solid fa-boxes-stacked"></i>
                            <input type="text" id="producto" name="producto" maxlength="255"
                                   placeholder="Ejemplo: 20 estibas de atún Bary"
                                   value="<?php echo valorCampo($datos, 'producto'); ?>" required>
                        </div>
                        <?php if (!empty($errores['producto'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['producto']); ?></span>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- ---------- Paso 3 ---------- -->
                <section class="cita-paso">
                    <h2><span class="cita-paso-numero">3</span> ¿Quién viene?</h2>

                    <div class="cita-fila">
                        <div class="cita-campo">
                            <label for="nombre_solicitante">Tu nombre</label>
                            <div class="cita-campo-icono">
                                <i class="fa-regular fa-user"></i>
                                <input type="text" id="nombre_solicitante" name="nombre_solicitante" maxlength="150"
                                       value="<?php echo valorCampo($datos, 'nombre_solicitante'); ?>" required>
                            </div>
                            <?php if (!empty($errores['nombre_solicitante'])): ?>
                                <span class="cita-error"><?php echo htmlspecialchars($errores['nombre_solicitante']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="cita-campo">
                            <label for="empresa">Empresa</label>
                            <div class="cita-campo-icono">
                                <i class="fa-regular fa-building"></i>
                                <input type="text" id="empresa" name="empresa" maxlength="150"
                                       value="<?php echo valorCampo($datos, 'empresa'); ?>" required>
                            </div>
                            <?php if (!empty($errores['empresa'])): ?>
                                <span class="cita-error"><?php echo htmlspecialchars($errores['empresa']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cita-fila">
                        <div class="cita-campo">
                            <label for="telefono">Teléfono</label>
                            <div class="cita-campo-icono">
                                <i class="fa-solid fa-phone"></i>
                                <input type="tel" id="telefono" name="telefono" maxlength="30"
                                       value="<?php echo valorCampo($datos, 'telefono'); ?>" required>
                            </div>
                            <?php if (!empty($errores['telefono'])): ?>
                                <span class="cita-error"><?php echo htmlspecialchars($errores['telefono']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="cita-campo">
                            <label for="placa">Placa <span class="cita-opcional">(opcional)</span></label>
                            <div class="cita-campo-icono">
                                <i class="fa-solid fa-truck"></i>
                                <input type="text" id="placa" name="placa" maxlength="15"
                                       placeholder="ABC123"
                                       value="<?php echo valorCampo($datos, 'placa'); ?>">
                            </div>
                            <?php if (!empty($errores['placa'])): ?>
                                <span class="cita-error"><?php echo htmlspecialchars($errores['placa']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cita-campo">
                        <label for="observaciones">Algo más que debamos saber <span class="cita-opcional">(opcional)</span></label>
                        <textarea id="observaciones" name="observaciones" rows="2" maxlength="500"
                                  placeholder="Ejemplo: el camión es de 12 metros"><?php echo valorCampo($datos, 'observaciones'); ?></textarea>
                        <?php if (!empty($errores['observaciones'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['observaciones']); ?></span>
                        <?php endif; ?>
                    </div>
                </section>

                <button type="submit" class="cita-boton">
                    <i class="fa-solid fa-calendar-check"></i> Agendar cita
                </button>

                <p class="cita-pie-nota">
                    La cita queda registrada al enviar el formulario, y la bodega la confirma.
                </p>
            </form>

        <?php endif; ?>
    </div>
</main>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const HORA_ELEGIDA = <?php echo json_encode($datos['hora'] ?? ''); ?>;
</script>
<script src="<?php echo BASE_URL; ?>/modules/citas/layout/scripts_cita_publica.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/citas/layout/scripts_cita_publica.js'); ?>"></script>

</body>
</html>
