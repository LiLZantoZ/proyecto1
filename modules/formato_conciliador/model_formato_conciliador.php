<?php
// modules/formato_conciliador/model_formato_conciliador.php

// Código de responsable por ROL, no por persona — a diferencia de la primera pasada (leyenda fija
// de 4 nombres del Excel original, que no correspondía a ninguna cuenta real del software), ahora
// "Responsable" se llena solo con quien esté logueado y su código sale de su rol. Hoy el módulo
// solo lo puede usar Administrador (permiso 'modulo_formato_conciliador'), así que en la práctica
// esto siempre da 99 — se deja como mapa (no un valor fijo) para no tener que tocar esto si algún
// día se le da acceso a otro rol. El código nunca se confía al cliente: se deriva acá, en el servidor.
function obtenerCodigoResponsablePorRol($nombreRol) {
    $codigosPorRol = [
        'Administrador' => 99,
    ];
    return $codigosPorRol[$nombreRol] ?? 0;
}

// Turno según la hora del servidor al momento de registrar (no la hora de login: alguien puede
// loguearse a las 5am y cargar un registro a las 2pm, lo que importa es cuándo se hizo la carga).
// Rangos pedidos por el usuario: Turno 1 = 6:00-11:59, Turno 2 = 12:00-17:59, Turno 3 = 18:00-23:59.
// El rango 00:00-05:59 no quedó definido explícitamente — se asume Turno 3 (cierre del turno
// nocturno) por ser el más cercano; si en la planta ese tramo pertenece a otro turno, avisar para
// ajustar este mapeo.
function calcularTurnoActual() {
    // Forzamos la zona horaria exacta de Colombia independientemente del servidor
    $fecha_hora = new DateTime("now", new DateTimeZone('America/Bogota'));
    $hora = (int) $fecha_hora->format('Hi');
    
    if ($hora >= 530 && $hora < 1230) return 1;
    if ($hora >= 1230 && $hora < 2100) return 2;
    return 3; // 21:00-23:59 y 00:00-05:29
}

// Estados posibles de un registro del Formato Conciliador. Es la UNICA fuente de verdad: la
// usan el <select> del modal y la validacion del servidor, para que no puedan desincronizarse
// ni se pueda guardar un estado inventado saltandose el formulario.
function obtenerEstadosFormatoConciliador() {
    return ['Disponible', 'En Control De Calidad', 'Fecha Corta', 'Defectuoso'];
}

// Busca un producto existente en Administrar Productos por Sku+lote exacto, para autocompletar
// Descripción y Fecha de Vencimiento en el modal "Agregar Registro". Si hay varias filas con el
// mismo Sku+lote (posiciones distintas), se toma la más reciente — todas comparten la misma
// descripción/fecha por definición (mismo producto físico, mismo lote).
function buscarProductoParaFormatoConciliador($pdo, $sku, $lote) {
    try {
        $stmt = $pdo->prepare(
            "SELECT nombre_producto, fecha_vencimiento
             FROM productos
             WHERE Sku = :sku AND lote = :lote
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([':sku' => $sku, ':lote' => $lote]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    } catch (PDOException $e) {
        error_log("Error en buscarProductoParaFormatoConciliador: " . $e->getMessage());
        return null;
    }
}

// $cajas = cajas completas y $saldos = las unidades que NO alcanzan a formar una caja para ese
// SKU (así se les dice en planta). $cantidad es el total en unidades ya resuelto por el llamador
// (cajas * unidades_por_caja + saldos). El total se GUARDA en vez de calcularse al leer a
// propósito: es la foto de lo que se produjo ese día, y no tiene que cambiar retroactivamente si
// mañana se corrige la maestra de materiales.
function crearRegistroFormatoConciliador($pdo, $fecha, $sku, $descripcion, $lote, $fechaVencimiento, $cajas, $saldos, $cantidad, $responsable, $codigoResponsable, $turno, $novedades, $estado, $idUsuarioRegistro) {
    try {
        $sql = "INSERT INTO formato_conciliador
                    (fecha, sku, descripcion, lote, fecha_vencimiento, cajas, saldos, cantidad, responsable, codigo_responsable, turno, novedades, estado, id_usuario_registro)
                VALUES
                    (:fecha, :sku, :descripcion, :lote, :fecha_vencimiento, :cajas, :saldos, :cantidad, :responsable, :codigo_responsable, :turno, :novedades, :estado, :id_usuario_registro)";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':fecha'              => $fecha,
            ':sku'                => $sku,
            ':descripcion'        => $descripcion,
            ':lote'               => $lote,
            ':fecha_vencimiento'  => $fechaVencimiento ?: null,
            ':cajas'              => $cajas,
            ':saldos'             => $saldos,
            ':cantidad'           => $cantidad,
            ':responsable'        => $responsable,
            ':codigo_responsable' => $codigoResponsable,
            ':turno'              => $turno,
            ':novedades'          => $novedades ?: null,
            ':estado'             => $estado ?: null,
            ':id_usuario_registro' => $idUsuarioRegistro,
        ]);
    } catch (PDOException $e) {
        error_log("Error en crearRegistroFormatoConciliador: " . $e->getMessage());
        return false;
    }
}

