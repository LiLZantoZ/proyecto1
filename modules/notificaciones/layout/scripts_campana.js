document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnCampanaNotificaciones');
    const panel = document.getElementById('campanaPanel');
    const body = document.getElementById('campanaPanelBody');
    const badge = document.getElementById('campanaBadge');

    if (!btn || !panel || !body) return;

    const CLAVE_DESCARTADAS = 'campana_notif_descartadas_' + CAMPANA_USUARIO_ID;
    let ultimaListaNotificaciones = Array.isArray(CAMPANA_DATOS_INICIALES) ? CAMPANA_DATOS_INICIALES : [];
    let ultimaListaPersonales = Array.isArray(CAMPANA_DATOS_PERSONALES) ? CAMPANA_DATOS_PERSONALES : [];

    function obtenerDescartadas() {
        try {
            return new Set(JSON.parse(localStorage.getItem(CLAVE_DESCARTADAS) || '[]'));
        } catch (e) {
            return new Set();
        }
    }

    function guardarDescartadas(set) {
        localStorage.setItem(CLAVE_DESCARTADAS, JSON.stringify(Array.from(set)));
    }

    function escaparHtml(texto) {
        const div = document.createElement('div');
        div.textContent = texto || '';
        return div.innerHTML;
    }

    function formatearFecha(fechaIso) {
        const partes = String(fechaIso).split('-');
        if (partes.length !== 3) return fechaIso;
        return `${partes[2]}/${partes[1]}/${partes[0]}`;
    }

    function formatearFechaHora(fechaMysql) {
        if (!fechaMysql) return '';
        const [fecha, hora] = String(fechaMysql).split(' ');
        const [anio, mes, dia] = fecha.split('-');
        return `${dia}/${mes}/${anio}${hora ? ' ' + hora.substring(0, 5) : ''}`;
    }

    // Notificaciones personales (ej. asignaciones): tienen dueño en el servidor (id_usuario_receptor),
    // así que "descartar" marca leido=1 en la BD en vez de solo guardar en localStorage.
    function marcarPersonalLeida(idNotificacion) {
        const params = new URLSearchParams();
        params.set('id_notificacion', idNotificacion);
        params.set('csrf_token', CAMPANA_CSRF_TOKEN);

        fetch(CAMPANA_BASE_URL + '/modules/notificaciones/controller_notificaciones.php?accion=marcar_leida', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString(),
        })
            .then(response => response.json())
            .then(data => {
                if (data.exito) {
                    ultimaListaPersonales = ultimaListaPersonales.filter(n => String(n.id) !== String(idNotificacion));
                    renderizarNotificaciones();
                }
            })
            .catch(error => console.error('Error al marcar notificación como leída:', error));
    }

    // Título de categoría por tipo de notificación personal (hoy solo existe 'asignacion',
    // pero se deja mapeado para que futuros tipos tengan su propio título sin tocar el render)
    const TITULOS_POR_TIPO = {
        asignacion: 'Gestión De Inventario',
    };

    function renderizarNotificaciones() {
        const descartadas = obtenerDescartadas();
        const visiblesVencimiento = ultimaListaNotificaciones.filter(n => !descartadas.has(String(n.id)));

        const tarjetasPersonales = ultimaListaPersonales.map(n => `
            <div class="campana-notif-card personal" data-id="${n.id}">
                <button type="button" class="campana-notif-cerrar campana-marcar-leida" data-id="${n.id}" title="Marcar como leída">
                    <i class="fa-solid fa-xmark"></i>
                </button>
                <p class="campana-notif-categoria">${escaparHtml(TITULOS_POR_TIPO[n.tipo_notificacion] || 'Notificación')}</p>
                <p class="campana-notif-titulo"><i class="fa-solid fa-user-check"></i> ${escaparHtml(n.mensaje)}</p>
                <p class="campana-notif-fecha">${formatearFechaHora(n.fecha)}</p>
            </div>
        `);

        const tarjetasVencimiento = visiblesVencimiento.map(n => {
            const urgente = n.dias_restantes !== null && n.dias_restantes <= 210;
            const fechaTexto = n.fecha_vencimiento ? formatearFecha(n.fecha_vencimiento) : 'N/A';
            const posicion = n.posicion_asignada ? n.posicion_asignada : 'Libre';

            return `
                <div class="campana-notif-card${urgente ? ' urgente' : ''}" data-id="${n.id}" role="button" title="Ver en Notificaciones">
                    <button type="button" class="campana-notif-cerrar" data-id="${n.id}" title="Descartar">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                    <p class="campana-notif-titulo">Por vencer: "${escaparHtml(n.nombre_producto)}"</p>
                    <p class="campana-notif-meta">SKU: ${escaparHtml(n.Sku)}${n.lote ? ' · Lote: ' + escaparHtml(n.lote) : ''}</p>
                    <p class="campana-notif-meta">Posición: ${escaparHtml(posicion)}</p>
                    <p class="campana-notif-fecha">Vence: ${fechaTexto}${n.dias_restantes !== null && n.dias_restantes !== undefined ? ' · ' + n.dias_restantes + ' días restantes' : ''}</p>
                </div>
            `;
        });

        const totalVisible = tarjetasPersonales.length + tarjetasVencimiento.length;

        if (totalVisible === 0) {
            body.innerHTML = '<p class="campana-vacio">No hay notificaciones pendientes.</p>';
        } else {
            body.innerHTML = tarjetasPersonales.join('') + tarjetasVencimiento.join('');
        }

        if (badge) {
            if (totalVisible > 0) {
                badge.textContent = totalVisible > 99 ? '99+' : String(totalVisible);
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }
        }

        body.querySelectorAll('.campana-marcar-leida').forEach(botonCerrar => {
            botonCerrar.addEventListener('click', function (e) {
                e.stopPropagation();
                marcarPersonalLeida(this.dataset.id);
            });
        });

        body.querySelectorAll('.campana-notif-cerrar:not(.campana-marcar-leida)').forEach(botonCerrar => {
            botonCerrar.addEventListener('click', function (e) {
                e.stopPropagation();
                const descartadas = obtenerDescartadas();
                descartadas.add(this.dataset.id);
                guardarDescartadas(descartadas);
                renderizarNotificaciones();
            });
        });

        body.querySelectorAll('.campana-notif-card:not(.personal)').forEach(tarjeta => {
            tarjeta.addEventListener('click', function () {
                window.location.href = CAMPANA_BASE_URL + '/modules/notificaciones/views/notificaciones.php';
            });
        });
    }

    function actualizarNotificaciones() {
        fetch(CAMPANA_BASE_URL + '/modules/notificaciones/controller_notificaciones.php?accion=obtener_notificaciones')
            .then(response => response.json())
            .then(data => {
                ultimaListaNotificaciones = Array.isArray(data) ? data : [];
                renderizarNotificaciones();
            })
            .catch(error => console.error('Error al actualizar notificaciones de la campana:', error));

        fetch(CAMPANA_BASE_URL + '/modules/notificaciones/controller_notificaciones.php?accion=obtener_notificaciones_personales')
            .then(response => response.json())
            .then(data => {
                ultimaListaPersonales = Array.isArray(data) ? data : [];
                renderizarNotificaciones();
            })
            .catch(error => console.error('Error al actualizar notificaciones personales:', error));
    }

    renderizarNotificaciones();
    setInterval(actualizarNotificaciones, 60000);

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        panel.classList.toggle('activo');
    });

    document.addEventListener('click', function (e) {
        if (!panel.contains(e.target) && !btn.contains(e.target)) {
            panel.classList.remove('activo');
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') panel.classList.remove('activo');
    });
});
