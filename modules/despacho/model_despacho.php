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
// La separación de datos entre Nacionales y Locales (tipoDespachoActual, sqlTipoDespacho,
// paramsTipoDespacho, tipoDespachoParaGuardar) vive ahora en su propio archivo, para que el
// chatbot pueda cargarla sin arrastrar este modelo entero. La explicación completa de por qué
// existe la separación está allá.
require_once __DIR__ . '/helper_tipo_despacho.php';

// La ZONA con la que se agrupa la ruta, para SELECT y para el filtro de búsqueda.
//
// En Locales, `denominacion` siempre es un código real de zona de transporte ("1 zona
// Norte-Occiden") y basta con leerla tal cual.
//
// En Nacionales NO: para el 40% de sus clientes `denominacion` es solo una etiqueta de segmento
// de cuenta (NUTRIMENTI, COMODIN) o viene vacía — no describe ningún lugar. Verificado contra el
// archivo real de BD Clientes (2026-08-26): para esos casos la zona pasa a ser la Población (el
// municipio del cliente) — SOLO la población, sin el Distrito pegado al lado (pedido del usuario,
// 2026-08-27: la zona de reparto se agrupa por municipio, el distrito/barrio ya tiene su propio
// badge aparte y mezclar los dos en una sola etiqueta confundía más de lo que aclaraba). El
// distrito queda como último recurso, solo si ni siquiera hay población. Cuando denominacion sí es
// un código real, se conserva — no se pisa lo que ya funcionaba para el otro 60%.
//
// Una sola función para las cuatro consultas que arman "zona" (Pedidos, Programación, Facturación
// y este mismo filtro de búsqueda): si mañana cambia el criterio, cambia en un solo lugar.
function sqlZonaCliente($alias) {
    $p = $alias !== '' ? $alias . '.' : '';

    if (tipoDespachoActual() !== 'Nacionales') {
        return "{$p}denominacion";
    }

    return "CASE
                WHEN NULLIF(TRIM({$p}denominacion), '') IS NOT NULL
                     AND {$p}denominacion NOT IN ('NUTRIMENTI', 'COMODIN')
                    THEN {$p}denominacion
                WHEN NULLIF(TRIM({$p}poblacion), '') IS NOT NULL THEN {$p}poblacion
                WHEN NULLIF(TRIM({$p}distrito), '') IS NOT NULL THEN {$p}distrito
                ELSE NULL
            END";
}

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
        $condiciones[] = sqlZonaCliente('cl') . " LIKE :zona";
        $params[':zona'] = '%' . $filtros['zona'] . '%';
    }
    if (!empty($filtros['medio_pago'])) {
        $condiciones[] = "c.medio_pago = :medio_pago";
        $params[':medio_pago'] = $filtros['medio_pago'];
    }
    // Separación Nacionales/Locales. Va acá y no en cada pantalla porque esta consulta alimenta
    // Programación, Pendientes, Placas programadas y Prioridades: filtrando el origen, todas
    // quedan recortadas sin tocarlas una por una.
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "c.tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
        // El JOIN con clientes lleva su propio marcador: con EMULATE_PREPARES=false MySQL no
        // deja reutilizar el mismo :nombre dos veces en la misma consulta.
        $params += paramsTipoDespacho('td_cl');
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
                MAX(" . sqlZonaCliente('cl') . ")  AS zona,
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
                MAX(p.zona_destino)               AS zona_destino,
                MAX(p.dia_proyectado)             AS dia_proyectado,
                MAX(p.cita)                       AS cita,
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
            LEFT JOIN despacho_clientes cl   ON cl.deudor = c.solicitante"
                . sqlTipoDespacho('cl', 'td_cl') . "
            LEFT JOIN despacho_programacion p ON p.referencia = c.referencia AND p.parte = c.parte
            LEFT JOIN despacho_vehiculos v   ON v.id_vehiculo = p.id_vehiculo
            {$where}
            GROUP BY c.referencia, c.parte
            {$havingSql}
            -- La zona del CLIENTE sigue mandando el orden (agrupa la ruta) aunque Programación ya
            -- no la muestre; el barrio ordena adentro para que la columna visible quede agrupada.
            -- Ojo: no confundirla con p.zona_destino, que es la que escribe Nacionales a mano y
            -- describe hacia dónde va el vehículo, no de dónde es el cliente.
            ORDER BY zona ASC, barrio ASC, c.referencia ASC, c.parte ASC";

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
            WHERE c.referencia = :referencia" . sqlTipoDespacho('c', 'td');
    $params = array_merge([':referencia' => $referencia], paramsTipoDespacho('td'));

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
                (referencia, parte, placa, zona_destino, dia_proyectado, cita, consecutivo, observacion,
                 id_vehiculo, cantidad_vehiculos, id_usuario_registro, tipo_despacho)
            VALUES (:referencia, :parte, :placa, :zona_destino, :dia_proyectado, :cita, :consecutivo, :observacion,
                    :id_vehiculo, :cantidad_vehiculos, :id_usuario, :tipo_despacho)
            ON DUPLICATE KEY UPDATE
                placa = VALUES(placa),
                zona_destino = VALUES(zona_destino),
                dia_proyectado = VALUES(dia_proyectado),
                cita = VALUES(cita),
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
            ':zona_destino'       => $datos['zona_destino'] ?? null,
            ':dia_proyectado'     => $datos['dia_proyectado'] ?? null,
            ':cita'               => $datos['cita'] ?? null,
            ':consecutivo'        => isset($datos['consecutivo']) && $datos['consecutivo'] !== '' ? (int) $datos['consecutivo'] : null,
            ':observacion'        => $datos['observacion'] ?? null,
            ':id_vehiculo'        => !empty($datos['id_vehiculo']) ? (int) $datos['id_vehiculo'] : null,
            ':cantidad_vehiculos' => max(1, (int) ($datos['cantidad_vehiculos'] ?? 1)),
            ':id_usuario'         => $idUsuario,
            ':tipo_despacho'      => tipoDespachoParaGuardar(),
        ]);
    } catch (PDOException $e) {
        error_log('Error en guardarProgramacion: ' . $e->getMessage());
        return false;
    }
}

// Arma UNA ruta de un tirón: le pone el mismo vehículo a todos los pedidos elegidos y les numera
// el consecutivo 1, 2, 3... según el ORDEN en que se tildaron. Es lo que hace el botón "Aplicar"
// de la barra verde de Programación en Locales (pedido del usuario, 2026-08-28).
//
// Une los dos pasos que antes iban por separado —elegir camión y numerar la entrega—, que es como
// se arma una ruta en la práctica: se recorre la lista en orden de reparto y todo eso va al mismo
// camión.
//
// NO reutiliza guardarProgramacion(): esa función reescribe la fila COMPLETA y dejaría en NULL la
// zona de destino, el día proyectado, la cita y la observación. Acá se tocan SOLO tres columnas:
// placa, id_vehiculo y consecutivo.
//
// El vehículo se lee de la base (no se cree la placa que mande el navegador) y tiene que ser de la
// flota del tipo de despacho de quien está usando la pantalla.
//
// Todo en una transacción: media ruta asignada sería peor que ninguna.
//
// DE DÓNDE SALE LA PLACA, que no es igual en los dos despachos:
//   · LOCALES    -> el vehículo de la flota YA la trae (placas reales: UBP588, TEO231...).
//   · NACIONALES -> la flota son tipos SIN placa (Turbo, Sencillo...) porque el camión lo pone el
//                   transportador; el número se escribe a mano. Por eso $numeroVehiculo.
//
// $opcionales acepta zona_destino, dia_proyectado y cita — los tres campos que el modal de
// transporte pide por pedido y que acá se ponen de una vez para toda la ruta. Solo los usa
// Nacionales. Los que lleguen VACÍOS no se tocan: así armar una ruta no borra lo que un pedido
// ya tuviera cargado.
//
// $pedidos: lista ORDENADA de ['referencia' => ..., 'parte' => ...].
// Devuelve ['ok' => N, 'placa' => ...] o ['error' => mensaje].
function asignarRutaEnLote($pdo, $idVehiculo, array $pedidos, $numeroVehiculo = null, array $opcionales = []) {
    $idVehiculo = (int) $idVehiculo;
    if ($idVehiculo <= 0) { return ['error' => 'Hay que elegir el vehículo.']; }
    if (empty($pedidos)) { return ['error' => 'No se eligió ningún pedido.']; }

    $stmt = $pdo->prepare(
        "SELECT placa FROM despacho_vehiculos WHERE id_vehiculo = :id" . sqlTipoDespacho('', 'td')
    );
    $stmt->execute(array_merge([':id' => $idVehiculo], paramsTipoDespacho('td')));
    $vehiculo = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$vehiculo) { return ['error' => 'Ese vehículo no existe en tu flota.']; }

    $placaFlota = normalizarPlacaVehiculo((string) ($vehiculo['placa'] ?? ''));
    if ($placaFlota !== '') {
        $placa = $placaFlota;                                    // Locales
    } else {
        $placa = normalizarPlacaVehiculo((string) $numeroVehiculo);   // Nacionales
        if ($placa === '') { return ['error' => 'Escribí el número del vehículo.']; }
    }

    // Solo entran a la sentencia los opcionales que se escribieron. Se arma la consulta con los
    // que hay en vez de mandarlos siempre con COALESCE: se lee mejor qué está pasando, y sobre
    // todo garantiza que una columna vacía NO se toque.
    $extras = [];
    foreach (['zona_destino', 'dia_proyectado', 'cita'] as $campo) {
        $valor = trim((string) ($opcionales[$campo] ?? ''));
        if ($valor !== '') { $extras[$campo] = $valor; }
    }

    $columnas  = 'referencia, parte, placa, id_vehiculo, consecutivo, tipo_despacho';
    $valores   = ':referencia, :parte, :placa, :id_vehiculo, :consecutivo, :tipo_despacho';
    $actualiza = 'placa = VALUES(placa), id_vehiculo = VALUES(id_vehiculo), consecutivo = VALUES(consecutivo)';
    foreach (array_keys($extras) as $campo) {
        $columnas  .= ", {$campo}";
        $valores   .= ", :{$campo}";
        $actualiza .= ", {$campo} = VALUES({$campo})";
    }

    // El pedido puede no tener fila de programación todavía (es el caso normal de un pendiente),
    // así que es un upsert; el UPDATE de la colisión toca únicamente esas columnas.
    $sql = "INSERT INTO despacho_programacion ({$columnas}) VALUES ({$valores})
            ON DUPLICATE KEY UPDATE {$actualiza}";
    try {
        $pdo->beginTransaction();
        $guardar = $pdo->prepare($sql);

        $consecutivo = 0;
        foreach ($pedidos as $p) {
            $referencia = trim((string) ($p['referencia'] ?? ''));
            if ($referencia === '') { throw new RuntimeException('Llegó un pedido sin referencia.'); }

            $params = [
                ':referencia'    => $referencia,
                ':parte'         => trim((string) ($p['parte'] ?? '')),
                ':placa'         => $placa,
                ':id_vehiculo'   => $idVehiculo,
                ':consecutivo'   => ++$consecutivo,
                ':tipo_despacho' => tipoDespachoParaGuardar(),
            ];
            foreach ($extras as $campo => $valor) { $params[":{$campo}"] = $valor; }
            $guardar->execute($params);
        }

        $pdo->commit();
        return ['ok' => $consecutivo, 'placa' => $placa];
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['error' => $e->getMessage()];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Error en asignarRutaEnLote: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar la ruta.'];
    }
}

// Cuántos pedidos YA tiene numerados un vehículo. Sirve para avisar antes de armar una ruta
// nueva: como la numeración arranca siempre en 1, los números chocarían con los que ya estaban.
function pedidosNumeradosDelVehiculo($pdo, $idVehiculo) {
    $idVehiculo = (int) $idVehiculo;
    if ($idVehiculo <= 0) { return 0; }
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM despacho_programacion
             WHERE id_vehiculo = :id AND consecutivo IS NOT NULL" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge([':id' => $idVehiculo], paramsTipoDespacho('td')));
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en pedidosNumeradosDelVehiculo: ' . $e->getMessage());
        return 0;
    }
}


// Una fecha -> "Lunes 24 De Agosto", que es como se escribe el día proyectado en el informe.
// A mano y no con IntlDateFormatter porque la extensión intl no siempre está instalada (en este
// XAMPP no lo está) y este formato es fijo: si faltara, saldría en inglés sin avisar.
function fechaEnEspanol($fecha) {
    $t = is_int($fecha) ? $fecha : strtotime((string) $fecha);
    if ($t === false) { return ''; }
    $dias  = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
              'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    return $dias[(int) date('w', $t)] . ' ' . (int) date('j', $t) . ' De ' . $meses[(int) date('n', $t)];
}

// El día proyectado se escribe a mano, así que se muestra TAL CUAL se guardó. La única traducción
// es de cortesía: si quedó una fecha cruda de la versión anterior del campo (cuando era un DATE) o
// alguien escribe "2026-08-24", se muestra en español en vez de dejar el número suelto.
function mostrarDiaProyectado($valor) {
    $valor = trim((string) $valor);
    if ($valor === '') { return ''; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) { return fechaEnEspanol($valor); }
    return $valor;
}

// Los próximos días ya escritos en el formato del informe, para ofrecerlos en el modal. No limita
// nada: es un datalist, se puede escribir cualquier otra cosa encima.
function diasProyectadosSugeridos($cuantos = 10) {
    $sugeridos = [];
    for ($i = 0; $i < $cuantos; $i++) {
        $sugeridos[] = fechaEnEspanol(strtotime("+{$i} day", strtotime('today')));
    }
    return $sugeridos;
}

// Las citas ya usadas, para no reescribir "Miércoles 07:00 am" cada vez. Mismo criterio que las
// zonas de destino: la lista se arma sola con lo que se haya cargado antes.
function citasUsadas($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT cita FROM despacho_programacion
             WHERE NULLIF(TRIM(cita), '') IS NOT NULL" . sqlTipoDespacho('', 'td') . "
             ORDER BY cita ASC"
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        error_log('Error en citasUsadas: ' . $e->getMessage());
        return [];
    }
}

