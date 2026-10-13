document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnCampanaNotificaciones');
    const panel = document.getElementById('campanaPanel');
    const body = document.getElementById('campanaPanelBody');
    const badge = document.getElementById('campanaBadge');

    if (!btn || !panel || !body) return;

    let ultimaListaNotificaciones = Array.isArray(CAMPANA_DATOS_INICIALES) ? CAMPANA_DATOS_INICIALES : [];
    let ultimaListaPersonales = Array.isArray(CAMPANA_DATOS_PERSONALES) ? CAMPANA_DATOS_PERSONALES : [];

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
    // así que "descartar" marca leido=1 en la BD.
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
        producto_nuevo: 'Producto Nuevo',
        pedidos_pendientes: 'Despacho',
    };

    // Ícono por tipo. Antes estaba fijo en fa-user-check (servía cuando el único tipo era
    // 'asignacion'); con el aviso de producto nuevo ese ícono ya no representaba la tarjeta.
    const ICONOS_POR_TIPO = {
        asignacion: 'fa-user-check',
        producto_nuevo: 'fa-box-open',
        pedidos_pendientes: 'fa-truck-fast',
    };

    function renderizarNotificaciones() {
        const tarjetasPersonales = ultimaListaPersonales.map(n => `
            <div class="campana-notif-card personal" data-id="${n.id}">
                <button type="button" class="campana-notif-cerrar campana-marcar-leida" data-id="${n.id}" title="Marcar como leída">
                    <i class="fa-solid fa-xmark"></i>
                </button>
                <p class="campana-notif-categoria">${escaparHtml(TITULOS_POR_TIPO[n.tipo_notificacion] || 'Notificación')}</p>
                <p class="campana-notif-titulo"><i class="fa-solid ${ICONOS_POR_TIPO[n.tipo_notificacion] || 'fa-bell'}"></i> ${escaparHtml(n.mensaje)}</p>
                <p class="campana-notif-fecha">${formatearFechaHora(n.fecha)}</p>
            </div>
        `);

        const tarjetasVencimiento = ultimaListaNotificaciones.map(n => {
            // Mismos umbrales que clasificarSemaforoVencimiento() en model_productos.php —
            // cada tarjeta se colorea según el semáforo real del producto, no un umbral aparte.
            const semaforo = n.dias_restantes < 0 ? 'rojo' : 'amarillo';
            const tituloVencimiento = semaforo === 'rojo' ? 'Vencido' : 'Por vencer';
            const fechaTexto = n.fecha_vencimiento ? formatearFecha(n.fecha_vencimiento) : 'N/A';
            const lineaPosicion = CAMPANA_VER_POSICION
                ? `<p class="campana-notif-meta">Posición: ${escaparHtml(n.posicion_asignada ? n.posicion_asignada : 'Libre')}</p>`
                : '';
            const diasTexto = n.dias_restantes !== null && n.dias_restantes !== undefined
                ? (n.dias_restantes < 0 ? ` · ${Math.abs(n.dias_restantes)} días vencido` : ` · ${n.dias_restantes} días restantes`)
                : '';

            return `
                <div class="campana-notif-card ${semaforo}" data-id="${n.id}" role="button" title="Ver en Notificaciones">
                    <p class="campana-notif-titulo">${tituloVencimiento}: "${escaparHtml(n.nombre_producto)}"</p>
                    <p class="campana-notif-meta">SKU: ${escaparHtml(n.Sku)}${n.lote ? ' · Lote: ' + escaparHtml(n.lote) : ''}</p>
                    ${lineaPosicion}
                    <p class="campana-notif-fecha">Vence: ${fechaTexto}${diasTexto}</p>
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

        // Las tarjetas de vencimiento ya no tienen botón de descartar (a pedido del usuario): solo
        // desaparecen cuando el producto se elimina de verdad en Administrar Productos.
        body.querySelectorAll('.campana-notif-card:not(.personal)').forEach(tarjeta => {
            tarjeta.addEventListener('click', function () {
                window.location.href = CAMPANA_BASE_URL + '/modules/notificaciones/views/notificaciones.php';
            });
        });

        // Un aviso personal lleva al panel ABIERTO EN ESE AVISO, no a la lista. El mensaje de la
        // campana está recortado al ancho del panel y no tiene a dónde ir; el detalle lo muestra
        // entero, dice cuándo y quién lo generó, y ofrece el botón para ir a donde pasó.
        //
        // La X de descartar ya corta la propagación, así que cerrar un aviso no navega.
        body.querySelectorAll('.campana-notif-card.personal').forEach(tarjeta => {
            tarjeta.setAttribute('role', 'button');
            tarjeta.setAttribute('title', 'Ver el detalle');
            tarjeta.addEventListener('click', function () {
                window.location.href = CAMPANA_BASE_URL
                    + '/modules/notificaciones/views/notificaciones.php?notificacion='
                    + encodeURIComponent(this.dataset.id);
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
    // Mismo ritmo de 15s que usa la tabla en vivo de Administrar Productos (y Posiciones,
    // Conteo, etc.) — antes eran 60s, mucho más lento que el resto del sistema, así que un
    // producto recién editado ahí podía tardar hasta un minuto en reflejarse acá.
    setInterval(actualizarNotificaciones, 15000);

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
