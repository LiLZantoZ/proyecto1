// Funciones del Modal Crear
function abrirModalCrear() {
    const modal = document.getElementById('modalCrearProducto');
    if (modal) {
        if (typeof window.reiniciarFormularioCrearProducto === 'function') {
            window.reiniciarFormularioCrearProducto();
        }
        modal.classList.add('active');
    }
}

function cerrarModalCrear() {
    const modal = document.getElementById('modalCrearProducto');
    if (modal) modal.classList.remove('active');
}

// Funciones del Modal Kardex (historial de movimientos de un SKU)
let kardexSkuActual = null;

function abrirModalKardex(sku, nombreProducto) {
    kardexSkuActual = sku;
    const modal = document.getElementById('modalKardex');
    if (!modal) return;

    document.getElementById('kardex_sku').textContent = sku;
    document.getElementById('kardex_nombre').textContent = nombreProducto ? `— ${nombreProducto}` : '';
    document.getElementById('kardex_fecha_inicio').value = '';
    document.getElementById('kardex_fecha_fin').value = '';

    modal.classList.add('active');
    cargarKardex();
}

function cerrarModalKardex() {
    const modal = document.getElementById('modalKardex');
    if (modal) modal.classList.remove('active');
    kardexSkuActual = null;
}

function filtrarKardex() {
    cargarKardex();
}

