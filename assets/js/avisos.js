// assets/js/avisos.js
// La misma red de seguridad de config/errores.php, pero del lado del navegador.
//
// QUÉ PASABA ANTES. Los 34 fetch() de la aplicación terminaban en `.catch(error =>
// console.error(...))`. Para quien programa eso es suficiente; para quien está trabajando en la
// bodega significa que el botón simplemente no hace nada: ni avisa, ni se queda cargando, ni
// explica. Y un fetch NO falla cuando el servidor contesta 500 — `fetch` solo rechaza si no hubo
// conexión —, así que una respuesta de error del servidor seguía de largo como si fuera un dato
// bueno y reventaba más adelante, lejos de la causa.
//
// QUÉ HAY ACÁ:
//   · leerJson(respuesta)  — reemplaza a `respuesta.json()`. Revisa el estado HTTP, reconoce el
//                            aviso de error que manda el servidor y convierte cualquiera de los
//                            dos en un error con mensaje y recomendación.
//   · avisarFallo(...)     — muestra ese aviso en pantalla, con el mismo aspecto que los avisos
//                            del servidor.
//   · dos manejadores globales para lo que se escape de todo lo anterior.
//
// Se carga desde el sidebar, o sea en todas las pantallas del sistema, ANTES que los scripts de
// cada módulo.

