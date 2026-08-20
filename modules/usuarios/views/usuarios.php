<?php 
// 1. Cargar la configuración y el guardián de sesión
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';

// 2. Cargar el modelo de usuarios para interactuar con la base de datos
require_once __DIR__ . '/../model_usuarios.php';

// 3. Exclusivo del rol Administrador
requierePermiso('modulo_usuarios', BASE_URL . '/public/login.php');

// 4. Instanciar el modelo y obtener la primera página de usuarios (el JS de abajo vuelve a
// pedir por AJAX al buscar o cambiar de página, para no cargar toda la tabla de una vez)
$usuarioModel = new UsuarioModel($pdo);
$resultado = $usuarioModel->obtenerTodosPaginado('', 1);
$usuarios = $resultado['filas'];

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

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
// Esta pantalla ya muestra los ?exito=/?error= con su propio SweetAlert (scripts_usuarios.js),
// así que el aviso flotante del sidebar se limita al flash de sesión — si no, el mismo
// mensaje aparecería dos veces (ver config/mensajes.php).
$mensajeSistemaSoloFlash = true;
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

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
                            <tr data-id="<?php echo (int) $usu['id_usuario']; ?>">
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
                                    <button type="button" class="btn-rendimiento btn-ver-rendimiento" data-id="<?php echo (int) $usu['id_usuario']; ?>" data-nombre="<?php echo htmlspecialchars($usu['nombreCompleto'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fa-solid fa-chart-line"></i> Ver Rendimiento
                                    </button>
                                </td>
                                <td class="actions-cell">
                                    <a href="#" class="btn-action btn-editar-usuario" data-id="<?php echo (int) $usu['id_usuario']; ?>">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <span class="separator">|</span>
                                    <a href="<?php echo BASE_URL; ?>/modules/usuarios/controller_usuarios.php?accion=eliminar&id=<?php echo (int) $usu['id_usuario']; ?>&csrf_token=<?php echo urlencode(generarTokenCSRF()); ?>" class="btn-action btn-delete btn-eliminar-usuario">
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

        <div class="paginacion-controles" id="paginacion-usuarios">
            <button type="button" id="btn-pagina-anterior" disabled>
                <i class="fa-solid fa-chevron-left"></i> Anterior
            </button>
            <span id="paginacion-texto">Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?> (<?php echo $resultado['total']; ?> usuarios)</span>
            <button type="button" id="btn-pagina-siguiente" <?php echo $resultado['total_paginas'] <= 1 ? 'disabled' : ''; ?>>
                Siguiente <i class="fa-solid fa-chevron-right"></i>
            </button>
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
        const USUARIOS_CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
        // Los datos de la página que ya vino renderizada en PHP, para que Editar/Ver Rendimiento
        // no necesiten un fetch extra en la primera carga (solo al buscar o cambiar de página)
        let USUARIOS_FILAS_ACTUALES = <?php echo json_encode($usuarios, JSON_UNESCAPED_UNICODE); ?>;
        const USUARIOS_PAGINA_ACTUAL = <?php echo (int) $resultado['pagina_actual']; ?>;
        const USUARIOS_TOTAL_PAGINAS = <?php echo (int) $resultado['total_paginas']; ?>;
    </script>
    <!-- SCRIPTS LIBRERÍAS Y MODULO -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/usuarios/layouts/scripts_usuarios.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/usuarios/layouts/scripts_usuarios.js'); ?>"></script>
    
</body>
</html>