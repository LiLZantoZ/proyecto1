document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnCampanaNotificaciones');
    const panel = document.getElementById('campanaPanel');
    const body = document.getElementById('campanaPanelBody');
    const badge = document.getElementById('campanaBadge');

    if (!btn || !panel || !body) return;

    const CLAVE_DESCARTADAS = 'campana_notif_descartadas_' + CAMPANA_USUARIO_ID;
    let ultimaListaNotificaciones = Array.isArray(CAMPANA_DATOS_INICIALES) ? CAMPANA_DATOS_INICIALES : [];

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

    function renderizarNotificaciones(lista) {
        const descartadas = obtenerDescartadas();
        const visibles = lista.filter(n => !descartadas.has(String(n.id)));

        if (visibles.length === 0) {
            body.innerHTML = '<p class="campana-vacio">No hay notificaciones de vencimiento pendientes.</p>';
        } else {
            body.innerHTML = visibles.map(n => {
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
            }).join('');
        }

        if (badge) {
            if (visibles.length > 0) {
                badge.textContent = visibles.length > 99 ? '99+' : String(visibles.length);
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }
        }

        body.querySelectorAll('.campana-notif-cerrar').forEach(btnCerrar => {
            btnCerrar.addEventListener('click', function (e) {
                e.stopPropagation();
                const descartadas = obtenerDescartadas();
                descartadas.add(this.dataset.id);
                guardarDescartadas(descartadas);
                renderizarNotificaciones(ultimaListaNotificaciones);
            });
        });

        body.querySelectorAll('.campana-notif-card').forEach(tarjeta => {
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
                renderizarNotificaciones(ultimaListaNotificaciones);
            })
            .catch(error => console.error('Error al actualizar notificaciones de la campana:', error));
    }

    renderizarNotificaciones(ultimaListaNotificaciones);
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
