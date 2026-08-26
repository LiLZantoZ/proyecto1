<?php
require_once __DIR__ . '/../../config/config.php';

class UsuarioModel {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    // LEER: Obtener todos los usuarios con su rol correspondiente.
    // Lista explícita de columnas (nunca "SELECT u.*"): esta consulta alimenta
    // json_encode() en la vista para el modal de editar, y contrasena_usuario/
    // token_recuperacion no deben terminar nunca en el HTML enviado al navegador.
    public function obtenerTodos() {
        $sql = "SELECT u.id_usuario, u.nombre_usuario, u.cedula_usuario, u.estado, u.id_rol,
                       u.imagen_url_Usuario, u.nombreCompleto, u.telefono_usuario,
                       u.fecha_creacion, u.fecha_ultimo_acceso, u.tipo_despacho, r.nombre_rol
                FROM usuarios u
                LEFT JOIN roles r ON u.id_rol = r.id_rol";
        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // LEER paginado + búsqueda server-side (a diferencia de obtenerTodos(), que carga todo
    // de una — usado por la tabla de la vista, que antes filtraba solo lo ya cargado en el HTML)
    public function obtenerTodosPaginado($busqueda, $pagina, $porPagina = 50) {
        $pagina = max(1, (int) $pagina);
        $porPagina = max(1, (int) $porPagina);
        $offset = ($pagina - 1) * $porPagina;

        // Placeholders distintos por columna: con PDO::ATTR_EMULATE_PREPARES=false, MySQL no
        // permite reutilizar el mismo parámetro con nombre varias veces (SQLSTATE[HY093]).
        $condicionBusqueda = '';
        $params = [];
        if (!empty($busqueda)) {
            $condicionBusqueda = "WHERE (u.nombreCompleto LIKE :b1 OR u.nombre_usuario LIKE :b2
                OR u.cedula_usuario LIKE :b3 OR r.nombre_rol LIKE :b4)";
            $comodin = '%' . $busqueda . '%';
            $params = [':b1' => $comodin, ':b2' => $comodin, ':b3' => $comodin, ':b4' => $comodin];
        }

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*) FROM usuarios u LEFT JOIN roles r ON u.id_rol = r.id_rol {$condicionBusqueda}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT u.id_usuario, u.nombre_usuario, u.cedula_usuario, u.estado, u.id_rol,
                    u.imagen_url_Usuario, u.nombreCompleto, u.telefono_usuario,
                    u.fecha_creacion, u.fecha_ultimo_acceso, u.tipo_despacho, r.nombre_rol
             FROM usuarios u
             LEFT JOIN roles r ON u.id_rol = r.id_rol
             {$condicionBusqueda}
             ORDER BY u.nombreCompleto ASC
             LIMIT {$porPagina} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'filas' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'pagina_actual' => $pagina,
            'total_paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    }

    // LEER: Obtener un usuario por su ID
    public function obtenerPorId($id_usuario) {
        $sql = "SELECT * FROM usuarios WHERE id_usuario = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id_usuario]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // CREAR: Registrar un nuevo usuario
    // $tipo_despacho solo lo mandan los usuarios con rol Despacho (Nacionales o Locales); para
    // el resto llega null, que es lo que corresponde guardar.
    public function crear($nombre_usuario, $cedula_usuario, $contrasena_usuario, $estado, $id_rol, $Imagen_url_Usuario, $nombreCompleto, $telefono_usuario, $tipo_despacho = null) {
        $sql = "INSERT INTO usuarios (nombre_usuario, cedula_usuario, contrasena_usuario, estado, id_rol, Imagen_url_Usuario, nombreCompleto, telefono_usuario, tipo_despacho, fecha_creacion) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            $nombre_usuario, 
            $cedula_usuario, 
            $contrasena_usuario, 
            $estado, 
            $id_rol, 
            $Imagen_url_Usuario, 
            $nombreCompleto, 
            $telefono_usuario, 
            $tipo_despacho
        ]);
    }

    // ACTUALIZAR: Modificar los datos de un usuario existente
    public function actualizar($id_usuario, $nombre_usuario, $cedula_usuario, $estado, $id_rol, $Imagen_url_Usuario, $nombreCompleto, $telefono_usuario, $contrasena_usuario = null, $tipo_despacho = null) {
        if (!empty($contrasena_usuario)) {
            // Si se proporciona una nueva contraseña, se actualiza también
            $sql = "UPDATE usuarios 
                    SET nombre_usuario = ?, cedula_usuario = ?, estado = ?, id_rol = ?, Imagen_url_Usuario = ?, nombreCompleto = ?, telefono_usuario = ?, tipo_despacho = ?, contrasena_usuario = ? 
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
                $tipo_despacho, 
                $contrasena_usuario, 
                $id_usuario
            ]);
        } else {
            // Si no se cambia la contraseña, se mantienen los datos anteriores de la misma
            $sql = "UPDATE usuarios 
                    SET nombre_usuario = ?, cedula_usuario = ?, estado = ?, id_rol = ?, Imagen_url_Usuario = ?, nombreCompleto = ?, telefono_usuario = ?, tipo_despacho = ? 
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
                $tipo_despacho, 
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