function cargarKardex() {
    if (!kardexSkuActual) return;

    const tbody = document.getElementById('kardex-tbody');
    tbody.innerHTML = '<tr><td colspan="5" class="sin-registros">Cargando...</td></tr>';

    const fechaInicio = document.getElementById('kardex_fecha_inicio').value;
    const fechaFin = document.getElementById('kardex_fecha_fin').value;

    const params = new URLSearchParams({ accion: 'kardex_por_sku', sku: kardexSkuActual });
    if (fechaInicio) params.set('fecha_inicio', fechaInicio);
    if (fechaFin) params.set('fecha_fin', fechaFin);

    fetch(`${BASE_URL}/modules/productos/controller_productos.php?${params.toString()}`)
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="5" class="sin-registros">${data.message || 'No se pudo cargar el kardex.'}</td></tr>`;
                document.getElementById('kardex_saldo_actual').textContent = '0';
                return;
            }

            document.getElementById('kardex_saldo_actual').textContent = data.saldo_actual;

            if (!data.movimientos || data.movimientos.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="sin-registros">No hay movimientos registrados para este SKU todavía.</td></tr>';
                return;
            }

            tbody.innerHTML = data.movimientos.map(mov => {
                const tipoClase = mov.tipo_movimiento === 'Ingreso' ? 'ingreso' : 'salida';
                const descripcion = mov.observaciones || 'Sin detalle registrado';
                return `
                    <tr>
                        <td>${formatearFechaKardex(mov.fecha_movimiento)}</td>
                        <td><span class="badge-movimiento ${tipoClase}">${mov.tipo_movimiento}</span></td>
                        <td>${descripcion}</td>
                        <td>${mov.ubicacion || 'N/A'}</td>
                        <td>${mov.nombreCompleto || 'N/A'}</td>
                    </tr>
                `;
            }).join('');
        })
        .catch(() => {
            tbody.innerHTML = '<tr><td colspan="5" class="sin-registros">Error al cargar el kardex.</td></tr>';
        });
}

function formatearFechaKardex(fechaMysql) {
    if (!fechaMysql) return 'N/A';
    const [fecha, hora] = fechaMysql.split(' ');
    const [anio, mes, dia] = fecha.split('-');
    return `${dia}/${mes}/${anio} ${hora ? hora.substring(0, 5) : ''}`;
}

// Autocompletar Nombre del Producto y Contenido Neto desde el catálogo de SKU (modules/catalogo_sku)
// a medida que se escribe el SKU. Esos dos campos son de solo lectura: el catálogo es la única
// fuente de esos datos, no se escriben a mano. Se usa tanto en "Agregar Nuevo Producto" como en
// "Editar Producto" (si se cambia el SKU al editar, el nombre y el cont. neto se actualizan solos).
function configurarAutocompletadoSku(inputSku, inputNombre, inputContNeto, estadoSku) {
    let skuValidado = false;
    let temporizadorBusqueda;

    function limpiarAutocompletado(mensaje, colorMensaje) {
        inputNombre.value = '';
        inputContNeto.value = '';
        skuValidado = false;
        if (estadoSku) {
            estadoSku.textContent = mensaje || '';
            estadoSku.style.color = colorMensaje || '#888';
        }
    }

    function buscarSku() {
        const sku = inputSku.value.trim();
        if (!sku) {
            limpiarAutocompletado('');
            return;
        }

        if (estadoSku) {
            estadoSku.textContent = 'Buscando SKU...';
            estadoSku.style.color = '#888';
        }

        fetch(`${BASE_URL}/modules/catalogo_sku/controller_catalogo_sku.php?accion=obtener_por_sku&sku=${encodeURIComponent(sku)}`)
            .then(response => response.json())
            .then(data => {
                if (inputSku.value.trim() !== sku) return; // el usuario ya siguió escribiendo, esta respuesta quedó obsoleta

                if (data.encontrado) {
                    inputNombre.value = data.nombre_producto || '';
                    inputContNeto.value = data.cont_neto || '';
                    skuValidado = true;
                    if (estadoSku) {
                        estadoSku.textContent = '';
                    }
                } else {
                    limpiarAutocompletado('Ese SKU no existe en el catálogo. Créalo primero con el botón "Agregar SKU".', '#d32f2f');
                }
            })
            .catch(() => {
                limpiarAutocompletado('No se pudo consultar el catálogo de SKU.', '#d32f2f');
            });
    }

    inputSku.addEventListener('input', function () {
        clearTimeout(temporizadorBusqueda);
        skuValidado = false;
        temporizadorBusqueda = setTimeout(buscarSku, 400);
    });

    return {
        estaValidado: () => skuValidado,
        marcarValidado: () => { skuValidado = true; },
        cancelarBusqueda: () => clearTimeout(temporizadorBusqueda),
        limpiar: limpiarAutocompletado,
    };
}

// Instancia para "Agregar Nuevo Producto"
const autocompletadoCrear = (function () {
    const inputSku = document.getElementById('crear_sku');
    const inputNombre = document.getElementById('crear_nombre');
    const inputContNeto = document.getElementById('crear_cont_neto');
    const estadoSku = document.getElementById('crear_sku_estado');
    const botonGuardar = document.querySelector('#modalCrearProducto .btn-guardar-modal');

    if (!inputSku || !inputNombre || !inputContNeto) return null;

    const control = configurarAutocompletadoSku(inputSku, inputNombre, inputContNeto, estadoSku);

    // Se expone para que abrirModalCrear() empiece siempre con el formulario limpio
    // (si no, quedaría el SKU/nombre de la última vez que se abrió el modal)
    window.reiniciarFormularioCrearProducto = function () {
        control.cancelarBusqueda();
        inputSku.value = '';
        control.limpiar('');
    };

    if (botonGuardar) {
        botonGuardar.closest('form').addEventListener('submit', function (evento) {
            if (!control.estaValidado()) {
                evento.preventDefault();
                if (estadoSku) {
                    estadoSku.textContent = 'Escribe un SKU válido y espera a que se complete el nombre.';
                    estadoSku.style.color = '#d32f2f';
                }
            }
        });
    }

    return control;
})();

// Instancia para "Editar Producto"
const autocompletadoEditar = (function () {
    const inputSku = document.getElementById('edit_sku');
    const inputNombre = document.getElementById('edit_nombre_producto');
    const inputContNeto = document.getElementById('edit_cont_neto');
    const estadoSku = document.getElementById('edit_sku_estado');
    const botonGuardar = document.querySelector('#modalEditarProducto .btn-guardar-modal');

    if (!inputSku || !inputNombre || !inputContNeto) return null;

    const control = configurarAutocompletadoSku(inputSku, inputNombre, inputContNeto, estadoSku);

    if (botonGuardar) {
        botonGuardar.closest('form').addEventListener('submit', function (evento) {
            if (!control.estaValidado()) {
                evento.preventDefault();
                if (estadoSku) {
                    estadoSku.textContent = 'Escribe un SKU válido y espera a que se complete el nombre.';
                    estadoSku.style.color = '#d32f2f';
                }
            }
        });
    }

    return control;
})();

// Funciones del Modal Editar
function abrirModalEditar(producto) {
    const modal = document.getElementById('modalEditarProducto');
    if (modal) {
        if (document.getElementById('edit_id')) document.getElementById('edit_id').value = producto.id;
        if (document.getElementById('edit_sku')) document.getElementById('edit_sku').value = producto.Sku;
        if (document.getElementById('edit_nombre_producto')) document.getElementById('edit_nombre_producto').value = producto.nombre_producto;
        if (document.getElementById('edit_lote')) document.getElementById('edit_lote').value = producto.lote || '';
        if (document.getElementById('edit_fecha_vencimiento')) document.getElementById('edit_fecha_vencimiento').value = producto.fecha_vencimiento || '';
        if (document.getElementById('edit_estado')) document.getElementById('edit_estado').value = producto.estado || '';
        if (document.getElementById('edit_cont_neto')) document.getElementById('edit_cont_neto').value = producto.cont_neto || '';

        // El SKU con el que se abre el modal ya es válido (viene de un producto real): se marca
        // como validado sin disparar una búsqueda de red. Si el usuario cambia el SKU, el listener
        // de configurarAutocompletadoSku toma el control y vuelve a autocompletar nombre/cont. neto.
        if (autocompletadoEditar) {
            autocompletadoEditar.cancelarBusqueda();
            autocompletadoEditar.marcarValidado();
            const estadoSku = document.getElementById('edit_sku_estado');
            if (estadoSku) estadoSku.textContent = '';
        }

        modal.classList.add('active');
    }
}

function cerrarModalEditar() {
    const modal = document.getElementById('modalEditarProducto');
    if (modal) modal.classList.remove('active');
}

// Confirmar Eliminación por ID único con SweetAlert2
function confirmarEliminar(id, sku) {
    Swal.fire({
        title: '¿Estás seguro?',
        text: `Se eliminará el registro del producto con SKU: ${sku}`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6e7881',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = `${BASE_URL}/modules/productos/controller_productos.php?accion=eliminar&id=${id}&csrf_token=${encodeURIComponent(CSRF_TOKEN)}`;
        }
    });
}

// Filtro por semáforo de vencimiento (botones Vencidos/Por Vencer/Buena Vida Útil) — se combina
// con la búsqueda de texto, y se reaplica después de cada refresco AJAX de la tabla (que si no,
// perdería el filtro al reemplazar el tbody cada 15s).
let filtroSemaforoActivo = null;

function aplicarFiltrosProductos() {
    const buscador = document.getElementById('buscador-productos');
    const filtroTexto = buscador ? buscador.value.toLowerCase().trim() : '';
    const filas = document.querySelectorAll('#tabla-productos tbody tr');

    filas.forEach(fila => {
        const coincideTexto = fila.textContent.toLowerCase().includes(filtroTexto);
        const coincideSemaforo = !filtroSemaforoActivo || fila.classList.contains(`fila-semaforo-${filtroSemaforoActivo}`);
        fila.style.display = (coincideTexto && coincideSemaforo) ? '' : 'none';
    });
}

function filtrarPorSemaforo(color) {
    filtroSemaforoActivo = filtroSemaforoActivo === color ? null : color;

    document.querySelectorAll('.btn-filtro-semaforo').forEach(btn => btn.classList.remove('activo'));
    if (filtroSemaforoActivo) {
        document.getElementById(`btn-filtro-${filtroSemaforoActivo}`)?.classList.add('activo');
    }

    aplicarFiltrosProductos();
}

// Búsqueda en tiempo real y manejo de alertas GET
document.addEventListener('DOMContentLoaded', function () {
    const buscador = document.getElementById('buscador-productos');
    if (buscador) {
        buscador.addEventListener('input', aplicarFiltrosProductos);
    }

    // --- TABLA DE PRODUCTOS EN TIEMPO REAL (Bodega + Tienda) ---
    // Una fila por posición asignada (un producto en 3 posiciones = 3 filas, cada una con el
    // resto de sus datos repetidos) en vez de una sola fila con todas las posiciones en una
    // lista separada por comas — así se lee mejor. El refresco periódico reemplaza toda la
    // tabla (no solo una celda) porque la cantidad de filas puede cambiar entre una vuelta y otra.
    const tbodyProductos = document.querySelector('#tabla-productos tbody');

    function escaparHtmlProducto(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    // Para TEXTO dentro de un atributo HTML entre comillas dobles.
    //
    // escaparHtmlProducto() no sirve acá: pasa por textContent -> innerHTML, que escapa
    // & < > pero NO las comillas, porque en el cuerpo de la página no hacen falta. Dentro
    // de un atributo sí: unas comillas dobles en el valor lo cierran antes de tiempo.
    //
    // Un nombre como «Bary D'Oro» era el caso que rompía de verdad: iba incrustado en un
    // onclick="...('...')", el apóstrofo cerraba la cadena de JavaScript y el botón quedaba
    // muerto (y era una vía de inyección para quien pudiera nombrar productos). Ahora los
    // datos viajan en atributos data- y los lee un listener delegado, así que no hay ningún
    // código armado con texto de la base — pero el escapado del atributo tiene que ser el
    // correcto igual.
    function escaparAtributo(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatearFechaProducto(fecha) {
        if (!fecha) return 'N/A';
        const partes = String(fecha).split(/[- T]/);
        if (partes.length < 3) return 'N/A';
        return `${partes[2]}/${partes[1]}/${partes[0]}`;
    }

    // Mismos rangos que clasificarSemaforoVencimiento() en model_productos.php — deben
    // coincidir, así el refresco por AJAX no contradice el color que renderizó PHP al cargar.
    function clasificarSemaforoVencimiento(diasRestantes) {
        if (diasRestantes === null || diasRestantes === undefined) return null;
        if (diasRestantes < 0) return 'rojo';
        if (diasRestantes >= 182 && diasRestantes <= 365) return 'amarillo';
        return 'verde';
    }

    function celdaFechaVencimientoProducto(prod) {
        if (!prod.fecha_vencimiento) return 'N/A';
        const dias = prod.dias_restantes;
        const semaforo = clasificarSemaforoVencimiento(dias);
        const titulo = dias < 0 ? 'Vencido' : `Vence en ${dias} día(s)`;
        const textoDias = dias < 0 ? `${Math.abs(dias)} días vencido` : `${dias} días`;
        return `<span class="semaforo-vencimiento ${semaforo}" title="${titulo}"></span>` +
            `${formatearFechaProducto(prod.fecha_vencimiento)}` +
            `<span class="dias-restantes-vencimiento">(${textoDias})</span>`;
    }

    function renderizarFilasProductos(filas) {
        if (!tbodyProductos) return;

        if (!filas.length) {
            // Mismo cálculo que el colspan de productos.php: 6 columnas fijas + las opcionales
            const colspan = 6
                + (PRODUCTOS_PUEDE_VER_POSICION ? 1 : 0)
                + (PRODUCTOS_PUEDE_VER_KARDEX ? 1 : 0)
                + (PRODUCTOS_PUEDE_ESCRIBIR ? 1 : 0);
            tbodyProductos.innerHTML = `<tr><td colspan="${colspan}" class="sin-registros">No hay productos registrados actualmente.</td></tr>`;
            return;
        }

        tbodyProductos.innerHTML = filas.map(prod => {
            const estadoVal = (prod.estado || '').trim() ? prod.estado : 'Sin Estado';
            const claseEstado = estadoVal.toLowerCase().replace(/ /g, '-');

            // Columna Posición Asignada: oculta para quien no tenga productos_ver_posicion
            const posicionHtml = !PRODUCTOS_PUEDE_VER_POSICION ? '' : `
                <td class="text-center">${prod.posicion_texto
                    ? `<span class="badge-ubicacion" style="font-weight: 600; color: #2e7d32;">${escaparHtmlProducto(prod.posicion_texto)}</span>`
                    : `<span style="color: #999; font-style: italic;">Libre</span>`}</td>`;

            // El botón Eliminar va aparte de Editar: el Notificador puede editar pero NO eliminar
            const botonEliminarHtml = PRODUCTOS_PUEDE_ELIMINAR ? `
                    <span class="divider-acciones">|</span>
                    <button type="button" class="btn-accion-icon btn-eliminar" title="Eliminar Producto" data-id="${parseInt(prod.id, 10)}" data-sku="${escaparAtributo(prod.Sku)}">
                        <i class="fa-solid fa-trash"></i>
                    </button>` : '';

            const accionesHtml = PRODUCTOS_PUEDE_ESCRIBIR ? `
                <td class="acciones-cell">
                    <button type="button" class="btn-accion-icon btn-editar" title="Editar Producto" data-id="${prod.id}">
                        <i class="fa-solid fa-pen-to-square"></i>
                    </button>${botonEliminarHtml}
                </td>` : '';

            const kardexHtml = PRODUCTOS_PUEDE_VER_KARDEX ? `
                <td class="text-center">
                    <button type="button" class="btn-accion-icon btn-kardex" title="Ver Kardex" data-sku="${escaparAtributo(prod.Sku)}" data-nombre="${escaparAtributo(prod.nombre_producto)}">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </button>
                </td>` : '';

            const semaforo = clasificarSemaforoVencimiento(prod.dias_restantes);
            const claseFila = semaforo ? `fila-semaforo-${semaforo}` : '';

            return `
                <tr data-id="${prod.id}" class="${claseFila}">
                    <td><strong>${escaparHtmlProducto(prod.Sku)}</strong></td>
                    <td>${escaparHtmlProducto(prod.nombre_producto)}</td>
                    <td>${escaparHtmlProducto(prod.lote || 'N/A')}</td>
                    <td>${celdaFechaVencimientoProducto(prod)}</td>
                    <td><span class="badge-estado ${escaparHtmlProducto(claseEstado)}">${escaparHtmlProducto(estadoVal)}</span></td>
                    <td>${escaparHtmlProducto(prod.cont_neto || 'N/A')}</td>
                    ${posicionHtml}
                    ${kardexHtml}
                    ${accionesHtml}
                </tr>
            `;
        }).join('');
    }

    function actualizarPosicionesAsignadas() {
        fetch(`${BASE_URL}/modules/productos/controller_productos.php?accion=posiciones_asignadas`)
            .then(response => response.json())
            .then(data => {
                PRODUCTOS_FILAS_ACTUALES = data;
                renderizarFilasProductos(data);
                aplicarFiltrosProductos();
            })
            .catch(error => console.error('Error al actualizar la tabla de productos:', error));
    }

    if (tbodyProductos) {
        setInterval(actualizarPosicionesAsignadas, 15000);

        // Delegado: sirve tanto para las filas que renderizó PHP como para las del refresco AJAX.
        // Los tres botones leen sus datos de atributos data-, nunca de un onclick con el texto
        // incrustado — ver el comentario de escaparAtributo().
        tbodyProductos.addEventListener('click', function (e) {
            const btnEditar = e.target.closest('.btn-editar');
            if (btnEditar) {
                const id = parseInt(btnEditar.dataset.id, 10);
                const producto = PRODUCTOS_FILAS_ACTUALES.find(p => parseInt(p.id, 10) === id);
                if (producto) abrirModalEditar(producto);
                return;
            }

            const btnKardex = e.target.closest('.btn-kardex');
            if (btnKardex) {
                abrirModalKardex(btnKardex.dataset.sku, btnKardex.dataset.nombre);
                return;
            }

            const btnEliminar = e.target.closest('.btn-eliminar');
            if (btnEliminar) {
                confirmarEliminar(parseInt(btnEliminar.dataset.id, 10), btnEliminar.dataset.sku);
            }
        });
    }

    // Manejo de Alertas GET (Éxito / Error). Se usa la copia capturada en productos.php
    // (URL_PARAMS_INICIALES) en vez de leer window.location.search de nuevo, porque este
    // script y scripts_catalogo_sku.js comparten la misma pantalla y cualquiera de los dos
    // puede haber limpiado ya la query string con history.replaceState().
    const urlParams = URL_PARAMS_INICIALES;
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito) {
        let msj = '';
        if (exito === 'creado') msj = 'Producto registrado exitosamente.';
        if (exito === 'editado') msj = 'Producto actualizado correctamente.';
        if (exito === 'eliminado') msj = 'Producto eliminado con éxito.';

        if (msj) {
            Swal.fire({
                icon: 'success',
                title: '¡Operación Exitosa!',
                text: msj,
                confirmButtonColor: '#2e7d32',
                timer: 2500
            });
        }
    }

    // Nota: solo se muestra alerta para códigos reconocidos de Productos. Esta misma pantalla
    // también incluye el catálogo de SKU (modules/catalogo_sku), que maneja sus propios códigos
    // de error/éxito en scripts_catalogo_sku.js; un mensaje genérico aquí duplicaría esa alerta.
    if (error) {
        let msjErr = '';
        if (error === 'vacio') msjErr = 'Por favor completa los campos obligatorios.';
        if (error === 'invalid_id') msjErr = 'El identificador del producto no es válido.';
        if (error === 'bd') msjErr = 'Error al procesar la solicitud en la base de datos.';
        if (error === 'sku_no_catalogado') msjErr = 'Ese SKU no existe en el catálogo. Créalo primero con el botón "Agregar SKU".';

        if (msjErr) {
            Swal.fire({
                icon: 'error',
                title: 'Atención',
                text: msjErr,
                confirmButtonColor: '#d33'
            });
        }
    }

    // Limpiar parámetros URL
    if (exito || error) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});