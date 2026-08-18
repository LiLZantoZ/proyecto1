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
    $hora = (int) date('G');
    if ($hora >= 6 && $hora < 12) return 1;
    if ($hora >= 12 && $hora < 18) return 2;
    return 3; // 18:00-23:59 y, por asunción, 00:00-05:59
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

function crearRegistroFormatoConciliador($pdo, $fecha, $sku, $descripcion, $lote, $fechaVencimiento, $cantidad, $responsable, $codigoResponsable, $turno, $novedades, $estado, $idUsuarioRegistro) {
    try {
        $sql = "INSERT INTO formato_conciliador
                    (fecha, sku, descripcion, lote, fecha_vencimiento, cantidad, responsable, codigo_responsable, turno, novedades, estado, id_usuario_registro)
                VALUES
                    (:fecha, :sku, :descripcion, :lote, :fecha_vencimiento, :cantidad, :responsable, :codigo_responsable, :turno, :novedades, :estado, :id_usuario_registro)";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':fecha'              => $fecha,
            ':sku'                => $sku,
            ':descripcion'        => $descripcion,
            ':lote'               => $lote,
            ':fecha_vencimiento'  => $fechaVencimiento ?: null,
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

// Convierte la CANTIDAD de un registro (que está en UNIDADES) al número de CAJAS que
// corresponde, usando `unidades_por_caja` de la maestra de materiales (catalogo_sku).
//
// Confirmado con el Excel original: el registro de SKU 18031 con cantidad 144 y 4 unidades por
// caja da 36 cajas, que es exactamente el "N° Cajas = 36" que muestra la hoja ROTULO.
//
// Devuelve null si no se conoce `unidades_por_caja` para ese SKU — mejor dejar el rótulo en
// blanco que imprimir un número de cajas inventado en una etiqueta que se pega a la estiba.
function calcularCajasDesdeUnidades($pdo, $sku, $cantidadUnidades) {
    if (empty($sku) || !is_numeric($cantidadUnidades)) return null;
    try {
        $stmt = $pdo->prepare('SELECT unidades_por_caja FROM catalogo_sku WHERE sku = :sku LIMIT 1');
        $stmt->execute([':sku' => $sku]);
        $unidadesPorCaja = $stmt->fetchColumn();

        if (!$unidadesPorCaja || (int) $unidadesPorCaja <= 0) return null;
        return (int) round($cantidadUnidades / (int) $unidadesPorCaja);
    } catch (PDOException $e) {
        error_log('Error en calcularCajasDesdeUnidades: ' . $e->getMessage());
        return null;
    }
}

function obtenerFormatoConciliadorPaginado($pdo, $busqueda, $pagina, $porPagina = 50) {
    $pagina = max(1, (int) $pagina);
    $porPagina = max(1, (int) $porPagina);
    $offset = ($pagina - 1) * $porPagina;

    // PDO::ATTR_EMULATE_PREPARES=false no permite repetir un placeholder con nombre varias
    // veces en la misma consulta — un placeholder distinto por cada columna que se busca.
    $condicionBusqueda = '';
    $params = [];
    // Las columnas van calificadas con `fc.` porque la consulta principal hace JOIN con
    // catalogo_sku, que también tiene una columna `sku` (sin calificar sería ambigua).
    if (!empty($busqueda)) {
        $condicionBusqueda = "WHERE (fc.sku LIKE :busqueda1 OR fc.descripcion LIKE :busqueda2
            OR fc.lote LIKE :busqueda3 OR fc.responsable LIKE :busqueda4)";
        $comodin = '%' . $busqueda . '%';
        $params = [':busqueda1' => $comodin, ':busqueda2' => $comodin, ':busqueda3' => $comodin, ':busqueda4' => $comodin];
    }

    try {
        // El COUNT lleva el mismo alias `fc` para que la condición de búsqueda calificada sirva igual
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM formato_conciliador fc {$condicionBusqueda}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        // LIMIT/OFFSET van interpolados directo (no como parámetro): ya están castados a
        // (int) arriba, sin riesgo de inyección.
        // `cajas` sale de la maestra de materiales (catalogo_sku.unidades_por_caja): la cantidad
        // del registro está en UNIDADES y el rótulo necesita CAJAS. Se resuelve con un LEFT JOIN
        // para no hacer una consulta por fila.
        $stmt = $pdo->prepare(
            "SELECT fc.id, fc.fecha, fc.sku, fc.descripcion, fc.lote, fc.fecha_vencimiento,
                    fc.cantidad, fc.responsable, fc.codigo_responsable, fc.turno,
                    fc.novedades, fc.estado,
                    cs.unidades_por_caja,
                    CASE WHEN cs.unidades_por_caja > 0
                         THEN ROUND(fc.cantidad / cs.unidades_por_caja)
                         ELSE NULL END AS cajas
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
