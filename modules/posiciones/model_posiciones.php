<?php
class PosicionModel {
    private $db;

    public function __construct() {
        global $pdo;
        $this->db = $pdo;
    }

    // Obtener todas las posiciones o filtrar por búsqueda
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

    // Verificar si la ubicación ya existe para evitar duplicados
    public function existeUbicacion($ubicacion, $id_excluir = null) {
        try {
            if ($id_excluir) {
                $sql = "SELECT COUNT(*) FROM posiciones WHERE ubicacion = :ubicacion AND id_posicion != :id_excluir";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':ubicacion' => $ubicacion, ':id_excluir' => $id_excluir]);
            } else {
                $sql = "SELECT COUNT(*) FROM posiciones WHERE ubicacion = :ubicacion";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':ubicacion' => $ubicacion]);
            }
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error en existeUbicacion: " . $e->getMessage());
            return false;
        }
    }

    // Crear una nueva posición
    public function crear($ubicacion, $id_producto = null, $estado = 'Disponible') {
        try {
            $sql = "INSERT INTO posiciones (ubicacion, id_producto, estado) VALUES (:ubicacion, :id_producto, :estado)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':ubicacion'   => $ubicacion,
                ':id_producto' => $id_producto,
                ':estado'      => $estado
            ]);
        } catch (PDOException $e) {
            error_log("Error en crear posición: " . $e->getMessage());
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

    // Agregar productos/detalles a una posición
    public function agregarProductos($id_posicion, $sku_producto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null, $id_usuario_registro = null) {
        try {
            $sql = "INSERT INTO detalle_posiciones (id_posicion, sku_producto, lote, cantidad_cajas, estiba_completa, fecha_vencimiento, observaciones, id_usuario_registro)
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
            error_log("Error en agregarProductos: " . $e->getMessage());
            return false;
        }
    }

    // Actualizar el detalle/producto de una posición existente (Evita duplicados)
    // No modifica id_usuario_registro: ese dato conserva siempre a quien agregó la estiba originalmente
    public function actualizarDetalle($id_posicion, $sku_producto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null) {
        try {
            $sql = "UPDATE detalle_posiciones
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

    // Suma total de cajas y cantidad de estibas completas, filtrado por el mismo texto del buscador
    // (ubicación o SKU). Con el buscador vacío, da el total general de toda la bodega.
    public function obtenerResumenCajasEstibas($busqueda = '') {
        try {
            $sql = "SELECT
                        COALESCE(SUM(CASE WHEN dp.estiba_completa = 0 THEN dp.cantidad_cajas ELSE 0 END), 0) AS total_cajas,
                        COALESCE(SUM(CASE WHEN dp.estiba_completa = 1 THEN 1 ELSE 0 END), 0) AS total_estibas
                    FROM detalle_posiciones dp
                    JOIN posiciones pos ON dp.id_posicion = pos.id_posicion";
            $params = [];
            if (!empty($busqueda)) {
                $sql .= " WHERE pos.ubicacion LIKE :busqueda_ubicacion OR dp.sku_producto LIKE :busqueda_sku";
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

    // Obtener conteos de ocupación para el panel de estadísticas
    public function obtenerEstadisticas() {
        try {
            $total = (int) $this->db->query("SELECT COUNT(*) FROM posiciones")->fetchColumn();
            $ocupadas = (int) $this->db->query("SELECT COUNT(DISTINCT id_posicion) FROM detalle_posiciones")->fetchColumn();
            $libres = $total - $ocupadas;

            return [
                'total'              => $total,
                'ocupadas'           => $ocupadas,
                'libres'             => $libres,
                'porcentaje_ocupadas'=> $total > 0 ? round(($ocupadas / $total) * 100) : 0,
                'porcentaje_libres'  => $total > 0 ? round(($libres / $total) * 100) : 0,
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerEstadisticas: " . $e->getMessage());
            return ['total' => 0, 'ocupadas' => 0, 'libres' => 0, 'porcentaje_ocupadas' => 0, 'porcentaje_libres' => 0];
        }
    }

    // Eliminar el detalle/productos de una posición específica
    public function eliminarDetallePorPosicion($id_posicion) {
        try {
            $sql = "DELETE FROM detalle_posiciones WHERE id_posicion = :id_posicion";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':id_posicion' => $id_posicion]);
        } catch (PDOException $e) {
            error_log("Error en eliminarDetallePorPosicion: " . $e->getMessage());
            return false;
        }
    }
}
?>