// modules/citas/layout/scripts_citas.js
// Calendario semanal de citas. Hace tres cosas, y ninguna es dibujar citas:
//
//   1. Abre el detalle de una cita al tocar su bloque.
//   2. Dibuja la línea de la hora actual sobre la columna de hoy.
//   3. Avisa si la semana cambió en el servidor.
//
// Las citas las pinta PHP. Si el JavaScript también supiera pintarlas, el marcado viviría en
// dos lugares y con el tiempo se irían separando sin que nadie lo note.

(function () {

    // -----------------------------------------------------------------------------
    // 1. Detalle de una cita
    // -----------------------------------------------------------------------------
    const modal = document.getElementById('citas-modal');

    function texto(id, valor) {
        const el = document.getElementById(id);
        if (el) el.textContent = valor;
    }

    // La fila entera (etiqueta y valor) se esconde cuando el dato no existe: una ficha con
    // "Placa: —" ocupa lugar para no decir nada.
    function filaOpcional(id, valor) {
        const dd = document.getElementById(id);
        if (!dd) return;
        const dt = dd.previousElementSibling;
        const hay = valor !== null && valor !== undefined && String(valor).trim() !== '';
        dd.textContent = hay ? valor : '';
        dd.hidden = !hay;
        if (dt) dt.hidden = !hay;
    }

    function abrirDetalle(datos) {
        if (!modal) return;

        texto('citas-modal-empresa', datos.empresa);
        texto('citas-modal-cuando', datos.fecha + ' · ' + datos.hora);
        texto('citas-modal-tipo', datos.tipo);
        texto('citas-modal-producto', datos.producto);
        texto('citas-modal-contacto', datos.nombre + ' · ' + datos.telefono);
        texto('citas-modal-codigo', datos.codigo);
        filaOpcional('citas-modal-placa', datos.placa);

        const estado = document.getElementById('citas-modal-estado');
        if (estado) {
            estado.textContent = datos.estado;
            estado.className = 'citas-etiqueta-estado citas-estado-' + datos.estado.toLowerCase();
        }

        const observaciones = document.getElementById('citas-modal-observaciones');
        if (observaciones) {
            observaciones.textContent = datos.observaciones || '';
            observaciones.hidden = !datos.observaciones;
        }

        const gestion = document.getElementById('citas-modal-gestion');
        if (gestion) {
            const hayGestion = datos.estado !== 'Pendiente' && datos.gestion;
            gestion.textContent = hayGestion
                ? datos.estado + ' por ' + datos.gestion + (datos.motivo ? ' · ' + datos.motivo : '')
                : '';
            gestion.hidden = !hayGestion;
        }

        // Confirmar y rechazar solo tienen sentido mientras está pendiente
        const acciones = document.getElementById('citas-modal-acciones');
        if (acciones) {
            acciones.hidden = datos.estado !== 'Pendiente';
            const confirmar = document.getElementById('citas-confirmar-id');
            const rechazar = document.getElementById('citas-rechazar-id');
            if (confirmar) confirmar.value = datos.id;
            if (rechazar) rechazar.value = datos.id;
        }

        modal.hidden = false;
        // En el siguiente cuadro, para que la transición de entrada tenga desde dónde salir
        requestAnimationFrame(function () { modal.classList.add('activo'); });
    }

    function cerrarDetalle() {
        if (!modal) return;
        modal.classList.remove('activo');
        modal.hidden = true;
    }

    document.addEventListener('click', function (evento) {
        const bloque = evento.target.closest('.citas-bloque');
        if (bloque) {
            try {
                abrirDetalle(JSON.parse(bloque.dataset.cita));
            } catch (e) {
                // Si esto falla, tocar la cita no abre nada y no hay forma de saber por qué.
                avisarFalloDeOperacion('No se pudo leer la cita del bloque:', e);
            }
            return;
        }
        if (evento.target.closest('[data-cerrar]')) {
            cerrarDetalle();
        }
    });

    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') cerrarDetalle();
    });

    // Si se llegó buscando un código, PHP dejó la cita acá y la ficha se abre sola. Quien buscó
    // quiere ver esa cita, no volver a encontrarla en la cuadrícula — y si está tapada por otra
    // que tomó su franja, esta es la única forma de verla.
    const buscada = document.getElementById('citas-buscada');
    if (buscada && buscada.dataset.cita) {
        try {
            abrirDetalle(JSON.parse(buscada.dataset.cita));
        } catch (e) {
            avisarFalloDeOperacion('No se pudo leer la cita buscada:', e);
        }
    }

    // -----------------------------------------------------------------------------
    // 1b. Las listas de la leyenda
    // -----------------------------------------------------------------------------
    // Abrir y cerrar lo hace <details> solo; acá se agregan dos cosas.
    //
    // Una: solo queda abierta una lista a la vez. La columna es angosta y tres listas abiertas
    // empujan el resto fuera de la pantalla.
    //
    // Dos: se recuerda cuál estaba abierta. Tocar un código recarga la página —es un enlace a
    // ?codigo=...— y sin esto la lista se cerraría en cada salto, justo cuando se está
    // recorriendo una por una.
    const grupos = Array.prototype.slice.call(document.querySelectorAll('.citas-leyenda-grupo'));

    function recordarAbierta(valor) {
        try {
            if (valor === null) sessionStorage.removeItem('citas-leyenda-abierta');
            else sessionStorage.setItem('citas-leyenda-abierta', valor);
        } catch (e) { /* Sin almacenamiento la leyenda funciona igual; solo no se acuerda. */ }
    }

    function leerAbierta() {
        try {
            return sessionStorage.getItem('citas-leyenda-abierta');
        } catch (e) {
            return null;
        }
    }

    const abiertaAlCargar = leerAbierta();

    grupos.forEach(function (grupo) {
        if (grupo.dataset.estado === abiertaAlCargar) grupo.open = true;

        grupo.addEventListener('toggle', function () {
            if (grupo.open) {
                // Primero se guarda y después se cierran las otras: al cerrarlas disparan su
                // propio toggle, y si leyeran un valor viejo borrarían el que se acaba de poner.
                recordarAbierta(grupo.dataset.estado);
                grupos.forEach(function (otro) { if (otro !== grupo) otro.open = false; });
            } else if (leerAbierta() === grupo.dataset.estado) {
                recordarAbierta(null);
            }
        });
    });

    // -----------------------------------------------------------------------------
    // 2. Línea de la hora actual
    // -----------------------------------------------------------------------------
    // Solo se dibuja si HOY está dentro de la semana que se está mirando y la hora cae dentro
    // de la jornada: fuera de eso, una línea pegada al borde de arriba o de abajo confunde más
    // de lo que informa.
    function ubicarLineaDeAhora() {
        const linea = document.getElementById('citas-linea-ahora');
        const rejilla = document.getElementById('citas-rejilla');
        if (!linea || !rejilla) return;

        const ahora = new Date();
        const hoy = ahora.getFullYear() + '-'
            + String(ahora.getMonth() + 1).padStart(2, '0') + '-'
            + String(ahora.getDate()).padStart(2, '0');

        // El 'T00:00:00' no es decorativo: sin él, new Date('AAAA-MM-DD') se interpreta como
        // medianoche UTC y en Colombia retrocede al día anterior.
        const lunes = new Date(CITAS_LUNES + 'T00:00:00');
        const domingo = new Date(lunes);
        domingo.setDate(domingo.getDate() + 6);
        const hoyFecha = new Date(hoy + 'T00:00:00');

        const dentroDeLaSemana = hoyFecha >= lunes && hoyFecha <= domingo;
        const horaDecimal = ahora.getHours() + ahora.getMinutes() / 60;
        const dentroDeLaJornada = horaDecimal >= CITAS_HORA_INICIO && horaDecimal <= CITAS_HORA_FIN;

        if (!dentroDeLaSemana || !dentroDeLaJornada) {
            linea.hidden = true;
            return;
        }

        // La primera fila de la rejilla es la cabecera de los días; las filas de hora vienen
        // después. Se mide una celda real en vez de asumir su alto, que lo decide el CSS.
        const celda = rejilla.querySelector('.citas-celda');
        const cabecera = rejilla.querySelector('.citas-cabecera-dia');
        if (!celda || !cabecera) return;

        const altoFila = celda.getBoundingClientRect().height;
        const altoCabecera = cabecera.getBoundingClientRect().height;
        const desplazamiento = (horaDecimal - CITAS_HORA_INICIO) * altoFila;

        linea.style.top = (altoCabecera + desplazamiento) + 'px';
        linea.hidden = false;
    }

    ubicarLineaDeAhora();
    setInterval(ubicarLineaDeAhora, 60 * 1000);
    window.addEventListener('resize', ubicarLineaDeAhora);

    // -----------------------------------------------------------------------------
    // 3. Aviso de cambios en la semana
    // -----------------------------------------------------------------------------
    // Esta pantalla queda abierta todo el día en el puesto de quien recibe los camiones, así que
    // tiene que enterarse de las citas nuevas. No recarga sola a propósito: alguien puede estar
    // escribiendo el motivo de un rechazo y una recarga automática se lo borraría.
    const aviso = document.getElementById('citas-hay-cambios');
    let firmaInicial = null;

    function firmaDeLaSemana(datos) {
        return (datos.citas || [])
            .map(function (c) { return c.fecha + c.hora + c.id_cita + c.estado; })
            .join('|');
    }

    function revisarCambios() {
        if (!aviso) return;
        fetch(BASE_URL + '/modules/citas/controller_citas.php?accion=semana&fecha=' + encodeURIComponent(CITAS_LUNES))
            .then(leerJson)
            .then(function (datos) {
                const firma = firmaDeLaSemana(datos);
                if (firmaInicial === null) {
                    firmaInicial = firma;
                    return;
                }
                if (firma !== firmaInicial) aviso.hidden = false;
            })
            .catch(function () { /* Sin conexión momentánea: se reintenta en el próximo minuto */ });
    }

    revisarCambios();
    setInterval(revisarCambios, 60 * 1000);
})();
