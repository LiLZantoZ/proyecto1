<?php 
// 1. Cargar la configuración y el guardián de sesión
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';

// 2. Cargar el modelo de usuarios para interactuar con la base de datos
require_once __DIR__ . '/../model_usuarios.php';

// 3. Exclusivo del rol Administrador
if (($_SESSION['usuario_rol'] ?? null) != 1) {
    header("Location: " . BASE_URL . "/public/login.php?error=acceso_denegado");
    exit();
}

// 4. Instanciar el modelo y obtener todos los usuarios y roles
$usuarioModel = new UsuarioModel($pdo);
$usuarios = $usuarioModel->obtenerTodos();

// Obtener roles para el select de los modales
$stmtRoles = $pdo->query("SELECT id_rol, nombre_rol FROM roles");
$roles = $stmtRoles->fetchAll(PDO::FETCH_ASSOC);

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';

$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    if (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0) {
        $imagenRuta = $imagenBD;
    } else {
        $imagenRuta = BASE_URL . '/' . ltrim($imagenBD, '/');
    }
} else {
    $imagenRuta = $imagenDefault;
}

// Incluir el sidebar usando una ruta absoluta basada en __DIR__
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Usuarios - Proyecto Bodega</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- Área principal del CRUD -->
    <div class="content-area-crud">
        
        <!-- Cabecera con título y botones de agregar / backup -->
        <div class="crud-header">
            <h2>Gestión de Usuarios</h2>
            <div class="crud-header-acciones">
                <a href="../backup_controller.php?csrf_token=<?php echo urlencode(generarTokenCSRF()); ?>" class="btn-agregar btn-secundario-tienda">
                    <i class="fa-solid fa-database"></i> Descargar Backup Ahora
                </a>
                <button type="button" id="btn-abrir-modal" class="btn-agregar">
                    Agregar Nuevo Usuario
                </button>
            </div>
        </div>

        <!-- Barra de Búsqueda -->
        <div class="search-container">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input type="text" id="buscador" placeholder="Buscar usuario..." class="search-input">
        </div>

        <!-- Tabla de Registros -->
        <div class="table-container">
            <table class="styled-table">
                <thead>
                    <tr>
                        <th>Imagen de Perfil</th>
                        <th>Nombre Completo</th>
                        <th>Nombre de Usuario</th>
                        <th>Cédula</th>
                        <th>Teléfono</th>
                        <th>Estado</th>
                        <th>Rol</th>
                        <th>Reporte de Rendimiento</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="tabla-usuarios">
                    <?php if (!empty($usuarios)): ?>
                        <?php foreach ($usuarios as $usu): ?>
                            <tr>
                                <td>
                                    <?php 
                                        $fotoBD = $usu['imagen_url_usuario'] ?? $usu['imagen_url_Usuario'] ?? $usu['imagen'] ?? '';

                                        if (!empty($fotoBD) && $fotoBD !== 'N/A') {
                                            if (strpos($fotoBD, 'http') === 0 || strpos($fotoBD, '/') === 0) {
                                                $rutaFinal = $fotoBD;
                                            } else {
                                                $rutaFinal = BASE_URL . '/' . ltrim($fotoBD, '/');
                                            }
                                            echo '<img src="' . htmlspecialchars($rutaFinal) . '" alt="Avatar" class="table-avatar">';
                                        } else {
                                            echo 'N/A';
                                        }
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($usu['nombreCompleto'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($usu['nombre_usuario'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($usu['cedula_usuario'] ?? $usu['cedula'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($usu['telefono_usuario'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($usu['estado'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($usu['nombre_rol'] ?? ''); ?></td>
                                <td class="text-center">
                                    <button type="button" 
                                            class="btn-rendimiento" 
                                            onclick="abrirModalRendimiento(<?php echo $usu['id_usuario']; ?>, '<?php echo htmlspecialchars(addslashes($usu['nombreCompleto'] ?? '')); ?>')">
                                        <i class="fa-solid fa-chart-line"></i> Ver Rendimiento
                                    </button>
                                </td>
                                <td class="actions-cell">
                                    <a href="#" class="btn-action" onclick='abrirModalEditar(<?php echo htmlspecialchars(json_encode($usu), ENT_QUOTES, "UTF-8"); ?>); return false;'>
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <a href="../controller_usuarios.php?accion=eliminar&id=<?php echo $usu['id_usuario']; ?>&csrf_token=<?php echo urlencode(generarTokenCSRF()); ?>" class="btn-action btn-delete" onclick="return confirm('¿Estás seguro de eliminar este usuario?');">
                                        <i class="fa-solid fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 20px;">No hay usuarios registrados.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
            
    </div>

    <!-- INCLUIR LOS MODALES -->
    <?php include __DIR__ . '/../layouts/agregar_usuarios.php'; ?>
    <?php include __DIR__ . '/../layouts/editar_usuarios.php'; ?>
    <?php include __DIR__ . '/../layouts/modal_rendimiento.php'; ?>

    <!-- Librería SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Definir BASE_URL para JS y cargar archivo externo -->
    <!-- JS GLOBAL PARA LA RUTA -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
    </script>
    <!-- SCRIPTS LIBRERÍAS Y MODULO -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/usuarios/layouts/scripts_usuarios.js"></script>
    
</body>
</html>