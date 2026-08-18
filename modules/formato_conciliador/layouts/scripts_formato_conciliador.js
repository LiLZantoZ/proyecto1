document.addEventListener('DOMContentLoaded', function () {
    // --- MODAL AGREGAR ---
    const btnAbrir = document.getElementById('btn-abrir-modal-fc');
    const modalAgregar = document.getElementById('modal-agregar-fc');
    const btnCerrarCruz = document.getElementById('modal-close-fc');
    const btnCerrarBoton = document.getElementById('btn-cerrar-modal-fc');
    const formAgregar = document.getElementById('form-agregar-fc');

    if (btnAbrir && modalAgregar) {
        // OJO: abrir/cerrar SIEMPRE con la clase .active, nunca con style.display. En style.css
        // hay 3 definiciones de .modal-overlay y la última (la que gana la cascada) trae
        // `opacity: 0`, que solo vuelve a 1 con `.modal-overlay.active`. Si se abre poniendo
        // display inline, el modal entra al layout pero queda 100% transparente — invisible.
        btnAbrir.addEventListener('click', () => {
            modalAgregar.classList.add('active');
            const inputFecha = document.getElementById('fc_fecha');
            if (inputFecha && !inputFecha.value) {
                inputFecha.value = new Date().toISOString().slice(0, 10);
            }
        });

        function cerrarModalAgregar() {
            modalAgregar.classList.remove('active');
            formAgregar?.reset();
            const mensaje = document.getElementById('fc_mensaje_busqueda');
            if (mensaje) { mensaje.textContent = ''; }
        }

        // A pedido explícito del usuario, el modal SOLO se cierra con "Cerrar"/la cruz o al
        // guardar — clickear afuera (el fondo oscuro) ya no lo cierra, para evitar perder lo
        // tipeado por un clic accidental.
        btnCerrarCruz?.addEventListener('click', cerrarModalAgregar);
        btnCerrarBoton?.addEventListener('click', cerrarModalAgregar);
    }

    // --- AUTOCOMPLETAR DESCRIPCIÓN Y FECHA DE VENCIMIENTO DESDE ADMINISTRAR PRODUCTOS ---
    // Se dispara al salir del campo SKU o del campo Lote (blur), cuando ambos ya tienen valor.
    const inputSku = document.getElementById('fc_sku');
    const inputLote = document.getElementById('fc_lote');
    const inputDescripcion = document.getElementById('fc_descripcion');
    const inputFechaVencimiento = document.getElementById('fc_fecha_vencimiento');
    const mensajeBusqueda = document.getElementById('fc_mensaje_busqueda');

    function buscarProductoParaAutocompletar() {
        const sku = inputSku.value.trim();
        const lote = inputLote.value.trim();
        if (!sku || !lote) return;

        const params = new URLSearchParams({ accion: 'buscar_producto', sku: sku, lote: lote });
        fetch(`${BASE_URL}/modules/formato_conciliador/controller_formato_conciliador.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                if (data.encontrado) {
                    inputDescripcion.value = data.descripcion || '';
                    inputFechaVencimiento.value = data.fecha_vencimiento || '';
                    mensajeBusqueda.textContent = 'Producto encontrado en Administrar Productos.';
                    mensajeBusqueda.style.color = '#2e7d32';
                } else {
                    mensajeBusqueda.textContent = 'No se encontró ese SKU con ese lote en Administrar Productos — completa la descripción manualmente.';
                    mensajeBusqueda.style.color = '#c77700';
                }
            })
            .catch(error => console.error('Error al buscar el producto:', error));
    }

    inputSku?.addEventListener('blur', buscarProductoParaAutocompletar);
    inputLote?.addEventListener('blur', buscarProductoParaAutocompletar);

    // --- TABLA PAGINADA (con búsqueda server-side) ---
    const tbody = document.getElementById('tbody-formato-conciliador');
    const buscador = document.getElementById('buscador-formato-conciliador');
    const textoPaginacion = document.getElementById('paginacion-texto');
    const btnAnterior = document.getElementById('btn-pagina-anterior');
    const btnSiguiente = document.getElementById('btn-pagina-siguiente');

    let paginaActual = FORMATO_CONCILIADOR_PAGINA_ACTUAL;
    let totalPaginas = FORMATO_CONCILIADOR_TOTAL_PAGINAS;
    let temporizadorBusqueda;

    function escaparHtml(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    function formatearFecha(fecha) {
        if (!fecha) return 'N/A';
        const partes = String(fecha).split(/[- T]/);
        if (partes.length < 3) return 'N/A';
        return `${partes[2]}/${partes[1]}/${partes[0]}`;
    }

    function renderizarFilas(filas) {
        if (!filas.length) {
            tbody.innerHTML = '<tr><td colspan="13" style="text-align: center; padding: 20px;">No hay registros que coincidan con la búsqueda.</td></tr>';
            return;
        }

        tbody.innerHTML = filas.map(reg => `
            <tr>
                <td style="white-space: nowrap;">${reg.id}</td>
                <td style="white-space: nowrap;">${formatearFecha(reg.fecha)}</td>
                <td style="white-space: nowrap;">${escaparHtml(reg.sku)}</td>
                <td style="min-width: 220px;">${escaparHtml(reg.descripcion)}</td>
                <td style="white-space: nowrap;">${escaparHtml(reg.lote)}</td>
                <td style="white-space: nowrap;">${formatearFecha(reg.fecha_vencimiento)}</td>
                <td style="white-space: nowrap; text-align: right;">${reg.cantidad}</td>
                <td style="white-space: nowrap;">${escaparHtml(reg.responsable)}</td>
                <td style="white-space: nowrap; text-align: center;">${reg.codigo_responsable}</td>
                <td style="white-space: nowrap; text-align: center;">${reg.turno}</td>
                <td style="min-width: 160px;">${reg.novedades ? escaparHtml(reg.novedades) : ''}</td>
                <td style="white-space: nowrap;">${reg.estado ? escaparHtml(reg.estado) : ''}</td>
                <td style="white-space: nowrap; text-align: center;">
                    <button type="button" class="btn-rotulo"
                            data-sku="${escaparHtml(reg.sku)}"
                            data-descripcion="${escaparHtml(reg.descripcion)}"
                            data-lote="${escaparHtml(reg.lote)}"
                            data-vencimiento="${escaparHtml(reg.fecha_vencimiento || '')}"
                            data-cajas="${reg.cajas !== null && reg.cajas !== undefined ? escaparHtml(reg.cajas) : ''}">
                        <i class="fa-solid fa-tag"></i> Generar Rótulo
                    </button>
                </td>
            </tr>
        `).join('');
    }

    function cargarPagina(pagina) {
        const params = new URLSearchParams({ accion: 'obtener_pagina', pagina: pagina, busqueda: buscador.value.trim() });

        fetch(`${BASE_URL}/modules/formato_conciliador/controller_formato_conciliador.php?${params.toString()}`)
            .then(response => response.json())
            .then(data => {
                paginaActual = data.pagina_actual;
                totalPaginas = data.total_paginas;

                renderizarFilas(data.filas);
                textoPaginacion.textContent = `Página ${paginaActual} de ${totalPaginas} (${data.total} registros)`;
                btnAnterior.disabled = paginaActual <= 1;
                btnSiguiente.disabled = paginaActual >= totalPaginas;
            })
            .catch(error => console.error('Error al cargar el Formato Conciliador:', error));
    }

    buscador?.addEventListener('input', function () {
        clearTimeout(temporizadorBusqueda);
        temporizadorBusqueda = setTimeout(() => cargarPagina(1), 300);
    });

    btnAnterior?.addEventListener('click', function () {
        if (paginaActual > 1) cargarPagina(paginaActual - 1);
    });

    btnSiguiente?.addEventListener('click', function () {
        if (paginaActual < totalPaginas) cargarPagina(paginaActual + 1);
    });

    // ------------------------------------------------------------------
    // RÓTULO (réplica de la hoja "ROTULO" del Excel de producción)
    // ------------------------------------------------------------------
    const modalRotulo = document.getElementById('modal-rotulo-fc');
    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
                   'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const DIAS_SEMANA = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    // Día Juliano a partir del lote. Convención real de la planta (confirmada por el usuario):
    // el bloque numérico del lote se lee como  [máquina][día juliano][año]  =  NN | DDD | AA.
    //   "T2 L 1113726" -> se toma lo que va DESPUÉS de la L -> 1113726 -> 11 | 137 | 26
    //   "1113726"      -> igual, el prefijo "T2 L " simplemente no viene -> 11 | 137 | 26
    //
    // Se leen los grupos DESDE EL FINAL (últimos 5 dígitos = DDD + AA) porque el código de
    // máquina no siempre tiene el mismo largo. Leído así también cuadra con el lote de ejemplo
    // del Excel ("T13022426" -> ...|224|26 -> 12 agosto 2026), que allá se sacaba con
    // MID(lote,5,3): esa fórmula asumía una posición fija y solo servía para ese formato puntual.
    //
    // Devuelve null si el lote no tiene suficientes dígitos o el día/año no son válidos: en un
    // rótulo que se pega a una estiba, mejor un campo vacío que una fecha inventada.
    function calcularDiaJuliano(lote) {
        if (!lote) return null;
        let texto = String(lote).trim();

        // Si trae prefijo con "L" (ej. "T2 L 1113726"), solo cuenta lo que va después de la L
        const posL = texto.toUpperCase().lastIndexOf('L');
        if (posL !== -1) texto = texto.substring(posL + 1);

        const digitos = texto.replace(/\D/g, '');
        if (digitos.length < 5) return null;

        // Últimos 5 dígitos: 3 de día juliano + 2 de año
        const bloque    = digitos.slice(-5);
        const diaTexto  = bloque.substring(0, 3);
        const anioTexto = bloque.substring(3, 5);

        const dia  = parseInt(diaTexto, 10);
        const anio = 2000 + parseInt(anioTexto, 10);
        if (dia < 1 || dia > 366) return null;

        const fecha = new Date(anio, 0, dia);
        // Descarta el día 366 en años no bisiestos (JS lo desbordaría al año siguiente)
        if (fecha.getFullYear() !== anio) return null;

        return `${fecha.getDate()} ${MESES[fecha.getMonth()]} ${anio} (${DIAS_SEMANA[fecha.getDay()]})`;
    }

    // Cuerpos de letra originales del Excel, en pt, para cada valor grande del rótulo.
    const TAMANOS_ROTULO = { rot_sku: 170, rot_lote: 140, rot_venc: 100, rot_cajas: 72 };

    // Si el texto no entra a lo ancho de su celda (ej. un lote más largo que el del Excel),
    // se reduce el cuerpo hasta que entre. Con el tamaño original se respeta el diseño tal cual.
    function ajustarTextoAlAncho(id) {
        const el = document.getElementById(id);
        let tam = TAMANOS_ROTULO[id];
        el.style.fontSize = tam + 'pt';
        while (el.scrollWidth > el.clientWidth && tam > 12) {
            tam -= 2;
            el.style.fontSize = tam + 'pt';
        }
    }

    function abrirModalRotulo(datos) {
        document.getElementById('rot_sku').textContent   = datos.sku || '';
        document.getElementById('rot_desc').textContent  = datos.descripcion || '';
        document.getElementById('rot_lote').textContent  = datos.lote || '';
        document.getElementById('rot_venc').textContent  = formatearFecha(datos.vencimiento);
        // N° Cajas: la cantidad del registro está en UNIDADES, así que el servidor ya la
        // convirtió a cajas con `unidades_por_caja` de la maestra de materiales. Si ese SKU no
        // tiene el dato en la maestra viene vacío y se muestra "—" (no se inventa un número).
        document.getElementById('rot_cajas').textContent = datos.cajas || '—';

        const hoy = new Date();
        document.getElementById('rot_fecha_hoy').textContent =
            `${String(hoy.getDate()).padStart(2, '0')}/${String(hoy.getMonth() + 1).padStart(2, '0')}/${hoy.getFullYear()}`;

        const juliano = calcularDiaJuliano(datos.lote);
        const celdaJuliano = document.getElementById('rot_juliano');
        const nota = document.getElementById('rotulo_nota_juliano');

        if (juliano) {
            celdaJuliano.textContent = juliano;
            nota.textContent = '';
            nota.classList.remove('rotulo-nota-alerta');
        } else {
            celdaJuliano.textContent = '—';
            nota.textContent = 'El Día Juliano sale del lote leído como máquina + día del año (3 dígitos) + año (2 dígitos), '
                + 'ej. "T2 L 1113726" → día 137 de 2026. Este lote no tiene ese bloque numérico, así que queda en blanco.';
            nota.classList.add('rotulo-nota-alerta');
        }

        modalRotulo.classList.add('active');

        // El ajuste va DESPUÉS de mostrar el modal: con el modal oculto los anchos miden 0
        // y el cálculo de "¿entra o no entra?" daría cualquier cosa.
        Object.keys(TAMANOS_ROTULO).forEach(ajustarTextoAlAncho);
    }

    function cerrarModalRotulo() {
        modalRotulo.classList.remove('active');
    }

    // Delegación: sirve tanto para las filas que renderiza PHP como para las del refresco AJAX
    tbody?.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-rotulo');
        if (!btn) return;
        abrirModalRotulo({
            sku:         btn.dataset.sku,
            descripcion: btn.dataset.descripcion,
            lote:        btn.dataset.lote,
            vencimiento: btn.dataset.vencimiento,
            cajas:       btn.dataset.cajas,
        });
    });

    document.getElementById('modal-close-rotulo')?.addEventListener('click', cerrarModalRotulo);
    document.getElementById('btn-cerrar-modal-rotulo')?.addEventListener('click', cerrarModalRotulo);

    // Impresión: el rótulo se MUEVE a un contenedor hijo directo de <body> porque al imprimir
    // se oculta todo lo demás, y un elemento con un ancestro en display:none no se puede volver
    // a mostrar desde el descendiente. Al terminar se devuelve a su lugar dentro del modal.
    document.getElementById('btn-imprimir-rotulo')?.addEventListener('click', function () {
        const hoja = document.getElementById('rotulo-hoja');
        const contenedorOriginal = hoja.parentNode;

        let areaImpresion = document.getElementById('rotulo-print-area');
        if (!areaImpresion) {
            areaImpresion = document.createElement('div');
            areaImpresion.id = 'rotulo-print-area';
            document.body.appendChild(areaImpresion);
        }

        areaImpresion.appendChild(hoja);
        document.body.classList.add('imprimiendo-rotulo');

        function restaurar() {
            contenedorOriginal.appendChild(hoja);
            document.body.classList.remove('imprimiendo-rotulo');
            window.removeEventListener('afterprint', restaurar);
        }
        window.addEventListener('afterprint', restaurar);

        window.print();
        // Respaldo por si el navegador no dispara afterprint (algunos lo omiten)
        setTimeout(function () {
            if (document.body.classList.contains('imprimiendo-rotulo')) restaurar();
        }, 1000);
    });

    // --- ALERTAS DE ÉXITO/ERROR (querystring tras redirect) ---
    const urlParams = new URLSearchParams(window.location.search);
    const exito = urlParams.get('exito');
    const error = urlParams.get('error');

    if (exito === 'creado') {
        Swal.fire({ icon: 'success', title: '¡Éxito!', text: 'Registro agregado correctamente.', confirmButtonColor: '#2e7d32', timer: 2500 });
    }

    if (error) {
        let mensajeError = 'Ocurrió un error inesperado.';
        if (error === 'vacio') mensajeError = 'Por favor completa todos los campos obligatorios.';
        else if (error === 'bd') mensajeError = 'Ocurrió un error al guardar en la base de datos.';
        Swal.fire({ icon: 'error', title: 'Atención', text: mensajeError, confirmButtonColor: '#d33' });
    }

    if (exito || error) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});
