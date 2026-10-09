<?php
// scripts/lote_opcional_en_productos.php
//
// Deja `productos.lote` como NULL permitido.
//
// EL PROBLEMA QUE ARREGLA. Agregar un producto sin escribir el lote fallaba con "Error al
// procesar la solicitud en la base de datos", que no decía nada. Detrás había un
// 1048 Column 'lote' cannot be null.
//
// La columna estaba en NOT NULL, pero TODO el código la trata como opcional:
//
//   · el formulario de Agregar y el de Editar no le ponen `required`;
//   · controller_productos.php la lee con trim($_POST['lote'] ?? '') y no la valida;
//   · describirProducto() escribe el lote en la trazabilidad solo `if (!empty($lote))`,
//     o sea que contempla que no haya;
//   · crearProducto() y actualizarProducto() convierten la cadena vacía en null a propósito,
//     igual que hacen con fecha_vencimiento, que sí es nullable.
//
// Cinco lugares escritos para que el lote pueda faltar, contra una definición de columna que
// lo impedía. El que estaba de más era el NOT NULL, y quedó así desde el esquema original.
//
// Tiene sentido de negocio: un producto puede entrar al catálogo antes de que exista su lote
// —en control de calidad o bloqueado, esperando información— y hasta ahora eso no se podía
// registrar de ninguna manera.
//
// Se puede correr las veces que haga falta: si la columna ya acepta nulos, no hace nada.

require_once __DIR__ . '/../config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script se corre desde la línea de comandos.\n");
}

$columna = $pdo->query("SHOW COLUMNS FROM productos LIKE 'lote'")->fetch(PDO::FETCH_ASSOC);

if (!$columna) {
    exit("No existe la columna productos.lote. Nada que hacer.\n");
}

if ($columna['Null'] === 'YES') {
    echo "productos.lote ya acepta nulos. Nada que cambiar.\n";
    exit;
}

$pdo->exec("ALTER TABLE productos MODIFY `lote` varchar(255) DEFAULT NULL");

$ahora = $pdo->query("SHOW COLUMNS FROM productos LIKE 'lote'")->fetch(PDO::FETCH_ASSOC);
echo "productos.lote: NOT NULL -> acepta nulos ({$ahora['Null']})\n";
echo "Ya se puede guardar un producto sin lote.\n";
