{{--
    recursos/vistas/trazabilidad/meses-guardados.blade.php

    PRIMER TROZO DE VISTA MIGRADO A BLADE. Es el panel "Meses guardados" de Trazabilidad, y
    sirve de plantilla para las otras 20 vistas.

    Qué cambió respecto del PHP que reemplaza:

      · {{ $x }} escapa solo. La versión anterior tenía nueve htmlspecialchars() escritos a
        mano; alcanzaba con olvidar uno para tener un XSS. Para imprimir HTML a propósito hay
        que pedirlo explícito con {!! $x !!}, así que el descuido pasa a ser una decisión.
      · @if / @foreach / @empty en vez de <?php if (...): ?> ... <?php endif; ?>, que es donde
        aparecen las etiquetas sin cerrar.
      · @empty maneja el caso "no hay nada" del mismo bucle, sin un if aparte que hay que
        acordarse de actualizar cuando cambian las condiciones.

    Recibe: $archivos, $pendientes, $baseUrl, $csrf
    El $csrf entra como dato en vez de llamar a campoCSRF() acá adentro, porque esa función
    imprime directamente y una plantilla tiene que devolver texto, no escribir en la salida.
--}}
<section class="traza-archivo">
    <h3 class="traza-archivo-titulo">
        <i class="fa-solid fa-box-archive"></i> Meses guardados
    </h3>
    <p class="traza-archivo-ayuda">
        Apenas termina un mes, el servidor genera solo su Excel y lo deja acá listo para bajar.
        Las acciones no se borran de la pantalla: se pueden seguir buscando desde el filtro de arriba.
    </p>

    @if (empty($archivos) && empty($pendientes))
        <p class="traza-archivo-vacio">
            Todavía no cerró ningún mes, así que no hay nada guardado. El primer archivo aparece cuando termine el mes en curso.
        </p>
    @else
        <div class="traza-archivo-lista">
            @foreach ($archivos as $archivo)
                <div class="traza-archivo-mes">
                    <i class="fa-solid fa-file-excel"></i>
                    <span class="traza-archivo-mes-datos">
                        <span class="traza-archivo-mes-nombre">{{ $archivo['etiqueta'] }}</span>
                        <span class="traza-archivo-mes-detalle">{{ $archivo['peso'] }} &middot; guardado el {{ $archivo['generado'] }}</span>
                    </span>
                    <a class="traza-archivo-bajar"
                       title="Descargar {{ $archivo['etiqueta'] }}"
                       href="{{ $baseUrl }}/modules/trazabilidad/controller_trazabilidad.php?accion=descargar_archivo_mes&mes={{ urlencode($archivo['mes']) }}">
                        <i class="fa-solid fa-download"></i>
                    </a>
                </div>
            @endforeach

            @foreach ($pendientes as $pendiente)
                <form class="traza-archivo-mes pendiente" method="POST"
                      action="{{ $baseUrl }}/modules/trazabilidad/controller_trazabilidad.php?accion=archivar_mes">
                    <input type="hidden" name="csrf_token" value="{{ $csrf }}">
                    <input type="hidden" name="mes" value="{{ $pendiente['mes'] }}">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span class="traza-archivo-mes-datos">
                        <span class="traza-archivo-mes-nombre">{{ $pendiente['etiqueta'] }}</span>
                        <span class="traza-archivo-mes-detalle">{{ number_format($pendiente['total']) }} acciones, sin archivar</span>
                    </span>
                    <button type="submit">Archivar</button>
                </form>
            @endforeach
        </div>
    @endif
</section>
