<?php
// modules/trazabilidad/model_trazabilidad.php

// Obtiene el historial completo de acciones (con usuario y rol) para el panel de Trazabilidad.
// El "detalle" viene ya armado como frase humana desde cada controlador (productos, posiciones, usuarios).
function obtenerTrazabilidad($pdo) {
    try {
        $sql = "SELECT
                    ha.id,
                    ha.fecha_hora,
                    DATE_FORMAT(ha.fecha_hora, '%d/%m/%Y %H:%i') AS fecha_formateada,
                    ha.modulo,
                    ha.accion,
                    ha.detalle,
                    COALESCE(u.nombreCompleto, u.nombre_usuario, 'Usuario eliminado') AS nombre_usuario,
                    COALESCE(r.nombre_rol, 'Sin rol') AS nombre_rol
                FROM historial_actividades ha
                LEFT JOIN usuarios u ON ha.id_usuario = u.id_usuario
                LEFT JOIN roles r ON u.id_rol = r.id_rol
                ORDER BY ha.fecha_hora DESC
                LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error en obtenerTrazabilidad: " . $e->getMessage());
        return [];
    }
}
?>
