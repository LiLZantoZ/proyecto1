<?php
// config/backup_db.php
// Genera un volcado (.sql) completo de la base de datos usando PDO en vez de mysqldump/shell_exec,
// para que funcione igual en XAMPP local y en cualquier hosting de producción (algunos deshabilitan
// el shell por seguridad). Se usa tanto desde el botón manual como desde scripts/cron_backup.php.

const BACKUP_RETENCION_DIAS = 30;

// Cuántas filas entran en cada INSERT del volcado. Un INSERT por fila hace un archivo enorme y
// una restauración lentísima (una ida y vuelta al servidor por fila); agruparlas de a 200 achica
// el archivo y acelera muchísimo el restore, sin que ninguna sentencia llegue a ser tan larga
// como para chocar contra max_allowed_packet.
const BACKUP_FILAS_POR_INSERT = 200;

// Genera el archivo .sql en backups/ y devuelve la ruta absoluta al archivo creado.
//
// SE ESCRIBE A MEDIDA QUE SE LEE, y esa es la parte importante.
//
// La primera versión hacía fetchAll() de cada tabla y acumulaba TODO el volcado en una variable,
// escribiéndola al final con file_put_contents. Con una base de 10 MB no se notaba. Pero PHP
// necesita varias veces el tamaño de los datos para sostener ese arreglo más la cadena que va
// concatenando, así que a los pocos GB el respaldo se cae por falta de memoria — y se cae en
// silencio, de madrugada, en el cron: nadie se entera hasta el día que hace falta restaurar.
//
// Ahora las filas se leen de a una y se van escribiendo al archivo. El uso de memoria queda
// constante sin importar cuánto pese la base.
function generarBackupBD($pdo) {
    $dirBackups = __DIR__ . '/../backups/';
    if (!is_dir($dirBackups)) {
        mkdir($dirBackups, 0755, true);
    }

    $nombreArchivo = 'backup_' . date('Y-m-d_His') . '.sql';
    $rutaArchivo = $dirBackups . $nombreArchivo;

    $manejador = fopen($rutaArchivo, 'w');
    if ($manejador === false) {
        throw new RuntimeException("No se pudo crear el archivo de respaldo en {$rutaArchivo}");
    }

    try {
        fwrite($manejador, "-- Backup de proyecto_bogeda generado el " . date('Y-m-d H:i:s') . "\n");

        // SET NAMES utf8mb4 ES OBLIGATORIO, y su ausencia era un error grave.
        //
        // El archivo se escribe con los bytes UTF-8 que devuelve la base. Pero al restaurarlo, el
        // cliente de MySQL interpreta el archivo con SU codificación por defecto, que en muchas
        // instalaciones (XAMPP en Windows, entre otras) es latin1. Sin esta línea, cada acento y
        // cada eñe se vuelven a codificar y salen rotos: "Patiño" queda "PatiÃ±o", "Doña Guayaba"
        // queda "DoÃ±a Guayaba".
        //
        // No es teórico: los textos con mojibake que hay en la tabla `permisos` —"Confirmaci¾n",
        // "catßlogo", "posici¾n"— entraron por una restauración hecha así. Y el daño es de los
        // peores, porque el respaldo parece haber funcionado: las filas están todas, los conteos
        // cuadran, y lo único que cambió son las tildes de 6.647 nombres de clientes.
        //
        // Con esta línea el archivo se describe a sí mismo y restaura igual en cualquier cliente.
        fwrite($manejador, "SET NAMES utf8mb4;\n");
        fwrite($manejador, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        $tablas = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tablas as $tabla) {
            $tablaEscapada = "`" . str_replace("`", "``", $tabla) . "`";

            // Estructura
            $crear = $pdo->query("SHOW CREATE TABLE {$tablaEscapada}")->fetch(PDO::FETCH_ASSOC);
            fwrite($manejador, "-- Estructura de {$tabla}\n");
            fwrite($manejador, "DROP TABLE IF EXISTS {$tablaEscapada};\n");
            fwrite($manejador, $crear['Create Table'] . ";\n\n");

            escribirDatosDeTabla($pdo, $manejador, $tabla, $tablaEscapada);
        }

        fwrite($manejador, "SET FOREIGN_KEY_CHECKS=1;\n");
    } finally {
        fclose($manejador);
    }

    rotarBackupsAntiguos($dirBackups);

    return $rutaArchivo;
}

// Vuelca las filas de UNA tabla, leyéndolas de a una y escribiéndolas por lotes.
function escribirDatosDeTabla($pdo, $manejador, $tabla, $tablaEscapada) {
    // Consulta SIN BÚFER: sin esto el driver de MySQL se trae la tabla entera a memoria antes de
    // devolver la primera fila, y leer de a una no serviría de nada. Con el búfer apagado las
    // filas llegan a medida que se piden.
    //
    // La contra: mientras una consulta sin búfer está abierta no se puede lanzar otra por la
    // misma conexión. Por eso el SHOW CREATE TABLE de cada tabla se hace ANTES de llegar acá, y
    // el cursor se cierra antes de volver.
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

    try {
        $stmt = $pdo->query("SELECT * FROM {$tablaEscapada}");

        $columnasSql = null;
        $lote = [];
        $escritas = 0;

        while ($fila = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($columnasSql === null) {
                $columnasSql = implode(', ', array_map(fn($c) => "`{$c}`", array_keys($fila)));
                fwrite($manejador, "-- Datos de {$tabla}\n");
            }

            $valores = array_map(
                fn($valor) => $valor === null ? 'NULL' : $pdo->quote($valor),
                array_values($fila)
            );
            $lote[] = '(' . implode(', ', $valores) . ')';

            if (count($lote) >= BACKUP_FILAS_POR_INSERT) {
                fwrite($manejador, "INSERT INTO {$tablaEscapada} ({$columnasSql}) VALUES\n"
                                 . implode(",\n", $lote) . ";\n");
                $lote = [];
            }
            $escritas++;
        }

        // Lo que quedó del último lote incompleto
        if ($lote) {
            fwrite($manejador, "INSERT INTO {$tablaEscapada} ({$columnasSql}) VALUES\n"
                             . implode(",\n", $lote) . ";\n");
        }
        if ($escritas > 0) {
            fwrite($manejador, "\n");
        }

        $stmt->closeCursor();
    } finally {
        // Se restaura SIEMPRE, incluso si algo falló a mitad: dejar la conexión sin búfer
        // rompería cualquier consulta posterior de la misma petición.
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    }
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
