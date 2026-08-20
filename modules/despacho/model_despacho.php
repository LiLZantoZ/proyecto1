<?php
// modules/despacho/model_despacho.php
// Consultas del módulo Despacho.
//
// Idea central: la PROGRAMACIÓN no guarda peso, cajas, zona ni cliente. Los calcula en vivo
// desde despacho_corte cruzado con las maestras, igual que la hoja "Facturacion" del Excel
// (que es la que alimenta la dinámica de pre-programación). Así, corregir una línea del corte se
// refleja solo en la programación, sin recalcular nada a mano. En la tabla despacho_programacion
// se guarda ÚNICAMENTE lo que decide una persona: placa, consecutivo, observación y vehículo.

require_once __DIR__ . '/../../config/config.php';

// Fórmula de peso y cajas, verificada contra el Excel real (5 pedidos, coincide a 3 decimales):
//     cajas = cantidad / unidades_por_caja
//     peso  = cajas * peso_bruto_por_CAJA
//
// NO usar "cantidad * peso por pieza": en la maestra real 197 de 865 productos tienen el peso por
// caja distinto de (peso por pieza * unidades por caja) — se cargaron a mano y no cuadran entre
// sí — y las fórmulas del Excel usan siempre el peso por caja. Esta es la fuente autorizada.
function sqlPesoCajasDespacho() {
    return [
        'cajas' => "COALESCE(SUM(CASE WHEN cs.unidades_por_caja > 0
                                      THEN c.cantidad / cs.unidades_por_caja END), 0)",
        'peso'  => "COALESCE(SUM(CASE WHEN cs.unidades_por_caja > 0
                                      THEN (c.cantidad / cs.unidades_por_caja) * cs.peso_bruto_kg END), 0)",
    ];
}

// Un pedido = (referencia, parte). `parte` permite partir un pedido pesado en varios envíos sin
// perder su número original; vacío significa que no se dividió.
//
// $filtros admite: referencia, cliente, zona, placa, medio_pago, sin_placa (bool), pendientes (bool)
function obtenerPedidosDespacho($pdo, array $filtros = []) {
    $formula = sqlPesoCajasDespacho();

    $condiciones = [];
    $params = [];

    if (!empty($filtros['referencia'])) {
        $condiciones[] = "c.referencia LIKE :referencia";
        $params[':referencia'] = '%' . $filtros['referencia'] . '%';
    }
    if (!empty($filtros['cliente'])) {
        $condiciones[] = "(c.razon_social LIKE :cliente1 OR cl.nombre2 LIKE :cliente2 OR c.solicitante LIKE :cliente3)";
        $params[':cliente1'] = '%' . $filtros['cliente'] . '%';
        $params[':cliente2'] = '%' . $filtros['cliente'] . '%';
        $params[':cliente3'] = '%' . $filtros['cliente'] . '%';
    }
    if (!empty($filtros['zona'])) {
        $condiciones[] = "cl.denominacion LIKE :zona";
        $params[':zona'] = '%' . $filtros['zona'] . '%';
    }
    if (!empty($filtros['medio_pago'])) {
        $condiciones[] = "c.medio_pago = :medio_pago";
        $params[':medio_pago'] = $filtros['medio_pago'];
    }

    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

    // Los filtros que miran la programación van en HAVING porque dependen del LEFT JOIN agregado
    $having = [];
    if (!empty($filtros['sin_placa'])) {
        $having[] = "placa IS NULL OR placa = ''";
    }
    if (!empty($filtros['pendientes'])) {
        $having[] = "despachado = 0";
    }
    // Coincidencia exacta (no LIKE): para Formato A, que arma el detalle de UN vehículo concreto.
    if (!empty($filtros['placa'])) {
        $having[] = "placa = :fplaca";
        $params[':fplaca'] = $filtros['placa'];
    }
    $havingSql = $having ? ('HAVING ' . implode(' AND ', $having)) : '';

    $sql = "SELECT
                c.referencia,
                c.parte,
                MAX(cl.denominacion)              AS zona,
                MAX(c.asesor_comercial)           AS vendedor,
                MAX(c.medio_pago)                 AS medio_pago,
                MAX(c.fecha_documento)            AS fecha_liberacion,
                MAX(c.solicitante)                AS codigo_cliente,
                MAX(COALESCE(cl.nombre2, c.razon_social)) AS cliente,
                MAX(cl.poblacion)                 AS municipio,
                MAX(cl.distrito)                  AS barrio,
                {$formula['peso']}                AS peso,
                {$formula['cajas']}               AS cajas,
                COALESCE(SUM(c.valor_neto), 0)    AS valor_pedido,
                COUNT(*)                          AS lineas,
                SUM(CASE WHEN cs.sku IS NULL THEN 1 ELSE 0 END) AS lineas_sin_maestra,
                MAX(p.placa)                      AS placa,
                MAX(p.consecutivo)                AS consecutivo,
                MAX(p.observacion)                AS observacion,
                MAX(p.id_vehiculo)                AS id_vehiculo,
                COALESCE(MAX(p.cantidad_vehiculos), 1) AS cantidad_vehiculos,
                COALESCE(MAX(p.despachado), 0)    AS despachado,
                MAX(p.fecha_despacho)             AS fecha_despacho,
                MAX(v.tipo)                       AS tipo_vehiculo,
                MAX(v.capacidad_kg)               AS capacidad_kg
            FROM despacho_corte c
            LEFT JOIN catalogo_sku cs        ON cs.sku = c.material
            LEFT JOIN despacho_clientes cl   ON cl.deudor = c.solicitante
            LEFT JOIN despacho_programacion p ON p.referencia = c.referencia AND p.parte = c.parte
            LEFT JOIN despacho_vehiculos v   ON v.id_vehiculo = p.id_vehiculo
            {$where}
            GROUP BY c.referencia, c.parte
            {$havingSql}
            ORDER BY zona ASC, c.referencia ASC, c.parte ASC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerPedidosDespacho: ' . $e->getMessage());
        return [];
    }
}

// Un solo pedido, con el mismo cálculo que la lista
function obtenerPedidoDespacho($pdo, $referencia, $parte = '') {
    foreach (obtenerPedidosDespacho($pdo, ['referencia' => $referencia]) as $pedido) {
        if ((string) $pedido['referencia'] === (string) $referencia && (string) $pedido['parte'] === (string) $parte) {
            return $pedido;
        }
    }
    return null;
}

