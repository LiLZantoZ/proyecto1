<!-- MODAL: RÓTULO GENERADO (réplica de la hoja "ROTULO" del Excel de notificación de producción)
     Proporciones, tamaños de fuente y distribución tomados 1:1 del archivo original:
     bloque izquierdo 82.6% / derecho 17.4%, y los mismos cuerpos de letra en pt. -->
<div id="modal-rotulo-fc" class="modal-overlay">
    <div class="modal-container modal-container-rotulo">

        <div class="modal-header">
            <h2>Rótulo</h2>
            <button type="button" id="modal-close-rotulo" class="modal-close-btn">&times;</button>
        </div>

        <div class="modal-form rotulo-scroll">
            <!-- .rotulo-escala reduce el rótulo para la vista previa en pantalla; al imprimir
                 se quita la escala y sale a tamaño real (ver @media print en style.css). -->
            <div class="rotulo-escala">
                <div class="rotulo-hoja" id="rotulo-hoja">

                    <!-- Fila 1: etiquetas SKU (+ fecha de emisión) | Descripción -->
                    <div class="rotulo-celda rotulo-lbl rotulo-lbl-sku">
                        <span>SKU</span>
                        <span class="rotulo-fecha-hoy" id="rot_fecha_hoy"></span>
                    </div>
                    <div class="rotulo-celda rotulo-lbl">Descripción</div>

                    <!-- Fila 2: valores -->
                    <div class="rotulo-celda rotulo-val-sku" id="rot_sku"></div>
                    <div class="rotulo-celda rotulo-val-desc" id="rot_desc"></div>

                    <!-- Fila 3: etiquetas LOTE | Día Juliano -->
                    <div class="rotulo-celda rotulo-lbl">LOTE</div>
                    <div class="rotulo-celda rotulo-lbl">Día Juliano</div>

                    <!-- Fila 4: valores -->
                    <div class="rotulo-celda rotulo-val-lote" id="rot_lote"></div>
                    <div class="rotulo-celda rotulo-val-juliano" id="rot_juliano"></div>

                    <!-- Fila 5: etiquetas FECHA VENCIMIENTO | N° Cajas -->
                    <div class="rotulo-celda rotulo-lbl">FECHA VENCIMIENTO</div>
                    <div class="rotulo-celda rotulo-lbl">N° Cajas</div>

                    <!-- Fila 6: valores -->
                    <div class="rotulo-celda rotulo-val-venc" id="rot_venc"></div>
                    <div class="rotulo-celda rotulo-val-cajas" id="rot_cajas"></div>

                </div>
            </div>

            <p class="rotulo-nota" id="rotulo_nota_juliano"></p>
        </div>

        <div class="modal-footer">
            <button type="button" id="btn-cerrar-modal-rotulo" class="btn-cerrar">Cerrar</button>
            <button type="button" id="btn-imprimir-rotulo" class="btn-agregar-usuario">
                <i class="fa-solid fa-print"></i> Imprimir
            </button>
        </div>

    </div>
</div>
