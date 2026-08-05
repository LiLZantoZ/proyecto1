<?php
// modules/tienda/model_tienda.php
class TiendaModel {
    private $db;

    public function __construct() {
        global $pdo;
        $this->db = $pdo;
    }

    // ============================================================
    // SECCIONES
    // ============================================================

    public function obtenerSecciones() {
        try {
            $sql = "SELECT * FROM secciones_tienda ORDER BY id_seccion ASC";
            $stmt = $this->db->query($sql);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerSecciones: " . $e->getMessage());
            return [];
        }
    }

    public function obtenerSeccionPorId($id_seccion) {
        try {
            $sql = "SELECT * FROM secciones_tienda WHERE id_seccion = :id_seccion LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_seccion' => $id_seccion]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerSeccionPorId: " . $e->getMessage());
            return false;
        }
    }

    public function existeNombreSeccion($nombre, $id_excluir = null) {
        try {
            if ($id_excluir) {
                $sql = "SELECT COUNT(*) FROM secciones_tienda WHERE nombre_seccion = :nombre AND id_seccion != :id_excluir";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':nombre' => $nombre, ':id_excluir' => $id_excluir]);
            } else {
                $sql = "SELECT COUNT(*) FROM secciones_tienda WHERE nombre_seccion = :nombre";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':nombre' => $nombre]);
            }
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error en existeNombreSeccion: " . $e->getMessage());
            return false;
        }
    }

    public function crearSeccion($nombre) {
        try {
            $sql = "INSERT INTO secciones_tienda (nombre_seccion) VALUES (:nombre)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':nombre' => $nombre]);
        } catch (PDOException $e) {
            error_log("Error en crearSeccion: " . $e->getMessage());
            return false;
        }
    }

    public function actualizarSeccion($id_seccion, $nombre) {
        try {
            $sql = "UPDATE secciones_tienda SET nombre_seccion = :nombre WHERE id_seccion = :id_seccion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':nombre' => $nombre, ':id_seccion' => $id_seccion]);
        } catch (PDOException $e) {
            error_log("Error en actualizarSeccion: " . $e->getMessage());
            return false;
        }
    }

    // Al eliminar la sección, sus posiciones y detalles se borran en cascada (FK ON DELETE CASCADE)
    public function eliminarSeccion($id_seccion) {
        try {
            $sql = "DELETE FROM secciones_tienda WHERE id_seccion = :id_seccion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_seccion' => $id_seccion]);
        } catch (PDOException $e) {
            error_log("Error en eliminarSeccion: " . $e->getMessage());
            return false;
        }
    }

    // ============================================================
    // POSICIONES
    // ============================================================

    // Obtiene todas las secciones con sus posiciones (y datos de la estiba) agrupadas,
    // listas para que la vista las recorra sección por sección.
    public function obtenerTodoAgrupado() {
        try {
            $sql = "SELECT
                        s.id_seccion,
                        s.nombre_seccion,
                        pt.id_posicion,
                        pt.ubicacion,
                        pt.estado,
                        GROUP_CONCAT(DISTINCT dpt.sku_producto SEPARATOR ', ') AS skus_asignados,
                        MAX(dpt.cantidad_cajas) AS cantidad_cajas,
                        MAX(dpt.lote) AS lote,
                        MAX(dpt.fecha_vencimiento) AS fecha_vencimiento,
                        MAX(dpt.estiba_completa) AS estiba_completa
                    FROM secciones_tienda s
                    LEFT JOIN posiciones_tienda pt ON pt.id_seccion = s.id_seccion
                    LEFT JOIN detalle_posiciones_tienda dpt ON dpt.id_posicion = pt.id_posicion
                    GROUP BY s.id_seccion, pt.id_posicion
                    ORDER BY s.id_seccion ASC, pt.id_posicion ASC";
            $stmt = $this->db->query($sql);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $secciones = [];
            foreach ($filas as $fila) {
                $idSeccion = $fila['id_seccion'];
                if (!isset($secciones[$idSeccion])) {
                    $secciones[$idSeccion] = [
                        'id_seccion'     => $idSeccion,
                        'nombre_seccion' => $fila['nombre_seccion'],
                        'posiciones'     => []
                    ];
                }
                if (!empty($fila['id_posicion'])) {
                    $secciones[$idSeccion]['posiciones'][] = $fila;
                }
            }
            return array_values($secciones);
        } catch (PDOException $e) {
            error_log("Error en obtenerTodoAgrupado: " . $e->getMessage());
            return [];
        }
    }

    public function existeUbicacion($ubicacion, $id_excluir = null) {
        try {
            if ($id_excluir) {
                $sql = "SELECT COUNT(*) FROM posiciones_tienda WHERE ubicacion = :ubicacion AND id_posicion != :id_excluir";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':ubicacion' => $ubicacion, ':id_excluir' => $id_excluir]);
            } else {
                $sql = "SELECT COUNT(*) FROM posiciones_tienda WHERE ubicacion = :ubicacion";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':ubicacion' => $ubicacion]);
            }
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error en existeUbicacion: " . $e->getMessage());
            return false;
        }
    }

    public function obtenerPosicionPorId($id_posicion) {
        try {
            $sql = "SELECT pt.*, s.nombre_seccion
                    FROM posiciones_tienda pt
                    LEFT JOIN secciones_tienda s ON pt.id_seccion = s.id_seccion
                    WHERE pt.id_posicion = :id_posicion LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_posicion' => $id_posicion]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerPosicionPorId: " . $e->getMessage());
            return false;
        }
    }

    public function crearPosicion($ubicacion, $id_seccion, $estado = 'Disponible') {
        try {
            $sql = "INSERT INTO posiciones_tienda (ubicacion, id_seccion, estado) VALUES (:ubicacion, :id_seccion, :estado)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':ubicacion'  => $ubicacion,
                ':id_seccion' => $id_seccion,
                ':estado'     => $estado
            ]);
        } catch (PDOException $e) {
            error_log("Error en crearPosicion: " . $e->getMessage());
            return false;
        }
    }

    public function eliminarPosicion($id_posicion) {
        try {
            $sql = "DELETE FROM posiciones_tienda WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_posicion' => $id_posicion]);
        } catch (PDOException $e) {
            error_log("Error en eliminarPosicion: " . $e->getMessage());
            return false;
        }
    }

    // ============================================================
    // DETALLE / ESTIBAS
    // ============================================================

    public function agregarDetalle($id_posicion, $sku_producto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null, $id_usuario_registro = null) {
        try {
            $sql = "INSERT INTO detalle_posiciones_tienda (id_posicion, sku_producto, lote, cantidad_cajas, estiba_completa, fecha_vencimiento, observaciones, id_usuario_registro)
                    VALUES (:id_posicion, :sku_producto, :lote, :cantidad_cajas, :estiba_completa, :fecha_vencimiento, :observaciones, :id_usuario_registro)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_posicion'         => $id_posicion,
                ':sku_producto'        => $sku_producto,
                ':lote'                => !empty($lote) ? $lote : null,
                ':cantidad_cajas'      => $cantidad_cajas,
                ':estiba_completa'     => $estiba_completa,
                ':fecha_vencimiento'   => $fecha_vencimiento,
                ':observaciones'       => $observaciones,
                ':id_usuario_registro' => $id_usuario_registro
            ]);
        } catch (PDOException $e) {
            error_log("Error en agregarDetalle: " . $e->getMessage());
            return false;
        }
    }

    // No modifica id_usuario_registro: conserva siempre a quien agregó la estiba originalmente
    public function actualizarDetalle($id_posicion, $sku_producto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null) {
        try {
            $sql = "UPDATE detalle_posiciones_tienda
                    SET sku_producto = :sku_producto,
                        lote = :lote,
                        cantidad_cajas = :cantidad_cajas,
                        estiba_completa = :estiba_completa,
                        fecha_vencimiento = :fecha_vencimiento,
                        observaciones = :observaciones
                    WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id_posicion'       => $id_posicion,
                ':sku_producto'      => $sku_producto,
                ':lote'              => !empty($lote) ? $lote : null,
                ':cantidad_cajas'    => $cantidad_cajas,
                ':estiba_completa'   => $estiba_completa,
                ':fecha_vencimiento' => $fecha_vencimiento,
                ':observaciones'     => $observaciones
            ]);
        } catch (PDOException $e) {
            error_log("Error en actualizarDetalle: " . $e->getMessage());
            return false;
        }
    }

    public function obtenerDetallePorPosicion($id_posicion) {
        try {
            $sql = "SELECT dpt.*,
                           pt.ubicacion,
                           COALESCE(u.nombreCompleto, u.nombre_usuario) AS nombre_usuario_registro
                    FROM detalle_posiciones_tienda dpt
                    LEFT JOIN usuarios u ON dpt.id_usuario_registro = u.id_usuario
                    LEFT JOIN posiciones_tienda pt ON dpt.id_posicion = pt.id_posicion
                    WHERE dpt.id_posicion = :id_posicion LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id_posicion' => $id_posicion]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en obtenerDetallePorPosicion: " . $e->getMessage());
            return false;
        }
    }

    public function eliminarDetallePorPosicion($id_posicion) {
        try {
            $sql = "DELETE FROM detalle_posiciones_tienda WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_posicion' => $id_posicion]);
        } catch (PDOException $e) {
            error_log("Error en eliminarDetallePorPosicion: " . $e->getMessage());
            return false;
        }
    }

    // Suma total de unidades y cantidad de cajas completas, filtrado por el mismo texto del
    // buscador (ubicación o SKU). Con el buscador vacío, da el total general de toda la tienda.
    public function obtenerResumenCajasEstibas($busqueda = '') {
        try {
            $sql = "SELECT
                        COALESCE(SUM(CASE WHEN dpt.estiba_completa = 0 THEN dpt.cantidad_cajas ELSE 0 END), 0) AS total_cajas,
                        COALESCE(SUM(CASE WHEN dpt.estiba_completa = 1 THEN 1 ELSE 0 END), 0) AS total_estibas
                    FROM detalle_posiciones_tienda dpt
                    JOIN posiciones_tienda pt ON dpt.id_posicion = pt.id_posicion";
            $params = [];
            if (!empty($busqueda)) {
                $sql .= " WHERE pt.ubicacion LIKE :busqueda_ubicacion OR dpt.sku_producto LIKE :busqueda_sku";
                $params[':busqueda_ubicacion'] = '%' . $busqueda . '%';
                $params[':busqueda_sku'] = '%' . $busqueda . '%';
            }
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

    // ============================================================
    // ESTADÍSTICAS
    // ============================================================

    public function obtenerEstadisticas() {
        try {
            $total = (int) $this->db->query("SELECT COUNT(*) FROM posiciones_tienda")->fetchColumn();
            $ocupadas = (int) $this->db->query("SELECT COUNT(DISTINCT id_posicion) FROM detalle_posiciones_tienda")->fetchColumn();
            $libres = $total - $ocupadas;

            return [
                'total'               => $total,
                'ocupadas'            => $ocupadas,
                'libres'              => $libres,
                'porcentaje_ocupadas' => $total > 0 ? round(($ocupadas / $total) * 100) : 0,
                'porcentaje_libres'   => $total > 0 ? round(($libres / $total) * 100) : 0,
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerEstadisticas: " . $e->getMessage());
            return ['total' => 0, 'ocupadas' => 0, 'libres' => 0, 'porcentaje_ocupadas' => 0, 'porcentaje_libres' => 0];
        }
    }
}
?>
