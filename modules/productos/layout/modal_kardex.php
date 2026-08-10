<div id="modalKardex" class="modal-overlay">
    <div class="modal-card" style="max-width: 900px;">

        <div class="modal-header">
            <h3>Kardex de Producto — <span id="kardex_sku"></span> <small id="kardex_nombre" style="font-weight: 400;"></small></h3>
            <button type="button" class="btn-close-modal" onclick="cerrarModalKardex()" title="Cerrar">&times;</button>
        </div>

        <div class="modal-form">

            <div class="form-group-row" style="gap: 12px; margin-bottom: 16px; align-items: flex-end; display: flex; flex-direction: row; flex-wrap: wrap;">
                <div class="form-group">
                    <label for="kardex_fecha_inicio">Desde</label>
                    <input type="date" id="kardex_fecha_inicio">
                </div>
                <div class="form-group">
                    <label for="kardex_fecha_fin">Hasta</label>
                    <input type="date" id="kardex_fecha_fin">
                </div>
                <div class="form-group">
                    <label style="visibility: hidden;">Filtrar</label>
                    <button type="button" class="btn-crear-posicion" onclick="filtrarKardex()">
                        <i class="fa-solid fa-filter"></i> Filtrar
                    </button>
                </div>
                <span style="margin-left: auto; font-weight: 600;">
                    Saldo actual: <span id="kardex_saldo_actual">0</span>
                </span>
            </div>

            <div class="table-container" style="max-height: 420px; overflow-y: auto;">
                <table class="styled-table" id="tabla-kardex">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Detalle</th>
                            <th>Posición</th>
                            <th>Usuario</th>
                        </tr>
                    </thead>
                    <tbody id="kardex-tbody">
                        <tr><td colspan="5" class="sin-registros">Cargando...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="modal-actions" style="padding: 16px 26px;">
            <button type="button" class="btn-cancelar-modal" onclick="cerrarModalKardex()">Cerrar</button>
        </div>

    </div>
</div>
