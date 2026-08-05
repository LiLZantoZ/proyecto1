<?php
// config/csrf.php
// Protección CSRF: un token único por sesión que debe viajar en cada formulario/enlace
// que modifique datos. Si no llega o no coincide con el de la sesión, se rechaza la petición.

function generarTokenCSRF() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Imprime el campo oculto listo para pegar dentro de un <form method="POST">...</form>
function campoCSRF() {
    $token = generarTokenCSRF();
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

// Valida el token recibido (POST o, para enlaces de eliminar, GET) contra el de la sesión.
// Si no coincide, corta la ejecución con 403 en vez de dejar continuar la acción.
function validarCSRF() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $tokenRecibido = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    $tokenSesion = $_SESSION['csrf_token'] ?? '';

    if (empty($tokenSesion) || empty($tokenRecibido) || !hash_equals($tokenSesion, $tokenRecibido)) {
        http_response_code(403);
        die('Solicitud rechazada: el token de seguridad no es válido o expiró. Vuelve a cargar la página e inténtalo de nuevo.');
    }
}
?>
