// ==========================================
// CONFIRMACIÓN DE INVENTARIO (v2 - doble conteo)
// ==========================================

let modalConteoContexto = { id_posicion: null, numero_conteo: null };

// Arma las opciones del selector de Pasillo: el pasillo real de la posición (predeterminado)
// más las dos zonas especiales que no tienen número de pasillo propio.
function poblarOpcionesPasillo(pasilloReal, valorSeleccionado) {
    const select = document.getElementById('conteo_pasillo_contado');
    if (!select) return;

    select.innerHTML = '';

    if (pasilloReal) {
        const optReal = document.createElement('option');
        optReal.value = String(pasilloReal);
        optReal.textContent = 'Pasillo ' + pasilloReal;
        select.appendChild(optReal);
    }

    ['Comercializado', 'Piso'].forEach(nombreZona => {
        const opt = document.createElement('option');
        opt.value = nombreZona;
        opt.textContent = nombreZona;
        select.appendChild(opt);
    });

    select.value = valorSeleccionado || (pasilloReal ? String(pasilloReal) : 'Piso');
}

// Un conteo ya guardado no se puede editar ni sobrescribir para quien no tenga el permiso
// INVENTARIO_PUEDE_EDITAR (hoy solo Administrador — Despacho/Control De Almacenamiento no) —
// al reabrirlo, los campos quedan bloqueados y solo se puede cerrar el modal. Un administrador
// sí ve el formulario editable y el botón "Guardar Conteo" sigue disponible para corregirlo.
// "abierto" indica si HAY un registro guardado para ese conteo (independiente del permiso).
function fijarModoSoloLecturaConteo(abierto) {
    const soloLectura = abierto && !INVENTARIO_PUEDE_EDITAR;
    ['conteo_sku', 'conteo_estibas', 'conteo_cajas', 'conteo_pasillo_contado'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.disabled = soloLectura;
    });
    const btnGuardar = document.querySelector('#modalConteo .btn-modal-agregar');
    if (btnGuardar) btnGuardar.style.display = soloLectura ? 'none' : 'inline-block';
    const nota = document.getElementById('conteo_bloqueado_nota');
    if (nota) nota.style.display = soloLectura ? 'block' : 'none';
}

function abrirModalConteo(datos) {
    modalConteoContexto = { id_posicion: datos.id_posicion, numero_conteo: datos.numero_conteo };

    document.getElementById('conteo_id_posicion').value = datos.id_posicion;
    document.getElementById('conteo_numero_conteo').value = datos.numero_conteo;
    document.getElementById('conteo_ubicacion').textContent = datos.ubicacion;
    document.getElementById('modalConteoTitulo').textContent = 'Registrar Conteo #' + datos.numero_conteo;

    const datoPrevio = document.getElementById('conteo_dato_previo');
    if (datos.sku_sistema) {
        datoPrevio.textContent = 'El sistema dice: SKU ' + datos.sku_sistema;
        datoPrevio.style.display = 'block';
    } else {
        datoPrevio.style.display = 'none';
    }

    // El Conteo #3 solo se abre cuando #1 y #2 no coincidieron: se muestra qué encontró cada
    // uno para que la persona sepa qué está desempatando (este conteo será el físico oficial).
    const contextoDesempate = document.getElementById('conteo_contexto_desempate');
    if (contextoDesempate) {
        if (datos.numero_conteo === 3) {
            contextoDesempate.innerHTML =
                '<strong>Este es el conteo de desempate.</strong><br>' +
                'Conteo #1: SKU ' + (datos.c1_sku || 'N/A') + ', ' + (datos.c1_pzas ?? 0) + ' pzas<br>' +
                'Conteo #2: SKU ' + (datos.c2_sku || 'N/A') + ', ' + (datos.c2_pzas ?? 0) + ' pzas';
            contextoDesempate.style.display = 'block';
        } else {
            contextoDesempate.style.display = 'none';
        }
    }

    document.getElementById('conteo_sku').value = '';
    document.getElementById('conteo_estibas').value = 0;
    document.getElementById('conteo_cajas').value = 0;
    poblarOpcionesPasillo(datos.pasillo, null);
    document.getElementById('conteo_pzas_preview').textContent = '';
    document.getElementById('btnEliminarConteo').style.display = 'none';
    fijarModoSoloLecturaConteo(false);

    fetch(BASE_URL + '/modules/inventario/controller_conteo_inventario.php?accion=obtener_registro&id_posicion=' + datos.id_posicion + '&numero_conteo=' + datos.numero_conteo)
        .then(response => response.json())
        .then(reg => {
            if (reg && reg.id) {
                document.getElementById('conteo_sku').value = reg.sku_contado || '';
                document.getElementById('conteo_estibas').value = reg.estibas_contadas || 0;
                document.getElementById('conteo_cajas').value = reg.cajas_contadas || 0;
                poblarOpcionesPasillo(datos.pasillo, reg.pasillo_contado || null);
                document.getElementById('conteo_pzas_preview').textContent = 'Piezas calculadas: ' + reg.pzas_calculadas;
                document.getElementById('btnEliminarConteo').style.display = INVENTARIO_PUEDE_EDITAR ? 'inline-block' : 'none';
                fijarModoSoloLecturaConteo(true);
            }
        })
        .catch(error => console.error('Error al consultar el conteo:', error));

    const modal = document.getElementById('modalConteo');
    if (modal) modal.classList.add('active');
}