// Las zonas de destino que ya se usaron, para sugerirlas al escribir una nueva. No hay una tabla
// de zonas ni hace falta: el destino de un viaje es texto libre y la lista se arma sola con lo que
// se haya despachado antes. Sirve para que "VALLEDUPAR" no termine escrito de tres formas
// distintas y parta en tres camiones lo que era uno solo.
function zonasDestinoUsadas($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT zona_destino FROM despacho_programacion
             WHERE NULLIF(TRIM(zona_destino), '') IS NOT NULL" . sqlTipoDespacho('', 'td') . "
             ORDER BY zona_destino ASC"
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        error_log('Error en zonasDestinoUsadas: ' . $e->getMessage());
        return [];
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

    $condiciones = [];
    $params = [];
    if (trim($busqueda) !== '') {
        // Un placeholder por columna: con EMULATE_PREPARES=false no se puede repetir el mismo.
        // Los OR entre paréntesis: si no, el AND del tipo se pegaría solo al último.
        $condiciones[] = "(deudor LIKE :b1 OR nombre1 LIKE :b2 OR nombre2 LIKE :b3
                           OR poblacion LIKE :b4 OR distrito LIKE :b5 OR denominacion LIKE :b6 OR nif LIKE :b7)";
        $comodin = '%' . trim($busqueda) . '%';
        foreach (range(1, 7) as $n) { $params[":b{$n}"] = $comodin; }
    }
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
    }
    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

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
    $condiciones = [];
    $params = [];
    if (trim($busqueda) !== '') {
        $condiciones[] = "(deudor LIKE :b1 OR nombre1 LIKE :b2 OR nombre2 LIKE :b3
                           OR poblacion LIKE :b4 OR distrito LIKE :b5 OR denominacion LIKE :b6 OR nif LIKE :b7)";
        $comodin = '%' . trim($busqueda) . '%';
        foreach (range(1, 7) as $n) { $params[":b{$n}"] = $comodin; }
    }
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
    }
    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';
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
        $stmt = $pdo->prepare(
        "SELECT * FROM despacho_clientes WHERE deudor = :deudor" . sqlTipoDespacho('', 'td') . " LIMIT 1"
    );
        $stmt->execute(array_merge([':deudor' => $deudor], paramsTipoDespacho('td')));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerClienteDespachoPorId: ' . $e->getMessage());
        return null;
    }
}

function existeClienteDespacho($pdo, $deudor) {
    try {
        // El mismo deudor puede existir en las dos maestras sin chocar: son operaciones separadas.
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM despacho_clientes WHERE deudor = :deudor" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge([':deudor' => $deudor], paramsTipoDespacho('td')));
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
                 concepto_busqueda, oficina_ventas, zona_transporte, denominacion, tipo_despacho)
            VALUES (:deudor, :sociedad, :org_ventas, :cuenta_deudor, :nif, :nombre1, :nombre2, :nombre22,
                    :nombre3, :nombre4, :calle, :poblacion, :distrito, :telefono, :teletex,
                    :concepto_busqueda, :oficina_ventas, :zona_transporte, :denominacion, :tipo_despacho)";
    try {
        return $pdo->prepare($sql)->execute(
            datosClienteDespachoParaSql($datos) + [':tipo_despacho' => tipoDespachoParaGuardar()]
        );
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
            WHERE deudor = :deudor" . sqlTipoDespacho('', 'td');
    try {
        $params = datosClienteDespachoParaSql($datos);
        $params[':deudor'] = $deudor;
        $params += paramsTipoDespacho('td');
        return $pdo->prepare($sql)->execute($params);
    } catch (PDOException $e) {
        error_log('Error en actualizarClienteDespacho: ' . $e->getMessage());
        return false;
    }
}

function eliminarClienteDespacho($pdo, $deudor) {
    try {
        return $pdo->prepare(
            "DELETE FROM despacho_clientes WHERE deudor = :deudor" . sqlTipoDespacho('', 'td')
        )->execute(array_merge([':deudor' => $deudor], paramsTipoDespacho('td')));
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

    $condiciones = [];
    $params = [];
    if (trim($busqueda) !== '') {
        // Los OR van entre paréntesis: si no, el AND del tipo de despacho se pegaría solo al
        // último OR y la separación dejaría pasar filas del otro tipo.
        $condiciones[] = "(c.referencia LIKE :b1 OR c.material LIKE :b2 OR c.texto_breve LIKE :b3
                           OR c.razon_social LIKE :b4 OR c.solicitante LIKE :b5)";
        $comodin = '%' . trim($busqueda) . '%';
        foreach (range(1, 5) as $n) { $params[":b{$n}"] = $comodin; }
    }
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "c.tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
    }
    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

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

// Un pedido no se puede dar por despachado si nunca se le asignó un vehículo: sería declarar que
// salió algo que no tenía en qué salir, y arrastraría ese pedido fuera de la lista de pendientes
// sin que nadie lo cargue.
//
// Cuenta como asignado tener PLACA o TIPO de vehículo, no las dos. Son dos formas de trabajo
// reales: Locales elige una placa concreta de su flota, y Nacionales contrata un tipo de camión
// cuya placa recién se sabe el día del despacho (ver [[project-bogeda-tipo-despacho-usuario]]).
// Exigir la placa dejaría a Nacionales sin poder cerrar nunca un pedido.
function pedidoTieneVehiculoAsignado(array $pedido) {
    return trim((string) ($pedido['placa'] ?? '')) !== ''
        || !empty($pedido['id_vehiculo']);
}

// Qué pedidos ya tienen su Formato A registrado. Devuelve un conjunto con clave "REFERENCIA|PARTE"
// para poder preguntar por muchos pedidos sin una consulta por fila.
//
// Los ANULADOS no cuentan: un Formato A eliminado sigue en el Historial como registro de lo que
// pasó, pero ya no es un control vigente, así que el pedido vuelve a quedar sin respaldo.
function pedidosConFormatoARegistrado($pdo) {
    try {
        $sql = "SELECT DISTINCT d.referencia, d.parte
                FROM despacho_formato_a_detalle d
                INNER JOIN despacho_formato_a f ON f.id_formato_a = d.id_formato_a
                WHERE f.anulado = 0" . sqlTipoDespacho('f', 'td');
        $stmt = $pdo->prepare($sql);
        $stmt->execute(paramsTipoDespacho('td'));
        $conFormato = [];
        foreach ($stmt as $fila) {
            $conFormato[claveFormatoAPedido($fila['referencia'], $fila['parte'])] = true;
        }
        return $conFormato;
    } catch (PDOException $e) {
        error_log('Error en pedidosConFormatoARegistrado: ' . $e->getMessage());
        return [];
    }
}

function claveFormatoAPedido($referencia, $parte) {
    return trim((string) $referencia) . '|' . trim((string) $parte);
}

// Versión de a uno, para el controlador: revalida contra la base lo que la pantalla ya bloquea.
function pedidoTieneFormatoA($pdo, $referencia, $parte) {
    try {
        $stmt = $pdo->prepare(
            "SELECT 1
             FROM despacho_formato_a_detalle d
             INNER JOIN despacho_formato_a f ON f.id_formato_a = d.id_formato_a
             WHERE f.anulado = 0 AND d.referencia = :referencia AND d.parte = :parte"
             . sqlTipoDespacho('f', 'td') . " LIMIT 1"
        );
        $stmt->execute(array_merge(
            [':referencia' => $referencia, ':parte' => $parte],
            paramsTipoDespacho('td')
        ));
        return (bool) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en pedidoTieneFormatoA: ' . $e->getMessage());
        return false;
    }
}

// La fila de programación de un pedido, o null si nunca se programó. La usa el controlador para
// revalidar contra la base lo que la pantalla ya bloquea: el botón deshabilitado es comodidad,
// no control — una petición armada a mano no pasa por él.
function obtenerProgramacionDePedido($pdo, $referencia, $parte) {
    try {
        // Con el filtro de tipo: si no, una petición armada a mano dejaría a un despachador
        // autorizar el despacho de un pedido del otro tipo.
        $stmt = $pdo->prepare(
            "SELECT * FROM despacho_programacion
             WHERE referencia = :referencia AND parte = :parte" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge(
            [':referencia' => $referencia, ':parte' => $parte],
            paramsTipoDespacho('td')
        ));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerProgramacionDePedido: ' . $e->getMessage());
        return null;
    }
}

// Agrupa los pendientes por PLACA para que el despacho se cierre de una sola vez por vehículo.
// Un camión sale una vez, con todos sus pedidos adentro: marcarlos de a uno era repetir el mismo
// clic tantas veces como clientes llevara la ruta (pedido del usuario, 2026-08-25).
//
// Los pedidos SIN placa NO se agrupan entre sí: no tienen nada que ver unos con otros más que la
// falta de vehículo, y juntarlos daría un botón que despacharía cosas sin relación. Cada uno queda
// en su propio grupo, con el botón bloqueado como ya estaba.
//
// $conFormatoA es el conjunto de pedidosConFormatoARegistrado(). El grupo solo se puede despachar
// si TODOS sus pedidos tienen Formato A: alcanza con que a uno le falte para que el vehículo no
// esté completamente respaldado (pasa cuando se anexa un pedido después de registrar el control).
function agruparPendientesPorPlaca(array $pendientes, array $conFormatoA = []) {
    $grupos = [];

    foreach ($pendientes as $p) {
        $placa = trim((string) ($p['placa'] ?? ''));
        // Sin placa, la clave es el propio pedido: queda solo en su grupo
        $clave = $placa !== '' ? 'placa:' . $placa : 'solo:' . $p['referencia'] . '|' . $p['parte'];

        if (!isset($grupos[$clave])) {
            $grupos[$clave] = [
                'clave'         => $clave,
                'placa'         => $placa,
                'tipo_vehiculo' => $p['tipo_vehiculo'] ?? null,
                'pedidos'       => [],
                'clientes'      => [],
                'peso'          => 0.0,
                'cajas'         => 0.0,
                'sin_formato_a' => 0,
                'atrasados'     => 0,
            ];
        }

        $grupos[$clave]['pedidos'][] = $p;
        $grupos[$clave]['peso']  += (float) $p['peso'];
        $grupos[$clave]['cajas'] += (float) $p['cajas'];
        if (!empty($p['atrasado'])) { $grupos[$clave]['atrasados']++; }

        $cliente = trim((string) ($p['cliente'] ?? ''));
        if ($cliente !== '' && !in_array($cliente, $grupos[$clave]['clientes'], true)) {
            $grupos[$clave]['clientes'][] = $cliente;
        }

        if (!isset($conFormatoA[claveFormatoAPedido($p['referencia'], $p['parte'])])) {
            $grupos[$clave]['sin_formato_a']++;
        }
    }

    foreach ($grupos as $clave => $g) {
        $grupos[$clave]['cantidad']       = count($g['pedidos']);
        $grupos[$clave]['tiene_vehiculo'] = pedidoTieneVehiculoAsignado($g['pedidos'][0]);
        $grupos[$clave]['con_formato_a']  = ($g['sin_formato_a'] === 0);
    }

    return array_values($grupos);
}

