<?php
// config/permisos.php
// Control de acceso basado en las tablas `permisos`/`rolespermisos` (antes sin usar —
// cada controlador comparaba $_SESSION['usuario_rol'] contra enteros a mano, duplicado
// en cada archivo). Los permisos del rol se cargan UNA vez en el login y quedan cacheados
// en sesión: tienePermiso() es una simple lectura en memoria, sin ir a la BD en cada request.
//
// Trade-off aceptado: si se edita rolespermisos en caliente, un usuario ya logueado no ve
// el cambio hasta volver a iniciar sesión. Es el trade-off estándar de cachear en sesión.

// Módulos que ve un usuario de Despacho NACIONALES. Los permisos son por ROL, pero dentro de
// Despacho hay dos oficios distintos (ver usuarios.tipo_despacho): Nacionales trabaja con la
// programación y el alistamiento, y no con el maestro de clientes ni con los documentos de ruta,
// que son de Locales. Se recorta acá y no en el sidebar para que tampoco pueda entrar escribiendo
// la URL a mano: ocultar el botón no es control de acceso.
//
// La lista solo puede QUITAR, nunca agregar: se intersecta con lo que el rol ya tenía.
const MODULOS_DESPACHO_NACIONALES = [
    'modulo_posiciones',            // Administrar Posiciones
    'modulo_productos',             // Administrar Productos
    'modulo_despacho_corte',        // Corte
    'modulo_despacho_pedidos',      // Pedidos
    'modulo_despacho_programacion', // Programación Y Pedidos Pendientes (comparten permiso)
    'modulo_despacho_picking',      // Picking
    'modulo_despacho_facturacion',  // Facturación (pedido explícito del usuario, 2026-08-25)
    'modulo_despacho_formato_a',    // Formato A
    // Historial: es la ÚNICA puerta para rehacer un despacho. Despachar borra los pedidos del
    // corte y de la programación, así que sin esta pantalla un Nacionales no tendría forma de
    // deshacer un despacho equivocado (agregado a pedido del usuario, 2026-08-25).
    'modulo_despacho_historial',    // Historial de Pedidos
];

function nombreDelRol($pdo, $idRol) {
    $stmt = $pdo->prepare("SELECT nombre_rol FROM roles WHERE id_rol = :id_rol");
    $stmt->execute([':id_rol' => $idRol]);
    return $stmt->fetchColumn() ?: null;
}

// Se llama una sola vez, justo después de fijar $_SESSION['usuario_rol'] en el login.
// $tipoDespacho llega solo para el rol Despacho ('Nacionales' o 'Locales'); null para el resto.
function cargarPermisosEnSesion($pdo, $idRol, $tipoDespacho = null) {
    $stmt = $pdo->prepare(
        "SELECT p.nombre_permiso
         FROM rolespermisos rp
         JOIN permisos p ON rp.id_permiso = p.id_permiso
         WHERE rp.id_rol = :id_rol"
    );
    $stmt->execute([':id_rol' => $idRol]);
    $permisos = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Se exige además que el rol SEA Despacho: si un usuario de otro rol quedara con
    // tipo_despacho colgado en la base (editado por SQL, o un cambio de rol hecho a mano),
    // sin este chequeo le recortaríamos sus módulos sin motivo.
    $esDespacho   = (nombreDelRol($pdo, $idRol) === 'Despacho');
    $esNacionales = ($esDespacho && $tipoDespacho === 'Nacionales');

    if ($esNacionales) {
        // Se filtran únicamente los permisos de MÓDULO (los que dibujan un botón en el menú).
        // Los demás —productos_ver_posicion, notificaciones_vencimiento— no son pantallas sino
        // detalles dentro de una, y quitarlos rompería las pantallas que sí debe ver.
        $permisos = array_values(array_filter($permisos, function ($permiso) {
            return strpos($permiso, 'modulo_') !== 0
                || in_array($permiso, MODULOS_DESPACHO_NACIONALES, true);
        }));
    }

    $_SESSION['permisos'] = $permisos;
    // Se guarda resuelto y no se recalcula después: la misma respuesta decide los permisos
    // y la forma de las pantallas de Despacho (ver esDespachoNacionales()).
    $_SESSION['despacho_nacionales'] = $esNacionales;
    // El tipo EFECTIVO manda en la separación de datos: solo vale si el rol es Despacho, así un
    // tipo_despacho colgado en un usuario de otro rol no le esconde información que sí le toca.
    $_SESSION['tipo_despacho'] = ($esDespacho && in_array($tipoDespacho, ['Nacionales', 'Locales'], true))
        ? $tipoDespacho : null;
}

// Nacionales no trabaja con placas: cualquier camión del tipo contratado puede llegar, así que
// su flota es un catálogo de TIPOS y la placa del día se escribe a mano al programar. Locales
// sí tiene flota propia con placas fijas. Lo usan modal_vehiculos.php y modal_transporte.php.
function esDespachoNacionales(): bool {
    return !empty($_SESSION['despacho_nacionales']);
}

function tienePermiso(string $nombrePermiso): bool {
    return in_array($nombrePermiso, $_SESSION['permisos'] ?? [], true);
}

// Patrón repetido en cada controlador: si falta el permiso, redirige con error=acceso_denegado
// y corta la ejecución. Centraliza lo que antes era un if/header/exit copiado a mano.
function requierePermiso(string $nombrePermiso, string $redirectUrl) {
    if (!tienePermiso($nombrePermiso)) {
        header("Location: " . $redirectUrl . (str_contains($redirectUrl, '?') ? '&' : '?') . "error=acceso_denegado");
        exit();
    }
}
?>
