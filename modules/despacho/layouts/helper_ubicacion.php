<?php
// modules/despacho/layouts/helper_ubicacion.php
// Cómo se pinta la columna "Ubicación" de las líneas de pedido (Pedidos y Corte).
//
// Va en layouts y no en el modelo porque es presentación pura: arma HTML. El dato lo trae
// ubicacionesPorSku() en model_despacho.php.

require_once __DIR__ . '/../model_despacho.php';

// Devuelve el contenido de la celda para UN sku.
//
// Un SKU suele estar en más de una posición (lotes y vencimientos distintos). Mostrarlas todas
// desbordaría la tabla, así que se muestran las primeras y el resto queda en un "+N" cuyo tooltip
// las lista completas — nada se pierde, solo se pliega.
function celdaUbicacionSku(array $ubicaciones, $maximoVisible = 2) {
    if (empty($ubicaciones)) {
        return '<span class="badge-estado sin-conciliar" title="Este SKU no está ubicado en ninguna posición de bodega">Sin ubicar</span>';
    }

    $html = '';
    foreach (array_slice($ubicaciones, 0, $maximoVisible) as $u) {
        $despachable = ubicacionDespachable($u);
        $html .= '<span class="badge-ubicacion' . ($despachable ? '' : ' badge-ubicacion-alerta') . '"'
              . ' title="' . htmlspecialchars(descripcionUbicacion($u), ENT_QUOTES, 'UTF-8') . '">'
              . htmlspecialchars($u['ubicacion']) . '</span>';
    }

    $restantes = count($ubicaciones) - $maximoVisible;
    if ($restantes > 0) {
        $detalle = [];
        foreach (array_slice($ubicaciones, $maximoVisible) as $u) {
            $detalle[] = descripcionUbicacion($u);
        }
        $html .= '<span class="badge-ubicacion badge-ubicacion-mas"'
              . ' title="' . htmlspecialchars(implode("\n", $detalle), ENT_QUOTES, 'UTF-8') . '">+'
              . $restantes . '</span>';
    }

    return $html;
}

// Columna "Unidades Disponibles": cuántas unidades del SKU hay registradas en bodega, sumando
// todas las estibas sin importar lote ni vencimiento.
//
// Tres resultados posibles, que dicen cosas distintas a propósito:
//   · un número        -> unidades listas para despachar
//   · "Agotado"        -> el SKU no está en ninguna posición
//   · "Sin cantidad"   -> está ubicado y disponible, pero nadie cargó cuántas cajas hay.
//                         NO es lo mismo que agotado y decir "Agotado" acá sería mentir.
// Además, las estibas que están físicamente pero no se pueden cargar (Bloqueado, En Control De
// Calidad, Defectuoso) se muestran con su palabra al lado, aunque haya unidades disponibles.
//
// $agotadoSap es la marca que trae el propio archivo de SAP; se conserva en el tooltip para no
// perderla al haber reemplazado esa columna.
function celdaUnidadesDisponibles(array $ubicaciones, $agotadoSap = null) {
    $r = resumenStockSku($ubicaciones);
    $html = '';

    if ($r['unidades'] > 0) {
        $titulo = number_format($r['cajas'], 0, ',', '.') . ' caja(s) en '
                . $r['estibas'] . ' estiba(s) de bodega';
        $html .= '<span class="badge-stock badge-stock-hay" title="' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '">'
              . number_format($r['unidades'], 0, ',', '.') . '</span>';
    } elseif ($r['sin_cantidad']) {
        $html .= '<span class="badge-stock badge-stock-dudoso"'
              . ' title="El SKU está ubicado en bodega pero sus estibas no tienen cargada la cantidad de cajas, así que no se puede saber cuántas unidades hay">'
              . 'Sin cantidad</span>';
    } elseif (empty($r['novedades'])) {
        $html .= '<span class="badge-stock badge-stock-agotado" title="Este SKU no está en ninguna posición de bodega">Agotado</span>';
    }

    // Las novedades van siempre: importan haya o no unidades disponibles.
    foreach ($r['novedades'] as $estado => $datos) {
        $titulo = $datos['estibas'] . ' estiba(s)'
                . ($datos['unidades'] > 0 ? ' · ' . number_format($datos['unidades'], 0, ',', '.') . ' unidad(es)' : '')
                . ' — no se pueden despachar';
        $html .= '<span class="badge-stock badge-stock-novedad" title="' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '">'
              . htmlspecialchars($estado) . '</span>';
    }

    if (!empty($agotadoSap) && strcasecmp(trim((string) $agotadoSap), 'ok') !== 0) {
        $html .= '<span class="badge-stock badge-stock-novedad" title="Marca que trae el archivo de SAP para esta línea">'
              . htmlspecialchars($agotadoSap) . '</span>';
    }

    return $html;
}

// Texto del tooltip de una posición: todo lo que hace falta para decidir si ir a buscarla.
function descripcionUbicacion(array $u) {
    $partes = [$u['ubicacion']];
    if (!empty($u['pasillo']))          { $partes[] = 'Pasillo ' . $u['pasillo']; }
    if (!empty($u['lote']))             { $partes[] = 'Lote ' . $u['lote']; }
    if (!empty($u['fecha_vencimiento'])) { $partes[] = 'Vence ' . date('d/m/Y', strtotime($u['fecha_vencimiento'])); }
    // La cantidad hoy viene en 0 en toda la bodega; se muestra solo cuando hay un número real
    if ((int) ($u['cantidad_cajas'] ?? 0) > 0) { $partes[] = (int) $u['cantidad_cajas'] . ' caja(s)'; }
    if (!empty($u['estado'])) {
        $partes[] = ubicacionDespachable($u) ? 'Disponible' : $u['estado'] . ' (no se puede despachar)';
    }
    return implode(' · ', $partes);
}
