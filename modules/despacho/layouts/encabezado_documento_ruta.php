<?php
// modules/despacho/layouts/encabezado_documento_ruta.php
// Encabezado de los papeles de ruta que se imprimen (RUTERO y PLANILLA), calcado de las hojas
// que hoy salen del Excel: la píldora verde de la marca con el nombre del documento en blanco
// sobre la banda, el logo en el hueco de la derecha y el hueco de la izquierda vacío.
//
// Es la MISMA imagen del encabezado del Formato P (assets/img/despacho_banner.png, 2217x188).
// Sus dos recortes son transparentes y están en posiciones fijas de la imagen —izquierdo del
// 0.86% al 13.35% del ancho, derecho del 69.73% al 99.01%, los dos entre el 15.96% y el 82.98%
// del alto—, así que el título y el logo se ubican en PORCENTAJES y no en píxeles: la píldora se
// estira al ancho de la hoja y todo la sigue, imprima donde imprima.
//
// Solo se ve al imprimir (ver .doc-ruta-encabezado en style.css). En pantalla la pestaña ya tiene
// su título y sus filtros; repetir la marca ahí sería ruido.
//
// Espera del archivo que lo incluye:
//   $tituloDocumento -> el nombre que va sobre la banda verde
//   $placaDocumento  -> la placa del vehículo, para la fila de abajo
$tituloDocumento = $tituloDocumento ?? '';
$placaDocumento  = $placaDocumento  ?? '';
?>
<div class="doc-ruta-encabezado">
    <img class="doc-ruta-banner" src="<?php echo BASE_URL; ?>/assets/img/despacho_banner.png" alt="">
    <div class="doc-ruta-titulo"><?php echo htmlspecialchars($tituloDocumento); ?></div>
    <img class="doc-ruta-logo" src="<?php echo BASE_URL; ?>/assets/img/nutrium_wordmark.png" alt="Nutrium">
</div>

<table class="doc-ruta-datos">
    <tr>
        <th>Placa</th>
        <td><?php echo htmlspecialchars($placaDocumento); ?></td>
    </tr>
</table>
