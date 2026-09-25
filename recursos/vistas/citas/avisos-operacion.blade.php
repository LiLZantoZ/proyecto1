{{--
    recursos/vistas/citas/avisos-operacion.blade.php

    Las dos reglas que hacen que un viaje se pierda. Viven acá, en un solo archivo, porque
    aparecen en TRES momentos distintos: antes de agendar, en la confirmación del formulario y
    al consultar el estado de una cita. Copiadas en cada pantalla, el día que cambie una regla
    se actualizarían dos y quedaría una vieja contradiciendo a las otras.

    Recibe (opcional): $titulo — para poder encabezarlas distinto según dónde se muestren.
--}}
<section class="cita-avisos" role="alert">
    <h2>
        <i class="fa-solid fa-triangle-exclamation"></i>
        {{ $titulo ?? 'Antes de venir, dos cosas importantes' }}
    </h2>

    <div class="cita-aviso">
        <i class="fa-solid fa-route"></i>
        <div>
            <strong>Primero Bello, después Nutrium.</strong>
            Si también tienes descargue pendiente en <strong>Bello</strong>, descarga allá primero
            y luego ven acá. Un vehículo que todavía trae producto para Bello no se recibe en
            Nutrium.
        </div>
    </div>

    <div class="cita-aviso">
        <i class="fa-solid fa-ban"></i>
        <div>
            <strong>El producto tiene que estar libre para descargar.</strong>
            No se recibe la carga si dentro del vehículo hay producto —u otra cosa— que estorbe
            el descargue de lo que traes para Nutrium.
        </div>
    </div>
</section>
