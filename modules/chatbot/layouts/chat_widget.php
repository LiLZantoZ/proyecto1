<?php
// Widget flotante del chatbot — se incluye desde sidebar.php para que aparezca en todas las pantallas.
?>
<div class="chatbot-burbuja" id="chatbotBurbuja" title="Abrir asistente">
    <i class="fa-solid fa-robot"></i>
</div>

<div class="chatbot-panel" id="chatbotPanel">
    <div class="chatbot-header">
        <div class="chatbot-header-info">
            <i class="fa-solid fa-robot"></i>
            <span>NutriBot</span>
        </div>
        <div class="chatbot-header-acciones">
            <button type="button" class="chatbot-btn-limpiar" id="chatbotBtnLimpiar" title="Limpiar conversación">
                <i class="fa-solid fa-trash-can"></i>
            </button>
            <button type="button" class="chatbot-btn-cerrar" id="chatbotBtnCerrar" title="Cerrar">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>
    <div class="chatbot-mensajes" id="chatbotMensajes">
        <div class="chatbot-bienvenida">
            <i class="fa-solid fa-robot chatbot-bienvenida-icono"></i>
            <p>Hola, soy el asistente virtual de Nutrium Santos. ¿En qué puedo ayudarte?</p>
        </div>
    </div>
    <!-- Menú de acciones: se abre escribiendo "/" en el campo. Lo llena chatbotCargarAcciones()
         con lo que el rol puede ejecutar, no con la lista completa. -->
    <div class="chatbot-acciones" id="chatbotAcciones" hidden>
        <p class="chatbot-acciones-titulo">Acciones</p>
        <div id="chatbotAccionesLista"></div>
    </div>

    <form class="chatbot-form" id="chatbotForm" autocomplete="off">
        <input type="text" class="chatbot-input" id="chatbotInput"
               placeholder="Escribe tu pregunta, o / para acciones..." maxlength="2000">
        <button type="submit" class="chatbot-btn-enviar" id="chatbotBtnEnviar" title="Enviar">
            <i class="fa-solid fa-paper-plane"></i>
        </button>
    </form>
</div>