// Saca del flujo de trabajo los pedidos ya despachados: borra sus líneas del corte y su fila de
// programación. A partir de ahí desaparecen de Programación, Pedidos Pendientes, Picking,
// Consolidado y Documentos de Ruta, que calculan todos en vivo sobre esas dos tablas.
//
// NO se pierde nada: el Formato A guardó su propio snapshot (cabecera + detalle + productos) y
// el Historial lee solo de ahí, así que el despacho queda registrado igual. Y el origen sigue
// entero en `despacho_pedidos`, que es de donde se vuelve a anexar si hay que rehacer el flujo
// (ver restaurarFormatoA). El motivo es de uso, no técnico: con lo despachado todavía a la
// vista no había forma de saber de un vistazo qué salió y qué no.
function eliminarPedidosDelFlujo($pdo, array $pedidos) {
    if (empty($pedidos)) { return 0; }
    try {
        $pdo->beginTransaction();
        // El filtro de tipo también acá: borrar es lo último que debería poder cruzarse entre los
        // dos despachos.
        $stmtCorte = $pdo->prepare(
            "DELETE FROM despacho_corte WHERE referencia = :referencia AND parte = :parte" . sqlTipoDespacho('', 'td')
        );
        $stmtProg  = $pdo->prepare(
            "DELETE FROM despacho_programacion WHERE referencia = :referencia AND parte = :parte" . sqlTipoDespacho('', 'td')
        );

        $borrados = 0;
        foreach ($pedidos as $pedido) {
            $params = array_merge(
                [':referencia' => $pedido['referencia'], ':parte' => $pedido['parte']],
                paramsTipoDespacho('td')
            );
            $stmtCorte->execute($params);
            $stmtProg->execute($params);
            $borrados++;
        }
        $pdo->commit();
        return $borrados;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Error en eliminarPedidosDelFlujo: ' . $e->getMessage());
        return false;
    }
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

// Margen de seguridad: la carga nunca puede usar la capacidad completa del vehículo.
// Lo fijó el usuario (2026-08-19): "se requiere que sobren tres toneladas de peso".
//
// DEPENDE DEL TIPO desde el 2026-08-28: los vehículos chicos bajan a 600 kg. Con 3.000 kg
// parejos, un Turbo de 5.500 kg quedaba en 2.500 útiles y un Sencillo de 9.300 en 6.300 — más
// de la mitad de su capacidad se iba en margen, que no es lo que el margen pretende. En los
// grandes (Botellero y Tractomula, de 32.000) los 3.000 kg siguen siendo menos del 10%.
//
// La comparación es SIN distinguir mayúsculas y por el nombre del tipo, que es como los carga
// el usuario en el modal de vehículos ("Turbo", "Sencillo"). Si algún día se escribe distinto,
// cae en el margen grande, que es el lado seguro para equivocarse.
const MARGENES_SEGURIDAD_POR_TIPO = ['turbo' => 600, 'sencillo' => 600];
const MARGEN_SEGURIDAD_POR_DEFECTO = 3000;

function margenSeguridadDespachoKg($tipoVehiculo = null) {
    $clave = mb_strtolower(trim((string) $tipoVehiculo), 'UTF-8');
    return MARGENES_SEGURIDAD_POR_TIPO[$clave] ?? MARGEN_SEGURIDAD_POR_DEFECTO;
}

// Cuánto puede cargar de verdad un vehículo de esa capacidad. El tipo es opcional para no
// romper a quien no lo tenga a mano; sin él se aplica el margen grande.
function capacidadUtilDespacho($capacidadKg, $tipoVehiculo = null) {
    return max(0, (float) $capacidadKg - margenSeguridadDespachoKg($tipoVehiculo));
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
function dividirPedidoPorCapacidad($pdo, $referencia, $capacidadKg, $idUsuario = null, $tipoVehiculo = null) {
    $util = capacidadUtilDespacho($capacidadKg, $tipoVehiculo);
    if ($util <= 0) {
        return ['error' => 'Ese vehículo no supera el margen de seguridad, así que no puede cargar nada.'];
    }

    // DE QUÉ OPERACIÓN ES ESTE PEDIDO. Hay que resolverlo antes de tocar nada, porque dividir no
    // es una consulta: borra las líneas del corte y las vuelve a insertar partidas. Sin esta
    // decisión, un despachador de Nacionales que mandara la referencia de un pedido de Locales
    // —el formulario la manda, y una referencia puede existir en los dos tipos— se lo llevaba
    // puesto: las filas del otro desaparecían y volvían marcadas como suyas.
    //
    // Quien tiene tipo solo puede dividir lo suyo. Quien no lo tiene (el Administrador) hereda el
    // tipo del propio pedido; y si la misma referencia existe en las dos operaciones, se niega en
    // vez de mezclarlas: el peso de los dos pedidos juntos repartiría los envíos mal, y las filas
    // resultantes no serían de ninguno de los dos.
    $tipoDelUsuario = tipoDespachoActual();
    if ($tipoDelUsuario !== null) {
        $tipoDelPedido = $tipoDelUsuario;
    } else {
        $stmtTipos = $pdo->prepare(
            "SELECT DISTINCT tipo_despacho FROM despacho_corte WHERE referencia = :referencia"
        );
        $stmtTipos->execute([':referencia' => $referencia]);
        $tipos = $stmtTipos->fetchAll(PDO::FETCH_COLUMN);

        if (count($tipos) > 1) {
            return ['error' => 'Esa referencia existe en Nacionales y en Locales. '
                             . 'Hay que dividirla desde la operación que corresponda, no desde acá.'];
        }
        $tipoDelPedido = $tipos[0] ?? null;
    }

    // El recorte se arma una vez y se usa en las cuatro consultas: la que lee y las tres que
    // escriben. Que una sola se olvidara bastaría para volver a abrir el agujero.
    $filtroTipo = $tipoDelPedido === null ? '' : ' AND tipo_despacho = :tipo_filtro';
    $paramTipo  = $tipoDelPedido === null ? [] : [':tipo_filtro' => $tipoDelPedido];

    // Todas las líneas del pedido, sin importar en qué parte estén hoy: se rearma desde cero.
    $stmt = $pdo->prepare(
        "SELECT c.*, cs.unidades_por_caja, cs.peso_bruto_kg
         FROM despacho_corte c
         LEFT JOIN catalogo_sku cs ON cs.sku = c.material
         WHERE c.referencia = :referencia"
        . ($tipoDelPedido === null ? '' : ' AND c.tipo_despacho = :tipo_filtro')
    );
    $stmt->execute([':referencia' => $referencia] + $paramTipo);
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
            $pdo->prepare("UPDATE despacho_corte SET parte = '' WHERE referencia = :r" . $filtroTipo)
                ->execute([':r' => $referencia] + $paramTipo);
            $pdo->commit();
            return ['partes' => 1, 'lineas_divididas' => 0, 'sin_maestra' => $sinMaestra];
        }

        // Se reescriben las líneas del pedido: una fila por (línea, envío).
        $originales = [];
        foreach ($lineas as $l) { $originales[(int) $l['id_corte']] = $l; }

        $pdo->prepare("DELETE FROM despacho_corte WHERE referencia = :r" . $filtroTipo)
            ->execute([':r' => $referencia] + $paramTipo);

        $insertar = $pdo->prepare(
            "INSERT INTO despacho_corte
                (creado_el, fecha_documento, solicitante, razon_social, valor_neto, asesor_comercial,
                 material, texto_breve, cantidad, referencia, medio_pago, dia_juliano,
                 fecha_fabricacion, ruta, parte, id_usuario_carga, tipo_despacho)
             VALUES (:creado_el, :fecha_documento, :solicitante, :razon_social, :valor_neto, :asesor,
                     :material, :texto_breve, :cantidad, :referencia, :medio_pago, :dia_juliano,
                     :fecha_fabricacion, :ruta, :parte, :id_usuario, :tipo_despacho)"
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
                    // El tipo sale de la fila ORIGINAL, no de quien está dividiendo: un pedido no
                    // cambia de operación por partirse en dos envíos. Con tipoDespachoParaGuardar()
                    // un Administrador dividiendo un pedido de Locales lo dejaba sin tipo, y así
                    // desaparecía de las dos pantallas en vez de quedar en la suya.
                    ':tipo_despacho'     => $o['tipo_despacho'],
                ]);
            }
        }

        // La programación vieja del pedido sin dividir ya no aplica: sus partes se programan solas
        $pdo->prepare("DELETE FROM despacho_programacion WHERE referencia = :r AND parte = ''" . $filtroTipo)
            ->execute([':r' => $referencia] + $paramTipo);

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
    // distrito = barrio y poblacion = municipio (así los nombra la hoja BD Clientes de SAP)
    // El JOIN a catalogo_sku es para el peso: misma fórmula verificada contra el Excel que usa
    // todo el módulo (cajas = cantidad / unidades_por_caja; peso = cajas * peso_bruto_kg), acá
    // calculada ANTES del corte para poder recomendar vehículo al elegir pedidos en esta pantalla.
    // La ZONA de reparto es la misma que usan Programación y Facturación para ordenar la ruta
    // (ver sqlZonaCliente), así que conviene verla ya acá, al elegir qué pedidos entran al corte.
    $sql = "SELECT p.*, cl.nombre1 AS cliente_nombre1, cl.nombre2 AS cliente_nombre2,
                   cl.distrito AS barrio, cl.poblacion AS municipio,
                   " . sqlZonaCliente('cl') . " AS zona,
                   cs.unidades_por_caja, cs.peso_bruto_kg
            FROM despacho_pedidos p
            LEFT JOIN despacho_clientes cl ON cl.deudor = p.solicitante" . sqlTipoDespacho('cl', 'td_cl') . "
            LEFT JOIN catalogo_sku cs ON cs.sku = p.material
            WHERE 1 = 1" . sqlTipoDespacho('p', 'td') . "
            ORDER BY p.documento_comercial ASC, p.id_detalle ASC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge(paramsTipoDespacho('td'), paramsTipoDespacho('td_cl')));
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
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
                'barrio'              => $f['barrio'],
                'municipio'           => $f['municipio'],
                'zona'                => $f['zona'],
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
                'peso'                => 0.0,
                'cajas'               => 0.0,
                // true si ALGUNA línea no tiene el SKU en catalogo_sku: el peso del pedido queda
                // subestimado (esa línea aporta 0), hay que avisarlo al recomendar vehículo.
                'peso_incompleto'     => false,
                'lineas'              => [],
            ];
        }

        $unidadesPorCaja = (int) ($f['unidades_por_caja'] ?? 0);
        if ($unidadesPorCaja > 0) {
            $cajasLinea = (float) $f['cantidad'] / $unidadesPorCaja;
            $pedidos[$codigo]['peso']  += $cajasLinea * (float) ($f['peso_bruto_kg'] ?? 0);
            $pedidos[$codigo]['cajas'] += $cajasLinea;
        } else {
            $pedidos[$codigo]['peso_incompleto'] = true;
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
        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT documento_comercial) AS pedidos, COUNT(*) AS lineas,
                    COALESCE(SUM(total), 0) AS total
             FROM despacho_pedidos WHERE 1 = 1" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(paramsTipoDespacho('td'));
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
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