function cerrarModalConteo() {
    const modal = document.getElementById('modalConteo');
    if (modal) modal.classList.remove('active');
}

function guardarConteoActual() {
    const form = document.getElementById('formConteo');

    // El botón "Guardar Conteo" es type="button" (no "submit"), así que el atributo
    // required del campo SKU nunca se valida solo — hay que revisarlo a mano antes de
    // enviar, si no el servidor lo rechaza con un mensaje genérico que no dice qué falta.
    const inputSku = document.getElementById('conteo_sku');
    if (!inputSku || !inputSku.value.trim()) {
        Swal.fire({ icon: 'warning', title: 'Falta el SKU', text: 'Escribe el SKU que encontraste físicamente antes de guardar.', confirmButtonColor: '#d33' });
        if (inputSku) inputSku.focus();
        return;
    }

    const formData = new FormData(form);

    fetch(BASE_URL + '/modules/inventario/controller_conteo_inventario.php?accion=registrar_conteo', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(data => {
            if (data.exito) {
                Swal.fire({
                    icon: 'success',
                    title: 'Guardado',
                    text: 'El conteo se guardó correctamente.',
                    timer: 1500,
                    confirmButtonColor: '#2e7d32'
                }).then(() => location.reload());
            } else {
                Swal.fire({ icon: 'error', title: 'Atención', text: data.error || 'No se pudo guardar el conteo. Verifica los datos.', confirmButtonColor: '#d33' });
            }
        })
        .catch(error => {
            console.error('Error al guardar el conteo:', error);
            Swal.fire({ icon: 'error', title: 'Atención', text: 'Ocurrió un error de conexión.', confirmButtonColor: '#d33' });
        });
}

function eliminarConteoActual() {
    Swal.fire({
        title: '¿Eliminar este conteo?',
        text: 'Se borrará el registro de esta posición para este número de conteo.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'No',
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6e7881'
    }).then((result) => {
        if (!result.isConfirmed) return;

        fetch(BASE_URL + '/modules/inventario/controller_conteo_inventario.php?accion=eliminar_registro', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id_posicion=' + encodeURIComponent(modalConteoContexto.id_posicion) + '&numero_conteo=' + encodeURIComponent(modalConteoContexto.numero_conteo) + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
        })
            .then(response => response.json())
            .then(data => {
                if (data.exito) {
                    Swal.fire({ icon: 'success', title: 'Eliminado', timer: 1300, confirmButtonColor: '#2e7d32' }).then(() => location.reload());
                } else {
                    Swal.fire({ icon: 'error', title: 'Atención', text: data.error || 'No se pudo eliminar el conteo.', confirmButtonColor: '#d33' });
                }
            })
            .catch(error => console.error('Error al eliminar el conteo:', error));
    });
}

function toggleAsignacionCompletada(idAsignacion, completado) {
    fetch(BASE_URL + '/modules/inventario/controller_conteo_inventario.php?accion=completar_asignacion', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'id_asignacion=' + encodeURIComponent(idAsignacion) + '&completado=' + (completado ? '1' : '0') + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
    })
        .then(response => response.json())
        .then(data => {
            if (!data.exito) {
                Swal.fire({ icon: 'error', title: 'Atención', text: 'No se pudo actualizar el estado.', confirmButtonColor: '#d33' });
            }
        })
        .catch(error => console.error('Error al actualizar asignación:', error));
}

