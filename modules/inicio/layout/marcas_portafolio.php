<?php
// modules/inicio/layout/marcas_portafolio.php
// Galería del portafolio de marcas, para el panel de bienvenida.
//
// No es solo decoración: cada tarjeta cruza con `catalogo_sku.marca` y muestra cuántos SKU hay
// cargados de esa marca. Así el panel —que antes era una caja blanca con el nombre del usuario y
// nada más— dice de un vistazo qué tan completo está el catálogo.
//
// Requiere $pdo en scope.

require_once __DIR__ . '/../../catalogo_sku/model_catalogo_sku.php';
// La lista de marcas se comparte con la portada de selección de perfil, que muestra las mismas
// imágenes sin los conteos. Ver marcas_lista.php.
require_once __DIR__ . '/marcas_lista.php';

$conteoPorMarca = conteoSkuPorMarca($pdo);
$marcasPortafolio = marcasDelPortafolio();
?>
<section class="portafolio-marcas">

    <header class="portafolio-header">
        <img src="<?php echo BASE_URL; ?>/assets/img/marcas/nutrium_stand.jpg"
             alt="Exhibición de marcas Nutrium" class="portafolio-stand">
        <div>
            <h2>Portafolio de marcas</h2>
            <p>Las líneas que se mueven en la bodega, con lo que hay cargado hoy en el catálogo.</p>
        </div>
    </header>

    <div class="portafolio-grid">
        <?php foreach ($marcasPortafolio as $m): ?>
            <?php
                // null = línea de una marca ya contada más arriba; false = la marca no tiene
                // ningún SKU cargado. Son dos cosas distintas y se muestran distinto.
                $total = $m['marca'] === null ? null : ($conteoPorMarca[$m['marca']] ?? 0);
            ?>
            <figure class="portafolio-item">
                <img src="<?php echo BASE_URL; ?>/assets/img/marcas/<?php echo htmlspecialchars($m['img']); ?>"
                     alt="<?php echo htmlspecialchars($m['etiqueta']); ?>" loading="lazy">
                <figcaption>
                    <span class="portafolio-nombre"><?php echo htmlspecialchars($m['etiqueta']); ?></span>
                    <?php if ($total === null): ?>
                        <span class="portafolio-sku portafolio-sku-linea">Línea de Bary</span>
                    <?php elseif ($total > 0): ?>
                        <span class="portafolio-sku"><?php echo number_format($total, 0); ?> SKU</span>
                    <?php else: ?>
                        <span class="portafolio-sku portafolio-sku-vacio">Sin SKU cargados</span>
                    <?php endif; ?>
                </figcaption>
            </figure>
        <?php endforeach; ?>
    </div>

</section>
