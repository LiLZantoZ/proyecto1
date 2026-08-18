<?php
// modules/inventario/model_conteo_inventario.php
class ConteoInventarioModel {
    private $db;
    const DIAS_CICLO = 20;

    public function __construct() {
        global $pdo;
        $this->db = $pdo;
    }

    // Calculado dentro de MySQL (no con DateTime de PHP): la zona horaria configurada en PHP
    // puede no coincidir con la del reloj del sistema que usa MySQL, y mezclarlas da resultados
    // incorrectos (se detectó este problema real al construir el límite de intentos de login).
    private function diasTranscurridos($fechaInicio) {
        try {
            $stmt = $this->db->prepare("SELECT TIMESTAMPDIFF(DAY, :fecha, NOW()) AS dias");
            $stmt->execute([':fecha' => $fechaInicio]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error en diasTranscurridos: " . $e->getMessage());
            return 0;
        }
    }

    // ============================================================
    // CICLO DE CONTEO (se reinicia automáticamente cada 20 días)
    // ============================================================

    public function obtenerOCrearConteoActual() {
        try {
            $conteo = $this->db->query("SELECT * FROM conteos_inventario ORDER BY fecha_inicio DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

            if (!$conteo || $this->diasTranscurridos($conteo['fecha_inicio']) >= self::DIAS_CICLO) {
                $this->db->exec("INSERT INTO conteos_inventario (fecha_inicio) VALUES (NOW())");
                $idNuevo = $this->db->lastInsertId();
                $stmt = $this->db->prepare("SELECT * FROM conteos_inventario WHERE id_conteo = :id");
                $stmt->execute([':id' => $idNuevo]);
                $conteo = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            return $conteo;
        } catch (PDOException $e) {
            error_log("Error en obtenerOCrearConteoActual: " . $e->getMessage());
            return null;
        }
    }

    public function obtenerInfoConteo($conteo) {
        $transcurridos = $this->diasTranscurridos($conteo['fecha_inicio']);
        return [
            'fecha_inicio'   => $conteo['fecha_inicio'],
            'dias_restantes' => max(0, self::DIAS_CICLO - $transcurridos),
        ];
    }

    // ============================================================
    // ACCESO CONDICIONAL AL MÓDULO (sin el permiso modulo_inventario)
    // ============================================================

    // Un usuario sin el permiso estático 'modulo_inventario' (típicamente Despacho o Control De
    // Almacenamiento) igual puede entrar a Confirmación de Inventario SI un administrador lo
    // asignó a algún pasillo/sección en "Asignación De Personal" para el ciclo de conteo actual
    // — el acceso aparece y desaparece con la asignación, no requiere volver a iniciar sesión
    // (a diferencia de tienePermiso(), que se cachea en sesión al hacer login).
    public function tieneAsignacionActiva($idUsuario, $idConteo) {
        if (empty($idUsuario)) {
            return false;
        }
        try {
            // Cada zona se asigna a DOS personas (id_usuario + id_usuario_2) — cualquiera de
            // las dos cuenta como "tiene asignación activa".
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM asignaciones_conteo
                 WHERE id_conteo = :id_conteo AND (id_usuario = :id_usuario1 OR id_usuario_2 = :id_usuario2)"
            );
            $stmt->execute([':id_conteo' => $idConteo, ':id_usuario1' => $idUsuario, ':id_usuario2' => $idUsuario]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error en tieneAsignacionActiva: " . $e->getMessage());
            return false;
        }
    }

    // ============================================================
    // CATÁLOGO DE SKU (razones de empaque, importadas del Excel)
    // ============================================================

    public function obtenerCatalogoSku($sku) {
        try {
            $stmt = $this->db->prepare("SELECT * FROM catalogo_sku WHERE sku = :sku LIMIT 1");
            $stmt->execute([':sku' => $sku]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerCatalogoSku: " . $e->getMessage());
            return false;
        }
    }

    // Calcula piezas totales contadas usando las razones de empaque del catálogo.
    // Si el SKU no está en el catálogo, devuelve 0 (no se puede calcular, pero el conteo se guarda igual).
    public function calcularPiezas($sku, $estibas, $cajas) {
        $catalogo = $this->obtenerCatalogoSku($sku);
        if (!$catalogo) {
            return 0;
        }
        $unidadesPorCaja = (int) ($catalogo['unidades_por_caja'] ?? 0);
        $unidadesPorEstiba = (int) ($catalogo['unidades_por_estiba'] ?? 0);
        return ($estibas * $unidadesPorEstiba) + ($cajas * $unidadesPorCaja);
    }

    // ============================================================
    // USUARIOS
    // ============================================================

    // Usuarios con cuenta real en el sistema, para "Asignación De Personal".
    public function obtenerUsuariosActivos() {
        try {
            $stmt = $this->db->query(
                "SELECT u.id_usuario, u.nombreCompleto, r.nombre_rol
                 FROM usuarios u
                 JOIN roles r ON u.id_rol = r.id_rol
                 WHERE u.estado = 'Activo'
                 ORDER BY u.nombreCompleto ASC"
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerUsuariosActivos: " . $e->getMessage());
            return [];
        }
    }

    // ============================================================
    // POSICIONES + REGISTROS DE CONTEO (doble conteo + desempate)
    // ============================================================

    // Todas las posiciones de bodega con su información actual del sistema
    // y, si existen, los registros de Conteo #1, #2 y #3 de este ciclo.
    // "necesita_desempate" = 1 cuando #1 y #2 ya existen pero no coinciden (SKU o piezas
    // calculadas distintas) — en ese caso hace falta un Conteo #3 que sea el físico oficial.
    public function obtenerPosicionesConRegistros($idConteo) {
        try {
            $sql = "SELECT
                        pos.*,
                        GROUP_CONCAT(DISTINCT dp.sku_producto SEPARATOR ', ') AS skus_asignados,
                        MAX(dp.cantidad_cajas) AS cantidad_cajas,
                        MAX(dp.lote) AS lote,
                        MAX(dp.fecha_vencimiento) AS fecha_vencimiento,
                        MAX(dp.estiba_completa) AS estiba_completa,

                        r1.id AS c1_id, r1.sku_contado AS c1_sku, r1.estibas_contadas AS c1_estibas,
                        r1.cajas_contadas AS c1_cajas, r1.pzas_calculadas AS c1_pzas,
                        r1.pasillo_contado AS c1_pasillo,
                        r1.fecha_registro AS c1_fecha,

                        r2.id AS c2_id, r2.sku_contado AS c2_sku, r2.estibas_contadas AS c2_estibas,
                        r2.cajas_contadas AS c2_cajas, r2.pzas_calculadas AS c2_pzas,
                        r2.pasillo_contado AS c2_pasillo,
                        r2.fecha_registro AS c2_fecha,

                        r3.id AS c3_id, r3.sku_contado AS c3_sku, r3.estibas_contadas AS c3_estibas,
                        r3.cajas_contadas AS c3_cajas, r3.pzas_calculadas AS c3_pzas,
                        r3.pasillo_contado AS c3_pasillo,
                        r3.fecha_registro AS c3_fecha,

                        CASE
                            WHEN r1.id IS NOT NULL AND r2.id IS NOT NULL
                                 AND (r1.sku_contado <> r2.sku_contado OR r1.pzas_calculadas <> r2.pzas_calculadas)
                            THEN 1 ELSE 0
                        END AS necesita_desempate

                    FROM posiciones pos
                    LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
                    LEFT JOIN registros_conteo r1 ON r1.id_posicion = pos.id_posicion AND r1.id_conteo = :id_conteo1 AND r1.numero_conteo = 1
                    LEFT JOIN registros_conteo r2 ON r2.id_posicion = pos.id_posicion AND r2.id_conteo = :id_conteo2 AND r2.numero_conteo = 2
                    LEFT JOIN registros_conteo r3 ON r3.id_posicion = pos.id_posicion AND r3.id_conteo = :id_conteo3 AND r3.numero_conteo = 3
                    GROUP BY pos.id_posicion
                    ORDER BY pos.id_posicion ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_conteo1' => $idConteo, ':id_conteo2' => $idConteo, ':id_conteo3' => $idConteo]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerPosicionesConRegistros: " . $e->getMessage());
            return [];
        }
    }

    public function obtenerPosicionPorId($idPosicion) {
        try {
            $sql = "SELECT
                        pos.*,
                        GROUP_CONCAT(DISTINCT dp.sku_producto SEPARATOR ', ') AS skus_asignados,
                        MAX(dp.cantidad_cajas) AS cantidad_cajas,
                        MAX(dp.lote) AS lote,
                        MAX(dp.fecha_vencimiento) AS fecha_vencimiento,
                        MAX(dp.estiba_completa) AS estiba_completa
                    FROM posiciones pos
                    LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
                    WHERE pos.id_posicion = :id
                    GROUP BY pos.id_posicion";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id' => $idPosicion]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerPosicionPorId: " . $e->getMessage());
            return false;
        }
    }

    public function obtenerRegistro($idConteo, $idPosicion, $numeroConteo) {
        try {
            $sql = "SELECT rc.*
                    FROM registros_conteo rc
                    WHERE rc.id_conteo = :id_conteo AND rc.id_posicion = :id_posicion AND rc.numero_conteo = :numero_conteo
                    LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_conteo' => $idConteo, ':id_posicion' => $idPosicion, ':numero_conteo' => $numeroConteo]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerRegistro: " . $e->getMessage());
            return false;
        }
    }

    // Un conteo (#1, #2 o #3) ya guardado NO se puede editar ni sobrescribir para quien no tenga
    // el permiso 'inventario_editar_conteo' (hoy solo Administrador) — es lo que le da sentido
    // al método de doble conteo hecho por Despacho/Control De Almacenamiento (si se pudiera
    // reeditar el #1 después de ver el #2, alguien podría copiar el otro valor para forzar que
    // "coincidan"). Un administrador SÍ puede corregir un conteo directamente (para eso existe
    // el permiso). $permiteSobrescribir debe venir de tienePermiso('inventario_editar_conteo')
    // en el controlador — el modelo no decide permisos, solo aplica la bandera que le pasan.
    // Devuelve 'ya_existe' (string) si ya había un conteo guardado y no se permite sobrescribir.
    public function guardarRegistro($idConteo, $idPosicion, $numeroConteo, $skuContado, $estibas, $cajas, $pasilloContado, $idUsuarioRegistro, $permiteSobrescribir = false) {
        try {
            $pzas = $this->calcularPiezas($skuContado, $estibas, $cajas);
            $existente = $this->obtenerRegistro($idConteo, $idPosicion, $numeroConteo);

            if ($existente && !$permiteSobrescribir) {
                return 'ya_existe';
            }

            if ($existente) {
                $sql = "UPDATE registros_conteo
                        SET sku_contado = :sku_contado,
                            estibas_contadas = :estibas,
                            cajas_contadas = :cajas,
                            pzas_calculadas = :pzas,
                            pasillo_contado = :pasillo_contado,
                            id_usuario_registro = :id_usuario_registro,
                            fecha_registro = NOW()
                        WHERE id = :id";
                $stmt = $this->db->prepare($sql);
                return $stmt->execute([
                    ':sku_contado'        => $skuContado,
                    ':estibas'            => $estibas,
                    ':cajas'              => $cajas,
                    ':pzas'               => $pzas,
                    ':pasillo_contado'    => $pasilloContado ?: null,
                    ':id_usuario_registro'=> $idUsuarioRegistro,
                    ':id'                 => $existente['id'],
                ]);
            }

            $sql = "INSERT INTO registros_conteo
                        (id_conteo, id_posicion, numero_conteo, sku_contado, estibas_contadas, cajas_contadas, pzas_calculadas, pasillo_contado, id_usuario_registro, fecha_registro)
                    VALUES
                        (:id_conteo, :id_posicion, :numero_conteo, :sku_contado, :estibas, :cajas, :pzas, :pasillo_contado, :id_usuario_registro, NOW())";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_conteo'          => $idConteo,
                ':id_posicion'        => $idPosicion,
                ':numero_conteo'      => $numeroConteo,
                ':sku_contado'        => $skuContado,
                ':estibas'            => $estibas,
                ':cajas'              => $cajas,
                ':pzas'               => $pzas,
                ':pasillo_contado'    => $pasilloContado ?: null,
                ':id_usuario_registro'=> $idUsuarioRegistro,
            ]);
        } catch (PDOException $e) {
            error_log("Error en guardarRegistro: " . $e->getMessage());
            return false;
        }
    }

    public function eliminarRegistro($idConteo, $idPosicion, $numeroConteo) {
        try {
            $sql = "DELETE FROM registros_conteo WHERE id_conteo = :id_conteo AND id_posicion = :id_posicion AND numero_conteo = :numero_conteo";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_conteo' => $idConteo, ':id_posicion' => $idPosicion, ':numero_conteo' => $numeroConteo]);
        } catch (PDOException $e) {
            error_log("Error en eliminarRegistro: " . $e->getMessage());
            return false;
        }
    }

    // ============================================================
    // ESTADÍSTICAS
    // ============================================================

    public function obtenerEstadisticasConteo($idConteo) {
        try {
            $total = (int) $this->db->query("SELECT COUNT(*) FROM posiciones")->fetchColumn();

            // Igual criterio que "Ocupada"/"Libre" en el módulo de Posiciones: tiene al menos
            // una fila en detalle_posiciones (un SKU asignado), sin importar el conteo físico.
            $ocupadas = (int) $this->db->query("SELECT COUNT(DISTINCT id_posicion) FROM detalle_posiciones")->fetchColumn();
            $libres = $total - $ocupadas;

            $stmt1 = $this->db->prepare("SELECT COUNT(*) FROM registros_conteo WHERE id_conteo = :id AND numero_conteo = 1");
            $stmt1->execute([':id' => $idConteo]);
            $conteo1 = (int) $stmt1->fetchColumn();

            $stmt2 = $this->db->prepare("SELECT COUNT(*) FROM registros_conteo WHERE id_conteo = :id AND numero_conteo = 2");
            $stmt2->execute([':id' => $idConteo]);
            $conteo2 = (int) $stmt2->fetchColumn();

            // Posiciones donde #1 y #2 ya existen pero no coinciden (necesitan Conteo #3 de
            // desempate) vs cuántas de esas ya tienen ese Conteo #3 resuelto.
            $stmtConflictos = $this->db->prepare(
                "SELECT
                    COUNT(*) AS total_conflictos,
                    SUM(CASE WHEN r3.id IS NOT NULL THEN 1 ELSE 0 END) AS resueltos
                 FROM registros_conteo r1
                 JOIN registros_conteo r2 ON r2.id_posicion = r1.id_posicion AND r2.id_conteo = r1.id_conteo AND r2.numero_conteo = 2
                 LEFT JOIN registros_conteo r3 ON r3.id_posicion = r1.id_posicion AND r3.id_conteo = r1.id_conteo AND r3.numero_conteo = 3
                 WHERE r1.id_conteo = :id AND r1.numero_conteo = 1
                   AND (r1.sku_contado <> r2.sku_contado OR r1.pzas_calculadas <> r2.pzas_calculadas)"
            );
            $stmtConflictos->execute([':id' => $idConteo]);
            $conflictos = $stmtConflictos->fetch(PDO::FETCH_ASSOC);
            $totalConflictos = (int) ($conflictos['total_conflictos'] ?? 0);
            $conflictosResueltos = (int) ($conflictos['resueltos'] ?? 0);

            // Porcentajes SIN redondear (valor exacto, ni siquiera a un número fijo de
            // decimales) — cada vista decide cuántos decimales mostrar al formatear.
            return [
                'total'                 => $total,
                'ocupadas'              => $ocupadas,
                'ocupadas_porcentaje'   => $total > 0 ? ($ocupadas / $total) * 100 : 0,
                'libres'                => $libres,
                'libres_porcentaje'     => $total > 0 ? ($libres / $total) * 100 : 0,
                'conteo1_realizados'    => $conteo1,
                'conteo1_pendientes'    => $total - $conteo1,
                'conteo1_porcentaje'    => $total > 0 ? ($conteo1 / $total) * 100 : 0,
                'conteo2_realizados'    => $conteo2,
                'conteo2_pendientes'    => $total - $conteo2,
                'conteo2_porcentaje'    => $total > 0 ? ($conteo2 / $total) * 100 : 0,
                'conflictos_totales'    => $totalConflictos,
                'conflictos_resueltos'  => $conflictosResueltos,
                'conflictos_pendientes' => $totalConflictos - $conflictosResueltos,
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerEstadisticasConteo: " . $e->getMessage());
            return ['total' => 0, 'ocupadas' => 0, 'ocupadas_porcentaje' => 0, 'libres' => 0, 'libres_porcentaje' => 0, 'conteo1_realizados' => 0, 'conteo1_pendientes' => 0, 'conteo1_porcentaje' => 0, 'conteo2_realizados' => 0, 'conteo2_pendientes' => 0, 'conteo2_porcentaje' => 0, 'conflictos_totales' => 0, 'conflictos_resueltos' => 0, 'conflictos_pendientes' => 0];
        }
    }

    // ============================================================
    // ASIGNACIONES DE PERSONAL POR ZONA (pasillo + sección física)
    // ============================================================

    public function obtenerZonasDisponibles() {
        try {
            $sql = "SELECT DISTINCT pasillo, seccion_fisica
                    FROM posiciones
                    WHERE pasillo IS NOT NULL AND pasillo != '' AND seccion_fisica IS NOT NULL AND seccion_fisica != ''
                    ORDER BY pasillo ASC, seccion_fisica ASC";
            return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerZonasDisponibles: " . $e->getMessage());
            return [];
        }
    }

    // Cada zona (pasillo+sección+número de conteo) se asigna a DOS personas — para que el
    // doble conteo lo hagan de verdad dos personas distintas trabajando juntas esa zona, no
    // una sola. u2/r2 son el segundo JOIN, independiente del primero.
    public function obtenerAsignaciones($idConteo) {
        try {
            $sql = "SELECT a.*,
                        u.nombreCompleto AS usuario_nombre, r.nombre_rol AS usuario_rol,
                        u2.nombreCompleto AS usuario2_nombre, r2.nombre_rol AS usuario2_rol
                    FROM asignaciones_conteo a
                    LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                    LEFT JOIN roles r ON u.id_rol = r.id_rol
                    LEFT JOIN usuarios u2 ON a.id_usuario_2 = u2.id_usuario
                    LEFT JOIN roles r2 ON u2.id_rol = r2.id_rol
                    WHERE a.id_conteo = :id_conteo
                    ORDER BY a.pasillo ASC, a.seccion_fisica ASC, a.numero_conteo ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_conteo' => $idConteo]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerAsignaciones: " . $e->getMessage());
            return [];
        }
    }

    public function crearAsignacion($idConteo, $pasillo, $seccionFisica, $numeroConteo, $idUsuario, $idUsuario2) {
        try {
            $sql = "INSERT INTO asignaciones_conteo (id_conteo, pasillo, seccion_fisica, numero_conteo, id_usuario, id_usuario_2)
                    VALUES (:id_conteo, :pasillo, :seccion, :numero_conteo, :id_usuario, :id_usuario_2)
                    ON DUPLICATE KEY UPDATE id_usuario = VALUES(id_usuario), id_usuario_2 = VALUES(id_usuario_2)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_conteo'     => $idConteo,
                ':pasillo'       => $pasillo,
                ':seccion'       => $seccionFisica,
                ':id_usuario_2'  => $idUsuario2,
                ':numero_conteo' => $numeroConteo,
                ':id_usuario'    => $idUsuario,
            ]);
        } catch (PDOException $e) {
            error_log("Error en crearAsignacion: " . $e->getMessage());
            return false;
        }
    }

    public function marcarAsignacionCompletada($idAsignacion, $completado) {
        try {
            $sql = "UPDATE asignaciones_conteo SET completado = :completado, fecha_completado = " . ($completado ? "NOW()" : "NULL") . " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':completado' => $completado ? 1 : 0, ':id' => $idAsignacion]);
        } catch (PDOException $e) {
            error_log("Error en marcarAsignacionCompletada: " . $e->getMessage());
            return false;
        }
    }

    public function eliminarAsignacion($idAsignacion) {
        try {
            $stmt = $this->db->prepare("DELETE FROM asignaciones_conteo WHERE id = :id");
            return $stmt->execute([':id' => $idAsignacion]);
        } catch (PDOException $e) {
            error_log("Error en eliminarAsignacion: " . $e->getMessage());
            return false;
        }
    }

    // ============================================================
    // STOCK SAP (cargado desde archivo Excel)
    // ============================================================

    public function reemplazarStockSap($idConteo, $filas, $idUsuario) {
        try {
            $this->db->beginTransaction();

            $del = $this->db->prepare("DELETE FROM stock_sap WHERE id_conteo = :id_conteo");
            $del->execute([':id_conteo' => $idConteo]);

            $ins = $this->db->prepare(
                "INSERT INTO stock_sap (id_conteo, sku, descripcion, stock_total, valor_unitario, id_usuario_carga, fecha_carga)
                 VALUES (:id_conteo, :sku, :descripcion, :stock, :valor_unitario, :id_usuario, NOW())"
            );

            $insertados = 0;
            foreach ($filas as $fila) {
                $sku = trim((string) $fila['sku']);
                if ($sku === '') continue;
                $ins->execute([
                    ':id_conteo'      => $idConteo,
                    ':sku'            => $sku,
                    ':descripcion'    => $fila['descripcion'] ?? null,
                    ':stock'          => $fila['stock'] ?? 0,
                    ':valor_unitario' => $fila['valor_unitario'] ?? null,
                    ':id_usuario'     => $idUsuario,
                ]);
                $insertados++;
            }

            $this->db->commit();
            return $insertados;
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log("Error en reemplazarStockSap: " . $e->getMessage());
            return false;
        }
    }

    public function obtenerUltimaCargaStock($idConteo) {
        try {
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) AS total_filas, MAX(fecha_carga) AS fecha_carga
                 FROM stock_sap WHERE id_conteo = :id_conteo"
            );
            $stmt->execute([':id_conteo' => $idConteo]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerUltimaCargaStock: " . $e->getMessage());
            return ['total_filas' => 0, 'fecha_carga' => null];
        }
    }

