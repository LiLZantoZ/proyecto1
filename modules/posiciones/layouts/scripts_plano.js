// =============================================================================================
// VISTA DE PLANO DE POSICIONES
// =============================================================================================
// Dibuja un pasillo como cuadrícula: una fila por nivel (el más alto arriba, como se ve el rack
// estando parado enfrente) y una columna por módulo·puesto, con los dos lados del rack uno debajo
// del otro.
//
// Las coordenadas no son datos nuevos. El código de cada ubicación ya las trae —`HM5N1A2` es la
// sección H, módulo 5, nivel 1, lado A, puesto 2— y las 6.357 posiciones reales respetan ese
// formato. Lo que faltaba era dibujarlas.
//
// Comparte TODO con la vista de tarjetas: la misma pantalla, el mismo permiso, los mismos colores
// por estado y el mismo modal de detalles. Tocar una celda abre exactamente lo que abre una
// tarjeta, así que desde el plano se puede cargar y sacar estibas igual que siempre.

(function () {
    'use strict';

    const CLAVE_VISTA = 'posiciones_vista';
    const CLAVE_PASILLO = 'posiciones_plano_pasillo';
    const CLAVE_SECCION = 'posiciones_plano_seccion';

    let pasilloActual = '';
    let seccionActual = '';
    let filtroEstadoPlano = 'total';
    // Lo último que devolvió el servidor, para que el clic en una celda tenga la fila completa
    // sin volver a pedirla (igual que POSICIONES_FILAS_ACTUALES en la vista de tarjetas).
    let posicionesDelPlano = new Map();

    // El navegador puede tener el almacenamiento bloqueado (modo privado, políticas). Recordar la
    // vista es una comodidad, no una función: si falla, el plano sigue andando.
    function leerRecordado(clave) {
        try { return window.localStorage.getItem(clave) || ''; } catch (e) { return ''; }
    }
    function recordar(clave, valor) {
        try { window.localStorage.setItem(clave, valor); } catch (e) { /* sin guardar, da igual */ }
    }

    function escapar(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    // Mismo criterio que PosicionModel::slugEstado() y que el render de las tarjetas: el estado en
    // minúsculas con guiones. Si los tres no coinciden, el color de la celda deja de cuadrar con
    // el de la píldora que la filtra.
    function slugEstado(estado) {
        return String(estado || '').toLowerCase().replace(/ /g, '-');
    }

    function formatearFecha(fecha) {
        if (!fecha) return '';
        const partes = String(fecha).split(/[- T]/);
        if (partes.length < 3) return '';
        return `${partes[2]}/${partes[1]}/${partes[0]}`;
    }

    // -----------------------------------------------------------------------------------------
    // Dibujo
    // -----------------------------------------------------------------------------------------

    function claveCelda(lado, nivel, modulo, puesto) {
        return `${lado}|${nivel}|${modulo}|${puesto}`;
    }

    function textoDeAyuda(posicion) {
        const partes = [posicion.ubicacion];
        if (posicion.skus_asignados) {
            partes.push(posicion.estado_producto || 'Ocupada');
            partes.push('SKU ' + posicion.skus_asignados);
            if (posicion.estiba_completa == 1) {
                partes.push('estiba completa');
            } else if (posicion.cantidad_cajas) {
                partes.push(posicion.cantidad_cajas + ' cajas');
            }
            if (posicion.lote) partes.push('lote ' + posicion.lote);
            const vence = formatearFecha(posicion.fecha_vencimiento);
            if (vence) partes.push('vence ' + vence);
        } else {
            partes.push('Libre');
        }
        return partes.join(' · ');
    }

    function celdaHtml(posicion) {
        if (!posicion) {
            // Hueco real del layout: en esa sección no existe una posición con esas coordenadas
            // (pasa de verdad — el módulo 4 de la sección H del pasillo 5 no tiene niveles 1 a 3).
            // Se dibuja el hueco en vez de correr las celdas, que es lo que haría perder la forma
            // del rack.
            return '<span class="plano-celda plano-celda-inexistente" aria-hidden="true"></span>';
        }

        const ocupada = !!posicion.skus_asignados;
        const clases = ['plano-celda'];
        if (ocupada) {
            clases.push('plano-celda-ocupada');
            clases.push('plano-estado-' + slugEstado(posicion.estado_producto || 'Disponible'));
        } else {
            clases.push('plano-celda-libre');
        }

        const etiqueta = ocupada ? escapar(posicion.skus_asignados) : '';

        return `<button type="button" class="${clases.join(' ')}"
                        data-id="${posicion.id_posicion}"
                        data-estado="${escapar(ocupada ? slugEstado(posicion.estado_producto || 'Disponible') : 'libre')}"
                        title="${escapar(textoDeAyuda(posicion))}">
                    <span class="plano-celda-texto">${etiqueta}</span>
                </button>`;
    }

    function ladoHtml(seccion, lado, celdas) {
        const columnas = seccion.columnas;

        let encabezado = '<span class="plano-eje-esquina"></span>';
        columnas.forEach(col => {
            encabezado += `<span class="plano-eje-columna">M${col.modulo}.${col.puesto}</span>`;
        });

        let filas = '';
        seccion.niveles.forEach(nivel => {
            filas += `<span class="plano-eje-nivel">N${nivel}</span>`;
            columnas.forEach(col => {
                filas += celdaHtml(celdas.get(claveCelda(lado, nivel, col.modulo, col.puesto)));
            });
        });

        const ancho = `grid-template-columns: 38px repeat(${columnas.length}, minmax(44px, 1fr));`;

        return `
            <div class="plano-lado">
                <h5 class="plano-lado-titulo">Lado ${escapar(lado)}</h5>
                <div class="plano-rejilla" style="${ancho}">
                    ${encabezado}
                    ${filas}
                </div>
            </div>
        `;
    }

    function seccionHtml(seccion) {
        const celdas = new Map();
        let ocupadas = 0;

        seccion.posiciones.forEach(posicion => {
            celdas.set(claveCelda(posicion.lado, posicion.nivel, posicion.modulo, posicion.puesto), posicion);
            posicionesDelPlano.set(String(posicion.id_posicion), posicion);
            if (posicion.skus_asignados) ocupadas++;
        });

        const lados = seccion.lados.map(lado => ladoHtml(seccion, lado, celdas)).join('');

        return `
            <article class="plano-seccion">
                <header class="plano-seccion-header">
                    <h4>Sección ${escapar(seccion.seccion)}</h4>
                    <span class="plano-seccion-conteo">
                        ${seccion.posiciones.length} posiciones · ${ocupadas} ocupadas
                    </span>
                </header>
                ${lados}
            </article>
        `;
    }

    function dibujarPlano(datos) {
        const contenedor = document.getElementById('plano-contenido');
        if (!contenedor) return;

        posicionesDelPlano = new Map();

        if (!datos.secciones || !datos.secciones.length) {
            contenedor.innerHTML = '<p class="sin-registros">Ese pasillo no tiene posiciones para dibujar.</p>';
            return;
        }

        let html = datos.secciones.map(seccionHtml).join('');

        // Posiciones cuyo código no sigue el patrón de coordenadas: no se pueden poner en la
        // cuadrícula, así que se listan debajo. Hoy no hay ninguna, pero "Importar Excel" y
        // "Crear Posiciones" aceptan texto libre, y una posición que no se dibuja y tampoco se
        // nombra es una posición perdida.
        if (datos.sin_coordenadas && datos.sin_coordenadas.length) {
            const sueltas = datos.sin_coordenadas.map(posicion => `
                <button type="button" class="plano-celda plano-celda-suelta" data-id="${posicion.id_posicion}"
                        title="${escapar(textoDeAyuda(posicion))}">
                    ${escapar(posicion.ubicacion)}
                </button>
            `).join('');
            datos.sin_coordenadas.forEach(posicion => {
                posicionesDelPlano.set(String(posicion.id_posicion), posicion);
            });
            html += `
                <article class="plano-seccion plano-seccion-sueltas">
                    <header class="plano-seccion-header">
                        <h4>Fuera del plano</h4>
                        <span class="plano-seccion-conteo">
                            ${datos.sin_coordenadas.length} con un código que no indica módulo y nivel
                        </span>
                    </header>
                    <div class="plano-sueltas">${sueltas}</div>
                </article>
            `;
        }

        contenedor.innerHTML = html;
        aplicarFiltroEstado(filtroEstadoPlano);
    }

    function cargarPlano() {
        const contenedor = document.getElementById('plano-contenido');
        if (!contenedor || !pasilloActual) return;

        contenedor.innerHTML = '<p class="sin-registros">Dibujando el pasillo...</p>';

        const params = new URLSearchParams({
            accion: 'plano',
            pasillo: pasilloActual,
            seccion: seccionActual
        });

        fetch(`../controller_posiciones.php?${params.toString()}`)
            .then(leerJson)
            .then(dibujarPlano)
            .catch(error => {
                avisarFalloDeOperacion('Error al cargar el plano:', error);
                contenedor.innerHTML = '<p class="sin-registros">No se pudo cargar el plano.</p>';
            });
    }

    // -----------------------------------------------------------------------------------------
    // Filtro por estado: el plano ATENÚA, no quita
    // -----------------------------------------------------------------------------------------
    // Las píldoras de arriba filtran la grilla de tarjetas quitando las que no calzan. Acá no se
    // puede: sacar celdas deformaría el rack, que es lo único que el plano tiene para ofrecer.
    // Así que las que no calzan se apagan y las que sí quedan a la vista.
    function aplicarFiltroEstado(filtro) {
        filtroEstadoPlano = filtro || 'total';

        document.querySelectorAll('#plano-contenido .plano-celda[data-estado]').forEach(celda => {
            const estado = celda.dataset.estado;
            let calza;

            if (filtroEstadoPlano === 'total') {
                calza = true;
            } else if (filtroEstadoPlano === 'libre') {
                calza = estado === 'libre';
            } else if (filtroEstadoPlano === 'ocupada') {
                calza = estado !== 'libre';
            } else {
                calza = estado === filtroEstadoPlano;
            }

            celda.classList.toggle('plano-celda-atenuada', !calza);
        });
    }

    // -----------------------------------------------------------------------------------------
    // Abrir la ficha dejando el cursor encima, o manteniendo el dedo apretado
    // -----------------------------------------------------------------------------------------
    // En el computador, quedarse 2 segundos sobre una celda abre su ficha. En la tablet, lo mismo
    // pero manteniendo el dedo apretado. El clic/toque corto sigue funcionando igual que siempre:
    // esto no reemplaza nada, es una segunda forma de llegar.
    //
    // Por qué una espera y no al instante: recorrer la cuadrícula con el mouse pasa por decenas
    // de celdas, y una ficha que se abriera al pasar por encima sería inutilizable. Quedarse quieto
    // sobre la misma celda ya no es un accidente, es intención.

    const MILISEGUNDOS_SOSTENIDO = 2000;

    let temporizadorSostenido = null;
    let celdaSostenida = null;
    let abrioPorPulsacion = false;

    function abrirFichaDeLaCelda(celda) {
        if (!celda) return false;
        const posicion = posicionesDelPlano.get(String(celda.dataset.id));
        if (!posicion || typeof abrirModalDetalles !== 'function') return false;
        abrirModalDetalles(posicion);
        return true;
    }

    function cancelarSostenido() {
        clearTimeout(temporizadorSostenido);
        temporizadorSostenido = null;
        if (celdaSostenida) {
            celdaSostenida.classList.remove('plano-celda-sostenida');
            celdaSostenida = null;
        }
    }

    function empezarSostenido(celda) {
        if (!celda || celda === celdaSostenida) return;
        cancelarSostenido();

        // Con la ficha ya abierta no hay nada que contar: la celda de abajo ni siquiera se ve.
        if (document.getElementById('modalDetallesPosicion')?.classList.contains('active')) return;

        celdaSostenida = celda;
        // La clase enciende la barrita que avanza en esos 2 segundos. Sin esa señal, el rato de
        // espera se siente como que la pantalla no responde.
        celda.classList.add('plano-celda-sostenida');

        temporizadorSostenido = setTimeout(function () {
            const celdaDelTurno = celdaSostenida;
            cancelarSostenido();
            if (abrirFichaDeLaCelda(celdaDelTurno)) abrioPorPulsacion = true;
        }, MILISEGUNDOS_SOSTENIDO);
    }

    // El `click` que el navegador dispara al soltar el dedo llega DESPUÉS de que la pulsación
    // larga ya abrió la ficha. Se descarta una sola vez.
    function consumirClicDeLaPulsacion() {
        if (!abrioPorPulsacion) return false;
        abrioPorPulsacion = false;
        return true;
    }

    function habilitarAperturaSostenida(contenedor) {
        if (!contenedor) return;

        // mouseenter/mouseleave no burbujean, así que con celdas que se redibujan hay que delegar
        // con mouseover/mouseout y preguntar por la celda de destino.
        contenedor.addEventListener('mouseover', function (evento) {
            empezarSostenido(evento.target.closest('.plano-celda[data-id]'));
        });
        contenedor.addEventListener('mouseout', function (evento) {
            if (evento.target.closest('.plano-celda') === celdaSostenida) cancelarSostenido();
        });

        contenedor.addEventListener('touchstart', function (evento) {
            abrioPorPulsacion = false;
            empezarSostenido(evento.target.closest('.plano-celda[data-id]'));
        }, { passive: true });

        // Soltar, arrastrar (empezó a desplazar la lista) o que el sistema cancele el toque:
        // cualquiera de las tres deja de ser una pulsación sostenida.
        ['touchend', 'touchmove', 'touchcancel'].forEach(function (evento) {
            contenedor.addEventListener(evento, cancelarSostenido, { passive: true });
        });

        // En una tablet, mantener apretado abre el menú del sistema y selecciona el texto de la
        // celda. Las dos cosas tapan la ficha justo cuando termina de abrirse.
        contenedor.addEventListener('contextmenu', function (evento) {
            if (evento.target.closest('.plano-celda')) evento.preventDefault();
        });

        // Si la ventana pierde el foco o se desplaza la página, el cursor ya no está donde estaba.
        window.addEventListener('blur', cancelarSostenido);
        window.addEventListener('scroll', cancelarSostenido, { passive: true });
    }

    // -----------------------------------------------------------------------------------------
    // Controles
    // -----------------------------------------------------------------------------------------

    function llenarSecciones() {
        const select = document.getElementById('plano-seccion');
        if (!select) return;

        const secciones = (typeof PLANO_SECCIONES_POR_PASILLO !== 'undefined'
            ? PLANO_SECCIONES_POR_PASILLO[pasilloActual]
            : null) || [];

        select.innerHTML = '<option value="">Todas</option>' + secciones.map(seccion =>
            `<option value="${escapar(seccion)}">${escapar(seccion)}</option>`
        ).join('');

        // Si la sección recordada no existe en este pasillo, se vuelve a "Todas" en vez de pedir
        // una combinación vacía.
        if (seccionActual && !secciones.includes(seccionActual)) seccionActual = '';
        select.value = seccionActual;
    }

    function marcarPasilloActivo() {
        document.querySelectorAll('.btn-pasillo-plano').forEach(boton => {
            boton.classList.toggle('activo', boton.dataset.pasillo === pasilloActual);
        });
    }

    function elegirPasillo(pasillo, { recordarlo = true } = {}) {
        pasilloActual = String(pasillo || '');
        if (recordarlo) recordar(CLAVE_PASILLO, pasilloActual);
        marcarPasilloActivo();
        llenarSecciones();
        cargarPlano();
    }

    function mostrarVista(vista) {
        // Una sola clase en <body> decide todo: qué sección se ve y cuál de los dos botones queda
        // marcado (eso lo hace el CSS). posiciones.php ya la puso antes de pintar si la vista
        // recordada era el plano, para que no se vea la grilla de tarjetas por un instante.
        const esPlano = vista === 'plano';
        document.body.classList.toggle('vista-plano', esPlano);
        recordar(CLAVE_VISTA, esPlano ? 'plano' : 'tarjetas');

        if (!esPlano) return;

        // Si no se dibujó nada todavía, se dibuja ahora (al entrar, no al cargar la página).
        const contenedor = document.getElementById('plano-contenido');
        if (contenedor && contenedor.innerHTML.trim() === '') cargarPlano();
    }

    document.addEventListener('DOMContentLoaded', function () {
        const botonesPasillo = Array.from(document.querySelectorAll('.btn-pasillo-plano'));
        if (!botonesPasillo.length) return;   // la pantalla no tiene plano (ningún pasillo cargado)

        const pasillosDisponibles = botonesPasillo.map(boton => boton.dataset.pasillo);

        // De dónde sale el pasillo que se abre primero, en orden: lo que se haya escrito en el
        // buscador de pasillo (para que pasar de tarjetas a plano no cambie de lugar), lo último
        // que se vio, o el primero de la lista.
        const escritoEnBuscador = (document.getElementById('buscador-pasillo')?.value || '').trim();
        const recordado = leerRecordado(CLAVE_PASILLO);
        seccionActual = leerRecordado(CLAVE_SECCION);

        let inicial = botonesPasillo[0].dataset.pasillo;
        if (pasillosDisponibles.includes(escritoEnBuscador)) {
            inicial = escritoEnBuscador;
        } else if (pasillosDisponibles.includes(recordado)) {
            inicial = recordado;
        }

        pasilloActual = inicial;
        marcarPasilloActivo();
        llenarSecciones();

        document.getElementById('plano-pasillos')?.addEventListener('click', function (evento) {
            const boton = evento.target.closest('.btn-pasillo-plano');
            if (boton) elegirPasillo(boton.dataset.pasillo);
        });

        document.getElementById('plano-seccion')?.addEventListener('change', function () {
            seccionActual = this.value;
            recordar(CLAVE_SECCION, seccionActual);
            cargarPlano();
        });

        document.querySelectorAll('.btn-toggle-vista').forEach(boton => {
            boton.addEventListener('click', () => mostrarVista(boton.dataset.vista));
        });

        // Tocar una celda abre el MISMO modal que una tarjeta. abrirModalDetalles() solo necesita
        // id_posicion y ubicacion: el resto lo pide por su cuenta, así que lo que se guardó del
        // plano alcanza de sobra.
        const contenedor = document.getElementById('plano-contenido');

        contenedor?.addEventListener('click', function (evento) {
            // Un clic que viene de soltar una pulsación larga ya abrió la ficha: si no se corta
            // acá, la volvería a abrir de inmediato.
            if (consumirClicDeLaPulsacion()) return;
            abrirFichaDeLaCelda(evento.target.closest('.plano-celda[data-id]'));
        });

        habilitarAperturaSostenida(contenedor);

        // Las píldoras de estado avisan por acá (scripts_posiciones.js las dispara) en vez de que
        // este archivo les ponga su propio listener: así el orden en que se cargan los dos
        // scripts no cambia nada.
        document.addEventListener('posiciones:filtro-estado', function (evento) {
            aplicarFiltroEstado(evento.detail?.estado);
        });

        if (leerRecordado(CLAVE_VISTA) === 'plano') mostrarVista('plano');
    });
})();
