// ==========================================
// 0. ESTADO COMPARTIDO
// ==========================================
// Recuerda qué secciones colapsó el usuario manualmente, para respetarlo
// cuando el buscador se vacía (si no, todo volvería a quedar expandido).
const seccionesColapsadasManualmente = new Set();

// ==========================================
// 1. MANEJO DE MODAL: CREAR POSICIÓN
// ==========================================
function abrirModalCrearTienda() {
    const modal = document.getElementById('modalCrearPosicionTienda');
    if (modal) modal.classList.add('active');
}

function cerrarModalCrearTienda() {
    const modal = document.getElementById('modalCrearPosicionTienda');
    if (modal) {
        modal.classList.remove('active');
        const form = modal.querySelector('form');
        if (form) form.reset();
    }
}

// ==========================================
// 2. MANEJO DE MODAL: GESTIONAR SECCIONES
// ==========================================
function abrirModalSecciones() {
    const modal = document.getElementById('modalGestionarSecciones');
    if (modal) modal.classList.add('active');
}

function cerrarModalSecciones() {
    const modal = document.getElementById('modalGestionarSecciones');
    if (modal) modal.classList.remove('active');
}

function confirmarEliminarSeccion(idSeccion, nombreSeccion) {
    Swal.fire({
        title: '¿Eliminar sección "' + nombreSeccion + '"?',
        text: 'Se eliminarán también todas sus posiciones y productos. Esta acción no se puede deshacer.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = BASE_URL + '/modules/tienda/controller_tienda.php?accion=eliminar_seccion&id=' + idSeccion + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN);
        }
    });
}

// ==========================================
// 3. COLAPSAR / EXPANDIR SECCIONES
// ==========================================
function toggleSeccion(headerEl) {
    const seccion = headerEl.closest('.seccion-tienda');
    if (!seccion) return;

    seccion.classList.toggle('colapsada');

    const idSeccion = seccion.dataset.idSeccion;
    if (seccion.classList.contains('colapsada')) {
        seccionesColapsadasManualmente.add(idSeccion);
    } else {
        seccionesColapsadasManualmente.delete(idSeccion);
    }
}

