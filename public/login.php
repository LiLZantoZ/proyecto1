<?php
// Cargar la configuración para tener acceso a BASE_URL (asumiendo que este archivo está dentro de la carpeta /public/)
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cabeceras Anti-Caché
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// EFECTO REBOTE: Si el usuario ya está logueado (y esa sesión sigue vigente) y llega aquí,
// lo devolvemos a su Dashboard. Si la sesión ya venció por inactividad, sesionUsuarioActiva()
// la destruye y aquí simplemente se muestra la pantalla normal de selección de rol.
if (sesionUsuarioActiva()) {
    $panel = panelDeInicioDelRol($_SESSION['usuario_rol'] ?? null);
    if ($panel !== null) {
        header("Location: " . $panel);
        exit();
    }
}
?>  

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Selección de Rol - Sistema de Bodegas</title>
    
    <!-- Enlace al archivo de estilos externo usando BASE_URL -->
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <!-- Necesario para el icono del aviso flotante: esta pantalla no carga el sidebar -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<!-- Aviso de por qué se llegó acá (sesión vencida, acceso denegado...). Antes esos redirect
     traían ?error= y esta pantalla no lo miraba: el usuario aterrizaba sin ninguna explicación. -->
<?php include ROOT_PATH . '/modules/inicio/layout/mensaje_sistema.php'; ?>

    <div class="main-container">

        <?php
        // Panel de marcas.
        //
        // Antes acá iba el collage nutrium_marcas.jpg: una sola imagen plana con todos los logos
        // encima. Ahora son las mismas marcas pero en imágenes sueltas, las que ya usa el panel
        // de bienvenida — SIN el nombre ni el conteo de SKU, que es información de trabajo y en
        // una pantalla de entrada no le sirve a nadie.
        //
        // La lista sale de marcas_lista.php, compartida con marcas_portafolio.php: con una copia
        // acá, agregar una marca en el panel y olvidarla en la portada pasaría inadvertido hasta
        // ver las dos pantallas juntas.
        require_once ROOT_PATH . '/modules/inicio/layout/marcas_lista.php';
        ?>
        <aside class="portada-marca">
            <div class="portada-marca-grid">
                <?php foreach (marcasDelPortafolio() as $marca): ?>
                    <img src="<?php echo BASE_URL; ?>/assets/img/marcas/<?php echo htmlspecialchars($marca['img']); ?>"
                         alt="<?php echo htmlspecialchars($marca['etiqueta']); ?>" loading="lazy">
                <?php endforeach; ?>
            </div>
            <p class="portada-marca-pie">Las marcas que se mueven en esta bodega</p>
        </aside>

        <div class="portada-contenido">
        <!-- Cabecera: la identidad completa de la marca, porque es la primera pantalla del sistema -->
        <header class="portada-cabecera">
            <img src="<?php echo BASE_URL; ?>/assets/img/nutrium_logo_lema.jpg"
                 alt="Nutrium — ¡Alimentos para disfrutar más la vida!" class="marca-logo-lema">
            <h1>Sistema de Bodegas</h1>
            <p class="portada-subtitulo">Elegí tu perfil para iniciar sesión</p>
        </header>

        <?php
        // Los cuatro perfiles del sistema. Antes eran cuatro botones idénticos que solo decían
        // "Entrar": la única forma de saber cuál era cuál era la etiqueta de abajo, y quien
        // entraba por primera vez no tenía ninguna pista de qué hacía cada uno.
        //
        // Ahora cada tarjeta lleva icono y una línea con lo que ese perfil realmente puede hacer.
        // Las descripciones NO son de adorno: salen de los permisos que tiene cada rol en la base
        // (tabla rolespermisos), así que si mañana se le quita un módulo a un rol, esto hay que
        // actualizarlo — o dirá algo que ya no es cierto.
        //
        // Todas llevan al MISMO formulario: el rol real sale de la cédula con la que se
        // entra, no del botón que se toque. Las tarjetas son una guía, no varias puertas
        // distintas; por eso el pie lo aclara en vez de dejar que alguien lo suponga.
        $perfiles = [
            [
                'icono'       => 'fa-user-shield',
                'nombre'      => 'Administrador',
                'descripcion' => 'Todo el sistema, incluidas las cuentas de usuario y los backups.',
                'color'       => 'administrador',
            ],
            [
                'icono'       => 'fa-user-tie',
                'nombre'      => 'Administrativo',
                'descripcion' => 'Inventario, trazabilidad, rendimiento y despacho. No administra cuentas.',
                'color'       => 'admin',
            ],
            [
                'icono'       => 'fa-pallet',
                'nombre'      => 'Control De Almacenamiento',
                'descripcion' => 'Ubicar estibas en las posiciones y llevarlas a picking.',
                'color'       => 'almacen',
            ],
            [
                'icono'       => 'fa-truck-fast',
                'nombre'      => 'Despacho',
                'descripcion' => 'Corte, programación, picking y documentos de ruta.',
                'color'       => 'despacho',
            ],
            [
                'icono'       => 'fa-file-signature',
                'nombre'      => 'Notificador',
                'descripcion' => 'Registra la producción: productos nuevos y Formato Conciliador.',
                'color'       => 'notificador',
            ],
            [
                // La única tarjeta que NO lleva al formulario de acceso, y por eso lleva
                // su propio destino: agendar una cita no necesita cuenta. Mandar a un
                // transportador de afuera a una pantalla de cédula y contraseña que no
                // puede pasar sería cerrarle la puerta que el módulo vino a abrir.
                'icono'       => 'fa-calendar-check',
                'nombre'      => 'Citas de cargue y descargue',
                'descripcion' => 'Para proveedores y transportadores: pide tu hora para venir a la bodega.',
                'color'       => 'visitante',
                'destino'     => '/public/agendar_cita.php',
            ],
        ];
        ?>

        <!-- Enlaces y no botones con onclick: se pueden abrir con el teclado, con el clic del
             medio, y no necesitan JavaScript para funcionar. -->
        <nav class="portada-perfiles" aria-label="Perfiles del sistema">
            <?php foreach ($perfiles as $perfil): ?>
                <a class="perfil-tarjeta perfil-<?php echo $perfil['color']; ?>"
                   href="<?php echo BASE_URL . ($perfil['destino'] ?? '/modules/login/auth.php'); ?>">
                    <span class="perfil-icono"><i class="fa-solid <?php echo $perfil['icono']; ?>"></i></span>
                    <span class="perfil-nombre"><?php echo htmlspecialchars($perfil['nombre']); ?></span>
                    <span class="perfil-descripcion"><?php echo htmlspecialchars($perfil['descripcion']); ?></span>
                    <span class="perfil-entrar">Entrar <i class="fa-solid fa-arrow-right"></i></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <footer class="portada-pie">
            <p class="portada-aclaracion">
                <i class="fa-solid fa-circle-info"></i>
                Todos los perfiles entran por el mismo formulario. Tu acceso lo define tu cédula.
            </p>
        </footer>
        </div><!-- /.portada-contenido -->
    </div>

    <!-- Red de seguridad del navegador: las pantallas públicas no llevan sidebar, así que
         acá se carga aparte (ver la nota en modules/inicio/layout/sidebar.php). -->
    <script src="<?php echo BASE_URL; ?>/assets/js/avisos.js?v=<?php echo assetVersion(ROOT_PATH . '/assets/js/avisos.js'); ?>"></script>
</body>
</html>