// Líneas de corte de un pedido (el detalle producto por producto)
function obtenerLineasCorte($pdo, $referencia, $parte = null) {
    $sql = "SELECT c.*, cs.unidades_por_caja, cs.peso_bruto_kg,
                   CASE WHEN cs.unidades_por_caja > 0 THEN c.cantidad / cs.unidades_por_caja END AS cajas,
                   CASE WHEN cs.unidades_por_caja > 0
                        THEN (c.cantidad / cs.unidades_por_caja) * cs.peso_bruto_kg END AS peso
            FROM despacho_corte c
            LEFT JOIN catalogo_sku cs ON cs.sku = c.material
            WHERE c.referencia = :referencia";
    $params = [':referencia' => $referencia];

    if ($parte !== null) {
        $sql .= " AND c.parte = :parte";
        $params[':parte'] = $parte;
    }
    $sql .= " ORDER BY c.parte ASC, c.material ASC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerLineasCorte: ' . $e->getMessage());
        return [];
    }
}

// Guarda lo editable de un pedido en la programación (crea la fila si todavía no existe)
function guardarProgramacion($pdo, $referencia, $parte, array $datos, $idUsuario = null) {
    $sql = "INSERT INTO despacho_programacion
                (referencia, parte, placa, consecutivo, observacion, id_vehiculo, cantidad_vehiculos, id_usuario_registro)
            VALUES (:referencia, :parte, :placa, :consecutivo, :observacion, :id_vehiculo, :cantidad_vehiculos, :id_usuario)
            ON DUPLICATE KEY UPDATE
                placa = VALUES(placa),
                consecutivo = VALUES(consecutivo),
                observacion = VALUES(observacion),
                id_vehiculo = VALUES(id_vehiculo),
                cantidad_vehiculos = VALUES(cantidad_vehiculos),
                id_usuario_registro = VALUES(id_usuario_registro)";
    try {
        return $pdo->prepare($sql)->execute([
            ':referencia'         => $referencia,
            ':parte'              => $parte,
            ':placa'              => $datos['placa'] ?? null,
            ':consecutivo'        => isset($datos['consecutivo']) && $datos['consecutivo'] !== '' ? (int) $datos['consecutivo'] : null,
            ':observacion'        => $datos['observacion'] ?? null,
            ':id_vehiculo'        => !empty($datos['id_vehiculo']) ? (int) $datos['id_vehiculo'] : null,
            ':cantidad_vehiculos' => max(1, (int) ($datos['cantidad_vehiculos'] ?? 1)),
            ':id_usuario'         => $idUsuario,
        ]);
    } catch (PDOException $e) {
        error_log('Error en guardarProgramacion: ' . $e->getMessage());
        return false;
    }
}

// La columna "Nombre" de la lista de Clientes combina Nombre 1 y Nombre 2 del Excel (pedido del
// usuario, 2026-08-19): en la BD real, Nombre 1 es el nombre legal (persona o razón social) y
// Nombre 2 el nombre comercial de la tienda — el 99,5% de los clientes trae los dos. Antes se
// mostraban en columnas separadas y los ~16 clientes sin Nombre 1 quedaban con "Nombre" en blanco
// aunque sí tenían el nombre comercial cargado. Con los dos presentes se muestran unidos por un
// guion; con uno solo, se muestra ese.
function nombreClienteDespacho(array $cliente) {
    $nombre1 = trim((string) ($cliente['nombre1'] ?? ''));
    $nombre2 = trim((string) ($cliente['nombre2'] ?? ''));

    if ($nombre1 !== '' && $nombre2 !== '') {
        return "{$nombre1} - {$nombre2}";
    }
    return $nombre1 !== '' ? $nombre1 : $nombre2;
}

