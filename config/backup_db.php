<?php
// config/backup_db.php
// Genera un volcado (.sql) completo de la base de datos usando PDO en vez de mysqldump/shell_exec,
// para que funcione igual en XAMPP local y en cualquier hosting de producción (algunos deshabilitan
// el shell por seguridad). Se usa tanto desde el botón manual como desde scripts/cron_backup.php.

const BACKUP_RETENCION_DIAS = 30;

// Genera el archivo .sql en backups/ y devuelve la ruta absoluta al archivo creado
function generarBackupBD($pdo) {
    $dirBackups = __DIR__ . '/../backups/';
    if (!is_dir($dirBackups)) {
        mkdir($dirBackups, 0755, true);
    }

    $nombreArchivo = 'backup_' . date('Y-m-d_His') . '.sql';
    $rutaArchivo = $dirBackups . $nombreArchivo;

    $sql = "-- Backup de proyecto_bogeda generado el " . date('Y-m-d H:i:s') . "\n";
    $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    $tablas = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tablas as $tabla) {
        $tablaEscapada = "`" . str_replace("`", "``", $tabla) . "`";

        // Estructura
        $crear = $pdo->query("SHOW CREATE TABLE {$tablaEscapada}")->fetch(PDO::FETCH_ASSOC);
        $sql .= "-- Estructura de {$tabla}\n";
        $sql .= "DROP TABLE IF EXISTS {$tablaEscapada};\n";
        $sql .= $crear['Create Table'] . ";\n\n";

        // Datos
        $stmt = $pdo->query("SELECT * FROM {$tablaEscapada}");
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($filas)) {
            $columnas = array_keys($filas[0]);
            $columnasSql = implode(', ', array_map(fn($c) => "`{$c}`", $columnas));

            $sql .= "-- Datos de {$tabla}\n";
            foreach ($filas as $fila) {
                $valores = array_map(function ($valor) use ($pdo) {
                    return $valor === null ? 'NULL' : $pdo->quote($valor);
                }, array_values($fila));
                $sql .= "INSERT INTO {$tablaEscapada} ({$columnasSql}) VALUES (" . implode(', ', $valores) . ");\n";
            }
            $sql .= "\n";
        }
    }

    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

    file_put_contents($rutaArchivo, $sql);

    rotarBackupsAntiguos($dirBackups);

    return $rutaArchivo;
}

// Borra backups con más de BACKUP_RETENCION_DIAS días de antigüedad
function rotarBackupsAntiguos($dirBackups) {
    $limite = time() - (BACKUP_RETENCION_DIAS * 86400);
    foreach (glob($dirBackups . 'backup_*.sql') as $archivo) {
        if (filemtime($archivo) < $limite) {
            unlink($archivo);
        }
    }
}
?>