// Borra los pedidos cargados y devuelve cuántas líneas se fueron.
//
// FILTRA POR TIPO DE DESPACHO, igual que todo lo demás en este módulo, y no es un detalle: quien
// es de Locales borra los pedidos de Locales y nada más. Sin ese filtro, vaciar desde Locales se
// llevaría también el día entero de Nacionales, que ni aparece en su pantalla — el peor borrado
// posible, el que uno no ve.
//
// Solo toca `despacho_pedidos`. Lo que ya se pasó al corte, a programación o a un Formato A
// tiene sus propias filas y se queda: esta pantalla es el export crudo de SAP del día, no la
// fuente de lo que ya avanzó en el flujo.
function vaciarPedidosDespacho($pdo) {
    try {
        $stmt = $pdo->prepare(
            "DELETE FROM despacho_pedidos WHERE 1 = 1" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->rowCount();
    } catch (PDOException $e) {
        error_log('Error en vaciarPedidosDespacho: ' . $e->getMessage());
        return 0;
    }
}
// Documentos de Pedidos que YA tienen líneas en el corte. Mira la referencia sin importar la
// `parte`: si un pedido se dividió en varios envíos, sus partes siguen siendo el mismo pedido.
function documentosYaEnCorte($pdo, array $documentos) {
    $documentos = array_values(array_filter(array_map('strval', $documentos), 'strlen'));
    if (empty($documentos)) { return []; }

    $marcadores = implode(',', array_fill(0, count($documentos), '?'));
    try {
        $tipo = tipoDespachoActual();
        $filtroTipo = $tipo === null ? '' : ' AND tipo_despacho = ?';
        $stmt = $pdo->prepare(
            "SELECT DISTINCT referencia FROM despacho_corte WHERE referencia IN ({$marcadores}){$filtroTipo}"
        );
        $valores = $documentos;
        if ($tipo !== null) { $valores[] = $tipo; }
        $stmt->execute($valores);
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
                 material, texto_breve, cantidad, referencia, medio_pago, parte, id_usuario_carga,
                 tipo_despacho)
            SELECT p.creado_el, p.fecha_documento, p.solicitante, p.nombre_cliente, p.total,
                   p.asesor_comercial, p.material, p.denominacion, p.cantidad, p.documento_comercial,
                   NULLIF(TRIM(LEADING '0' FROM COALESCE(p.condicion_pago, '')), ''), '', :id_usuario,
                   :tipo_despacho
            FROM despacho_pedidos p
            WHERE p.documento_comercial = :documento" . sqlTipoDespacho('p', 'td');

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare($sql);
        foreach ($porAnexar as $documento) {
            $stmt->execute(array_merge(
                [':id_usuario' => $idUsuario, ':documento' => $documento,
                 ':tipo_despacho' => tipoDespachoParaGuardar()],
                paramsTipoDespacho('td')
            ));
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

// ---------------------------------------------------------------------------------------------
// PUENTE CON BODEGA: dónde está guardado cada SKU de un pedido.
//
// Es la columna UBICACIÓN/POSICION que la hoja "Facturacion" del Excel calculaba por línea, y lo
// que necesita quien arma el picking: saber a qué pasillo ir a buscar cada producto.
//
// El cruce es `despacho_pedidos.material` / `despacho_corte.material` = `detalle_posiciones.sku_producto`.
// Un mismo SKU puede estar en VARIAS posiciones (lotes y vencimientos distintos), así que devuelve
// un array de ubicaciones por SKU, no una sola.
//
// `cantidad_cajas` viene igual aunque hoy esté en 0 en todas las estibas cargadas: cuando se
// empiece a llenar, la columna ya la muestra sin tocar nada.
function ubicacionesPorSku($pdo, array $skus) {
    $skus = array_values(array_unique(array_filter(array_map('strval', $skus), 'strlen')));
    if (empty($skus)) { return []; }

    $marcadores = implode(',', array_fill(0, count($skus), '?'));
    $sql = "SELECT d.sku_producto                AS sku,
                   po.ubicacion, po.pasillo, po.seccion_fisica,
                   d.lote, d.cantidad_cajas, d.estiba_completa, d.fecha_vencimiento,
                   d.observaciones,
                   pr.estado, pr.nombre_producto,
                   cs.unidades_por_caja, cs.cajas_por_estiba
            FROM detalle_posiciones d
            JOIN posiciones po      ON po.id_posicion = d.id_posicion
            LEFT JOIN productos pr  ON pr.id = d.id_producto
            LEFT JOIN catalogo_sku cs ON cs.sku = d.sku_producto
            WHERE d.sku_producto IN ({$marcadores})
            ORDER BY d.sku_producto, po.pasillo, po.ubicacion";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($skus);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en ubicacionesPorSku: ' . $e->getMessage());
        return [];
    }

    $porSku = [];
    foreach ($filas as $f) {
        $porSku[$f['sku']][] = $f;
    }
    return $porSku;
}

// Solo el estado "Disponible" se puede despachar. Bloqueado, Defectuoso o En Control De Calidad
// están físicamente en la posición pero no se pueden cargar, y quien hace el picking tiene que
// verlo antes de ir hasta el pasillo.
function ubicacionDespachable(array $ubicacion) {
    return strcasecmp(trim((string) ($ubicacion['estado'] ?? '')), 'Disponible') === 0;
}

// Cuántas cajas hay en UNA estiba. Es la convención de todo el sistema (ver describirEstiba() y el
// export de Posiciones): si está marcada como completa, lleva una estiba entera y su número sale
// de la maestra (`cajas_por_estiba`); si es parcial, vale lo que diga `cantidad_cajas`.
// Devuelve null cuando no se puede saber — que NO es lo mismo que cero.
function cajasDeLaEstiba(array $u) {
    if (!empty($u['estiba_completa'])) {
        $porEstiba = (int) ($u['cajas_por_estiba'] ?? 0);
        return $porEstiba > 0 ? (float) $porEstiba : null;
    }
    $cajas = (float) ($u['cantidad_cajas'] ?? 0);
    return $cajas > 0 ? $cajas : null;
}

// Resumen de stock de UN sku a partir de sus ubicaciones (las que devuelve ubicacionesPorSku).
// Suma TODAS las estibas sin importar lote ni vencimiento, que es lo que se pidió.
//
// Separa tres situaciones que se confunden fácil y significan cosas distintas:
//   · agotado          -> el SKU no está en ninguna posición
//   · sin_cantidad     -> está ubicado y disponible, pero nadie cargó cuántas cajas hay
//   · unidades = N     -> hay N unidades listas para despachar
// Las estibas cuyo producto no está "Disponible" NO suman: se listan aparte en `novedades`,
// porque están físicamente ahí pero no se pueden cargar.
function resumenStockSku(array $ubicaciones) {
    $resumen = [
        'unidades'      => 0.0,
        'cajas'         => 0.0,
        'estibas'       => count($ubicaciones),
        'sin_cantidad'  => false,   // hay disponibles pero sin cantidad cargada
        'novedades'     => [],      // estado => ['unidades' => n, 'estibas' => n]
    ];

    foreach ($ubicaciones as $u) {
        $cajas           = cajasDeLaEstiba($u);
        $unidadesPorCaja = (int) ($u['unidades_por_caja'] ?? 0);
        $unidades        = ($cajas !== null && $unidadesPorCaja > 0) ? $cajas * $unidadesPorCaja : null;

        if (ubicacionDespachable($u)) {
            if ($unidades === null) {
                $resumen['sin_cantidad'] = true;
            } else {
                $resumen['unidades'] += $unidades;
                $resumen['cajas']    += $cajas;
            }
            continue;
        }

        $estado = trim((string) ($u['estado'] ?? '')) ?: 'Sin estado';
        if (!isset($resumen['novedades'][$estado])) {
            $resumen['novedades'][$estado] = ['unidades' => 0.0, 'estibas' => 0];
        }
        $resumen['novedades'][$estado]['estibas']++;
        if ($unidades !== null) { $resumen['novedades'][$estado]['unidades'] += $unidades; }
    }

    return $resumen;
}

function obtenerVehiculosDespacho($pdo, $soloActivos = true) {
    // Locales lleva placas concretas y Nacionales tipos sin placa: son dos flotas distintas
    // aunque compartan tabla, y verse entre sí llevaba a editar el vehículo del otro.
    $sql = "SELECT * FROM despacho_vehiculos WHERE 1 = 1"
        . ($soloActivos ? " AND activo = 1" : "")
        . sqlTipoDespacho('', 'td')
        . " ORDER BY tipo, placa";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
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
        $stmt = $pdo->prepare(
            "SELECT * FROM despacho_vehiculos WHERE id_vehiculo = :id" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge([':id' => (int) $id], paramsTipoDespacho('td')));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerVehiculoDespachoPorId: ' . $e->getMessage());
        return null;
    }
}

function existePlacaVehiculo($pdo, $placa, $excluirId = null) {
    try {
        if ($excluirId !== null) {
            // La placa solo tiene que ser única DENTRO de cada operación: que Locales tenga una
            // placa no debería impedirle a Nacionales registrar la suya.
            $stmt = $pdo->prepare(
                "SELECT 1 FROM despacho_vehiculos WHERE placa = :placa AND id_vehiculo <> :id"
                . sqlTipoDespacho('', 'td')
            );
            $stmt->execute(array_merge([':placa' => $placa, ':id' => (int) $excluirId], paramsTipoDespacho('td')));
        } else {
            $stmt = $pdo->prepare(
                "SELECT 1 FROM despacho_vehiculos WHERE placa = :placa" . sqlTipoDespacho('', 'td')
            );
            $stmt->execute(array_merge([':placa' => $placa], paramsTipoDespacho('td')));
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

    // La placa es OPCIONAL: sin ella el registro es un "vehículo genérico", que solo aporta su
    // capacidad para calcular si un pedido entra. Es la única forma que tiene Despacho
    // Nacionales, donde el camión lo pone el transportador y la placa recién se sabe el día del
    // despacho. Lo obligatorio es el tipo.
    if ($tipo === '') {
        return ['error' => 'Falta el tipo de vehículo.', 'codigo' => 'vacio'];
    }
    if ($capacidad <= 0) {
        return ['error' => 'La capacidad tiene que ser mayor que cero.', 'codigo' => 'capacidad_invalida'];
    }

    return [
        ':placa'        => $placa !== '' ? $placa : null,
        ':tipo'         => $tipo,
        ':capacidad_kg' => $capacidad,
        ':activo'       => !empty($datos['activo']) ? 1 : 0,
    ];
}

function crearVehiculoDespacho($pdo, array $datos) {
    $campos = datosVehiculoDespachoParaSql($datos);
    if (isset($campos['error'])) { return $campos; }

    if ($campos[':placa'] !== null && existePlacaVehiculo($pdo, $campos[':placa'])) {
        return ['error' => 'Esa placa ya está registrada.', 'codigo' => 'placa_duplicada'];
    }

    try {
        $pdo->prepare(
            "INSERT INTO despacho_vehiculos (placa, tipo, capacidad_kg, activo, tipo_despacho)
             VALUES (:placa, :tipo, :capacidad_kg, :activo, :tipo_despacho)"
        )->execute($campos + [':tipo_despacho' => tipoDespachoParaGuardar()]);
        return ['id_vehiculo' => (int) $pdo->lastInsertId(), 'placa' => $campos[':placa']];
    } catch (PDOException $e) {
        error_log('Error en crearVehiculoDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar el vehículo.', 'codigo' => 'bd'];
    }
}

function actualizarVehiculoDespacho($pdo, $id, array $datos) {
    $campos = datosVehiculoDespachoParaSql($datos);
    if (isset($campos['error'])) { return $campos; }

    $actual = obtenerVehiculoDespachoPorId($pdo, $id);
    if (!$actual) {
        return ['error' => 'Ese vehículo no existe.', 'codigo' => 'invalid_id'];
    }

    // Despacho Nacionales no ve el campo Placa, así que su formulario NO manda esa clave. Ese
    // caso tiene que CONSERVAR la placa que el vehículo ya tenía: la flota es una sola y
    // compartida con Locales, y borrarla desde una pantalla que ni siquiera la muestra sería
    // destruir el dato de otro. Distinto es mandarla vacía a propósito (Locales borrando la
    // placa de un vehículo genérico), que sí la deja en NULL.
    if (!array_key_exists('placa', $datos)) {
        $campos[':placa'] = $actual['placa'];
    }
    if ($campos[':placa'] !== null && existePlacaVehiculo($pdo, $campos[':placa'], $id)) {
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
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM despacho_programacion WHERE id_vehiculo = :id" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge([':id' => (int) $id], paramsTipoDespacho('td')));
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en pedidosUsandoVehiculo: ' . $e->getMessage());
        return 0;
    }
}

function eliminarVehiculoDespacho($pdo, $id) {
    try {
        $stmt = $pdo->prepare(
            "DELETE FROM despacho_vehiculos WHERE id_vehiculo = :id" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge([':id' => (int) $id], paramsTipoDespacho('td')));
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('Error en eliminarVehiculoDespacho: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------------------------------------
// FACTURACIÓN — réplica de la hoja "Facturacion" del Excel (2026-08-25).
//
// Es el MOTOR del archivo: una fila por LÍNEA de pedido (producto), no por pedido. Sus columnas
// A-K son el pegado del corte y de la L en adelante todo es fórmula. Acá se calcula lo mismo en
// una sola consulta.
//
// Equivalencias exactas verificadas leyendo las fórmulas del archivo:
//   M  Peso producto      = BD Productos col 11  → catalogo_sku.peso_bruto_kg (por CAJA)
//   N  Embalaje           = BD Productos col 5   → catalogo_sku.unidades_por_caja
//   O  C/U P              = Cantidad / Embalaje  → cajas
//   Q  Total/Peso         = O * M                → cajas * peso por caja
//   R  Zona               = BD Clientes col 19   → despacho_clientes.denominacion
//   S  Municipio          = col 12               → poblacion
//   T  Barrio             = col 13               → distrito
//   U  Razon Social       = col 7                → nombre2
//   AA VENCIMIENTO        = col 8                → nombre22 (es un requisito DEL CLIENTE, tipo
//                                                  "MAYOR 4 MESES"; el nombre de la columna
//                                                  engaña, no es una fecha del producto)
//   AB UNIDADES POR CAJA  = hoja SKU col 3       → mismo dato que N, por otra fuente
//   AD CAJAS X ESTIBA     = hoja SKU col 4       → catalogo_sku.cajas_por_estiba
//   AF EMBALAJE2          = INT(cajas / cajas_por_estiba)        → estibas enteras
//   AG ESTIBAS COMPLETAS  = AF * AD              → cajas que van en estiba completa
//   AH SALDOS             = cajas - AG           → cajas sueltas
//   AI ESTIBAS            = AG / AD              → cantidad de estibas completas
//   V/W/X Placa,Secuencia,Observaciones          → despacho_programacion
//
// COLUMNAS DEL EXCEL QUE NO SE REPLICAN, y por qué (no es olvido):
//   P  "Total/Caja" y AC "CANTIDAD CAJAS" son el MISMO cálculo que O ("C/U P"): tres columnas con
//      el mismo número. Acá va una sola, "Cajas".
//   AB duplica N por otra fuente (hoja SKU vs BD Productos). Acá hay una sola maestra.
//   AE "ESTIBAS X CAJA" es la versión decimal de AI (0,0208 estibas); AI es la útil.
//   L  "Clavefactura" es Zona&RazonSocial, una llave auxiliar para los VLOOKUP del Excel.
//   Z  "FECHA DE VENCIMIENTO" está ROTA en el archivo: su fórmula devuelve el MEDIO DE PAGO.
//   AJ "CICLICOS" apunta a un libro externo que no vino: da #N/A en todas las filas.
//   AN "RUTA" es =CORTE!#REF!: da #REF! en todas las filas.
//   Y "PASILLO", AL "POSICION" y AM "OBSEVACION" salen de columnas de la hoja UB que están
//      VACÍAS en los 898 SKU del archivo, así que valen 0 en todo el Excel.
//   AK "UBICACIÓN" sí se replica, pero MEJOR: el Excel la saca de una lista fija por SKU, y acá
//      sale de dónde está la estiba de verdad (detalle_posiciones), que es dato vivo.
function obtenerFacturacion($pdo, array $filtros = [], $pagina = 1, $porPagina = 100) {
    $pagina    = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset    = ($pagina - 1) * $porPagina;

    $condiciones = [];
    $params = [];

    if (!empty($filtros['busqueda'])) {
        $condiciones[] = "(c.referencia LIKE :b1 OR c.material LIKE :b2 OR c.texto_breve LIKE :b3
                           OR c.razon_social LIKE :b4 OR cl.nombre2 LIKE :b5 OR c.solicitante LIKE :b6)";
        $comodin = '%' . trim($filtros['busqueda']) . '%';
        foreach (range(1, 6) as $n) { $params[":b{$n}"] = $comodin; }
    }
    if (!empty($filtros['placa'])) {
        $condiciones[] = "p.placa = :fplaca";
        $params[':fplaca'] = $filtros['placa'];
    }
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "c.tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
        $params += paramsTipoDespacho('td_cl');
    }
    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

    // Las cuentas de estibas van en SQL para no traer 11.000 filas a PHP solo para dividirlas.
    $sqlCajas   = "CASE WHEN cs.unidades_por_caja > 0 THEN c.cantidad / cs.unidades_por_caja ELSE 0 END";
    $sqlEstibas = "CASE WHEN cs.unidades_por_caja > 0 AND cs.cajas_por_estiba > 0
                        THEN FLOOR(({$sqlCajas}) / cs.cajas_por_estiba) ELSE 0 END";

    $desde = "FROM despacho_corte c
              LEFT JOIN catalogo_sku cs ON cs.sku = c.material
              LEFT JOIN despacho_clientes cl ON cl.deudor = c.solicitante"
              . sqlTipoDespacho('cl', 'td_cl') . "
              LEFT JOIN despacho_programacion p
                     ON p.referencia = c.referencia AND p.parte = c.parte
              {$where}";

    try {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) {$desde}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $sql = "SELECT
                    c.fecha_documento,
                    c.creado_el                       AS fecha_liberacion,
                    c.referencia,
                    c.parte,
                    c.solicitante,
                    c.razon_social                    AS nombre1,
                    c.material,
                    c.texto_breve                     AS denominacion,
                    c.cantidad                        AS unidades,
                    c.valor_neto                      AS venta,
                    c.asesor_comercial                AS vendedor,
                    -- La columna se llamó `medio_pago` por error al montar el importador: en la
                    -- hoja CORTE del Excel la columna K se llama LOTE y eso es lo que trae
                    -- (números de lote como '69', no formas de pago). Se renombra en la salida y
                    -- no en la tabla para no romper el resto del módulo.
                    c.medio_pago                      AS lote,
                    cs.peso_bruto_kg                  AS peso_producto,
                    cs.unidades_por_caja              AS embalaje,
                    cs.cajas_por_estiba,
                    {$sqlCajas}                       AS cajas,
                    -- En el Excel, C/U P (col O), Total/Caja (col P) y CANTIDAD CAJAS (col AC)
                    -- son la MISMA cuenta escrita tres veces: cantidad / unidades por caja. Se
                    -- replican las tres para que la tabla se lea igual que el documento.
                    {$sqlCajas}                       AS cu_p,
                    {$sqlCajas}                       AS total_caja,
                    ({$sqlCajas}) * COALESCE(cs.peso_bruto_kg, 0) AS peso,
                    " . sqlZonaCliente('cl') . "       AS zona,
                    cl.poblacion                      AS municipio,
                    cl.distrito                       AS barrio,
                    COALESCE(cl.nombre2, c.razon_social) AS razon_social,
                    cl.nombre22                       AS vencimiento_cliente,
                    p.placa,
                    p.consecutivo                     AS secuencia,
                    p.observacion                     AS observaciones,
                    {$sqlEstibas}                     AS estibas,
                    ({$sqlEstibas}) * COALESCE(cs.cajas_por_estiba, 0) AS estibas_completas,
                    ({$sqlCajas}) - (({$sqlEstibas}) * COALESCE(cs.cajas_por_estiba, 0)) AS saldos,
                    -- ESTIBAS X CAJA (col AE): la fracción exacta de estiba, sin redondear. No es
                    -- lo mismo que ESTIBAS (col AI), que es la parte entera. Cuando el SKU no
                    -- tiene cajas por estiba en la maestra, el Excel deja las cajas tal cual.
                    CASE WHEN cs.cajas_por_estiba > 0
                         THEN ({$sqlCajas}) / cs.cajas_por_estiba
                         ELSE ({$sqlCajas}) END       AS estibas_x_caja
                {$desde}
                ORDER BY c.referencia ASC, c.material ASC
                LIMIT {$porPagina} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerFacturacion: ' . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
    }

    // La ubicación se resuelve aparte, igual que en productosDelPedidoParaFormatoA: sale de dónde
    // está la estiba realmente, no de una lista fija por SKU como en el Excel.
    //
    // De la misma estiba salen las cuatro columnas de ubicación del documento:
    //   PASILLO (col Y)              -> posiciones.pasillo
    //   UBICACIÓN (col AK)           -> el texto "PASILLO n", que es lo que la hoja UB guarda
    //   POSICION (col AL)            -> posiciones.ubicacion, el código exacto (ej. AAM1N1A1)
    //   FECHA DE VENCIMIENTO (col Z) -> detalle_posiciones.fecha_vencimiento
    // En el Excel, PASILLO y POSICION salen vacías porque su hoja UB no tiene esas dos columnas
    // cargadas; acá sí hay dato, así que se llenan.
    if ($filas) {
        $ubicaciones = ubicacionesPorSku($pdo, array_column($filas, 'material'));
        foreach ($filas as $i => $f) {
            $posiciones = $ubicaciones[$f['material']] ?? [];
            $elegida = null;
            foreach ($posiciones as $pos) {
                if (ubicacionDespachable($pos)) { $elegida = $pos; break; }
            }
            if ($elegida === null && $posiciones) { $elegida = $posiciones[0]; }
            $filas[$i]['ubicacion']         = !empty($elegida['pasillo']) ? 'PASILLO ' . $elegida['pasillo'] : null;
            $filas[$i]['pasillo']           = $elegida['pasillo'] ?? null;
            $filas[$i]['posicion']          = $elegida['ubicacion'] ?? null;
            $filas[$i]['fecha_vencimiento'] = $elegida['fecha_vencimiento'] ?? null;
        }
    }

    return [
        'filas'         => $filas,
        'total'         => $total,
        'pagina_actual' => $pagina,
        'total_paginas' => max(1, (int) ceil($total / $porPagina)),
    ];
}

// Todas las líneas que pasan el filtro, sin paginar — para la exportación a Excel. Se apoya en
// obtenerFacturacion() en vez de repetir la consulta: si mañana cambia una columna o una fórmula,
// cambia en un solo lugar y el Excel sale igual que la pantalla.
//
// Exporta lo que se está viendo (mismo filtro y mismo recorte por tipo de despacho), no la tabla
// entera: un botón que baja algo distinto de lo que muestra la pantalla es una trampa.
function obtenerFacturacionParaExportar($pdo, array $filtros = []) {
    $resultado = obtenerFacturacion($pdo, $filtros, 1, PHP_INT_MAX);
    return $resultado['filas'];
}

// Totales del día para la cabecera de Facturación. Se calculan sobre TODAS las líneas que pasan el
// filtro, no solo sobre la página que se está viendo — si no, el resumen cambiaría al pasar de
// página y no serviría para cuadrar contra el Excel.
function totalesFacturacion($pdo, array $filtros = []) {
    $condiciones = [];
    $params = [];

    if (!empty($filtros['busqueda'])) {
        $condiciones[] = "(c.referencia LIKE :b1 OR c.material LIKE :b2 OR c.texto_breve LIKE :b3
                           OR c.razon_social LIKE :b4 OR cl.nombre2 LIKE :b5 OR c.solicitante LIKE :b6)";
        $comodin = '%' . trim($filtros['busqueda']) . '%';
        foreach (range(1, 6) as $n) { $params[":b{$n}"] = $comodin; }
    }
    if (!empty($filtros['placa'])) {
        $condiciones[] = "p.placa = :fplaca";
        $params[':fplaca'] = $filtros['placa'];
    }
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "c.tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
        $params += paramsTipoDespacho('td_cl');
    }
    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

    $sqlCajas = "CASE WHEN cs.unidades_por_caja > 0 THEN c.cantidad / cs.unidades_por_caja ELSE 0 END";

    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)                              AS lineas,
                    COUNT(DISTINCT c.referencia)          AS pedidos,
                    COUNT(DISTINCT c.material)            AS materiales,
                    COALESCE(SUM(c.cantidad), 0)          AS unidades,
                    COALESCE(SUM({$sqlCajas}), 0)         AS cajas,
                    COALESCE(SUM(({$sqlCajas}) * COALESCE(cs.peso_bruto_kg, 0)), 0) AS peso,
                    COALESCE(SUM(c.valor_neto), 0)        AS venta,
                    SUM(CASE WHEN cs.sku IS NULL THEN 1 ELSE 0 END) AS sin_maestra
             FROM despacho_corte c
             LEFT JOIN catalogo_sku cs ON cs.sku = c.material
             LEFT JOIN despacho_clientes cl ON cl.deudor = c.solicitante" . sqlTipoDespacho('cl', 'td_cl') . "
             LEFT JOIN despacho_programacion p
                    ON p.referencia = c.referencia AND p.parte = c.parte
             {$where}"
        );
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log('Error en totalesFacturacion: ' . $e->getMessage());
        return [];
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

