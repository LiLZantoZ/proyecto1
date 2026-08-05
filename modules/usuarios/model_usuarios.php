<?php
require_once __DIR__ . '/../../config/config.php';

class UsuarioModel {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    // LEER: Obtener todos los usuarios con su rol correspondiente
    public function obtenerTodos() {
        $sql = "SELECT u.*, r.nombre_rol 
                FROM usuarios u 
                LEFT JOIN roles r ON u.id_rol = r.id_rol";
        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // LEER: Obtener un usuario por su ID
    public function obtenerPorId($id_usuario) {
        $sql = "SELECT * FROM usuarios WHERE id_usuario = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id_usuario]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // CREAR: Registrar un nuevo usuario
    public function crear($nombre_usuario, $cedula_usuario, $contrasena_usuario, $estado, $id_rol, $Imagen_url_Usuario, $nombreCompleto, $telefono_usuario) {
        $sql = "INSERT INTO usuarios (nombre_usuario, cedula_usuario, contrasena_usuario, estado, id_rol, Imagen_url_Usuario, nombreCompleto, telefono_usuario, fecha_creacion) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            $nombre_usuario, 
            $cedula_usuario, 
            $contrasena_usuario, 
            $estado, 
            $id_rol, 
            $Imagen_url_Usuario, 
            $nombreCompleto, 
            $telefono_usuario
        ]);
    }

    // ACTUALIZAR: Modificar los datos de un usuario existente
    public function actualizar($id_usuario, $nombre_usuario, $cedula_usuario, $estado, $id_rol, $Imagen_url_Usuario, $nombreCompleto, $telefono_usuario, $contrasena_usuario = null) {
        if (!empty($contrasena_usuario)) {
            // Si se proporciona una nueva contraseña, se actualiza también
            $sql = "UPDATE usuarios 
                    SET nombre_usuario = ?, cedula_usuario = ?, estado = ?, id_rol = ?, Imagen_url_Usuario = ?, nombreCompleto = ?, telefono_usuario = ?, contrasena_usuario = ? 
                    WHERE id_usuario = ?";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                $nombre_usuario, 
                $cedula_usuario, 
                $estado, 
                $id_rol, 
                $Imagen_url_Usuario, 
                $nombreCompleto, 
                $telefono_usuario, 
                $contrasena_usuario, 
                $id_usuario
            ]);
        } else {
            // Si no se cambia la contraseña, se mantienen los datos anteriores de la misma
            $sql = "UPDATE usuarios 
                    SET nombre_usuario = ?, cedula_usuario = ?, estado = ?, id_rol = ?, Imagen_url_Usuario = ?, nombreCompleto = ?, telefono_usuario = ? 
                    WHERE id_usuario = ?";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                $nombre_usuario, 
                $cedula_usuario, 
                $estado, 
                $id_rol, 
                $Imagen_url_Usuario, 
                $nombreCompleto, 
                $telefono_usuario, 
                $id_usuario
            ]);
        }
    }

    // ELIMINAR: Borrar un usuario de la base de datos por su ID
    public function eliminar($id_usuario) {
        $sql = "DELETE FROM usuarios WHERE id_usuario = ?";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$id_usuario]);
    }
}
?>