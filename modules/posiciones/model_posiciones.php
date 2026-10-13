<?php
// La lista de estados de producto vive en model_productos.php (fuente única de verdad): de ahí
// salen tanto los <select> de Agregar/Editar Producto como los filtros de esta pantalla.
require_once __DIR__ . '/../productos/model_productos.php';

class PosicionModel {
    private $db;

    public function __construct() {
        global $pdo;
        $this->db = $pdo;
    }

    // Estado derivado: NO se elige a mano en Agregar/Editar Producto (no está en
    // obtenerEstadosProducto()), lo calcula la consulta comparando la fecha de vencimiento contra
    // hoy. Pisa a cualquier otro estado porque es el aviso más urgente: un producto vencido hay
    // que sacarlo aunque además esté Bloqueado o En Control De Calidad.
    const ESTADO_VENCIDO = 'Producto Vencido';

    // Estados que puede mostrar una tarjeta de la grilla = los que se guardan a mano + el
    // derivado. Es la lista que recorren las píldoras de filtro.
    public static function estadosGrilla() {
        return array_merge(obtenerEstadosProducto(), [self::ESTADO_VENCIDO]);
    }

    // Expresión SQL que resuelve el estado de una posición. Una posición puede tener varias
    // estibas con estados distintos, así que se queda con el MÁS grave (Producto Vencido >
    // Defectuoso > Bloqueado > En Control De Calidad > Disponible): el prefijo numérico ordena,
    // MIN() elige y SUBSTRING_INDEX devuelve solo la etiqueta. Centralizada acá porque la usan la
    // grilla, el filtro de las píldoras y sus contadores — si no usaran exactamente el mismo
    // criterio, el número de la píldora no cuadraría con las tarjetas que muestra al filtrar.
    // La fecha se lee del detalle (no de `productos`) porque es la que la tarjeta imprime en el
    // recuadro "Vence": la marca de agua y la fecha de al lado tienen que contar lo mismo.
    private function sqlEstadoProducto($alias = 'p', $aliasDetalle = 'dp') {
        $vencido = "{$aliasDetalle}.fecha_vencimiento IS NOT NULL
                    AND {$aliasDetalle}.fecha_vencimiento < CURDATE()";
        $etiquetaVencido = self::ESTADO_VENCIDO;

        return "SUBSTRING_INDEX(MIN(CONCAT(
                    CASE
                        WHEN {$vencido}                            THEN '0'
                        WHEN {$alias}.estado = 'Defectuoso'            THEN '1'
                        WHEN {$alias}.estado = 'Bloqueado'             THEN '2'
                        WHEN {$alias}.estado = 'En Control De Calidad' THEN '3'
                        ELSE '4'
                    END, '|',
                    CASE WHEN {$vencido} THEN '{$etiquetaVencido}' ELSE {$alias}.estado END
                )), '|', -1)";
    }

    // Slug con el que viaja un estado en data-filtro-estado / ?estado= — mismo formato que la
    // clase CSS de la tarjeta (minúsculas y guiones). Pública porque la vista pinta las píldoras
    // con este mismo identificador, que es el que después manda el filtro.
    public static function slugEstado($etiqueta) {
        return strtolower(str_replace(' ', '-', $etiqueta));
    }

    // slug => etiqueta tal como la devuelve sqlEstadoProducto(). Sale de estadosGrilla(), así que
    // sumar un estado nuevo a obtenerEstadosProducto() lo habilita como filtro sin tocar nada acá.
    private function filtrosEstadoProducto() {
        $mapa = [];
        foreach (self::estadosGrilla() as $etiqueta) {
            $mapa[self::slugEstado($etiqueta)] = $etiqueta;
        }
        return $mapa;
    }

    // Obtener todas las posiciones o filtrar por búsqueda (se conserva tal cual por si algo
    // más la usa; la grilla real usa obtenerTodasPaginado() desde que dejó de ser solo 9 filas)
    public function obtenerTodas($busqueda = '') {
        try {
            if (!empty($busqueda)) {
                $sql = "SELECT * FROM posiciones WHERE ubicacion LIKE :busqueda ORDER BY id_posicion DESC";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':busqueda' => '%' . $busqueda . '%']);
            } else {
                $sql = "SELECT * FROM posiciones ORDER BY id_posicion DESC";
                $stmt = $this->db->query($sql);
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerTodas: " . $e->getMessage());
            return [];
        }
    }

    // Todas las posiciones con su ocupación, sin paginar ni filtrar — para "Exportar Excel"
    // (mismo criterio que Trazabilidad: el archivo exportado siempre trae todo, no solo la
    // página o el filtro que se esté viendo en pantalla en ese momento).
    public function obtenerTodasParaExportar() {
        try {
            $sql = "SELECT
                        pos.*,
                        {$this->sqlEstadoProducto()} AS estado_producto,
                        GROUP_CONCAT(DISTINCT dp.sku_producto SEPARATOR ', ') AS skus_asignados,
                        MAX(dp.cantidad_cajas) AS cantidad_cajas,
                        MAX(dp.lote) AS lote,
                        MAX(dp.fecha_vencimiento) AS fecha_vencimiento,
                        MAX(dp.estiba_completa) AS estiba_completa
                    FROM posiciones pos
                    LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
                    LEFT JOIN productos p ON p.id = dp.id_producto
                    GROUP BY pos.id_posicion
                    ORDER BY pos.id_posicion ASC";
            return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerTodasParaExportar: " . $e->getMessage());
            return [];
        }
    }

    // Página de posiciones con búsqueda server-side por pasillo/sección/ubicación + filtro de
    // estado (Total/Libres/Ocupadas). "Ocupada" = tiene al menos un detalle en detalle_posiciones.
    // Usa una subconsulta para poder aplicar HAVING (sobre el GROUP_CONCAT agregado) y seguir
    // contando correctamente el total de páginas.
    public function obtenerTodasPaginado($busquedaPasillo = '', $busquedaSeccion = '', $busquedaUbicacion = '', $estado = 'total', $pagina = 1, $porPagina = 50) {
        $pagina = max(1, (int) $pagina);
        $porPagina = max(1, (int) $porPagina);
        $offset = ($pagina - 1) * $porPagina;

        $condicionesWhere = [];
        $condicionesHaving = [];
        $params = [];

        if (!empty($busquedaPasillo)) {
            $condicionesWhere[] = "pos.pasillo LIKE :bpasillo";
            $params[':bpasillo'] = '%' . $busquedaPasillo . '%';
        }
        if (!empty($busquedaSeccion)) {
            $condicionesWhere[] = "pos.seccion_fisica LIKE :bseccion";
            $params[':bseccion'] = '%' . $busquedaSeccion . '%';
        }
        // La búsqueda por Ubicación conserva la capacidad de encontrar también por SKU asignado,
        // igual que hacía el buscador único de antes.
        if (!empty($busquedaUbicacion)) {
            $condicionesHaving[] = "(pos.ubicacion LIKE :bub1 OR skus_asignados LIKE :bub2)";
            $params[':bub1'] = '%' . $busquedaUbicacion . '%';
            $params[':bub2'] = '%' . $busquedaUbicacion . '%';
        }
        $filtrosProducto = $this->filtrosEstadoProducto();
        if ($estado === 'ocupada') {
            $condicionesHaving[] = "skus_asignados IS NOT NULL";
        } elseif ($estado === 'libre') {
            $condicionesHaving[] = "skus_asignados IS NULL";
        } elseif (isset($filtrosProducto[$estado])) {
            // Filtro por estado del producto (Disponible / Bloqueado / En Control De Calidad /
            // Defectuoso). Va en HAVING y no en WHERE porque estado_producto es un agregado.
            $condicionesHaving[] = "estado_producto = :festado";
            $params[':festado'] = $filtrosProducto[$estado];
        }

        $whereSql = $condicionesWhere ? ('WHERE ' . implode(' AND ', $condicionesWhere)) : '';
        $havingSql = $condicionesHaving ? ('HAVING ' . implode(' AND ', $condicionesHaving)) : '';

        $subconsulta = "SELECT
                            pos.*,
                            {$this->sqlEstadoProducto()} AS estado_producto,
                        GROUP_CONCAT(DISTINCT dp.sku_producto SEPARATOR ', ') AS skus_asignados,
                            MAX(dp.cantidad_cajas) AS cantidad_cajas,
                            MAX(dp.lote) AS lote,
                            MAX(dp.fecha_vencimiento) AS fecha_vencimiento,
                            MAX(dp.estiba_completa) AS estiba_completa
                        FROM posiciones pos
                        LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
                        LEFT JOIN productos p ON p.id = dp.id_producto
                        {$whereSql}
                        GROUP BY pos.id_posicion
                        {$havingSql}";

        try {
            $stmtTotal = $this->db->prepare("SELECT COUNT(*) FROM ({$subconsulta}) t");
            $stmtTotal->execute($params);
            $total = (int) $stmtTotal->fetchColumn();

            $stmt = $this->db->prepare("{$subconsulta} ORDER BY id_posicion ASC LIMIT {$porPagina} OFFSET {$offset}");
            $stmt->execute($params);

            return [
                'filas' => $stmt->fetchAll(PDO::FETCH_ASSOC),
                'total' => $total,
                'pagina_actual' => $pagina,
                'total_paginas' => max(1, (int) ceil($total / $porPagina)),
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerTodasPaginado: " . $e->getMessage());
            return ['filas' => [], 'total' => 0, 'pagina_actual' => 1, 'total_paginas' => 1];
        }
    }

    // Verificar si ya existe una posición con la misma combinación de ubicación + pasillo +
    // sección (una misma ubicación puede repetirse en pasillos/secciones distintos: eso es lo
    // que la hace única, no el texto de ubicación por sí solo). Comparación NULL-safe (<=>)
    // porque pasillo/sección pueden venir vacíos tanto en la fila existente como en la nueva.
    public function existeUbicacion($ubicacion, $pasillo = null, $seccion = null, $id_excluir = null) {
        try {
            $sql = "SELECT COUNT(*) FROM posiciones
                    WHERE ubicacion = :ubicacion AND pasillo <=> :pasillo AND seccion_fisica <=> :seccion";
            $params = [
                ':ubicacion' => $ubicacion,
                ':pasillo'   => ($pasillo !== null && $pasillo !== '') ? $pasillo : null,
                ':seccion'   => ($seccion !== null && $seccion !== '') ? $seccion : null,
            ];
            if ($id_excluir) {
                $sql .= " AND id_posicion != :id_excluir";
                $params[':id_excluir'] = $id_excluir;
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error en existeUbicacion: " . $e->getMessage());
            return false;
        }
    }

    // Crear una nueva posición
    public function crear($ubicacion, $pasillo = null, $seccion = null, $id_producto = null, $estado = 'Disponible') {
        try {
            $sql = "INSERT INTO posiciones (ubicacion, pasillo, seccion_fisica, id_producto, estado)
                    VALUES (:ubicacion, :pasillo, :seccion, :id_producto, :estado)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':ubicacion'   => $ubicacion,
                ':pasillo'     => !empty($pasillo) ? $pasillo : null,
                ':seccion'     => !empty($seccion) ? $seccion : null,
                ':id_producto' => $id_producto,
                ':estado'      => $estado
            ]);
        } catch (PDOException $e) {
            error_log("Error en crear posición: " . $e->getMessage());
            return false;
        }
    }

    // Actualizar los 4 campos propios de una posición ya existente (ubicación/pasillo/sección/
    // estado). No toca id_producto ni el contenido de detalle_posiciones — eso se edita desde
    // el modal de Detalles/Estiba, es un concepto aparte.
    public function actualizar($id_posicion, $ubicacion, $pasillo = null, $seccion = null, $estado = 'Disponible') {
        try {
            $sql = "UPDATE posiciones
                    SET ubicacion = :ubicacion, pasillo = :pasillo, seccion_fisica = :seccion, estado = :estado
                    WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_posicion' => $id_posicion,
                ':ubicacion'   => $ubicacion,
                ':pasillo'     => !empty($pasillo) ? $pasillo : null,
                ':seccion'     => !empty($seccion) ? $seccion : null,
                ':estado'      => $estado,
            ]);
        } catch (PDOException $e) {
            error_log("Error en actualizar posición: " . $e->getMessage());
            return false;
        }
    }

    // Obtener una posición por su ID (útil para describirla antes de una acción destructiva)
    public function obtenerPorId($id_posicion) {
        try {
            $sql = "SELECT * FROM posiciones WHERE id_posicion = :id_posicion LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_posicion' => $id_posicion]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerPorId: " . $e->getMessage());
            return false;
        }
    }

    // Eliminar una posición
    public function eliminar($id_posicion) {
        try {
            $sql = "DELETE FROM posiciones WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_posicion' => $id_posicion]);
        } catch (PDOException $e) {
            error_log("Error en eliminar posición: " . $e->getMessage());
            return false;
        }
    }

    // La columna posiciones.estado es un espejo de la ocupación real (tener o no filas en
    // detalle_posiciones); no se calcula al leer, así que hay que refrescarla después de cada
    // alta/baja de estiba. Si se queda vieja, el Excel exportado reporta como "Disponible"
    // posiciones que ya tienen producto encima — la UI de tarjetas no lo delata porque se guía
    // por skus_asignados, no por esta columna.
    private function sincronizarEstado($id_posicion) {
        try {
            $sql = "UPDATE posiciones p
                    SET p.estado = CASE
                            WHEN EXISTS (SELECT 1 FROM detalle_posiciones d WHERE d.id_posicion = p.id_posicion)
                                THEN 'Ocupado'
                            ELSE 'Disponible'
                        END
                    WHERE p.id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_posicion' => $id_posicion]);
        } catch (PDOException $e) {
            error_log("Error en sincronizarEstado: " . $e->getMessage());
            return false;
        }
    }

    // Cuántas estibas de un producto concreto (SKU + lote + fecha de vencimiento) se pueden
    // almacenar, según lo que se haya registrado en el Formato Conciliador.
    //
    // Regla de negocio (usuario, 2026-08-19): una estiba solo se puede guardar en una posición si
    // ese producto exacto fue registrado antes en el conciliador, y se puede guardar tantas veces
    // como registros tenga ahí. Encaja con el campo "Cantidad de estibas" de ese formulario: si se
    // produjeron 3 estibas se cargan 3 registros, y esas 3 son las que se pueden ubicar.
    //
    // El cupo se cuenta EN VIVO (registros del conciliador menos estibas hoy colocadas), así que
    // sacar una estiba de una posición vuelve a liberar el lugar para reubicarla.
    //
    // La comparación de lote y fecha es NULL-safe (<=>) y con TRIM: el lote es texto libre en las
    // dos tablas y un espacio de más no debería romper el cruce.
    //
    // $idPosicionExcluir sirve al editar una estiba: esa fila ya ocupa su lugar, así que no debe
    // contarse contra su propio cupo.
    // Devuelve ['cupo' => registros en el conciliador, 'usadas' => estibas colocadas,
    //           'disponibles' => cuántas más se pueden guardar].
    public function cupoConciliador($sku, $lote, $fechaVencimiento, $idPosicionExcluir = null) {
        $vacio = ['cupo' => 0, 'usadas' => 0, 'disponibles' => 0];

        try {
            $stmtCupo = $this->db->prepare(
                "SELECT COUNT(*) FROM formato_conciliador
                 WHERE sku = :sku
                   AND TRIM(lote) <=> TRIM(:lote)
                   AND fecha_vencimiento <=> :fecha"
            );
            $stmtCupo->execute([':sku' => $sku, ':lote' => $lote, ':fecha' => $fechaVencimiento]);
            $cupo = (int) $stmtCupo->fetchColumn();

            $sqlUsadas = "SELECT COUNT(*) FROM detalle_posiciones
                          WHERE sku_producto = :sku
                            AND TRIM(lote) <=> TRIM(:lote)
                            AND fecha_vencimiento <=> :fecha";
            $params = [':sku' => $sku, ':lote' => $lote, ':fecha' => $fechaVencimiento];
            if ($idPosicionExcluir !== null) {
                $sqlUsadas .= " AND id_posicion <> :id_excluir";
                $params[':id_excluir'] = $idPosicionExcluir;
            }
            $stmtUsadas = $this->db->prepare($sqlUsadas);
            $stmtUsadas->execute($params);
            $usadas = (int) $stmtUsadas->fetchColumn();

            return [
                'cupo'        => $cupo,
                'usadas'      => $usadas,
                'disponibles' => max(0, $cupo - $usadas),
            ];
        } catch (PDOException $e) {
            error_log("Error en cupoConciliador: " . $e->getMessage());
            return $vacio;
        }
    }

    // Busca una fila de `productos` de ese mismo producto (SKU + lote + vencimiento) que todavía NO
    // esté ubicada en ninguna posición, ni de Bodega ni de Tienda. Devuelve su id o null.
    //
    // Sirve para que al ubicar una estiba se aproveche el producto que alguien ya dio de alta a mano
    // en Administrar Productos, en vez de dejar esa fila colgada en "Libre" y crear una copia.
    //
    // Se toma la MÁS VIEJA (MIN id) para que el resultado sea estable, y con FOR UPDATE: sin el
    // bloqueo, dos personas ubicando estibas del mismo producto a la vez podrían quedarse las dos
    // con la misma fila y una de las dos estibas terminaría pisando el enlace de la otra.
    // Solo se llama dentro de la transacción de agregarProductos().
    private function buscarProductoLibreParaUbicar($sku, $lote, $fechaVencimiento) {
        try {
            $stmt = $this->db->prepare(
                "SELECT p.id
                 FROM productos p
                 WHERE p.Sku = :sku
                   AND TRIM(p.lote) <=> TRIM(:lote)
                   AND p.fecha_vencimiento <=> :fecha
                   AND NOT EXISTS (SELECT 1 FROM detalle_posiciones dp WHERE dp.id_producto = p.id)
                   AND NOT EXISTS (SELECT 1 FROM detalle_posiciones_tienda dpt WHERE dpt.id_producto = p.id)
                 ORDER BY p.id ASC
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmt->execute([
                ':sku'   => $sku,
                // productos.lote guarda '' donde detalle_posiciones guarda NULL: se normaliza para
                // que un producto creado sin lote igual haga match.
                ':lote'  => $lote ?: '',
                ':fecha' => $fechaVencimiento,
            ]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        } catch (PDOException $e) {
            error_log("Error en buscarProductoLibreParaUbicar: " . $e->getMessage());
            return null; // ante la duda se crea una fila nueva: nunca bloquear la carga de la estiba
        }
    }

    // Agregar productos/detalles a una posición. Crea también su propia fila en `productos`
    // (enlazada por id_producto, FK real) para que esta posición aparezca en Administrar Productos
    // como una fila propia, editable/eliminable sin afectar a otras posiciones con el mismo SKU —
    // un mismo producto se duplica tantas veces como se guarde en distintas posiciones (a pedido
    // explícito del usuario 2026-08-14, revirtiendo el bloqueo de la pasada anterior del mismo día
    // que exigía crear el producto de antemano en Administrar Productos).
    //
    // MATIZ (usuario, 2026-08-19): antes de crear la fila se busca una que YA exista para ese mismo
    // producto (SKU + lote + vencimiento) y esté SIN ubicar. Si aparece, se reutiliza. Así el
    // producto que alguien dio de alta a mano en Administrar Productos deja de quedarse en "Libre"
    // para siempre mientras al lado se acumulan copias con la posición: al ubicarlo, esa misma fila
    // pasa a mostrar su ubicación. Sigue SIN bloquear nada — si no hay ninguna fila libre que calce,
    // se crea igual, que es lo que se revirtió dos veces el 2026-08-14.
    // $nombreProducto/$contNeto vienen del catálogo de SKU (el llamador ya validó que el SKU existe).
    public function agregarProductos($id_posicion, $sku_producto, $nombreProducto, $contNeto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null, $id_usuario_registro = null) {
        try {
            $this->db->beginTransaction();

            $idProducto = $this->buscarProductoLibreParaUbicar($sku_producto, $lote, $fecha_vencimiento);

            if ($idProducto === null) {
                $stmtProducto = $this->db->prepare(
                    "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto)
                     VALUES (:sku, :nombre, :lote, :fecha, 'Disponible', :cont_neto)"
                );
                $stmtProducto->execute([
                    ':sku'       => $sku_producto,
                    ':nombre'    => $nombreProducto,
                    // productos.lote es NOT NULL (a diferencia de detalle_posiciones.lote, que sí
                    // acepta NULL) — de ahí el fallback a '' en vez de null solo para esta tabla.
                    ':lote'      => $lote ?: '',
                    ':fecha'     => $fecha_vencimiento,
                    ':cont_neto' => $contNeto,
                ]);
                $idProducto = (int) $this->db->lastInsertId();
            }

            $sql = "INSERT INTO detalle_posiciones (id_posicion, sku_producto, id_producto, lote, cantidad_cajas, estiba_completa, fecha_vencimiento, observaciones, id_usuario_registro)
                    VALUES (:id_posicion, :sku_producto, :id_producto, :lote, :cantidad_cajas, :estiba_completa, :fecha_vencimiento, :observaciones, :id_usuario_registro)";
            $stmt = $this->db->prepare($sql);
            $exito = $stmt->execute([
                ':id_posicion'         => $id_posicion,
                ':sku_producto'        => $sku_producto,
                ':id_producto'         => $idProducto,
                ':lote'                => !empty($lote) ? $lote : null,
                ':cantidad_cajas'      => $cantidad_cajas,
                ':estiba_completa'     => $estiba_completa,
                ':fecha_vencimiento'   => $fecha_vencimiento,
                ':observaciones'       => $observaciones,
                ':id_usuario_registro' => $id_usuario_registro
            ]);

            if (!$exito) {
                $this->db->rollBack();
                return false;
            }

            $this->sincronizarEstado($id_posicion);

            $this->db->commit();
            return true;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en agregarProductos: " . $e->getMessage());
            return false;
        }
    }

    // Actualizar el detalle/producto de una posición existente (Evita duplicados). Si la posición
    // ya tiene una fila de producto propia enlazada (id_producto), se actualiza esa misma fila —
    // así los cambios no se filtran hacia otras posiciones que compartan el mismo SKU. Si todavía
    // no tenía una (fila vieja no migrada), se crea y se enlaza en este momento.
    // No modifica id_usuario_registro: ese dato conserva siempre a quien agregó la estiba originalmente
    public function actualizarDetalle($id_posicion, $sku_producto, $nombreProducto, $contNeto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null) {
        try {
            $this->db->beginTransaction();

            // detalle_posiciones.lote acepta NULL; productos.lote es NOT NULL, de ahí las dos
            // variantes (mismo caso que en agregarProductos()).
            $loteFinal = !empty($lote) ? $lote : null;
            $loteProducto = $lote ?: '';

            $stmtActual = $this->db->prepare("SELECT id_producto FROM detalle_posiciones WHERE id_posicion = :id_posicion LIMIT 1");
            $stmtActual->execute([':id_posicion' => $id_posicion]);
            $idProducto = $stmtActual->fetchColumn();

            if ($idProducto) {
                $stmtProducto = $this->db->prepare(
                    "UPDATE productos SET Sku = :sku, nombre_producto = :nombre, lote = :lote, fecha_vencimiento = :fecha, cont_neto = :cont_neto WHERE id = :id_producto"
                );
                $stmtProducto->execute([
                    ':sku' => $sku_producto, ':nombre' => $nombreProducto, ':lote' => $loteProducto,
                    ':fecha' => $fecha_vencimiento, ':cont_neto' => $contNeto, ':id_producto' => $idProducto,
                ]);
            } else {
                $stmtProducto = $this->db->prepare(
                    "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto)
                     VALUES (:sku, :nombre, :lote, :fecha, 'Disponible', :cont_neto)"
                );
                $stmtProducto->execute([
                    ':sku' => $sku_producto, ':nombre' => $nombreProducto, ':lote' => $loteProducto,
                    ':fecha' => $fecha_vencimiento, ':cont_neto' => $contNeto,
                ]);
                $idProducto = (int) $this->db->lastInsertId();
            }

            $sql = "UPDATE detalle_posiciones
                    SET sku_producto = :sku_producto,
                        id_producto = :id_producto,
                        lote = :lote,
                        cantidad_cajas = :cantidad_cajas,
                        estiba_completa = :estiba_completa,
                        fecha_vencimiento = :fecha_vencimiento,
                        observaciones = :observaciones
                    WHERE id_posicion = :id_posicion";

            $stmt = $this->db->prepare($sql);
            $exito = $stmt->execute([
                ':id_posicion'       => $id_posicion,
                ':sku_producto'      => $sku_producto,
                ':id_producto'       => $idProducto,
                ':lote'              => $loteFinal,
                ':cantidad_cajas'    => $cantidad_cajas,
                ':estiba_completa'   => $estiba_completa,
                ':fecha_vencimiento' => $fecha_vencimiento,
                ':observaciones'     => $observaciones
            ]);

            if (!$exito) {
                $this->db->rollBack();
                return false;
            }

            $this->sincronizarEstado($id_posicion);

            $this->db->commit();
            return true;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en actualizarDetalle: " . $e->getMessage());
            return false;
        }
    }

    // Obtener detalles de una posición específica, incluyendo el nombre de quien registró la estiba
    public function obtenerDetallePorPosicion($id_posicion) {
        try {
            $sql = "SELECT dp.*,
                           pos.ubicacion,
                           COALESCE(u.nombreCompleto, u.nombre_usuario) AS nombre_usuario_registro
                    FROM detalle_posiciones dp
                    LEFT JOIN usuarios u ON dp.id_usuario_registro = u.id_usuario
                    LEFT JOIN posiciones pos ON dp.id_posicion = pos.id_posicion
                    WHERE dp.id_posicion = :id_posicion LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_posicion' => $id_posicion]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerDetallePorPosicion: " . $e->getMessage());
            return false;
        }
    }

    // Suma total de cajas y cantidad de estibas completas, filtrado por pasillo/sección/ubicación
    // y estado. Con todo vacío, da el total general de toda la bodega. Una posición "Libre" no
    // tiene fila en detalle_posiciones por definición, así que el filtro libre siempre da 0/0.
    public function obtenerResumenCajasEstibas($busquedaPasillo = '', $busquedaSeccion = '', $busquedaUbicacion = '', $estado = 'total') {
        if ($estado === 'libre') {
            return ['cajas' => 0, 'estibas' => 0];
        }
        try {
            $condiciones = [];
            $params = [];

            // Si se está filtrando por estado del producto, las cajas/estibas que se suman son
            // solo las de las posiciones de ESE estado — mismo criterio de "estado más grave por
            // posición" que usa la grilla, de ahí la subconsulta en vez de comparar p.estado fila
            // por fila (una posición con dos estibas de estados distintos cuenta una sola vez).
            $filtrosProducto = $this->filtrosEstadoProducto();
            if (isset($filtrosProducto[$estado])) {
                $condiciones[] = "pos.id_posicion IN (
                                      SELECT id_posicion FROM (
                                          SELECT dp2.id_posicion,
                                                 {$this->sqlEstadoProducto('p2', 'dp2')} AS estado_producto
                                          FROM detalle_posiciones dp2
                                          LEFT JOIN productos p2 ON p2.id = dp2.id_producto
                                          GROUP BY dp2.id_posicion
                                      ) t WHERE t.estado_producto = :festado
                                  )";
                $params[':festado'] = $filtrosProducto[$estado];
            }

            if (!empty($busquedaPasillo)) {
                $condiciones[] = "pos.pasillo LIKE :bpasillo";
                $params[':bpasillo'] = '%' . $busquedaPasillo . '%';
            }
            if (!empty($busquedaSeccion)) {
                $condiciones[] = "pos.seccion_fisica LIKE :bseccion";
                $params[':bseccion'] = '%' . $busquedaSeccion . '%';
            }
            if (!empty($busquedaUbicacion)) {
                $condiciones[] = "(pos.ubicacion LIKE :bub1 OR dp.sku_producto LIKE :bub2)";
                $params[':bub1'] = '%' . $busquedaUbicacion . '%';
                $params[':bub2'] = '%' . $busquedaUbicacion . '%';
            }

            $sql = "SELECT
                        COALESCE(SUM(CASE WHEN dp.estiba_completa = 0 THEN dp.cantidad_cajas ELSE 0 END), 0) AS total_cajas,
                        COALESCE(SUM(CASE WHEN dp.estiba_completa = 1 THEN 1 ELSE 0 END), 0) AS total_estibas
                    FROM detalle_posiciones dp
                    JOIN posiciones pos ON dp.id_posicion = pos.id_posicion"
                    . ($condiciones ? (' WHERE ' . implode(' AND ', $condiciones)) : '');

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            return [
                'cajas'   => (int) ($fila['total_cajas'] ?? 0),
                'estibas' => (int) ($fila['total_estibas'] ?? 0),
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerResumenCajasEstibas: " . $e->getMessage());
            return ['cajas' => 0, 'estibas' => 0];
        }
    }

    // Obtener conteos de ocupación para el panel de estadísticas
    public function obtenerEstadisticas() {
        try {
            $total = (int) $this->db->query("SELECT COUNT(*) FROM posiciones")->fetchColumn();
            $ocupadas = (int) $this->db->query("SELECT COUNT(DISTINCT id_posicion) FROM detalle_posiciones")->fetchColumn();
            $libres = $total - $ocupadas;

            // Cuántas posiciones ocupadas hay de cada estado de producto, para las píldoras que
            // filtran por estado. Se calcula con la MISMA expresión que la grilla, así el número
            // de la píldora siempre coincide con la cantidad de tarjetas que aparecen al tocarla.
            // La suma de los cuatro estados da exactamente $ocupadas.
            $porEstado = array_fill_keys(array_keys($this->filtrosEstadoProducto()), 0);
            $sqlPorEstado = "SELECT t.estado_producto, COUNT(*) AS cantidad
                             FROM (
                                 SELECT dp.id_posicion,
                                        {$this->sqlEstadoProducto()} AS estado_producto
                                 FROM detalle_posiciones dp
                                 LEFT JOIN productos p ON p.id = dp.id_producto
                                 GROUP BY dp.id_posicion
                             ) t
                             GROUP BY t.estado_producto";
            foreach ($this->db->query($sqlPorEstado) as $fila) {
                $slug = self::slugEstado((string) $fila['estado_producto']);
                if (array_key_exists($slug, $porEstado)) {
                    $porEstado[$slug] = (int) $fila['cantidad'];
                }
            }

            // Porcentajes SIN redondear (valor exacto) — la vista decide cuántos decimales mostrar.
            return [
                'total'              => $total,
                'ocupadas'           => $ocupadas,
                'libres'             => $libres,
                'por_estado'         => $porEstado,
                'porcentaje_ocupadas'=> $total > 0 ? ($ocupadas / $total) * 100 : 0,
                'porcentaje_libres'  => $total > 0 ? ($libres / $total) * 100 : 0,
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerEstadisticas: " . $e->getMessage());
            return ['total' => 0, 'ocupadas' => 0, 'libres' => 0, 'por_estado' => [], 'porcentaje_ocupadas' => 0, 'porcentaje_libres' => 0];
        }
    }

    // Eliminar el detalle/productos de una posición específica
    // "Llevar a Picking": la estiba sale del rack Y sale de la bodega, porque se va al área de
    // alistamiento. Es la diferencia con "Sacar Estiba", que solo la desocupa de la posición
    // (la estiba sigue existiendo, se reubica en otro lado).
    //
    // Por eso acá se borran DOS cosas: la fila de detalle_posiciones (libera la posición) y el
    // registro de `productos` al que apuntaba — UNO solo, el de esta estiba. Ojo: un mismo
    // SKU+lote tiene varias filas en `productos`, una por estiba (ver
    // [[project-bogeda-posiciones-pasillo-seccion]]), así que borrar por SKU se llevaría todas.
    // Se borra por id_producto, que es exactamente la que estaba en esta posición.
    //
    // Va en transacción: dejar la posición libre pero el producto en la lista (o al revés) sería
    // peor que no haber hecho nada.
    public function llevarEstibaAPicking($id_posicion) {
        try {
            $detalle = $this->obtenerDetallePorPosicion($id_posicion);
            if (!$detalle) {
                return ['error' => 'Esa posición no tiene ninguna estiba.', 'codigo' => 'sin_estiba'];
            }

            $this->db->beginTransaction();

            $this->db->prepare("DELETE FROM detalle_posiciones WHERE id_posicion = :id_posicion")
                ->execute([':id_posicion' => $id_posicion]);

            // id_producto puede venir NULL en estibas viejas cargadas antes de que existiera el
            // enlace: en ese caso se libera la posición igual, pero no hay producto que sacar.
            $productosBorrados = 0;
            if (!empty($detalle['id_producto'])) {
                $stmt = $this->db->prepare("DELETE FROM productos WHERE id = :id");
                $stmt->execute([':id' => $detalle['id_producto']]);
                $productosBorrados = $stmt->rowCount();
            }

            $this->db->commit();
            $this->sincronizarEstado($id_posicion);

            return ['detalle' => $detalle, 'productos_borrados' => $productosBorrados];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            error_log("Error en llevarEstibaAPicking: " . $e->getMessage());
            return ['error' => 'No se pudo llevar la estiba a picking.', 'codigo' => 'bd'];
        }
    }

    // Elimina UNA estiba concreta por su id de detalle, no todas las de la posición
    // (para eso está eliminarDetallePorPosicion). Refresca el estado igual que las demás
    // altas/bajas. Lo usa el chatbot, que retira estibas de a una.
    public function eliminarDetallePorId($id_detalle) {
        try {
            $stmt = $this->db->prepare("SELECT id_posicion FROM detalle_posiciones WHERE id = :id");
            $stmt->execute([':id' => $id_detalle]);
            $idPosicion = $stmt->fetchColumn();
            if ($idPosicion === false) {
                return false;
            }

            $del = $this->db->prepare("DELETE FROM detalle_posiciones WHERE id = :id");
            $del->execute([':id' => $id_detalle]);
            if ($del->rowCount() === 0) {
                return false;
            }

            $this->sincronizarEstado((int) $idPosicion);
            return true;
        } catch (PDOException $e) {
            error_log("Error en eliminarDetallePorId: " . $e->getMessage());
            return false;
        }
    }

    public function eliminarDetallePorPosicion($id_posicion) {
        try {
            $sql = "DELETE FROM detalle_posiciones WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            $exito = $stmt->execute([':id_posicion' => $id_posicion]);
            if ($exito) {
                $this->sincronizarEstado($id_posicion);
            }
            return $exito;
        } catch (PDOException $e) {
            error_log("Error en eliminarDetallePorPosicion: " . $e->getMessage());
            return false;
        }
    }

    // Carga masiva de ubicaciones (pasillo/sección/ubicación) desde un Excel del layout real de
    // bodega. La usan tanto la UI (botón "Importar Excel") como scripts/importar_ubicaciones.php.
    // Reglas (una misma ubicación puede repetirse bajo pasillo/sección distintos — eso es válido,
    // ver uq_ubicacion_pasillo_seccion):
    //   1) Si hay una fila legacy con esa ubicación y sin pasillo/sección todavía, se rellena (UPDATE).
    //   2) Si ya existe exactamente esa combinación (ubicación, pasillo, sección), se omite (idempotente).
    //   3) Si no, se crea (INSERT).
    // $filas: array de ['pasillo'=>, 'seccion'=>, 'ubicacion'=>] ya recortados (trim).
    public function importarUbicaciones(array $filas) {
        $resultado = ['insertadas' => 0, 'actualizadas' => 0, 'ya_existian' => 0];
        if (empty($filas)) {
            return $resultado;
        }

        try {
            $this->db->beginTransaction();

            $stmtBuscarSinClasificar = $this->db->prepare(
                "SELECT id_posicion FROM posiciones WHERE ubicacion = :ubicacion AND pasillo IS NULL AND seccion_fisica IS NULL LIMIT 1"
            );
            $stmtActualizar = $this->db->prepare(
                "UPDATE posiciones SET pasillo = :pasillo, seccion_fisica = :seccion WHERE id_posicion = :id_posicion"
            );
            $stmtBuscarExacta = $this->db->prepare(
                "SELECT id_posicion FROM posiciones WHERE ubicacion = :ubicacion AND pasillo <=> :pasillo AND seccion_fisica <=> :seccion LIMIT 1"
            );
            $stmtInsertar = $this->db->prepare(
                "INSERT INTO posiciones (ubicacion, pasillo, seccion_fisica, estado) VALUES (:ubicacion, :pasillo, :seccion, 'Disponible')"
            );

            foreach ($filas as $fila) {
                $pasillo = $fila['pasillo'] ?? '';
                $seccion = $fila['seccion'] ?? '';
                $ubicacion = $fila['ubicacion'] ?? '';

                if ($ubicacion === '') {
                    continue;
                }

                $stmtBuscarSinClasificar->execute([':ubicacion' => $ubicacion]);
                $idSinClasificar = $stmtBuscarSinClasificar->fetchColumn();
                if ($idSinClasificar) {
                    $stmtActualizar->execute([
                        ':pasillo' => $pasillo,
                        ':seccion' => $seccion,
                        ':id_posicion' => $idSinClasificar,
                    ]);
                    $resultado['actualizadas']++;
                    continue;
                }

                $stmtBuscarExacta->execute([
                    ':ubicacion' => $ubicacion,
                    ':pasillo' => $pasillo,
                    ':seccion' => $seccion,
                ]);
                if ($stmtBuscarExacta->fetchColumn()) {
                    $resultado['ya_existian']++;
                    continue;
                }

                $stmtInsertar->execute([
                    ':ubicacion' => $ubicacion,
                    ':pasillo' => $pasillo,
                    ':seccion' => $seccion,
                ]);
                $resultado['insertadas']++;
            }

            $this->db->commit();
            return $resultado;
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log("Error en importarUbicaciones: " . $e->getMessage());
            return false;
        }
    }

    // =========================================================================================
    // PLANO DEL RACK
    // =========================================================================================

    // Las 5 coordenadas que ya esconde el código de una ubicación: `HM5N1A2` es la sección H,
    // módulo 5, nivel 1, lado A, puesto 2. El layout real que se importó respeta este formato en
    // las 6.357 filas, así que el plano no necesita datos nuevos — solo leer lo que ya está.
    //
    // Devuelve null si el código no sigue el patrón. No es un error: `importarUbicaciones()`
    // acepta texto libre, así que una ubicación escrita a mano puede no tener coordenadas. Esas
    // quedan FUERA de la cuadrícula, y obtenerPlano() las devuelve aparte para poder listarlas en
    // vez de esconderlas (una posición que no se dibuja y tampoco se avisa es una posición
    // perdida).
    const PATRON_UBICACION_PLANO = '/^([A-Z]{1,2})M(\d+)N(\d+)([A-Z])(\d+)$/';

    public static function coordenadasDeUbicacion($ubicacion) {
        if (!preg_match(self::PATRON_UBICACION_PLANO, strtoupper(trim((string) $ubicacion)), $m)) {
            return null;
        }
        return [
            'seccion' => $m[1],
            'modulo'  => (int) $m[2],
            'nivel'   => (int) $m[3],
            'lado'    => $m[4],
            'puesto'  => (int) $m[5],
        ];
    }

    // Pasillos disponibles para el selector del plano, con sus secciones y su conteo.
    //
    // `sin_pasillo` va aparte por la misma razón que `sin_coordenadas`: una posición sin pasillo
    // no se puede ubicar en ninguna cuadrícula, y hay que decirlo en pantalla.
    public function pasillosDelPlano() {
        try {
            $sql = "SELECT pasillo, seccion_fisica, COUNT(*) AS total
                      FROM posiciones
                     WHERE pasillo IS NOT NULL AND pasillo <> ''
                     GROUP BY pasillo, seccion_fisica
                     ORDER BY CAST(pasillo AS UNSIGNED) ASC, pasillo ASC, seccion_fisica ASC";
            $filas = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

            $sinPasillo = (int) $this->db->query(
                "SELECT COUNT(*) FROM posiciones WHERE pasillo IS NULL OR pasillo = ''"
            )->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error en pasillosDelPlano: " . $e->getMessage());
            return ['pasillos' => [], 'sin_pasillo' => 0];
        }

        $pasillos = [];
        foreach ($filas as $fila) {
            $clave = $fila['pasillo'];
            if (!isset($pasillos[$clave])) {
                $pasillos[$clave] = ['pasillo' => $clave, 'total' => 0, 'secciones' => []];
            }
            $pasillos[$clave]['total'] += (int) $fila['total'];
            if ($fila['seccion_fisica'] !== null && $fila['seccion_fisica'] !== '') {
                $pasillos[$clave]['secciones'][] = $fila['seccion_fisica'];
            }
        }
        foreach ($pasillos as &$pasillo) {
            usort($pasillo['secciones'], 'strnatcasecmp');
        }
        unset($pasillo);

        return ['pasillos' => array_values($pasillos), 'sin_pasillo' => $sinPasillo];
    }

    // Un pasillo entero (o una sola de sus secciones) listo para dibujar como cuadrícula.
    //
    // Trae EXACTAMENTE los mismos campos agregados que la grilla de tarjetas —incluido
    // `estado_producto`, que sale de la misma sqlEstadoProducto()— para que una celda del plano y
    // la tarjeta de esa misma posición no puedan contar cosas distintas.
    //
    // Sin paginar a propósito: el pasillo más grande son 1.080 posiciones, y partir una
    // cuadrícula en páginas destruiría justamente lo que la hace útil (ver el rack completo).
    public function obtenerPlano($pasillo, $seccion = '') {
        $pasillo = trim((string) $pasillo);
        $seccion = trim((string) $seccion);

        if ($pasillo === '') {
            return ['pasillo' => '', 'secciones' => [], 'sin_coordenadas' => [], 'total' => 0];
        }

        $condiciones = ['pos.pasillo = :pasillo'];
        $params = [':pasillo' => $pasillo];
        if ($seccion !== '') {
            $condiciones[] = 'pos.seccion_fisica = :seccion';
            $params[':seccion'] = $seccion;
        }
        $whereSql = 'WHERE ' . implode(' AND ', $condiciones);

        try {
            $sql = "SELECT
                        pos.id_posicion,
                        pos.ubicacion,
                        pos.pasillo,
                        pos.seccion_fisica,
                        {$this->sqlEstadoProducto()} AS estado_producto,
                        GROUP_CONCAT(DISTINCT dp.sku_producto SEPARATOR ', ') AS skus_asignados,
                        MAX(dp.cantidad_cajas) AS cantidad_cajas,
                        MAX(dp.lote) AS lote,
                        MAX(dp.fecha_vencimiento) AS fecha_vencimiento,
                        MAX(dp.estiba_completa) AS estiba_completa
                    FROM posiciones pos
                    LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
                    LEFT JOIN productos p ON p.id = dp.id_producto
                    {$whereSql}
                    GROUP BY pos.id_posicion
                    ORDER BY pos.ubicacion ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerPlano: " . $e->getMessage());
            return ['pasillo' => $pasillo, 'secciones' => [], 'sin_coordenadas' => [], 'total' => 0];
        }

        return $this->armarPlano($pasillo, $filas);
    }

    // Agrupa las filas por sección y calcula los ejes de cada cuadrícula.
    //
    // Los ejes los arma el servidor y no el navegador porque son una propiedad del rack, no del
    // dibujo: qué niveles y qué módulos existen en esa sección sale de las posiciones que hay, y
    // así el JS solo coloca celdas en una rejilla que ya viene definida.
    private function armarPlano($pasillo, array $filas) {
        $secciones = [];
        $sinCoordenadas = [];

        foreach ($filas as $fila) {
            $coord = self::coordenadasDeUbicacion($fila['ubicacion']);
            if ($coord === null) {
                $sinCoordenadas[] = $fila;
                continue;
            }

            // La letra del código y la columna `seccion_fisica` coinciden en todas las filas
            // reales, pero manda la columna: es por la que se busca, se importa y se agrupa en el
            // resto del módulo. La del código solo sirve de respaldo si la columna está vacía.
            $claveSeccion = ($fila['seccion_fisica'] !== null && $fila['seccion_fisica'] !== '')
                ? $fila['seccion_fisica']
                : $coord['seccion'];

            $fila['modulo'] = $coord['modulo'];
            $fila['nivel']  = $coord['nivel'];
            $fila['lado']   = $coord['lado'];
            $fila['puesto'] = $coord['puesto'];

            if (!isset($secciones[$claveSeccion])) {
                $secciones[$claveSeccion] = [
                    'seccion'    => $claveSeccion,
                    'niveles'    => [],
                    'columnas'   => [],
                    'lados'      => [],
                    'posiciones' => [],
                ];
            }

            $secciones[$claveSeccion]['niveles'][$coord['nivel']] = true;
            $secciones[$claveSeccion]['lados'][$coord['lado']] = true;
            $secciones[$claveSeccion]['columnas'][$coord['modulo'] . '-' . $coord['puesto']] = [
                'modulo' => $coord['modulo'],
                'puesto' => $coord['puesto'],
            ];
            $secciones[$claveSeccion]['posiciones'][] = $fila;
        }

        uksort($secciones, 'strnatcasecmp');

        $total = 0;
        foreach ($secciones as &$seccion) {
            // Los niveles se dibujan de arriba hacia abajo: el nivel más alto va en la primera
            // fila, como se ve el rack estando parado enfrente.
            $niveles = array_keys($seccion['niveles']);
            rsort($niveles, SORT_NUMERIC);
            $seccion['niveles'] = $niveles;

            $columnas = array_values($seccion['columnas']);
            usort($columnas, function ($a, $b) {
                return $a['modulo'] <=> $b['modulo'] ?: $a['puesto'] <=> $b['puesto'];
            });
            $seccion['columnas'] = $columnas;

            $lados = array_keys($seccion['lados']);
            sort($lados);
            $seccion['lados'] = $lados;

            $total += count($seccion['posiciones']);
        }
        unset($seccion);

        return [
            'pasillo'         => $pasillo,
            'secciones'       => array_values($secciones),
            'sin_coordenadas' => $sinCoordenadas,
            'total'           => $total + count($sinCoordenadas),
        ];
    }
}
?>