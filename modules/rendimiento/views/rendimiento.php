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

$imagenRuta = rutaImagenPerfil($imagenBD);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rendimiento - Nutrium</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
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

            <!-- 3b. ANÁLISIS DETALLADO
                 Se carga por AJAX (accion=analisis_detallado) y no embebido como los dos
                 gráficos de arriba: son seis agrupaciones más sobre historial_actividades, y
                 así la pantalla sigue apareciendo igual de rápido. -->
            <section class="analisis-detallado" id="analisis-detallado">

                <div class="analisis-cabecera">
                    <h3>Análisis Detallado</h3>
                    <div class="selector-ventana-analisis">
                        <button type="button" class="btn-rango-rendimiento" data-dias="30">30 días</button>
                        <button type="button" class="btn-rango-rendimiento activo" data-dias="90">90 días</button>
                        <button type="button" class="btn-rango-rendimiento" data-dias="365">1 año</button>
                    </div>
                </div>

                <div class="kpi-grid" id="kpi-analisis">
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Acciones en el periodo</span>
                        <span class="kpi-valor" id="kpi-total">&mdash;</span>
                        <span class="kpi-nota" id="kpi-total-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Actividad de hoy</span>
                        <span class="kpi-valor" id="kpi-hoy">&mdash;</span>
                        <span class="kpi-nota" id="kpi-hoy-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Usuarios activos</span>
                        <span class="kpi-valor" id="kpi-usuarios">&mdash;</span>
                        <span class="kpi-nota" id="kpi-usuarios-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Promedio por día trabajado</span>
                        <span class="kpi-valor" id="kpi-promedio">&mdash;</span>
                        <span class="kpi-nota" id="kpi-promedio-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Hora pico</span>
                        <span class="kpi-valor" id="kpi-hora-pico">&mdash;</span>
                        <span class="kpi-nota" id="kpi-hora-pico-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Este mes vs. el anterior</span>
                        <span class="kpi-valor" id="kpi-variacion">&mdash;</span>
                        <span class="kpi-nota" id="kpi-variacion-nota">&nbsp;</span>
                    </div>
                </div>

                <div class="grid-graficos-rendimiento">
                    <div class="grafico-container">
                        <h3>Actividad por Hora del Día</h3>
                        <canvas id="canvas-por-hora"></canvas>
                    </div>
                    <div class="grafico-container">
                        <h3>Actividad por Día de la Semana</h3>
                        <canvas id="canvas-dia-semana"></canvas>
                    </div>
                    <div class="grafico-container">
                        <h3>Acciones por Rol</h3>
                        <canvas id="canvas-por-rol"></canvas>
                    </div>
                    <div class="grafico-container">
                        <h3>Usuarios Activos por Día</h3>
                        <canvas id="canvas-usuarios-dia"></canvas>
                    </div>
                </div>

                <h3 style="margin: 26px 0 14px;">Lo Que Más Se Hace</h3>
                <div class="table-container">
                    <table class="styled-table" id="tabla-top-acciones">
                        <thead>
                            <tr>
                                <th class="text-center">#</th>
                                <th>Acción</th>
                                <th>Módulo</th>
                                <th class="text-center">Veces</th>
                                <th class="text-center">Personas</th>
                                <th>Peso sobre el total</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-top-acciones">
                            <tr><td colspan="6" class="sin-registros">Cargando&hellip;</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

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
                                <!-- La jornada NO es "primer login -> último login": hay días con
                                     10 minutos entre logins y 111 acciones registradas después.
                                     Estas dos columnas son las que dicen si el día fue de trabajo. -->
                                <th class="text-center">Jornada</th>
                                <th class="text-center">Acciones del Día</th>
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

            <!-- 4b. DETALLE DEL USUARIO
                 Va DENTRO de #vista-usuario-rendimiento y fuera de las dos vistas por rol, así
                 que lo ve cualquier usuario que se busque: el de jornada y el genérico. Tiene
                 su propia ventana de días, independiente del Día/Semana/Mes de la jornada,
                 porque responde otra pregunta (cómo trabaja esta persona, no qué hizo hoy). -->
            <section class="analisis-detallado" id="analisis-usuario">

                <div class="analisis-cabecera">
                    <h3>Cómo Trabaja <span id="analisis-usuario-nombre">Esta Persona</span></h3>
                    <div class="selector-ventana-analisis" id="selector-ventana-usuario">
                        <button type="button" class="btn-rango-rendimiento" data-dias="30">30 días</button>
                        <button type="button" class="btn-rango-rendimiento activo" data-dias="90">90 días</button>
                        <button type="button" class="btn-rango-rendimiento" data-dias="365">1 año</button>
                    </div>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Días con actividad</span>
                        <span class="kpi-valor" id="kpiu-dias">&mdash;</span>
                        <span class="kpi-nota" id="kpiu-dias-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Jornada promedio</span>
                        <span class="kpi-valor" id="kpiu-jornada">&mdash;</span>
                        <span class="kpi-nota" id="kpiu-jornada-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Acciones por día</span>
                        <span class="kpi-valor" id="kpiu-ritmo">&mdash;</span>
                        <span class="kpi-nota" id="kpiu-ritmo-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Hora en que más trabaja</span>
                        <span class="kpi-valor" id="kpiu-hora">&mdash;</span>
                        <span class="kpi-nota" id="kpiu-hora-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Su día más movido</span>
                        <span class="kpi-valor" id="kpiu-dia-pico">&mdash;</span>
                        <span class="kpi-nota" id="kpiu-dia-pico-nota">&nbsp;</span>
                    </div>
                    <div class="kpi-card">
                        <span class="kpi-etiqueta">Frente a su mismo rol</span>
                        <span class="kpi-valor" id="kpiu-vs-rol">&mdash;</span>
                        <span class="kpi-nota" id="kpiu-vs-rol-nota">&nbsp;</span>
                    </div>
                </div>

                <div class="grid-graficos-rendimiento">
                    <div class="grafico-container">
                        <h3>Su Actividad por Hora del Día</h3>
                        <canvas id="canvas-hora-usuario"></canvas>
                    </div>
                    <div class="grafico-container">
                        <h3>Su Actividad por Día de la Semana</h3>
                        <canvas id="canvas-semana-usuario"></canvas>
                    </div>
                </div>

                <h3 style="margin: 26px 0 14px;">Qué Hace Exactamente</h3>
                <div class="table-container">
                    <table class="styled-table" id="tabla-acciones-usuario">
                        <thead>
                            <tr>
                                <th class="text-center">#</th>
                                <th>Acción</th>
                                <th>Módulo</th>
                                <th class="text-center">Veces</th>
                                <th>Peso sobre su actividad</th>
                                <th>Última vez</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-acciones-usuario">
                            <tr><td colspan="6" class="sin-registros">Cargando&hellip;</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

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
