<?php
// scripts/crear_tabla_chatbot.php
// Crea la tabla del chatbot.
// Idempotente: se puede correr varias veces.
//   C:\xampp\php\php.exe scripts\crear_tabla_chatbot.php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

$sql = "
    CREATE TABLE IF NOT EXISTS chatbot_mensajes (
        id_mensaje    INT          NOT NULL AUTO_INCREMENT,
        id_usuario    INT          NOT NULL,
        rol           ENUM('user','assistant') NOT NULL,
        mensaje       TEXT         NOT NULL,
        fecha         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_mensaje),
        KEY idx_usuario_fecha (id_usuario, fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

try {
    $pdo->exec($sql);
    echo "Tabla chatbot_mensajes creada (o ya existía).\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
