<?php
// scripts/cron_backup.php
// Script standalone para generar un backup de la base de datos sin intervención humana.
// NO se accede por navegador (la carpeta scripts/ está bloqueada por .htaccess); se ejecuta
// directamente con el binario de PHP desde una tarea programada del sistema operativo.
//
// Cómo programarlo:
//
// --- XAMPP / Windows (entorno local actual) ---
// Crear una tarea diaria con el Programador de Tareas de Windows, por ejemplo desde una
// consola con permisos de administrador:
//   schtasks /create /tn "BackupBogeda" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\proyecto_bogeda\scripts\cron_backup.php" /sc daily /st 03:00
//
// --- Servidor de producción (probablemente Linux) ---
// Agregar esta línea con `crontab -e` para correr todos los días a las 3:00 AM:
//   0 3 * * * php /ruta/al/proyecto/scripts/cron_backup.php >> /ruta/al/proyecto/logs/backup.log 2>&1
//
// En ambos casos, ajustar la ruta al proyecto según donde quede instalado.

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/backup_db.php';

try {
    $rutaArchivo = generarBackupBD($pdo);
    echo "Backup generado correctamente: {$rutaArchivo}" . PHP_EOL;
} catch (Exception $e) {
    error_log("Error en cron_backup.php: " . $e->getMessage());
    fwrite(STDERR, "Error al generar el backup: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
?>
