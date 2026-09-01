<?php
// modules/despacho/views/facturacion.php
// Réplica de la hoja "Facturacion" del Excel CONSOLIDADOS PLANILLA LOCALES.
//
// Es la pantalla de LÍNEA: una fila por producto de cada pedido, no por pedido. En el archivo es
// el motor del que salen las demás hojas — sus columnas A-K son el pegado del corte y de la L en
// adelante todo es fórmula (ver obtenerFacturacion() en el modelo, que documenta la equivalencia
// columna por columna y qué se dejó afuera por estar duplicado o roto en el original).
//
// La tabla se pagina: el archivo real tiene 10.918 filas y traerlas todas de golpe haría lo mismo
// que hace el Excel al abrirlo, que es tardar. Los totales de la cabecera se calculan aparte sobre
// TODAS las líneas filtradas, no sobre la página visible.
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/auth_guard.php';
require_once __DIR__ . '/../../../config/permisos.php';
require_once __DIR__ . '/../model_despacho.php';

requierePermiso('modulo_despacho_facturacion', BASE_URL . '/public/login.php');

$busqueda = trim($_GET['busqueda'] ?? '');
$placa    = trim($_GET['placa'] ?? '');
$pagina   = (int) ($_GET['pagina'] ?? 1);

$filtros = ['busqueda' => $busqueda, 'placa' => $placa];

$resultado = obtenerFacturacion($pdo, $filtros, $pagina, 100);
$totales   = totalesFacturacion($pdo, $filtros);
$placas    = obtenerPlacasProgramadas($pdo);

$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Usuario';
$rolUsuario    = $_SESSION['nombre_rol'] ?? 'Rol no asignado';
$imagenBD      = $_SESSION['usuario_imagen'] ?? '';
$imagenDefault = 'https://i.blogs.es/2d5264/facebook-image/1366_2000.webp';
if (!empty($imagenBD)) {
    $imagenRuta = (strpos($imagenBD, 'http') === 0 || strpos($imagenBD, '/') === 0)
        ? $imagenBD
        : BASE_URL . '/' . ltrim($imagenBD, '/');
} else {
    $imagenRuta = $imagenDefault;
}

