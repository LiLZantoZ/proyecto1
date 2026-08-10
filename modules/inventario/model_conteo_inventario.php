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
    // COLABORADORES
    // ============================================================

    public function obtenerColaboradores() {
        try {
            $stmt = $this->db->query("SELECT * FROM colaboradores WHERE activo = 1 ORDER BY nombre ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerColaboradores: " . $e->getMessage());
            return [];
        }
    }

    // Usuarios con cuenta real en el sistema, para "Asignación De Personal" (a diferencia de
    // obtenerColaboradores(), que sigue usándose para registrar quién hizo físicamente un
    // conteo en modal_conteo.php — son dos listas distintas a propósito).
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
    // POSICIONES + REGISTROS DE CONTEO (doble conteo)
    // ============================================================

    // Todas las posiciones de bodega con su información actual del sistema
    // y, si existen, los registros de Conteo #1 y Conteo #2 de este ciclo.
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
                        COALESCE(col1.nombre, u1.nombreCompleto, u1.nombre_usuario) AS c1_colaborador,
                        r1.fecha_registro AS c1_fecha,

                        r2.id AS c2_id, r2.sku_contado AS c2_sku, r2.estibas_contadas AS c2_estibas,
                        r2.cajas_contadas AS c2_cajas, r2.pzas_calculadas AS c2_pzas,
                        COALESCE(col2.nombre, u2.nombreCompleto, u2.nombre_usuario) AS c2_colaborador,
                        r2.fecha_registro AS c2_fecha

                    FROM posiciones pos
                    LEFT JOIN detalle_posiciones dp ON pos.id_posicion = dp.id_posicion
                    LEFT JOIN registros_conteo r1 ON r1.id_posicion = pos.id_posicion AND r1.id_conteo = :id_conteo1 AND r1.numero_conteo = 1
                    LEFT JOIN colaboradores col1 ON r1.id_colaborador = col1.id_colaborador
                    LEFT JOIN usuarios u1 ON r1.id_usuario_registro = u1.id_usuario
                    LEFT JOIN registros_conteo r2 ON r2.id_posicion = pos.id_posicion AND r2.id_conteo = :id_conteo2 AND r2.numero_conteo = 2
                    LEFT JOIN colaboradores col2 ON r2.id_colaborador = col2.id_colaborador
                    LEFT JOIN usuarios u2 ON r2.id_usuario_registro = u2.id_usuario
                    GROUP BY pos.id_posicion
                    ORDER BY pos.id_posicion ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_conteo1' => $idConteo, ':id_conteo2' => $idConteo]);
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
            $sql = "SELECT rc.*, COALESCE(col.nombre, u.nombreCompleto, u.nombre_usuario) AS colaborador_nombre
                    FROM registros_conteo rc
                    LEFT JOIN colaboradores col ON rc.id_colaborador = col.id_colaborador
                    LEFT JOIN usuarios u ON rc.id_usuario_registro = u.id_usuario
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

    public function guardarRegistro($idConteo, $idPosicion, $numeroConteo, $skuContado, $estibas, $cajas, $idColaborador, $idUsuarioRegistro) {
        try {
            $pzas = $this->calcularPiezas($skuContado, $estibas, $cajas);

            $sql = "INSERT INTO registros_conteo
                        (id_conteo, id_posicion, numero_conteo, sku_contado, estibas_contadas, cajas_contadas, pzas_calculadas, id_colaborador, id_usuario_registro, fecha_registro)
                    VALUES
                        (:id_conteo, :id_posicion, :numero_conteo, :sku_contado, :estibas, :cajas, :pzas, :id_colaborador, :id_usuario_registro, NOW())
                    ON DUPLICATE KEY UPDATE
                        sku_contado = VALUES(sku_contado),
                        estibas_contadas = VALUES(estibas_contadas),
                        cajas_contadas = VALUES(cajas_contadas),
                        pzas_calculadas = VALUES(pzas_calculadas),
                        id_colaborador = VALUES(id_colaborador),
                        id_usuario_registro = VALUES(id_usuario_registro),
                        fecha_registro = NOW()";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_conteo'          => $idConteo,
                ':id_posicion'        => $idPosicion,
                ':numero_conteo'      => $numeroConteo,
                ':sku_contado'        => $skuContado,
                ':estibas'            => $estibas,
                ':cajas'              => $cajas,
                ':pzas'               => $pzas,
                ':id_colaborador'     => $idColaborador ?: null,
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

            $stmt1 = $this->db->prepare("SELECT COUNT(*) FROM registros_conteo WHERE id_conteo = :id AND numero_conteo = 1");
            $stmt1->execute([':id' => $idConteo]);
            $conteo1 = (int) $stmt1->fetchColumn();

            $stmt2 = $this->db->prepare("SELECT COUNT(*) FROM registros_conteo WHERE id_conteo = :id AND numero_conteo = 2");
            $stmt2->execute([':id' => $idConteo]);
            $conteo2 = (int) $stmt2->fetchColumn();

            return [
                'total'                 => $total,
                'conteo1_realizados'    => $conteo1,
                'conteo1_pendientes'    => $total - $conteo1,
                'conteo1_porcentaje'    => $total > 0 ? round(($conteo1 / $total) * 100) : 0,
                'conteo2_realizados'    => $conteo2,
                'conteo2_pendientes'    => $total - $conteo2,
                'conteo2_porcentaje'    => $total > 0 ? round(($conteo2 / $total) * 100) : 0,
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerEstadisticasConteo: " . $e->getMessage());
            return ['total' => 0, 'conteo1_realizados' => 0, 'conteo1_pendientes' => 0, 'conteo1_porcentaje' => 0, 'conteo2_realizados' => 0, 'conteo2_pendientes' => 0, 'conteo2_porcentaje' => 0];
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

    public function obtenerAsignaciones($idConteo) {
        try {
            $sql = "SELECT a.*, u.nombreCompleto AS usuario_nombre, r.nombre_rol AS usuario_rol
                    FROM asignaciones_conteo a
                    LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                    LEFT JOIN roles r ON u.id_rol = r.id_rol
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

    public function crearAsignacion($idConteo, $pasillo, $seccionFisica, $numeroConteo, $idUsuario) {
        try {
            $sql = "INSERT INTO asignaciones_conteo (id_conteo, pasillo, seccion_fisica, numero_conteo, id_usuario)
                    VALUES (:id_conteo, :pasillo, :seccion, :numero_conteo, :id_usuario)
                    ON DUPLICATE KEY UPDATE id_usuario = VALUES(id_usuario)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_conteo'     => $idConteo,
                ':pasillo'       => $pasillo,
                ':seccion'       => $seccionFisica,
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
                "INSERT INTO stock_sap (id_conteo, sku, descripcion, stock_total, id_usuario_carga, fecha_carga)
                 VALUES (:id_conteo, :sku, :descripcion, :stock, :id_usuario, NOW())"
            );

            $insertados = 0;
            foreach ($filas as $fila) {
                $sku = trim((string) $fila['sku']);
                if ($sku === '') continue;
                $ins->execute([
                    ':id_conteo'   => $idConteo,
                    ':sku'         => $sku,
                    ':descripcion' => $fila['descripcion'] ?? null,
                    ':stock'       => $fila['stock'] ?? 0,
                    ':id_usuario'  => $idUsuario,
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
    // RECONCILIACIÓN (Avance): stock SAP vs conteo físico, por SKU
    // ============================================================

    public function obtenerReconciliacion($idConteo) {
        try {
            $sql = "SELECT
                        s.sku,
                        s.descripcion,
                        s.stock_total,
                        COALESCE(c1.pzas_c1, 0) AS pzas_conteo1,
                        COALESCE(c2.pzas_c2, 0) AS pzas_conteo2
                    FROM stock_sap s
                    LEFT JOIN (
                        SELECT sku_contado AS sku, SUM(pzas_calculadas) AS pzas_c1
                        FROM registros_conteo
                        WHERE id_conteo = :id_conteo1 AND numero_conteo = 1
                        GROUP BY sku_contado
                    ) c1 ON c1.sku = s.sku
                    LEFT JOIN (
                        SELECT sku_contado AS sku, SUM(pzas_calculadas) AS pzas_c2
                        FROM registros_conteo
                        WHERE id_conteo = :id_conteo2 AND numero_conteo = 2
                        GROUP BY sku_contado
                    ) c2 ON c2.sku = s.sku
                    WHERE s.id_conteo = :id_conteo3
                    ORDER BY s.sku ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_conteo1' => $idConteo, ':id_conteo2' => $idConteo, ':id_conteo3' => $idConteo]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($filas as &$fila) {
                $stockTotal = (float) $fila['stock_total'];
                $pzasC1 = (int) $fila['pzas_conteo1'];
                $pzasC2 = (int) $fila['pzas_conteo2'];

                $fila['avance_conteo1'] = $stockTotal > 0 ? round(($pzasC1 / $stockTotal) * 100, 1) : 0;
                $fila['diferencia_conteo1'] = $pzasC1 - $stockTotal;
                $fila['coinciden_conteos'] = ($pzasC1 === $pzasC2);
            }

            return $filas;
        } catch (PDOException $e) {
            error_log("Error en obtenerReconciliacion: " . $e->getMessage());
            return [];
        }
    }
}
?>
