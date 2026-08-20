<?php
// modules/despacho/model_despacho_avisos.php
// Recordatorio de pedidos sin despachar, que llega a la campana cuando el usuario inicia sesión.
//
// Va en un archivo aparte del modelo principal a propósito: lo carga el controlador de LOGIN, que
// corre antes de que exista media sesión, y no conviene arrastrar ahí todo el modelo de despacho.

require_once __DIR__ . '/model_despacho.php';
require_once __DIR__ . '/../notificaciones/model_notificaciones.php';

// Crea el aviso si hay pedidos sin despachar y todavía no se emitió uno hoy para ese usuario.
// El control por día es lo que evita que entrar y salir tres veces deje tres avisos iguales.
// Devuelve true si creó el aviso.
function notificarPedidosPendientes($pdo, $idUsuario) {
    if (empty($idUsuario)) {
        return false;
    }

    try {
        $yaAvisado = $pdo->prepare(
            "SELECT COUNT(*) FROM notificaciones
             WHERE id_usuario_receptor = :id_usuario
               AND tipo_notificacion = 'pedidos_pendientes'
               AND DATE(fecha) = CURDATE()"
        );
        $yaAvisado->execute([':id_usuario' => $idUsuario]);
        if ((int) $yaAvisado->fetchColumn() > 0) {
            return false;
        }
    } catch (PDOException $e) {
        error_log('Error al revisar el aviso de pedidos pendientes: ' . $e->getMessage());
        return false;
    }

    $resumen = resumenPedidosPendientes($pdo);
    if ($resumen['total'] === 0) {
        return false;
    }

    $mensaje = "Tenés {$resumen['total']} pedido(s) sin despachar";
    if ($resumen['atrasados'] > 0) {
        $mensaje .= ", {$resumen['atrasados']} de días anteriores";
    }
    $mensaje .= ' (' . number_format($resumen['peso'], 0, ',', '.') . ' kg en total).';

    return (bool) crearNotificacion($pdo, null, $idUsuario, $mensaje, 'pedidos_pendientes');
}
