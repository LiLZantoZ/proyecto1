// Funciones del Modal Agregar SKU
function abrirModalAgregarSku() {
    const modal = document.getElementById('modalAgregarSku');
    if (modal) modal.classList.add('active');
}

function cerrarModalAgregarSku() {
    const modal = document.getElementById('modalAgregarSku');
    if (modal) modal.classList.remove('active');
}

// Funciones del Modal Editar SKU
function abrirModalEditarSku(datos) {
    const modal = document.getElementById('modalEditarSku');
    if (!modal) return;

    document.getElementById('editar_sku_original').value = datos.sku;
    document.getElementById('editar_sku_sku').value = datos.sku;
    document.getElementById('editar_sku_nombre').value = datos.nombre_producto || '';
    document.getElementById('editar_sku_cont_neto').value = datos.cont_neto || '';
    document.getElementById('editar_sku_und_caja').value = datos.unidades_por_caja || '';
    document.getElementById('editar_sku_cajas_estiba').value = datos.cajas_por_estiba || '';
    document.getElementById('editar_sku_und_estiba').value = datos.unidades_por_estiba || '';

    modal.classList.add('active');
}

function cerrarModalEditarSku() {
    const modal = document.getElementById('modalEditarSku');
    if (modal) modal.classList.remove('active');
}

// Funciones del Modal Ver SKUs
function abrirModalVerSkus() {
    const modal = document.getElementById('modalVerSkus');
    if (modal) modal.classList.add('active');
}

function cerrarModalVerSkus() {
    const modal = document.getElementById('modalVerSkus');
    if (modal) modal.classList.remove('active');
}

document.addEventListener('DOMContentLoaded', function () {
    // Búsqueda en tiempo real dentro del catálogo de SKU
    const buscadorSku = document.getElementById('buscador-catalogo-sku');
    if (buscadorSku) {
        buscadorSku.addEventListener('input', function () {
            const filtro = this.value.toLowerCase().trim();
            document.querySelectorAll('#tabla-catalogo-sku tbody tr').forEach(fila => {
                fila.style.display = fila.textContent.toLowerCase().includes(filtro) ? '' : 'none';
            });
        });
    }

    // Manejo de Alertas GET propias del catálogo de SKU. Se usa la copia capturada en
    // productos.php (URL_PARAMS_INICIALES) y no window.location.search directo, porque
    // scripts_productos.js corre en la misma pantalla y puede haber limpiado ya la query
    // string con history.replaceState() antes de que este script llegue a leerla.
    const urlParams = URL_PARAMS_INICIALES;
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito === 'sku_creado' || exito === 'sku_editado' || exito === 'catalogo_importado') {
        let msj = 'Operación realizada con éxito.';
        if (exito === 'sku_creado') msj = 'SKU registrado exitosamente.';
        if (exito === 'sku_editado') msj = 'SKU actualizado correctamente.';
        if (exito === 'catalogo_importado') msj = `Catálogo actualizado: ${urlParams.get('filas') || 0} registros procesados.`;

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: '¡Operación Exitosa!',
                text: msj,
                confirmButtonColor: '#2e7d32',
                timer: 2500
            }).then(function () {
                // Al editar un SKU, se reabre "Ver SKUs" (de donde salió la edición) ya con
                // los datos actualizados, en vez de dejar al usuario en la pantalla vacía.
                if (exito === 'sku_editado') {
                    abrirModalVerSkus();
                }
            });
        }
    }

    const erroresCatalogo = {
        sku_duplicado: 'Ese SKU ya existe en el catálogo.',
        sku_no_existe: 'Ese SKU ya no existe en el catálogo (puede que otra persona lo haya eliminado).',
        archivo: 'No se recibió ningún archivo.',
        formato: 'El archivo debe ser .xlsx o .xls.',
        encabezados: 'No se pudo reconocer la columna del SKU en el archivo.',
        sin_datos: 'El archivo no tiene filas válidas para importar.',
        lectura: 'No se pudo leer el archivo Excel. Verifica que no esté dañado.',
    };

    if (error && erroresCatalogo[error] && typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'error',
            title: 'Atención',
            text: erroresCatalogo[error],
            confirmButtonColor: '#d33'
        });
    }
});