// Tope de filas que puede generar un solo envío del formulario. Existe para que un cero de más al
// tipear no meta miles de filas en la tabla. Es la ÚNICA fuente del límite: el atributo max del
// campo y la validación del servidor salen los dos de acá.
function maxEstibasPorRegistro() {
    return 100;
}

// Crea el mismo registro tantas veces como estibas se hayan indicado: cuando una producción sale
// en varias estibas idénticas (mismo SKU, lote, cajas y saldos), se carga una sola vez y el
// formulario dice cuántas son, en vez de repetir la carga a mano.
// Va en una transacción para que no queden 3 filas de 5 si algo falla a mitad de camino.
function crearRegistrosFormatoConciliador($pdo, $fecha, $sku, $descripcion, $lote, $fechaVencimiento, $cajas, $saldos, $cantidad, $responsable, $codigoResponsable, $turno, $novedades, $estado, $idUsuarioRegistro, $cantidadEstibas = 1) {
    $cantidadEstibas = min(maxEstibasPorRegistro(), max(1, (int) $cantidadEstibas));

    try {
        $pdo->beginTransaction();

        for ($i = 0; $i < $cantidadEstibas; $i++) {
            $exito = crearRegistroFormatoConciliador(
                $pdo, $fecha, $sku, $descripcion, $lote, $fechaVencimiento, $cajas, $saldos,
                $cantidad, $responsable, $codigoResponsable, $turno, $novedades, $estado, $idUsuarioRegistro
            );
            if (!$exito) {
                $pdo->rollBack();
                return false;
            }
        }

        $pdo->commit();
        return true;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error en crearRegistrosFormatoConciliador: " . $e->getMessage());
        return false;
    }
}

// Cuántas unidades trae una caja de ese SKU, según la maestra de materiales (catalogo_sku).
// Es lo que permite pasar de "10 cajas + 16 saldos" al total en unidades.
//
// Devuelve null si el SKU no tiene el dato cargado: en ese caso el llamador NO debe inventar la
// conversión — antes el rótulo redondeaba (256 unidades / 24 daba "11 cajas" cuando en realidad
// son 10 cajas y 16 saldos) y esa etiqueta se pega a la estiba.
function obtenerUnidadesPorCaja($pdo, $sku) {
    if (empty($sku)) return null;
    try {
        $stmt = $pdo->prepare('SELECT unidades_por_caja FROM catalogo_sku WHERE sku = :sku LIMIT 1');
        $stmt->execute([':sku' => $sku]);
        $unidadesPorCaja = (int) $stmt->fetchColumn();
        return $unidadesPorCaja > 0 ? $unidadesPorCaja : null;
    } catch (PDOException $e) {
        error_log('Error en obtenerUnidadesPorCaja: ' . $e->getMessage());
        return null;
    }
}

