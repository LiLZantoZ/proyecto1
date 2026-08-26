<?php
// modules/despacho/layouts/modal_ver_formato_a.php
// Modal de Ver/Imprimir un Formato A guardado.
//
// Acá solo va la cáscara del modal: la hoja en sí vive en hoja_formato_a.php, que es la ÚNICA
// copia del layout y la comparte con el generador de PDF. Incluida sin $faDatos, la hoja sale con
// los `id` vacíos que llena por AJAX scripts_despacho.js al abrir el modal — así la lista no tiene
// que cargar el detalle de todos los registros de una.
?>
<div id="modal-ver-formato-a" class="modal-overlay">
    <div class="modal-container modal-container-formato-a">

        <div class="modal-header">
            <h2>Control de Despacho</h2>
            <button type="button" id="cerrar-modal-ver-formato-a" class="modal-close-btn">&times;</button>
        </div>

        <div class="modal-body">
            <!-- #fa_hoja (lo pone la hoja) es lo que se mueve a #formato-a-print-area al imprimir -->
            <?php
            $faDatos = null;
            include __DIR__ . '/hoja_formato_a.php';
            ?>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn-cerrar" id="cancelar-modal-ver-formato-a">Cerrar</button>
            <button type="button" class="btn-agregar-usuario" id="btn-imprimir-formato-a">
                <i class="fa-solid fa-print"></i> Imprimir
            </button>
        </div>

    </div>
</div>
