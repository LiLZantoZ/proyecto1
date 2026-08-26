<?php
// modules/login/controller/UsuarioController.php
// Rutas e inclusión usando BASE_URL y __DIR__ (config.php debe cargar antes de session_start()
// para que las cookies de sesión seguras se apliquen correctamente)
require_once __DIR__ . '/../../../config/config.php';
session_start();
require_once __DIR__ . '/../../../config/login_rate_limit.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model/UsuarioModel.php';

registrarRendimientoAutomatico($conexion);

$usuarioModel = new UsuarioModel($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();

    $ip = obtenerIpCliente();
    $bloqueo = verificarBloqueoLogin($pdo, $ip);

    if ($bloqueo['bloqueado']) {
        header("Location: " . BASE_URL . "/modules/login/auth.php?error=demasiados_intentos&minutos=" . $bloqueo['minutos_restantes']);
        exit();
    }

    $cedula = trim($_POST['cedula_usuario'] ?? '');
    $contrasena = trim($_POST['contrasena_usuario'] ?? '');

    if (empty($cedula) || empty($contrasena)) {
        header("Location: " . BASE_URL . "/modules/login/auth.php?error=campos_vacios");
        exit();
    }

    // Segunda capa de bloqueo: por cuenta, además de por IP (protege contra fuerza bruta
    // dirigida a una sola cédula desde IPs rotativas, que el bloqueo por IP no detendría)
    $bloqueoCuenta = verificarBloqueoLoginCuenta($pdo, $cedula);
    if ($bloqueoCuenta['bloqueado']) {
        header("Location: " . BASE_URL . "/modules/login/auth.php?error=demasiados_intentos&minutos=" . $bloqueoCuenta['minutos_restantes']);
        exit();
    }

    $usuarioModel = new UsuarioModel($pdo);
    $usuario = $usuarioModel->obtenerPorCedula($cedula);

    if ($usuario) {
        if (password_verify($contrasena, $usuario['contrasena_usuario'])) {

            if ($usuario['estado'] !== 'Activo') {
                header("Location: " . BASE_URL . "/modules/login/auth.php?error=usuario_inactivo");
                exit();
            }

            resetearIntentosLogin($pdo, $ip);
            resetearIntentosLoginCuenta($pdo, $cedula);
            session_regenerate_id(true);

            $_SESSION['usuario_id']     = $usuario['id_usuario'];
            $_SESSION['usuario_nombre'] = $usuario['nombreCompleto'] ?? $usuario['nombre_usuario'];
            $_SESSION['usuario_rol']    = $usuario['id_rol'];
            $_SESSION['nombre_rol']     = $usuario['nombre_rol'];
            $_SESSION['usuario_imagen'] = $usuario['imagen_url_Usuario'] ?? $usuario['imagen_url_usuario'] ?? null;
            $_SESSION['ultima_actividad'] = time();
            // Nacionales o Locales: decide qué módulos se le cargan y qué datos ve
            // (cargarPermisosEnSesion es quien fija $_SESSION['tipo_despacho'], porque solo ahí
            // se comprueba que el rol sea de verdad Despacho).
            cargarPermisosEnSesion($pdo, $usuario['id_rol'], $usuario['tipo_despacho'] ?? null);

            $usuarioModel->actualizarUltimoAcceso($usuario['id_usuario']);

            // Recordatorio de pedidos sin despachar al empezar el día. Se emite UNA vez por día
            // por usuario (ver notificarPedidosPendientes): iniciar sesión tres veces no debe
            // dejar tres avisos iguales en la campana.
            if (tienePermiso('modulo_despacho_programacion')) {
                require_once __DIR__ . '/../../despacho/model_despacho_avisos.php';
                notificarPedidosPendientes($pdo, $usuario['id_usuario']);
            }

            // Registrar el inicio de sesión en historial_actividades (modulo='Login'). No se
            // puede usar registrarRendimientoAutomatico() para esto porque ese helper lee
            // $_SESSION['usuario_id'] y en este punto del flujo de login ya está seteado, pero
            // detecta el módulo por la URL (UsuarioController.php -> "Login" igual, coincide,
            // pero también traduciría accion='crear' de forma incorrecta) — se registra directo.
            require_once __DIR__ . '/../../../config/helper_actividades.php';
            registrarActividad($pdo, $usuario['id_usuario'], 'Login', 'Inició sesión');

            // El rol 5 (Notificador) usa el mismo panel genérico que Administrador/Empleado
            if ($usuario['id_rol'] == 1 || $usuario['id_rol'] == 2 || $usuario['id_rol'] == 5) {
                header("Location: " . BASE_URL . "/modules/inicio/admin/admin_dashboard.php");
            } else if ($usuario['id_rol'] == 3) {
                header("Location: " . BASE_URL . "/modules/inicio/elevador/elevador_dashboard.php");
            } else if ($usuario['id_rol'] == 4) {
                header("Location: " . BASE_URL . "/modules/inicio/despacho/despacho_dashboard.php");
            } else {
                header("Location: " . BASE_URL . "/modules/login/auth.php?error=rol_no_permitido");
            }
            exit();
        }
    }

    registrarIntentoFallidoLogin($pdo, $ip);
    registrarIntentoFallidoLoginCuenta($pdo, $cedula);
    header("Location: " . BASE_URL . "/modules/login/auth.php?error=credenciales_incorrectas");
    exit();
} else {
    header("Location: " . BASE_URL . "/modules/login/auth.php");
    exit();
}
?>