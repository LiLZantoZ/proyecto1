peligro: <?php echo e($peligro); ?>

<?php if($n > 1): ?>hay <?php echo e($n); ?> cosas@else hay una <?php endif; ?>
<?php $__currentLoopData = $xs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $x): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>[<?php echo e($x); ?>]<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php /**PATH C:\xampp\htdocs\proyecto_bogeda\recursos\vistas/_prueba.blade.php ENDPATH**/ ?>