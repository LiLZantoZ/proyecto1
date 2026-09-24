<?php
// modules/citas/views/citas.php
// Agenda interna de citas: el día completo, franja por franja.
//
// Se dibuja entera en PHP. El JavaScript no vuelve a pintar filas: solo pregunta cada minuto si
// el día cambió y, si cambió, ofrece actualizar. Es a propósito — si el JavaScript también
// supiera dibujar una cita, el marcado viviría en dos lugares y tarde o temprano se separarían.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../../../config/csrf.php';
require_once __DIR__ . '/../model_citas.php';

requierePermiso('modulo_citas', BASE_URL . '/public/login.php');

$fecha = trim($_GET['fecha'] ?? '');
if (!esFechaDeCitaValida($fecha)) {
    $fecha = date('Y-m-d');
}

$franjas = franjasDelDia($pdo, $fecha, true);
$pendientes = contarCitasPendientes($pdo);
$esHabil = esDiaHabilDeCitas($fecha);

$diasSemana = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$meses = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
          7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
$marcaTiempo = strtotime($fecha);
$tituloDia = $diasSemana[(int) date('N', $marcaTiempo)] . ', ' . (int) date('j', $marcaTiempo)
           . ' de ' . $meses[(int) date('n', $marcaTiempo)] . ' de ' . date('Y', $marcaTiempo);

