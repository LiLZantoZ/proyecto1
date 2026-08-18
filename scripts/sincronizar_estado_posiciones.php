<?php
// scripts/sincronizar_estado_posiciones.php
// Repara la columna `estado` de posiciones y posiciones_tienda, que hasta ahora solo se escribía
// al crear/editar la posición a mano y nunca al agregar o quitar una estiba. El resultado eran
// posiciones con producto encima que seguían diciendo 'Disponible': la UI de tarjetas no lo
// mostraba (se guía por skus_asignados), pero el Excel de "Exportar" sí las reportaba como libres.
//
// Desde esta misma pasada, model_posiciones.php y model_tienda.php llaman a sincronizarEstado()
// en cada alta/baja/edición de estiba, así que este script es solo para el arrastre histórico.
// Es idempotente: correrlo de nuevo no cambia nada si ya está todo sincronizado (útil también
// después de subir la base a producción).
//
// NO se accede por navegador (scripts/ está bloqueada por .htaccess); se ejecuta con el binario de PHP:
//   C:\xampp\php\php.exe scripts\sincronizar_estado_posiciones.php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

/**
 * @return array{ocupadas:int, liberadas:int} filas corregidas en cada sentido
 */
function sincronizarTabla(PDO $pdo, string $tablaPosiciones, string $tablaDetalle): array {
    $existeDetalle = "EXISTS (SELECT 1 FROM {$tablaDetalle} d WHERE d.id_posicion = p.id_posicion)";

    // Marcadas 'Disponible' pero con estiba encima
    $stmt = $pdo->prepare(
        "UPDATE {$tablaPosiciones} p SET p.estado = 'Ocupado'
         WHERE {$existeDetalle} AND (p.estado <> 'Ocupado' OR p.estado IS NULL)"
    );
    $stmt->execute();
    $ocupadas = $stmt->rowCount();

    // Marcadas 'Ocupado' pero sin ninguna estiba
    $stmt = $pdo->prepare(
        "UPDATE {$tablaPosiciones} p SET p.estado = 'Disponible'
         WHERE NOT {$existeDetalle} AND (p.estado <> 'Disponible' OR p.estado IS NULL)"
    );
    $stmt->execute();
    $liberadas = $stmt->rowCount();

    return ['ocupadas' => $ocupadas, 'liberadas' => $liberadas];
}

try {
    $tablas = [
        'Bodega' => ['posiciones', 'detalle_posiciones'],
        'Tienda' => ['posiciones_tienda', 'detalle_posiciones_tienda'],
    ];

    foreach ($tablas as $etiqueta => $par) {
        list($tablaPosiciones, $tablaDetalle) = $par;
        $resumen = sincronizarTabla($pdo, $tablaPosiciones, $tablaDetalle);
        echo "{$etiqueta} ({$tablaPosiciones}): "
           . "{$resumen['ocupadas']} pasaron a 'Ocupado', "
           . "{$resumen['liberadas']} pasaron a 'Disponible'.\n";
    }

    echo "Listo.\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Error al sincronizar estados: " . $e->getMessage() . "\n");
    exit(1);
}
