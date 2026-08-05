// ==========================================
// 1. MANEJO DE MODAL: CREAR POSICIÓN
// ==========================================
function abrirModalCrear() {
    const modal = document.getElementById('modalCrearPosicion');
    if (modal) modal.classList.add('active'); // O 'display: flex' según tu CSS de modales
}

function cerrarModalCrear() {
    const modal = document.getElementById('modalCrearPosicion');
    if (modal) {
        modal.classList.remove('active');
        // Limpiar formulario opcionalmente
        const form = modal.querySelector('form');
        if (form) form.reset();
    }
}


// ==========================================
// 2. MANEJO DE MODAL: DETALLES Y PRODUCTOS
// ==========================================
// Modificar la función abrirModalDetalles para controlar los botones según el estado
function abrirModalDetalles(posicion) {
    const modal = document.getElementById('modalDetallesPosicion');
    if (modal) {
        // 1. Rellenar datos visuales en la cabecera
        const lblUbicacion = document.getElementById('detalle_ubicacion');
        if (lblUbicacion) {
            lblUbicacion.textContent = posicion.ubicacion || 'Sin Ubicación';
        }

        // 2. Rellenar input oculto de ID
        const inputIdPosicion = document.getElementById('detalle_id_posicion_input');
        if (inputIdPosicion) {
            inputIdPosicion.value = posicion.id_posicion || '';
        }

        // 3. Referencias a inputs y botones
        const inputSku = document.getElementById('sku_producto');
        const inputCajas = document.getElementById('cantidad_cajas');
        const checkEstiba = document.getElementById('estiba_completa');
        const inputFecha = document.getElementById('fecha_vencimiento');
        const textObs = document.getElementById('observaciones');
        const inputLote = document.getElementById('lote');
        const lblAgregadoPor = document.getElementById('detalle_agregado_por');

        const btnAgregar = document.querySelector('.btn-modal-agregar');
        const btnEditar = document.querySelector('.btn-modal-editar');
        const btnEliminarDetalle = document.querySelector('.btn-modal-eliminar-detalle');

        // Limpiar formulario por defecto
        if (inputSku) inputSku.value = '';
        if (inputCajas) { inputCajas.value = ''; inputCajas.disabled = false; }
        if (checkEstiba) { checkEstiba.checked = false; checkEstiba.disabled = false; }
        if (inputFecha) inputFecha.value = '';
        if (textObs) textObs.value = '';
        if (inputLote) { inputLote.value = ''; inputLote.disabled = false; }
        if (lblAgregadoPor) { lblAgregadoPor.textContent = ''; lblAgregadoPor.style.display = 'none'; }

        // Resetear texto del botón editar por si quedó cambiado antes
        if (btnEditar) {
            btnEditar.textContent = 'Editar';
            btnEditar.setAttribute('onclick', 'habilitarEdicionDetalle()');
        }

        // 4. Consultar si ya tiene un detalle/producto registrado
        if (posicion.id_posicion) {
            const url = `../controller_posiciones.php?accion=obtener_detalle&id_posicion=${posicion.id_posicion}`;

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data && Object.keys(data).length > 0 && data.sku_producto) {
                        // Si tiene datos: Rellenar, bloquear campos y mostrar botones de Editar/Eliminar, ocultar Agregar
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

                        bloquearCamposDetalles(true, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

                        if (btnAgregar) btnAgregar.style.display = 'none';
                        if (btnEditar) btnEditar.style.display = 'inline-block';
                        if (btnEliminarDetalle) btnEliminarDetalle.style.display = 'inline-block';
                    } else {
                        // Si está libre: Mostrar solo Agregar, ocultar Editar y Eliminar
                        bloquearCamposDetalles(false, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

                        if (btnAgregar) btnAgregar.style.display = 'inline-block';
                        if (btnEditar) btnEditar.style.display = 'none';
                        if (btnEliminarDetalle) btnEliminarDetalle.style.display = 'none';
                    }
                })
                .catch(error => console.error('Error al consultar detalles:', error));
        }

        modal.classList.add('active');
    }
}

// Función de confirmación con SweetAlert2 para eliminar el contenido
function confirmarEliminarDetalle() {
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
            const form = document.getElementById('formAgregarProductoPosicion');
            if (form) {
                form.action = '../controller_posiciones.php?accion=eliminar_detalle';

                // Habilitar campos temporalmente para que el form los procese si fuera necesario
                const inputs = form.querySelectorAll('input, textarea');
                inputs.forEach(input => input.disabled = false);

                form.submit();
            }
        }
    });
}

