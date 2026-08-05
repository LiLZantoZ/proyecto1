<?php
require_once __DIR__ . '/../../config/config.php';

function obtenerUsuarioPorId($pdo, $id_usuario) {
    $sql = "SELECT * FROM usuarios WHERE id_usuario = :id_usuario LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id_usuario' => $id_usuario]);
    return $stmt->fetch();
}

function actualizarDatosUsuario($pdo, $id_usuario, $nombreCompleto, $nombre_usuario, $cedula_usuario, $telefono_usuario, $contrasena_hash = null) {
    if ($contrasena_hash) {
        $sql = "UPDATE usuarios 
                SET nombreCompleto = :nombreCompleto, 
                    nombre_usuario = :nombre_usuario, 
                    cedula_usuario = :cedula_usuario, 
                    telefono_usuario = :telefono_usuario, 
                    contrasena_usuario = :contrasena_usuario 
                WHERE id_usuario = :id_usuario";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            'nombreCompleto'     => $nombreCompleto,
            'nombre_usuario'     => $nombre_usuario,
            'cedula_usuario'     => $cedula_usuario,
            'telefono_usuario'   => $telefono_usuario,
            'contrasena_usuario' => $contrasena_hash,
            'id_usuario'         => $id_usuario
        ]);
    } else {
        $sql = "UPDATE usuarios 
                SET nombreCompleto = :nombreCompleto, 
                    nombre_usuario = :nombre_usuario, 
                    cedula_usuario = :cedula_usuario, 
                    telefono_usuario = :telefono_usuario 
                WHERE id_usuario = :id_usuario";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            'nombreCompleto'   => $nombreCompleto,
            'nombre_usuario'   => $nombre_usuario,
            'cedula_usuario'   => $cedula_usuario,
            'telefono_usuario' => $telefono_usuario,
            'id_usuario'       => $id_usuario
        ]);
    }
}

function actualizarFotoUsuario($pdo, $id_usuario, $imagen_url) {
    $sql = "UPDATE usuarios SET imagen_url_Usuario = :imagen_url WHERE id_usuario = :id_usuario";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        'imagen_url' => $imagen_url,
        'id_usuario' => $id_usuario
    ]);
}
?>