// Detalle PRODUCTO POR PRODUCTO de un pedido, con las cuentas de la hoja "Formato Auditor" del
// Excel — la lista con la que se arma el picking.
//
// Fórmulas tomadas literalmente de la hoja "Facturacion" (columnas AB a AH):
//     CANTIDAD CAJAS       = cantidad / unidades_por_caja                (AC)
//     EMBALAJE2            = INT(cajas / cajas_por_estiba)              (AF)  -> estibas enteras
//     ESTIBAS COMPLETAS    = estibas_enteras * cajas_por_estiba         (AG)  -> cajas que van en estiba armada
//     SALDOS               = cajas - estibas_completas                  (AH)  -> cajas sueltas
// Si el SKU no tiene cargadas las cajas por estiba, el Excel cae al IFERROR y deja 0: acá se hace
// lo mismo, todas las cajas cuentan como saldo.
//
// LOTE y FECHA DE VENCIMIENTO salen de la estiba realmente ubicada en bodega. En el Excel esas dos
// columnas vienen mal cableadas (la fórmula de "FECHA DE VENCIMIENTO" devuelve el MEDIO DE PAGO),
// así que se usó el dato real en vez de copiar el error.
function productosDelPedidoParaFormatoA($pdo, $referencia, $parte = '') {
    $sql = "SELECT c.material, c.texto_breve, c.cantidad,
                   cs.unidades_por_caja, cs.cajas_por_estiba, cs.ean13
            FROM despacho_corte c
            LEFT JOIN catalogo_sku cs ON cs.sku = c.material
            WHERE c.referencia = :referencia AND c.parte = :parte" . sqlTipoDespacho('c', 'td') . "
            ORDER BY c.material";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge(
            [':referencia' => $referencia, ':parte' => $parte],
            paramsTipoDespacho('td')
        ));
        $lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en productosDelPedidoParaFormatoA: ' . $e->getMessage());
        return [];
    }
    if (!$lineas) { return []; }

    $ubicaciones = ubicacionesPorSku($pdo, array_column($lineas, 'material'));

    $resultado = [];
    foreach ($lineas as $l) {
        $unidadesPorCaja = (int) ($l['unidades_por_caja'] ?? 0);
        $cajasPorEstiba  = (int) ($l['cajas_por_estiba'] ?? 0);

        $cajas = $unidadesPorCaja > 0 ? ((float) $l['cantidad'] / $unidadesPorCaja) : 0.0;
        $cajasEstibas = $cajasPorEstiba > 0 ? (floor($cajas / $cajasPorEstiba) * $cajasPorEstiba) : 0.0;
        $cajasSaldos  = $cajas - $cajasEstibas;

        // De las posiciones donde está el SKU se toma la primera despachable; si ninguna lo es, la
        // primera que haya, para que igual quede constancia de dónde está.
        $posiciones = $ubicaciones[$l['material']] ?? [];
        $elegida = null;
        foreach ($posiciones as $p) {
            if (ubicacionDespachable($p)) { $elegida = $p; break; }
        }
        if ($elegida === null && $posiciones) { $elegida = $posiciones[0]; }

        $resultado[] = [
            'material'          => $l['material'],
            'ean13'             => $l['ean13'],
            'texto_breve'       => $l['texto_breve'],
            'lote'              => $elegida['lote'] ?? null,
            'fecha_vencimiento' => $elegida['fecha_vencimiento'] ?? null,
            // "PASILLO 10", igual que la columna UBICACIÓN de la hoja
            'ubicacion'         => !empty($elegida['pasillo']) ? 'PASILLO ' . $elegida['pasillo'] : null,
            // El código de la posición exacta ("A-01-02"), que NO es lo mismo que la columna
            // UBICACIÓN de arriba: esa dice el pasillo, esta dice el hueco dentro del pasillo.
            // La tabla de Picking de Nacionales las muestra como dos columnas separadas.
            'posicion'          => $elegida['ubicacion'] ?? null,
            'unidades'          => (float) $l['cantidad'],
            'cajas'             => $cajas,
            'cajas_estibas'     => $cajasEstibas,
            'cajas_saldos'      => $cajasSaldos,
        ];
    }
    return $resultado;
}

// ---------------------------------------------------------------------------------------------
// DOCUMENTOS DE RUTA: las hojas RUTERO, PLANILLAS, INFORME, PRIORIDADES y Trazabilidad del Excel.
//
// Las tres primeras son la MISMA lista (los pedidos de un vehículo, en orden de entrega) mostrada
// con distintas columnas según para quién es el papel:
//   · RUTERO    -> para el conductor: a qué clientes va, dónde quedan, cuánto lleva
//   · PLANILLAS -> para el cliente: firma y horas de entrega (columnas en blanco, se llenan a mano)
//   · INFORME   -> para comercial: agrega vendedor y el valor de la venta
// Por eso comparten origen y solo cambia la vista.
// ---------------------------------------------------------------------------------------------

// Pedidos de un vehículo EN ORDEN DE ENTREGA. obtenerPedidosDespacho() ordena por zona/barrio
// (que es lo que sirve para armar la ruta); acá ya está armada y lo que manda es el consecutivo.
// Los pedidos sin consecutivo van al final, no primeros: todavía no tienen lugar en la ruta.
function obtenerRutaDeVehiculo($pdo, $placa) {
    $placa = trim((string) $placa);
    if ($placa === '') { return []; }

    $pedidos = obtenerPedidosDespacho($pdo, ['placa' => $placa]);
    usort($pedidos, 'compararOrdenDeEntrega');
    return $pedidos;
}

// El orden de la ruta: por consecutivo, y los que no tienen van al final. Lo comparten la ruta en
// vivo y la que se rehace desde el Historial (rutaDeFormatoA), para que el mismo despacho no se
// imprima en un orden distinto según de qué pantalla salga.
function compararOrdenDeEntrega($a, $b) {
    $ca = $a['consecutivo'];
    $cb = $b['consecutivo'];
    if ($ca === null && $cb === null) { return strcmp((string) $a['referencia'], (string) $b['referencia']); }
    if ($ca === null) { return 1; }
    if ($cb === null) { return -1; }
    return (int) $ca <=> (int) $cb;
}

// Totales de una ruta, para el pie del RUTERO y del INFORME
function totalesRuta(array $pedidos) {
    $t = ['clientes' => count($pedidos), 'peso' => 0.0, 'cajas' => 0.0, 'valor' => 0.0];
    foreach ($pedidos as $p) {
        $t['peso']  += (float) $p['peso'];
        $t['cajas'] += (float) $p['cajas'];
        $t['valor'] += (float) $p['valor_pedido'];
    }
    return $t;
}

// Parte los pedidos del día en los dos estados que le importan a la pantalla de Programación:
// los que TODAVÍA NO tienen vehículo y los que ya lo tienen. Devuelve cada grupo con sus totales
// ya sumados, para no recorrer la lista otra vez desde la vista ni desde el PDF.
//
// El corte es por PLACA asignada. Ojo: NO es lo mismo que "pendiente" en el sentido de la pantalla
// de Pedidos Pendientes, que mira el flag `despachado` (un pedido puede estar programado y todavía
// no haber salido). Son dos estados distintos y conviven a propósito.
//
// Los programados salen ordenados por placa y consecutivo, que es el orden de la ruta; los
// pendientes conservan el orden en que vinieron (el más pesado primero, que es como se priorizan).
function agruparPedidosPorProgramacion(array $pedidos) {
    $grupos = [
        'pendientes'  => ['pedidos' => [], 'peso' => 0.0, 'cajas' => 0.0, 'valor' => 0.0],
        'programados' => ['pedidos' => [], 'peso' => 0.0, 'cajas' => 0.0, 'valor' => 0.0],
    ];

    foreach ($pedidos as $p) {
        $clave = trim((string) ($p['placa'] ?? '')) === '' ? 'pendientes' : 'programados';
        $grupos[$clave]['pedidos'][] = $p;
        $grupos[$clave]['peso']  += (float) $p['peso'];
        $grupos[$clave]['cajas'] += (float) $p['cajas'];
        $grupos[$clave]['valor'] += (float) $p['valor_pedido'];
    }

    usort($grupos['programados']['pedidos'], function ($a, $b) {
        $cmp = strcmp((string) $a['placa'], (string) $b['placa']);
        if ($cmp !== 0) { return $cmp; }
        // Sin consecutivo van al final de su placa, no al principio
        $ca = $a['consecutivo'] === null ? PHP_INT_MAX : (int) $a['consecutivo'];
        $cb = $b['consecutivo'] === null ? PHP_INT_MAX : (int) $b['consecutivo'];
        return $ca <=> $cb;
    });

    return $grupos;
}
// Reparte los pedidos de la pantalla Pedidos en las DOS bandas que muestra esa vista, y que son
// también las dos secciones del informe en Excel:
//
//   · programados: ya tiene vehículo asignado en Programación, O ya tiene un Formato A vigente.
//     Lo segundo es lo que hace falta para no perder de vista lo YA DESPACHADO: al despachar,
//     eliminarPedidosDelFlujo() borra el pedido del corte y de la programación, así que el único
//     rastro que queda es su Formato A en Historial de Pedidos.
//   · pendientes: todo lo demás — se haya anexado al corte o no.
//
// Devuelve también el mapa de Formato A vigente porque la tarjeta lo necesita para distinguir
// "despachado" de "en corte", y así se consulta una sola vez.
//
// Vive en el modelo y no en la vista porque la usan dos caminos (la pantalla y la exportación a
// Excel): si la regla estuviera duplicada, el archivo descargado y lo que se ve podrían discrepar.
function clasificarPedidosPorProgramacion($pdo, array $pedidos) {
    $enElCorte = obtenerPedidosDespacho($pdo);

    $conVehiculo = [];
    foreach (agruparPedidosPorProgramacion($enElCorte)['programados']['pedidos'] as $p) {
        $conVehiculo[$p['referencia']] = true;
    }
    $conFormatoAVigente = pedidosConFormatoARegistrado($pdo);

    // Lo que se programó del viaje, para poder mostrarlo también en la tarjeta de Pedidos sin
    // repetir la consulta. Un pedido partido en varias partes tiene una fila por parte: se queda
    // con la primera que traiga dato, que es lo que se ve en la tarjeta (el pedido, no la parte).
    $programacion = [];
    foreach ($enElCorte as $p) {
        $ref = $p['referencia'];
        if (!isset($programacion[$ref])) { $programacion[$ref] = []; }
        foreach (['zona_destino', 'dia_proyectado', 'cita'] as $campo) {
            if (empty($programacion[$ref][$campo]) && !empty($p[$campo])) {
                $programacion[$ref][$campo] = $p[$campo];
            }
        }
    }

    $grupos = ['pendientes' => [], 'programados' => []];
    foreach ($pedidos as $ped) {
        $doc = $ped['documento_comercial'];
        $yaProgramado = isset($conVehiculo[$doc])
            || isset($conFormatoAVigente[claveFormatoAPedido($doc, '')]);
        $grupos[$yaProgramado ? 'programados' : 'pendientes'][] = $ped;
    }

    return $grupos + ['formato_a_vigente' => $conFormatoAVigente, 'programacion' => $programacion];
}

// PRIORIDADES PARA CARGUE: un renglón por vehículo con lo que hay que saber en el muelle.
//
// "Orden de cargue" y "Auxiliares" NO se calculan: en el Excel se escriben a mano (el orden del
// archivo real no sigue ni el peso ni las cajas, es criterio del encargado), así que acá van como
// columnas en blanco para llenar sobre el papel impreso.
//
// "Destino" sí se deduce: es el municipio al que va la mayor parte de la carga del vehículo.
function obtenerPrioridadesCargue($pdo) {
    $porPlaca = [];
    foreach (obtenerPedidosDespacho($pdo) as $p) {
        if (empty($p['placa'])) { continue; }
        $placa = $p['placa'];

        if (!isset($porPlaca[$placa])) {
            $porPlaca[$placa] = [
                'placa'         => $placa,
                'tipo_vehiculo' => $p['tipo_vehiculo'],
                'capacidad_kg'  => $p['capacidad_kg'],
                'pedidos'       => 0,
                'peso'          => 0.0,
                'cajas'         => 0.0,
                'municipios'    => [],   // municipio => peso acumulado
            ];
        }

        $porPlaca[$placa]['pedidos']++;
        $porPlaca[$placa]['peso']  += (float) $p['peso'];
        $porPlaca[$placa]['cajas'] += (float) $p['cajas'];

        $municipio = trim((string) ($p['municipio'] ?? ''));
        if ($municipio !== '') {
            $porPlaca[$placa]['municipios'][$municipio] =
                ($porPlaca[$placa]['municipios'][$municipio] ?? 0) + (float) $p['peso'];
        }
    }

    foreach ($porPlaca as $placa => $v) {
        // El destino es el municipio que más peso concentra, no el primero que apareció
        arsort($v['municipios']);
        $porPlaca[$placa]['destino'] = $v['municipios'] ? array_key_first($v['municipios']) : '';
        $porPlaca[$placa]['destinos_distintos'] = count($v['municipios']);
        unset($porPlaca[$placa]['municipios']);
    }

    ksort($porPlaca);
    return array_values($porPlaca);
}

