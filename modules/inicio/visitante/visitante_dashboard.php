<?php
// modules/inicio/visitante/visitante_dashboard.php
// Panel del rol Visitante: "Citas de cargue y descargue".
//
// Es el panel más chico del sistema a propósito. El Visitante es alguien de afuera —un proveedor,
// un transportador— que entra únicamente a pedir hora para cargar o descargar, y a ver en qué
// quedó esa solicitud. No tiene ningún permiso de módulo, así que el menú lateral le queda en
// "Inicio" y nada más; estas dos tarjetas SON su sistema.
//
// Las dos pantallas a las que lleva son públicas: cualquiera con el enlace entra sin cuenta, y
// así se quedan. La cuenta de Visitante no es un candado, es una comodidad para el proveedor de
// siempre: entra, y las dos cosas que necesita están en la primera pantalla en vez de tener que
// guardarse dos direcciones.

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
// Por las constantes del horario: repetir "de 07:00 a 16:00" acá sería un dato que algún día
// cambia en el modelo y se queda viejo en esta pantalla sin que nadie lo note.
require_once __DIR__ . '/../../citas/model_citas.php';

// Rol 7: Visitante. Se compara el rol y no un permiso, igual que los otros tres paneles de
// inicio: esto enruta —a quién le toca qué pantalla de bienvenida— y no autoriza ninguna acción.
if (($_SESSION['usuario_rol'] ?? null) != 7) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Visitante';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Citas de cargue y descargue - Proyecto Bodega</title>

    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <?php include __DIR__ . '/../layout/sidebar.php'; ?>

    <div class="content-area">
        <div class="visitante-panel">

            <header class="visitante-cabecera">
                <h1>Citas de cargue y descargue</h1>
                <p>
                    Hola, <strong><?php echo htmlspecialchars($nombreUsuario); ?></strong>.
                    Desde acá pides tu hora para venir a la bodega y consultas en qué quedó.
                </p>
            </header>

            <div class="visitante-accesos">
                <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php" class="visitante-tarjeta visitante-agendar">
                    <span class="visitante-icono"><i class="fa-regular fa-calendar-plus"></i></span>
                    <span class="visitante-titulo">Agendar una cita</span>
                    <span class="visitante-texto">
                        Eliges el día y la hora libre, nos dices qué traes, y te damos un código.
                    </span>
                    <span class="visitante-entrar">Pedir hora <i class="fa-solid fa-arrow-right"></i></span>
                </a>

                <a href="<?php echo BASE_URL; ?>/public/estado_cita.php" class="visitante-tarjeta visitante-consultar">
                    <span class="visitante-icono"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <span class="visitante-titulo">Consultar una cita</span>
                    <span class="visitante-texto">
                        Con tu código ves si la bodega te la confirmó o no, y por qué.
                    </span>
                    <span class="visitante-entrar">Ver el estado <i class="fa-solid fa-arrow-right"></i></span>
                </a>
            </div>

            <?php
            // Las mismas dos reglas de operación que ven en la pantalla pública. Acá también,
            // porque un proveedor con cuenta entra por este panel y podría no volver a pasar por
            // la pantalla donde se las contamos la primera vez.
            echo vista('citas.avisos-operacion');
            ?>

            <p class="visitante-horario">
                <i class="fa-regular fa-clock"></i>
                Se atiende de lunes a sábado, de
                <?php echo sprintf('%02d:00', CITAS_HORA_INICIO); ?> a
                <?php echo sprintf('%02d:00', CITAS_HORA_FIN); ?>.
            </p>
        </div>
    </div>

</body>
</html>
