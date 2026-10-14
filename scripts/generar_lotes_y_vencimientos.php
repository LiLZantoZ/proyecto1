<?php
// scripts/generar_lotes_y_vencimientos.php
//
// Le pone lote, fecha de vencimiento y estado a las estibas que entraron por el conteo físico
// (scripts/importar_conteo_inventario.php), que llegaron sin ninguno de los tres porque el Excel
// del conteo no los trae.
//
// ESTO INVENTA DATOS. No sale de ningún documento: reparte lotes y vencimientos verosímiles sobre
// las estibas ya cargadas, en la proporción pedida, para poder ver y probar el sistema con la
// bodega llena. Cuando lleguen los lotes reales, hay que volver a cargarlos encima.
//
// CÓMO SE REPARTE (pedido del usuario):
//   50%  Disponible, vence en más de 90 días
//   20%  Disponible, vence entre 31 y 90 días
//   10%  Bloqueado
//   10%  En Control De Calidad
//   10%  Defectuoso
//
// A los tres estados no se les pidió rango de vencimiento, así que se les da uno amplio (20 a 600
// días): lo que tiene que distinguirlos es el estado, no la fecha.
//
// EL LOTE SIGUE LA CONVENCIÓN REAL DE LA PLANTA, que el rótulo del Formato Conciliador sabe leer:
// el bloque numérico es [máquina NN][día juliano DDD][año AA], leído desde el final — "1113726"
// es máquina 11, día juliano 137, año 2026 (ver calcularDiaJuliano() en
// modules/formato_conciliador/layouts/scripts_formato_conciliador.js).
//
// Por eso el lote NO se sortea suelto: primero se elige la fecha de FABRICACIÓN, y el lote se
// deriva de ella. Así el Día Juliano que imprime el rótulo cae en una fecha real, siempre anterior
// al vencimiento de esa misma estiba. Un lote al azar daría un rótulo que se contradice solo.
//
// LOS LOTES SE COMPARTEN, como en la bodega de verdad: varias estibas del mismo producto que
// salieron de la misma corrida llevan el mismo lote. Se arman unas pocas corridas por SKU en vez
// de 4.117 lotes distintos, que no existiría en ninguna planta.
//
// SIMULA POR DEFECTO:
//   php scripts/generar_lotes_y_vencimientos.php
//   php scripts/generar_lotes_y_vencimientos.php --aplicar

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script se corre desde la línea de comandos.\n");
}

require_once __DIR__ . '/../config/config.php';

$aplicar = in_array('--aplicar', $argv, true);

// Semilla fija: dos corridas seguidas reparten igual. Si hiciera falta otra repartición, se cambia
// acá a propósito en vez de que cambie sola entre una corrida y la siguiente.
mt_srand(20261014);

const ORIGEN_CONTEO = 'conteo_inventario';

// nombre => [porcentaje, estado, díasMínimos, díasMáximos]
$REPARTO = [
    'vence en más de 90 días' => [50, 'Disponible',            91, 730],
    'vence entre 31 y 90'     => [20, 'Disponible',            31,  90],
    'bloqueado'               => [10, 'Bloqueado',             20, 600],
    'en control de calidad'   => [10, 'En Control De Calidad', 20, 600],
    'defectuoso'              => [10, 'Defectuoso',            20, 600],
];

echo $aplicar ? "=== APLICANDO ===\n\n" : "=== SIMULACIÓN (agregá --aplicar para escribir) ===\n\n";

// =================================================================================================
// 1. Las estibas a las que hay que ponerles los datos
// =================================================================================================
// Solo las del conteo. Las otras (cargadas a mano antes) ya tienen su lote real y no se tocan.

$estibas = $pdo->query(
    "SELECT d.id AS id_detalle, d.id_producto, d.sku_producto
       FROM detalle_posiciones d
       JOIN productos p ON p.id = d.id_producto
      WHERE p.origen = " . $pdo->quote(ORIGEN_CONTEO) . "
      ORDER BY d.id"
)->fetchAll(PDO::FETCH_ASSOC);

$total = count($estibas);
if ($total === 0) {
    exit("No hay estibas del conteo a las que ponerles lote. ¿Se corrió importar_conteo_inventario.php?\n");
}
printf("Estibas del conteo: %d\n\n", $total);

// =================================================================================================
// 2. Repartir en los cinco grupos
// =================================================================================================
// Se baraja primero para que los grupos no queden pegados a un pasillo o a un SKU: si se repartiera
// en el orden de carga, los "defectuosos" caerían todos juntos en el último pasillo.

shuffle($estibas);

$grupos = [];
$asignadas = 0;
$nombres = array_keys($REPARTO);
foreach ($nombres as $i => $nombre) {
    // El último grupo se lleva el resto, para que la suma dé exacto y no se pierda ninguna fila
    // por el redondeo de los porcentajes.
    $cuantas = ($i === count($nombres) - 1)
        ? $total - $asignadas
        : (int) floor($total * $REPARTO[$nombre][0] / 100);
    $grupos[$nombre] = array_slice($estibas, $asignadas, $cuantas);
    $asignadas += $cuantas;
}