// $filtros acepta las claves: fecha, sku, lote, responsable y general (esta última busca en TODAS
// las demás columnas de la tabla a la vez). Los cuatro primeros se combinan con AND entre sí —
// escribir en dos cajas achica el resultado, no lo amplía.
function obtenerFormatoConciliadorPaginado($pdo, array $filtros, $pagina, $porPagina = 50) {
    $pagina = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset = ($pagina - 1) * $porPagina;
    $valor = function ($clave) use ($filtros) { return trim((string) ($filtros[$clave] ?? '')); };

    // PDO::ATTR_EMULATE_PREPARES=false no permite repetir un placeholder con nombre varias
    // veces en la misma consulta — un placeholder distinto por cada columna que se busca.
    // Las columnas van calificadas con `fc.` porque la consulta principal hace JOIN con
    // catalogo_sku, que también tiene una columna `sku` (sin calificar sería ambigua).
    $condiciones = [];
    $params = [];

    // Fecha: coincidencia exacta, no LIKE. El campo del formulario es un selector de fecha, así
    // que siempre llega en formato ISO y no hay ambigüedad dd/mm vs mm/dd.
    if ($valor('fecha') !== '') {
        $condiciones[] = "fc.fecha = :ffecha";
        $params[':ffecha'] = $valor('fecha');
    }
    foreach (['sku' => 'fc.sku', 'lote' => 'fc.lote', 'responsable' => 'fc.responsable'] as $clave => $columna) {
        if ($valor($clave) !== '') {
            $condiciones[] = "{$columna} LIKE :f{$clave}";
            $params[":f{$clave}"] = '%' . $valor($clave) . '%';
        }
    }

    // Caja general = el resto de las columnas de la tabla. Las fechas se comparan ya formateadas
    // (dd/mm/aaaa) para que se pueda buscar tal como se ve en pantalla, no en formato ISO.
    if ($valor('general') !== '') {
        $columnasResto = [
            'fc.id', 'fc.descripcion', "DATE_FORMAT(fc.fecha_vencimiento, '%d/%m/%Y')",
            'fc.cajas', 'fc.saldos', 'fc.cantidad', 'fc.codigo_responsable',
            'fc.turno', 'fc.novedades', 'fc.estado',
        ];
        $ors = [];
        foreach ($columnasResto as $i => $columna) {
            $ors[] = "{$columna} LIKE :fgen{$i}";
            $params[":fgen{$i}"] = '%' . $valor('general') . '%';
        }
        $condiciones[] = '(' . implode(' OR ', $ors) . ')';
    }

    $condicionBusqueda = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

    try {
        // El COUNT lleva el mismo alias `fc` para que la condición de búsqueda calificada sirva igual
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM formato_conciliador fc {$condicionBusqueda}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        // LIMIT/OFFSET van interpolados directo (no como parámetro): ya están castados a
        // (int) arriba, sin riesgo de inyección.
        // `cajas` y `saldos` ahora son columnas guardadas (cajas completas + saldos), no un
        // cálculo al vuelo: antes se derivaban con ROUND(cantidad / unidades_por_caja) y eso
        // redondeaba mal las cajas incompletas. El JOIN con la maestra queda solo para mostrar
        // cuántas unidades trae una caja de ese SKU.
        $stmt = $pdo->prepare(
            "SELECT fc.id, fc.fecha, fc.sku, fc.descripcion, fc.lote, fc.fecha_vencimiento,
                    fc.cajas, fc.saldos, fc.cantidad,
                    fc.responsable, fc.codigo_responsable, fc.turno,
                    fc.novedades, fc.estado,
                    cs.unidades_por_caja
             FROM formato_conciliador fc
             LEFT JOIN catalogo_sku cs ON cs.sku = fc.sku
             {$condicionBusqueda}
             ORDER BY fc.id DESC
             LIMIT {$porPagina} OFFSET {$offset}"
        );
        $stmt->execute($params);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'filas'          => $filas,
            'total'          => $total,
            'pagina_actual'  => $pagina,
            'total_paginas'  => max(1, (int) ceil($total / $porPagina)),
        ];
    } catch (PDOException $e) {
        error_log("Error en obtenerFormatoConciliadorPaginado: " . $e->getMessage());
        return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
    }
}
?>
