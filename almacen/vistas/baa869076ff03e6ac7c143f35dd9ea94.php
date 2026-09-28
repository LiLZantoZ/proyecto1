
<section class="traza-archivo">
    <h3 class="traza-archivo-titulo">
        <i class="fa-solid fa-box-archive"></i> Meses guardados
    </h3>
    <p class="traza-archivo-ayuda">
        Apenas termina un mes, el servidor genera solo su Excel y lo deja acá listo para bajar.
        Las acciones no se borran de la pantalla: se pueden seguir buscando desde el filtro de arriba.
    </p>

    <?php if(empty($archivos) && empty($pendientes)): ?>
        <p class="traza-archivo-vacio">
            Todavía no cerró ningún mes, así que no hay nada guardado. El primer archivo aparece cuando termine el mes en curso.
        </p>
    <?php else: ?>
        <div class="traza-archivo-lista">
            <?php $__currentLoopData = $archivos; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $archivo): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="traza-archivo-mes">
                    <i class="fa-solid fa-file-excel"></i>
                    <span class="traza-archivo-mes-datos">
                        <span class="traza-archivo-mes-nombre"><?php echo e($archivo['etiqueta']); ?></span>
                        <span class="traza-archivo-mes-detalle"><?php echo e($archivo['peso']); ?> &middot; guardado el <?php echo e($archivo['generado']); ?></span>
                    </span>
                    <a class="traza-archivo-bajar"
                       title="Descargar <?php echo e($archivo['etiqueta']); ?>"
                       href="<?php echo e($baseUrl); ?>/modules/trazabilidad/controller_trazabilidad.php?accion=descargar_archivo_mes&mes=<?php echo e(urlencode($archivo['mes'])); ?>">
                        <i class="fa-solid fa-download"></i>
                    </a>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

            <?php $__currentLoopData = $pendientes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pendiente): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <form class="traza-archivo-mes pendiente" method="POST"
                      action="<?php echo e($baseUrl); ?>/modules/trazabilidad/controller_trazabilidad.php?accion=archivar_mes">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="mes" value="<?php echo e($pendiente['mes']); ?>">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span class="traza-archivo-mes-datos">
                        <span class="traza-archivo-mes-nombre"><?php echo e($pendiente['etiqueta']); ?></span>
                        <span class="traza-archivo-mes-detalle"><?php echo e(number_format($pendiente['total'])); ?> acciones, sin archivar</span>
                    </span>
                    <button type="submit">Archivar</button>
                </form>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
</section>
<?php /**PATH C:\xampp\htdocs\proyecto_bogeda\recursos\vistas/trazabilidad/meses-guardados.blade.php ENDPATH**/ ?>