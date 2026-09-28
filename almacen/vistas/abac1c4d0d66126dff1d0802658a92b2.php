
<p class="cita-consulta-enlace">
    <i class="fa-regular fa-circle-question"></i>
    ¿Ya agendaste y quieres saber si te la confirmaron?
</p>

<a href="<?php echo e($baseUrl); ?>/public/estado_cita.php<?php echo e(!empty($codigo) ? '?codigo=' . urlencode($codigo) : ''); ?>"
   class="cita-boton cita-boton-estado">
    <i class="fa-solid fa-magnifying-glass"></i> Consulta con tu código
</a>
<?php /**PATH C:\xampp\htdocs\proyecto_bogeda\recursos\vistas/citas/consulta-estado.blade.php ENDPATH**/ ?>