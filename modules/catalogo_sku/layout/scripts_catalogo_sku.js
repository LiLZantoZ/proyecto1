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
    document.getElementById('editar_sku_negocio').value = datos.negocio || '';
    document.getElementById('editar_sku_marca').value = datos.marca || '';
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
    // --- BÚSQUEDA + PAGINACIÓN SERVER-SIDE (483+ SKU reales — antes se cargaban todos de
    // una vez en el modal y el buscador solo filtraba lo ya cargado en el HTML) ---
    const tbodyCatalogo = document.getElementById('tbody-catalogo-sku');
    const buscadorSku = document.getElementById('buscador-catalogo-sku');
    const catalogoTextoPaginacion = document.getElementById('catalogo-paginacion-texto');
    const btnCatalogoPaginaAnterior = document.getElementById('btn-catalogo-pagina-anterior');
    const btnCatalogoPaginaSiguiente = document.getElementById('btn-catalogo-pagina-siguiente');

    // Arrancan sincronizadas con lo que ya renderizó PHP (no en 1/1 a secas) — si no,
    // "Siguiente" no hace nada la primera vez porque catalogoPaginaActual < catalogoTotalPaginas da falso.
    let catalogoPaginaActual = CATALOGO_SKU_PAGINA_ACTUAL;
    let catalogoTotalPaginas = CATALOGO_SKU_TOTAL_PAGINAS;
    let temporizadorBusquedaCatalogo;

    function escaparHtmlCatalogo(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    function puedeEscribirCatalogo() {
        return document.querySelector('#tabla-catalogo-sku thead th:last-child')?.textContent.trim() === 'Acciones';
    }

    function renderizarFilasCatalogo(filas) {
        const conAcciones = puedeEscribirCatalogo();

        if (!filas.length) {
            tbodyCatalogo.innerHTML = `<tr><td colspan="${conAcciones ? 6 : 5}" class="sin-registros">No hay SKU que coincidan con la búsqueda.</td></tr>`;
            return;
        }

        tbodyCatalogo.innerHTML = filas.map(s => `
            <tr data-sku="${escaparHtmlCatalogo(s.sku)}">
                <td><strong>${escaparHtmlCatalogo(s.sku)}</strong></td>
                <td>${escaparHtmlCatalogo(s.nombre_producto)}</td>
                <td>${s.cont_neto ? escaparHtmlCatalogo(s.cont_neto) : 'N/A'}</td>
                <td>${s.unidades_por_caja ?? 'N/A'}</td>
                <td>${s.cajas_por_estiba ?? 'N/A'}</td>
                ${conAcciones ? `
                <td class="acciones-cell">
                    <button type="button" class="btn-accion-icon btn-editar btn-editar-sku" title="Editar SKU" data-sku="${escaparHtmlCatalogo(s.sku)}">
                        <i class="fa-solid fa-pen-to-square"></i>
                    </button>
                </td>` : ''}
            </tr>
        `).join('');
    }

    function cargarPaginaCatalogo(pagina) {
        const params = new URLSearchParams({ accion: 'obtener_pagina', pagina: pagina, busqueda: buscadorSku.value.trim() });

        fetch(`${BASE_URL}/modules/catalogo_sku/controller_catalogo_sku.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                catalogoPaginaActual = data.pagina_actual;
                catalogoTotalPaginas = data.total_paginas;
                CATALOGO_SKU_FILAS_ACTUALES = data.filas;

                renderizarFilasCatalogo(data.filas);
                catalogoTextoPaginacion.textContent = `Página ${catalogoPaginaActual} de ${catalogoTotalPaginas} (${data.total} SKU)`;
                btnCatalogoPaginaAnterior.disabled = catalogoPaginaActual <= 1;
                btnCatalogoPaginaSiguiente.disabled = catalogoPaginaActual >= catalogoTotalPaginas;
            })
            .catch(error => console.error('Error al cargar el catálogo de SKU:', error));
    }

    if (buscadorSku) {
        buscadorSku.addEventListener('input', function () {
            clearTimeout(temporizadorBusquedaCatalogo);
            temporizadorBusquedaCatalogo = setTimeout(() => cargarPaginaCatalogo(1), 300);
        });
    }

    if (btnCatalogoPaginaAnterior) {
        btnCatalogoPaginaAnterior.addEventListener('click', () => { if (catalogoPaginaActual > 1) cargarPaginaCatalogo(catalogoPaginaActual - 1); });
    }
    if (btnCatalogoPaginaSiguiente) {
        btnCatalogoPaginaSiguiente.addEventListener('click', () => { if (catalogoPaginaActual < catalogoTotalPaginas) cargarPaginaCatalogo(catalogoPaginaActual + 1); });
    }

    if (tbodyCatalogo) {
        tbodyCatalogo.addEventListener('click', function (e) {
            const btnEditar = e.target.closest('.btn-editar-sku');
            if (btnEditar) {
                const sku = CATALOGO_SKU_FILAS_ACTUALES.find(s => String(s.sku) === btnEditar.dataset.sku);
                if (sku) abrirModalEditarSku(sku);
            }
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