// TRAZABILIDAD: el detalle más fino del despacho — una fila por (vehículo, cliente, producto).
// Responde "este producto, ¿en qué camión salió y para qué cliente?", que es justo lo que se
// pregunta cuando hay un reclamo o una devolución.
//
// Se llama ...DeDespacho y no obtenerTrazabilidad() a secas porque el módulo de Trazabilidad
// tiene su propia función con ese nombre, que responde otra cosa completamente distinta (el
// historial de acciones de los usuarios). Convivieron mucho tiempo sin cruzarse, hasta que un
// archivo cargó los dos modelos en la misma petición y PHP cortó con "Cannot redeclare".
//
// Las cuentas de estibas/saldos son las mismas fórmulas de la hoja "Facturacion" ya verificadas
// (ver productosDelPedidoParaFormatoA), acá resueltas en SQL porque son miles de filas y hacerlo
// pedido por pedido en PHP sería una consulta por cada uno.
function obtenerTrazabilidadDeDespacho($pdo, array $placas = []) {
    $placas = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $placas)), 'strlen')));

    $condiciones = ["p.placa IS NOT NULL", "p.placa <> ''"];
    if (tipoDespachoActual() !== null) { $condiciones[] = "c.tipo_despacho = :td"; }
    $params = [];
    if ($placas) {
        $marcadores = [];
        foreach ($placas as $i => $pl) {
            $marcadores[] = ":placa{$i}";
            $params[":placa{$i}"] = $pl;
        }
        $condiciones[] = 'p.placa IN (' . implode(',', $marcadores) . ')';
    }
    $where = 'WHERE ' . implode(' AND ', $condiciones);
    $params += paramsTipoDespacho('td');

    // cajas = cantidad / unidades_por_caja
    // estibas completas = INT(cajas / cajas_por_estiba) * cajas_por_estiba   (saldos = resto)
    $sqlCajas = "CASE WHEN cs.unidades_por_caja > 0 THEN c.cantidad / cs.unidades_por_caja ELSE 0 END";
    $sqlEstibas = "CASE WHEN cs.unidades_por_caja > 0 AND cs.cajas_por_estiba > 0
                        THEN FLOOR((c.cantidad / cs.unidades_por_caja) / cs.cajas_por_estiba) * cs.cajas_por_estiba
                        ELSE 0 END";

    $sql = "SELECT p.placa,
                   p.consecutivo,
                   c.referencia,
                   c.parte,
                   c.material,
                   c.texto_breve                              AS denominacion,
                   COALESCE(cl.nombre2, c.razon_social)       AS cliente,
                   cl.poblacion                               AS municipio,
                   c.cantidad                                 AS unidades,
                   {$sqlCajas}                                AS cajas,
                   {$sqlEstibas}                              AS cajas_estibas,
                   ({$sqlCajas}) - ({$sqlEstibas})            AS cajas_saldos
            FROM despacho_corte c
            INNER JOIN despacho_programacion p ON p.referencia = c.referencia AND p.parte = c.parte
            LEFT JOIN catalogo_sku cs          ON cs.sku = c.material
            LEFT JOIN despacho_clientes cl     ON cl.deudor = c.solicitante
            {$where}
            ORDER BY p.placa ASC, p.consecutivo DESC, c.material ASC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerTrazabilidad: ' . $e->getMessage());
        return [];
    }
}

// ---------------------------------------------------------------------------------------------
// CONSOLIDADO COMERCIAL (hoja "ConsolidadoComercia" del Excel).
//
// Es la vista complementaria del Picking: Picking abre el vehículo cliente por cliente, y esto lo
// consolida POR SKU. Sirve para bajar cada producto del rack UNA sola vez con el total del camión,
// en vez de ir y volver por cada cliente.
//
// La dinámica del Excel (verificada leyendo pivotTable6.xml + pivotCacheDefinition2.xml, con
// fuente en la hoja "Facturacion") tiene:
//   · filas  = Material (campo 5) + Denominación (campo 6)
//   · datos  = PIEZAS (campo 7 = "Cantidad de pedido en unidades") y
//              Total/CajaS (campo 15 = "Total/Caja", o sea cantidad / unidades_por_caja)
//   · filtros = Placa (campo 21, admite varias) y OBSEVACION (campo 38)
//
// Sobre el filtro OBSEVACION: sale de `VLOOKUP(Material, UB!A:D, 4, 0)`, es decir la columna
// "Categoria" de la hoja UB — que está VACÍA en los 898 SKU del archivo. Por eso en el Excel vale
// 0 para todo y no filtra nada: se omitió acá a propósito, no por olvido.
//
// $placas vacío = todas las placas programadas (equivale al "(Varios elementos)" del Excel).
function obtenerConsolidadoComercial($pdo, array $placas = []) {
    $formula = sqlPesoCajasDespacho();

    $placas = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $placas)), 'strlen')));

    // El JOIN a programación es el que trae la placa; sin filtro entran todos los pedidos del corte
    // que tengan una asignada (los que no, no van en ningún camión todavía).
    $condiciones = ["p.placa IS NOT NULL", "p.placa <> ''"];
    if (tipoDespachoActual() !== null) { $condiciones[] = "c.tipo_despacho = :td"; }
    $params = [];
    if ($placas) {
        $marcadores = [];
        foreach ($placas as $i => $pl) {
            $marcadores[] = ":placa{$i}";
            $params[":placa{$i}"] = $pl;
        }
        $condiciones[] = 'p.placa IN (' . implode(',', $marcadores) . ')';
    }
    $where = 'WHERE ' . implode(' AND ', $condiciones);
    $params += paramsTipoDespacho('td');

    $sql = "SELECT c.material,
                   MAX(c.texto_breve)   AS denominacion,
                   MAX(cs.ean13)        AS ean13,
                   SUM(c.cantidad)      AS piezas,
                   {$formula['cajas']}  AS cajas,
                   {$formula['peso']}   AS peso,
                   COUNT(DISTINCT CONCAT(c.referencia, '|', c.parte)) AS pedidos,
                   COUNT(DISTINCT p.placa)                            AS vehiculos,
                   SUM(CASE WHEN cs.sku IS NULL THEN 1 ELSE 0 END)    AS lineas_sin_maestra
            FROM despacho_corte c
            LEFT JOIN catalogo_sku cs         ON cs.sku = c.material
            INNER JOIN despacho_programacion p ON p.referencia = c.referencia AND p.parte = c.parte
            {$where}
            GROUP BY c.material
            ORDER BY c.material ASC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerConsolidadoComercial: ' . $e->getMessage());
        return [];
    }
}

// Fila "Total general" de la hoja.
function totalesConsolidadoComercial(array $filas) {
    $t = ['skus' => count($filas), 'piezas' => 0.0, 'cajas' => 0.0, 'peso' => 0.0, 'sin_maestra' => 0];
    foreach ($filas as $f) {
        $t['piezas'] += (float) $f['piezas'];
        $t['cajas']  += (float) $f['cajas'];
        $t['peso']   += (float) $f['peso'];
        if ((int) $f['lineas_sin_maestra'] > 0) { $t['sin_maestra']++; }
    }
    return $t;
}

// ---------------------------------------------------------------------------------------------
// PICKING: la lista de alistamiento de UN vehículo (hoja "Formato PIKING" del Excel).
//
// Es una dinámica agrupada por Placa → Secuencia (el consecutivo de entrega) con subtotales, y de
// ella sale el documento imprimible "FORMATO P" que se le entrega al alistador.
//
// A diferencia de Formato A, esto NO se congela: el picking se arma sobre el corte del día, antes
// de despachar. Se calcula en vivo a propósito — si se corrige una línea del corte, la lista de
// alistamiento tiene que reflejarlo enseguida.
//
// Reutiliza productosDelPedidoParaFormatoA() para las cuentas de cajas/estibas/saldos: son las
// mismas fórmulas de la hoja "Facturacion" y ya están verificadas contra el Excel.
function obtenerPickingPorPlaca($pdo, $placa) {
    $placa = trim((string) $placa);
    if ($placa === '') { return []; }

    $grupos = [];
    foreach (obtenerPedidosDespacho($pdo, ['placa' => $placa]) as $p) {
        $lineas = productosDelPedidoParaFormatoA($pdo, $p['referencia'], $p['parte']);
        if (!$lineas) { continue; }

        // La columna "PLACA" de la hoja muestra el mismo identificador de vehículo que el
        // recuadro "CLASE DE VEHICULO" del Formato A (tipo + número + zona en Nacionales, la
        // placa sola en Locales) — pedido del usuario, 2026-08-27: antes mostraba solo el número
        // o la placa cruda ("5"), sin decir de qué vehículo se trataba.
        $claseVehiculo = claseVehiculoFormatoA($p + ['tipo_despacho' => tipoDespachoActual()]);

        // El número suelto que Programación le asigna al vehículo (el mismo "5" con el que se
        // filtra esta pantalla). En Nacionales la tabla lo muestra aparte, en la columna ORDEN DE
        // VEHÍCULO, porque PLACA pasó a llevar la descripción completa de arriba.
        $ordenVehiculo = trim((string) ($p['placa'] ?? ''));

        $grupos[] = armarGrupoPicking($p, $lineas, $claseVehiculo, $ordenVehiculo);
    }

    return ordenarGruposPicking($grupos);
}

// Un cliente del picking: sus líneas con los datos de pedido que la hoja repite en cada una, y su
// subtotal. Lo usan el picking en vivo y el que se rehace desde el Historial (pickingDeFormatoA):
// el Formato P sale del mismo helper en los dos casos, así que los grupos tienen que llegarle
// con la misma forma.
//
// $pedido trae consecutivo, referencia, parte, cliente, municipio, barrio y medio_pago.
function armarGrupoPicking(array $pedido, array $lineas, $claseVehiculo, $ordenVehiculo) {
    $totales = ['cajas_estibas' => 0.0, 'cajas_saldos' => 0.0, 'unidades' => 0.0];
    foreach ($lineas as $i => $l) {
        // Datos que viven a nivel de pedido y la hoja repite en cada línea
        $lineas[$i]['placa']          = $claseVehiculo;
        $lineas[$i]['orden_vehiculo'] = $ordenVehiculo;
        $lineas[$i]['consecutivo']    = $pedido['consecutivo'];
        $lineas[$i]['razon_social']   = $pedido['cliente'];
        $lineas[$i]['medio_pago']     = $pedido['medio_pago'];
        $lineas[$i]['referencia']     = $pedido['referencia'];

        $totales['cajas_estibas'] += $l['cajas_estibas'];
        $totales['cajas_saldos']  += $l['cajas_saldos'];
        $totales['unidades']      += $l['unidades'];
    }

    return [
        'consecutivo'    => $pedido['consecutivo'],
        'referencia'     => $pedido['referencia'],
        'parte'          => $pedido['parte'],
        'placa'          => $claseVehiculo,
        'orden_vehiculo' => $ordenVehiculo,
        'cliente'        => $pedido['cliente'],
        'municipio'      => $pedido['municipio'],
        'barrio'         => $pedido['barrio'],
        'medio_pago'     => $pedido['medio_pago'],
        'lineas'         => $lineas,
        'totales'        => $totales,
    ];
}

// La hoja lista de la última secuencia de la ruta a la primera (24, 23, 22...): el alistador
// carga en orden inverso al de entrega, así el primer cliente queda accesible en la puerta.
function ordenarGruposPicking(array $grupos) {
    usort($grupos, function ($a, $b) {
        return (int) $b['consecutivo'] <=> (int) $a['consecutivo'];
    });
    return $grupos;
}

// Totales del vehículo entero, para el encabezado de la pantalla y del FORMATO P.
function totalesPicking(array $grupos) {
    $t = ['clientes' => count($grupos), 'lineas' => 0, 'cajas_estibas' => 0.0, 'cajas_saldos' => 0.0, 'unidades' => 0.0];
    foreach ($grupos as $g) {
        $t['lineas']        += count($g['lineas']);
        $t['cajas_estibas'] += $g['totales']['cajas_estibas'];
        $t['cajas_saldos']  += $g['totales']['cajas_saldos'];
        $t['unidades']      += $g['totales']['unidades'];
    }
    return $t;
}

