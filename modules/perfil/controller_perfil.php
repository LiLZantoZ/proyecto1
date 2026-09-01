<?php
// modules/perfil/controller_perfil.php
// config.php debe cargar antes de session_start() para que las cookies de sesión seguras se apliquen
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once(__DIR__ . '/model_perfil.php');

registrarRendimientoAutomatico($conexion);

// Directorio físico para subir las fotos de perfil
const UPLOAD_DIR = __DIR__ . '/../../public/assets/images/perfil/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
}

$accion = $_GET['accion'] ?? 'ver';
$mensjError = "";

try {
    switch ($accion) {
        case 'ver':
            global $pdo;
            $id_usuario = $_SESSION['usuario_id'];
            
            // Obtener datos frescos directamente de la base de datos
            $usuario = obtenerUsuarioPorId($pdo, $id_usuario);
            if (!$usuario) {
                throw new Exception("Usuario no encontrado en el sistema.");
            }
            
            $msg = $_GET['msg'] ?? null;
            $error = $_GET['error'] ?? null;

            include(__DIR__ . '/views/perfil.php');
            break;

        case 'actualizar_datos':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                global $pdo;
                $id_usuario       = $_SESSION['usuario_id'];
                $nombreCompleto   = trim($_POST['nombreCompleto'] ?? '');
                $nombre_usuario   = trim($_POST['nombre_usuario'] ?? '');
                $cedula_usuario   = trim($_POST['cedula_usuario'] ?? '');
                $telefono_usuario = trim($_POST['telefono_usuario'] ?? '');
                $nueva_contrasena = $_POST['nueva_contrasena'] ?? '';

                if (!empty($nueva_contrasena) && strlen($nueva_contrasena) < 8) {
                    header("Location: controller_perfil.php?accion=ver&error=" . urlencode("La contraseña debe tener al menos 8 caracteres."));
                    exit;
                }

                $hash_contrasena = null;
                if (!empty($nueva_contrasena)) {
                    $hash_contrasena = password_hash($nueva_contrasena, PASSWORD_DEFAULT);
                }

                if (!empty($nombreCompleto) && !empty($nombre_usuario) && !empty($cedula_usuario)) {
                    $resultado = actualizarDatosUsuario($pdo, $id_usuario, $nombreCompleto, $nombre_usuario, $cedula_usuario, $telefono_usuario, $hash_contrasena);
                    
                    if ($resultado) {
                        // Actualizar variables clave en la sesión (mismos nombres que controller_login.php)
                        $_SESSION['usuario_nombre'] = $nombreCompleto;

                        $mensaje = "Datos actualizados correctamente.";
                        header("Location: controller_perfil.php?accion=ver&msg=" . urlencode($mensaje));
                        exit;
                    } else {
                        $mensjError = "Error al actualizar los datos en la base de datos.";
                    }
                } else {
                    $mensjError = "Faltan datos obligatorios (Nombre completo, Usuario o Cédula).";
                }
            } else {
                $mensjError = "Método no permitido.";
            }

            if (!empty($mensjError)) {
                header("Location: controller_perfil.php?accion=ver&error=" . urlencode($mensjError));
                exit;
            }
            break;

        case 'actualizar_foto':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                global $pdo;
                $id_usuario = $_SESSION['usuario_id'];
                $imagen_url = '';

                // Crear carpeta si no existe
                if (!is_dir(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0755, true);
                }

                if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
                    $fileTmpPath   = $_FILES['imagen']['tmp_name'];
                    $fileName      = $_FILES['imagen']['name'];
                    $fileNameCmps  = explode(".", $fileName);
                    $fileExtension = strtolower(end($fileNameCmps));

                    $allowedfileExtensions = ['jpg', 'gif', 'png', 'jpeg', 'webp'];
                    if (in_array($fileExtension, $allowedfileExtensions)
                        && $_FILES['imagen']['size'] <= 5 * 1024 * 1024
                        && getimagesize($fileTmpPath) !== false) {
                        $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                        $destPath    = UPLOAD_DIR . $newFileName;

                        if (move_uploaded_file($fileTmpPath, $destPath)) {
                            // Construir la URL pública usando BASE_URL
                            // Se guarda la ruta RELATIVA a la raíz del proyecto, sin BASE_URL
                            // adelante. Guardarla absoluta (que es lo que se hacía) mete la ruta
                            // de instalación dentro de un dato: el día que la aplicación se sirva
                            // desde otra ruta —el servidor, por ejemplo— todas las fotos guardadas
                            // hasta entonces apuntarían a una carpeta que no existe.
                            // rutaImagenPerfil() (config.php) es quien le antepone BASE_URL al
                            // mostrarla. Es además lo que ya hacía controller_usuarios.php.
                            $imagen_url = 'public/assets/images/perfil/' . $newFileName;
                            
                            $resultado = actualizarFotoUsuario($pdo, $id_usuario, $imagen_url);
                            if ($resultado) {
                                // Refrescar la imagen también en sesión (para navbar/header, si la usas ahí)
                                $_SESSION['usuario_imagen'] = $imagen_url;

                                $mensaje = "Foto de perfil actualizada correctamente.";
                                header("Location: controller_perfil.php?accion=ver&msg=" . urlencode($mensaje));
                                exit;
                            } else {
                                $mensjError = "Error al guardar la ruta de la imagen en la base de datos.";
                            }
                        } else {
                            $mensjError = "Error al mover el archivo de imagen subido.";
                        }
                    } else {
                        $mensjError = "Tipo de archivo de imagen no permitido.";
                    }
                } else {
                    $mensjError = "No se ha seleccionado ninguna imagen válida.";
                }
            } else {
                $mensjError = "Método no permitido.";
            }

            if (!empty($mensjError)) {
                header("Location: controller_perfil.php?accion=ver&error=" . urlencode($mensjError));
                exit;
            }
            break;

        default:
            header("Location: controller_perfil.php?accion=ver");
            exit;
            break;
    }

} catch (Exception $e) {
    error_log("Error en Profile Controller: " . $e->getMessage());
    $errorMsg = $e->getMessage();
    
    if (str_contains($errorMsg, 'Unknown column') || str_contains($errorMsg, 'Base table or view not found')) {
        $mensajeUsuario = "Hubo un problema con la estructura de la base de datos.";
    } else {
        $mensajeUsuario = "Ocurrió un error inesperado en el servidor.";
    }

    header("Location: controller_perfil.php?accion=ver&error=" . urlencode($mensajeUsuario));
    exit;
}
?>