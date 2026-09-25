{{--
    recursos/vistas/citas/consulta-estado.blade.php

    El puente a public/estado_cita.php. Sale SIEMPRE en la pantalla de agendar, tanto en el
    formulario como en la confirmación: quien ya agendó y vuelve a entrar para saber en qué quedó
    su cita llega justamente acá, y si el enlace estuviera solo en una de las dos vistas tendría
    que adivinar dónde buscar.

    Recibe:
      $baseUrl — la raíz del sitio.
      $codigo  — opcional. Cuando se acaba de agendar ya sabemos cuál es, así que se manda en la
                 URL y la consulta sale resuelta de una: no hay que copiarlo a mano.
--}}
<p class="cita-consulta-enlace">
    <i class="fa-regular fa-circle-question"></i>
    ¿Ya agendaste y quieres saber si te la confirmaron?
</p>

<a href="{{ $baseUrl }}/public/estado_cita.php{{ !empty($codigo) ? '?codigo=' . urlencode($codigo) : '' }}"
   class="cita-boton cita-boton-estado">
    <i class="fa-solid fa-magnifying-glass"></i> Consulta con tu código
</a>
