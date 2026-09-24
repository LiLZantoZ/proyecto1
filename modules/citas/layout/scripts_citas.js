// modules/citas/layout/scripts_citas.js
// Agenda interna de citas.
//
// Lo único que hace: preguntar cada minuto si el día que se está mirando cambió en el servidor,
// y si cambió, encender un aviso con un enlace para actualizar.
//
// NO vuelve a dibujar las filas a propósito. Esta pantalla queda abierta todo el día en el
// puesto de quien recibe los camiones, así que tiene que enterarse de las citas nuevas; pero si
// el JavaScript también supiera pintar una cita, el marcado viviría en dos lugares (acá y en la
// vista PHP) y con el tiempo se irían separando sin que nadie lo note. Avisar y recargar cuesta
// una pulsación y no puede desincronizarse.
//
// Tampoco recarga sola: alguien puede estar escribiendo el motivo de un rechazo, y una recarga
// automática le borraría lo escrito.

(function () {
    const aviso = document.getElementById('citas-hay-cambios');
    if (!aviso) return;

    const SEGUNDOS = 60;
    let firmaInicial = null;

    // Resume el estado del día en un texto: si cambia, es que entró, se confirmó o se rechazó
    // alguna cita. Comparar esto evita avisar por cosas que no se ven en pantalla.
    function firmaDelDia(datos) {
        return (datos.franjas || [])
            .map(f => f.hora + ':' + (f.cita ? f.cita.id_cita + ':' + f.cita.estado : 'libre'))
            .join('|');
    }

    function revisar() {
        fetch(`${BASE_URL}/modules/citas/controller_citas.php?accion=dia&fecha=${encodeURIComponent(CITAS_FECHA)}`)
            .then(r => r.json())
            .then(datos => {
                const firma = firmaDelDia(datos);
                if (firmaInicial === null) {
                    firmaInicial = firma;
                    return;
                }
                if (firma !== firmaInicial) {
                    aviso.hidden = false;
                }
            })
            .catch(() => { /* Sin conexión momentánea: se reintenta en el próximo minuto */ });
    }

    revisar();
    setInterval(revisar, SEGUNDOS * 1000);
})();