foreach ($grupos as $nombre => $filas) {
    printf("  %-24s %5d  (%5.2f%%)  estado: %s\n", $nombre, count($filas),
        count($filas) * 100 / $total, $REPARTO[$nombre][1]);
}

// =================================================================================================
// 3. Armar las corridas de producción (un lote compartido por varias estibas)
// =================================================================================================

// Lote a partir de la fecha de fabricación: [máquina NN][día juliano DDD][año AA].
// Una de cada cinco lleva el prefijo "T<turno> L ", que también aparece en los lotes reales.
function armarLote(DateTimeImmutable $fabricacion) {
    $maquina = str_pad((string) mt_rand(1, 14), 2, '0', STR_PAD_LEFT);
    $juliano = str_pad($fabricacion->format('z') + 1, 3, '0', STR_PAD_LEFT);  // 'z' cuenta desde 0
    $anio    = $fabricacion->format('y');
    $numero  = $maquina . $juliano . $anio;

    return mt_rand(1, 5) === 1 ? ('T' . mt_rand(1, 3) . ' L ' . $numero) : $numero;
}

// Lee el lote de vuelta con la MISMA regla que el rótulo del Conciliador (últimos 5 dígitos =
// día juliano + año). Está acá para poder comprobar en la salida que lo que se generó se vuelve a
// leer como la fecha de fabricación que se quería: si las dos mitades se desincronizaran, el
// rótulo impreso diría una fecha y el lote otra, y eso solo se vería ya pegado a la estiba.
function diaJulianoDelLote($lote) {
    $digitos = preg_replace('/\D/', '', substr($lote, strrpos(strtoupper($lote), 'L') !== false
        ? strrpos(strtoupper($lote), 'L') + 1 : 0));
    if (strlen($digitos) < 5) return '??';
    $bloque = substr($digitos, -5);
    $dia  = (int) substr($bloque, 0, 3);
    $anio = 2000 + (int) substr($bloque, 3, 2);
    if ($dia < 1 || $dia > 366) return '??';

    // El día juliano se cuenta desde el 1 de enero, que es el día 1 — de ahí el -1.
    return (new DateTimeImmutable("{$anio}-01-01"))->modify('+' . ($dia - 1) . ' days')->format('Y-m-d');
}

$hoy = new DateTimeImmutable('today');

// Una "corrida" = un lote, su fabricación y su vencimiento. Se calcula al revés de como pasa en la
// planta porque acá el dato que manda es el vencimiento (es lo que define el grupo):
//   · se elige en cuántos días vence, dentro del rango del grupo;
//   · se elige hace cuántos días se fabricó (1 a 365, siempre en el pasado);
//   · la vida útil queda siendo la suma de los dos, que es lo que hace que el lote y el
//     vencimiento cuenten la misma historia.
// $usados se pasa por referencia para que ninguna corrida repita el lote de otra.
//
// HACE FALTA, no es exceso de cuidado: el código tiene máquina (14) × día juliano (365) × año (2),
// o sea unas 10.000 combinaciones, y acá se sortean más de 800. Por la paradoja del cumpleaños eso
// da unas 30 repeticiones — y se vieron las 32 en la primera corrida. Un lote repetido con OTRO
// vencimiento es un dato que se contradice solo: el rótulo deriva la fabricación del lote, y el
// Formato Conciliador empareja por SKU + lote + vencimiento.
function nuevaCorrida(DateTimeImmutable $hoy, $diasMin, $diasMax, array &$usados) {
    $diasParaVencer = mt_rand($diasMin, $diasMax);
    $vencimiento = $hoy->modify("+{$diasParaVencer} days");

    // Se reintenta con otra fabricación (y por lo tanto otro día juliano y otra máquina) hasta dar
    // con un código libre. Con 10.000 combinaciones y 800 lotes, salir en pocos intentos es lo
    // normal; el tope evita un bucle infinito si alguna vez se pidieran muchísimos más lotes.
    for ($intento = 0; $intento < 200; $intento++) {
        $fabricacion = $hoy->modify('-' . mt_rand(1, 365) . ' days');
        $lote = armarLote($fabricacion);
        if (!isset($usados[$lote])) {
            $usados[$lote] = true;
            return ['lote' => $lote, 'vencimiento' => $vencimiento->format('Y-m-d')];
        }
    }

    throw new RuntimeException('No se encontró un código de lote libre: hay demasiadas corridas '
        . 'para las combinaciones que permite el formato [máquina][día juliano][año].');
}

// Cuántas estibas comparten lote. Entre 4 y 12: suficiente para que se repitan como en la bodega
// real, sin que un lote solo cubra medio pasillo.
const ESTIBAS_POR_CORRIDA_MIN = 4;
const ESTIBAS_POR_CORRIDA_MAX = 12;

