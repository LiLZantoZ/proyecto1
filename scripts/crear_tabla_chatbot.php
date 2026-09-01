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

// Consumo del chatbot, para poder frenar antes de pasarse del presupuesto.
//
// Con Gemini no hacía falta: el plan gratuito cortaba solo al agotarse el cupo diario. Con
// Anthropic se paga por uso y NADIE corta — si algo deja al bot en un bucle, sigue gastando.
// Por eso el proveedor anota cada llamada acá y consulta el acumulado ANTES de la siguiente.
//
// El costo se guarda ya calculado y no se deduce después de los tokens: los precios de los
// modelos cambian, y recalcular el histórico con la tarifa de hoy daría un número que nunca se
// pagó. Cada fila conserva lo que costó cuando se hizo.
$sqlUso = "
    CREATE TABLE IF NOT EXISTS chatbot_uso (
        id              INT           NOT NULL AUTO_INCREMENT,
        id_usuario      INT           DEFAULT NULL,
        modelo          VARCHAR(60)   NOT NULL,
        tokens_entrada  INT           NOT NULL DEFAULT 0,
        tokens_salida   INT           NOT NULL DEFAULT 0,
        costo_usd       DECIMAL(12,6) NOT NULL DEFAULT 0,
        fecha           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

try {
    $pdo->exec($sql);
    $pdo->exec($sqlUso);
    echo "Tablas chatbot_mensajes y chatbot_uso creadas (o ya existían).\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