// Clientes paginados. Son ~15.700 registros: nunca traerlos todos a la vista.
function obtenerClientesDespachoPaginado($pdo, $busqueda = '', $pagina = 1, $porPagina = 50) {
    $pagina    = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset    = ($pagina - 1) * $porPagina;

    $where = '';
    $params = [];
    if (trim($busqueda) !== '') {
        // Un placeholder por columna: con EMULATE_PREPARES=false no se puede repetir el mismo
        $where = "WHERE deudor LIKE :b1 OR nombre1 LIKE :b2 OR nombre2 LIKE :b3
                     OR poblacion LIKE :b4 OR distrito LIKE :b5 OR denominacion LIKE :b6 OR nif LIKE :b7";
        $comodin = '%' . trim($busqueda) . '%';
        foreach (range(1, 7) as $n) { $params[":b{$n}"] = $comodin; }
    }

    try {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM despacho_clientes {$where}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        // LIMIT/OFFSET interpolados: ya vienen casteados a int, sin riesgo de inyección
        $stmt = $pdo->prepare("SELECT * FROM despacho_clientes {$where}
                               ORDER BY COALESCE(NULLIF(nombre1, ''), nombre2) ASC LIMIT {$porPagina} OFFSET {$offset}");
        $stmt->execute($params);

        return [
            'filas'         => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total'         => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (PDOException $e) {
        error_log('Error en obtenerClientesDespachoPaginado: ' . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
    }
}

// Todos los clientes que coincidan con la búsqueda, sin paginar — para "Exportar Excel" (mismo
// criterio que el resto del sistema: el archivo exportado siempre trae todo lo filtrado, no solo
// la página que se está viendo en pantalla).
function obtenerClientesDespachoParaExportar($pdo, $busqueda = '') {
    $where = '';
    $params = [];
    if (trim($busqueda) !== '') {
        $where = "WHERE deudor LIKE :b1 OR nombre1 LIKE :b2 OR nombre2 LIKE :b3
                     OR poblacion LIKE :b4 OR distrito LIKE :b5 OR denominacion LIKE :b6 OR nif LIKE :b7";
        $comodin = '%' . trim($busqueda) . '%';
        foreach (range(1, 7) as $n) { $params[":b{$n}"] = $comodin; }
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM despacho_clientes {$where} ORDER BY COALESCE(NULLIF(nombre1, ''), nombre2) ASC");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerClientesDespachoParaExportar: ' . $e->getMessage());
        return [];
    }
}

function obtenerClienteDespachoPorId($pdo, $deudor) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM despacho_clientes WHERE deudor = :deudor LIMIT 1");
        $stmt->execute([':deudor' => $deudor]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerClienteDespachoPorId: ' . $e->getMessage());
        return null;
    }
}

function existeClienteDespacho($pdo, $deudor) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM despacho_clientes WHERE deudor = :deudor");
        $stmt->execute([':deudor' => $deudor]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en existeClienteDespacho: ' . $e->getMessage());
        return false;
    }
}

// $datos trae las mismas claves que importarClientesDespacho() escribe desde el Excel, así el
// alta manual y la importación llenan exactamente la misma fila.
function crearClienteDespacho($pdo, array $datos) {
    $sql = "INSERT INTO despacho_clientes
                (deudor, sociedad, org_ventas, cuenta_deudor, nif, nombre1, nombre2, nombre22,
                 nombre3, nombre4, calle, poblacion, distrito, telefono, teletex,
                 concepto_busqueda, oficina_ventas, zona_transporte, denominacion)
            VALUES (:deudor, :sociedad, :org_ventas, :cuenta_deudor, :nif, :nombre1, :nombre2, :nombre22,
                    :nombre3, :nombre4, :calle, :poblacion, :distrito, :telefono, :teletex,
                    :concepto_busqueda, :oficina_ventas, :zona_transporte, :denominacion)";
    try {
        return $pdo->prepare($sql)->execute(datosClienteDespachoParaSql($datos));
    } catch (PDOException $e) {
        error_log('Error en crearClienteDespacho: ' . $e->getMessage());
        return false;
    }
}

// El código de cliente (deudor) NO se puede editar: es la clave primaria y es lo que
// despacho_corte.solicitante usa para engancharse a este cliente. Cambiarlo huerfanaría todo el
// corte ya cargado con el código viejo. Por eso $deudor viaja aparte y no dentro de $datos.
function actualizarClienteDespacho($pdo, $deudor, array $datos) {
    $sql = "UPDATE despacho_clientes SET
                sociedad = :sociedad, org_ventas = :org_ventas, cuenta_deudor = :cuenta_deudor,
                nif = :nif, nombre1 = :nombre1, nombre2 = :nombre2, nombre22 = :nombre22,
                nombre3 = :nombre3, nombre4 = :nombre4, calle = :calle, poblacion = :poblacion,
                distrito = :distrito, telefono = :telefono, teletex = :teletex,
                concepto_busqueda = :concepto_busqueda, oficina_ventas = :oficina_ventas,
                zona_transporte = :zona_transporte, denominacion = :denominacion
            WHERE deudor = :deudor";
    try {
        $params = datosClienteDespachoParaSql($datos);
        $params[':deudor'] = $deudor;
        return $pdo->prepare($sql)->execute($params);
    } catch (PDOException $e) {
        error_log('Error en actualizarClienteDespacho: ' . $e->getMessage());
        return false;
    }
}

function eliminarClienteDespacho($pdo, $deudor) {
    try {
        return $pdo->prepare("DELETE FROM despacho_clientes WHERE deudor = :deudor")
            ->execute([':deudor' => $deudor]);
    } catch (PDOException $e) {
        error_log('Error en eliminarClienteDespacho: ' . $e->getMessage());
        return false;
    }
}

// Normaliza $_POST (strings sueltos, puede faltar cualquier clave) a los placeholders que esperan
// los INSERT/UPDATE de arriba. Centralizado para no repetir el mismo bloque de ?? null dos veces.
function datosClienteDespachoParaSql(array $datos) {
    $campos = ['deudor', 'sociedad', 'org_ventas', 'cuenta_deudor', 'nif', 'nombre1', 'nombre2',
               'nombre22', 'nombre3', 'nombre4', 'calle', 'poblacion', 'distrito', 'telefono',
               'teletex', 'concepto_busqueda', 'oficina_ventas', 'zona_transporte', 'denominacion'];
    $params = [];
    foreach ($campos as $campo) {
        $valor = trim((string) ($datos[$campo] ?? ''));
        $params[":{$campo}"] = $valor === '' ? null : $valor;
    }
    return $params;
}

// Líneas del corte cargado, con peso y cajas ya resueltos por línea
function obtenerCortePaginado($pdo, $busqueda = '', $pagina = 1, $porPagina = 100) {
    $pagina    = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset    = ($pagina - 1) * $porPagina;

    $where = '';
    $params = [];
    if (trim($busqueda) !== '') {
        $where = "WHERE c.referencia LIKE :b1 OR c.material LIKE :b2 OR c.texto_breve LIKE :b3
                     OR c.razon_social LIKE :b4 OR c.solicitante LIKE :b5";
        $comodin = '%' . trim($busqueda) . '%';
        foreach (range(1, 5) as $n) { $params[":b{$n}"] = $comodin; }
    }

    try {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM despacho_corte c {$where}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT c.*, cs.unidades_por_caja, cs.peso_bruto_kg,
                    CASE WHEN cs.unidades_por_caja > 0 THEN c.cantidad / cs.unidades_por_caja END AS cajas,
                    CASE WHEN cs.unidades_por_caja > 0
                         THEN (c.cantidad / cs.unidades_por_caja) * cs.peso_bruto_kg END AS peso
             FROM despacho_corte c
             LEFT JOIN catalogo_sku cs ON cs.sku = c.material
             {$where}
             ORDER BY c.referencia ASC, c.material ASC
             LIMIT {$porPagina} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'filas'         => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total'         => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (PDOException $e) {
        error_log('Error en obtenerCortePaginado: ' . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
    }
}

// Pedidos que todavía no salieron. Un pedido está pendiente mientras no se marque como despachado.
// `atrasado` marca los que además son de un día anterior: esos son los que hay que reclamar
// primero, y los que dispara el aviso al iniciar sesión.
function obtenerPedidosPendientes($pdo) {
    $pendientes = obtenerPedidosDespacho($pdo, ['pendientes' => true]);
    $hoy = date('Y-m-d');

    foreach ($pendientes as $i => $p) {
        $pendientes[$i]['atrasado'] = !empty($p['fecha_liberacion']) && $p['fecha_liberacion'] < $hoy;
    }
    return $pendientes;
}

// Resumen corto para el aviso: cuántos pendientes hay y cuántos vienen de días anteriores.
function resumenPedidosPendientes($pdo) {
    $pendientes = obtenerPedidosPendientes($pdo);
    $atrasados = 0;
    $peso = 0.0;
    foreach ($pendientes as $p) {
        if ($p['atrasado']) { $atrasados++; }
        $peso += (float) $p['peso'];
    }
    return ['total' => count($pendientes), 'atrasados' => $atrasados, 'peso' => $peso];
}

// Margen de seguridad que se le exige a TODO vehículo: la carga nunca puede usar su capacidad
// completa. Lo fijó el usuario (2026-08-19): "se requiere que sobren tres toneladas de peso".
// Está acá y no repetido en cada consulta para poder cambiarlo en un solo lugar.
function margenSeguridadDespachoKg() {
    return 3000;
}

// Cuánto puede cargar de verdad un vehículo de esa capacidad.
function capacidadUtilDespacho($capacidadKg) {
    return max(0, (float) $capacidadKg - margenSeguridadDespachoKg());
}

// Reparte las líneas de un pedido en tantos envíos ("partes") como haga falta para que ninguno
// supere la capacidad útil del vehículo elegido.
//
// Cómo reparte: de mayor a menor peso, cada línea va al envío que tenga lugar (first-fit
// decreasing). Empezar por las líneas pesadas evita el caso feo de llenar todo con líneas chicas
// y tener que abrir un envío extra al final solo para una grande.
//
// Si UNA sola línea no entra ni en un envío vacío, se parte por CAJAS: la caja es la unidad
// mínima real (no se puede mandar media caja), y la cantidad en unidades se recalcula desde ahí.
// Con los datos actuales no pasa —la línea más pesada es de 2.160 kg contra 2.500 útiles del
// Turbo— pero un pedido más grande sí puede provocarlo.
//
// Devuelve ['partes' => N, 'lineas_divididas' => M] o ['error' => mensaje].
function dividirPedidoPorCapacidad($pdo, $referencia, $capacidadKg, $idUsuario = null) {
    $util = capacidadUtilDespacho($capacidadKg);
    if ($util <= 0) {
        return ['error' => 'Ese vehículo no supera el margen de seguridad, así que no puede cargar nada.'];
    }

    // Todas las líneas del pedido, sin importar en qué parte estén hoy: se rearma desde cero.
    $stmt = $pdo->prepare(
        "SELECT c.*, cs.unidades_por_caja, cs.peso_bruto_kg
         FROM despacho_corte c
         LEFT JOIN catalogo_sku cs ON cs.sku = c.material
         WHERE c.referencia = :referencia"
    );
    $stmt->execute([':referencia' => $referencia]);
    $lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$lineas) {
        return ['error' => 'Ese pedido no tiene líneas en el corte.'];
    }

    // Peso y cajas de cada línea. Sin maestra no hay peso: esas líneas van todas al primer envío
    // y no se pueden repartir bien — se avisa aparte.
    $items = [];
    $sinMaestra = 0;
    foreach ($lineas as $l) {
        $unidadesPorCaja = (float) ($l['unidades_por_caja'] ?? 0);
        $pesoPorCaja     = (float) ($l['peso_bruto_kg'] ?? 0);

        if ($unidadesPorCaja <= 0 || $pesoPorCaja <= 0) {
            $sinMaestra++;
            $items[] = ['linea' => $l, 'peso' => 0.0, 'cajas' => 0.0, 'peso_caja' => 0.0, 'un_caja' => 0.0];
            continue;
        }
        $cajas = (float) $l['cantidad'] / $unidadesPorCaja;
        $items[] = [
            'linea'     => $l,
            'peso'      => $cajas * $pesoPorCaja,
            'cajas'     => $cajas,
            'peso_caja' => $pesoPorCaja,
            'un_caja'   => $unidadesPorCaja,
        ];
    }

    // De mayor a menor peso
    usort($items, function ($a, $b) { return $b['peso'] <=> $a['peso']; });

    $envios = [];              // cada envío: ['peso' => x, 'filas' => [ [id_corte, cantidad], ... ]]
    $lineasDivididas = 0;

    foreach ($items as $item) {
        $pesoRestante  = $item['peso'];
        $cajasRestantes = $item['cajas'];
        $idCorte = (int) $item['linea']['id_corte'];

        // Caso normal: la línea entera entra en algún envío
        if ($pesoRestante <= $util) {
            $colocada = false;
            foreach ($envios as $i => $envio) {
                if ($envio['peso'] + $pesoRestante <= $util) {
                    $envios[$i]['peso'] += $pesoRestante;
                    $envios[$i]['filas'][] = ['id_corte' => $idCorte, 'cantidad' => (float) $item['linea']['cantidad']];
                    $colocada = true;
                    break;
                }
            }
            if (!$colocada) {
                $envios[] = ['peso' => $pesoRestante, 'filas' => [['id_corte' => $idCorte, 'cantidad' => (float) $item['linea']['cantidad']]]];
            }
            continue;
        }

        // La línea sola no entra: se parte por cajas entre varios envíos
        $lineasDivididas++;
        while ($cajasRestantes > 0.0001) {
            // Envío con lugar, o uno nuevo
            $indice = null;
            foreach ($envios as $i => $envio) {
                if ($envio['peso'] < $util - 0.0001) { $indice = $i; break; }
            }
            if ($indice === null) {
                $envios[] = ['peso' => 0.0, 'filas' => []];
                $indice = count($envios) - 1;
            }

            $espacio = $util - $envios[$indice]['peso'];
            $cajasQueEntran = floor($espacio / $item['peso_caja']);

            if ($cajasQueEntran < 1) {
                // No cabe ni una caja más: se abre otro envío en la próxima vuelta
                $envios[$indice]['peso'] = $util;
                continue;
            }
            $cajasAsignadas = min($cajasRestantes, $cajasQueEntran);

            $envios[$indice]['peso'] += $cajasAsignadas * $item['peso_caja'];
            $envios[$indice]['filas'][] = [
                'id_corte' => $idCorte,
                'cantidad' => $cajasAsignadas * $item['un_caja'],
            ];
            $cajasRestantes -= $cajasAsignadas;
        }
    }

    // Un solo envío = el pedido no hacía falta dividirlo
    $letras = range('A', 'Z');

    try {
        $pdo->beginTransaction();

        if (count($envios) <= 1) {
            $pdo->prepare("UPDATE despacho_corte SET parte = '' WHERE referencia = :r")
                ->execute([':r' => $referencia]);
            $pdo->commit();
            return ['partes' => 1, 'lineas_divididas' => 0, 'sin_maestra' => $sinMaestra];
        }

        // Se reescriben las líneas del pedido: una fila por (línea, envío).
        $originales = [];
        foreach ($lineas as $l) { $originales[(int) $l['id_corte']] = $l; }

        $pdo->prepare("DELETE FROM despacho_corte WHERE referencia = :r")->execute([':r' => $referencia]);

        $insertar = $pdo->prepare(
            "INSERT INTO despacho_corte
                (creado_el, fecha_documento, solicitante, razon_social, valor_neto, asesor_comercial,
                 material, texto_breve, cantidad, referencia, medio_pago, dia_juliano,
                 fecha_fabricacion, ruta, parte, id_usuario_carga)
             VALUES (:creado_el, :fecha_documento, :solicitante, :razon_social, :valor_neto, :asesor,
                     :material, :texto_breve, :cantidad, :referencia, :medio_pago, :dia_juliano,
                     :fecha_fabricacion, :ruta, :parte, :id_usuario)"
        );

        foreach ($envios as $i => $envio) {
            $parte = $letras[$i] ?? ('P' . ($i + 1));
            foreach ($envio['filas'] as $fila) {
                $o = $originales[$fila['id_corte']];
                // El valor neto se reparte a prorrata de la cantidad, para que la suma del pedido
                // dividido siga dando el mismo total que antes.
                $proporcion = (float) $o['cantidad'] > 0 ? $fila['cantidad'] / (float) $o['cantidad'] : 1;

                $insertar->execute([
                    ':creado_el'         => $o['creado_el'],
                    ':fecha_documento'   => $o['fecha_documento'],
                    ':solicitante'       => $o['solicitante'],
                    ':razon_social'      => $o['razon_social'],
                    ':valor_neto'        => round((float) $o['valor_neto'] * $proporcion, 2),
                    ':asesor'            => $o['asesor_comercial'],
                    ':material'          => $o['material'],
                    ':texto_breve'       => $o['texto_breve'],
                    ':cantidad'          => $fila['cantidad'],
                    ':referencia'        => $referencia,
                    ':medio_pago'        => $o['medio_pago'],
                    ':dia_juliano'       => $o['dia_juliano'],
                    ':fecha_fabricacion' => $o['fecha_fabricacion'],
                    ':ruta'              => $o['ruta'],
                    ':parte'             => $parte,
                    ':id_usuario'        => $idUsuario,
                ]);
            }
        }

        // La programación vieja del pedido sin dividir ya no aplica: sus partes se programan solas
        $pdo->prepare("DELETE FROM despacho_programacion WHERE referencia = :r AND parte = ''")
            ->execute([':r' => $referencia]);

        $pdo->commit();
        return ['partes' => count($envios), 'lineas_divididas' => $lineasDivididas, 'sin_maestra' => $sinMaestra];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Error en dividirPedidoPorCapacidad: ' . $e->getMessage());
        return ['error' => 'No se pudo dividir el pedido.'];
    }
}

// ---------------------------------------------------------------------------------------------
// PEDIDOS: export crudo de SAP (tabla despacho_pedidos), agrupado por documento_comercial para
// la pantalla de tarjetas colapsables. Es de solo consulta — no toca despacho_corte ni
// Programación, ver la nota en scripts/crear_tablas_despacho.php.
//
// Son ~30 pedidos con ~10 líneas cada uno en un día típico: se trae todo de una vez (sin
// paginar) y se agrupa acá mismo, igual que Tienda arma sus secciones en obtenerTodoAgrupado().
// ---------------------------------------------------------------------------------------------
function obtenerPedidosAgrupados($pdo) {
    $sql = "SELECT p.*, cl.nombre1 AS cliente_nombre1, cl.nombre2 AS cliente_nombre2
            FROM despacho_pedidos p
            LEFT JOIN despacho_clientes cl ON cl.deudor = p.solicitante
            ORDER BY p.documento_comercial ASC, p.id_detalle ASC";

    try {
        $filas = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerPedidosAgrupados: ' . $e->getMessage());
        return [];
    }

    $pedidos = [];
    foreach ($filas as $f) {
        $codigo = $f['documento_comercial'];

        if (!isset($pedidos[$codigo])) {
            // El nombre del cliente sale del maestro (más confiable y completo) si existe match
            // por solicitante; si no está en despacho_clientes, se usa el que trae el propio
            // archivo de pedidos (nombre_cliente), que suele venir truncado por SAP.
            $cliente = ($f['cliente_nombre1'] !== null || $f['cliente_nombre2'] !== null)
                ? nombreClienteDespacho(['nombre1' => $f['cliente_nombre1'], 'nombre2' => $f['cliente_nombre2']])
                : (string) $f['nombre_cliente'];

            $pedidos[$codigo] = [
                'documento_comercial' => $codigo,
                'numero_pedido'       => $f['numero_pedido'],
                'solicitante'         => $f['solicitante'],
                'cliente'             => $cliente,
                'fecha_documento'     => $f['fecha_documento'],
                'creado_el'           => $f['creado_el'],
                'hora_creacion'       => $f['hora_creacion'],
                'estado'              => $f['estado'],
                'condicion_pago'      => $f['condicion_pago'],
                'asesor_comercial'    => $f['asesor_comercial'],
                'canal'               => $f['canal'],
                'total_pedido'        => 0.0,
                'cantidad_lineas'     => 0,
                'cantidad_unidades'   => 0.0,
                'lineas'              => [],
            ];
        }

        $pedidos[$codigo]['total_pedido']      += (float) $f['total'];
        $pedidos[$codigo]['cantidad_lineas']   += 1;
        $pedidos[$codigo]['cantidad_unidades'] += (float) $f['cantidad'];
        $pedidos[$codigo]['lineas'][] = $f;
    }

    return array_values($pedidos);
}

function obtenerResumenPedidos($pdo) {
    try {
        $fila = $pdo->query(
            "SELECT COUNT(DISTINCT documento_comercial) AS pedidos, COUNT(*) AS lineas,
                    COALESCE(SUM(total), 0) AS total
             FROM despacho_pedidos"
        )->fetch(PDO::FETCH_ASSOC);
        return [
            'pedidos' => (int) $fila['pedidos'],
            'lineas'  => (int) $fila['lineas'],
            'total'   => (float) $fila['total'],
        ];
    } catch (PDOException $e) {
        error_log('Error en obtenerResumenPedidos: ' . $e->getMessage());
        return ['pedidos' => 0, 'lineas' => 0, 'total' => 0.0];
    }
}

// Documentos de Pedidos que YA tienen líneas en el corte. Mira la referencia sin importar la
// `parte`: si un pedido se dividió en varios envíos, sus partes siguen siendo el mismo pedido.
function documentosYaEnCorte($pdo, array $documentos) {
    $documentos = array_values(array_filter(array_map('strval', $documentos), 'strlen'));
    if (empty($documentos)) { return []; }

    $marcadores = implode(',', array_fill(0, count($documentos), '?'));
    try {
        $stmt = $pdo->prepare("SELECT DISTINCT referencia FROM despacho_corte WHERE referencia IN ({$marcadores})");
        $stmt->execute($documentos);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        error_log('Error en documentosYaEnCorte: ' . $e->getMessage());
        return [];
    }
}

// Pasa uno o varios pedidos del export crudo de SAP (despacho_pedidos) al CORTE. Desde que se
// sacó la importación de Excel de la pantalla de Corte, ESTA es la única entrada del corte: el
// archivo del día se sube en Pedidos y de ahí se anexa lo que se va a despachar.
//
// Un pedido ya anexado se SALTA en vez de reemplazarse: volver a insertarlo duplicaría las líneas,
// y reemplazarlo borraría la división en partes que Programación haya hecho sobre ese pedido.
//
// No se guarda peso ni cajas: Programación los sigue calculando en vivo desde el material contra
// la maestra (ver sqlPesoCajasDespacho), así que anexar no congela ningún número.
function anexarPedidosACorte($pdo, array $documentos, $idUsuario = null) {
    $documentos = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $documentos)), 'strlen')));
    if (empty($documentos)) {
        return ['error' => 'No se eligió ningún pedido.', 'codigo' => 'vacio'];
    }

    $yaEstaban = documentosYaEnCorte($pdo, $documentos);
    $porAnexar = array_values(array_diff($documentos, $yaEstaban));

    $resumen = ['anexados' => 0, 'lineas' => 0, 'ya_estaban' => count($yaEstaban), 'sin_lineas' => 0];
    if (empty($porAnexar)) { return $resumen; }

    // `condicion_pago` del export de SAP y `MEDIO DE PAGO` de la hoja CORTE son el mismo código,
    // pero el export lo trae con ceros a la izquierda (0012) y el corte sin ellos (12) —
    // verificado contra los dos archivos reales. Se guarda sin ceros para que un corte anexado y
    // uno importado del Excel queden con el mismo valor.
    //
    // dia_juliano, fecha_fabricacion y ruta quedan en NULL: el export de SAP no los trae (son
    // columnas que en el Excel se llenan a mano después del corte).
    $sql = "INSERT INTO despacho_corte
                (creado_el, fecha_documento, solicitante, razon_social, valor_neto, asesor_comercial,
                 material, texto_breve, cantidad, referencia, medio_pago, parte, id_usuario_carga)
            SELECT p.creado_el, p.fecha_documento, p.solicitante, p.nombre_cliente, p.total,
                   p.asesor_comercial, p.material, p.denominacion, p.cantidad, p.documento_comercial,
                   NULLIF(TRIM(LEADING '0' FROM COALESCE(p.condicion_pago, '')), ''), '', :id_usuario
            FROM despacho_pedidos p
            WHERE p.documento_comercial = :documento";

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare($sql);
        foreach ($porAnexar as $documento) {
            $stmt->execute([':id_usuario' => $idUsuario, ':documento' => $documento]);
            $filas = $stmt->rowCount();
            if ($filas > 0) {
                $resumen['anexados']++;
                $resumen['lineas'] += $filas;
            } else {
                $resumen['sin_lineas']++;
            }
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Error en anexarPedidosACorte: ' . $e->getMessage());
        return ['error' => 'No se pudieron anexar los pedidos al corte.', 'codigo' => 'bd'];
    }

    return $resumen;
}

