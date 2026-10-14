<?php
// public/estado_cita.php
// Pantalla PÚBLICA donde el proveedor consulta en qué quedó su cita: si la bodega la confirmó,
// si la rechazó y por qué.
//
// POR QUÉ HACE FALTA UNA PANTALLA APARTE
// La confirmación que sale al agendar solo se ve una vez, y en ese momento la cita siempre está
// pendiente — nadie la ha respondido todavía. Sin un lugar al que volver, el proveedor no tiene
// forma de enterarse de la decisión salvo llamando por teléfono, que es justo lo que el módulo
// vino a evitar.
//
// EL CÓDIGO ES LA LLAVE, y alcanza. Son seis caracteres de un alfabeto de 32: algo más de mil
// millones de combinaciones, así que probar códigos al azar no lleva a ningún lado. Aun así, la
// consulta devuelve SOLO lo que esa persona ya escribió al agendar más la respuesta de la
// bodega; nunca el teléfono de otro ni notas internas. Y se limita la cantidad de intentos
// fallidos seguidos, para que el sitio no sirva de máquina de probar códigos.

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../modules/citas/model_citas.php';

// La sesión se arranca ACÁ, antes de imprimir nada: es lo que guarda el contador de intentos.
// (Ver la explicación larga en agendar_cita.php: iniciarla tarde no falla siempre, falla cuando
// la página crece lo suficiente como para vaciar el búfer de salida.)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cuántos códigos equivocados seguidos se toleran antes de pedir que espere. No es una defensa
// dura —quien borre sus cookies vuelve a cero— pero corta el intento casual, y contra el tamaño
// del espacio de códigos alcanza.
const ESTADO_MAX_INTENTOS_FALLIDOS = 12;

$codigoBuscado = trim($_GET['codigo'] ?? $_POST['codigo'] ?? '');
$cita = null;
$error = '';

if ($codigoBuscado !== '') {
    $fallidos = (int) ($_SESSION['citas_consultas_fallidas'] ?? 0);

    if ($fallidos >= ESTADO_MAX_INTENTOS_FALLIDOS) {
        $error = 'Demasiados códigos equivocados seguidos. Espera un momento o comunícate con la bodega.';
    } else {
        $cita = obtenerCitaPorCodigo($pdo, $codigoBuscado);

        if ($cita) {
            $_SESSION['citas_consultas_fallidas'] = 0;
        } else {
            $_SESSION['citas_consultas_fallidas'] = $fallidos + 1;
            $error = 'No encontramos ninguna cita con ese código. Revísalo: son seis caracteres después de «C-».';
        }
    }
}

