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
// a medida que se escribe el SKU en "Agregar Nuevo Producto". Esos dos campos son de solo lectura:
// el catálogo es la única fuente de esos datos, no se escriben a mano en este formulario.
(function () {
    const inputSku = document.getElementById('crear_sku');
    const inputNombre = document.getElementById('crear_nombre');
    const inputContNeto = document.getElementById('crear_cont_neto');
    const estadoSku = document.getElementById('crear_sku_estado');
    const botonGuardar = document.querySelector('#modalCrearProducto .btn-guardar-modal');

    if (!inputSku || !inputNombre || !inputContNeto) return;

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

    // Se expone para que abrirModalCrear() empiece siempre con el formulario limpio
    // (si no, quedaría el SKU/nombre de la última vez que se abrió el modal)
    window.reiniciarFormularioCrearProducto = function () {
        clearTimeout(temporizadorBusqueda);
        inputSku.value = '';
        limpiarAutocompletado('');
    };

    if (botonGuardar) {
        botonGuardar.closest('form').addEventListener('submit', function (evento) {
            if (!skuValidado) {
                evento.preventDefault();
                if (estadoSku) {
                    estadoSku.textContent = 'Escribe un SKU válido y espera a que se complete el nombre.';
                    estadoSku.style.color = '#d32f2f';
                }
            }
        });
    }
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

// Búsqueda en tiempo real y manejo de alertas GET
document.addEventListener('DOMContentLoaded', function () {
    const buscador = document.getElementById('buscador-productos');
    if (buscador) {
        buscador.addEventListener('input', function () {
            const filtro = this.value.toLowerCase().trim();
            const filas = document.querySelectorAll('#tabla-productos tbody tr');

            filas.forEach(fila => {
                const texto = fila.textContent.toLowerCase();
                fila.style.display = texto.includes(filtro) ? '' : 'none';
            });
        });
    }

    // --- POSICIÓN ASIGNADA EN TIEMPO REAL (Bodega + Tienda) ---
    function actualizarPosicionesAsignadas() {
        fetch(`${BASE_URL}/modules/productos/controller_productos.php?accion=posiciones_asignadas`)
            .then(response => response.json())
            .then(data => {
                document.querySelectorAll('.celda-posicion-asignada').forEach(celda => {
                    const idProducto = celda.dataset.productoId;
                    const valor = data[idProducto] || '';

                    celda.innerHTML = '';
                    const span = document.createElement('span');
                    if (valor) {
                        span.className = 'badge-ubicacion';
                        span.style.fontWeight = '600';
                        span.style.color = '#2e7d32';
                        span.textContent = valor;
                    } else {
                        span.style.color = '#999';
                        span.style.fontStyle = 'italic';
                        span.textContent = 'Libre';
                    }
                    celda.appendChild(span);
                });
            })
            .catch(error => console.error('Error al actualizar posiciones asignadas:', error));
    }

    if (document.querySelector('.celda-posicion-asignada')) {
        setInterval(actualizarPosicionesAsignadas, 15000);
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