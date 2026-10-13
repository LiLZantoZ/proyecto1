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
// 1.1 MANEJO DE MODAL: EDITAR POSICIÓN
// ==========================================
function abrirModalEditar(posicion) {
    const modal = document.getElementById('modalEditarPosicion');
    if (!modal) return;

    document.getElementById('editar_id_posicion').value = posicion.id_posicion || '';
    document.getElementById('editar_ubicacion').value = posicion.ubicacion || '';
    document.getElementById('editar_pasillo').value = posicion.pasillo || '';
    document.getElementById('editar_seccion').value = posicion.seccion_fisica || '';
    document.getElementById('editar_estado').value = posicion.estado || 'Disponible';

    modal.classList.add('active');
}

function cerrarModalEditar() {
    const modal = document.getElementById('modalEditarPosicion');
    if (modal) modal.classList.remove('active');
}

// ==========================================
// 1.2 MANEJO DE MODAL: IMPORTAR POSICIONES DESDE EXCEL
// ==========================================
function abrirModalImportar() {
    const modal = document.getElementById('modalImportarPosiciones');
    if (modal) modal.classList.add('active');
}

function cerrarModalImportar() {
    const modal = document.getElementById('modalImportarPosiciones');
    if (modal) {
        modal.classList.remove('active');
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
        // Puede no existir: solo se dibuja si el usuario además puede eliminar productos
        const btnLlevarPicking = document.querySelector('.btn-modal-llevar-picking');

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
                        if (btnLlevarPicking) btnLlevarPicking.style.display = 'inline-block';
                    } else {
                        // Si está libre: Mostrar solo Agregar, ocultar Editar y Eliminar
                        bloquearCamposDetalles(false, inputSku, inputCajas, checkEstiba, inputFecha, textObs, inputLote);

                        if (btnAgregar) btnAgregar.style.display = 'inline-block';
                        if (btnEditar) btnEditar.style.display = 'none';
                        if (btnEliminarDetalle) btnEliminarDetalle.style.display = 'none';
                        if (btnLlevarPicking) btnLlevarPicking.style.display = 'none';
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

// Llevar a picking: la estiba sale de la posición Y su registro sale de Administrar Productos.
// Se avisa lo segundo de forma explícita porque es lo que la diferencia de "Sacar Estiba" y no
// hay forma de deshacerlo desde esta pantalla.
function confirmarLlevarAPicking() {
    Swal.fire({
        title: '¿Llevar esta estiba a picking?',
        html: 'La posición queda <strong>libre</strong> y el producto <strong>sale del listado ' +
              'de Administrar Productos</strong>.<br><br>Se retira un solo registro: el de esta ' +
              'estiba, no los demás del mismo SKU y lote.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, llevar a picking',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            const form = document.getElementById('formAgregarProductoPosicion');
            if (form) {
                form.action = '../controller_posiciones.php?accion=llevar_a_picking';
                // Los campos van deshabilitados mientras se ve el detalle: se habilitan para que
                // el form se envíe completo, igual que hace confirmarEliminarDetalle().
                form.querySelectorAll('input, textarea').forEach(input => input.disabled = false);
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

        // El botón "Agregar Estiba" es type="button" (no submit), así que form.submit() salta
        // por completo la validación nativa de los `required` — hay que revisar a mano antes
        // de enviar. Solo se puede agregar la estiba si el SKU, el lote y la fecha de
        // vencimiento están completos.
        const sku = document.getElementById('sku_producto');
        const lote = document.getElementById('lote');
        const fecha = document.getElementById('fecha_vencimiento');
        if (!sku?.value.trim() || !lote?.value.trim() || !fecha?.value.trim()) {
            Swal.fire({
                icon: 'warning',
                title: 'Faltan datos',
                text: 'Para agregar una estiba se requieren el SKU, el lote y la fecha de vencimiento del producto.',
                confirmButtonColor: '#2e7d32'
            });
            return;
        }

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

    // --- GRILLA DE POSICIONES: BÚSQUEDA SERVER-SIDE EN 3 PARTES + PAGINACIÓN + FILTRO DE ESTADO ---
    // (más de 6000 posiciones reales tras cargar el layout de bodega — ya no se puede renderizar
    // todo de una vez y filtrar el DOM completo en cada tecla, como se hacía con las 9 originales)
    const contenedorTarjetas = document.getElementById('contenedor-posiciones');
    const buscadorPasillo = document.getElementById('buscador-pasillo');
    const buscadorSeccion = document.getElementById('buscador-seccion');
    const buscadorUbicacion = document.getElementById('buscador-ubicacion');
    const textoPaginacion = document.getElementById('paginacion-texto');
    const btnPaginaAnterior = document.getElementById('btn-pagina-anterior');
    const btnPaginaSiguiente = document.getElementById('btn-pagina-siguiente');

    // Arrancan sincronizadas con lo que ya renderizó PHP (no en 1/1 a secas) — si no, "Siguiente"
    // no hace nada la primera vez porque paginaActual < totalPaginas da falso.
    let paginaActual = typeof POSICIONES_PAGINA_ACTUAL !== 'undefined' ? POSICIONES_PAGINA_ACTUAL : 1;
    let totalPaginas = typeof POSICIONES_TOTAL_PAGINAS !== 'undefined' ? POSICIONES_TOTAL_PAGINAS : 1;
    let filtroEstadoActual = 'total';
    let temporizadorBusquedaPosiciones;

    function escaparHtmlPosicion(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    function formatearFechaPosicion(fecha) {
        if (!fecha) return 'N/A';
        const partes = String(fecha).split(/[- T]/);
        if (partes.length < 3) return 'N/A';
        return `${partes[2]}/${partes[1]}/${partes[0]}`;
    }

    function renderizarTarjetasPosiciones(filas) {
        if (!filas.length) {
            contenedorTarjetas.innerHTML = '<p class="sin-registros">No hay posiciones que coincidan con la búsqueda.</p>';
            return;
        }

        contenedorTarjetas.innerHTML = filas.map(pos => {
            const tieneDatos = !!pos.skus_asignados;
            const ocupadaClase = tieneDatos ? ' ocupada' : '';
            // Mismo criterio que el render de PHP en posiciones.php: el color de la tarjeta y
            // la marca de agua salen del estado del producto guardado en la posicion.
            // 'Disponible' (o una posicion sin producto enlazado) queda verde y sin marca.
            const estadoPos = tieneDatos ? (pos.estado_producto || '') : '';
            const estadoPosAnormal = estadoPos !== '' && estadoPos !== 'Disponible';
            const claseEstadoPos = estadoPosAnormal
                ? ' estado-' + estadoPos.toLowerCase().replace(/ /g, '-')
                : '';
            const marcaAguaHtml = estadoPosAnormal
                ? `<span class="marca-agua-estado" aria-hidden="true">${escaparHtmlPosicion(estadoPos)}</span>`
                : '';

            const cajasTexto = pos.estiba_completa == 1
                ? 'Estiba completa'
                : escaparHtmlPosicion(pos.cantidad_cajas || 'N/A');

            let subtitulo = '';
            if (pos.pasillo || pos.seccion_fisica) {
                const partesUbi = [];
                if (pos.pasillo) partesUbi.push('Pasillo ' + escaparHtmlPosicion(pos.pasillo));
                if (pos.seccion_fisica) partesUbi.push('Sección ' + escaparHtmlPosicion(pos.seccion_fisica));
                subtitulo = `<span class="label-posicion-pasillo">${partesUbi.join(' · ')}</span>`;
            }

            return `
                <article class="card-posicion${ocupadaClase}${claseEstadoPos}" data-id="${pos.id_posicion}">
                    ${POSICIONES_PUEDE_EDITAR ? `<button type="button" class="btn-editar-posicion" title="Editar posición" data-id="${pos.id_posicion}"><i class="fa-solid fa-pen-to-square"></i></button>` : ''}
                    <div class="slots-grid">
                        <div class="slot-box slot-dato">
                            ${tieneDatos ? `<span class="slot-label">SKU</span><span class="slot-valor">${escaparHtmlPosicion(pos.skus_asignados)}</span>` : ''}
                        </div>
                        <div class="slot-box slot-dato">
                            ${tieneDatos ? `<span class="slot-label">Cajas</span><span class="slot-valor">${cajasTexto}</span>` : ''}
                        </div>
                        <div class="slot-box slot-dato">
                            ${tieneDatos ? `<span class="slot-label">Lote</span><span class="slot-valor">${escaparHtmlPosicion(pos.lote || 'N/A')}</span>` : ''}
                        </div>
                        <div class="slot-box slot-dato">
                            ${tieneDatos ? `<span class="slot-label">Vence</span><span class="slot-valor">${formatearFechaPosicion(pos.fecha_vencimiento)}</span>` : ''}
                        </div>
                    </div>
                    ${marcaAguaHtml}
                    <footer class="label-posicion">
                        ${escaparHtmlPosicion(pos.ubicacion)}
                        ${subtitulo}
                    </footer>
                </article>
            `;
        }).join('');
    }

    function cargarPaginaPosiciones(pagina) {
        const params = new URLSearchParams({
            accion: 'obtener_pagina',
            pagina: pagina,
            pasillo: buscadorPasillo ? buscadorPasillo.value.trim() : '',
            seccion: buscadorSeccion ? buscadorSeccion.value.trim() : '',
            ubicacion: buscadorUbicacion ? buscadorUbicacion.value.trim() : '',
            estado: filtroEstadoActual
        });

        fetch(`../controller_posiciones.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                paginaActual = data.pagina_actual;
                totalPaginas = data.total_paginas;
                POSICIONES_FILAS_ACTUALES = data.filas;

                renderizarTarjetasPosiciones(data.filas);
                if (textoPaginacion) textoPaginacion.textContent = `Página ${paginaActual} de ${totalPaginas} (${data.total} posiciones)`;
                if (btnPaginaAnterior) btnPaginaAnterior.disabled = paginaActual <= 1;
                if (btnPaginaSiguiente) btnPaginaSiguiente.disabled = paginaActual >= totalPaginas;

                actualizarResumenCajasEstibas();
            })
            .catch(error => console.error('Error al cargar la página de posiciones:', error));
    }

    // --- RESUMEN DE CAJAS Y ESTIBAS (recalculado en tiempo real según los 3 buscadores + estado) ---
    function actualizarResumenCajasEstibas() {
        const params = new URLSearchParams({
            accion: 'resumen_busqueda',
            pasillo: buscadorPasillo ? buscadorPasillo.value.trim() : '',
            seccion: buscadorSeccion ? buscadorSeccion.value.trim() : '',
            ubicacion: buscadorUbicacion ? buscadorUbicacion.value.trim() : '',
            estado: filtroEstadoActual
        });
        const hayFiltro = (buscadorPasillo && buscadorPasillo.value.trim()) ||
                           (buscadorSeccion && buscadorSeccion.value.trim()) ||
                           (buscadorUbicacion && buscadorUbicacion.value.trim());

        const pillCajas = document.getElementById('pill-cajas');
        const pillEstibas = document.getElementById('pill-estibas');

        if (!hayFiltro) {
            if (pillCajas) pillCajas.style.display = 'none';
            if (pillEstibas) pillEstibas.style.display = 'none';
            return;
        }

        if (pillCajas) pillCajas.style.display = 'inline-flex';
        if (pillEstibas) pillEstibas.style.display = 'inline-flex';

        fetch(`../controller_posiciones.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                const elCajas = document.getElementById('stat-cajas');
                const elEstibas = document.getElementById('stat-estibas');
                if (elCajas) elCajas.textContent = data.cajas;
                if (elEstibas) elEstibas.textContent = data.estibas;
            })
            .catch(error => console.error('Error al actualizar resumen de cajas/estibas:', error));
    }

    [buscadorPasillo, buscadorSeccion, buscadorUbicacion].forEach(input => {
        if (!input) return;
        input.addEventListener('input', function () {
            clearTimeout(temporizadorBusquedaPosiciones);
            temporizadorBusquedaPosiciones = setTimeout(() => cargarPaginaPosiciones(1), 300);
        });
    });

    if (btnPaginaAnterior) {
        btnPaginaAnterior.addEventListener('click', () => { if (paginaActual > 1) cargarPaginaPosiciones(paginaActual - 1); });
    }
    if (btnPaginaSiguiente) {
        btnPaginaSiguiente.addEventListener('click', () => { if (paginaActual < totalPaginas) cargarPaginaPosiciones(paginaActual + 1); });
    }

    // --- CLIC EN LOS PILLS DE ESTADO (Total / Libres / Ocupadas) PARA FILTRAR LA GRILLA ---
    document.querySelectorAll('.stat-pill.stat-clicable').forEach(pill => {
        pill.addEventListener('click', function () {
            filtroEstadoActual = this.dataset.filtroEstado || 'total';

            document.querySelectorAll('.stat-pill.stat-clicable').forEach(p => p.classList.remove('activo'));
            this.classList.add('activo');

            // La vista de plano escucha este aviso para atenuar las celdas que no calzan, en vez
            // de quitarlas: sacar celdas deformaría el rack, que es lo único que el plano aporta.
            // Se avisa siempre (aunque no haya plano) para no tener que preguntar si existe.
            document.dispatchEvent(new CustomEvent('posiciones:filtro-estado', {
                detail: { estado: filtroEstadoActual }
            }));

            // En el plano no hay páginas que recargar: se ve el pasillo completo.
            if (document.body.classList.contains('vista-plano')) return;

            cargarPaginaPosiciones(1);
        });
    });

    // --- CLIC EN UNA TARJETA (delegado: sirve tanto para las que renderizó PHP como las de AJAX) ---
    if (contenedorTarjetas) {
        contenedorTarjetas.addEventListener('click', function (e) {
            // El ícono de editar va primero: es un botón anidado dentro de la tarjeta y no debe
            // también disparar el modal de Detalles.
            const btnEditar = e.target.closest('.btn-editar-posicion');
            if (btnEditar) {
                const idEditar = parseInt(btnEditar.dataset.id, 10);
                const posicionEditar = POSICIONES_FILAS_ACTUALES.find(p => parseInt(p.id_posicion, 10) === idEditar);
                if (posicionEditar) abrirModalEditar(posicionEditar);
                return;
            }

            const tarjeta = e.target.closest('.card-posicion');
            if (!tarjeta) return;
            const id = parseInt(tarjeta.dataset.id, 10);
            const posicion = POSICIONES_FILAS_ACTUALES.find(p => parseInt(p.id_posicion, 10) === id);
            if (posicion) abrirModalDetalles(posicion);
        });
    }

    // --- CUPO DEL FORMATO CONCILIADOR (aviso en vivo dentro del modal de agregar estiba) ---
    // Una estiba solo se puede ubicar si ese producto exacto (SKU + lote + vencimiento) fue
    // registrado en el conciliador, y como maximo tantas veces como registros tenga. Esto avisa
    // antes de enviar; la validacion de verdad la hace el controlador.
    const inputCupoSku = document.getElementById('sku_producto');
    const inputCupoLote = document.getElementById('lote');
    const inputCupoVenc = document.getElementById('fecha_vencimiento');
    const filaCupo = document.getElementById('fila-cupo-conciliador');
    const textoCupo = document.getElementById('texto-cupo-conciliador');
    let temporizadorCupo;

    function consultarCupoConciliador() {
        if (!filaCupo || !textoCupo) return;

        const sku = (inputCupoSku?.value || '').trim();
        const lote = (inputCupoLote?.value || '').trim();
        const venc = (inputCupoVenc?.value || '').trim();

        // Los tres datos definen el cupo: sin alguno no hay nada que consultar todavia.
        if (!sku || !lote || !venc) {
            filaCupo.style.display = 'none';
            return;
        }

        const params = new URLSearchParams({
            accion: 'consultar_cupo',
            sku: sku,
            lote: lote,
            fecha_vencimiento: venc
        });

        fetch(`../controller_posiciones.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                filaCupo.style.display = '';

                if (!data || data.cupo === 0) {
                    textoCupo.textContent = 'Sin registro en el Formato Conciliador: todavía no se puede ubicar este producto.';
                    textoCupo.style.color = '#c62828';
                    return;
                }

                if (data.disponibles <= 0) {
                    textoCupo.textContent = `Cupo agotado: las ${data.cupo} estiba(s) registradas ya están ubicadas.`;
                    textoCupo.style.color = '#c62828';
                    return;
                }

                textoCupo.textContent = `Quedan ${data.disponibles} de ${data.cupo} estiba(s) registradas por ubicar.`;
                textoCupo.style.color = '#2e7d32';
            })
            .catch(error => {
                console.error('Error al consultar el cupo del conciliador:', error);
                filaCupo.style.display = 'none';
            });
    }

    function programarConsultaCupo() {
        clearTimeout(temporizadorCupo);
        temporizadorCupo = setTimeout(consultarCupoConciliador, 300);
    }

    [inputCupoSku, inputCupoLote, inputCupoVenc].forEach(input => {
        input?.addEventListener('input', programarConsultaCupo);
        input?.addEventListener('change', programarConsultaCupo);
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
                if (elLibresPct) elLibresPct.textContent = data.porcentaje_libres.toFixed(2);
                if (elOcupadas) elOcupadas.textContent = data.ocupadas;
                if (elOcupadasPct) elOcupadasPct.textContent = data.porcentaje_ocupadas.toFixed(2);

                // Contadores de las píldoras por estado de producto. Se recorre lo que manda el
                // backend (no una lista fija acá) para que sumar un estado nuevo no pida tocar
                // este archivo: el id del <span> es stat-estado- + el mismo slug del filtro.
                Object.entries(data.por_estado || {}).forEach(([slug, cantidad]) => {
                    const elEstado = document.getElementById(`stat-estado-${slug}`);
                    if (elEstado) elEstado.textContent = cantidad;
                });
            })
            .catch(error => console.error('Error al actualizar estadísticas de posiciones:', error));
    }

    if (document.getElementById('stats-posiciones')) {
        setInterval(actualizarEstadisticasPosiciones, 15000);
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
        else if (exito === 'actualizada') mensaje = 'La posición ha sido actualizada correctamente.';
        else if (exito === 'eliminada') mensaje = 'La posición ha sido eliminada correctamente.';
        else if (exito === 'detalle_registrado') mensaje = 'La estiba ha sido agregada a la posición correctamente.';
        else if (exito === 'detalle_actualizado') mensaje = 'La información de la estiba ha sido actualizada correctamente.';
        else if (exito === 'detalle_eliminado') mensaje = 'La estiba de la posición ha sido eliminada correctamente.';
        else if (exito === 'ubicaciones_importadas') {
            const creadas = urlParams.get('creadas') || 0;
            const actualizadas = urlParams.get('actualizadas') || 0;
            mensaje = `Importación completa: ${creadas} posiciones creadas, ${actualizadas} actualizadas.`;
        }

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
        else if (error === 'duplicado') mensajeError = 'Ya existe una posición con esa combinación de ubicación, pasillo y sección.';
        else if (error === 'archivo') mensajeError = 'No se recibió ningún archivo.';
        else if (error === 'formato') mensajeError = 'El archivo debe ser .xlsx o .xls.';
        else if (error === 'sin_datos') mensajeError = 'El archivo no tiene filas válidas para importar.';
        else if (error === 'lectura') mensajeError = 'No se pudo leer el archivo Excel. Verifica que no esté dañado.';
        else if (error === 'sku_no_catalogado') mensajeError = 'Ese SKU no existe en el catálogo. Créalo primero en Administrar Productos → Agregar SKU.';
        else if (error === 'sin_registro_conciliador') mensajeError = 'Ese producto (SKU, lote y vencimiento) no está registrado en el Formato Conciliador. Regístralo primero y vuelve a intentarlo.';
        else if (error === 'cupo_conciliador_agotado') mensajeError = 'Ya se ubicaron todas las estibas de ese producto registradas en el Formato Conciliador. Para guardar otra, primero hay que registrarla ahí.';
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