<?php
// modules/inicio/layout/estilos.php
// Las hojas de estilo de la aplicación, en UN solo lugar.
//
// Se incluye dentro del <head> de cada vista, con un include normal de
// ROOT_PATH . '/modules/inicio/layout/estilos.php' entre etiquetas PHP.
//
// (El ejemplo va escrito así, en prosa, a propósito: una etiqueta de cierre de PHP dentro de un
// comentario // sigue cerrando el bloque igual, y a partir de ahí el resto del archivo se
// imprimiría como texto plano en la página en vez de ejecutarse. Pasó al escribir este archivo.)
//
// POR QUÉ EXISTE
// Antes había un único assets/css/style.css de 5.581 líneas y 147 KB, y las 27 vistas repetían
// la misma línea de <link> con su ?v= de cache-busting. Dos problemas concretos:
//
//   · Encontrar una regla ahí adentro era buscar en un pajar, y las reglas repetidas se
//     acumulaban sin que nadie las viera. Hay tres bloques .modal-overlay compitiendo entre sí,
//     y el que gana trae opacity:0 — de ahí la regla de abrir los modales SIEMPRE con .active
//     y nunca con style.display.
//   · Cualquier cambio en cómo se cargan los estilos (agregar una hoja, tocar el cache-busting)
//     había que hacerlo 27 veces.
//
// EL ORDEN DE ESTA LISTA ES LA CASCADA. No es alfabético ni decorativo.
// Los archivos de assets/css/partes/ son el style.css viejo cortado en pedazos, en su orden
// original y sin cambiarle un byte: concatenarlos en este orden devuelve exactamente el archivo
// que había antes. Si se reordena la lista, reglas que hoy pierden pasan a ganar y la interfaz
// cambia en lugares que nadie está mirando.
//
// PARA AGREGAR ESTILOS NUEVOS: crear un archivo con el número siguiente y agregarlo AL FINAL de
// la lista. Nunca insertarlo en el medio salvo que se sepa exactamente a qué le tiene que ganar.

$hojasDeEstiloApp = [
    '01-base.css',                 // reseteo, selección de rol, formulario de login
    '02-inicio-y-marca.css',       // paneles de bienvenida, fotos de marca, portafolio
    '03-perfil.css',
    '04-crud-y-tablas.css',        // contenedor del CRUD, buscador, tablas, botones de acción
    '05-modales.css',              // overlay genérico, modal de rendimiento, scrollbar, responsive
    '06-trazabilidad.css',
    '07-posiciones.css',
    '08-productos.css',
    '09-tienda.css',
    '10-inventario.css',
    '11-notificaciones.css',       // incluye la campana flotante
    '12-rendimiento.css',
    '13-conciliador-y-rotulo.css',
    '14-despacho.css',             // el módulo más grande: 48 KB de los 147
    '15-chatbot.css',
    '16-citas.css',              // agenda interna y pantalla pública de agendamiento
];

foreach ($hojasDeEstiloApp as $hoja) {
    // El ?v= con la fecha de modificación es obligatorio: sin él, el navegador sigue sirviendo
    // la versión vieja después de actualizar el archivo y el cambio "no aparece" aunque ya esté
    // desplegado. Es un tropiezo que en este proyecto ya se repitió cuatro veces.
    echo '    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/partes/' . $hoja
       . '?v=' . assetVersion(ROOT_PATH . '/assets/css/partes/' . $hoja) . '">' . "\n";
}
