// Funciones del Modal Crear
function abrirModalCrear() {
    const modal = document.getElementById('modalCrearProducto');
    if (modal) modal.classList.add('active');
}

function cerrarModalCrear() {
    const modal = document.getElementById('modalCrearProducto');
    if (modal) modal.classList.remove('active');
}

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

    // Manejo de Alertas GET (Éxito / Error)
    const urlParams = new URLSearchParams(window.location.search);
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

    if (error) {
        let msjErr = 'Ocurrió un error inesperado.';
        if (error === 'vacio') msjErr = 'Por favor completa los campos obligatorios.';
        if (error === 'invalid_id') msjErr = 'El identificador del producto no es válido.';
        if (error === 'bd') msjErr = 'Error al procesar la solicitud en la base de datos.';

        Swal.fire({
            icon: 'error',
            title: 'Atención',
            text: msjErr,
            confirmButtonColor: '#d33'
        });
    }

    // Limpiar parámetros URL
    if (exito || error) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});