// modules/citas/layout/scripts_cita_publica.js
// Pantalla pública de agendamiento: pinta las franjas libres del día elegido.
//
// Le pregunta al servidor cuáles siguen libres en vez de calcularlo acá: entre que alguien abre
// la pantalla y elige la hora pueden pasar minutos, y en ese rato otro proveedor puede haber
// tomado la franja. Igual, la palabra final la tiene el servidor al guardar — esto es para que
// la persona no pierda el tiempo eligiendo algo ya ocupado.

(function () {
    const campoFecha = document.getElementById('fecha');
    const campoHora = document.getElementById('hora');
    const contenedor = document.getElementById('franjas-disponibles');
    const formulario = document.getElementById('formulario-cita');
    if (!campoFecha || !contenedor) return;

    function mensaje(texto) {
        contenedor.innerHTML = '<p class="cita-franjas-vacio">' + texto + '</p>';
    }

    function pintarFranjas(datos) {
        if (!datos.habil) {
            mensaje('Ese día no se atiende. Se recibe de lunes a sábado.');
            campoHora.value = '';
            return;
        }

        const disponibles = datos.franjas.filter(f => !f.ocupada && !f.vencida);
        if (disponibles.length === 0) {
            mensaje('No quedan horas libres ese día. Prueba con otra fecha.');
            campoHora.value = '';
            return;
        }

        contenedor.innerHTML = datos.franjas.map(function (f) {
            const libre = !f.ocupada && !f.vencida;
            // Las ocupadas y las que ya pasaron se muestran igual, apagadas: ver que las 8 y las
            // 9 están tomadas explica por qué hay que elegir las 10 mejor que hacerlas desaparecer.
            const clases = ['cita-franja'];
            if (!libre) clases.push('cita-franja-ocupada');
            if (f.hora === campoHora.value && libre) clases.push('cita-franja-elegida');

            return '<button type="button" class="' + clases.join(' ') + '"'
                 + (libre ? '' : ' disabled')
                 + ' data-hora="' + f.hora + '">'
                 + f.etiqueta
                 + (f.ocupada ? '<small>ocupada</small>' : (f.vencida ? '<small>ya pasó</small>' : ''))
                 + '</button>';
        }).join('');

        // Si la hora que estaba elegida ya no está disponible (alguien la tomó mientras tanto),
        // se suelta para que no se mande una franja ocupada.
        if (campoHora.value && !disponibles.some(f => f.hora === campoHora.value)) {
            campoHora.value = '';
        }
    }

    function cargarFranjas(fecha) {
        if (!fecha) { mensaje('Elige primero una fecha.'); return; }
        mensaje('Buscando horas libres…');

        fetch(`${BASE_URL}/public/agendar_cita.php?accion=franjas&fecha=${encodeURIComponent(fecha)}`)
            .then(r => r.json())
            .then(datos => {
                if (datos.error) { mensaje('No se pudieron cargar las horas.'); return; }
                pintarFranjas(datos);
            })
            .catch(() => mensaje('No se pudieron cargar las horas. Revisa tu conexión.'));
    }

    contenedor.addEventListener('click', function (evento) {
        const boton = evento.target.closest('.cita-franja:not([disabled])');
        if (!boton) return;
        campoHora.value = boton.dataset.hora;
        contenedor.querySelectorAll('.cita-franja').forEach(b => b.classList.remove('cita-franja-elegida'));
        boton.classList.add('cita-franja-elegida');
    });

    campoFecha.addEventListener('change', function () {
        campoHora.value = '';
        cargarFranjas(campoFecha.value);
    });

    // Aviso temprano: el campo de la hora está oculto, así que el navegador no puede señalarlo
    // como haría con un campo vacío normal.
    formulario?.addEventListener('submit', function (evento) {
        if (!campoHora.value) {
            evento.preventDefault();
            mensaje('Elige una hora para continuar.');
            contenedor.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    });

    // Al volver de un error del servidor, la fecha ya viene puesta: se recuperan sus franjas y
    // la hora que la persona había elegido.
    if (campoFecha.value) {
        campoHora.value = HORA_ELEGIDA || '';
        cargarFranjas(campoFecha.value);
    }
})();