<script>
(function () {
    var BASE = '<?php echo BASE_URL; ?>';
    var API  = BASE + '/modules/chatbot/controller_chatbot.php';
    // Token CSRF: viaja dentro del JSON porque estas peticiones no son un formulario y PHP no
    // llena $_POST con un cuerpo application/json (ver tokenCSRFRecibido() en config/csrf.php).
    var CSRF = '<?php echo htmlspecialchars(generarTokenCSRF(), ENT_QUOTES, 'UTF-8'); ?>';

    var burbuja  = document.getElementById('chatbotBurbuja');
    var panel    = document.getElementById('chatbotPanel');
    var mensajes = document.getElementById('chatbotMensajes');
    var form     = document.getElementById('chatbotForm');
    var input    = document.getElementById('chatbotInput');
    var btnCerrar  = document.getElementById('chatbotBtnCerrar');
    var btnLimpiar = document.getElementById('chatbotBtnLimpiar');

    var abierto = false;
    var cargado = false;

    function togglePanel() {
        abierto = !abierto;
        panel.classList.toggle('chatbot-panel-visible', abierto);
        burbuja.classList.toggle('chatbot-burbuja-oculta', abierto);
        if (abierto) {
            if (!cargado) { cargarHistorial(); cargado = true; }
            input.focus();
            scrollAbajo();
        }
    }

    burbuja.addEventListener('click', togglePanel);
    btnCerrar.addEventListener('click', togglePanel);

    function scrollAbajo() {
        mensajes.scrollTop = mensajes.scrollHeight;
    }

    function agregarMensaje(rol, texto, animado) {
        var bienvenida = mensajes.querySelector('.chatbot-bienvenida');
        if (bienvenida) { bienvenida.remove(); }

        var div = document.createElement('div');
        div.className = 'chatbot-msg chatbot-msg-' + rol;
        if (animado) { div.classList.add('chatbot-msg-nuevo'); }

        var contenido = document.createElement('div');
        contenido.className = 'chatbot-msg-contenido';
        contenido.textContent = texto;

        div.appendChild(contenido);
        mensajes.appendChild(div);
        scrollAbajo();
        return div;
    }

    function mostrarEscribiendo() {
        var div = document.createElement('div');
        div.className = 'chatbot-msg chatbot-msg-assistant chatbot-msg-nuevo';
        div.id = 'chatbotEscribiendo';
        div.innerHTML = '<div class="chatbot-msg-contenido chatbot-escribiendo">' +
            '<span></span><span></span><span></span></div>';
        mensajes.appendChild(div);
        scrollAbajo();
        return div;
    }

    function quitarEscribiendo() {
        var el = document.getElementById('chatbotEscribiendo');
        if (el) { el.remove(); }
    }

    function cargarHistorial() {
        fetch(API + '?accion=historial')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.mensajes && data.mensajes.length > 0) {
                    var bienvenida = mensajes.querySelector('.chatbot-bienvenida');
                    if (bienvenida) { bienvenida.remove(); }
                    data.mensajes.forEach(function (m) {
                        agregarMensaje(m.rol, m.mensaje, false);
                    });
                }
            })
            .catch(function () { /* silencioso */ });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var texto = input.value.trim();
        if (!texto) { return; }
        // "/" solo abre el menú: mandarlo como pregunta gastaría una llamada a la API para nada.
        if (texto === '/') { mostrarMenuAcciones(); return; }

        input.value = '';
        input.disabled = true;

        agregarMensaje('user', texto, true);
        mostrarEscribiendo();

        fetch(API + '?accion=enviar', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mensaje: texto, csrf_token: CSRF })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            quitarEscribiendo();
            agregarMensaje('assistant', data.respuesta || data.error || 'Sin respuesta', true);
        })
        .catch(function () {
            quitarEscribiendo();
            agregarMensaje('assistant', 'Error de conexión. Intenta de nuevo.', true);
        })
        .finally(function () {
            input.disabled = false;
            input.focus();
        });
    });

    btnLimpiar.addEventListener('click', function () {
        if (!confirm('¿Borrar toda la conversación?')) { return; }

        fetch(API + '?accion=limpiar', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: CSRF })
        })
            .then(function () {
                mensajes.innerHTML = '';
                var bienvenida = document.createElement('div');
                bienvenida.className = 'chatbot-bienvenida';
                bienvenida.innerHTML =
                    '<i class="fa-solid fa-robot chatbot-bienvenida-icono"></i>' +
                    '<p>Hola, soy el asistente virtual de Nutrium Santos. ¿En qué puedo ayudarte?</p>';
                mensajes.appendChild(bienvenida);
            });
    });

    // ═══════════════════════════════════════════════════════════════════════
    // MENÚ DE ACCIONES
    //
    // Las escrituras no pasan por la IA: el usuario elige la acción de una lista y llena un
    // formulario, y PHP la ejecuta. Así no hay nada que adivinar ni forma de que el asistente
    // informe como hecho algo que falló.
    //
    // Los campos del formulario se dibujan con lo que devuelve el servidor, que es el MISMO
    // catálogo con el que después valida: no pueden quedar desincronizados.
    // ═══════════════════════════════════════════════════════════════════════
    var panelAcciones = document.getElementById('chatbotAcciones');
    var listaAcciones = document.getElementById('chatbotAccionesLista');
    var accionesCargadas = null;

    function ocultarAcciones() { panelAcciones.hidden = true; }

    function cargarAcciones() {
        if (accionesCargadas) { return Promise.resolve(accionesCargadas); }
        return fetch(API + '?accion=acciones')
            .then(function (r) { return r.json(); })
            .then(function (data) { accionesCargadas = data.acciones || {}; return accionesCargadas; });
    }

    function mostrarMenuAcciones() {
        cargarAcciones().then(function (acciones) {
            var nombres = Object.keys(acciones);
            listaAcciones.textContent = '';

            if (nombres.length === 0) {
                var vacio = document.createElement('p');
                vacio.className = 'chatbot-acciones-vacio';
                vacio.textContent = 'Tu rol no tiene acciones disponibles.';
                listaAcciones.appendChild(vacio);
            } else {
                nombres.forEach(function (nombre) {
                    var boton = document.createElement('button');
                    boton.type = 'button';
                    boton.className = 'chatbot-accion-item';
                    // textContent y no innerHTML: las etiquetas vienen del servidor, pero el
                    // widget no arma HTML con datos por costumbre, no por desconfianza puntual.
                    var titulo = document.createElement('strong');
                    titulo.textContent = acciones[nombre].etiqueta;
                    var desc = document.createElement('span');
                    desc.textContent = acciones[nombre].descripcion;
                    boton.appendChild(titulo);
                    boton.appendChild(desc);
                    boton.addEventListener('click', function () { abrirFormularioAccion(nombre); });
                    listaAcciones.appendChild(boton);
                });
            }
            panelAcciones.hidden = false;
        });
    }

    function abrirFormularioAccion(nombre) {
        var accion = accionesCargadas[nombre];
        ocultarAcciones();
        input.value = '';

        var contenedor = document.createElement('div');
        contenedor.className = 'chatbot-msg chatbot-msg-assistant chatbot-msg-nuevo';

        var caja = document.createElement('div');
        caja.className = 'chatbot-msg-contenido chatbot-formulario';

        var titulo = document.createElement('p');
        titulo.className = 'chatbot-formulario-titulo';
        titulo.textContent = accion.etiqueta;
        caja.appendChild(titulo);

        var form = document.createElement('form');
        var controles = {};

        Object.keys(accion.campos).forEach(function (campo) {
            var def = accion.campos[campo];

            var etiqueta = document.createElement('label');
            etiqueta.textContent = def.etiqueta + (def.obligatorio ? ' *' : '');
            form.appendChild(etiqueta);

            var control;
            if (def.tipo === 'lista') {
                control = document.createElement('select');
                (def.opciones || []).forEach(function (op) {
                    var o = document.createElement('option');
                    o.value = op;
                    o.textContent = op === '' ? '(sin cambio)' : op;
                    control.appendChild(o);
                });
            } else if (def.tipo === 'textarea') {
                control = document.createElement('textarea');
                control.rows = 2;
            } else {
                control = document.createElement('input');
                control.type = def.tipo === 'numero' ? 'number' : (def.tipo === 'fecha' ? 'date' : 'text');
            }
            control.required = !!def.obligatorio;
            form.appendChild(control);
            controles[campo] = control;
        });

        var botones = document.createElement('div');
        botones.className = 'chatbot-formulario-botones';

        var enviar = document.createElement('button');
        enviar.type = 'submit';
        enviar.className = 'chatbot-btn-ejecutar';
        enviar.textContent = 'Ejecutar';

        var cancelar = document.createElement('button');
        cancelar.type = 'button';
        cancelar.className = 'chatbot-btn-cancelar';
        cancelar.textContent = 'Cancelar';
        cancelar.addEventListener('click', function () { contenedor.remove(); });

        botones.appendChild(enviar);
        botones.appendChild(cancelar);
        form.appendChild(botones);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            enviar.disabled = true;
            enviar.textContent = 'Ejecutando...';

            var datos = {};
            Object.keys(controles).forEach(function (c) { datos[c] = controles[c].value; });

            fetch(API + '?accion=ejecutar_accion', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ accion_nombre: nombre, datos: datos, csrf_token: CSRF })
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                contenedor.remove();
                // El resultado entra como un mensaje más del asistente. Si falló, el texto lo
                // dice: no hay forma de que aparezca un "listo" sobre algo que no se guardó.
                var div = agregarMensaje('assistant', res.mensaje || res.error || 'Sin respuesta', true);
                if (res.exito === false) { div.classList.add('chatbot-msg-error'); }
            })
            .catch(function () {
                enviar.disabled = false;
                enviar.textContent = 'Ejecutar';
                agregarMensaje('assistant', 'Error de conexión al ejecutar la acción.', true);
            });
        });

        caja.appendChild(form);
        contenedor.appendChild(caja);
        mensajes.appendChild(contenedor);
        scrollAbajo();
        var primero = form.querySelector('input, select, textarea');
        if (primero) { primero.focus(); }
    }

    // "/" al principio del campo abre el menú; cualquier otra cosa lo cierra.
    input.addEventListener('input', function () {
        if (this.value === '/') { mostrarMenuAcciones(); } else { ocultarAcciones(); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && abierto) {
            if (!panelAcciones.hidden) { ocultarAcciones(); return; }
            togglePanel();
        }
    });
})();
</script>
