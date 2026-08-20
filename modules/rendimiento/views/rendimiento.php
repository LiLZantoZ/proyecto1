<?php
// 1. Protección de sesión y carga de configuración del sistema
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_rendimiento.php';
require_once __DIR__ . '/../../usuarios/model_usuarios.php';

requierePermiso('modulo_rendimiento', BASE_URL . '/public/login.php');

// 2. Datos de la vista general (se renderizan directo, sin round-trip AJAX)
$ranking = obtenerRankingUsuarios($pdo);
$porModuloGlobal = obtenerAccionesPorModulo($pdo);
$porDiaGlobal = obtenerActividadPorDia($pdo);

// 3. Lista completa de usuarios, para las sugerencias del buscador (mismo modelo que Administrar Usuarios)
$usuarioModel = new UsuarioModel($pdo);
$listaUsuarios = $usuarioModel->obtenerTodos();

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
    <title>Rendimiento - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar incluido DESPUÉS de <body> a propósito — evita el Quirks Mode que causaba incluirlo
// antes del <!DOCTYPE html> (ver nota en formato_conciliador.php).
// Esta pantalla ya muestra los ?exito=/?error= con su propio SweetAlert (scripts_rendimiento.js),
// así que el aviso flotante del sidebar se limita al flash de sesión — si no, el mismo
// mensaje aparecería dos veces (ver config/mensajes.php).
$mensajeSistemaSoloFlash = true;
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <!-- TARJETA CONTENEDORA FLOTANTE -->
    <div class="card-productos-container">

        <!-- 1. CABECERA -->
        <header class="productos-header">
            <h2>Rendimiento de Usuarios</h2>
        </header>

        <!-- 2. BUSCADOR CON SUGERENCIAS -->
        <section class="search-container-productos" style="position: relative;">
            <i class="fa-solid fa-magnifying-glass search-icon-productos"></i>
            <input type="text" id="buscador-rendimiento" class="search-input-productos" placeholder="Buscar usuario por nombre..." autocomplete="off">
            <div id="sugerencias-rendimiento" class="lista-sugerencias-usuario"></div>
        </section>

        <!-- 3. VISTA GENERAL (ranking + gráficos globales) -->
        <section id="vista-general-rendimiento">

            <h3 style="margin-bottom: 14px;">Top 10 Usuarios Más Activos</h3>

            <div class="table-container" style="margin-bottom: 24px;">
                <table class="styled-table" id="tabla-ranking-usuarios">
                    <thead>
                        <tr>
                            <th class="text-center">#</th>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th class="text-center">Total de Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($ranking)): ?>
                            <?php foreach ($ranking as $i => $u): ?>
                                <?php $posicion = $i + 1; ?>
                                <tr>
                                    <td class="text-center">
                                        <span class="medalla-posicion <?php echo $posicion <= 3 ? 'medalla-' . $posicion : ''; ?>"><?php echo $posicion; ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($u['nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($u['nombre_rol'] ?? 'Sin rol'); ?></td>
                                    <td class="text-center dato-destacado"><?php echo (int) $u['total_acciones']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" class="sin-registros">No hay usuarios registrados.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="grid-graficos-rendimiento">
                <div class="grafico-container">
                    <h3>Acciones por Módulo</h3>
                    <canvas id="canvas-modulo-global"></canvas>
                </div>
                <div class="grafico-container">
                    <h3>Actividad por Día (últimos 30 días)</h3>
                    <canvas id="canvas-dia-global"></canvas>
                </div>
            </div>
        </section>

        <!-- 4. VISTA DE UN USUARIO (oculta hasta que se elige uno en el buscador) -->
        <section id="vista-usuario-rendimiento" style="display: none;">
            <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px;">
                <button type="button" class="btn-cancelar-modal" id="btn-volver-general">
                    <i class="fa-solid fa-arrow-left"></i> Volver al resumen general
                </button>
                <a href="#" id="btn-exportar-usuario" class="btn-crear-posicion" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-file-excel"></i> Exportar a Excel
                </a>
            </div>

            <!-- Vista genérica: todos los roles excepto Control De Almacenamiento -->
            <div id="vista-usuario-generico">
                <div class="table-container" style="margin-bottom: 24px;">
                    <table class="styled-table">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Rol</th>
                                <th class="text-center">Total de Acciones</th>
                                <th>Módulo Más Usado</th>
                                <th>Primera Actividad</th>
                                <th>Última Actividad</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td id="resumen-usuario-nombre"></td>
                                <td id="resumen-usuario-rol"></td>
                                <td class="text-center dato-destacado" id="resumen-usuario-total"></td>
                                <td id="resumen-usuario-modulo"></td>
                                <td id="resumen-usuario-primera"></td>
                                <td id="resumen-usuario-ultima"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="grid-graficos-rendimiento">
                    <div class="grafico-container">
                        <h3>Acciones por Módulo</h3>
                        <canvas id="canvas-modulo-usuario"></canvas>
                    </div>
                    <div class="grafico-container">
                        <h3>Actividad por Día (últimos 30 días)</h3>
                        <canvas id="canvas-dia-usuario"></canvas>
                    </div>
                </div>
            </div>

            <!-- Vista especializada de jornada. La comparten el Elevador (estibas agregadas/
                 sacadas) y el Notificador (registros cargados en el Formato Conciliador): las
                 columnas de la derecha y el título del gráfico los cambia el JS según el rol.
                 Los id siguen diciendo "elevador" por ser el rol para el que se creó. -->
            <div id="vista-usuario-elevador" style="display: none;">
                <p style="font-size: 15px; margin-bottom: 16px;">
                    Usuario: <strong id="elevador-nombre"></strong> · Rol: <strong id="elevador-rol"></strong>
                </p>

                <div class="selector-rango-rendimiento" style="display: flex; gap: 10px; margin-bottom: 18px;">
                    <button type="button" class="btn-rango-rendimiento activo" data-rango="dia">Día</button>
                    <button type="button" class="btn-rango-rendimiento" data-rango="semana">Semana</button>
                    <button type="button" class="btn-rango-rendimiento" data-rango="mes">Mes</button>
                </div>

                <div class="table-container" style="margin-bottom: 24px;">
                    <table class="styled-table" id="tabla-reporte-elevador">
                        <thead>
                            <tr>
                                <th>Día</th>
                                <th>Primera Hora Login</th>
                                <th>Última Hora Login</th>
                                <th class="text-center" id="th-estibas-agregadas">Estibas Agregadas</th>
                                <th class="text-center" id="th-estibas-sacadas">Estibas Sacadas</th>
                                <th class="text-center" id="th-registros-agregados" style="display: none;">Registros Agregados</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-reporte-elevador"></tbody>
                    </table>
                </div>

                <div class="grid-graficos-rendimiento">
                    <div class="grafico-container">
                        <h3 id="titulo-grafico-actividad">Estibas por Día (Agregadas / Sacadas)</h3>
                        <canvas id="canvas-estibas-elevador"></canvas>
                    </div>
                    <div class="grafico-container">
                        <h3>Horario de Login por Día</h3>
                        <canvas id="canvas-login-elevador"></canvas>
                    </div>
                </div>
            </div>
        </section>

    </div>

    <!-- DATOS EMBEBIDOS PARA JS -->
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const DATOS_GLOBALES = {
            por_modulo: <?php echo json_encode($porModuloGlobal, JSON_UNESCAPED_UNICODE); ?>,
            por_dia: <?php echo json_encode($porDiaGlobal, JSON_UNESCAPED_UNICODE); ?>
        };
        const LISTA_USUARIOS = <?php echo json_encode(array_map(function ($u) {
            return [
                'id_usuario' => $u['id_usuario'],
                'nombre'     => $u['nombreCompleto'] ?? $u['nombre_usuario'],
            ];
        }, $listaUsuarios), JSON_UNESCAPED_UNICODE); ?>;
    </script>

    <!-- SCRIPTS LIBRERÍAS Y MÓDULO -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo BASE_URL; ?>/modules/rendimiento/layout/scripts_rendimiento.js?v=<?php echo assetVersion(__DIR__ . '/../layout/scripts_rendimiento.js'); ?>"></script>

</body>
</html>
