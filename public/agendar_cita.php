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

<main class="cita-publica">

    <header class="cita-publica-cabecera">
        <img src="<?php echo BASE_URL; ?>/assets/img/logonutrium.png" alt="Nutrium" class="cita-logo">
        <h1>Agenda tu cita</h1>
        <p>Cargue y descargue de productos</p>
    </header>

    <?php if ($citaCreada): ?>

        <!-- Confirmación. El código va grande y solo: es lo único que la persona necesita
             recordar o anotar para preguntar por su cita después. -->
        <section class="cita-confirmada">
            <i class="fa-solid fa-circle-check cita-confirmada-icono"></i>
            <h2>Tu cita quedó registrada</h2>
            <p class="cita-codigo"><?php echo htmlspecialchars($citaCreada['codigo']); ?></p>
            <p class="cita-confirmada-detalle">
                <strong><?php echo htmlspecialchars($citaCreada['fecha_legible']); ?></strong>
                a las <strong><?php echo htmlspecialchars($citaCreada['hora_corta']); ?></strong><br>
                Para <?php echo mb_strtolower(htmlspecialchars($citaCreada['tipo'])); ?>:
                <?php echo htmlspecialchars($citaCreada['producto']); ?>
            </p>
            <p class="cita-aviso-pendiente">
                <i class="fa-solid fa-hourglass-half"></i>
                La bodega ya recibió el aviso y va a confirmarla. Anota el código por si necesitas
                preguntar por ella.
            </p>
            <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php" class="cita-boton-secundario">
                Agendar otra cita
            </a>
        </section>

    <?php else: ?>

        <form method="POST" class="cita-formulario" id="formulario-cita" novalidate>
            <?php campoCSRF(); ?>

            <?php if (!empty($errores['general'])): ?>
                <p class="cita-error-general">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <?php echo htmlspecialchars($errores['general']); ?>
                </p>
            <?php endif; ?>

            <fieldset class="cita-bloque">
                <legend>1. ¿Cuándo vienes?</legend>

                <div class="cita-campo">
                    <label for="fecha">Fecha</label>
                    <input type="date" id="fecha" name="fecha"
                           value="<?php echo valorCampo($datos, 'fecha'); ?>"
                           min="<?php echo $rango['desde']; ?>" max="<?php echo $rango['hasta']; ?>" required>
                    <?php if (!empty($errores['fecha'])): ?>
                        <span class="cita-error"><?php echo htmlspecialchars($errores['fecha']); ?></span>
                    <?php endif; ?>
                    <small>Se atiende de lunes a sábado, de 07:00 a 16:00.</small>
                </div>

                <div class="cita-campo">
                    <label>Hora</label>
                    <!-- Las franjas las pinta el JavaScript al elegir la fecha, porque hay que
                         preguntarle al servidor cuáles siguen libres. El campo oculto es el que
                         viaja en el formulario. -->
                    <div class="cita-franjas" id="franjas-disponibles">
                        <p class="cita-franjas-vacio">Elige primero una fecha.</p>
                    </div>
                    <input type="hidden" name="hora" id="hora" value="<?php echo valorCampo($datos, 'hora'); ?>">
                    <?php if (!empty($errores['hora'])): ?>
                        <span class="cita-error"><?php echo htmlspecialchars($errores['hora']); ?></span>
                    <?php endif; ?>
                </div>
            </fieldset>

            <fieldset class="cita-bloque">
                <legend>2. ¿A qué vienes?</legend>

                <div class="cita-campo">
                    <label>Vengo a</label>
                    <div class="cita-opciones">
                        <?php foreach (['Descargar' => 'Descargar producto', 'Cargar' => 'Cargar producto'] as $valor => $texto): ?>
                            <label class="cita-opcion">
                                <input type="radio" name="tipo" value="<?php echo $valor; ?>"
                                    <?php echo ($datos['tipo'] ?? '') === $valor ? 'checked' : ''; ?>>
                                <span><?php echo $texto; ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($errores['tipo'])): ?>
                        <span class="cita-error"><?php echo htmlspecialchars($errores['tipo']); ?></span>
                    <?php endif; ?>
                </div>

                <div class="cita-campo">
                    <label for="producto">¿Qué producto?</label>
                    <input type="text" id="producto" name="producto" maxlength="255"
                           placeholder="Ejemplo: 20 estibas de atún Bary"
                           value="<?php echo valorCampo($datos, 'producto'); ?>" required>
                    <?php if (!empty($errores['producto'])): ?>
                        <span class="cita-error"><?php echo htmlspecialchars($errores['producto']); ?></span>
                    <?php endif; ?>
                </div>
            </fieldset>

            <fieldset class="cita-bloque">
                <legend>3. ¿Quién viene?</legend>

                <div class="cita-fila">
                    <div class="cita-campo">
                        <label for="nombre_solicitante">Tu nombre</label>
                        <input type="text" id="nombre_solicitante" name="nombre_solicitante" maxlength="150"
                               value="<?php echo valorCampo($datos, 'nombre_solicitante'); ?>" required>
                        <?php if (!empty($errores['nombre_solicitante'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['nombre_solicitante']); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cita-campo">
                        <label for="empresa">Empresa</label>
                        <input type="text" id="empresa" name="empresa" maxlength="150"
                               value="<?php echo valorCampo($datos, 'empresa'); ?>" required>
                        <?php if (!empty($errores['empresa'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['empresa']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cita-fila">
                    <div class="cita-campo">
                        <label for="telefono">Teléfono</label>
                        <input type="tel" id="telefono" name="telefono" maxlength="30"
                               value="<?php echo valorCampo($datos, 'telefono'); ?>" required>
                        <?php if (!empty($errores['telefono'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['telefono']); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cita-campo">
                        <label for="placa">Placa del vehículo <span class="cita-opcional">(opcional)</span></label>
                        <input type="text" id="placa" name="placa" maxlength="15"
                               value="<?php echo valorCampo($datos, 'placa'); ?>">
                        <?php if (!empty($errores['placa'])): ?>
                            <span class="cita-error"><?php echo htmlspecialchars($errores['placa']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cita-campo">
                    <label for="observaciones">Algo más que debamos saber <span class="cita-opcional">(opcional)</span></label>
                    <textarea id="observaciones" name="observaciones" rows="2" maxlength="500"><?php echo valorCampo($datos, 'observaciones'); ?></textarea>
                    <?php if (!empty($errores['observaciones'])): ?>
                        <span class="cita-error"><?php echo htmlspecialchars($errores['observaciones']); ?></span>
                    <?php endif; ?>
                </div>
            </fieldset>

            <button type="submit" class="cita-boton">
                <i class="fa-solid fa-calendar-check"></i> Agendar cita
            </button>
        </form>

    <?php endif; ?>

    <footer class="cita-publica-pie">
        <i class="fa-solid fa-circle-info"></i>
        La cita queda registrada al enviar el formulario, y la bodega la confirma.
    </footer>
</main>

<script>
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const HORA_ELEGIDA = <?php echo json_encode($datos['hora'] ?? ''); ?>;
</script>
<script src="<?php echo BASE_URL; ?>/modules/citas/layout/scripts_cita_publica.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/citas/layout/scripts_cita_publica.js'); ?>"></script>

</body>
</html>
