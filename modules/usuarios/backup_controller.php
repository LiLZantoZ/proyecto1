<?php
// modules/usuarios/backup_controller.php
// Genera un backup de la base de datos al momento y lo entrega como descarga directa.
// Exclusivo de quien tenga modulo_usuarios — hoy, solo el rol Administrador (6). No se lista
// porque no vive dentro de controller_usuarios.php, es un endpoint aparte.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../../config/backup_db.php';

requierePermiso('modulo_usuarios', BASE_URL . '/public/login.php');

validarCSRF();

$rutaArchivo = generarBackupBD($pdo);

header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . basename($rutaArchivo) . '"');
header('Content-Length: ' . filesize($rutaArchivo));
readfile($rutaArchivo);
exit();
?>
