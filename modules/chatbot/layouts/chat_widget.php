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
    <form class="chatbot-form" id="chatbotForm" autocomplete="off">
        <input type="text" class="chatbot-input" id="chatbotInput"
               placeholder="Escribe tu pregunta..." maxlength="2000">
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

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && abierto) { togglePanel(); }
    });
})();
</script>