// El recuadro "CLASE DE VEHICULO" de la hoja. En el Excel de Nacionales esa celda es
// =VLOOKUP(pedido, Programacion!E:L, 8) — o sea, la columna donde Programación junta las tres
// cosas que identifican al viaje: TIPO, NÚMERO y ZONA ("SENCILLO 3 PAMPLONA CUCUTA SARAVENA").
// Acá se arma con los tres campos por separado, en ese orden.
//
// Para Locales el recuadro sigue mostrando la placa, que es como identifican su vehículo.
// Va en el modelo y no en la vista porque la usan tres caminos (PDF, modal por AJAX y pruebas):
// si la regla estuviera duplicada, tarde o temprano una de las tres imprimiría otra cosa.
function claseVehiculoFormatoA(array $f) {
    if (($f['tipo_despacho'] ?? '') !== 'Nacionales') {
        return trim((string) ($f['placa'] ?? ''));
    }
    $partes = [];
    foreach (['tipo_vehiculo', 'placa', 'zona_destino'] as $campo) {
        $v = trim((string) ($f[$campo] ?? ''));
        if ($v !== '') { $partes[] = $v; }
    }
    // La hoja impresa va toda en mayúsculas; el tipo se guarda como "Tractomula"
    return mb_strtoupper(implode(' ', $partes), 'UTF-8');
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
                (placa, tipo_vehiculo, zona_destino, conductor, empresa_transportadora, proceso, auditor,
                 fecha_programacion, fecha_cargue, hora_inicio_cargue, hora_fin_cargue, hora_despacho,
                 tipo_carga, tipo_carroceria, precintos_instalados, temperatura_entrada,
                 temperatura_salida, muelle_cargue, observaciones, id_usuario_registro, tipo_despacho)
             VALUES
                (:placa, :tipo_vehiculo, :zona_destino, :conductor, :empresa_transportadora, :proceso, :auditor,
                 :fecha_programacion, :fecha_cargue, :hora_inicio_cargue, :hora_fin_cargue, :hora_despacho,
                 :tipo_carga, :tipo_carroceria, :precintos_instalados, :temperatura_entrada,
                 :temperatura_salida, :muelle_cargue, :observaciones, :id_usuario, :tipo_despacho)"
        );
        $campoOpcional = function ($clave) use ($cabecera) {
            $valor = trim((string) ($cabecera[$clave] ?? ''));
            return $valor === '' ? null : $valor;
        };

        // Tres campos que la hoja del Excel resuelve sola y el formulario nunca preguntó, así que
        // salían en blanco al imprimir:
        //   · PROCESO: en el Excel es la constante "AUDITOR" (la otra opción de esa lista es
        //     PICKING, que es el otro formato). Nunca se escribe a mano. Aplica a los DOS tipos de
        //     despacho: el Formato A es el proceso de auditoría en Locales igual que en Nacionales
        //     (pedido del usuario, 2026-08-27 — antes solo se llenaba para Nacionales).
        //   · FECHA DE PROGRAMACION: en el Excel es =TODAY(). Acá se usa la fecha de hoy, que es
        //     el día en que se registra el formato — y queda fija, no cambia al reimprimir. Mismo
        //     criterio para los dos tipos.
        //   · ZONA DE DESTINO: sigue siendo SOLO de Nacionales — Locales no tiene ese campo en su
        //     programación (ver modal_transporte.php), así que no hay nada que copiar.
        $esNacionales = tipoDespachoActual() === 'Nacionales';
        $zonaDestino  = null;
        $proceso      = $campoOpcional('proceso') ?? 'AUDITOR';
        $fechaProg    = $campoOpcional('fecha_programacion') ?? date('Y-m-d');
        if ($esNacionales) {
            foreach ($pedidos as $p) {
                $z = trim((string) ($p['zona_destino'] ?? ''));
                if ($z !== '') { $zonaDestino = $z; break; }
            }
        }

        $stmtHeader->execute([
            ':placa'                  => $placa,
            ':tipo_vehiculo'          => $campoOpcional('tipo_vehiculo'),
            ':zona_destino'           => $zonaDestino,
            ':conductor'              => $campoOpcional('conductor'),
            ':empresa_transportadora' => $campoOpcional('empresa_transportadora'),
            ':proceso'                => $proceso,
            ':auditor'                => $campoOpcional('auditor'),
            ':fecha_programacion'     => $fechaProg,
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
            ':tipo_despacho'          => tipoDespachoParaGuardar(),
        ]);
        $idFormatoA = (int) $pdo->lastInsertId();

        // Barrio, observación, vendedor, fecha, valor y M. Pago no salen en la hoja del Formato A:
        // se guardan para que el Historial pueda rehacer el Rutero, el Informe y el Picking de
        // este despacho cuando el corte ya no los tenga (ver rutaDeFormatoA y pickingDeFormatoA).
        $stmtDetalle = $pdo->prepare(
            "INSERT INTO despacho_formato_a_detalle
                (id_formato_a, referencia, parte, consecutivo, codigo_cliente, cliente, destino, peso, cajas,
                 barrio, observacion, vendedor, fecha_liberacion, valor_pedido, medio_pago)
             VALUES (:id_formato_a, :referencia, :parte, :consecutivo, :codigo_cliente, :cliente, :destino, :peso, :cajas,
                 :barrio, :observacion, :vendedor, :fecha_liberacion, :valor_pedido, :medio_pago)"
        );
        foreach ($pedidos as $p) {
            $stmtDetalle->execute([
                ':id_formato_a'     => $idFormatoA,
                ':referencia'       => $p['referencia'],
                ':parte'            => $p['parte'],
                ':consecutivo'      => $p['consecutivo'],
                ':codigo_cliente'   => $p['codigo_cliente'],
                ':cliente'          => $p['cliente'],
                ':destino'          => $p['municipio'],
                ':peso'             => $p['peso'],
                ':cajas'            => $p['cajas'],
                ':barrio'           => $p['barrio'],
                ':observacion'      => $p['observacion'],
                ':vendedor'         => $p['vendedor'],
                ':fecha_liberacion' => $p['fecha_liberacion'],
                ':valor_pedido'     => $p['valor_pedido'],
                ':medio_pago'       => $p['medio_pago'],
            ]);
        }

        // Y el desglose producto por producto (hoja "Formato Auditor"), congelado igual que el
        // detalle de arriba: el corte se reemplaza a diario y esta lista tiene que seguir
        // describiendo lo que se cargó ese día.
        $stmtProducto = $pdo->prepare(
            "INSERT INTO despacho_formato_a_productos
                (id_formato_a, referencia, parte, consecutivo, material, ean13, texto_breve,
                 lote, fecha_vencimiento, ubicacion, posicion, unidades, cajas, cajas_estibas, cajas_saldos)
             VALUES (:id_formato_a, :referencia, :parte, :consecutivo, :material, :ean13, :texto_breve,
                 :lote, :fecha_vencimiento, :ubicacion, :posicion, :unidades, :cajas, :cajas_estibas, :cajas_saldos)"
        );
        $totalProductos = 0;
        foreach ($pedidos as $p) {
            foreach (productosDelPedidoParaFormatoA($pdo, $p['referencia'], $p['parte']) as $prod) {
                $stmtProducto->execute([
                    ':id_formato_a'      => $idFormatoA,
                    ':referencia'        => $p['referencia'],
                    ':parte'             => $p['parte'],
                    ':consecutivo'       => $p['consecutivo'],
                    ':material'          => $prod['material'],
                    ':ean13'             => $prod['ean13'],
                    ':texto_breve'       => $prod['texto_breve'],
                    ':lote'              => $prod['lote'],
                    ':fecha_vencimiento' => $prod['fecha_vencimiento'],
                    ':ubicacion'         => $prod['ubicacion'],
                    ':posicion'          => $prod['posicion'],
                    ':unidades'          => $prod['unidades'],
                    ':cajas'             => $prod['cajas'],
                    ':cajas_estibas'     => $prod['cajas_estibas'],
                    ':cajas_saldos'      => $prod['cajas_saldos'],
                ]);
                $totalProductos++;
            }
        }

        $pdo->commit();
        return ['id_formato_a' => $idFormatoA, 'lineas' => count($pedidos), 'productos' => $totalProductos];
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
    $actual = $id > 0 ? obtenerFormatoAPorId($pdo, $id) : null;
    if (!$actual) {
        return ['error' => 'Ese control de despacho no existe.', 'codigo' => 'invalid_id'];
    }
    // Un control eliminado ya no se edita: quedó como está en el Historial. No se llega acá desde
    // la interfaz (Formato A no lista los anulados), pero sí por POST directo.
    if (!empty($actual['anulado'])) {
        return ['error' => 'Ese control de despacho está eliminado.', 'codigo' => 'formato_a_anulado'];
    }

    // Solo se escriben las columnas que VIENEN en $datos. Es la diferencia entre "el usuario dejó
    // el campo vacío" (llega la clave con '' -> se guarda NULL, o sea se borra a propósito) y "el
    // formulario ni siquiera tiene ese campo" (no llega -> se deja como está).
    //
    // Importa porque el formulario de editar se redujo a Fecha de Programación y Observaciones:
    // si se actualizaran las 17 columnas siempre, guardar desde ahí borraría conductor, horas,
    // temperaturas y demás de cualquier registro que ya las tuviera cargadas.
    $editables = [
        'tipo_vehiculo', 'conductor', 'empresa_transportadora', 'proceso', 'auditor',
        'fecha_programacion', 'fecha_cargue', 'hora_inicio_cargue', 'hora_fin_cargue',
        'hora_despacho', 'tipo_carga', 'tipo_carroceria', 'precintos_instalados',
        'temperatura_entrada', 'temperatura_salida', 'muelle_cargue', 'observaciones',
    ];

    $asignaciones = [];
    $params = [];
    foreach ($editables as $columna) {
        if (!array_key_exists($columna, $datos)) { continue; }
        $valor = trim((string) $datos[$columna]);
        $asignaciones[] = "{$columna} = :{$columna}";
        $params[":{$columna}"] = $valor === '' ? null : $valor;
    }

    if (!$asignaciones) {
        return ['error' => 'No llegó ningún campo para guardar.', 'codigo' => 'vacio'];
    }

    try {
        $params[':id'] = $id;
        $pdo->prepare(
            "UPDATE despacho_formato_a SET " . implode(', ', $asignaciones)
            . " WHERE id_formato_a = :id" . sqlTipoDespacho('', 'td')
        )->execute($params);
        return ['id_formato_a' => $id];
    } catch (PDOException $e) {
        error_log('Error en actualizarFormatoA: ' . $e->getMessage());
        return ['error' => 'No se pudo guardar el control de despacho.', 'codigo' => 'bd'];
    }
}

// $incluirAnulados = false  -> Formato A: solo los vigentes (lo eliminado desaparece de ahí)
// $incluirAnulados = true   -> Historial de Pedidos: TODOS, también los eliminados desde Formato A
function obtenerFormatoAPaginado($pdo, $busqueda = '', $pagina = 1, $porPagina = 20, $incluirAnulados = false) {
    $pagina    = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset    = ($pagina - 1) * $porPagina;

    // Los paréntesis del OR de la búsqueda son obligatorios: sin ellos el AND de anulado solo
    // aplicaría a la última condición y los registros eliminados reaparecerían al buscar.
    $condiciones = [];
    $params = [];
    if (!$incluirAnulados) {
        $condiciones[] = "f.anulado = 0";
    }
    if (trim($busqueda) !== '') {
        // Además de la cabecera se busca dentro del DETALLE (pedido, cliente y destino): son las
        // columnas que muestran Formato A e Historial, y buscar por lo que se ve en pantalla es lo
        // primero que alguien intenta. Va como EXISTS y no como JOIN para no duplicar despachos
        // cuando varios de sus pedidos coinciden con el texto.
        $condiciones[] = "(f.placa LIKE :b1 OR f.conductor LIKE :b2 OR f.empresa_transportadora LIKE :b3
                           OR EXISTS (SELECT 1 FROM despacho_formato_a_detalle d
                                      WHERE d.id_formato_a = f.id_formato_a
                                        AND (d.referencia LIKE :b4 OR d.cliente LIKE :b5 OR d.destino LIKE :b6)))";
        $comodin = '%' . trim($busqueda) . '%';
        $params = [':b1' => $comodin, ':b2' => $comodin, ':b3' => $comodin,
                   ':b4' => $comodin, ':b5' => $comodin, ':b6' => $comodin];
    }
    if (tipoDespachoActual() !== null) {
        $condiciones[] = "f.tipo_despacho = :td";
        $params += paramsTipoDespacho('td');
    }
    $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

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
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // El listado muestra los pedidos de cada control (N° de factura y cliente), así que hace
        // falta su detalle. Se trae de UNA consulta para toda la página en vez de una por fila.
        if ($filas) {
            $ids = array_column($filas, 'id_formato_a');
            $marcadores = implode(',', array_fill(0, count($ids), '?'));
            $stmtDetalle = $pdo->prepare(
                // Mismo orden descendente que usa la hoja del control (ver obtenerFormatoAPorId):
                // si acá fuera al revés, el mismo control se leería 1,2 en el listado y 2,1 al
                // abrirlo.
                "SELECT id_formato_a, consecutivo, referencia, parte, cliente, destino
                 FROM despacho_formato_a_detalle
                 WHERE id_formato_a IN ({$marcadores})
                 ORDER BY consecutivo DESC, id_detalle DESC"
            );
            $stmtDetalle->execute($ids);

            $porFormato = [];
            foreach ($stmtDetalle->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $porFormato[$d['id_formato_a']][] = $d;
            }
            foreach ($filas as $i => $f) {
                $filas[$i]['pedidos'] = $porFormato[$f['id_formato_a']] ?? [];
            }
        }

        return [
            'filas'         => $filas,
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
        $stmt = $pdo->prepare(
            "SELECT * FROM despacho_formato_a WHERE id_formato_a = :id" . sqlTipoDespacho('', 'td') . " LIMIT 1"
        );
        $stmt->execute(array_merge([':id' => $id], paramsTipoDespacho('td')));
        $cabecera = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cabecera) { return null; }

        // Los clientes van del consecutivo MAYOR al menor (pedido del usuario, 2026-08-26): es el
        // mismo orden descendente en el que ya venía el desglose de productos de más abajo, así
        // que las dos tablas de la hoja se leen en paralelo en vez de al revés una de la otra.
        $stmtDetalle = $pdo->prepare(
            "SELECT * FROM despacho_formato_a_detalle WHERE id_formato_a = :id ORDER BY consecutivo DESC, id_detalle DESC"
        );
        $stmtDetalle->execute([':id' => $id]);
        $cabecera['lineas'] = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);

        // Desglose producto por producto (hoja "Formato Auditor"). Ordenado por consecutivo
        // DESCENDENTE como en el Excel, que lista del último cliente de la ruta al primero.
        $stmtProductos = $pdo->prepare(
            "SELECT * FROM despacho_formato_a_productos
             WHERE id_formato_a = :id
             ORDER BY consecutivo DESC, material ASC"
        );
        $stmtProductos->execute([':id' => $id]);
        $cabecera['productos'] = $stmtProductos->fetchAll(PDO::FETCH_ASSOC);

        return $cabecera;
    } catch (PDOException $e) {
        error_log('Error en obtenerFormatoAPorId: ' . $e->getMessage());
        return null;
    }
}

// ---------------------------------------------------------------------------------------------
// DOCUMENTOS DESDE EL HISTORIAL: el Picking (Formato P) y los Documentos de Ruta de un despacho
// que ya salió.
//
// Esas pantallas calculan en vivo sobre el corte y la programación, y despachar borra las dos
// (ver eliminarPedidosDelFlujo): un camión despachado ya no tiene picking ni rutero que mostrar.
// Lo que sí queda es su Formato A, que congeló los pedidos y el desglose por producto, así que
// los papeles se rehacen desde ahí. Las tres funciones devuelven lo MISMO que sus pares en vivo
// (obtenerRutaDeVehiculo, obtenerPickingPorPlaca, obtenerTrazabilidadDeDespacho) para que las
// mismas pestañas y el mismo helper del PDF sirvan sin cambios.
//
// Reciben el registro ya leído con obtenerFormatoAPorId() y no consultan la base: el Formato A es
// la foto de ese día, y mezclarle datos de hoy la dejaría describiendo otra cosa.
// ---------------------------------------------------------------------------------------------

// Los pedidos del despacho en orden de entrega, con las columnas del Rutero, la Planilla y el
// Informe. Barrio, observación, vendedor, fecha y valor se guardan desde 2026-10-16: en los
// controles anteriores vienen en NULL y esas columnas salen en blanco.
function rutaDeFormatoA(array $formato) {
    $ruta = [];
    foreach ($formato['lineas'] ?? [] as $d) {
        $ruta[] = [
            'consecutivo'      => $d['consecutivo'] !== null ? (int) $d['consecutivo'] : null,
            'referencia'       => $d['referencia'],
            'parte'            => (string) $d['parte'],
            'codigo_cliente'   => $d['codigo_cliente'],
            'cliente'          => $d['cliente'],
            'municipio'        => $d['destino'],
            'barrio'           => $d['barrio'] ?? null,
            'observacion'      => $d['observacion'] ?? null,
            'vendedor'         => $d['vendedor'] ?? null,
            'fecha_liberacion' => $d['fecha_liberacion'] ?? null,
            'medio_pago'       => $d['medio_pago'] ?? null,
            'peso'             => (float) $d['peso'],
            'cajas'            => (float) $d['cajas'],
            'valor_pedido'     => (float) ($d['valor_pedido'] ?? 0),
        ];
    }
    usort($ruta, 'compararOrdenDeEntrega');
    return $ruta;
}

