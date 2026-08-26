<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/model_usuarios.php';

$idActividad = registrarRendimientoAutomatico($conexion);

requierePermiso('modulo_usuarios', BASE_URL . '/public/login.php');

$usuarioModel = new UsuarioModel($pdo);
$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

// Protección CSRF: toda petición que modifique datos (POST, o el enlace GET de eliminar) debe traer el token
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $accion === 'eliminar') {
    validarCSRF();
}

// Resuelve el nombre del rol a partir de su ID, para mostrarlo en la trazabilidad
function obtenerNombreRol($pdo, $id_rol) {
    if (empty($id_rol)) {
        return 'sin rol asignado';
    }
    $stmt = $pdo->prepare("SELECT nombre_rol FROM roles WHERE id_rol = ?");
    $stmt->execute([$id_rol]);
    return $stmt->fetchColumn() ?: 'rol desconocido';
}

// Resuelve el Tipo de Despacho que hay que guardar. El desplegable solo se muestra para el rol
// Despacho, pero eso es cosa del navegador: acá se vuelve a decidir contra la base, porque una
// petición armada a mano puede mandar tipo_despacho con cualquier rol, o un valor inventado.
// Para cualquier otro rol devuelve null, que es lo que corresponde guardar.
function resolverTipoDespacho($pdo, $id_rol, $valorEnviado) {
    if (obtenerNombreRol($pdo, $id_rol) !== 'Despacho') {
        return null;
    }
    $valor = trim((string) $valorEnviado);
    return in_array($valor, ['Nacionales', 'Locales'], true) ? $valor : null;
}

// Arma una descripción humana y completa de un usuario, para el registro de trazabilidad
function describirUsuario($nombreCompleto, $nombreUsuario, $cedula, $telefono, $nombreRol, $estado, $tipoDespacho = null) {
    $partes = ["\"{$nombreCompleto}\"", "usuario {$nombreUsuario}", "cédula {$cedula}"];
    if (!empty($telefono)) $partes[] = "tel. {$telefono}";
    $partes[] = "rol {$nombreRol}" . (!empty($tipoDespacho) ? " ({$tipoDespacho})" : '');
    $partes[] = "estado {$estado}";
    return implode(', ', $partes);
}