$plan = [];          // id_detalle => [id_producto, lote, vencimiento, estado]
$corridasPorSku = [];

// El registro de códigos ya usados arranca con los lotes que YA están en la base, no vacío. Si
// arrancara vacío, un lote generado podría chocar con uno real —pasó: el generado para el SKU
// 31970 cayó en el 0823026 de una estiba cargada a mano— y ese código pasaría a tener dos
// vencimientos distintos según a qué estiba se le pregunte.
$lotesDistintos = [];
foreach ($pdo->query("SELECT DISTINCT lote FROM detalle_posiciones WHERE lote IS NOT NULL AND lote <> ''") as $f) {
    $lotesDistintos[$f['lote']] = true;
}
foreach ($pdo->query("SELECT DISTINCT lote FROM productos WHERE lote IS NOT NULL AND lote <> ''") as $f) {
    $lotesDistintos[$f['lote']] = true;
}
$lotesPrevios = count($lotesDistintos);
printf("Lotes ya existentes que no se van a repetir: %d\n", $lotesPrevios);

foreach ($grupos as $nombre => $filas) {
    [, $estado, $diasMin, $diasMax] = $REPARTO[$nombre];

    // Agrupadas por SKU: un lote pertenece a un producto, no se puede compartir entre SKUs.
    $porSku = [];
    foreach ($filas as $fila) $porSku[$fila['sku_producto']][] = $fila;

    foreach ($porSku as $sku => $deEsteSku) {
        $corrida = null;
        $quedan = 0;

        foreach ($deEsteSku as $fila) {
            if ($quedan === 0) {
                $corrida = nuevaCorrida($hoy, $diasMin, $diasMax, $lotesDistintos);
                $quedan = mt_rand(ESTIBAS_POR_CORRIDA_MIN, ESTIBAS_POR_CORRIDA_MAX);
                $corridasPorSku[$sku] = ($corridasPorSku[$sku] ?? 0) + 1;
            }
            $quedan--;

            $plan[$fila['id_detalle']] = [
                'id_producto'  => $fila['id_producto'],
                'lote'         => $corrida['lote'],
                'vencimiento'  => $corrida['vencimiento'],
                'estado'       => $estado,
            ];
        }
    }
}

// Se descuentan los que ya existían: el registro arranca cargado con ellos para no repetirlos.
$lotesNuevos = count($lotesDistintos) - $lotesPrevios;
printf("\nLotes nuevos generados: %d  (%.1f estibas por lote en promedio)\n",
    $lotesNuevos, $total / max(1, $lotesNuevos));

// Muestra salteada, no las primeras ocho: el plan está agrupado por SKU, así que las primeras
// comparten lote entre sí y no mostrarían nada de la variedad.
echo "\nMuestra:\n";
$paso = max(1, intdiv(count($plan), 10));
$i = 0;
foreach ($plan as $d) {
    if ($i++ % $paso !== 0) continue;
    $vence = new DateTimeImmutable($d['vencimiento']);
    printf("  lote %-14s fabricado %s  vence %s (en %3d días)  %s\n",
        $d['lote'], diaJulianoDelLote($d['lote']), $d['vencimiento'], $hoy->diff($vence)->days, $d['estado']);
}

if (!$aplicar) {
    echo "\n--- fin de la simulación: no se escribió nada ---\n";
    exit(0);
}

// =================================================================================================
// 4. Escribir
// =================================================================================================
// El lote y el vencimiento van en las DOS tablas a propósito. No es duplicación por descuido: la
// tarjeta de la posición los lee de `detalle_posiciones` y Administrar Productos de `productos`,
// y el proyecto ya los mantiene iguales en los dos lados (ver actualizarProducto()). Si se
// escribieran en una sola, las dos pantallas dirían cosas distintas del mismo producto.

$pdo->beginTransaction();
try {
    $actProducto = $pdo->prepare(
        "UPDATE productos SET lote = :lote, fecha_vencimiento = :vence, estado = :estado WHERE id = :id"
    );
    $actDetalle = $pdo->prepare(
        "UPDATE detalle_posiciones SET lote = :lote, fecha_vencimiento = :vence WHERE id = :id"
    );

    $n = 0;
    foreach ($plan as $idDetalle => $d) {
        $actProducto->execute([
            ':lote'   => $d['lote'],
            ':vence'  => $d['vencimiento'],
            ':estado' => $d['estado'],
            ':id'     => $d['id_producto'],
        ]);
        $actDetalle->execute([
            ':lote'  => $d['lote'],
            ':vence' => $d['vencimiento'],
            ':id'    => $idDetalle,
        ]);
        $n++;
    }

    $pdo->commit();
    printf("\n--- hecho: %d estibas con lote, vencimiento y estado ---\n", $n);

} catch (Throwable $e) {
    $pdo->rollBack();
    echo "\nNO SE ESCRIBIÓ NADA. La base quedó como estaba.\n";
    echo "Motivo: " . $e->getMessage() . "\n";
    exit(1);
}