function cerrarModalDetalles() {
    const modal = document.getElementById('modalDetallesPosicion');
    if (modal) modal.classList.remove('active');
}

// Función auxiliar para bloquear o desbloquear los inputs de detalles
function bloquearCamposDetalles(bloquear, sku, cajas, estiba, fecha, obs, lote) {
    if (sku) sku.disabled = bloquear;
    if (cajas) cajas.disabled = bloquear;
    if (estiba) estiba.disabled = bloquear;
    if (fecha) fecha.disabled = bloquear;
    if (obs) obs.disabled = bloquear;
    if (lote) lote.disabled = bloquear;
}

// Enviar formulario para guardar los productos de la posición
function enviarFormularioAgregar() {
    const form = document.getElementById('formAgregarProductoPosicion');
    
    if (form) {
        // Aseguramos la ruta del controlador y la acción exacta
        form.action = '../controller_posiciones.php?accion=agregar_detalle';

        // Habilitar temporalmente los inputs por si alguno estuviera bloqueado al hacer submit
        const inputs = form.querySelectorAll('input, textarea');
        inputs.forEach(input => {
            input.disabled = false;
        });

        form.submit();
    }
}

// Función que se ejecuta al hacer clic en el botón "Editar" del modal de detalles
function habilitarEdicionDetalle() {
    // 1. Desbloquear los inputs del formulario
    const inputSku = document.getElementById('sku_producto');
    const inputCajas = document.getElementById('cantidad_cajas');
    const checkEstiba = document.getElementById('estiba_completa');
    const inputFecha = document.getElementById('fecha_vencimiento');
    const textObs = document.getElementById('observaciones');
    const inputLote = document.getElementById('lote');

    bloquearCamposDetalles(false, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

    // 2. Cambiar el botón "Editar" a "Guardar Cambios" y redirigir su acción al update
    const btnEditar = document.querySelector('.btn-modal-editar');
    if (btnEditar) {
        btnEditar.textContent = 'Guardar Cambios';
        btnEditar.setAttribute('onclick', 'enviarFormularioActualizar()');
    }
}

// Enviar el formulario para actualizar (UPDATE) en lugar de crear un duplicado
function enviarFormularioActualizar() {
    const form = document.getElementById('formAgregarProductoPosicion');
    
    if (form) {
        // Apuntar a la acción de actualizar en el controlador
        form.action = '../controller_posiciones.php?accion=actualizar_detalle';

        // Habilitar todos los inputs para asegurarnos de que sus valores viajen en el POST
        const inputs = form.querySelectorAll('input, textarea');
        inputs.forEach(input => {
            input.disabled = false;
        });

        form.submit();
    }
}

// ==========================================
// 3. EVENTOS GLOBALES AL CARGAR LA PÁGINA
// ==========================================
document.addEventListener('DOMContentLoaded', function () {

    // --- RESUMEN DE CAJAS Y ESTIBAS (recalculado en tiempo real según el buscador) ---
    let ultimoFiltroBuscado = '';

    function actualizarResumenCajasEstibas(filtro) {
        const url = '../controller_posiciones.php?accion=resumen_busqueda' + (filtro ? '&busqueda=' + encodeURIComponent(filtro) : '');
        fetch(url)
            .then(response => response.json())
            .then(data => {
                const elCajas = document.getElementById('stat-cajas');
                const elEstibas = document.getElementById('stat-estibas');
                if (elCajas) elCajas.textContent = data.cajas;
                if (elEstibas) elEstibas.textContent = data.estibas;
            })
            .catch(error => console.error('Error al actualizar resumen de cajas/estibas:', error));
    }

    // --- BÚSQUEDA EN TIEMPO REAL (por ubicación o por SKU asignado) + FILTRO POR ESTADO (Total/Libres/Ocupadas) ---
    const buscador = document.getElementById('buscador-posiciones');
    let filtroEstadoActual = 'total';

    function aplicarFiltrosPosiciones() {
        const filtro = buscador ? buscador.value.toLowerCase().trim() : '';
        const tarjetas = document.querySelectorAll('.card-posicion');

        tarjetas.forEach(tarjeta => {
            const textoUbicacion = tarjeta.textContent.toLowerCase();
            const skusAsignados = (tarjeta.dataset.sku || '').toLowerCase();
            const coincideTexto = !filtro || textoUbicacion.includes(filtro) || skusAsignados.includes(filtro);

            const esOcupada = tarjeta.classList.contains('ocupada');
            const coincideEstado =
                filtroEstadoActual === 'total' ||
                (filtroEstadoActual === 'libre' && !esOcupada) ||
                (filtroEstadoActual === 'ocupada' && esOcupada);

            tarjeta.style.display = (coincideTexto && coincideEstado) ? '' : 'none';
        });

        ultimoFiltroBuscado = filtro;

        const pillCajas = document.getElementById('pill-cajas');
        const pillEstibas = document.getElementById('pill-estibas');

        if (filtro) {
            if (pillCajas) pillCajas.style.display = 'inline-flex';
            if (pillEstibas) pillEstibas.style.display = 'inline-flex';
            actualizarResumenCajasEstibas(filtro);
        } else {
            if (pillCajas) pillCajas.style.display = 'none';
            if (pillEstibas) pillEstibas.style.display = 'none';
        }
    }

    if (buscador) {
        buscador.addEventListener('input', aplicarFiltrosPosiciones);
    }

    // --- CLIC EN LOS PILLS DE ESTADO (Total / Libres / Ocupadas) PARA FILTRAR LA GRILLA ---
    document.querySelectorAll('.stat-pill.stat-clicable').forEach(pill => {
        pill.addEventListener('click', function () {
            filtroEstadoActual = this.dataset.filtroEstado || 'total';

            document.querySelectorAll('.stat-pill.stat-clicable').forEach(p => p.classList.remove('activo'));
            this.classList.add('activo');

            aplicarFiltrosPosiciones();
        });
    });

    // --- ESTADÍSTICAS DE OCUPACIÓN EN TIEMPO REAL ---
    function actualizarEstadisticasPosiciones() {
        fetch('../controller_posiciones.php?accion=estadisticas')
            .then(response => response.json())
            .then(data => {
                const elTotal = document.getElementById('stat-total');
                const elLibres = document.getElementById('stat-libres');
                const elLibresPct = document.getElementById('stat-libres-pct');
                const elOcupadas = document.getElementById('stat-ocupadas');
                const elOcupadasPct = document.getElementById('stat-ocupadas-pct');

                if (elTotal) elTotal.textContent = data.total;
                if (elLibres) elLibres.textContent = data.libres;
                if (elLibresPct) elLibresPct.textContent = data.porcentaje_libres;
                if (elOcupadas) elOcupadas.textContent = data.ocupadas;
                if (elOcupadasPct) elOcupadasPct.textContent = data.porcentaje_ocupadas;
            })
            .catch(error => console.error('Error al actualizar estadísticas de posiciones:', error));
    }

    if (document.getElementById('stats-posiciones')) {
        setInterval(actualizarEstadisticasPosiciones, 15000);
        setInterval(function () {
            if (ultimoFiltroBuscado) actualizarResumenCajasEstibas(ultimoFiltroBuscado);
        }, 15000);
    }

    // --- REGLA DE EXCLUSIÓN MUTUA: CAJAS VS ESTIBA COMPLETA ---
    const inputCajas = document.getElementById('cantidad_cajas');
    const checkEstiba = document.getElementById('estiba_completa');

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

    // --- ALERTAS DINÁMICAS CON SWEETALERT2 ---
    const urlParams = new URLSearchParams(window.location.search);
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');
    

    if (exito) {
        let mensaje = '';
        if (exito === 'creada') mensaje = 'La posición ha sido creada exitosamente.';
        else if (exito === 'eliminada') mensaje = 'La posición ha sido eliminada correctamente.';
        else if (exito === 'detalle_registrado') mensaje = 'La estiba ha sido agregada a la posición correctamente.';
        else if (exito === 'detalle_actualizado') mensaje = 'La información de la estiba ha sido actualizada correctamente.';
        else if (exito === 'detalle_eliminado') mensaje = 'La estiba de la posición ha sido eliminada correctamente.';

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
        else if (error === 'bd') mensajeError = 'Ocurrió un error al procesar la operación en la base de datos.';
        else mensajeError = 'Ocurrió un error inesperado.';

        Swal.fire({
            icon: 'error',
            title: 'Atención',
            text: mensajeError,
            confirmButtonColor: '#d33'
        });
    }

    // Limpiar los parámetros de la URL para que la alerta no se repita al recargar
    if (exito || error) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});