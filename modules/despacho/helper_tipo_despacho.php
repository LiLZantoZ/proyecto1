<?php
// modules/despacho/helper_tipo_despacho.php
// ============================================================================================
// SEPARACIÓN DE DATOS ENTRE NACIONALES Y LOCALES
// ============================================================================================
// Los dos tipos de despacho tienen las mismas pantallas pero manejan información distinta y
// delicada, así que no se ven entre sí (pedido del usuario, 2026-08-25). Cada tabla origen del
// módulo lleva `tipo_despacho` y toda consulta se recorta por el del usuario que está mirando.
//
// Quien NO tiene tipo (el Administrador, y cualquier rol que no sea Despacho) ve TODO: es el que
// supervisa y necesita las dos operaciones a la vista.
//
// El valor sale de la sesión y no de un parámetro: si hubiera que pasarlo por argumento en cada
// llamada, alcanzaría con olvidarlo en un solo lugar para filtrar de más o —peor— de menos.
//
// POR QUÉ ESTÁ EN SU PROPIO ARCHIVO
// Estas tres funciones vivían dentro de model_despacho.php. Cuando se agregó el chatbot, sus
// herramientas de despacho (consultar_programacion, consultar_pedidos_corte, consultar_picking,
// buscar_clientes_despacho, resumen_despacho) consultaban las mismas tablas SIN el recorte,
// porque cargar el modelo entero de 2.800 líneas para tres funciones no tenía sentido — y así
// el chatbot terminó siendo una puerta trasera a los datos del otro tipo de despacho. Sacarlas
// acá deja una sola definición que puede cargar cualquiera por dos líneas.

function tipoDespachoActual() {
    $tipo = $_SESSION['tipo_despacho'] ?? null;
    return in_array($tipo, ['Nacionales', 'Locales'], true) ? $tipo : null;
}

// Fragmento SQL para recortar una consulta. Devuelve '' para quien ve todo, así la consulta queda
// igual que antes y no hay que armar dos variantes.
//   $alias   → alias de la tabla en la consulta ('c', 'f', ...) o '' si no tiene
//   $nombre  → nombre del parámetro, sin los dos puntos (tiene que ser único en la consulta)
function sqlTipoDespacho($alias, $nombre) {
    if (tipoDespachoActual() === null) { return ''; }
    $prefijo = $alias !== '' ? $alias . '.' : '';
    return " AND {$prefijo}tipo_despacho = :{$nombre}";
}

// Los binds que acompañan a sqlTipoDespacho(). Vacío para quien ve todo.
function paramsTipoDespacho($nombre) {
    $tipo = tipoDespachoActual();
    return $tipo === null ? [] : [':' . $nombre => $tipo];
}

// El valor a guardar al crear una fila. NULL para quien no tiene tipo: no es de ninguno de los dos
// y solo lo verá quien ve todo, que es exactamente lo que corresponde.
function tipoDespachoParaGuardar() {
    return tipoDespachoActual();
}