document.addEventListener('DOMContentLoaded', function () {

    // --- BÚSQUEDA EN TIEMPO REAL (por ubicación o SKU) + FILTRO POR ESTADO (Total/Conteo #1/Conteo #2) ---
    const buscador = document.getElementById('buscador-inventario');
    let filtroEstadoActualInventario = 'total';

    function aplicarFiltrosInventario() {
        const filtro = buscador ? buscador.value.toLowerCase().trim() : '';
        const tarjetas = document.querySelectorAll('.card-posicion');

        tarjetas.forEach(tarjeta => {
            const texto = tarjeta.textContent.toLowerCase();
            const sku = (tarjeta.dataset.sku || '').toLowerCase();
            const coincideTexto = !filtro || texto.includes(filtro) || sku.includes(filtro);

            const btnC1 = tarjeta.querySelector('.btn-conteo-num:nth-child(1)');
            const btnC2 = tarjeta.querySelector('.btn-conteo-num:nth-child(2)');
            const c1Hecho = !!(btnC1 && btnC1.classList.contains('hecho'));
            const c2Hecho = !!(btnC2 && btnC2.classList.contains('hecho'));
            const conflictoPendiente = !!tarjeta.querySelector('.btn-conteo-num.conflicto:not(.hecho)');
            const ocupada = tarjeta.classList.contains('ocupada');

            const coincideEstado =
                filtroEstadoActualInventario === 'total' ||
                (filtroEstadoActualInventario === 'libre' && !ocupada) ||
                (filtroEstadoActualInventario === 'ocupada' && ocupada) ||
                (filtroEstadoActualInventario === 'c1' && c1Hecho) ||
                (filtroEstadoActualInventario === 'c2' && c2Hecho) ||
                (filtroEstadoActualInventario === 'conflicto' && conflictoPendiente);

            tarjeta.style.display = (coincideTexto && coincideEstado) ? '' : 'none';
        });
    }

    if (buscador) {
        buscador.addEventListener('input', aplicarFiltrosInventario);
    }

    // --- CLIC EN LOS PILLS DE ESTADO (Total / Conteo #1 / Conteo #2) PARA FILTRAR LA GRILLA ---
    document.querySelectorAll('#stats-inventario .stat-pill.stat-clicable').forEach(pill => {
        pill.addEventListener('click', function () {
            filtroEstadoActualInventario = this.dataset.filtroEstado || 'total';

            document.querySelectorAll('#stats-inventario .stat-pill.stat-clicable').forEach(p => p.classList.remove('activo'));
            this.classList.add('activo');

            aplicarFiltrosInventario();
        });
    });

    // --- ESTADÍSTICAS Y DÍAS RESTANTES DEL CONTEO EN TIEMPO REAL ---
    function actualizarEstadisticasInventario() {
        fetch(BASE_URL + '/modules/inventario/controller_conteo_inventario.php?accion=estadisticas')
            .then(response => response.json())
            .then(data => {
                const elTotal = document.getElementById('stat-total');
                const elLibres = document.getElementById('stat-libres');
                const elLibresPct = document.getElementById('stat-libres-pct');
                const elOcupadas = document.getElementById('stat-ocupadas');
                const elOcupadasPct = document.getElementById('stat-ocupadas-pct');
                const elC1 = document.getElementById('stat-c1');
                const elC1Pct = document.getElementById('stat-c1-pct');
                const elC2 = document.getElementById('stat-c2');
                const elC2Pct = document.getElementById('stat-c2-pct');
                const elConflictos = document.getElementById('stat-conflictos');
                const elDiasRestantes = document.getElementById('dias-restantes-conteo');

                if (elTotal) elTotal.textContent = data.total;
                if (elLibres) elLibres.textContent = data.libres;
                if (elLibresPct) elLibresPct.textContent = data.libres_porcentaje.toFixed(2);
                if (elOcupadas) elOcupadas.textContent = data.ocupadas;
                if (elOcupadasPct) elOcupadasPct.textContent = data.ocupadas_porcentaje.toFixed(2);
                if (elC1) elC1.textContent = data.conteo1_realizados;
                if (elC1Pct) elC1Pct.textContent = data.conteo1_porcentaje.toFixed(2);
                if (elC2) elC2.textContent = data.conteo2_realizados;
                if (elC2Pct) elC2Pct.textContent = data.conteo2_porcentaje.toFixed(2);
                if (elConflictos) elConflictos.textContent = data.conflictos_pendientes;
                if (elDiasRestantes && data.info_conteo) elDiasRestantes.textContent = data.info_conteo.dias_restantes;
            })
            .catch(error => console.error('Error al actualizar estadísticas de inventario:', error));
    }

    if (document.getElementById('stats-inventario')) {
        setInterval(actualizarEstadisticasInventario, 15000);
    }

    // --- ALERTAS DINÁMICAS CON SWEETALERT2 (para las pestañas basadas en redirect) ---
    const urlParams = new URLSearchParams(window.location.search);
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito) {
        let mensaje = '';
        if (exito === 'asignado') mensaje = 'La zona fue asignada correctamente.';
        else if (exito === 'eliminada') mensaje = 'La asignación fue eliminada.';
        else if (exito === 'cargado') mensaje = 'Se cargaron ' + (urlParams.get('filas') || '0') + ' SKUs del archivo de SAP.';

        if (mensaje) {
            Swal.fire({ icon: 'success', title: '¡Éxito!', text: mensaje, confirmButtonColor: '#2e7d32', timer: 2500, timerProgressBar: true });
        }
    }

    if (error) {
        let mensajeError = 'Ocurrió un error inesperado.';
        if (error === 'vacio') mensajeError = 'Por favor completa todos los campos.';
        else if (error === 'archivo') mensajeError = 'No se pudo subir el archivo.';
        else if (error === 'formato') mensajeError = 'El archivo debe ser .xlsx o .xls.';
        else if (error === 'lectura') mensajeError = 'No se pudo leer el archivo. Verifica que sea un Excel válido.';
        else if (error === 'bd') mensajeError = 'Ocurrió un error al guardar en la base de datos.';
        else if (error === 'misma_persona') mensajeError = 'Persona 1 y Persona 2 deben ser distintas.';

        Swal.fire({ icon: 'error', title: 'Atención', text: mensajeError, confirmButtonColor: '#d33' });
    }

    if (exito || error) {
        const url = new URL(window.location.href);
        url.searchParams.delete('exito');
        url.searchParams.delete('error');
        url.searchParams.delete('filas');
        window.history.replaceState({}, document.title, url.pathname + url.search);
    }
});
