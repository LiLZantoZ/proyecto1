    <div class="stock-sap-container">

        <div class="info-conteo-inventario" style="margin-bottom: 20px; font-size: 14px;">
            <?php if (!empty($ultimaCarga['total_filas'])): ?>
                Última carga: <strong><?php echo (int) $ultimaCarga['total_filas']; ?> SKUs</strong>
                el <strong><?php echo date('d/m/Y H:i', strtotime($ultimaCarga['fecha_carga'])); ?></strong>
                (se reemplaza por completo cada vez que subes un archivo nuevo).
            <?php else: ?>
                Todavía no se ha cargado ningún archivo de stock de SAP para este conteo.
            <?php endif; ?>
        </div>

        <form method="POST" action="<?php echo BASE_URL; ?>/modules/inventario/controller_conteo_inventario.php?accion=cargar_stock_sap" enctype="multipart/form-data" class="form-nueva-asignacion">
            <?php campoCSRF(); ?>
            <div class="form-group" style="flex: 2;">
                <label for="archivo_sap">Archivo Excel de stock (descargado de SAP)</label>
                <input type="file" id="archivo_sap" name="archivo_sap" accept=".xlsx,.xls" required>
            </div>
            <button type="submit" class="btn-crear-posicion">
                <i class="fa-solid fa-upload"></i> Cargar Stock
            </button>
        </form>

        <p class="info-conteo-inventario" style="margin-top: 12px;">
            El sistema busca automáticamente una columna con "material", "sku" o "código" para el SKU,
            y una columna con "stock", "saldo" o "cantidad" para la cantidad. Si no encuentra esos nombres,
            usa la primera columna como SKU y la segunda como stock.
        </p>
    </div>
