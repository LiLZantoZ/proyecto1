<?php
// modules/despacho/layouts/tarjeta_pedido.php
// Una tarjeta de Pedidos. Va en un archivo aparte porque pedidos.php la incluye DOS veces (una por
// banda: pendientes de programar, ya programados) y así el marcado no se mantiene en dos copias
// que puedan irse desalineando. Espera en scope: $ped, $ubicaciones, $documentosEnCorte,
// $conFormatoAVigente, $programacionPorPedido.
?>
                    <?php
                        // La zona, el barrio y el municipio entran en el texto de búsqueda: agrupar
                        // los pedidos de una misma zona es justo lo que se hace al armar la ruta,
                        // así que se puede escribir el nombre de la zona en el buscador de arriba.
                        $textoBusqueda = strtolower($ped['documento_comercial'] . ' ' . $ped['cliente'] . ' ' .
                            ($ped['zona'] ?? '') . ' ' .
                            ($ped['barrio'] ?? '') . ' ' . ($ped['municipio'] ?? '') . ' ' .
                            implode(' ', array_column($ped['lineas'], 'material')) . ' ' .
                            implode(' ', array_column($ped['lineas'], 'denominacion')));
                        $enCorte = in_array((string) $ped['documento_comercial'], $documentosEnCorte, true);
                        // Un pedido puede tener Formato A vigente y ya NO estar en el corte: es el
                        // caso de uno ya despachado (eliminarPedidosDelFlujo lo saca del corte y de
                        // la programación, pero el Formato A sigue vivo en Historial). Acá no se le
                        // ofrece "Anexar a Corte" — volver a anexarlo duplicaría sus líneas.
                        $tieneFormatoA = isset($conFormatoAVigente[claveFormatoAPedido($ped['documento_comercial'], '')]);
                        $despachado = $tieneFormatoA && !$enCorte;
                    ?>
                    <section class="seccion-tienda colapsada" data-id-seccion="<?php echo htmlspecialchars($ped['documento_comercial']); ?>"
                             data-busqueda="<?php echo htmlspecialchars($textoBusqueda); ?>">
                        <header class="seccion-tienda-header" onclick="toggleSeccionPedido(this)">
                            <span>
                                <?php if (!$enCorte && !$despachado): ?>
                                    <!-- stopPropagation: sin esto, tildar el pedido también colapsaría la tarjeta -->
                                    <input type="checkbox" class="chk-anexar" name="documentos[]"
                                           value="<?php echo htmlspecialchars($ped['documento_comercial']); ?>"
                                           data-peso="<?php echo (float) $ped['peso']; ?>"
                                           data-peso-incompleto="<?php echo $ped['peso_incompleto'] ? '1' : '0'; ?>"
                                           onclick="event.stopPropagation();"
                                           style="margin-right: 10px; vertical-align: middle;"
                                           title="Elegir este pedido para anexarlo al corte">
                                <?php endif; ?>
                                Pedido <?php echo htmlspecialchars($ped['documento_comercial']); ?>
                                <span style="font-weight: 500; color: #6b7280;">— <?php echo htmlspecialchars($ped['cliente'] ?: $ped['solicitante']); ?></span>
                                <?php if (!empty($ped['zona'])): ?>
                                    <!-- ZONA de reparto (columna "Denominación" de BD Clientes): es el
                                         criterio con el que se arma la ruta. -->
                                    <span class="badge-zona" title="Zona de reparto del cliente">
                                        <i class="fa-solid fa-map"></i>
                                        <?php echo htmlspecialchars($ped['zona']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php
                                    // DISTRITO (columna "Distrito" de BD Clientes; el modelo lo trae
                                    // como "barrio"), pegado a la zona porque la completa.
                                    //
                                    // SOLO EN LOCALES, y eso viene de dos pedidos del usuario del
                                    // mismo día (2026-08-28) que parecen opuestos pero no lo son:
                                    //   · En Nacionales mandó quitarlo ("quita el azul"). Ahí la zona
                                    //     ya ES la población del cliente (BOGOTA), así que el distrito
                                    //     al lado (CENTRO) solo agregaba ruido.
                                    //   · En Locales mandó ponerlo. Ahí la zona es un código de
                                    //     recorrido ("5 zona Sur ori-occid") que no dice DÓNDE se
                                    //     entrega; el distrito ("CENTRAL MAYORISTA") sí.
                                    // O sea: se muestra donde aporta algo que la zona no dice.
                                    //
                                    // Además se calla si la zona ya lo contiene, para no imprimir el
                                    // mismo texto dos veces (hay clientes con población y distrito
                                    // iguales: ITAGUI / ITAGUI).
                                    $distritoYaEnLaZona = !empty($ped['barrio']) && !empty($ped['zona'])
                                        && mb_stripos($ped['zona'], $ped['barrio']) !== false;
                                    $mostrarDistrito = tipoDespachoActual() === 'Locales'
                                        && !empty($ped['barrio']) && !$distritoYaEnLaZona;
                                ?>
                                <?php if ($mostrarDistrito): ?>
                                    <span class="badge-distrito" title="Distrito del cliente<?php echo !empty($ped['municipio']) ? ' · ' . htmlspecialchars($ped['municipio']) : ''; ?>">
                                        <i class="fa-solid fa-location-dot"></i>
                                        <?php echo htmlspecialchars($ped['barrio']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($ped['estado'])): ?>
                                    <span class="badge-estado <?php echo strtolower($ped['estado']) === 'liberado' ? 'registrado' : 'sin-conciliar'; ?>" style="margin-left: 8px;">
                                        <?php echo htmlspecialchars($ped['estado']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($despachado): ?>
                                    <span class="badge-estado registrado" style="margin-left: 8px;" title="Este pedido ya se despachó; el detalle quedó en Historial de Pedidos">
                                        <i class="fa-solid fa-truck-fast"></i> Despachado
                                    </span>
                                <?php elseif ($enCorte): ?>
                                    <span class="badge-estado registrado" style="margin-left: 8px;" title="Este pedido ya está en el corte, así que ya viaja por Programación">
                                        <i class="fa-solid fa-check"></i> En corte
                                    </span>
                                <?php endif; ?>
                            </span>
                            <span style="display: flex; align-items: center; gap: 16px;">
                                <!-- La fecha del documento también acá, no solo adentro del
                                     desplegable (pedido del usuario, 2026-08-28): con las tarjetas
                                     siempre cerradas al buscar, hay que poder distinguir un pedido
                                     de otro del mismo cliente sin abrirlos. -->
                                <?php if (!empty($ped['fecha_documento'])): ?>
                                    <span class="pedido-fecha-header" title="Fecha del documento">
                                        <i class="fa-regular fa-calendar"></i>
                                        <?php echo date('d/m/Y', strtotime($ped['fecha_documento'])); ?>
                                    </span>
                                <?php endif; ?>
                                <span style="font-weight: 500; font-size: 14px; color: #374151;"
                                      <?php if ($ped['peso_incompleto']): ?>title="Hay SKU sin maestra de materiales: el peso real es mayor a este"<?php endif; ?>>
                                    <?php echo $ped['cantidad_lineas']; ?> producto(s) · <?php echo number_format($ped['total_pedido'], 0); ?>
                                    · <?php echo number_format($ped['peso'], 1); ?> kg<?php echo $ped['peso_incompleto'] ? '+' : ''; ?>
                                </span>
                                <i class="fa-solid fa-chevron-down seccion-tienda-chevron"></i>
                            </span>
                        </header>
                        <div class="seccion-tienda-body">

                            <p style="margin: 0 0 14px; font-size: 14px; color: #6b7280;">
                                Zona: <strong><?php echo htmlspecialchars($ped['zona'] ?: '—'); ?></strong>
                                &nbsp;·&nbsp; Solicitante: <strong><?php echo htmlspecialchars($ped['solicitante']); ?></strong>
                                &nbsp;·&nbsp; Fecha: <strong><?php echo !empty($ped['fecha_documento']) ? date('d/m/Y', strtotime($ped['fecha_documento'])) : '—'; ?></strong>
                                &nbsp;·&nbsp; Asesor: <strong><?php echo htmlspecialchars($ped['asesor_comercial'] ?? '—'); ?></strong>
                                <?php if (!empty($ped['condicion_pago'])): ?>
                                    &nbsp;·&nbsp; Cond. Pago: <strong><?php echo htmlspecialchars($ped['condicion_pago']); ?></strong>
                                <?php endif; ?>
                                <?php
                                    // Día proyectado y cita se programan en el modal de Programación
                                    // (son del viaje, no del pedido), así que acá solo se muestran.
                                    $progPed = $programacionPorPedido[$ped['documento_comercial']] ?? [];
                                    $diaProyectado = mostrarDiaProyectado($progPed['dia_proyectado'] ?? null);
                                ?>
                                <?php if ($diaProyectado !== ''): ?>
                                    &nbsp;·&nbsp; Día proyectado: <strong><?php echo htmlspecialchars($diaProyectado); ?></strong>
                                <?php endif; ?>
                                <?php if (!empty($progPed['cita'])): ?>
                                    &nbsp;·&nbsp; Cita: <strong><?php echo htmlspecialchars($progPed['cita']); ?></strong>
                                <?php endif; ?>
                            </p>

                            <div class="table-container-productos" style="border: none;">
                                <table class="tabla-productos">
                                    <thead>
                                        <tr>
                                            <th>SKU</th>
                                            <th>Descripción</th>
                                            <th>Ubicación</th>
                                            <th class="text-center">Cantidad</th>
                                            <th class="text-center">Precio Neto</th>
                                            <th class="text-center">Total</th>
                                            <th class="text-center">Unidades Disponibles</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ped['lineas'] as $linea): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($linea['material']); ?></td>
                                                <td style="min-width: 220px;"><?php echo htmlspecialchars($linea['denominacion'] ?? ''); ?></td>
                                                <td style="min-width: 130px;">
                                                    <?php echo celdaUbicacionSku($ubicaciones[$linea['material']] ?? []); ?>
                                                </td>
                                                <td class="text-center"><?php echo number_format((float) $linea['cantidad'], 0); ?></td>
                                                <td class="text-center"><?php echo $linea['precio_neto'] !== null ? number_format((float) $linea['precio_neto'], 2) : '—'; ?></td>
                                                <td class="text-center dato-destacado"><?php echo number_format((float) $linea['total'], 0); ?></td>
                                                <!-- Reemplaza a la vieja columna "Agotado" (que solo repetía la marca
                                                     de SAP): ahora dice cuántas unidades hay realmente en bodega.
                                                     La marca de SAP no se perdió, sigue apareciendo como novedad. -->
                                                <td class="text-center" style="min-width: 120px;">
                                                    <?php echo celdaUnidadesDisponibles(
                                                        $ubicaciones[$linea['material']] ?? [],
                                                        $linea['agotado'] ?? null
                                                    ); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div style="display: flex; justify-content: flex-end; align-items: center; margin-top: 14px;">
                                <?php if ($despachado): ?>
                                    <span style="font-size: 14px; color: #6b7280;">
                                        <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i>
                                        Ya se despachó — el detalle quedó en <a href="<?php echo BASE_URL; ?>/modules/despacho/views/historial.php">Historial de Pedidos</a>.
                                    </span>
                                <?php elseif ($enCorte): ?>
                                    <span style="font-size: 14px; color: #6b7280;">
                                        <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i>
                                        Ya anexado al corte — seguí en <a href="<?php echo BASE_URL; ?>/modules/despacho/views/programacion.php">Programación</a>.
                                    </span>
                                <?php else: ?>
                                    <button type="submit" name="documento_individual"
                                            value="<?php echo htmlspecialchars($ped['documento_comercial']); ?>"
                                            class="btn-crear-producto">
                                        <i class="fa-solid fa-scissors"></i> Anexar a Corte
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>
