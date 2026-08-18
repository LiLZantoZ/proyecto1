<?php
// config/permisos.php
// Control de acceso basado en las tablas `permisos`/`rolespermisos` (antes sin usar —
// cada controlador comparaba $_SESSION['usuario_rol'] contra enteros a mano, duplicado
// en cada archivo). Los permisos del rol se cargan UNA vez en el login y quedan cacheados
// en sesión: tienePermiso() es una simple lectura en memoria, sin ir a la BD en cada request.
//
// Trade-off aceptado: si se edita rolespermisos en caliente, un usuario ya logueado no ve
// el cambio hasta volver a iniciar sesión. Es el trade-off estándar de cachear en sesión.

// Se llama una sola vez, justo después de fijar $_SESSION['usuario_rol'] en el login.
function cargarPermisosEnSesion($pdo, $idRol) {
    $stmt = $pdo->prepare(
        "SELECT p.nombre_permiso
         FROM rolespermisos rp
         JOIN permisos p ON rp.id_permiso = p.id_permiso
         WHERE rp.id_rol = :id_rol"
    );
    $stmt->execute([':id_rol' => $idRol]);
    $_SESSION['permisos'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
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
