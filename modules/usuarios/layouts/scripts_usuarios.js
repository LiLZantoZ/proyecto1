document.addEventListener('DOMContentLoaded', function () {
    // --- MODAL AGREGAR ---
    const btnAbrir = document.getElementById('btn-abrir-modal');
    const modalAgregar = document.getElementById('modal-agregar');
    const btnCerrarCruz = document.getElementById('modal-close');
    const btnCerrarBoton = document.getElementById('btn-cerrar-modal');

    if (btnAbrir && modalAgregar) {
        btnAbrir.addEventListener('click', (e) => {
            e.stopPropagation();
            modalAgregar.classList.add('active');
        });

        function cerrarModalAgregar() {
            modalAgregar.classList.remove('active', 'show');
        }

        if (btnCerrarCruz) btnCerrarCruz.addEventListener('click', cerrarModalAgregar);
        if (btnCerrarBoton) btnCerrarBoton.addEventListener('click', cerrarModalAgregar);
    }

    // --- MODAL EDITAR ---
    const modalEditar = document.getElementById('modal-editar');
    const btnCerrarEditarCruz = document.getElementById('modal-editar-close');
    const btnCerrarEditarBoton = document.getElementById('btn-cerrar-modal-editar');

    function cerrarModalEditar() {
        if (modalEditar) modalEditar.classList.remove('active', 'show');
    }

    if (btnCerrarEditarCruz) btnCerrarEditarCruz.addEventListener('click', cerrarModalEditar);
    if (btnCerrarEditarBoton) btnCerrarEditarBoton.addEventListener('click', cerrarModalEditar);

    // Cerrar haciendo clic fuera del contenido del modal
    window.addEventListener('click', (e) => {
        if (modalAgregar && e.target === modalAgregar) modalAgregar.classList.remove('active', 'show');
        if (modalEditar && e.target === modalEditar) modalEditar.classList.remove('active', 'show');
        const modalRendimiento = document.getElementById('modalRendimiento');
        if (modalRendimiento && e.target === modalRendimiento) modalRendimiento.classList.remove('active', 'show');
    });

    // --- BÚSQUEDA + PAGINACIÓN SERVER-SIDE (antes filtraba solo las filas ya cargadas en el HTML) ---
    const tbody = document.getElementById('tabla-usuarios');
    const buscador = document.getElementById('buscador');
    const textoPaginacion = document.getElementById('paginacion-texto');
    const btnPaginaAnterior = document.getElementById('btn-pagina-anterior');
    const btnPaginaSiguiente = document.getElementById('btn-pagina-siguiente');

    // Arrancan sincronizadas con lo que ya renderizó PHP (no en 1/1 a secas) — si no,
    // "Siguiente" no hace nada la primera vez porque paginaActual < totalPaginas da falso.
    let paginaActual = USUARIOS_PAGINA_ACTUAL;
    let totalPaginas = USUARIOS_TOTAL_PAGINAS;
    let temporizadorBusquedaUsuarios;

    function escaparHtmlUsuarios(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    function renderizarFilasUsuarios(filas) {
        if (!filas.length) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; padding: 20px;">No hay usuarios que coincidan con la búsqueda.</td></tr>';
            return;
        }

        tbody.innerHTML = filas.map(usu => {
            const fotoBD = usu.imagen_url_usuario || usu.imagen_url_Usuario || usu.imagen || '';
            let celdaImagen = 'N/A';
            if (fotoBD && fotoBD !== 'N/A') {
                const rutaFinal = (fotoBD.startsWith('http') || fotoBD.startsWith('/')) ? fotoBD : BASE_URL + '/' + fotoBD.replace(/^\/+/, '');
                celdaImagen = `<img src="${escaparHtmlUsuarios(rutaFinal)}" alt="Avatar" class="table-avatar">`;
            }

            const cedula = usu.cedula_usuario || usu.cedula || '';
            const urlEliminar = `${BASE_URL}/modules/usuarios/controller_usuarios.php?accion=eliminar&id=${usu.id_usuario}&csrf_token=${encodeURIComponent(USUARIOS_CSRF_TOKEN)}`;

            return `
                <tr data-id="${usu.id_usuario}">
                    <td>${celdaImagen}</td>
                    <td>${escaparHtmlUsuarios(usu.nombreCompleto)}</td>
                    <td>${escaparHtmlUsuarios(usu.nombre_usuario)}</td>
                    <td>${escaparHtmlUsuarios(cedula)}</td>
                    <td>${escaparHtmlUsuarios(usu.telefono_usuario)}</td>
                    <td>${escaparHtmlUsuarios(usu.estado)}</td>
                    <td>${escaparHtmlUsuarios(usu.nombre_rol)}</td>
                    <td class="text-center">
                        <button type="button" class="btn-rendimiento btn-ver-rendimiento" data-id="${usu.id_usuario}" data-nombre="${escaparHtmlUsuarios(usu.nombreCompleto)}">
                            <i class="fa-solid fa-chart-line"></i> Ver Rendimiento
                        </button>
                    </td>
                    <td class="actions-cell">
                        <a href="#" class="btn-action btn-editar-usuario" data-id="${usu.id_usuario}">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </a>
                        <span class="separator">|</span>
                        <a href="${urlEliminar}" class="btn-action btn-delete btn-eliminar-usuario">
                            <i class="fa-solid fa-trash"></i>
                        </a>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function cargarPaginaUsuarios(pagina) {
        const params = new URLSearchParams({ accion: 'obtener_pagina', pagina: pagina, busqueda: buscador.value.trim() });

        fetch(`${BASE_URL}/modules/usuarios/controller_usuarios.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                paginaActual = data.pagina_actual;
                totalPaginas = data.total_paginas;
                USUARIOS_FILAS_ACTUALES = data.filas;

                renderizarFilasUsuarios(data.filas);
                textoPaginacion.textContent = `Página ${paginaActual} de ${totalPaginas} (${data.total} usuarios)`;
                btnPaginaAnterior.disabled = paginaActual <= 1;
                btnPaginaSiguiente.disabled = paginaActual >= totalPaginas;
            })
            .catch(error => console.error('Error al cargar usuarios:', error));
    }

    if (buscador) {
        buscador.addEventListener('input', function () {
            clearTimeout(temporizadorBusquedaUsuarios);
            temporizadorBusquedaUsuarios = setTimeout(() => cargarPaginaUsuarios(1), 300);
        });
    }

    if (btnPaginaAnterior) {
        btnPaginaAnterior.addEventListener('click', () => { if (paginaActual > 1) cargarPaginaUsuarios(paginaActual - 1); });
    }
    if (btnPaginaSiguiente) {
        btnPaginaSiguiente.addEventListener('click', () => { if (paginaActual < totalPaginas) cargarPaginaUsuarios(paginaActual + 1); });
    }

    // Delegación de eventos: los botones de Editar/Ver Rendimiento/Eliminar se re-crean en
    // cada render (búsqueda o cambio de página), así que se escuchan desde el tbody, no fila por fila.
    tbody.addEventListener('click', function (e) {
        const btnEditar = e.target.closest('.btn-editar-usuario');
        if (btnEditar) {
            
            e.preventDefault();
            const usuario = USUARIOS_FILAS_ACTUALES.find(u => String(u.id_usuario) === btnEditar.dataset.id);
            if (usuario) abrirModalEditar(usuario);
            return;
        }

        const btnRendimiento = e.target.closest('.btn-ver-rendimiento');
        if (btnRendimiento) {
            abrirModalRendimiento(btnRendimiento.dataset.id, btnRendimiento.dataset.nombre);
            return;
        }

        const btnEliminar = e.target.closest('.btn-eliminar-usuario');
        if (btnEliminar) {
            if (!confirm('¿Estás seguro de eliminar este usuario?')) {
                e.preventDefault();
            }
        }
    });

    // --- ALERTAS SWEETALERT2 ---
    const urlParams = new URLSearchParams(window.location.search);
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito) {
        let mensaje = exito === 'creado' ? 'Usuario agregado correctamente.' :
                      exito === 'actualizado' ? 'Usuario actualizado correctamente.' :
                      exito === 'eliminado' ? 'Usuario eliminado correctamente.' : 'Acción realizada con éxito.';

        Swal.fire({
            icon: 'success',
            title: '¡Operación Exitosa!',
            text: mensaje,
            confirmButtonColor: '#2e7d32',
            timer: 2500,
            timerProgressBar: true
        });
    }

    if (error) {
        let mensajeError = error === 'campos_vacios' ? 'Por favor, completa todos los campos requeridos.' :
                           error === 'error_bd' ? 'Hubo un error al registrar el usuario en la base de datos.' :
                           'Ocurrió un error inesperado.';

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

// Funciones globales para llamadas desde los botones HTML onclick
function abrirModalEditar(usuario) {
    const modalEditar = document.getElementById('modal-editar');
    if (modalEditar) {
        document.getElementById('edit_id_usuario').value = usuario.id_usuario;
        document.getElementById('edit_nombreCompleto').value = usuario.nombreCompleto || '';
        document.getElementById('edit_nombre_usuario').value = usuario.nombre_usuario || '';
        document.getElementById('edit_cedula_usuario').value = usuario.cedula_usuario || usuario.cedula || '';
        document.getElementById('edit_telefono_usuario').value = usuario.telefono_usuario || '';
        document.getElementById('edit_estado').value = usuario.estado || 'Activo';
        document.getElementById('edit_id_rol').value = usuario.id_rol || '';
        document.getElementById('edit_contrasena_usuario').value = '';

        let fotoBD = usuario.imagen_url_usuario || usuario.imagen_url_Usuario || usuario.imagen || '';
        document.getElementById('edit_imagen_actual').value = fotoBD;

        const previewImg = document.getElementById('edit_preview_imagen');
        const textoImg = document.getElementById('edit_texto_imagen_actual');

        if (fotoBD && fotoBD !== 'N/A') {
            let rutaFinal = (fotoBD.startsWith('http') || fotoBD.startsWith('/')) 
                ? fotoBD 
                : BASE_URL + '/' + fotoBD.replace(/^\/+/, '');

            previewImg.src = rutaFinal;
            previewImg.style.display = 'block';
            textoImg.textContent = "Imagen actual: " + fotoBD.split('/').pop();
        } else {
            previewImg.src = '';
            previewImg.style.display = 'none';
            textoImg.textContent = "El usuario no tiene una imagen registrada.";
        }

        document.getElementById('edit_imagen_url_usuario').value = '';
        modalEditar.classList.add('active');
    }
}

function abrirModalRendimiento(idUsuario, nombreCompleto) {
    const modal = document.getElementById('modalRendimiento');
    const spanNombre = document.getElementById('nombre-usuario-rendimiento');
    const tbody = document.getElementById('tbody-rendimiento');

    if (modal) {
        spanNombre.textContent = nombreCompleto;
        tbody.innerHTML = '<tr><td colspan="3" style="text-align: center; padding: 20px;"><i class="fa-solid fa-spinner fa-spin"></i> Cargando historial...</td></tr>';
        modal.classList.add('active');

        fetch(BASE_URL + `/modules/usuarios/controller_usuarios.php?accion=ver_rendimiento&id_usuario=${idUsuario}`)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Error HTTP: ' + response.status);
                }
                return response.text(); // Leemos como texto primero para detectar si PHP devolvió HTML o errores
            })
            .then(text => {
                let data;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error("El servidor no devolvió un JSON válido. Respuesta recibida:", text);
                    throw new Error("El archivo PHP devolvió un error de sintaxis o HTML (revisa la consola F12).");
                }

                tbody.innerHTML = '';
                if (data.success && data.data && data.data.length > 0) {
                    data.data.forEach(item => {
                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td><strong>${item.fecha_formateada}</strong></td>
                            <td><span style="background-color: #e2e8f0; color: #2d3748; padding: 4px 8px; border-radius: 4px; font-weight: bold;">${item.modulo}</span></td>
                            <td>${item.accion}</td>
                        `;
                        tbody.appendChild(tr);
                    });
                } else {
                    tbody.innerHTML = '<tr><td colspan="3" style="text-align: center; padding: 20px; color: #666;">Este usuario aún no tiene acciones registradas.</td></tr>';
                }
            })
            .catch(error => {
                console.error('Error al obtener el rendimiento:', error);
                tbody.innerHTML = `<tr><td colspan="3" style="text-align: center; color: red; padding: 20px;">${error.message}</td></tr>`;
            });
    }
}

function cerrarModalRendimiento() {
    const modal = document.getElementById('modalRendimiento');
    if (modal) modal.classList.remove('active', 'show');
}