// Conserva los filtros al cambiar de página
$qs = function (array $extra = []) use ($busqueda, $placa, $pagina) {
    return http_build_query(array_merge(
        ['busqueda' => $busqueda, 'placa' => $placa, 'pagina' => $pagina], $extra
    ));
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Facturación - Nutrium</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo assetVersion(ROOT_PATH . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php
// Sidebar DESPUÉS de <body> — evita el Quirks Mode (ver nota en formato_conciliador.php)
include __DIR__ . '/../../inicio/layout/sidebar.php';
?>

    <div class="card-productos-container">

        <header class="productos-header">
            <h2>Facturación</h2>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <!-- Los id los usa el JS para refrescarlos solos cada pocos segundos: si alguien
                     toca el corte o la programación desde otra pantalla, estos números no pueden
                     quedarse mostrando lo de hace media hora (pedido del usuario, 2026-08-28). -->
                <span class="stat-pill stat-total" id="fact-lineas">Líneas: <?php echo number_format((int) ($totales['lineas'] ?? 0)); ?></span>
                <span class="stat-pill stat-ocupado" id="fact-pedidos">Pedidos: <?php echo number_format((int) ($totales['pedidos'] ?? 0)); ?></span>
                <span class="stat-pill stat-libre" id="fact-sku">SKU: <?php echo number_format((int) ($totales['materiales'] ?? 0)); ?></span>
                <span class="stat-pill stat-total" id="fact-cajas">Cajas: <?php echo number_format((float) ($totales['cajas'] ?? 0), 0); ?></span>
                <span class="stat-pill stat-libre" id="fact-peso">Peso: <?php echo number_format((float) ($totales['peso'] ?? 0), 1); ?> kg</span>
                <span class="stat-pill stat-ocupado" id="fact-venta">Venta: <?php echo number_format((float) ($totales['venta'] ?? 0), 0); ?></span>
                <?php if ((int) ($totales['sin_maestra'] ?? 0) > 0): ?>
                    <!-- Sin el SKU en la maestra no hay unidades por caja: esas líneas aportan 0 al
                         peso y a las cajas, así que el total queda POR DEBAJO del real. Se avisa
                         en vez de dejar que el número mienta en silencio. -->
                    <span class="stat-pill stat-estado-defectuoso"
                          title="Esas líneas no tienen su SKU en la maestra de materiales: no se les puede calcular cajas ni peso, así que los totales de arriba quedan cortos.">
                        Sin maestra: <?php echo number_format((int) $totales['sin_maestra']); ?>
                    </span>
                <?php endif; ?>
                <?php if ((int) ($totales['lineas'] ?? 0) > 0): ?>
                    <!-- Descarga directa: es un <a> normal, no pasa por JS. Arrastra los filtros
                         actuales para que el Excel traiga lo mismo que se está viendo. -->
                    <a class="btn-crear-producto"
                       href="<?php echo BASE_URL; ?>/modules/despacho/controller_despacho.php?accion=exportar_facturacion&<?php echo http_build_query(['busqueda' => $busqueda, 'placa' => $placa]); ?>"
                       style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-file-excel"></i> Exportar a Excel
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <!-- Aviso de que la TABLA quedó vieja. Los totales de arriba se refrescan solos, pero las
             filas no se rehacen sin permiso: hacerlo mientras alguien está leyendo o a mitad de
             una búsqueda le movería la pantalla de abajo. Nace oculto. -->
        <section class="aviso-datos-viejos" id="aviso-datos-viejos" hidden>
            <span>
                <i class="fa-solid fa-rotate"></i>
                Los datos cambiaron desde que abriste la pantalla.
                <strong id="aviso-datos-detalle"></strong>
            </span>
            <button type="button" class="btn-crear-producto" id="btn-refrescar-facturacion">
                <i class="fa-solid fa-arrows-rotate"></i> Actualizar tabla
            </button>
        </section>

        <section class="search-container-posiciones search-container-posiciones-grupo no-imprimir">
            <form method="GET" class="search-container-posiciones-grupo" style="display: contents;">
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-magnifying-glass search-icon-posiciones"></i>
                    <input type="text" name="busqueda" class="search-input-posiciones"
                           value="<?php echo htmlspecialchars($busqueda); ?>"
                           placeholder="Pedido, material, producto, cliente o código...">
                </div>
                <div class="search-input-posiciones-wrap">
                    <i class="fa-solid fa-truck search-icon-posiciones"></i>
                    <select name="placa" class="search-input-posiciones" onchange="this.form.submit()">
                        <option value="">Todas las placas</option>
                        <?php foreach ($placas as $pl): ?>
                            <option value="<?php echo htmlspecialchars($pl['placa']); ?>"
                                    <?php echo $pl['placa'] === $placa ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($pl['placa']); ?>
                                (<?php echo (int) $pl['pedidos']; ?> pedido<?php echo (int) $pl['pedidos'] === 1 ? '' : 's'; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-crear-producto">
                    <i class="fa-solid fa-filter"></i> Filtrar
                </button>
                <?php if ($busqueda !== '' || $placa !== ''): ?>
                    <a class="btn-cerrar" href="?" style="text-decoration: none; display: inline-flex; align-items: center;">
                        Limpiar
                    </a>
                <?php endif; ?>
            </form>
        </section>

        <section class="table-container-productos">
            <table class="tabla-productos tabla-ancha tabla-facturacion">
                <thead>
                    <!-- Los dos bloques de la hoja: lo que se pega del corte y lo que se calcula.
                         Se marcan como en el original, que los separa con un rótulo. -->
                    <tr class="fila-bloques-facturacion">
                        <th colspan="11">Del corte</th>
                        <th colspan="8">Calculado</th>
                        <th colspan="3">Vehículo</th>
                        <th colspan="12">Estibas y ubicación</th>
                    </tr>
                    <tr>
                        <th>Fecha Documento</th>
                        <th>Fecha Liberación</th>
                        <th>Documento Comercial</th>
                        <th>Solicitante</th>
                        <th>Nombre 1</th>
                        <th>Material</th>
                        <th>Denominación</th>
                        <th class="text-center">Cantidad</th>
                        <th class="text-center">Venta</th>
                        <th>Vendedor</th>
                        <th class="text-center">Lote</th>

                        <th class="text-center">Peso Producto</th>
                        <th class="text-center" title="En el Excel es la columna C/U P: cantidad ÷ unidades por caja">C/U P</th>
                        <th class="text-center" title="Misma cuenta que C/U P y que Cantidad Cajas; el Excel la repite">Total/Caja</th>
                        <th class="text-center">Total/Peso</th>
                        <th>Zona</th>
                        <th>Municipio</th>
                        <th>Barrio</th>
                        <th>Razón Social</th>

                        <th>Placa</th>
                        <th class="text-center">Secuencia</th>
                        <th>Observaciones</th>

                        <th class="text-center">Pasillo</th>
                        <th class="text-center">Fecha de Vencimiento</th>
                        <th>Vencimiento</th>
                        <th class="text-center">Unidades por Caja</th>
                        <th class="text-center">Cantidad Cajas</th>
                        <th class="text-center">Cajas × Estiba</th>
                        <th class="text-center" title="Fracción exacta de estiba (columna ESTIBAS X CAJA del Excel)">Estibas × Caja</th>
                        <th class="text-center">Estibas Completas</th>
                        <th class="text-center">Saldos</th>
                        <th class="text-center">Estibas</th>
                        <th>Ubicación</th>
                        <th>Posición</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($resultado['filas'])): ?>
                        <?php foreach ($resultado['filas'] as $f): ?>
                            <?php $sinMaestra = $f['embalaje'] === null; ?>
                            <tr class="<?php echo $sinMaestra ? 'fila-sin-conciliar' : ''; ?>">
                                <td style="white-space: nowrap;"><?php echo !empty($f['fecha_documento']) ? date('d/m/Y', strtotime($f['fecha_documento'])) : ''; ?></td>
                                <td style="white-space: nowrap;"><?php echo !empty($f['fecha_liberacion']) ? date('d/m/Y', strtotime($f['fecha_liberacion'])) : ''; ?></td>
                                <td><strong><?php echo htmlspecialchars($f['referencia'] . ($f['parte'] !== '' ? '-' . $f['parte'] : '')); ?></strong></td>
                                <td><?php echo htmlspecialchars($f['solicitante'] ?? ''); ?></td>
                                <td style="min-width: 180px;"><?php echo htmlspecialchars($f['nombre1'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($f['material']); ?></td>
                                <td style="min-width: 230px;">
                                    <?php echo htmlspecialchars($f['denominacion'] ?? ''); ?>
                                    <?php if ($sinMaestra): ?>
                                        <span class="badge-estado sin-conciliar"
                                              title="Este SKU no está en la maestra de materiales: sin unidades por caja no se pueden calcular cajas, peso ni estibas.">
                                            <i class="fa-solid fa-triangle-exclamation"></i> sin maestra
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center dato-destacado"><?php echo number_format((float) $f['unidades'], 0); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['venta'], 0); ?></td>
                                <td><?php echo htmlspecialchars($f['vendedor'] ?? ''); ?></td>
                                <td class="text-center"><?php echo htmlspecialchars($f['lote'] ?? ''); ?></td>

                                <td class="text-center"><?php echo $f['peso_producto'] !== null ? number_format((float) $f['peso_producto'], 3) : '—'; ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['cu_p'], 2); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['total_caja'], 2); ?></td>
                                <td class="text-center dato-destacado"><?php echo number_format((float) $f['peso'], 2); ?></td>
                                <td><?php echo htmlspecialchars($f['zona'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($f['municipio'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($f['barrio'] ?? ''); ?></td>
                                <td style="min-width: 200px;"><?php echo htmlspecialchars($f['razon_social'] ?? ''); ?></td>

                                <td><?php echo htmlspecialchars($f['placa'] ?: '—'); ?></td>
                                <td class="text-center"><?php echo $f['secuencia'] !== null ? (int) $f['secuencia'] : ''; ?></td>
                                <td style="min-width: 140px;"><?php echo htmlspecialchars($f['observaciones'] ?? ''); ?></td>

                                <td class="text-center"><?php echo htmlspecialchars($f['pasillo'] ?: '—'); ?></td>
                                <td class="text-center" style="white-space: nowrap;"><?php echo !empty($f['fecha_vencimiento']) ? date('d/m/Y', strtotime($f['fecha_vencimiento'])) : '—'; ?></td>
                                <td><?php echo htmlspecialchars($f['vencimiento_cliente'] ?? ''); ?></td>
                                <td class="text-center"><?php echo $f['embalaje'] !== null ? number_format((float) $f['embalaje'], 0) : '—'; ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['cajas'], 2); ?></td>
                                <td class="text-center"><?php echo $f['cajas_por_estiba'] !== null ? number_format((float) $f['cajas_por_estiba'], 0) : '—'; ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['estibas_x_caja'], 4); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['estibas_completas'], 0); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['saldos'], 2); ?></td>
                                <td class="text-center"><?php echo number_format((float) $f['estibas'], 0); ?></td>
                                <td><?php echo htmlspecialchars($f['ubicacion'] ?: '—'); ?></td>
                                <td><?php echo htmlspecialchars($f['posicion'] ?: '—'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="34" class="sin-registros">
                                <?php echo ($busqueda !== '' || $placa !== '')
                                    ? 'Ninguna línea coincide con el filtro.'
                                    : 'No hay líneas en el corte. Anexá pedidos desde la pantalla de Pedidos.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <?php if ((int) $resultado['total_paginas'] > 1): ?>
            <div class="paginacion-controles">
                <a class="btn-cerrar <?php echo $resultado['pagina_actual'] <= 1 ? 'deshabilitado' : ''; ?>"
                   href="?<?php echo $qs(['pagina' => max(1, $resultado['pagina_actual'] - 1)]); ?>"
                   style="text-decoration: none;">‹ Anterior</a>
                <span>
                    Página <?php echo $resultado['pagina_actual']; ?> de <?php echo $resultado['total_paginas']; ?>
                    (<?php echo number_format($resultado['total']); ?> líneas)
                </span>
                <a class="btn-cerrar <?php echo $resultado['pagina_actual'] >= $resultado['total_paginas'] ? 'deshabilitado' : ''; ?>"
                   href="?<?php echo $qs(['pagina' => min((int) $resultado['total_paginas'], $resultado['pagina_actual'] + 1)]); ?>"
                   style="text-decoration: none;">Siguiente ›</a>
            </div>
        <?php endif; ?>

    </div>

<script>
// -----------------------------------------------------------------------------------------
// FACTURACIÓN AL DÍA (pedido del usuario, 2026-08-28)
//
// PRIMERO, LO QUE YA ESTABA BIEN: el botón "Exportar a Excel" NO exporta lo que se ve en
// pantalla. Es un enlace al controlador, que vuelve a consultar la base en ese momento con los
// filtros puestos (ver exportar_facturacion). O sea que el archivo SIEMPRE sale al día, aunque
// la pantalla lleve horas abierta.
//
// LO QUE FALTABA: que la PANTALLA no mintiera. Si alguien anexa al corte, arma una ruta o
// corrige una cantidad desde otra pestaña, acá seguían los números viejos, y uno exportaba
// creyendo que iba a salir lo que estaba viendo.
//
// Cómo se resuelve: cada 10 segundos se le piden al servidor los totales con los MISMOS filtros
// (una sola consulta agregada, ~5 ms). Las píldoras de arriba se actualizan solas —ahí sí hace
// falta el dato al día—, y si además cambió la cantidad de líneas se ofrece rehacer la tabla con
// un botón, en vez de recargar de prepo y moverle la pantalla a alguien que está leyendo.
// -----------------------------------------------------------------------------------------
(function () {
    const BASE_URL = '<?php echo BASE_URL; ?>';
    const FILTROS  = <?php echo json_encode(['busqueda' => $busqueda, 'placa' => $placa], JSON_UNESCAPED_UNICODE); ?>;
    const CADA_MS  = 10000;

    // Con lo que se pintó la tabla; si las líneas cambian, la tabla quedó vieja
    let lineasEnPantalla = <?php echo (int) ($totales['lineas'] ?? 0); ?>;

    const aviso   = document.getElementById('aviso-datos-viejos');
    const detalle = document.getElementById('aviso-datos-detalle');
    const btn     = document.getElementById('btn-refrescar-facturacion');

    // OJO con la configuración regional: va 'en-US' y NO 'es-CO', aunque suene al revés.
    // Estas píldoras las pinta PHP con number_format(), que usa COMA de miles y PUNTO decimal
    // (51,083,735 · 15,715.1 kg). 'es-CO' los da al revés (51.083.735), así que el número se
    // reformateaba solo con que pasara el primer refresco y quedaba distinto al resto del
    // sistema. 'en-US' produce exactamente lo mismo que number_format().
    const numero = function (valor, decimales) {
        return Number(valor || 0).toLocaleString('en-US', {
            minimumFractionDigits: decimales, maximumFractionDigits: decimales
        });
    };

    // Solo se toca el texto si de verdad cambió: así el parpadeo de la píldora significa algo
    const pintar = function (id, texto) {
        const el = document.getElementById(id);
        if (!el || el.textContent === texto) { return; }
        el.textContent = texto;
        el.classList.remove('pill-actualizada');
        void el.offsetWidth;              // reinicia la animación aunque cambie dos veces seguidas
        el.classList.add('pill-actualizada');
    };

    const consultar = function () {
        // Sin conexión no tiene sentido preguntar; se reintenta en el siguiente turno
        if (navigator.onLine === false) { return; }

        const qs = new URLSearchParams(Object.assign({ accion: 'totales_facturacion' }, FILTROS));
        fetch(BASE_URL + '/modules/despacho/controller_despacho.php?' + qs.toString(),
              { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (t) {
                if (!t) { return; }

                pintar('fact-lineas',  'Líneas: '  + numero(t.lineas, 0));
                pintar('fact-pedidos', 'Pedidos: ' + numero(t.pedidos, 0));
                pintar('fact-sku',     'SKU: '     + numero(t.materiales, 0));
                pintar('fact-cajas',   'Cajas: '   + numero(t.cajas, 0));
                pintar('fact-peso',    'Peso: '    + numero(t.peso, 1) + ' kg');
                pintar('fact-venta',   'Venta: '   + numero(t.venta, 0));

                const lineas = Number(t.lineas || 0);
                if (lineas !== lineasEnPantalla) {
                    const diferencia = lineas - lineasEnPantalla;
                    detalle.textContent = diferencia > 0
                        ? 'Hay ' + diferencia + ' línea(s) más.'
                        : 'Hay ' + Math.abs(diferencia) + ' línea(s) menos.';
                    aviso.hidden = false;
                }
            })
            .catch(function () { /* un fallo suelto de red no debe romper la pantalla */ });
    };

    btn.addEventListener('click', function () { window.location.reload(); });

    // No se consulta con la pestaña en segundo plano: no sirve de nada y suma consultas al rato
    setInterval(function () {
        if (!document.hidden) { consultar(); }
    }, CADA_MS);

    // Al volver a la pestaña se pregunta enseguida, que es justo cuando uno quiere ver si cambió
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { consultar(); }
    });
})();
</script>

</body>
</html>