function obtenerVehiculosDespacho($pdo, $soloActivos = true) {
    $sql = "SELECT * FROM despacho_vehiculos" . ($soloActivos ? " WHERE activo = 1" : "") . " ORDER BY tipo, placa";
    try {
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerVehiculosDespacho: ' . $e->getMessage());
        return [];
    }
}

// ---------------------------------------------------------------------------------------------
// FLOTA: alta, edición y baja de los vehículos con los que se despacha ("Gestionar Vehículos" de
// Programación). La misma tabla guarda las dos cosas: las filas SIN placa son los tipos genéricos
// que se cargaron al principio (solo tipo + capacidad, para poder calcular la división de un
// pedido antes de saber qué camión va a ir) y las filas CON placa son vehículos concretos.
// ---------------------------------------------------------------------------------------------

// La placa se normaliza siempre (mayúsculas, sin espacios ni guiones) para que el índice UNIQUE
// haga su trabajo: sin esto "wmp 883" y "WMP883" entrarían como dos vehículos distintos.
function normalizarPlacaVehiculo($placa) {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $placa));
}

function obtenerVehiculoDespachoPorId($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM despacho_vehiculos WHERE id_vehiculo = ?");
        $stmt->execute([(int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerVehiculoDespachoPorId: ' . $e->getMessage());
        return null;
    }
}

function existePlacaVehiculo($pdo, $placa, $excluirId = null) {
    try {
        if ($excluirId !== null) {
            $stmt = $pdo->prepare("SELECT 1 FROM despacho_vehiculos WHERE placa = :placa AND id_vehiculo <> :id");
            $stmt->execute([':placa' => $placa, ':id' => (int) $excluirId]);
        } else {
            $stmt = $pdo->prepare("SELECT 1 FROM despacho_vehiculos WHERE placa = :placa");
            $stmt->execute([':placa' => $placa]);
        }
        return (bool) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en existePlacaVehiculo: ' . $e->getMessage());
        return false;
    }
}

// Valida y normaliza lo que llega del formulario. Devuelve ['error','codigo'] si algo no cuadra.
function datosVehiculoDespachoParaSql(array $datos) {
    $placa    = normalizarPlacaVehiculo($datos['placa'] ?? '');
    $tipo     = trim($datos['tipo'] ?? '');
    $capacidad = (float) str_replace(',', '.', (string) ($datos['capacidad_kg'] ?? 0));

    if ($placa === '' || $tipo === '') {
        return ['error' => 'Faltan la placa o el tipo.', 'codigo' => 'vacio'];
    }
    if ($capacidad <= 0) {
        return ['error' => 'La capacidad tiene que ser mayor que cero.', 'codigo' => 'capacidad_invalida'];
    }

    return [
        ':placa'        => $placa,
        ':tipo'         => $tipo,
        ':capacidad_kg' => $capacidad,
        ':activo'       => !empty($datos['activo']) ? 1 : 0,
    ];
}

function crearVehiculoDespacho($pdo, array $datos) {
    $campos = datosVehiculoDespachoParaSql($datos);
    if (isset($campos['error'])) { return $campos; }

    if (existePlacaVehiculo($pdo, $campos[':placa'])) {
        return ['error' => 'Esa placa ya está registrada.', 'codigo' => 'placa_duplicada'];
    }

    try {
        $pdo->prepare(
            "INSERT INTO despacho_vehiculos (placa, tipo, capacidad_kg, activo)
             VALUES (:placa, :tipo, :capacidad_kg, :activo)"
        )->execute($campos);
        return ['id_vehiculo' => (int) $pdo->lastInsertId(), 'placa' => $campos[':placa']];
    } catch (PDOException $e) {
        error_log('Error en crearVehiculoDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar el vehículo.', 'codigo' => 'bd'];
    }
}

function actualizarVehiculoDespacho($pdo, $id, array $datos) {
    $campos = datosVehiculoDespachoParaSql($datos);
    if (isset($campos['error'])) { return $campos; }

    if (!obtenerVehiculoDespachoPorId($pdo, $id)) {
        return ['error' => 'Ese vehículo no existe.', 'codigo' => 'invalid_id'];
    }
    if (existePlacaVehiculo($pdo, $campos[':placa'], $id)) {
        return ['error' => 'Esa placa ya está registrada en otro vehículo.', 'codigo' => 'placa_duplicada'];
    }

    try {
        $campos[':id'] = (int) $id;
        $pdo->prepare(
            "UPDATE despacho_vehiculos
             SET placa = :placa, tipo = :tipo, capacidad_kg = :capacidad_kg, activo = :activo
             WHERE id_vehiculo = :id"
        )->execute($campos);
        return ['id_vehiculo' => (int) $id, 'placa' => $campos[':placa']];
    } catch (PDOException $e) {
        error_log('Error en actualizarVehiculoDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar el vehículo.', 'codigo' => 'bd'];
    }
}

// Cuántos pedidos programados tienen este vehículo asignado. La FK es ON DELETE SET NULL, así que
// borrarlo NO falla: deja esos pedidos sin tipo de vehículo (la placa escrita en la programación
// se mantiene). Por eso se avisa el número antes de confirmar, en vez de dejarlo pasar callado.
function pedidosUsandoVehiculo($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM despacho_programacion WHERE id_vehiculo = ?");
        $stmt->execute([(int) $id]);
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en pedidosUsandoVehiculo: ' . $e->getMessage());
        return 0;
    }
}

function eliminarVehiculoDespacho($pdo, $id) {
    try {
        $stmt = $pdo->prepare("DELETE FROM despacho_vehiculos WHERE id_vehiculo = ?");
        $stmt->execute([(int) $id]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('Error en eliminarVehiculoDespacho: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------------------------------------
// FORMATO A: réplica del control de despacho por vehículo que se llena en el muelle de carga
// (hoja "FORMATO A" del Excel). A diferencia de Programación, ESTO SÍ SE GUARDA — es un registro
// de auditoría de lo que pasó en cada despacho real (conductor, horas, temperatura, precintos),
// pedido explícito del usuario. El detalle de pedidos/clientes se CONGELA al crear el registro:
// se copian los valores que Programación tenía en ese momento, no se recalculan después (ver nota
// en scripts/crear_tablas_despacho.php).
// ---------------------------------------------------------------------------------------------

// Placas que hoy tienen algo programado, con un resumen para elegir cuál generar. Sale de
// obtenerPedidosDespacho() (no de una consulta nueva) para no duplicar el cálculo de peso/cajas.
function obtenerPlacasProgramadas($pdo) {
    $porPlaca = [];
    foreach (obtenerPedidosDespacho($pdo) as $p) {
        if (empty($p['placa'])) { continue; }
        $placa = $p['placa'];
        if (!isset($porPlaca[$placa])) {
            $porPlaca[$placa] = [
                'placa' => $placa, 'tipo_vehiculo' => $p['tipo_vehiculo'],
                'pedidos' => 0, 'peso' => 0.0, 'cajas' => 0.0,
            ];
        }
        $porPlaca[$placa]['pedidos']++;
        $porPlaca[$placa]['peso']  += (float) $p['peso'];
        $porPlaca[$placa]['cajas'] += (float) $p['cajas'];
    }
    ksort($porPlaca);
    return array_values($porPlaca);
}

// Crea el registro de Formato A: la cabecera con lo que se llenó a mano, más una línea de detalle
// por cada pedido que Programación tenía asignado a esa placa EN ESTE MOMENTO (se congela acá).
function crearFormatoA($pdo, array $cabecera, $idUsuario = null) {
    $placa = trim((string) ($cabecera['placa'] ?? ''));
    if ($placa === '') {
        return ['error' => 'Hay que elegir una placa.', 'codigo' => 'vacio'];
    }

    $pedidos = obtenerPedidosDespacho($pdo, ['placa' => $placa]);
    if (!$pedidos) {
        return ['error' => 'Esa placa no tiene pedidos programados en este momento.', 'codigo' => 'placa_sin_pedidos'];
    }

    try {
        $pdo->beginTransaction();

        $stmtHeader = $pdo->prepare(
            "INSERT INTO despacho_formato_a
                (placa, tipo_vehiculo, conductor, empresa_transportadora, proceso, auditor,
                 fecha_programacion, fecha_cargue, hora_inicio_cargue, hora_fin_cargue, hora_despacho,
                 tipo_carga, tipo_carroceria, precintos_instalados, temperatura_entrada,
                 temperatura_salida, muelle_cargue, observaciones, id_usuario_registro)
             VALUES
                (:placa, :tipo_vehiculo, :conductor, :empresa_transportadora, :proceso, :auditor,
                 :fecha_programacion, :fecha_cargue, :hora_inicio_cargue, :hora_fin_cargue, :hora_despacho,
                 :tipo_carga, :tipo_carroceria, :precintos_instalados, :temperatura_entrada,
                 :temperatura_salida, :muelle_cargue, :observaciones, :id_usuario)"
        );
        $campoOpcional = function ($clave) use ($cabecera) {
            $valor = trim((string) ($cabecera[$clave] ?? ''));
            return $valor === '' ? null : $valor;
        };
        $stmtHeader->execute([
            ':placa'                  => $placa,
            ':tipo_vehiculo'          => $campoOpcional('tipo_vehiculo'),
            ':conductor'              => $campoOpcional('conductor'),
            ':empresa_transportadora' => $campoOpcional('empresa_transportadora'),
            ':proceso'                => $campoOpcional('proceso'),
            ':auditor'                => $campoOpcional('auditor'),
            ':fecha_programacion'     => $campoOpcional('fecha_programacion'),
            ':fecha_cargue'           => $campoOpcional('fecha_cargue'),
            ':hora_inicio_cargue'     => $campoOpcional('hora_inicio_cargue'),
            ':hora_fin_cargue'        => $campoOpcional('hora_fin_cargue'),
            ':hora_despacho'          => $campoOpcional('hora_despacho'),
            ':tipo_carga'             => $campoOpcional('tipo_carga'),
            ':tipo_carroceria'        => $campoOpcional('tipo_carroceria'),
            ':precintos_instalados'   => $campoOpcional('precintos_instalados'),
            ':temperatura_entrada'    => $campoOpcional('temperatura_entrada'),
            ':temperatura_salida'     => $campoOpcional('temperatura_salida'),
            ':muelle_cargue'          => $campoOpcional('muelle_cargue'),
            ':observaciones'          => $campoOpcional('observaciones'),
            ':id_usuario'             => $idUsuario,
        ]);
        $idFormatoA = (int) $pdo->lastInsertId();

        $stmtDetalle = $pdo->prepare(
            "INSERT INTO despacho_formato_a_detalle
                (id_formato_a, referencia, parte, consecutivo, codigo_cliente, cliente, destino, peso, cajas)
             VALUES (:id_formato_a, :referencia, :parte, :consecutivo, :codigo_cliente, :cliente, :destino, :peso, :cajas)"
        );
        foreach ($pedidos as $p) {
            $stmtDetalle->execute([
                ':id_formato_a'   => $idFormatoA,
                ':referencia'     => $p['referencia'],
                ':parte'          => $p['parte'],
                ':consecutivo'    => $p['consecutivo'],
                ':codigo_cliente' => $p['codigo_cliente'],
                ':cliente'        => $p['cliente'],
                ':destino'        => $p['municipio'],
                ':peso'           => $p['peso'],
                ':cajas'          => $p['cajas'],
            ]);
        }

        $pdo->commit();
        return ['id_formato_a' => $idFormatoA, 'lineas' => count($pedidos)];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Error en crearFormatoA: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar el control de despacho.', 'codigo' => 'bd'];
    }
}

// Edita la CABECERA de un Formato A ya registrado. Es lo que permite el flujo real del muelle:
// se crea el control con la placa nomás, se imprime la hoja, se llena a mano durante el cargue y
// después se transcriben acá el conductor, las horas, las temperaturas y demás.
//
// NO toca la placa ni el detalle de pedidos: esas líneas son la foto de lo que Programación tenía
// al crear el registro (ver crearFormatoA) y cambiarles la placa las dejaría describiendo un
// vehículo que no es. Para eso hay que eliminar el control y crearlo de nuevo.
function actualizarFormatoA($pdo, $id, array $datos) {
    $id = (int) $id;
    if ($id <= 0 || !obtenerFormatoAPorId($pdo, $id)) {
        return ['error' => 'Ese control de despacho no existe.', 'codigo' => 'invalid_id'];
    }

    $campoOpcional = function ($clave) use ($datos) {
        $valor = trim((string) ($datos[$clave] ?? ''));
        return $valor === '' ? null : $valor;
    };

    try {
        $pdo->prepare(
            "UPDATE despacho_formato_a SET
                tipo_vehiculo = :tipo_vehiculo, conductor = :conductor,
                empresa_transportadora = :empresa_transportadora, proceso = :proceso,
                auditor = :auditor, fecha_programacion = :fecha_programacion,
                fecha_cargue = :fecha_cargue, hora_inicio_cargue = :hora_inicio_cargue,
                hora_fin_cargue = :hora_fin_cargue, hora_despacho = :hora_despacho,
                tipo_carga = :tipo_carga, tipo_carroceria = :tipo_carroceria,
                precintos_instalados = :precintos_instalados,
                temperatura_entrada = :temperatura_entrada, temperatura_salida = :temperatura_salida,
                muelle_cargue = :muelle_cargue, observaciones = :observaciones
             WHERE id_formato_a = :id"
        )->execute([
            ':tipo_vehiculo'          => $campoOpcional('tipo_vehiculo'),
            ':conductor'              => $campoOpcional('conductor'),
            ':empresa_transportadora' => $campoOpcional('empresa_transportadora'),
            ':proceso'                => $campoOpcional('proceso'),
            ':auditor'                => $campoOpcional('auditor'),
            ':fecha_programacion'     => $campoOpcional('fecha_programacion'),
            ':fecha_cargue'           => $campoOpcional('fecha_cargue'),
            ':hora_inicio_cargue'     => $campoOpcional('hora_inicio_cargue'),
            ':hora_fin_cargue'        => $campoOpcional('hora_fin_cargue'),
            ':hora_despacho'          => $campoOpcional('hora_despacho'),
            ':tipo_carga'             => $campoOpcional('tipo_carga'),
            ':tipo_carroceria'        => $campoOpcional('tipo_carroceria'),
            ':precintos_instalados'   => $campoOpcional('precintos_instalados'),
            ':temperatura_entrada'    => $campoOpcional('temperatura_entrada'),
            ':temperatura_salida'     => $campoOpcional('temperatura_salida'),
            ':muelle_cargue'          => $campoOpcional('muelle_cargue'),
            ':observaciones'          => $campoOpcional('observaciones'),
            ':id'                     => $id,
        ]);
        return ['id_formato_a' => $id];
    } catch (PDOException $e) {
        error_log('Error en actualizarFormatoA: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar el control de despacho.', 'codigo' => 'bd'];
    }
}

function obtenerFormatoAPaginado($pdo, $busqueda = '', $pagina = 1, $porPagina = 20) {
    $pagina    = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset    = ($pagina - 1) * $porPagina;

    $where = '';
    $params = [];
    if (trim($busqueda) !== '') {
        $where = "WHERE f.placa LIKE :b1 OR f.conductor LIKE :b2 OR f.empresa_transportadora LIKE :b3";
        $comodin = '%' . trim($busqueda) . '%';
        $params = [':b1' => $comodin, ':b2' => $comodin, ':b3' => $comodin];
    }

    try {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM despacho_formato_a f {$where}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT f.*,
                    COUNT(d.id_detalle)          AS cantidad_pedidos,
                    COALESCE(SUM(d.peso), 0)     AS peso_total,
                    COALESCE(SUM(d.cajas), 0)    AS cajas_total
             FROM despacho_formato_a f
             LEFT JOIN despacho_formato_a_detalle d ON d.id_formato_a = f.id_formato_a
             {$where}
             GROUP BY f.id_formato_a
             ORDER BY f.fecha_registro DESC
             LIMIT {$porPagina} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'filas'         => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total'         => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (PDOException $e) {
        error_log('Error en obtenerFormatoAPaginado: ' . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
    }
}

// Cabecera + detalle de UN registro, para la vista de impresión
function obtenerFormatoAPorId($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM despacho_formato_a WHERE id_formato_a = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $cabecera = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cabecera) { return null; }

        $stmtDetalle = $pdo->prepare(
            "SELECT * FROM despacho_formato_a_detalle WHERE id_formato_a = :id ORDER BY consecutivo ASC, id_detalle ASC"
        );
        $stmtDetalle->execute([':id' => $id]);
        $cabecera['lineas'] = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);

        return $cabecera;
    } catch (PDOException $e) {
        error_log('Error en obtenerFormatoAPorId: ' . $e->getMessage());
        return null;
    }
}

function eliminarFormatoA($pdo, $id) {
    try {
        // El detalle se borra solo por el ON DELETE CASCADE de la FK.
        return $pdo->prepare("DELETE FROM despacho_formato_a WHERE id_formato_a = :id")->execute([':id' => $id]);
    } catch (PDOException $e) {
        error_log('Error en eliminarFormatoA: ' . $e->getMessage());
        return false;
    }
}
