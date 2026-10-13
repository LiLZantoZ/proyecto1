<?php
// modules/despacho/layouts/encabezado_documento_ruta.php
// Encabezado de los papeles de ruta que se imprimen, calcado de las hojas que hoy salen del
// Excel: la píldora verde de la marca con el nombre del documento en blanco sobre la banda, el
// logo en el hueco de la derecha y el hueco de la izquierda vacío.
//
// Lo usan las CINCO pestañas de Documentos de Ruta. Antes solo lo tenían Rutero y Planilla, así
// que el Informe y la Trazabilidad salían de la impresora sin decir de qué empresa eran ni qué
// documento eran — una tabla suelta en una hoja en blanco.
//
// Es la MISMA imagen del encabezado del Formato P (assets/img/despacho_banner.png, 2217x188).
// Sus dos recortes son transparentes y están en posiciones fijas de la imagen —izquierdo del
// 0.86% al 13.35% del ancho, derecho del 69.73% al 99.01%, los dos entre el 15.96% y el 82.98%
// del alto—, así que el título y el logo se ubican en PORCENTAJES y no en píxeles: la píldora se
// estira al ancho de la hoja y todo la sigue, imprima donde imprima.
//
// Solo se ve al imprimir (ver .doc-ruta-encabezado en 14-despacho.css). En pantalla la pestaña ya
// tiene su título y sus filtros; repetir la marca ahí sería ruido.
//
// Espera del archivo que lo incluye:
//   $tituloDocumento -> el nombre que va sobre la banda verde
//   $placaDocumento  -> la placa del vehículo, cuando el documento es de UNO solo
//   $datosDocumento  -> alternativa a $placaDocumento: pares rótulo => valor para la fila de
//                       abajo. Hace falta porque Prioridades y Trazabilidad no son de un vehículo
//                       —son del día entero— y poner "Placa: (vacío)" en el papel sería peor que
//                       no poner nada.
//
// Sin ninguno de los dos no se dibuja la fila de datos: una tabla con una celda vacía en el papel
// hace dudar de si el dato se perdió.
$tituloDocumento = $tituloDocumento ?? '';
$datosDocumento  = $datosDocumento  ?? [];

if (empty($datosDocumento) && !empty($placaDocumento)) {
    $datosDocumento = ['Placa' => $placaDocumento];
}
?>
<div class="doc-ruta-encabezado">
    <img class="doc-ruta-banner" src="<?php echo BASE_URL; ?>/assets/img/despacho_banner.png" alt="">
    <div class="doc-ruta-titulo"><?php echo htmlspecialchars($tituloDocumento); ?></div>
    <img class="doc-ruta-logo" src="<?php echo BASE_URL; ?>/assets/img/nutrium_wordmark.png" alt="Nutrium">
</div>

<?php if (!empty($datosDocumento)): ?>
    <table class="doc-ruta-datos">
        <tr>
            <?php foreach ($datosDocumento as $rotulo => $valor): ?>
                <th><?php echo htmlspecialchars($rotulo); ?></th>
                <td><?php echo htmlspecialchars($valor); ?></td>
            <?php endforeach; ?>
        </tr>
    </table>
<?php endif; ?>

<?php
// Se limpian para que la siguiente pestaña que incluya este archivo no herede el título ni los
// datos de la anterior. Hoy se incluye una sola vez por carga, pero el día que dos pestañas
// salgan en la misma hoja, heredar el encabezado equivocado sería un error silencioso: la hoja
// se imprime igual, solo que diciendo otra cosa.
$tituloDocumento = '';
$placaDocumento  = '';
$datosDocumento  = [];
?>
