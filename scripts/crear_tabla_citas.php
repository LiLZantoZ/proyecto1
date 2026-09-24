<?php
// scripts/crear_tabla_citas.php
// Crea la tabla del módulo de Citas (agendamiento de cargue y descargue).
//
// Es IDEMPOTENTE: se puede correr las veces que haga falta, tanto en una base nueva como en
// una que ya está andando. Lo llama crear_esquema_completo.php y también se puede correr suelto:
//
//   php scripts/crear_tabla_citas.php
//
// LA REGLA "UNA CITA POR FRANJA" LA IMPONE LA BASE, NO EL CÓDIGO.
//
// Comprobar en PHP si la franja está libre y después insertar deja una ventana entre las dos
// cosas: si dos proveedores confirman en el mismo instante, los dos ven la franja libre y los
// dos insertan. Con un solo usuario no pasa nunca; con gente agendando desde internet, sí.
//
// Por eso va un índice único. El detalle está en la columna `activo`:
//
//   · Una cita vigente (Pendiente o Confirmada) lleva activo = 1. Dos filas con la misma
//     fecha, hora y activo = 1 chocan contra el índice y la segunda es rechazada por MySQL.
//   · Una cita Rechazada o Cancelada lleva activo = NULL, y MySQL considera DISTINTOS todos
//     los NULL: así una franja liberada vuelve a estar disponible y el historial se conserva.
//
// Se eligió esto y no una columna generada porque funciona igual en cualquier versión de
// MySQL y MariaDB, sin depender de que el servidor las soporte.

if (php_sapi_name() !== 'cli' && !defined('EJECUTADO_DESDE_INSTALADOR')) {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

$sql = "
CREATE TABLE IF NOT EXISTS citas (
    id_cita INT(11) NOT NULL AUTO_INCREMENT,

    -- Código corto que se le muestra al proveedor al terminar, para que pueda referirse a su
    -- cita por teléfono sin tener que deletrear nada largo.
    codigo VARCHAR(12) NOT NULL,

    fecha DATE NOT NULL,
    hora TIME NOT NULL,

    -- 1 mientras la cita ocupa la franja; NULL cuando se rechaza o se cancela (ver arriba).
    activo TINYINT(1) DEFAULT 1,

    tipo ENUM('Cargar','Descargar') NOT NULL,
    producto VARCHAR(255) NOT NULL,

    nombre_solicitante VARCHAR(150) NOT NULL,
    empresa VARCHAR(150) NOT NULL,
    telefono VARCHAR(30) NOT NULL,
    placa VARCHAR(15) DEFAULT NULL,
    observaciones TEXT DEFAULT NULL,

    estado ENUM('Pendiente','Confirmada','Rechazada','Cancelada') NOT NULL DEFAULT 'Pendiente',

    -- Queda registrado desde qué dirección se pidió: si alguien llena la agenda de citas
    -- falsas, es lo único que permite reconstruir qué pasó.
    ip_solicitante VARCHAR(45) DEFAULT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Quién de la bodega la confirmó o la rechazó, cuándo y por qué
    id_usuario_gestion INT(11) DEFAULT NULL,
    fecha_gestion DATETIME DEFAULT NULL,
    motivo_gestion VARCHAR(255) DEFAULT NULL,

    PRIMARY KEY (id_cita),
    UNIQUE KEY uk_codigo (codigo),
    UNIQUE KEY uk_franja_ocupada (fecha, hora, activo),
    KEY idx_fecha (fecha),
    KEY idx_estado (estado),
    CONSTRAINT citas_ibfk_1 FOREIGN KEY (id_usuario_gestion) REFERENCES usuarios (id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
";

try {
    $pdo->exec($sql);
    echo "citas     tabla lista\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Error al crear la tabla citas: " . $e->getMessage() . "\n");
    exit(1);
}

// Permiso del módulo y roles que lo tienen. Se hace acá y no solo en el instalador para que
// una instalación que ya existe quede completa corriendo este único script.
try {
    $pdo->prepare(
        "INSERT INTO permisos (nombre_permiso, descripcion) VALUES (:n, :d)
         ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion)"
    )->execute([
        ':n' => 'modulo_citas',
        ':d' => 'Agenda de citas de cargue y descargue: ver, confirmar y rechazar',
    ]);

    $idPermiso = (int) $pdo->query("SELECT id_permiso FROM permisos WHERE nombre_permiso = 'modulo_citas'")->fetchColumn();

    // Administrador (1) y Despacho (4): son los que reciben los vehículos.
    $asignar = $pdo->prepare(
        "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso) VALUES (:rol, :permiso)"
    );
    foreach ([1, 4] as $idRol) {
        $asignar->execute([':rol' => $idRol, ':permiso' => $idPermiso]);
    }
    echo "citas     permiso modulo_citas asignado a Administrador y Despacho\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Error al registrar el permiso del módulo: " . $e->getMessage() . "\n");
    exit(1);
}
