<?php
// Campana de notificaciones global: se incluye desde el sidebar para aparecer
// superpuesta en todos los módulos. Reutiliza la misma consulta del panel
// "Notificaciones de Vencimiento" (productos entre 6 meses y 1 año de vencer).
require_once __DIR__ . '/../../notificaciones/model_notificaciones.php';
$notificacionesCampana = obtenerNotificacionesVencimiento($pdo);
$notificacionesPersonalesCampana = obtenerNotificacionesPersonales($pdo, $_SESSION['usuario_id'] ?? 0);
?>
<div class="campana-flotante">
    <button type="button" class="campana-btn" id="btnCampanaNotificaciones" aria-label="Notificaciones de vencimiento">
        <i class="fa-solid fa-bell"></i>
        <span class="campana-badge" id="campanaBadge" style="display: none;">0</span>
    </button>

    <div class="campana-panel" id="campanaPanel">
        <div class="campana-panel-header">Notificaciones</div>
        <div class="campana-panel-body" id="campanaPanelBody">
            <p class="campana-vacio">No hay notificaciones pendientes.</p>
        </div>
    </div>
</div>

<script>
    const CAMPANA_BASE_URL = '<?php echo BASE_URL; ?>';
    const CAMPANA_USUARIO_ID = '<?php echo (int) ($_SESSION['usuario_id'] ?? 0); ?>';
    const CAMPANA_CSRF_TOKEN = '<?php echo generarTokenCSRF(); ?>';
    const CAMPANA_DATOS_INICIALES = <?php echo json_encode($notificacionesCampana, JSON_UNESCAPED_UNICODE); ?>;
    const CAMPANA_DATOS_PERSONALES = <?php echo json_encode($notificacionesPersonalesCampana, JSON_UNESCAPED_UNICODE); ?>;
</script>
<script src="<?php echo BASE_URL; ?>/modules/notificaciones/layout/scripts_campana.js?v=<?php echo assetVersion(ROOT_PATH . '/modules/notificaciones/layout/scripts_campana.js'); ?>"></script>
