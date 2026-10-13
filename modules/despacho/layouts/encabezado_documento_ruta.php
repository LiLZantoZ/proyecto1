<?php
// modules/despacho/layouts/encabezado_documento_ruta.php
// Encabezado de marca de los papeles de ruta, calcado de las hojas que salen del Excel: la
// píldora verde con el nombre del documento en blanco sobre la banda, el logo en el hueco de la
// derecha y el hueco de la izquierda vacío.
//
// SE INCLUYE DENTRO DEL <thead> DE LA TABLA, y emite filas, no un bloque suelto. Esa es la razón
// de que esté así y no como un <div> antes de la tabla, que es como estaba:
//
// Lo único que un navegador repite solo en CADA hoja impresa son las filas del <thead>. Un
// encabezado puesto antes de la tabla sale una vez y se acabó, así que la Trazabilidad —que son
// veinte hojas— salía identificada en la primera y anónima en las otras diecinueve. Si esas
// hojas se separan sobre un escritorio, y se separan, no hay forma de saber de qué documento son
// ni de qué empresa.
//
// La imagen es la MISMA del encabezado del Formato P (assets/img/despacho_banner.png, 2217x188).
// Sus dos recortes son transparentes y están en posiciones fijas —izquierdo del 0.86% al 13.35%
// del ancho, derecho del 69.73% al 99.01%, los dos entre el 15.96% y el 82.98% del alto—, así que
// el título y el logo se ubican en PORCENTAJES y no en píxeles: la píldora se estira al ancho de
// la hoja y todo la sigue, imprima donde imprima.
//
// Solo se ve al imprimir (ver .doc-ruta-fila-* en 14-despacho.css). En pantalla la pestaña ya
// tiene su título y sus filtros; repetir la marca ahí sería ruido.
//
// Espera del archivo que lo incluye:
//   $tituloDocumento -> el nombre que va sobre la banda verde
//   $placaDocumento  -> la placa del vehículo, cuando el documento es de UNO solo
//   $datosDocumento  -> alternativa a $placaDocumento: pares rótulo => valor. Hace falta porque
//                       Prioridades y Trazabilidad no son de un vehículo sino del día entero, y
//                       poner "Placa" con la celda vacía en el papel hace dudar de si el dato se
//                       perdió.
//
// El colspan es deliberadamente más grande que cualquier tabla: el navegador lo recorta al número
// real de columnas. Con el número exacto escrito a mano, agregar una columna rompería el ancho de
// la banda en silencio, y nadie lo vería hasta tener la hoja impresa en la mano.
$tituloDocumento = $tituloDocumento ?? '';
$datosDocumento  = $datosDocumento  ?? [];

if (empty($datosDocumento) && !empty($placaDocumento)) {
    $datosDocumento = ['Placa' => $placaDocumento];
}
?>
<tr class="doc-ruta-fila-marca">
    <th colspan="99">
        <div class="doc-ruta-encabezado">
            <img class="doc-ruta-banner" src="<?php echo BASE_URL; ?>/assets/img/despacho_banner.png" alt="">
            <div class="doc-ruta-titulo"><?php echo htmlspecialchars($tituloDocumento); ?></div>
            <img class="doc-ruta-logo" src="<?php echo BASE_URL; ?>/assets/img/nutrium_wordmark.png" alt="Nutrium">
        </div>
    </th>
</tr>

<?php if (!empty($datosDocumento)): ?>
    <tr class="doc-ruta-fila-datos">
        <th colspan="99">
            <?php foreach ($datosDocumento as $rotulo => $valor): ?>
                <span class="doc-ruta-dato">
                    <span class="doc-ruta-dato-rotulo"><?php echo htmlspecialchars($rotulo); ?></span>
                    <span class="doc-ruta-dato-valor"><?php echo htmlspecialchars($valor); ?></span>
                </span>
            <?php endforeach; ?>
        </th>
    </tr>
<?php endif; ?>

<?php
// Se limpian para que una segunda tabla en la misma pantalla no herede el título de la primera.
// Hoy cada pestaña trae una sola, pero heredar el encabezado equivocado sería un error silencioso:
// la hoja se imprime igual, solo que diciendo otra cosa.
$tituloDocumento = '';
$placaDocumento  = '';
$datosDocumento  = [];
?>
