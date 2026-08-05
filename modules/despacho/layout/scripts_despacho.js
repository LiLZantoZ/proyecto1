// Confirmar eliminación de un lote (semana) con SweetAlert2
function confirmarEliminarLote(idLote, semana) {
    Swal.fire({
        title: '¿Estás seguro?',
        text: `Se eliminará por completo la semana "${semana}" (traslados y stock de origen).`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6e7881',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = `${BASE_URL}/modules/despacho/controller_despacho.php?accion=eliminar_lote&id_lote=${idLote}&csrf_token=${encodeURIComponent(CSRF_TOKEN)}`;
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    // Búsqueda en tiempo real (pestaña Traslados)
    const buscadorTraslados = document.getElementById('buscador-despacho-traslados');
    if (buscadorTraslados) {
        buscadorTraslados.addEventListener('input', function () {
            const filtro = this.value.toLowerCase().trim();
            document.querySelectorAll('#tabla-despacho-traslados tbody tr').forEach(fila => {
                fila.style.display = fila.textContent.toLowerCase().includes(filtro) ? '' : 'none';
            });
        });
    }

    // Búsqueda en tiempo real (pestaña Disponibilidad)
    const buscadorDisponibilidad = document.getElementById('buscador-despacho-disponibilidad');
    if (buscadorDisponibilidad) {
        buscadorDisponibilidad.addEventListener('input', function () {
            const filtro = this.value.toLowerCase().trim();
            document.querySelectorAll('#tabla-despacho-disponibilidad tbody tr').forEach(fila => {
                fila.style.display = fila.textContent.toLowerCase().includes(filtro) ? '' : 'none';
            });
        });
    }

    // Manejo de Alertas GET (Éxito / Error)
    const urlParams = new URLSearchParams(window.location.search);
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito) {
        let msj = '';
        if (exito === 'importado') msj = 'Semana importada correctamente.';
        if (exito === 'eliminado') msj = 'Lote eliminado con éxito.';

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
        if (error === 'vacio') msjErr = 'Indica la semana antes de importar.';
        if (error === 'archivo') msjErr = 'No se recibió ningún archivo.';
        if (error === 'formato') msjErr = 'El archivo debe ser .xlsx o .xls.';
        if (error === 'hojas_faltantes') msjErr = 'El archivo debe contener las hojas "Maestra" y "0300".';
        if (error === 'encabezados') msjErr = 'No se pudo reconocer la columna SKU en la hoja "Maestra".';
        if (error === 'sin_datos') msjErr = 'La hoja "Maestra" no tiene filas de traslados válidas.';
        if (error === 'lectura') msjErr = 'No se pudo leer el archivo Excel. Verifica que no esté dañado.';
        if (error === 'invalid_id') msjErr = 'El identificador del lote no es válido.';
        if (error === 'bd') msjErr = 'Error al procesar la solicitud en la base de datos.';
        if (error === 'acceso_denegado') msjErr = 'No tienes permiso para realizar esta acción.';

        Swal.fire({
            icon: 'error',
            title: 'Atención',
            text: msjErr,
            confirmButtonColor: '#d33'
        });
    }

    if (exito || error) {
        urlParams.delete('exito');
        urlParams.delete('error');
        const queryString = urlParams.toString();
        window.history.replaceState({}, document.title, window.location.pathname + (queryString ? `?${queryString}` : ''));
    }
});