switch ($accion) {
    // -------------------------------------------------------------
    // AJAX: PÁGINA DE LA TABLA (con búsqueda server-side)
    // -------------------------------------------------------------
    case 'obtener_pagina':
        header('Content-Type: application/json');
        $busqueda = trim($_GET['busqueda'] ?? '');
        $pagina = (int) ($_GET['pagina'] ?? 1);
        echo json_encode($usuarioModel->obtenerTodosPaginado($busqueda, $pagina));
        exit();

    case 'crear':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nombreCompleto   = trim($_POST['nombreCompleto'] ?? '');
            $nombre_usuario   = trim($_POST['nombre_usuario'] ?? '');
            $cedula_usuario   = trim($_POST['cedula_usuario'] ?? '');
            $telefono_usuario = trim($_POST['telefono_usuario'] ?? '');
            $estado           = $_POST['estado'] ?? 'Activo';
            $id_rol           = !empty($_POST['id_rol']) ? $_POST['id_rol'] : null;
            $tipo_despacho    = resolverTipoDespacho($pdo, $id_rol, $_POST['tipo_despacho'] ?? '');

            // Todos los campos son obligatorios al crear un usuario (a pedido del usuario) —
            // el atributo required del formulario ya lo exige en el navegador, pero se vuelve a
            // validar acá porque ese chequeo se puede saltar con una petición directa.
            $archivoImagenEnviado = (isset($_FILES['Imagen_url_Usuario']) && $_FILES['Imagen_url_Usuario']['error'] === UPLOAD_ERR_OK)
                || (isset($_FILES['imagen_url_usuario']) && $_FILES['imagen_url_usuario']['error'] === UPLOAD_ERR_OK);
            if (empty($nombreCompleto) || empty($nombre_usuario) || empty($cedula_usuario) || empty($telefono_usuario)
                || empty($estado) || empty($id_rol) || !$archivoImagenEnviado) {
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?error=campos_vacios");
                exit();
            }

            if (strlen($_POST['contrasena_usuario'] ?? '') < 8) {
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?error=password_corta");
                exit();
            }

            $contrasena = password_hash($_POST['contrasena_usuario'], PASSWORD_DEFAULT);

            $imagen_url = 'assets/img/default.png';
            $archivoSubido = null;
            if (isset($_FILES['Imagen_url_Usuario']) && $_FILES['Imagen_url_Usuario']['error'] === UPLOAD_ERR_OK) {
                $archivoSubido = $_FILES['Imagen_url_Usuario'];
            } elseif (isset($_FILES['imagen_url_usuario']) && $_FILES['imagen_url_usuario']['error'] === UPLOAD_ERR_OK) {
                $archivoSubido = $_FILES['imagen_url_usuario'];
            }

            if ($archivoSubido) {
                $extension = strtolower(pathinfo($archivoSubido['name'], PATHINFO_EXTENSION));
                $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($extension, $extensionesPermitidas, true)
                    && $archivoSubido['size'] <= 5 * 1024 * 1024
                    && getimagesize($archivoSubido['tmp_name']) !== false) {
                    $nombreArchivo = time() . '_' . uniqid() . '.' . $extension;
                    $dirDestino = __DIR__ . '/../../assets/img/uploads/';
                    if (!is_dir($dirDestino)) {
                        mkdir($dirDestino, 0755, true);
                    }
                    $rutaDestino = $dirDestino . $nombreArchivo;
                    if (move_uploaded_file($archivoSubido['tmp_name'], $rutaDestino)) {
                        $imagen_url = 'assets/img/uploads/' . $nombreArchivo;
                    }
                }
            }

            $resultado = $usuarioModel->crear(
                $nombre_usuario, 
                $cedula_usuario, 
                $contrasena, 
                $estado, 
                $id_rol, 
                $imagen_url, 
                $nombreCompleto, 
                $telefono_usuario, 
                $tipo_despacho
            );

            if ($resultado) {
                $nombreRol = obtenerNombreRol($pdo, $id_rol);
                $detalle = "Registró al usuario: " . describirUsuario($nombreCompleto, $nombre_usuario, $cedula_usuario, $telefono_usuario, $nombreRol, $estado, $tipo_despacho);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?exito=creado");
            } else {
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?error=error_bd");
            }
            exit();
        }
        break;

    case 'actualizar':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id_usuario       = $_POST['id_usuario'] ?? '';
            $nombreCompleto   = $_POST['nombreCompleto'] ?? '';
            $nombre_usuario   = $_POST['nombre_usuario'] ?? '';
            $cedula_usuario   = $_POST['cedula_usuario'] ?? '';
            $telefono_usuario = $_POST['telefono_usuario'] ?? '';
            $estado           = $_POST['estado'] ?? 'Activo';
            $id_rol           = !empty($_POST['id_rol']) ? $_POST['id_rol'] : null;
            $tipo_despacho    = resolverTipoDespacho($pdo, $id_rol, $_POST['tipo_despacho'] ?? '');
            $imagen_url       = $_POST['imagen_actual'] ?? '';

            if (isset($_FILES['imagen_url_usuario']) && $_FILES['imagen_url_usuario']['error'] === UPLOAD_ERR_OK) {
                $extension = strtolower(pathinfo($_FILES['imagen_url_usuario']['name'], PATHINFO_EXTENSION));
                $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($extension, $extensionesPermitidas, true)
                    && $_FILES['imagen_url_usuario']['size'] <= 5 * 1024 * 1024
                    && getimagesize($_FILES['imagen_url_usuario']['tmp_name']) !== false) {
                    $nombreArchivo = time() . '_' . uniqid() . '.' . $extension;
                    $dirDestino = __DIR__ . '/../../assets/img/uploads/';
                    if (!is_dir($dirDestino)) {
                        mkdir($dirDestino, 0755, true);
                    }
                    $rutaDestino = $dirDestino . $nombreArchivo;
                    if (move_uploaded_file($_FILES['imagen_url_usuario']['tmp_name'], $rutaDestino)) {
                        $imagen_url = 'assets/img/uploads/' . $nombreArchivo;
                    }
                }
            }

            $contrasena = null;
            if (!empty($_POST['contrasena_usuario'])) {
                if (strlen($_POST['contrasena_usuario']) < 8) {
                    header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?error=password_corta");
                    exit();
                }
                $contrasena = password_hash($_POST['contrasena_usuario'], PASSWORD_DEFAULT);
            }

            $resultado = $usuarioModel->actualizar(
                $id_usuario, 
                $nombre_usuario, 
                $cedula_usuario, 
                $estado, 
                $id_rol, 
                $imagen_url, 
                $nombreCompleto, 
                $telefono_usuario, 
                $contrasena, 
                $tipo_despacho
            );

            if ($resultado) {
                $nombreRol = obtenerNombreRol($pdo, $id_rol);
                $detalle = "Actualizó al usuario: " . describirUsuario($nombreCompleto, $nombre_usuario, $cedula_usuario, $telefono_usuario, $nombreRol, $estado, $tipo_despacho);
                actualizarDetalleActividad($pdo, $idActividad, $detalle);
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?exito=actualizado");
            } else {
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?error=error_actualizar");
            }
            exit();
        }
        break;

    case 'eliminar':
        $id_usuario = $_GET['id'] ?? '';
        if (!empty($id_usuario)) {
            // Se consulta el usuario ANTES de borrarlo para poder describirlo en la trazabilidad
            $usuarioAEliminar = $usuarioModel->obtenerPorId($id_usuario);
            $resultado = $usuarioModel->eliminar($id_usuario);
            if ($resultado) {
                if ($usuarioAEliminar) {
                    $nombreRol = obtenerNombreRol($pdo, $usuarioAEliminar['id_rol']);
                    $detalle = "Eliminó al usuario: " . describirUsuario(
                        $usuarioAEliminar['nombreCompleto'] ?? '',
                        $usuarioAEliminar['nombre_usuario'] ?? '',
                        $usuarioAEliminar['cedula_usuario'] ?? '',
                        $usuarioAEliminar['telefono_usuario'] ?? '',
                        $nombreRol,
                        $usuarioAEliminar['estado'] ?? ''
                    );
                    actualizarDetalleActividad($pdo, $idActividad, $detalle);
                }
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?exito=eliminado");
            } else {
                header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php?error=error_eliminar");
            }
            exit();
        }
        break;

    case 'ver_rendimiento':
        header('Content-Type: application/json');
        $id_usuario = $_GET['id_usuario'] ?? 0;
        try {
            $stmt = $pdo->prepare(
                "SELECT DATE_FORMAT(fecha_hora, '%d/%m/%Y %H:%i') as fecha_formateada, modulo, accion
                 FROM historial_actividades
                 WHERE id_usuario = ?
                 ORDER BY fecha_hora DESC
                 LIMIT 50"
            );
            $stmt->execute([$id_usuario]);
            $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => $registros]);
        } catch (Exception $e) {
            error_log("Error en ver_rendimiento: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'No se pudo cargar el rendimiento del usuario.']);
        }
        exit();
        break;

    default:
        header("Location: " . BASE_URL . "/modules/usuarios/views/usuarios.php");
        exit();
}
?>