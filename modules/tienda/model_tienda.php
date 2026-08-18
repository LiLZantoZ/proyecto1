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

    // La columna posiciones_tienda.estado es un espejo de la ocupación real (tener o no filas en
    // detalle_posiciones_tienda); no se calcula al leer, así que hay que refrescarla después de cada
    // alta/baja de estiba. Si se queda vieja, el Excel exportado reporta como "Disponible"
    // posiciones que ya tienen producto encima — la UI de tarjetas no lo delata porque se guía
    // por skus_asignados, no por esta columna.
    private function sincronizarEstado($id_posicion) {
        try {
            $sql = "UPDATE posiciones_tienda p
                    SET p.estado = CASE
                            WHEN EXISTS (SELECT 1 FROM detalle_posiciones_tienda d WHERE d.id_posicion = p.id_posicion)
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

    // Crea también su propia fila en `productos` (enlazada por id_producto, FK real) para que
    // esta posición aparezca en Administrar Productos como una fila propia, editable/eliminable
    // sin afectar a otras posiciones con el mismo SKU — un mismo producto se duplica tantas veces
    // como se guarde en distintas posiciones (a pedido explícito del usuario 2026-08-14,
    // revirtiendo el bloqueo de la pasada anterior del mismo día). Mismo criterio que en Bodega
    // (model_posiciones.php::agregarProductos()). $nombreProducto/$contNeto vienen del catálogo de
    // SKU (el llamador ya validó que el SKU existe).
    public function agregarDetalle($id_posicion, $sku_producto, $nombreProducto, $contNeto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null, $id_usuario_registro = null) {
        try {
            $this->db->beginTransaction();

            $stmtProducto = $this->db->prepare(
                "INSERT INTO productos (Sku, nombre_producto, lote, fecha_vencimiento, estado, cont_neto)
                 VALUES (:sku, :nombre, :lote, :fecha, 'Disponible', :cont_neto)"
            );
            $stmtProducto->execute([
                ':sku'       => $sku_producto,
                ':nombre'    => $nombreProducto,
                // productos.lote es NOT NULL (a diferencia de detalle_posiciones_tienda.lote,
                // que sí acepta NULL) — de ahí el fallback a '' solo para esta tabla.
                ':lote'      => $lote ?: '',
                ':fecha'     => $fecha_vencimiento,
                ':cont_neto' => $contNeto,
            ]);
            $idProducto = (int) $this->db->lastInsertId();

            $sql = "INSERT INTO detalle_posiciones_tienda (id_posicion, sku_producto, id_producto, lote, cantidad_cajas, estiba_completa, fecha_vencimiento, observaciones, id_usuario_registro)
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
            error_log("Error en agregarDetalle: " . $e->getMessage());
            return false;
        }
    }

    // No modifica id_usuario_registro: conserva siempre a quien agregó la estiba originalmente.
    // Si la posición ya tiene una fila de producto propia enlazada (id_producto), se actualiza esa
    // misma fila; si no (fila vieja no migrada), se crea y se enlaza en este momento.
    public function actualizarDetalle($id_posicion, $sku_producto, $nombreProducto, $contNeto, $cantidad_cajas, $estiba_completa, $fecha_vencimiento, $observaciones, $lote = null) {
        try {
            $this->db->beginTransaction();

            // detalle_posiciones_tienda.lote acepta NULL; productos.lote es NOT NULL, de ahí
            // las dos variantes (mismo caso que en agregarDetalle()).
            $loteFinal = !empty($lote) ? $lote : null;
            $loteProducto = $lote ?: '';

            $stmtActual = $this->db->prepare("SELECT id_producto FROM detalle_posiciones_tienda WHERE id_posicion = :id_posicion LIMIT 1");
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

            $sql = "UPDATE detalle_posiciones_tienda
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

            // Porcentajes SIN redondear (valor exacto) — la vista decide cuántos decimales mostrar.
            return [
                'total'               => $total,
                'ocupadas'            => $ocupadas,
                'libres'              => $libres,
                'porcentaje_ocupadas' => $total > 0 ? ($ocupadas / $total) * 100 : 0,
                'porcentaje_libres'   => $total > 0 ? ($libres / $total) * 100 : 0,
            ];
        } catch (PDOException $e) {
            error_log("Error en obtenerEstadisticas: " . $e->getMessage());
            return ['total' => 0, 'ocupadas' => 0, 'libres' => 0, 'porcentaje_ocupadas' => 0, 'porcentaje_libres' => 0];
        }
    }
}
?>