    // ============================================================
    // RECONCILIACIÓN (Avance): stock SAP vs físico reconciliado, por SKU
    // ============================================================

    // El "físico oficial" de cada POSICIÓN (no de cada SKU) se resuelve así:
    // - Si el Conteo #1 y el #2 coinciden (mismo SKU, mismas piezas) → ese es el físico.
    // - Si no coinciden pero ya existe un Conteo #3 (desempate) → el #3 es el físico.
    // - Si no coinciden y todavía no hay Conteo #3 → la posición queda pendiente, no se
    //   suma a ningún SKU (para no reportar un número que aún no está confirmado).
    // Luego se agrega por SKU (una posición puede tener múltiples SKU asignados a lo largo
    // del ciclo, y un SKU puede estar repartido en varias posiciones).
    public function obtenerReconciliacion($idConteo) {
        try {
            $sql = "SELECT
                        s.sku,
                        s.descripcion,
                        s.stock_total,
                        s.valor_unitario,
                        COALESCE(fisico.total_fisico, 0) AS total_fisico,
                        cat.unidades_por_caja,
                        cat.unidades_por_estiba,
                        cat.negocio,
                        cat.marca,
                        cat.cont_neto AS presentacion
                    FROM stock_sap s
                    LEFT JOIN (
                        SELECT sku_reconciliado AS sku, SUM(pzas_reconciliadas) AS total_fisico
                        FROM (
                            SELECT
                                CASE
                                    WHEN r1.id IS NOT NULL AND r2.id IS NOT NULL
                                         AND r1.sku_contado = r2.sku_contado AND r1.pzas_calculadas = r2.pzas_calculadas
                                        THEN r1.sku_contado
                                    WHEN r1.id IS NOT NULL AND r2.id IS NOT NULL AND r3.id IS NOT NULL
                                        THEN r3.sku_contado
                                    ELSE NULL
                                END AS sku_reconciliado,
                                CASE
                                    WHEN r1.id IS NOT NULL AND r2.id IS NOT NULL
                                         AND r1.sku_contado = r2.sku_contado AND r1.pzas_calculadas = r2.pzas_calculadas
                                        THEN r1.pzas_calculadas
                                    WHEN r1.id IS NOT NULL AND r2.id IS NOT NULL AND r3.id IS NOT NULL
                                        THEN r3.pzas_calculadas
                                    ELSE NULL
                                END AS pzas_reconciliadas
                            FROM registros_conteo r1
                            LEFT JOIN registros_conteo r2 ON r2.id_posicion = r1.id_posicion AND r2.id_conteo = r1.id_conteo AND r2.numero_conteo = 2
                            LEFT JOIN registros_conteo r3 ON r3.id_posicion = r1.id_posicion AND r3.id_conteo = r1.id_conteo AND r3.numero_conteo = 3
                            WHERE r1.id_conteo = :id_conteo1 AND r1.numero_conteo = 1
                        ) posiciones_reconciliadas
                        WHERE sku_reconciliado IS NOT NULL
                        GROUP BY sku_reconciliado
                    ) fisico ON fisico.sku = s.sku
                    LEFT JOIN catalogo_sku cat ON cat.sku = s.sku
                    WHERE s.id_conteo = :id_conteo2
                    ORDER BY s.sku ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_conteo1' => $idConteo, ':id_conteo2' => $idConteo]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($filas as &$fila) {
                $stockTotal = (float) $fila['stock_total'];
                $totalFisico = (float) $fila['total_fisico'];
                $valorUnitario = $fila['valor_unitario'] !== null ? (float) $fila['valor_unitario'] : null;
                $undPorCaja = (int) ($fila['unidades_por_caja'] ?? 0);
                $undPorEstiba = (int) ($fila['unidades_por_estiba'] ?? 0);

                $diferenciaPza = $totalFisico - $stockTotal;

                $fila['diferencia_pza'] = $diferenciaPza;
                $fila['diferencia_cja'] = $undPorCaja > 0 ? round($diferenciaPza / $undPorCaja, 2) : null;
                $fila['diferencia_etba'] = $undPorEstiba > 0 ? round($diferenciaPza / $undPorEstiba, 4) : null;

                $fila['valor_total_sap'] = $valorUnitario !== null ? round($stockTotal * $valorUnitario, 2) : null;
                $fila['valor_dif'] = $valorUnitario !== null ? round($diferenciaPza * $valorUnitario, 2) : null;
                $fila['total_inventario'] = $valorUnitario !== null ? round($totalFisico * $valorUnitario, 2) : null;

                // Última columna "DIFERENCIA" de la hoja ORIGINAL del Excel real (no confundir con
                // "Diferencia (PZA)"): es un porcentaje, verificado contra el archivo real hasta que
                // cuadró exacto = diferencia_pza / stock_total (equivale a valor_dif/valor_total_sap,
                // el valor_unitario se cancela algebraicamente).
                $fila['diferencia_porcentual'] = $stockTotal != 0 ? $diferenciaPza / $stockTotal : null;

                if ($diferenciaPza == 0) {
                    $fila['observacion'] = 'OK';
                } elseif ($diferenciaPza > 0) {
                    $fila['observacion'] = 'SOBRANTE';
                } else {
                    $fila['observacion'] = 'FALTANTE';
                }
                $fila['justificacion'] = $fila['negocio'];
            }

            return $filas;
        } catch (PDOException $e) {
            error_log("Error en obtenerReconciliacion: " . $e->getMessage());
            return [];
        }
    }

    // Resumen general (dashboard) de la Reconciliación: sobrante/faltante en unidades y en
    // costo, totales de SAP vs físico, e indicadores. Todas las fórmulas se verificaron
    // contra un reporte real de junio (Formato_Resultados_Nutrimenti) hasta cuadrar exacto.
    public function obtenerResumenReconciliacion($idConteo) {
        $filas = $this->obtenerReconciliacion($idConteo);

        $totalSku = count($filas);
        $totalSkuSinDiferencias = 0;
        $sobranteUnd = 0; $faltanteUnd = 0;
        $sobranteCosto = 0.0; $faltanteCosto = 0.0;
        $totalUndSap = 0; $totalUndFisico = 0;
        $totalValorSap = 0.0; $totalValorFisico = 0.0;
        $sumaAbsDifUnd = 0; $sumaAbsDifCosto = 0.0;

        foreach ($filas as $f) {
            $dif = (float) $f['diferencia_pza'];
            if ($dif == 0) {
                $totalSkuSinDiferencias++;
            } elseif ($dif > 0) {
                $sobranteUnd += $dif;
            } else {
                $faltanteUnd += $dif;
            }

            $totalUndSap += (float) $f['stock_total'];
            $totalUndFisico += (float) $f['total_fisico'];
            $sumaAbsDifUnd += abs($dif);

            if ($f['valor_dif'] !== null) {
                $difCosto = (float) $f['valor_dif'];
                if ($difCosto > 0) {
                    $sobranteCosto += $difCosto;
                } elseif ($difCosto < 0) {
                    $faltanteCosto += $difCosto;
                }
                $sumaAbsDifCosto += abs($difCosto);
            }
            if ($f['valor_total_sap'] !== null) $totalValorSap += (float) $f['valor_total_sap'];
            if ($f['total_inventario'] !== null) $totalValorFisico += (float) $f['total_inventario'];
        }

        return [
            'total_sku'                  => $totalSku,
            'total_sku_sin_diferencias'  => $totalSkuSinDiferencias,
            'sobrante_unidades'          => $sobranteUnd,
            'faltante_unidades'          => $faltanteUnd,
            'diferencia_unidades'        => $sobranteUnd + $faltanteUnd,
            'sobrante_costo'             => round($sobranteCosto, 2),
            'faltante_costo'             => round($faltanteCosto, 2),
            'diferencia_costo'           => round($sobranteCosto + $faltanteCosto, 2),
            'total_und_sap'              => $totalUndSap,
            'total_und_fisico'           => $totalUndFisico,
            'total_valor_sap'            => round($totalValorSap, 2),
            'total_valor_fisico'         => round($totalValorFisico, 2),
            // Sin redondear — se guarda el valor exacto, la vista decide cuántos decimales mostrar.
            'ira'                        => $totalSku > 0 ? $totalSkuSinDiferencias / $totalSku : 0,
            'indicador_unidades'         => $totalUndSap > 0 ? 1 - ($sumaAbsDifUnd / $totalUndSap) : 0,
            'indicador_costo'            => $totalValorSap > 0 ? 1 - ($sumaAbsDifCosto / $totalValorSap) : 0,
        ];
    }
}
?>
