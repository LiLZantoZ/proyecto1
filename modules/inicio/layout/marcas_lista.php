<?php
// modules/inicio/layout/marcas_lista.php
// El portafolio de marcas, en un solo lugar.
//
// Lo usan dos pantallas que muestran lo mismo con distinto detalle:
//   · el panel de bienvenida (marcas_portafolio.php), con el nombre y cuántos SKU hay cargados
//   · la portada de selección de perfil (public/login.php), solo las imágenes
//
// Vive acá y no dentro de una de las dos para que agregar o quitar una marca sea tocar un solo
// archivo. Con la lista duplicada, la portada terminaría mostrando marcas que el panel ya no
// tiene —o al revés— y nadie se daría cuenta hasta verlas una al lado de la otra.
//
// La clave 'marca' es el valor tal como aparece en catalogo_sku.marca, para poder cruzar el
// conteo de SKU. null significa que es otra LÍNEA de una marca ya contada más arriba.
function marcasDelPortafolio(): array {
    return [
        // Bary aparece cuatro veces porque son cuatro LÍNEAS de producto y la empresa las
        // presenta por separado. El catálogo no las distingue: las 429 filas dicen 'BARY' a
        // secas, así que el contador va SOLO en la primera —null en las otras tres— en vez de
        // repetir el mismo 429 cuatro veces, que parecería un error de cálculo.
        ['img' => 'bary_salsas.jpg',     'etiqueta' => 'Bary Salsas',       'marca' => 'BARY'],
        ['img' => 'bary_snacks.jpg',     'etiqueta' => 'Bary Snacks',       'marca' => null],
        ['img' => 'bary_atun.jpg',       'etiqueta' => 'Bary Atún',         'marca' => null],
        ['img' => 'bary_salchichas.jpg', 'etiqueta' => 'Bary Salchichas',   'marca' => null],
        ['img' => 'dona_guayaba.jpg',    'etiqueta' => 'Doña Guayaba',      'marca' => 'DOÑA GUAYABA'],
        ['img' => 'hatsu.jpg',           'etiqueta' => 'Hatsu Coffee',      'marca' => 'HATSU'],
        ['img' => 'tostao.jpg',          'etiqueta' => "Tostao'",           'marca' => 'TOSTAO'],
        ['img' => 'nature_baby.jpg',     'etiqueta' => 'Nature Baby',       'marca' => 'NATURE BABY'],
        ['img' => 'monterojo.png',       'etiqueta' => 'Monterojo Gourmet', 'marca' => 'MONTEROJO'],
    ];
}