// El picking del despacho, agrupado por cliente: mismos grupos que obtenerPickingPorPlaca().
// Un pedido sin productos guardados no tiene grupo, igual que en vivo.
function pickingDeFormatoA(array $formato) {
    $claseVehiculo = claseVehiculoFormatoA($formato);
    $ordenVehiculo = trim((string) ($formato['placa'] ?? ''));

    $productosPorPedido = [];
    foreach ($formato['productos'] ?? [] as $prod) {
        $productosPorPedido[claveFormatoAPedido($prod['referencia'], $prod['parte'])][] = [
            'material'          => $prod['material'],
            'ean13'             => $prod['ean13'],
            'texto_breve'       => $prod['texto_breve'],
            'lote'              => $prod['lote'],
            'fecha_vencimiento' => $prod['fecha_vencimiento'],
            'ubicacion'         => $prod['ubicacion'],
            'posicion'          => $prod['posicion'] ?? null,
            'unidades'          => (float) $prod['unidades'],
            'cajas'             => (float) $prod['cajas'],
            'cajas_estibas'     => (float) $prod['cajas_estibas'],
            'cajas_saldos'      => (float) $prod['cajas_saldos'],
        ];
    }

    $grupos = [];
    foreach (rutaDeFormatoA($formato) as $pedido) {
        $lineas = $productosPorPedido[claveFormatoAPedido($pedido['referencia'], $pedido['parte'])] ?? [];
        if (!$lineas) { continue; }
        $grupos[] = armarGrupoPicking($pedido, $lineas, $claseVehiculo, $ordenVehiculo);
    }
    return ordenarGruposPicking($grupos);
}

// Una fila por (cliente, producto), con las columnas de la pestaña Trazabilidad.
function trazabilidadDeFormatoA(array $formato) {
    $pedidos = [];
    foreach (rutaDeFormatoA($formato) as $p) {
        $pedidos[claveFormatoAPedido($p['referencia'], $p['parte'])] = $p;
    }

    $filas = [];
    foreach ($formato['productos'] ?? [] as $prod) {
        $pedido = $pedidos[claveFormatoAPedido($prod['referencia'], $prod['parte'])] ?? [];
        $filas[] = [
            'placa'         => $formato['placa'],
            'consecutivo'   => $prod['consecutivo'] !== null ? (int) $prod['consecutivo'] : null,
            'referencia'    => $prod['referencia'],
            'parte'         => (string) $prod['parte'],
            'material'      => $prod['material'],
            'denominacion'  => $prod['texto_breve'],
            'cliente'       => $pedido['cliente'] ?? null,
            'municipio'     => $pedido['municipio'] ?? null,
            'unidades'      => (float) $prod['unidades'],
            'cajas'         => (float) $prod['cajas'],
            'cajas_estibas' => (float) $prod['cajas_estibas'],
            'cajas_saldos'  => (float) $prod['cajas_saldos'],
        ];
    }

    // Mismo orden que la consulta en vivo: del último cliente de la ruta al primero, y por SKU
    usort($filas, function ($a, $b) {
        $cmp = (int) $b['consecutivo'] <=> (int) $a['consecutivo'];
        return $cmp !== 0 ? $cmp : strcmp((string) $a['material'], (string) $b['material']);
    });
    return $filas;
}

// Eliminar desde Formato A es un borrado LÓGICO: el registro se marca como anulado, sale de esa
// pantalla y SIGUE en el Historial de Pedidos (pedido del usuario 2026-08-20). El Historial es el
// registro de lo que realmente se despachó: si un DELETE de verdad pudiera vaciarlo, no serviría
// como histórico. Además la FK del detalle es ON DELETE CASCADE, así que un borrado real se
// llevaba también los pedidos congelados y dejaba el histórico mintiendo.
//
// No hay pantalla para borrar de verdad: si algún día hace falta purgar, es a mano en la base.
// Qué controles del Historial siguen teniendo TODOS sus pedidos en el flujo de trabajo.
// Devuelve un conjunto [id_formato_a => true] con los que están completos.
//
// Sirve para decidir dónde va el botón de rehacer: un control cuyos pedidos ya no están en
// `despacho_programacion` es uno que ya se despachó (despachar los borra) o al que le falta parte
// de la ruta, y ese es justamente el que se puede rehacer. Se calcula de una sola consulta para
// toda la tabla en vez de preguntar por cada fila.
function formatosAConPedidosEnElFlujo($pdo) {
    try {
        $sql = "SELECT d.id_formato_a,
                       COUNT(*)          AS total,
                       COUNT(p.placa)    AS en_flujo
                FROM despacho_formato_a_detalle d
                INNER JOIN despacho_formato_a f ON f.id_formato_a = d.id_formato_a
                LEFT JOIN despacho_programacion p
                       ON p.referencia = d.referencia AND p.parte = d.parte
                WHERE 1 = 1" . sqlTipoDespacho('f', 'td') . "
                GROUP BY d.id_formato_a";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(paramsTipoDespacho('td'));
        $completos = [];
        foreach ($stmt as $fila) {
            if ((int) $fila['total'] > 0 && (int) $fila['total'] === (int) $fila['en_flujo']) {
                $completos[(int) $fila['id_formato_a']] = true;
            }
        }
        return $completos;
    } catch (PDOException $e) {
        error_log('Error en formatosAConPedidosEnElFlujo: ' . $e->getMessage());
        return [];
    }
}

// La versión de a uno, para el controlador: no hace falta recorrer todo el Historial para
// preguntar por un solo control.
function formatoATieneSusPedidosEnElFlujo($pdo, $id) {
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS total, COUNT(p.placa) AS en_flujo
             FROM despacho_formato_a_detalle d
             INNER JOIN despacho_formato_a f ON f.id_formato_a = d.id_formato_a
             LEFT JOIN despacho_programacion p
                    ON p.referencia = d.referencia AND p.parte = d.parte
             WHERE d.id_formato_a = :id" . sqlTipoDespacho('f', 'td')
        );
        $stmt->execute(array_merge([':id' => (int) $id], paramsTipoDespacho('td')));
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila && (int) $fila['total'] > 0 && (int) $fila['total'] === (int) $fila['en_flujo'];
    } catch (PDOException $e) {
        error_log('Error en formatoATieneSusPedidosEnElFlujo: ' . $e->getMessage());
        return false;
    }
}

// Deshace el despacho desde el Historial: rehace el flujo entero, no solo el borrado del control.
//
// Despachar BORRA las líneas del corte y la programación (ver eliminarPedidosDelFlujo), así que
// restaurar tiene que reconstruirlas. Se puede porque nada se perdió de verdad:
//   · `despacho_pedidos` (el export de SAP) conserva las líneas originales → se vuelven a anexar
//     al corte con anexarPedidosACorte(), igual que la primera vez.
//   · el snapshot del Formato A conserva la placa (cabecera) y el consecutivo de cada pedido
//     (detalle) → con eso se rearma la programación.
// El id_vehiculo no está en el snapshot: se busca por placa en la flota, y si esa placa ya no
// existe queda en NULL, que es lo mismo que tendría un pedido al que solo se le escribió la placa.
//
// LÍMITE CONOCIDO: un pedido que se hubiera DIVIDIDO en partes vuelve como uno solo (parte ''),
// porque anexarPedidosACorte reconstruye desde el pedido original de SAP, que no sabe de esa
// división. Hay que volver a dividirlo si hace falta.
//
// Todo va en una transacción: un flujo a medio rehacer es peor que no haber tocado nada.
function restaurarFormatoA($pdo, $id) {
    $id = (int) $id;
    $formato = obtenerFormatoAPorId($pdo, $id);
    if (!$formato) {
        return ['error' => 'No se encontró ese control de despacho.', 'codigo' => 'invalid_id'];
    }
    // Hay dos formas de que un control quede fuera del flujo y las dos se rehacen igual:
    //   · DESPACHADO: sus pedidos se borraron del corte y de la programación (el control NO queda
    //     anulado, sigue vigente en Formato A).
    //   · ELIMINADO desde Formato A: el control quedó anulado.
    // Si no pasó ninguna de las dos —el control está vigente y sus pedidos siguen en el flujo—
    // no hay nada que rehacer, y así reenviar el enlace no duplica trabajo.
    $estabaAnulado = ((int) ($formato['anulado'] ?? 0) === 1);
    $enElFlujo     = formatoATieneSusPedidosEnElFlujo($pdo, $id);

    if (!$estabaAnulado && $enElFlujo) {
        return ['error' => 'Ese despacho todavía está en el flujo de trabajo, así que no hay nada que rehacer.',
                'codigo' => 'nada_que_rehacer'];
    }

    if ($estabaAnulado) {
        try {
            $pdo->prepare(
                "UPDATE despacho_formato_a SET anulado = 0, fecha_anulacion = NULL
                 WHERE id_formato_a = :id" . sqlTipoDespacho('', 'td')
            )->execute(array_merge([':id' => $id], paramsTipoDespacho('td')));
        } catch (PDOException $e) {
            error_log('Error al desanular el Formato A: ' . $e->getMessage());
            return ['error' => 'No se pudo restaurar el control de despacho.', 'codigo' => 'bd'];
        }
    }

    // Vuelven al corte desde el pedido original de SAP (anexarPedidosACorte ya salta los que
    // siguieran ahí, así que restaurar dos veces no duplica líneas).
    $referencias = [];
    foreach ($formato['lineas'] as $linea) {
        if (!in_array($linea['referencia'], $referencias, true)) { $referencias[] = $linea['referencia']; }
    }
    $anexado = anexarPedidosACorte($pdo, $referencias, null);
    if (isset($anexado['error'])) {
        return ['error' => 'No se pudieron devolver los pedidos al corte.', 'codigo' => 'bd'];
    }

    // Y se les devuelve el vehículo que tenían: placa de la cabecera, consecutivo del detalle.
    $idVehiculo = null;
    try {
        $stmtVeh = $pdo->prepare("SELECT id_vehiculo FROM despacho_vehiculos WHERE placa = :placa LIMIT 1");
        $stmtVeh->execute([':placa' => $formato['placa']]);
        $idVehiculo = $stmtVeh->fetchColumn() ?: null;
    } catch (PDOException $e) {
        error_log('Error al buscar el vehículo al restaurar: ' . $e->getMessage());
    }

    $devueltos = 0;
    foreach ($formato['lineas'] as $linea) {
        $ok = guardarProgramacion($pdo, $linea['referencia'], $linea['parte'], [
            'placa'              => $formato['placa'],
            'consecutivo'        => $linea['consecutivo'],
            'observacion'        => null,
            'id_vehiculo'        => $idVehiculo,
            'cantidad_vehiculos' => 1,
        ], null);
        if ($ok) { $devueltos++; }
    }

    return ['id_formato_a' => $id, 'pedidos_devueltos' => $devueltos,
            'lineas_anexadas' => $anexado['lineas'] ?? 0, 'estaba_anulado' => $estabaAnulado];
}

function eliminarFormatoA($pdo, $id) {
    try {
        $stmt = $pdo->prepare(
            "UPDATE despacho_formato_a
             SET anulado = 1, fecha_anulacion = NOW()
             WHERE id_formato_a = :id AND anulado = 0" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(array_merge([':id' => (int) $id], paramsTipoDespacho('td')));
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('Error en eliminarFormatoA: ' . $e->getMessage());
        return false;
    }
}

// =================================================================================================
// TOTALES DE CABECERA DE CADA PANTALLA
// =================================================================================================
// Los números que van arriba de Clientes, Corte, Formato A e Historial.
//
// Estaban escritos a mano en las cuatro vistas, con `$pdo->query(...)` directo y SIN el recorte
// por tipo. No mostraban filas del otro —la tabla de abajo sí estaba filtrada— pero sí su
// cantidad, que también es información: "1.247 clientes" cuando tenés 12 dice de un vistazo cuánto
// maneja la otra operación.
//
// Se traen acá, donde está la convención del filtro, porque una consulta suelta en una vista es
// justamente la que nadie revisa cuando se audita el módulo.

function contarClientesDespacho($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS clientes,
                    COUNT(DISTINCT CASE WHEN denominacion IS NOT NULL THEN denominacion END) AS zonas
               FROM despacho_clientes
              WHERE 1 = 1" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['clientes' => 0, 'zonas' => 0];
    } catch (PDOException $e) {
        error_log('Error en contarClientesDespacho: ' . $e->getMessage());
        return ['clientes' => 0, 'zonas' => 0];
    }
}

// Totales de TODO el corte cargado, no solo de la página que se está viendo.
function totalesCorteDespacho($pdo) {
    $vacio = ['lineas' => 0, 'pedidos' => 0, 'peso' => 0, 'sin_maestra' => 0];
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS lineas,
                    COUNT(DISTINCT CONCAT(c.referencia, '|', c.parte)) AS pedidos,
                    COALESCE(SUM(CASE WHEN cs.unidades_por_caja > 0
                                      THEN (c.cantidad / cs.unidades_por_caja) * cs.peso_bruto_kg END), 0) AS peso,
                    SUM(CASE WHEN cs.sku IS NULL THEN 1 ELSE 0 END) AS sin_maestra
               FROM despacho_corte c
               LEFT JOIN catalogo_sku cs ON cs.sku = c.material
              WHERE 1 = 1" . sqlTipoDespacho('c', 'td')
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: $vacio;
    } catch (PDOException $e) {
        error_log('Error en totalesCorteDespacho: ' . $e->getMessage());
        return $vacio;
    }
}

// Sin contar los eliminados: en Formato A se listan solo los vigentes (los anulados siguen en el
// Historial).
function contarFormatoAVigentes($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM despacho_formato_a WHERE anulado = 0" . sqlTipoDespacho('', 'td')
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en contarFormatoAVigentes: ' . $e->getMessage());
        return 0;
    }
}

function resumenHistorialDespacho($pdo) {
    $vacio = ['registros' => 0, 'pedidos' => 0, 'peso' => 0, 'anulados' => 0];
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT f.id_formato_a) AS registros,
                    COUNT(d.id_detalle)            AS pedidos,
                    COALESCE(SUM(d.peso), 0)       AS peso,
                    COUNT(DISTINCT CASE WHEN f.anulado = 1 THEN f.id_formato_a END) AS anulados
               FROM despacho_formato_a f
               LEFT JOIN despacho_formato_a_detalle d ON d.id_formato_a = f.id_formato_a
              WHERE 1 = 1" . sqlTipoDespacho('f', 'td')
        );
        $stmt->execute(paramsTipoDespacho('td'));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: $vacio;
    } catch (PDOException $e) {
        error_log('Error en resumenHistorialDespacho: ' . $e->getMessage());
        return $vacio;
    }
}
