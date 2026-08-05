<!-- MODAL DE REPORTE DE RENDIMIENTO -->
<div id="modalRendimiento" class="modal-overlay" style="display: none;">
    <div class="modal-container-detalles" style="max-width: 700px; width: 90%;">
        
        <!-- CABECERA -->
        <div class="modal-header-detalles">
            <h3>
                <i class="fa-solid fa-clock-rotate-left" style="color: #2e7d32;"></i> 
                Rendimiento: <span id="nombre-usuario-rendimiento" style="color: #1b4332;"></span>
            </h3>
            <button type="button" class="btn-close-detalles" onclick="cerrarModalRendimiento()">&times;</button>
        </div>

        <!-- CUERPO / TABLA DE HISTORIAL -->
        <div class="modal-body-detalles" style="max-height: 400px; overflow-y: auto; padding: 15px;">
            <table class="tabla-productos" id="tabla-historial-rendimiento">
                <thead>
                    <tr>
                        <th style="width: 30%;">Fecha y Hora</th>
                        <th style="width: 25%;">Módulo</th>
                        <th style="width: 45%;">Acción Realizada</th>
                    </tr>
                </thead>
                <tbody id="tbody-rendimiento">
                    <!-- Aquí se cargan las acciones por JS -->
                </tbody>
            </table>
        </div>

        <!-- PIE DEL MODAL -->
        <div class="modal-footer-detalles">
            <button type="button" class="btn-modal-cerrar" onclick="cerrarModalRendimiento()">Cerrar</button>
        </div>

    </div>
</div>