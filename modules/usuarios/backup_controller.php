<?php
// modules/usuarios/backup_controller.php
// Genera un backup de la base de datos al momento y lo entrega como descarga directa.
// Exclusivo del rol Administrador (id_rol=1) — no se lista en accionesRestringidasElevador
// porque no vive dentro de controller_usuarios.php, es un endpoint aparte.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/backup_db.php';

if (($_SESSION['usuario_rol'] ?? null) != 1) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

validarCSRF();

$rutaArchivo = generarBackupBD($pdo);

header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . basename($rutaArchivo) . '"');
header('Content-Length: ' . filesize($rutaArchivo));
readfile($rutaArchivo);
exit();
?>