// ==========================================
// 4. MANEJO DE MODAL: DETALLES Y PRODUCTOS
// ==========================================
function abrirModalDetallesTienda(posicion) {
    const modal = document.getElementById('modalDetallesPosicionTienda');
    if (!modal) return;

    const lblUbicacion = document.getElementById('detalle_ubicacion_tienda');
    if (lblUbicacion) lblUbicacion.textContent = posicion.ubicacion || 'Sin Ubicación';

    const inputIdPosicion = document.getElementById('detalle_id_posicion_input_tienda');
    if (inputIdPosicion) inputIdPosicion.value = posicion.id_posicion || '';

    const inputSku = document.getElementById('sku_producto_tienda');
    const inputCajas = document.getElementById('cantidad_cajas_tienda');
    const checkEstiba = document.getElementById('estiba_completa_tienda');
    const inputFecha = document.getElementById('fecha_vencimiento_tienda');
    const textObs = document.getElementById('observaciones_tienda');
    const inputLote = document.getElementById('lote_tienda');
    const lblAgregadoPor = document.getElementById('detalle_agregado_por_tienda');

    const btnAgregar = document.querySelector('#modalDetallesPosicionTienda .btn-modal-agregar');
    const btnEditar = document.querySelector('#modalDetallesPosicionTienda .btn-modal-editar');
    const btnEliminarDetalle = document.querySelector('#modalDetallesPosicionTienda .btn-modal-eliminar-detalle');

    if (inputSku) inputSku.value = '';
    if (inputCajas) { inputCajas.value = ''; inputCajas.disabled = false; }
    if (checkEstiba) { checkEstiba.checked = false; checkEstiba.disabled = false; }
    if (inputFecha) inputFecha.value = '';
    if (textObs) textObs.value = '';
    if (inputLote) { inputLote.value = ''; inputLote.disabled = false; }
    if (lblAgregadoPor) { lblAgregadoPor.textContent = ''; lblAgregadoPor.style.display = 'none'; }

    if (btnEditar) {
        btnEditar.textContent = 'Editar';
        btnEditar.setAttribute('onclick', 'habilitarEdicionDetalleTienda()');
    }

    if (posicion.id_posicion) {
        const url = '../controller_tienda.php?accion=obtener_detalle&id_posicion=' + posicion.id_posicion;

        fetch(url)
            .then(response => response.json())
            .then(data => {
                if (data && Object.keys(data).length > 0 && data.sku_producto) {
                    if (inputSku) inputSku.value = data.sku_producto || '';
                    if (inputCajas) inputCajas.value = data.cantidad_cajas > 0 ? data.cantidad_cajas : '';
                    if (checkEstiba) checkEstiba.checked = (data.estiba_completa == 1);
                    if (inputFecha) inputFecha.value = data.fecha_vencimiento || '';
                    if (textObs) textObs.value = data.observaciones || '';
                    if (inputLote) inputLote.value = data.lote || '';

                    if (lblAgregadoPor) {
                        if (data.nombre_usuario_registro) {
                            lblAgregadoPor.textContent = 'Agregado por: ' + data.nombre_usuario_registro;
                            lblAgregadoPor.style.display = 'block';
                        } else {
                            lblAgregadoPor.style.display = 'none';
                        }
                    }

                    bloquearCamposDetallesTienda(true, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

                    if (btnAgregar) btnAgregar.style.display = 'none';
                    if (btnEditar) btnEditar.style.display = 'inline-block';
                    if (btnEliminarDetalle) btnEliminarDetalle.style.display = 'inline-block';
                } else {
                    bloquearCamposDetallesTienda(false, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

                    if (btnAgregar) btnAgregar.style.display = 'inline-block';
                    if (btnEditar) btnEditar.style.display = 'none';
                    if (btnEliminarDetalle) btnEliminarDetalle.style.display = 'none';
                }
            })
            .catch(error => console.error('Error al consultar detalles:', error));
    }

    modal.classList.add('active');
}

function confirmarEliminarDetalleTienda() {
    Swal.fire({
        title: '¿Estás seguro?',
        text: "Se eliminarán los productos y toda la información de esta posición.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            const form = document.getElementById('formAgregarProductoPosicionTienda');
            if (form) {
                form.action = '../controller_tienda.php?accion=eliminar_detalle';
                const inputs = form.querySelectorAll('input, textarea');
                inputs.forEach(input => input.disabled = false);
                form.submit();
            }
        }
    });
}

function cerrarModalDetallesTienda() {
    const modal = document.getElementById('modalDetallesPosicionTienda');
    if (modal) modal.classList.remove('active');
}

function bloquearCamposDetallesTienda(bloquear, sku, cajas, estiba, fecha, obs, lote) {
    if (sku) sku.disabled = bloquear;
    if (cajas) cajas.disabled = bloquear;
    if (estiba) estiba.disabled = bloquear;
    if (fecha) fecha.disabled = bloquear;
    if (obs) obs.disabled = bloquear;
    if (lote) lote.disabled = bloquear;
}

function enviarFormularioAgregarTienda() {
    const form = document.getElementById('formAgregarProductoPosicionTienda');
    if (form) {
        form.action = '../controller_tienda.php?accion=agregar_detalle';
        const inputs = form.querySelectorAll('input, textarea');
        inputs.forEach(input => { input.disabled = false; });

        // Botón type="button" -> form.submit() salta la validación nativa de los `required`.
        // Solo se puede agregar el producto si el SKU, el lote y la fecha de vencimiento están completos.
        const sku = document.getElementById('sku_producto_tienda');
        const lote = document.getElementById('lote_tienda');
        const fecha = document.getElementById('fecha_vencimiento_tienda');
        if (!sku?.value.trim() || !lote?.value.trim() || !fecha?.value.trim()) {
            Swal.fire({
                icon: 'warning',
                title: 'Faltan datos',
                text: 'Para agregar un producto se requieren el SKU, el lote y la fecha de vencimiento.',
                confirmButtonColor: '#2e7d32'
            });
            return;
        }

        form.submit();
    }
}

function habilitarEdicionDetalleTienda() {
    const inputSku = document.getElementById('sku_producto_tienda');
    const inputCajas = document.getElementById('cantidad_cajas_tienda');
    const checkEstiba = document.getElementById('estiba_completa_tienda');
    const inputFecha = document.getElementById('fecha_vencimiento_tienda');
    const textObs = document.getElementById('observaciones_tienda');
    const inputLote = document.getElementById('lote_tienda');

    bloquearCamposDetallesTienda(false, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

    const btnEditar = document.querySelector('#modalDetallesPosicionTienda .btn-modal-editar');
    if (btnEditar) {
        btnEditar.textContent = 'Guardar Cambios';
        btnEditar.setAttribute('onclick', 'enviarFormularioActualizarTienda()');
    }
}

function enviarFormularioActualizarTienda() {
    const form = document.getElementById('formAgregarProductoPosicionTienda');
    if (form) {
        form.action = '../controller_tienda.php?accion=actualizar_detalle';
        const inputs = form.querySelectorAll('input, textarea');
        inputs.forEach(input => { input.disabled = false; });
        form.submit();
    }
}

// ==========================================
// 5. EVENTOS GLOBALES AL CARGAR LA PÁGINA
// ==========================================
document.addEventListener('DOMContentLoaded', function () {

    // --- RESUMEN DE CAJAS Y ESTIBAS (recalculado en tiempo real según el buscador) ---
    let ultimoFiltroBuscadoTienda = '';

    function actualizarResumenCajasEstibasTienda(filtro) {
        const url = '../controller_tienda.php?accion=resumen_busqueda' + (filtro ? '&busqueda=' + encodeURIComponent(filtro) : '');
        fetch(url)
            .then(response => response.json())
            .then(data => {
                const elCajas = document.getElementById('stat-cajas-tienda');
                const elEstibas = document.getElementById('stat-estibas-tienda');
                if (elCajas) elCajas.textContent = data.cajas;
                if (elEstibas) elEstibas.textContent = data.estibas;
            })
            .catch(error => console.error('Error al actualizar resumen de cajas/estibas de tienda:', error));
    }

    // --- BÚSQUEDA EN TIEMPO REAL (ubicación o SKU) + FILTRO POR ESTADO (Total/Libres/Ocupadas) ---
    const buscador = document.getElementById('buscador-tienda');
    let filtroEstadoActualTienda = 'total';

    function aplicarFiltrosTienda() {
        const filtro = buscador ? buscador.value.toLowerCase().trim() : '';
        const secciones = document.querySelectorAll('.seccion-tienda');

        secciones.forEach(seccion => {
            const tarjetas = seccion.querySelectorAll('.card-posicion');
            let hayCoincidencia = (filtro === '' && filtroEstadoActualTienda === 'total');

            tarjetas.forEach(tarjeta => {
                const textoUbicacion = tarjeta.textContent.toLowerCase();
                const skusAsignados = (tarjeta.dataset.sku || '').toLowerCase();
                const coincideTexto = filtro === '' || textoUbicacion.includes(filtro) || skusAsignados.includes(filtro);

                const esOcupada = tarjeta.classList.contains('ocupada');
                const coincideEstado =
                    filtroEstadoActualTienda === 'total' ||
                    (filtroEstadoActualTienda === 'libre' && !esOcupada) ||
                    (filtroEstadoActualTienda === 'ocupada' && esOcupada);

                const coincide = coincideTexto && coincideEstado;
                tarjeta.style.display = coincide ? '' : 'none';
                if (coincide) hayCoincidencia = true;
            });

            if (filtro === '' && filtroEstadoActualTienda === 'total') {
                seccion.style.display = '';
                const idSeccion = seccion.dataset.idSeccion;
                seccion.classList.toggle('colapsada', seccionesColapsadasManualmente.has(idSeccion));
            } else {
                seccion.style.display = hayCoincidencia ? '' : 'none';
                if (hayCoincidencia) seccion.classList.remove('colapsada');
            }
        });

        ultimoFiltroBuscadoTienda = filtro;

        const pillCajas = document.getElementById('pill-cajas-tienda');
        const pillEstibas = document.getElementById('pill-estibas-tienda');

        if (filtro) {
            if (pillCajas) pillCajas.style.display = 'inline-flex';
            if (pillEstibas) pillEstibas.style.display = 'inline-flex';
            actualizarResumenCajasEstibasTienda(filtro);
        } else {
            if (pillCajas) pillCajas.style.display = 'none';
            if (pillEstibas) pillEstibas.style.display = 'none';
        }
    }

    if (buscador) {
        buscador.addEventListener('input', aplicarFiltrosTienda);
    }

    // --- CLIC EN LOS PILLS DE ESTADO (Total / Libres / Ocupadas) PARA FILTRAR LA GRILLA ---
    document.querySelectorAll('#stats-tienda .stat-pill.stat-clicable').forEach(pill => {
        pill.addEventListener('click', function () {
            filtroEstadoActualTienda = this.dataset.filtroEstado || 'total';

            document.querySelectorAll('#stats-tienda .stat-pill.stat-clicable').forEach(p => p.classList.remove('activo'));
            this.classList.add('activo');

            aplicarFiltrosTienda();
        });
    });

    // --- REGLA DE EXCLUSIÓN MUTUA: CAJAS VS ESTIBA COMPLETA ---
    const inputCajas = document.getElementById('cantidad_cajas_tienda');
    const checkEstiba = document.getElementById('estiba_completa_tienda');

    if (inputCajas && checkEstiba) {
        checkEstiba.addEventListener('change', function () {
            if (this.disabled) return;
            if (this.checked) {
                inputCajas.value = '';
                inputCajas.disabled = true;
            } else {
                inputCajas.disabled = false;
            }
        });

        inputCajas.addEventListener('input', function () {
            if (this.disabled) return;
            if (this.value.trim() !== '') {
                checkEstiba.checked = false;
                checkEstiba.disabled = true;
            } else {
                checkEstiba.disabled = false;
            }
        });
    }

    // --- ESTADÍSTICAS DE OCUPACIÓN EN TIEMPO REAL ---
    function actualizarEstadisticasTienda() {
        fetch('../controller_tienda.php?accion=estadisticas')
            .then(response => response.json())
            .then(data => {
                const elTotal = document.getElementById('stat-total-tienda');
                const elLibres = document.getElementById('stat-libres-tienda');
                const elLibresPct = document.getElementById('stat-libres-pct-tienda');
                const elOcupadas = document.getElementById('stat-ocupadas-tienda');
                const elOcupadasPct = document.getElementById('stat-ocupadas-pct-tienda');

                if (elTotal) elTotal.textContent = data.total;
                if (elLibres) elLibres.textContent = data.libres;
                if (elLibresPct) elLibresPct.textContent = data.porcentaje_libres.toFixed(2);
                if (elOcupadas) elOcupadas.textContent = data.ocupadas;
                if (elOcupadasPct) elOcupadasPct.textContent = data.porcentaje_ocupadas.toFixed(2);
            })
            .catch(error => console.error('Error al actualizar estadísticas de tienda:', error));
    }

    if (document.getElementById('stats-tienda')) {
        setInterval(actualizarEstadisticasTienda, 15000);
        setInterval(function () {
            if (ultimoFiltroBuscadoTienda) actualizarResumenCajasEstibasTienda(ultimoFiltroBuscadoTienda);
        }, 15000);
    }

    // --- ALERTAS DINÁMICAS CON SWEETALERT2 ---
    const urlParams = new URLSearchParams(window.location.search);
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito) {
        let mensaje = '';
        if (exito === 'creada') mensaje = 'La posición ha sido creada exitosamente.';
        else if (exito === 'eliminada') mensaje = 'La posición ha sido eliminada correctamente.';
        else if (exito === 'detalle_registrado') mensaje = 'El producto ha sido agregado a la posición correctamente.';
        else if (exito === 'detalle_actualizado') mensaje = 'La información del producto ha sido actualizada correctamente.';
        else if (exito === 'detalle_eliminado') mensaje = 'El producto ha sido sacado de la posición correctamente.';
        else if (exito === 'seccion_creada') mensaje = 'La sección ha sido creada correctamente.';
        else if (exito === 'seccion_actualizada') mensaje = 'La sección ha sido actualizada correctamente.';
        else if (exito === 'seccion_eliminada') mensaje = 'La sección ha sido eliminada correctamente.';

        if (mensaje) {
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: mensaje,
                confirmButtonColor: '#2e7d32',
                timer: 2500,
                timerProgressBar: true
            });
        }
    }

    if (error) {
        let mensajeError = '';
        if (error === 'vacio') mensajeError = 'Por favor completa los campos obligatorios.';
        else if (error === 'duplicado') mensajeError = 'Esta ubicación ya se encuentra registrada en el sistema.';
        else if (error === 'seccion_duplicada') mensajeError = 'Ya existe una sección con ese nombre.';
        else if (error === 'sku_no_catalogado') mensajeError = 'Ese SKU no existe en el catálogo. Créalo primero en Administrar Productos → Agregar SKU.';
        else if (error === 'bd') mensajeError = 'Ocurrió un error al procesar la operación en la base de datos.';
        else mensajeError = 'Ocurrió un error inesperado.';

        Swal.fire({
            icon: 'error',
            title: 'Atención',
            text: mensajeError,
            confirmButtonColor: '#d33'
        });
    }

    if (exito || error) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});