$urlDia = fn($f) => BASE_URL . '/modules/citas/views/citas.php?fecha=' . $f;

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenRuta    = rutaImagenPerfil($imagenBD);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda de Citas - Proyecto Bodega</title>
    <?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include __DIR__ . '/../../inicio/layout/sidebar.php'; ?>

    <div class="content-area-citas">

        <div class="crud-header">
            <h2>Agenda de Citas</h2>
            <a href="<?php echo BASE_URL; ?>/public/agendar_cita.php" target="_blank" class="btn-agregar"
               style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-up-right-from-square"></i> Ver la pantalla del proveedor
            </a>
        </div>

        <?php if ($pendientes > 0): ?>
            <p class="citas-pendientes-aviso">
                <i class="fa-solid fa-bell"></i>
                Hay <strong><?php echo $pendientes; ?></strong>
                <?php echo $pendientes === 1 ? 'cita pendiente' : 'citas pendientes'; ?> de responder,
                de hoy en adelante.
            </p>
        <?php endif; ?>

        <!-- Navegación por día -->
        <div class="citas-barra-dia">
            <a class="citas-flecha" href="<?php echo $urlDia(date('Y-m-d', strtotime($fecha . ' -1 day'))); ?>"
               title="Día anterior"><i class="fa-solid fa-chevron-left"></i></a>

            <div class="citas-dia-titulo">
                <strong><?php echo $tituloDia; ?></strong>
                <?php if ($fecha === date('Y-m-d')): ?><span class="citas-hoy">hoy</span><?php endif; ?>
            </div>

            <a class="citas-flecha" href="<?php echo $urlDia(date('Y-m-d', strtotime($fecha . ' +1 day'))); ?>"
               title="Día siguiente"><i class="fa-solid fa-chevron-right"></i></a>

            <form method="GET" class="citas-ir-a">
                <input type="date" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>"
                       onchange="this.form.submit()">
            </form>

            <a class="citas-boton-hoy" href="<?php echo $urlDia(date('Y-m-d')); ?>">Hoy</a>
        </div>

        <!-- Aviso de cambios: lo enciende el JavaScript cuando el día cambió en el servidor -->
        <p class="citas-hay-cambios" id="citas-hay-cambios" hidden>
            <i class="fa-solid fa-rotate"></i>
            La agenda de este día cambió.
            <a href="<?php echo $urlDia($fecha); ?>">Actualizar</a>
        </p>

        <?php if (!$esHabil): ?>
            <p class="citas-dia-cerrado">
                <i class="fa-solid fa-store-slash"></i>
                Ese día no se atiende: se recibe de lunes a sábado.
            </p>
        <?php endif; ?>

        <div class="citas-agenda">
            <?php foreach ($franjas as $franja): $cita = $franja['cita'] ?? null; ?>
                <div class="citas-franja <?php echo $cita ? 'citas-franja-ocupada' : ''; ?>">
                    <div class="citas-hora"><?php echo htmlspecialchars($franja['etiqueta']); ?></div>

                    <?php if (!$cita): ?>
                        <div class="citas-libre">
                            <?php echo $franja['vencida'] ? 'Sin cita (ya pasó)' : 'Libre'; ?>
                        </div>
                    <?php else: ?>
                        <div class="citas-tarjeta citas-estado-<?php echo strtolower($cita['estado']); ?>">
                            <div class="citas-tarjeta-cabecera">
                                <span class="citas-empresa"><?php echo htmlspecialchars($cita['empresa']); ?></span>
                                <span class="citas-etiqueta-estado"><?php echo htmlspecialchars($cita['estado']); ?></span>
                            </div>

                            <p class="citas-que">
                                <i class="fa-solid <?php echo $cita['tipo'] === 'Cargar' ? 'fa-arrow-up-from-bracket' : 'fa-arrow-down-to-bracket'; ?>"></i>
                                <?php echo htmlspecialchars($cita['tipo']); ?>:
                                <strong><?php echo htmlspecialchars($cita['producto']); ?></strong>
                            </p>

                            <p class="citas-quien">
                                <?php echo htmlspecialchars($cita['nombre_solicitante']); ?>
                                &middot; <a href="tel:<?php echo htmlspecialchars($cita['telefono']); ?>"><?php echo htmlspecialchars($cita['telefono']); ?></a>
                                <?php if (!empty($cita['placa'])): ?>
                                    &middot; placa <strong><?php echo htmlspecialchars($cita['placa']); ?></strong>
                                <?php endif; ?>
                                &middot; <span class="citas-codigo"><?php echo htmlspecialchars($cita['codigo']); ?></span>
                            </p>

                            <?php if (!empty($cita['observaciones'])): ?>
                                <p class="citas-observaciones"><?php echo htmlspecialchars($cita['observaciones']); ?></p>
                            <?php endif; ?>

                            <?php if ($cita['estado'] === 'Pendiente'): ?>
                                <div class="citas-acciones">
                                    <form method="POST" action="<?php echo BASE_URL; ?>/modules/citas/controller_citas.php?accion=gestionar">
                                        <?php campoCSRF(); ?>
                                        <input type="hidden" name="id_cita" value="<?php echo (int) $cita['id_cita']; ?>">
                                        <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>">
                                        <input type="hidden" name="estado" value="Confirmada">
                                        <button type="submit" class="citas-btn-confirmar">
                                            <i class="fa-solid fa-check"></i> Confirmar
                                        </button>
                                    </form>

                                    <!-- El rechazo pide un motivo: es lo que después le explica a
                                         la bodega (y al proveedor por teléfono) por qué no entró. -->
                                    <form method="POST" action="<?php echo BASE_URL; ?>/modules/citas/controller_citas.php?accion=gestionar"
                                          class="citas-form-rechazo">
                                        <?php campoCSRF(); ?>
                                        <input type="hidden" name="id_cita" value="<?php echo (int) $cita['id_cita']; ?>">
                                        <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>">
                                        <input type="hidden" name="estado" value="Rechazada">
                                        <input type="text" name="motivo" maxlength="255" placeholder="Motivo (opcional)">
                                        <button type="submit" class="citas-btn-rechazar">
                                            <i class="fa-solid fa-xmark"></i> Rechazar
                                        </button>
                                    </form>
                                </div>
                            <?php elseif (!empty($cita['gestionada_por'])): ?>
                                <p class="citas-gestion">
                                    <?php echo htmlspecialchars($cita['estado']); ?> por
                                    <?php echo htmlspecialchars($cita['gestionada_por']); ?>
                                    <?php if (!empty($cita['motivo_gestion'])): ?>
                                        &middot; <?php echo htmlspecialchars($cita['motivo_gestion']); ?>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const CITAS_FECHA = '<?php echo $fecha; ?>';
    </script>
    <script src="<?php echo BASE_URL; ?>/modules/citas/layout/scripts_citas.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/citas/layout/scripts_citas.js'); ?>"></script>

</body>
</html>