// Cómo se le presenta cada estado a quien consulta. El texto importa tanto como el color: lo
// que la persona necesita saber es si puede venir o no, y qué hacer si no.
$presentacion = [
    'Pendiente' => [
        'icono'  => 'fa-hourglass-half',
        'clase'  => 'pendiente',
        'titulo' => 'Tu cita está en revisión',
        'texto'  => 'La bodega todavía no la ha respondido. Vuelve a consultar con tu código más tarde.',
    ],
    'Confirmada' => [
        'icono'  => 'fa-circle-check',
        'clase'  => 'confirmada',
        'titulo' => '¡Tu cita fue confirmada!',
        'texto'  => 'Te esperamos en la fecha y hora de abajo. Llega con tiempo.',
    ],
    'Rechazada' => [
        'icono'  => 'fa-circle-xmark',
        'clase'  => 'rechazada',
        'titulo' => 'Tu cita no fue aprobada',
        'texto'  => 'Esa franja no quedó disponible para ti. Puedes agendar otra hora cuando quieras.',
    ],
    'Cancelada' => [
        'icono'  => 'fa-circle-minus',
        'clase'  => 'rechazada',
        'titulo' => 'Tu cita fue cancelada',
        'texto'  => 'Puedes agendar otra hora cuando quieras.',
    ],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estado de tu cita - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="cita-publica-body">

<main class="cita-caja">

    <aside class="cita-panel">
        <div class="cita-panel-contenido">
            <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_wordmark.png"
                 alt="Nutrium" class="cita-panel-marca">

            <h1 class="cita-panel-titulo">Estado de tu cita</h1>
            <p class="cita-panel-texto">
                Escribe el código que te dimos al agendar y te decimos en qué quedó.
            </p>

            <p class="cita-panel-horario">
                <i class="fa-regular fa-clock"></i>
                Lunes a sábado, de
                <?php echo sprintf('%02d:00', CITAS_HORA_INICIO); ?> a
                <?php echo sprintf('%02d:00', CITAS_HORA_FIN); ?>
            </p>
        </div>
    </aside>

    <div class="cita-cuerpo">

        <form method="GET" class="cita-buscador-codigo">
            <label for="codigo">Tu código de cita</label>
            <div class="cita-buscador-fila">
                <div class="cita-campo-icono">
                    <i class="fa-solid fa-hashtag"></i>
                    <input type="text" id="codigo" name="codigo" maxlength="12"
                           placeholder="C-AB12CD" autocomplete="off"
                           value="<?php echo htmlspecialchars($codigoBuscado, ENT_QUOTES, 'UTF-8'); ?>"
                           autofocus>
                </div>
                <button type="submit" class="cita-boton cita-boton-buscar">
                    <i class="fa-solid fa-magnifying-glass"></i> Consultar
                </button>
            </div>
        </form>

        <?php if ($error !== ''): ?>
            <p class="cita-error-general">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($cita):
            $p = $presentacion[$cita['estado']] ?? $presentacion['Pendiente'];
        ?>

            <section class="cita-estado cita-estado-<?php echo $p['clase']; ?>">
                <div class="cita-estado-icono"><i class="fa-solid <?php echo $p['icono']; ?>"></i></div>
                <h2><?php echo htmlspecialchars($p['titulo']); ?></h2>
                <p class="cita-estado-texto"><?php echo htmlspecialchars($p['texto']); ?></p>
            </section>

            <?php if (!empty($cita['motivo_gestion'])): ?>
                <?php
                // El motivo va en su propio bloque y con etiqueta distinta según el estado: en un
                // rechazo es la explicación de por qué, y en una confirmación suele ser una
                // instrucción ("entra por el muelle 2"). Es lo primero que la persona busca.
                $esRechazo = in_array($cita['estado'], ['Rechazada', 'Cancelada'], true);
                ?>
                <div class="cita-motivo <?php echo $esRechazo ? 'cita-motivo-rechazo' : ''; ?>">
                    <span class="cita-motivo-etiqueta">
                        <i class="fa-solid <?php echo $esRechazo ? 'fa-comment-dots' : 'fa-circle-info'; ?>"></i>
                        <?php echo $esRechazo ? 'Motivo' : 'Nota de la bodega'; ?>
                    </span>
                    <p><?php echo htmlspecialchars($cita['motivo_gestion']); ?></p>
                </div>
            <?php elseif (in_array($cita['estado'], ['Rechazada', 'Cancelada'], true)): ?>
                <div class="cita-motivo cita-motivo-rechazo">
                    <span class="cita-motivo-etiqueta"><i class="fa-solid fa-comment-dots"></i> Motivo</span>
                    <p>La bodega no dejó un motivo. Si necesitas saber más, comunícate con ellos.</p>
                </div>
            <?php endif; ?>

            <dl class="cita-resumen">
                <dt>Código</dt>
                <dd><?php echo htmlspecialchars($cita['codigo']); ?></dd>
                <dt>Día</dt>
                <dd><?php echo htmlspecialchars($cita['fecha_legible']); ?></dd>
                <dt>Hora</dt>
                <dd><?php echo htmlspecialchars($cita['hora_corta']); ?></dd>
                <dt>Vienes a</dt>
                <dd><?php echo mb_strtolower(htmlspecialchars($cita['tipo'])) . ' ' . htmlspecialchars($cita['producto']); ?></dd>
                <dt>Empresa</dt>
                <dd><?php echo htmlspecialchars($cita['empresa']); ?></dd>
                <?php if (!empty($cita['placa'])): ?>
                    <dt>Placa</dt>
                    <dd><?php echo htmlspecialchars($cita['placa']); ?></dd>
                <?php endif; ?>
            </dl>

            <?php if ($cita['estado'] === 'Confirmada'): ?>
                <?php echo vista('citas.avisos-operacion', ['titulo' => 'Recuerda antes de venir']); ?>
            <?php endif; ?>

            <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php" class="cita-boton-secundario">
                <i class="fa-solid fa-plus"></i> Agendar otra cita
            </a>

        <?php elseif ($codigoBuscado === ''): ?>

            <p class="cita-vacio-consulta">
                <i class="fa-regular fa-paper-plane"></i>
                Escribe arriba el código que recibiste al agendar.<br>
                ¿Todavía no tienes una cita?
                <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php">Agenda una acá</a>.
            </p>

        <?php endif; ?>
    </div>
</main>

    <!-- Red de seguridad del navegador: las pantallas públicas no llevan sidebar, así que
         acá se carga aparte (ver la nota en modules/inicio/layout/sidebar.php). -->
    <script src="<?php echo BASE_URL; ?>/assets/js/avisos.js?v=<?php echo assetVersion(ROOT_PATH . '/assets/js/avisos.js'); ?>"></script>
</body>
</html>
