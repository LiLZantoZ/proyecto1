    <!-- ESTADÍSTICAS DE AMBOS CONTEOS -->
    <div class="stats-posiciones" id="stats-inventario" style="margin-bottom: 18px;">
        <span class="stat-pill stat-total stat-clicable activo" data-filtro-estado="total">Total posiciones: <span id="stat-total"><?php echo $stats['total']; ?></span></span>
        <span class="stat-pill stat-libre stat-clicable" data-filtro-estado="libre">Libres: <span id="stat-libres"><?php echo $stats['libres']; ?></span> (<span id="stat-libres-pct"><?php echo number_format($stats['libres_porcentaje'], 2); ?></span>%)</span>
        <span class="stat-pill stat-ocupado stat-clicable" data-filtro-estado="ocupada">Ocupadas: <span id="stat-ocupadas"><?php echo $stats['ocupadas']; ?></span> (<span id="stat-ocupadas-pct"><?php echo number_format($stats['ocupadas_porcentaje'], 2); ?></span>%)</span>
        <span class="stat-pill stat-ocupado stat-clicable" data-filtro-estado="c1">Conteo #1: <span id="stat-c1"><?php echo $stats['conteo1_realizados']; ?></span>/<?php echo $stats['total']; ?> (<span id="stat-c1-pct"><?php echo number_format($stats['conteo1_porcentaje'], 2); ?></span>%)</span>
        <span class="stat-pill stat-libre stat-clicable" data-filtro-estado="c2">Conteo #2: <span id="stat-c2"><?php echo $stats['conteo2_realizados']; ?></span>/<?php echo $stats['total']; ?> (<span id="stat-c2-pct"><?php echo number_format($stats['conteo2_porcentaje'], 2); ?></span>%)</span>
        <span class="stat-pill stat-conflicto stat-clicable" data-filtro-estado="conflicto">
            <i class="fa-solid fa-triangle-exclamation"></i>&nbsp;Conflictos pendientes: <span id="stat-conflictos"><?php echo $stats['conflictos_pendientes']; ?></span>
        </span>
    </div>

    <!-- BARRA DE BÚSQUEDA -->
    <section class="search-container-posiciones">
        <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
        <input type="text" id="buscador-inventario" class="search-input-posiciones" placeholder="Buscar por ubicación o SKU...">
    </section>

    <!-- GRID DE TARJETAS -->
    <section class="grid-posiciones" id="contenedor-inventario">
        <?php if (!empty($posiciones)): ?>
            <?php foreach ($posiciones as $pos): ?>
                <?php $tieneDatos = !empty($pos['skus_asignados']); ?>
                <article class="card-posicion<?php echo $tieneDatos ? ' ocupada' : ''; ?>"
                         data-sku="<?php echo htmlspecialchars(strtolower($pos['skus_asignados'] ?? '')); ?>">
                    <div class="slots-grid">
                        <div class="slot-box slot-dato">
                            <?php if ($tieneDatos): ?>
                                <span class="slot-label">SKU Sistema</span>
                                <span class="slot-valor"><?php echo htmlspecialchars($pos['skus_asignados']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="slot-box slot-dato">
                            <?php if ($tieneDatos): ?>
                                <span class="slot-label">Cajas</span>
                                <span class="slot-valor">
                                    <?php
                                        if ($pos['estiba_completa'] == 1) {
                                            echo 'Estiba completa';
                                        } else {
                                            echo !empty($pos['cantidad_cajas']) ? htmlspecialchars($pos['cantidad_cajas']) : 'N/A';
                                        }
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="slot-box slot-dato">
                            <?php if ($tieneDatos): ?>
                                <span class="slot-label">Lote</span>
                                <span class="slot-valor"><?php echo htmlspecialchars(!empty($pos['lote']) ? $pos['lote'] : 'N/A'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="slot-box slot-dato">
                            <?php if ($tieneDatos): ?>
                                <span class="slot-label">Vence</span>
                                <span class="slot-valor">
                                    <?php echo !empty($pos['fecha_vencimiento']) ? date('d/m/Y', strtotime($pos['fecha_vencimiento'])) : 'N/A'; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="conteos-fila">
                        <button type="button"
                                class="btn-conteo-num<?php echo !empty($pos['c1_id']) ? ' hecho' : ''; ?>"
                                onclick='abrirModalConteo(<?php echo htmlspecialchars(json_encode([
                                    "id_posicion" => $pos["id_posicion"],
                                    "numero_conteo" => 1,
                                    "ubicacion" => $pos["ubicacion"],
                                    "sku_sistema" => $pos["skus_asignados"],
                                    "pasillo" => $pos["pasillo"],
                                ]), ENT_QUOTES, "UTF-8"); ?>)'>
                            <?php if (!empty($pos['c1_id'])): ?><i class="fa-solid fa-check"></i><?php endif; ?> Conteo #1
                        </button>
                        <button type="button"
                                class="btn-conteo-num<?php echo !empty($pos['c2_id']) ? ' hecho' : ''; ?>"
                                onclick='abrirModalConteo(<?php echo htmlspecialchars(json_encode([
                                    "id_posicion" => $pos["id_posicion"],
                                    "numero_conteo" => 2,
                                    "ubicacion" => $pos["ubicacion"],
                                    "sku_sistema" => $pos["skus_asignados"],
                                    "pasillo" => $pos["pasillo"],
                                ]), ENT_QUOTES, "UTF-8"); ?>)'>
                            <?php if (!empty($pos['c2_id'])): ?><i class="fa-solid fa-check"></i><?php endif; ?> Conteo #2
                        </button>
                        <?php if (!empty($pos['necesita_desempate'])): ?>
                        <button type="button"
                                class="btn-conteo-num conflicto<?php echo !empty($pos['c3_id']) ? ' hecho' : ''; ?>"
                                title="El Conteo #1 y el #2 no coinciden — este conteo de desempate es el físico oficial"
                                onclick='abrirModalConteo(<?php echo htmlspecialchars(json_encode([
                                    "id_posicion" => $pos["id_posicion"],
                                    "numero_conteo" => 3,
                                    "ubicacion" => $pos["ubicacion"],
                                    "sku_sistema" => $pos["skus_asignados"],
                                    "pasillo" => $pos["pasillo"],
                                    "c1_sku" => $pos["c1_sku"],
                                    "c1_pzas" => $pos["c1_pzas"],
                                    "c2_sku" => $pos["c2_sku"],
                                    "c2_pzas" => $pos["c2_pzas"],
                                ]), ENT_QUOTES, "UTF-8"); ?>)'>
                            <?php if (!empty($pos['c3_id'])): ?><i class="fa-solid fa-check"></i><?php else: ?><i class="fa-solid fa-triangle-exclamation"></i><?php endif; ?> Conteo #3
                        </button>
                        <?php endif; ?>
                    </div>

                    <footer class="label-posicion">
                        <?php echo htmlspecialchars($pos['ubicacion']); ?>
                    </footer>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="sin-registros">No hay posiciones registradas actualmente.</p>
        <?php endif; ?>
    </section>