(function () {
    'use strict';

    // ---------------------------------------------------------------------------------------
    // Mostrar el aviso
    // ---------------------------------------------------------------------------------------
    // Se arma el mismo recuadro `.mensaje-sistema` que pinta el servidor, y a propósito NO se usa
    // SweetAlert: esta función tiene que poder avisar incluso cuando la pantalla no cargó esa
    // librería, y un aviso de error que depende de que todo lo demás haya cargado bien es
    // exactamente el que falta cuando hace falta.

    var SEGUNDOS_EN_PANTALLA = 12000;
    var avisoVisible = null;

    function crearElemento(etiqueta, clase, texto) {
        var elemento = document.createElement(etiqueta);
        if (clase) elemento.className = clase;
        if (texto) elemento.textContent = texto;
        return elemento;
    }

    function avisarFallo(info) {
        var mensaje = (info && info.mensaje) || 'No se pudo completar la operación.';
        var recomendacion = (info && info.recomendacion)
            || 'Volvé a intentarlo. Si vuelve a pasar, recargá la página; si sigue igual, avisale al administrador.';
        var referencia = info && info.referencia;

        // Si ya hay un aviso puesto se reemplaza: dos cajas superpuestas no se leen, y lo último
        // que falló es lo que le importa a quien está mirando.
        if (avisoVisible) avisoVisible.remove();

        var caja = crearElemento('div', 'mensaje-sistema mensaje-error');
        caja.setAttribute('role', 'alert');

        var icono = crearElemento('i', 'fa-solid fa-circle-exclamation mensaje-sistema-icono');
        icono.setAttribute('aria-hidden', 'true');
        caja.appendChild(icono);

        var cuerpo = crearElemento('div', 'mensaje-sistema-cuerpo');
        cuerpo.appendChild(crearElemento('p', 'mensaje-sistema-texto', mensaje));
        cuerpo.appendChild(crearElemento('p', 'mensaje-sistema-recomendacion', recomendacion));
        if (referencia) {
            cuerpo.appendChild(crearElemento('p', 'mensaje-sistema-referencia', 'Código: ' + referencia));
        }
        caja.appendChild(cuerpo);

        var cerrar = crearElemento('button', 'mensaje-sistema-cerrar', '×');
        cerrar.type = 'button';
        cerrar.setAttribute('aria-label', 'Cerrar aviso');
        caja.appendChild(cerrar);

        document.body.appendChild(caja);
        avisoVisible = caja;

        var temporizador = setTimeout(quitar, SEGUNDOS_EN_PANTALLA);
        function quitar() {
            clearTimeout(temporizador);
            caja.classList.add('mensaje-sistema-saliendo');
            setTimeout(function () {
                caja.remove();
                if (avisoVisible === caja) avisoVisible = null;
            }, 250);
        }

        cerrar.addEventListener('click', quitar);
        // Con el puntero encima no se va: hay una recomendación para leer.
        caja.addEventListener('mouseenter', function () { clearTimeout(temporizador); });
        caja.addEventListener('mouseleave', function () { temporizador = setTimeout(quitar, 3000); });
    }

    // ---------------------------------------------------------------------------------------
    // Leer una respuesta del servidor
    // ---------------------------------------------------------------------------------------

    // Error con mensaje y recomendación ya resueltos, para que quien lo atrape solo tenga que
    // pasárselo a avisarFallo().
    function ErrorDeOperacion(info) {
        var error = new Error(info.mensaje);
        error.esErrorDeOperacion = true;
        error.mensaje = info.mensaje;
        error.recomendacion = info.recomendacion;
        error.referencia = info.referencia || null;
        return error;
    }

    // Reemplaza a `respuesta.json()`. Tres cosas que aquel no hacía:
    //   1. mirar el estado HTTP (fetch da por buena una respuesta 500),
    //   2. reconocer el aviso de error que manda config/errores.php (`error_app: true`),
    //   3. explicar que llegó HTML donde se esperaba JSON, en vez de un "Unexpected token <".
    function leerJson(respuesta) {
        return respuesta.text().then(function (texto) {
            var datos = null;
            try {
                datos = JSON.parse(texto);
            } catch (e) {
                // Caso real: el servidor alcanzó a escribir una parte de la respuesta y DESPUÉS se
                // cortó, así que llega `{...datos...}{"error_app":true,...}` — dos JSON pegados que
                // JSON.parse rechaza entero. Se rescata el aviso del final para no perder el código
                // de referencia, que es lo único con lo que el administrador puede buscar el caso.
                var corte = texto.lastIndexOf('{"error_app"');
                if (corte !== -1) {
                    try {
                        throw ErrorDeOperacion(JSON.parse(texto.slice(corte)));
                    } catch (rescatado) {
                        if (rescatado.esErrorDeOperacion) throw rescatado;
                    }
                }

                // Lo más común acá es que la sesión haya vencido y el servidor haya devuelto la
                // página de login en lugar de los datos.
                throw ErrorDeOperacion({
                    mensaje: respuesta.status === 200
                        ? 'El servidor contestó algo que el sistema no pudo interpretar.'
                        : 'El servidor respondió con un error (' + respuesta.status + ').',
                    recomendacion: 'Recargá la página. Si te pide iniciar sesión, es que la sesión venció '
                                 + 'por inactividad. Si no, avisale al administrador.'
                });
            }

            if (datos && datos.error_app) {
                throw ErrorDeOperacion(datos);
            }

            if (!respuesta.ok) {
                throw ErrorDeOperacion({
                    mensaje: (datos && (datos.error || datos.mensaje))
                        || 'El servidor rechazó la operación (' + respuesta.status + ').',
                    recomendacion: (datos && datos.recomendacion)
                        || 'Recargá la página y volvé a intentarlo. Si vuelve a pasar, avisale al administrador.'
                });
            }

            return datos;
        });
    }

    // Para el `.catch` de cada fetch. El primer argumento es la descripción técnica que ya estaba
    // en el console.error de antes: se conserva para quien revisa la consola, y además ahora se
    // muestra algo en pantalla.
    //
    // Si el error ya trae mensaje y recomendación (vino de leerJson) se usan esos, que son
    // precisos. Si no —una caída de red, el servidor apagado— se explica eso, que es lo que pasó.
    function avisarFalloDeOperacion(descripcion, error) {
        console.error(descripcion, error);

        if (error && error.esErrorDeOperacion) {
            avisarFallo(error);
            return;
        }

        avisarFallo({
            mensaje: 'No se pudo comunicar con el servidor.',
            recomendacion: 'Revisá que el equipo siga conectado a la red de la bodega y volvé a '
                         + 'intentarlo. Si el resto de las pantallas tampoco responde, puede que el '
                         + 'servidor esté apagado: avisale al administrador.'
        });
    }

    // ---------------------------------------------------------------------------------------
    // Lo que se escape de todo lo anterior
    // ---------------------------------------------------------------------------------------
    // Un error de JavaScript sin atrapar deja el botón muerto y la pantalla muda: no pasa nada, y
    // quien está trabajando no tiene forma de saber si guardó o no. Avisar es lo mínimo.

    window.addEventListener('error', function (evento) {
        // Un <img>/<script> que no cargó también dispara esto y no amerita interrumpir a nadie.
        if (!evento.error) return;
        console.error('Error de JavaScript sin atrapar:', evento.error);
        avisarFallo({
            mensaje: 'Algo falló en esta pantalla y la acción no se completó.',
            recomendacion: 'Recargá la página (F5) y volvé a intentarlo. Si vuelve a pasar en el '
                         + 'mismo punto, contale al administrador qué estabas haciendo justo antes.'
        });
    });

    window.addEventListener('unhandledrejection', function (evento) {
        var motivo = evento.reason;
        console.error('Operación fallida sin atrapar:', motivo);
        if (motivo && motivo.esErrorDeOperacion) {
            avisarFallo(motivo);
            return;
        }
        avisarFallo({
            mensaje: 'Una operación quedó a medias.',
            recomendacion: 'Recargá la página para ver cómo quedaron las cosas antes de volver a intentarlo.'
        });
    });

    // Quedan en window a propósito: los scripts de cada módulo las usan por nombre.
    window.leerJson = leerJson;
    window.avisarFallo = avisarFallo;
    window.avisarFalloDeOperacion = avisarFalloDeOperacion;
})();
