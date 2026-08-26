// Colapsar/expandir una tarjeta de pedido en la pantalla de Pedidos. Global (fuera del
// DOMContentLoaded) a propósito: se llama desde el onclick inline del header, igual que
// toggleSeccion() en scripts_tienda.js — de ahí se copió el patrón, esa página no carga este script.
function toggleSeccionPedido(headerEl) {
    const seccion = headerEl.closest('.seccion-tienda');
    if (seccion) { seccion.classList.toggle('colapsada'); }
}

document.addEventListener('DOMContentLoaded', function () {

    // Margen de seguridad que se le exige a todo vehículo: la carga nunca puede usar la capacidad
    // completa. Definido por el usuario (2026-08-19): "se requiere que sobren tres toneladas".
    const MARGEN_SEGURIDAD_KG = 3000;

    // ---------------------------------------------------------------------------------
    // BUSCADOR EN PARTES (filtra las filas ya renderizadas; cada caja mira su propio data-)
    // ---------------------------------------------------------------------------------
    const tabla = document.getElementById('tabla-programacion');

    if (tabla) {
        const campos = [
            { input: document.getElementById('dp-buscador-pedido'),  dato: 'pedido' },
            { input: document.getElementById('dp-buscador-cliente'), dato: 'cliente' },
            { input: document.getElementById('dp-buscador-barrio'),  dato: 'barrio' },
            { input: document.getElementById('dp-buscador-placa'),   dato: 'placa' },
            { input: document.getElementById('dp-buscador-general'), dato: 'general' },
        ];

        const cuerpo = tabla.querySelector('tbody');
        let filaVacia = null;

        function mostrarSinResultados(mostrar) {
            if (mostrar && !filaVacia) {
                filaVacia = document.createElement('tr');
                filaVacia.innerHTML = '<td colspan="15" class="sin-registros">Ningún pedido coincide con la búsqueda.</td>';
                cuerpo.appendChild(filaVacia);
            } else if (!mostrar && filaVacia) {
                filaVacia.remove();
                filaVacia = null;
            }
        }

        // La tabla va partida en dos grupos ("Pendientes de Programar" y "Ya Programados"), así que
        // filtrar no es solo esconder filas: el encabezado de un grupo que se quedó sin resultados
        // tiene que desaparecer, y su resumen de kg/cajas tiene que reflejar lo que quedó a la
        // vista. Si no, el buscador muestra un título con "3 pedidos · 6.226 kg" encima de la nada.
        const encabezadosGrupo = cuerpo.querySelectorAll('tr[data-grupo]');
        const vaciosGrupo      = cuerpo.querySelectorAll('tr[data-grupo-vacio]');

        // Mismo formato que number_format() de PHP (coma para miles, punto decimal): el
        // encabezado lo pinta el servidor y lo repinta este JS, y si cada uno usara su
        // convención los kg cambiarían de aspecto apenas se toca el buscador.
        function formatearMiles(n, decimales) {
            return n.toLocaleString('en-US', {
                minimumFractionDigits: decimales,
                maximumFractionDigits: decimales,
            });
        }

        function filtrar() {
            let visibles = 0, reales = 0;
            const porGrupo = {};
            const hayBusqueda = campos.some(function (campo) {
                return (campo.input && campo.input.value || '').trim() !== '';
            });

            cuerpo.querySelectorAll('tr').forEach(function (fila) {
                if (fila === filaVacia || !fila.dataset.pedido) { return; }
                reales++;

                const coincide = campos.every(function (campo) {
                    const buscado = (campo.input && campo.input.value || '').trim().toLowerCase();
                    if (!buscado) { return true; }
                    return (fila.dataset[campo.dato] || '').toLowerCase().includes(buscado);
                });

                fila.style.display = coincide ? '' : 'none';
                if (!coincide) { return; }

                visibles++;
                const grupo = fila.dataset.pertenece;
                if (!grupo) { return; }
                if (!porGrupo[grupo]) { porGrupo[grupo] = { pedidos: 0, peso: 0, cajas: 0 }; }
                porGrupo[grupo].pedidos++;
                porGrupo[grupo].peso  += parseFloat(fila.dataset.peso)  || 0;
                porGrupo[grupo].cajas += parseFloat(fila.dataset.cajas) || 0;
            });

            encabezadosGrupo.forEach(function (encabezado) {
                const grupo = encabezado.dataset.grupo;
                const total = porGrupo[grupo];
                // Sin búsqueda el encabezado se ve siempre, aunque el grupo esté vacío: es la forma
                // de enterarse de que "no queda nada pendiente", que es justamente la buena noticia.
                encabezado.style.display = (!hayBusqueda || total) ? '' : 'none';

                const resumen = encabezado.querySelector('[data-grupo-resumen]');
                if (!resumen) { return; }
                const t = total || { pedidos: 0, peso: 0, cajas: 0 };
                resumen.textContent = t.pedidos + ' pedido(s) · '
                    + formatearMiles(t.peso, 1) + ' kg · '
                    + formatearMiles(t.cajas, 0) + ' cajas';
            });

            // El cartel de "grupo vacío" solo tiene sentido sin búsqueda; con búsqueda activa el
            // grupo entero ya se ocultó.
            vaciosGrupo.forEach(function (fila) {
                fila.style.display = hayBusqueda ? 'none' : '';
            });

            mostrarSinResultados(reales > 0 && visibles === 0);
        }

        campos.forEach(function (campo) {
            if (campo.input) { campo.input.addEventListener('input', filtrar); }
        });
    }

    // ---------------------------------------------------------------------------------
    // MODAL "MODIFICAR MEDIO DE TRANSPORTE" (solo existe en Programación — el resto del
    // archivo sigue de largo en las otras páginas de Despacho, por eso esto es un `if`,
    // no un `return` que cortaría también el bloque de Clientes de más abajo)
    // ---------------------------------------------------------------------------------
    const modal = document.getElementById('modal-transporte');
    if (modal) {

    const selVehiculo  = document.getElementById('mt_id_vehiculo');
    const inpCantidad  = document.getElementById('mt_cantidad_vehiculos');
    const avisoCap     = document.getElementById('mt_aviso_capacidad');
    let pesoPedidoKg = 0;

    // Opciones del select a partir de los vehículos cargados en la BD
    (function cargarVehiculos() {
        if (!Array.isArray(DESPACHO_VEHICULOS) || DESPACHO_VEHICULOS.length === 0) {
            const opcion = document.createElement('option');
            opcion.value = '';
            opcion.textContent = 'No hay vehículos cargados todavía';
            opcion.disabled = true;
            selVehiculo.appendChild(opcion);
            return;
        }
        DESPACHO_VEHICULOS.forEach(function (v) {
            const opcion = document.createElement('option');
            opcion.value = v.id_vehiculo;
            opcion.textContent = v.tipo + (v.placa ? ' — ' + v.placa : '') +
                ' (' + Number(v.capacidad_kg).toLocaleString('es-CO') + ' kg)';
            opcion.dataset.capacidad = v.capacidad_kg;
            opcion.dataset.placa = v.placa || '';
            selVehiculo.appendChild(opcion);
        });
    })();

    // La placa puede ser un <select> (Locales: elige de su flota) o un <input> de texto
    // (Nacionales: la escribe a mano, el camión lo pone el transportador). Todo lo que sigue
    // pregunta cuál de los dos es en vez de asumir el select, que es lo que había antes.
    const campoPlaca = document.getElementById('mt_placa');
    const placaEsLista = !!campoPlaca && campoPlaca.tagName === 'SELECT';
    const selPlaca = placaEsLista ? campoPlaca : null;
    (function cargarPlacas() {
        if (!selPlaca) { return; }   // un campo de texto no lleva opciones

        const conPlaca = (Array.isArray(DESPACHO_VEHICULOS) ? DESPACHO_VEHICULOS : [])
            .filter(function (v) { return v.placa; });

        if (conPlaca.length === 0) {
            const opcion = document.createElement('option');
            opcion.value = '';
            opcion.textContent = 'No hay placas registradas — cargalas en Gestionar Vehículos';
            opcion.disabled = true;
            selPlaca.appendChild(opcion);
            return;
        }

        conPlaca.forEach(function (v) {
            const opcion = document.createElement('option');
            opcion.value = v.placa;
            opcion.textContent = v.placa + ' — ' + v.tipo;
            opcion.dataset.idVehiculo = v.id_vehiculo;
            selPlaca.appendChild(opcion);
        });
    })();

    // Solo aplica al <select>: un campo de texto no sabe a qué vehículo de la flota apunta.
    // Elegir la placa deja el tipo de vehículo en el que le corresponde: son el mismo camión, y
    // que quedaran en desacuerdo era lo que hacía que el aviso de capacidad mintiera.
    selPlaca?.addEventListener('change', function () {
        const opcion = this.options[this.selectedIndex];
        const idVehiculo = opcion && opcion.dataset.idVehiculo;
        if (idVehiculo) {
            selVehiculo.value = idVehiculo;
            evaluarCapacidad();
        }
    });

    // Regla del usuario: si el vehículo elegido no puede con el pedido, hay que partirlo en tantos
    // envíos como haga falta. La capacidad utilizable descuenta el margen de seguridad.
    function evaluarCapacidad() {
        if (!avisoCap) { return; }

        const opcion = selVehiculo.options[selVehiculo.selectedIndex];
        const capacidad = opcion && opcion.dataset.capacidad ? Number(opcion.dataset.capacidad) : 0;
        const cantidad = Math.max(1, parseInt(inpCantidad.value, 10) || 1);

        if (!capacidad) {
            avisoCap.textContent = '';
            return;
        }

        const utilPorVehiculo = Math.max(0, capacidad - MARGEN_SEGURIDAD_KG);
        const utilTotal = utilPorVehiculo * cantidad;

        if (utilPorVehiculo <= 0) {
            avisoCap.textContent = 'Ese vehículo no supera el margen de seguridad de ' +
                MARGEN_SEGURIDAD_KG.toLocaleString('es-CO') + ' kg.';
            avisoCap.style.color = '#c62828';
            return;
        }

        if (pesoPedidoKg <= utilTotal) {
            avisoCap.textContent = 'Entra: ' + pesoPedidoKg.toLocaleString('es-CO') + ' kg de ' +
                utilTotal.toLocaleString('es-CO') + ' kg utilizables (' +
                capacidad.toLocaleString('es-CO') + ' kg menos ' +
                MARGEN_SEGURIDAD_KG.toLocaleString('es-CO') + ' kg de margen).';
            avisoCap.style.color = '#2e7d32';
            mostrarBotonDividir(false);
            return;
        }

        const necesarios = Math.ceil(pesoPedidoKg / utilPorVehiculo);
        avisoCap.textContent = 'No entra: el pedido pesa ' + pesoPedidoKg.toLocaleString('es-CO') +
            ' kg y con este vehículo solo se pueden cargar ' + utilTotal.toLocaleString('es-CO') +
            ' kg. Hacen falta ' + necesarios + ' vehículos, o partir el pedido en ' + necesarios + ' envíos.';
        avisoCap.style.color = '#c62828';
        mostrarBotonDividir(true, necesarios);
    }

    // El botón de dividir solo tiene sentido cuando el pedido NO entra: el resto del tiempo
    // partirlo sería empeorar la carga sin motivo.
    function mostrarBotonDividir(mostrar, envios) {
        const form = document.getElementById('form-dividir-pedido');
        if (!form) { return; }

        if (!mostrar) { form.style.display = 'none'; return; }

        document.getElementById('mtd_referencia').value = document.getElementById('mt_referencia').value;
        document.getElementById('mtd_id_vehiculo').value = selVehiculo.value;
        document.getElementById('mtd_cantidad_envios').textContent = envios;
        form.style.display = '';
    }

    // Deja el select de placas en la del pedido. Si esa placa ya no está en la flota (se escribió
    // a mano antes de que hubiera gestión de vehículos, o se borró el vehículo), se agrega como
    // opción suelta: si no, abrir el modal y guardar borraría la placa sin que nadie lo pida.
    function fijarPlacaSeleccionada(placa) {
        if (!campoPlaca) { return; }
        if (!placaEsLista) { campoPlaca.value = placa || ''; return; }

        selPlaca.querySelectorAll('option[data-huerfana]').forEach(function (o) { o.remove(); });
        selPlaca.value = placa || '';

        if (placa && selPlaca.value !== placa) {
            const opcion = document.createElement('option');
            opcion.value = placa;
            opcion.textContent = placa + ' — fuera de la flota';
            opcion.dataset.huerfana = '1';
            selPlaca.appendChild(opcion);
            selPlaca.value = placa;
        }
    }

    function abrirModalTransporte(boton) {
        document.getElementById('mt_referencia').value  = boton.dataset.referencia || '';
        document.getElementById('mt_parte').value       = boton.dataset.parte || '';
        fijarPlacaSeleccionada(boton.dataset.placa || '');
        document.getElementById('mt_consecutivo').value = boton.dataset.consecutivo || '';
        document.getElementById('mt_observacion').value = boton.dataset.observacion || '';
        inpCantidad.value  = boton.dataset.cantidad || 1;
        selVehiculo.value  = boton.dataset.vehiculo && boton.dataset.vehiculo !== '0'
            ? boton.dataset.vehiculo : '';

        pesoPedidoKg = Number(boton.dataset.peso) || 0;

        const etiqueta = (boton.dataset.referencia || '') + (boton.dataset.parte ? '-' + boton.dataset.parte : '');
        document.getElementById('mt_titulo_pedido').textContent = etiqueta;
        document.getElementById('mt_titulo_peso').textContent = pesoPedidoKg.toLocaleString('es-CO') + ' kg';

        evaluarCapacidad();
        modal.classList.add('active');   // NUNCA con style.display: quedaría invisible por la opacidad
    }

    function cerrarModalTransporte() {
        modal.classList.remove('active');
    }

    document.querySelectorAll('.btn-transporte').forEach(function (boton) {
        boton.addEventListener('click', function () { abrirModalTransporte(this); });
    });

    document.getElementById('cerrar-modal-transporte').addEventListener('click', cerrarModalTransporte);
    document.getElementById('cancelar-modal-transporte').addEventListener('click', cerrarModalTransporte);

    modal.addEventListener('click', function (e) {
        if (e.target === modal) { cerrarModalTransporte(); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { cerrarModalTransporte(); }
    });

    selVehiculo.addEventListener('change', evaluarCapacidad);
    inpCantidad.addEventListener('input', evaluarCapacidad);

    // El espejo del listener del select de placas: elegir un vehículo concreto (uno que tiene
    // placa) también fija la placa. Un tipo genérico no toca la placa: no sabe cuál es.
    selVehiculo.addEventListener('change', function () {
        const opcion = this.options[this.selectedIndex];
        if (opcion && opcion.dataset.placa) { fijarPlacaSeleccionada(opcion.dataset.placa); }
    });

    document.getElementById('mt_menos').addEventListener('click', function () {
        inpCantidad.value = Math.max(1, (parseInt(inpCantidad.value, 10) || 1) - 1);
        evaluarCapacidad();
    });
    document.getElementById('mt_mas').addEventListener('click', function () {
        inpCantidad.value = Math.min(20, (parseInt(inpCantidad.value, 10) || 1) + 1);
        evaluarCapacidad();
    });

    } // fin del bloque del modal de transporte

    // ---------------------------------------------------------------------------------
    // GESTIONAR VEHÍCULOS: la flota con la que se despacha.
    // Un solo formulario hace alta y edición — el lápiz de cada fila lo cambia de modo — para no
    // apilar un modal sobre otro, que con .modal-overlay queda a medio camino.
    // ---------------------------------------------------------------------------------
    (function () {
        const modalVehiculos = document.getElementById('modal-vehiculos');
        if (!modalVehiculos) { return; }   // no estamos en Programación

        const form        = document.getElementById('form-vehiculo');
        const inpAccion   = document.getElementById('mv_accion');
        const inpId       = document.getElementById('mv_id');
        const inpPlaca    = document.getElementById('mv_placa');
        const inpTipo     = document.getElementById('mv_tipo');
        const inpCap      = document.getElementById('mv_capacidad');
        const chkActivo   = document.getElementById('mv_activo');
        const tituloForm  = document.getElementById('mv_titulo_form');
        const btnGuardar  = document.getElementById('mv_guardar');
        const btnCancelar = document.getElementById('mv_cancelar_edicion');

        const abrir  = function () { modalVehiculos.classList.add('active'); };
        const cerrar = function () { modalVehiculos.classList.remove('active'); };

        document.getElementById('btn-abrir-vehiculos')?.addEventListener('click', abrir);
        document.getElementById('cerrar-modal-vehiculos')?.addEventListener('click', cerrar);
        document.getElementById('cancelar-modal-vehiculos')?.addEventListener('click', cerrar);
        modalVehiculos.addEventListener('click', function (e) { if (e.target === modalVehiculos) { cerrar(); } });

        // Guardar recarga la página: el controlador vuelve con ?gestion=vehiculos y el panel se
        // reabre solo, en vez de dejar al usuario en la tabla después de cada alta.
        if (typeof ABRIR_GESTION_VEHICULOS !== 'undefined' && ABRIR_GESTION_VEHICULOS) { abrir(); }

        function modoAlta() {
            inpAccion.value = 'crear_vehiculo';
            inpId.value = '';
            form.reset();
            chkActivo.checked = true;
            tituloForm.textContent = 'Agregar vehículo';
            btnGuardar.innerHTML = '<i class="fa-solid fa-plus"></i> Agregar vehículo';
            btnCancelar.style.display = 'none';
            document.querySelectorAll('.fila-vehiculo-editando')
                .forEach(function (tr) { tr.classList.remove('fila-vehiculo-editando'); });
        }

        btnCancelar.addEventListener('click', modoAlta);

        document.querySelectorAll('.btn-editar-vehiculo').forEach(function (enlace) {
            enlace.addEventListener('click', function (e) {
                e.preventDefault();   // son <a href="#">, si no la página salta arriba

                inpAccion.value = 'editar_vehiculo';
                inpId.value     = this.dataset.id;
                if (inpPlaca) { inpPlaca.value = this.dataset.placa || ''; }
                inpTipo.value   = this.dataset.tipo || '';
                inpCap.value    = this.dataset.capacidad || '';
                chkActivo.checked = this.dataset.activo === '1';

                tituloForm.textContent = 'Editar ' + (this.dataset.placa || this.dataset.tipo);
                btnGuardar.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Guardar cambios';
                btnCancelar.style.display = '';

                document.querySelectorAll('.fila-vehiculo-editando')
                    .forEach(function (tr) { tr.classList.remove('fila-vehiculo-editando'); });
                this.closest('tr').classList.add('fila-vehiculo-editando');

                // Sin campo de placa (Nacionales), el foco va al primer campo que sí existe
                (inpPlaca || inpTipo).focus();
            });
        });

        // Al escribir un tipo que ya existe, se propone su capacidad — pero solo si el campo está
        // vacío: pisar un número que la persona acaba de escribir sería peor que no ayudar.
        inpTipo.addEventListener('input', function () {
            if (inpCap.value !== '') { return; }
            const conocido = (Array.isArray(DESPACHO_VEHICULOS) ? DESPACHO_VEHICULOS : [])
                .find(function (v) { return v.tipo.toLowerCase() === inpTipo.value.trim().toLowerCase(); });
            if (conocido) { inpCap.value = Number(conocido.capacidad_kg); }
        });

        document.querySelectorAll('.btn-eliminar-vehiculo').forEach(function (enlace) {
            enlace.addEventListener('click', function (e) {
                e.preventDefault();

                const id       = this.dataset.id;
                const etiqueta = this.dataset.etiqueta;
                const enUso    = parseInt(this.dataset.enUso, 10) || 0;

                // La FK es ON DELETE SET NULL: borrar no falla, deja los pedidos sin tipo de
                // vehículo. Se avisa el número en vez de dejar que pase callado.
                const advertencia = enUso > 0
                    ? '<br><br><strong>Ojo:</strong> está asignado a ' + enUso + ' pedido(s) programado(s). ' +
                      'Esos pedidos quedan sin tipo de vehículo (la placa escrita se mantiene).'
                    : '';

                Swal.fire({
                    title: '¿Eliminar ' + etiqueta + '?',
                    html: 'El vehículo sale de la flota y deja de aparecer al programar.' + advertencia,
                    icon: enUso > 0 ? 'warning' : 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#c62828',
                    cancelButtonColor: '#546e7a',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar',
                }).then(function (resultado) {
                    if (resultado.isConfirmed) {
                        window.location = BASE_URL + '/modules/despacho/controller_despacho.php' +
                            '?accion=eliminar_vehiculo&id=' + encodeURIComponent(id) +
                            '&csrf_token=' + encodeURIComponent(CSRF_TOKEN);
                    }
                });
            });
        });
    })();

    // ---------------------------------------------------------------------------------
    // CLIENTES: abrir Agregar / Editar, y confirmar antes de eliminar
    // ---------------------------------------------------------------------------------
    const modalCrearCliente = document.getElementById('modal-crear-cliente');
    const modalEditarCliente = document.getElementById('modal-editar-cliente');

    if (modalCrearCliente) {
        const btnAbrir = document.getElementById('btn-abrir-crear-cliente');
        const cerrar = function () { modalCrearCliente.classList.remove('active'); };

        if (btnAbrir) {
            btnAbrir.addEventListener('click', function () { modalCrearCliente.classList.add('active'); });
        }
        document.getElementById('cerrar-modal-crear-cliente').addEventListener('click', cerrar);
        document.getElementById('cancelar-modal-crear-cliente').addEventListener('click', cerrar);
        modalCrearCliente.addEventListener('click', function (e) {
            if (e.target === modalCrearCliente) { cerrar(); }
        });
    }

    if (modalEditarCliente) {
        const cerrar = function () { modalEditarCliente.classList.remove('active'); };

        function abrirModalEditarCliente(boton, evento) {
            if (evento) { evento.preventDefault(); } // son <a href="#">, como en Administrar Usuarios
            document.getElementById('ec_deudor_oculto').value = boton.dataset.deudor || '';
            document.getElementById('ec_deudor').value         = boton.dataset.deudor || '';
            document.getElementById('ec_nif').value             = boton.dataset.nif || '';
            document.getElementById('ec_nombre1').value         = boton.dataset.nombre1 || '';
            document.getElementById('ec_nombre2').value         = boton.dataset.nombre2 || '';
            document.getElementById('ec_calle').value           = boton.dataset.calle || '';
            document.getElementById('ec_poblacion').value       = boton.dataset.poblacion || '';
            document.getElementById('ec_distrito').value        = boton.dataset.distrito || '';
            document.getElementById('ec_denominacion').value    = boton.dataset.denominacion || '';
            document.getElementById('ec_telefono').value        = boton.dataset.telefono || '';
            document.getElementById('ec_zona_transporte').value = boton.dataset.zonaTransporte || '';
            modalEditarCliente.classList.add('active');
        }

        document.querySelectorAll('.btn-editar-cliente').forEach(function (boton) {
            boton.addEventListener('click', function (e) { abrirModalEditarCliente(this, e); });
        });

        document.getElementById('cerrar-modal-editar-cliente').addEventListener('click', cerrar);
        document.getElementById('cancelar-modal-editar-cliente').addEventListener('click', cerrar);
        modalEditarCliente.addEventListener('click', function (e) {
            if (e.target === modalEditarCliente) { cerrar(); }
        });
    }

    // Confirmación con SweetAlert2 antes de borrar, igual que en Administrar Productos/Usuarios
    document.querySelectorAll('.btn-eliminar-cliente').forEach(function (boton) {
        boton.addEventListener('click', function (e) {
            e.preventDefault(); // es <a href="#">, como en Administrar Usuarios
            const deudor = this.dataset.deudor;
            const nombre = this.dataset.nombre || deudor;

            Swal.fire({
                title: '¿Eliminar este cliente?',
                text: 'Se eliminará el cliente ' + nombre + ' (' + deudor + '). Los pedidos del corte que ya lo referencian conservan el código, pero dejarán de mostrar sus datos.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6e7881',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
            }).then(function (resultado) {
                if (resultado.isConfirmed) {
                    window.location.href = BASE_URL + '/modules/despacho/controller_despacho.php?accion=eliminar_cliente&deudor=' +
                        encodeURIComponent(deudor) + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN);
                }
            });
        });
    });

    // ---------------------------------------------------------------------------------
    // PEDIDOS: buscador sobre las tarjetas colapsables (código, cliente, SKU o descripción).
    // Arrancan todas colapsadas (ver pedidos.php); al buscar, las que coinciden se expanden
    // solas y las que no coinciden se ocultan del todo — igual criterio que Tienda con sus
    // secciones, pero acá se compara contra el texto ya armado en data-busqueda de cada tarjeta,
    // no contra tarjetas internas (el pedido entero es la unidad que se muestra u oculta).
    // ---------------------------------------------------------------------------------
    const buscadorPedidos = document.getElementById('buscador-pedidos');
    if (buscadorPedidos) {
        const tarjetasPedido = document.querySelectorAll('#contenedor-pedidos .seccion-tienda');

        buscadorPedidos.addEventListener('input', function () {
            const filtro = this.value.trim().toLowerCase();

            tarjetasPedido.forEach(function (tarjeta) {
                if (filtro === '') {
                    tarjeta.style.display = '';
                    tarjeta.classList.add('colapsada');
                    return;
                }
                const coincide = (tarjeta.dataset.busqueda || '').includes(filtro);
                tarjeta.style.display = coincide ? '' : 'none';
                tarjeta.classList.toggle('colapsada', !coincide);
            });
        });
    }

    // ---------------------------------------------------------------------------------
    // ANEXAR PEDIDOS AL CORTE: tildar varios y mandarlos juntos.
    // El botón de cada tarjeta no pasa por acá — es un submit con su propio name, así que anexar
    // de a uno sigue andando aunque este bloque no corra.
    // ---------------------------------------------------------------------------------
    const btnAnexarSeleccionados = document.getElementById('btn-anexar-seleccionados');
    if (btnAnexarSeleccionados) {
        const checks = document.querySelectorAll('.chk-anexar');
        const chkTodos = document.getElementById('chk-anexar-todos');
        const etiquetaBase = btnAnexarSeleccionados.innerHTML;

        // Peso de lo tildado + vehículo recomendado (pedido del usuario 2026-08-21): compara
        // contra la capacidad ÚTIL de cada tipo de vehículo (mismo margen de 3.000 kg que usa
        // Programación) y sugiere el más chico que alcance, para no mandar de más un Botellero
        // cuando entra en un Turbo.
        const resumenSeleccion   = document.getElementById('resumen-seleccion-pedidos');
        const resumenPeso        = document.getElementById('resumen-peso-seleccion');
        const resumenVehiculo    = document.getElementById('resumen-vehiculo-recomendado');

        // Un tipo puede repetirse (varias placas de un Turbo, por ejemplo): se queda con la
        // mayor capacidad vista para ese tipo, y se ordena de menor a mayor capacidad útil para
        // recomendar siempre el más chico que alcance.
        const tiposVehiculo = {};
        (Array.isArray(DESPACHO_VEHICULOS) ? DESPACHO_VEHICULOS : []).forEach(function (v) {
            const capacidad = Number(v.capacidad_kg) || 0;
            if (!tiposVehiculo[v.tipo] || capacidad > tiposVehiculo[v.tipo]) { tiposVehiculo[v.tipo] = capacidad; }
        });
        const vehiculosOrdenados = Object.keys(tiposVehiculo).map(function (tipo) {
            const capacidad = tiposVehiculo[tipo];
            return { tipo: tipo, capacidad: capacidad, util: Math.max(0, capacidad - MARGEN_SEGURIDAD_KG) };
        }).sort(function (a, b) { return a.util - b.util; });

        function actualizarResumenSeleccion() {
            if (!resumenSeleccion) { return; }

            const marcados = document.querySelectorAll('.chk-anexar:checked');
            if (marcados.length === 0) { resumenSeleccion.style.display = 'none'; return; }

            let pesoTotal = 0;
            let incompleto = false;
            marcados.forEach(function (chk) {
                pesoTotal += Number(chk.dataset.peso) || 0;
                if (chk.dataset.pesoIncompleto === '1') { incompleto = true; }
            });

            resumenSeleccion.style.display = 'flex';
            resumenPeso.textContent = 'Peso seleccionado: ' + pesoTotal.toLocaleString('es-CO', { maximumFractionDigits: 1 }) + ' kg'
                + (incompleto ? ' (hay SKU sin maestra: el peso real es mayor)' : '');

            if (vehiculosOrdenados.length === 0) {
                resumenVehiculo.textContent = 'No hay vehículos cargados en Gestionar Vehículos para recomendar uno.';
                resumenVehiculo.style.color = '#8497B0';
                return;
            }

            const apto = vehiculosOrdenados.find(function (v) { return v.util >= pesoTotal; });
            if (apto) {
                resumenVehiculo.textContent = 'Vehículo recomendado: ' + apto.tipo + ' ('
                    + apto.capacidad.toLocaleString('es-CO') + ' kg, ' + apto.util.toLocaleString('es-CO') + ' kg útiles)';
                resumenVehiculo.style.color = '#2c4a68';
            } else {
                const masGrande = vehiculosOrdenados[vehiculosOrdenados.length - 1];
                resumenVehiculo.textContent = 'No entra en un solo vehículo: ni siquiera en ' + masGrande.tipo
                    + ' (' + masGrande.util.toLocaleString('es-CO') + ' kg útiles). Va a haber que dividirlo en Programación.';
                resumenVehiculo.style.color = '#c62828';
            }
        }

        function refrescarBotonAnexar() {
            const elegidos = document.querySelectorAll('.chk-anexar:checked').length;
            btnAnexarSeleccionados.disabled = elegidos === 0;
            btnAnexarSeleccionados.innerHTML = elegidos === 0
                ? etiquetaBase
                : etiquetaBase + ' (' + elegidos + ')';
            if (chkTodos) {
                chkTodos.checked = elegidos > 0 && elegidos === checks.length;
                chkTodos.indeterminate = elegidos > 0 && elegidos < checks.length;
            }
            actualizarResumenSeleccion();
        }

        checks.forEach(function (chk) { chk.addEventListener('change', refrescarBotonAnexar); });

        chkTodos?.addEventListener('change', function () {
            const marcar = this.checked;
            checks.forEach(function (chk) { chk.checked = marcar; });
            refrescarBotonAnexar();
        });

        refrescarBotonAnexar();
    }

    // Enter en el buscador de pedidos no debe disparar el submit del form de anexar (el buscador
    // filtra en vivo, no necesita enviarse). Va acá y no en el bloque del buscador porque solo
    // tiene sentido cuando existe ese form.
    document.getElementById('buscador-pedidos')?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); }
    });

    // ---------------------------------------------------------------------------------
    // FORMATO A: crear (con previsualización de la placa elegida), editar, ver/imprimir y eliminar.
    // ---------------------------------------------------------------------------------
    (function () {
        const modalCrear = document.getElementById('modal-crear-formato-a');
        const modalVer = document.getElementById('modal-ver-formato-a');
        const modalEditar = document.getElementById('modal-editar-formato-a');
        if (!modalCrear && !modalVer) { return; } // no estamos en la pantalla de Formato A

        function escaparHtmlFa(texto) {
            const div = document.createElement('div');
            div.textContent = texto ?? '';
            return div.innerHTML;
        }

        // ---- Modal Crear: cargar placas + previsualizar pedidos al elegir una ----
        if (modalCrear) {
            const selPlaca = document.getElementById('cfa_placa');
            const previaWrap = document.getElementById('cfa_previa_wrap');
            const previaTbody = document.getElementById('cfa_previa_tbody');

            if (Array.isArray(FORMATO_A_PLACAS)) {
                FORMATO_A_PLACAS.forEach(function (p) {
                    const opcion = document.createElement('option');
                    opcion.value = p.placa;
                    opcion.textContent = p.placa + (p.tipo_vehiculo ? ' — ' + p.tipo_vehiculo : '') +
                        ' (' + p.pedidos + ' pedido(s), ' + Number(p.peso).toLocaleString('es-CO', { maximumFractionDigits: 1 }) + ' kg)';
                    opcion.dataset.tipoVehiculo = p.tipo_vehiculo || '';
                    selPlaca.appendChild(opcion);
                });
            }

            selPlaca?.addEventListener('change', function () {
                const placa = this.value;

                // El tipo de vehículo ya lo sabe la placa: se copia al hidden en vez de pedirlo
                // (el formulario solo pregunta placa y observaciones).
                const campoTipo = document.getElementById('cfa_tipo_vehiculo');
                const opcionElegida = this.options[this.selectedIndex];
                if (campoTipo) { campoTipo.value = (opcionElegida && opcionElegida.dataset.tipoVehiculo) || ''; }

                if (!placa) { previaWrap.style.display = 'none'; return; }

                fetch(BASE_URL + '/modules/despacho/controller_despacho.php?accion=pedidos_por_placa&placa=' + encodeURIComponent(placa))
                    .then(function (r) { return r.json(); })
                    .then(function (pedidos) {
                        if (!Array.isArray(pedidos) || pedidos.length === 0) {
                            previaTbody.innerHTML = '<tr><td colspan="6" class="sin-registros">Sin pedidos para esta placa.</td></tr>';
                        } else {
                            previaTbody.innerHTML = pedidos.map(function (p) {
                                return '<tr>' +
                                    '<td class="text-center">' + (p.consecutivo ?? '') + '</td>' +
                                    '<td>' + escaparHtmlFa(p.referencia) + (p.parte ? '-' + escaparHtmlFa(p.parte) : '') + '</td>' +
                                    '<td>' + escaparHtmlFa(p.cliente) + '</td>' +
                                    '<td>' + escaparHtmlFa(p.municipio) + '</td>' +
                                    '<td class="text-center">' + Number(p.peso).toFixed(1) + '</td>' +
                                    '<td class="text-center">' + Number(p.cajas).toFixed(0) + '</td>' +
                                    '</tr>';
                            }).join('');
                        }
                        previaWrap.style.display = '';
                    })
                    .catch(function (e) { console.error('Error al previsualizar pedidos de la placa:', e); });
            });

            const cerrarCrear = function () { modalCrear.classList.remove('active'); };
            document.getElementById('btn-abrir-crear-formato-a')?.addEventListener('click', function () {
                modalCrear.classList.add('active');
            });
            document.getElementById('cerrar-modal-crear-formato-a')?.addEventListener('click', cerrarCrear);
            document.getElementById('cancelar-modal-crear-formato-a')?.addEventListener('click', cerrarCrear);
            modalCrear.addEventListener('click', function (e) { if (e.target === modalCrear) { cerrarCrear(); } });
        }

        // ---- Modal Editar: transcribir lo que se llenó a mano sobre la hoja impresa ----
        if (modalEditar) {
            const cerrarEditar = function () { modalEditar.classList.remove('active'); };

            document.querySelectorAll('.btn-editar-formato-a').forEach(function (enlace) {
                enlace.addEventListener('click', function (e) {
                    e.preventDefault();   // es un <a href="#">, si no la página salta arriba

                    fetch(BASE_URL + '/modules/despacho/controller_despacho.php?accion=obtener_formato_a&id=' +
                          encodeURIComponent(this.dataset.id))
                        .then(function (r) { return r.json(); })
                        .then(function (f) {
                            if (!f || f.error) { return; }

                            document.getElementById('efa_id').value = f.id_formato_a;
                            document.getElementById('efa_titulo_placa').textContent = f.placa || '';
                            const cuantos = Array.isArray(f.lineas) ? f.lineas.length : 0;
                            document.getElementById('efa_titulo_pedidos').textContent =
                                cuantos + ' pedido(s) congelado(s)';

                            // Los únicos dos campos editables. El resto de la cabecera se llena a
                            // mano sobre la hoja impresa, así que ni se muestra ni se manda —y el
                            // modelo, al no recibirlas, deja esas columnas como estaban.
                            ['fecha_programacion', 'observaciones'].forEach(function (campo) {
                                const input = document.getElementById('efa_' + campo);
                                if (input) { input.value = f[campo] ?? ''; }
                            });

                            modalEditar.classList.add('active');
                        })
                        .catch(function (err) { console.error('Error al cargar el Formato A para editar:', err); });
                });
            });

            document.getElementById('cerrar-modal-editar-formato-a')?.addEventListener('click', cerrarEditar);
            document.getElementById('cancelar-modal-editar-formato-a')?.addEventListener('click', cerrarEditar);
            modalEditar.addEventListener('click', function (e) { if (e.target === modalEditar) { cerrarEditar(); } });
        }

        // ---- Modal Ver/Imprimir ----
        if (modalVer) {
            const cerrarVer = function () { modalVer.classList.remove('active'); };

            function abrirModalVer(id) {
                fetch(BASE_URL + '/modules/despacho/controller_despacho.php?accion=obtener_formato_a&id=' + encodeURIComponent(id))
                    .then(function (r) { return r.json(); })
                    .then(function (f) {
                        if (!f || f.error) { return; }

                        // En la hoja, los campos que nadie llenó quedan en blanco (no con un
                        // guion): un formato impreso con "—" en cada casilla no se puede
                        // completar a mano. Por eso acá el vacío es vacío.
                        function fijar(id, valor) {
                            const celda = document.getElementById(id);
                            if (celda) { celda.textContent = (valor === null || valor === undefined) ? '' : valor; }
                        }

                        fijar('fa_v_fecha_registro', f.fecha_registro
                            ? new Date(f.fecha_registro.replace(' ', 'T')).toLocaleString('es-CO') : '');

                        fijar('fa_v_placa', f.placa);
                        fijar('fa_v_placa_grande', f.placa);          // el recuadro grande J14:K17
                        fijar('fa_v_proceso', f.proceso);
                        fijar('fa_v_tipo_vehiculo', f.tipo_vehiculo);
                        fijar('fa_v_conductor', f.conductor);
                        fijar('fa_v_empresa_transportadora', f.empresa_transportadora);
                        fijar('fa_v_auditor', f.auditor);
                        // MySQL devuelve TIME como 06:30:00; la hoja escribe las horas sin segundos
                        function horaCorta(h) { return h ? String(h).slice(0, 5) : ''; }
                        fijar('fa_v_hora_inicio_cargue', horaCorta(f.hora_inicio_cargue));
                        fijar('fa_v_hora_fin_cargue', horaCorta(f.hora_fin_cargue));
                        fijar('fa_v_hora_despacho', horaCorta(f.hora_despacho));
                        fijar('fa_v_muelle_cargue', f.muelle_cargue);
                        fijar('fa_v_tipo_carga', f.tipo_carga);
                        fijar('fa_v_precintos_instalados', f.precintos_instalados);
                        fijar('fa_v_observaciones', f.observaciones);
                        fijar('fa_v_codigo_vehiculo', '');            // se llena a mano, como en la hoja

                        fijar('fa_v_fecha_cargue', f.fecha_cargue
                            ? new Date(f.fecha_cargue + 'T00:00:00').toLocaleDateString('es-CO') : '');
                        fijar('fa_v_fecha_programacion', f.fecha_programacion
                            ? new Date(f.fecha_programacion + 'T00:00:00').toLocaleDateString('es-CO') : '');

                        // La hoja pone entrada/salida en una sola casilla separadas por barra
                        const tEnt = f.temperatura_entrada || '';
                        const tSal = f.temperatura_salida || '';
                        fijar('fa_v_temperaturas', (tEnt || tSal) ? (tEnt + ' / ' + tSal) : '');

                        // E20: la lista con paréntesis para marcar con una X. Se marca el tipo
                        // guardado y los otros tres quedan vacíos para tacharlos a mano.
                        const carroceria = (f.tipo_carroceria || '').toUpperCase();
                        document.getElementById('fa_v_tipo_carroceria').innerHTML =
                            ['ESTACAS', 'FURGÓN', 'BOTELLERO', 'PLANCHÓN'].map(function (opcion) {
                                // El paréntesis mantiene su ancho esté marcado o no, para que la
                                // línea no se corra según cuál sea el tipo elegido.
                                const marca = '<span class="fa-marca">' +
                                    (opcion === carroceria ? 'X' : '') + '</span>';
                                return escaparHtmlFa(opcion) + ' (' + marca + ')';
                            }).join(' - ');

                        const tbody = document.getElementById('fa_v_lineas_tbody');
                        const lineas = Array.isArray(f.lineas) ? f.lineas : [];
                        let totalPeso = 0;
                        tbody.innerHTML = lineas.map(function (l) {
                            totalPeso += Number(l.peso) || 0;
                            return '<tr class="fa-linea">' +
                                '<td colspan="3">' + (l.consecutivo ?? '') + '</td>' +
                                '<td>' + escaparHtmlFa(l.referencia) + (l.parte ? '-' + escaparHtmlFa(l.parte) : '') + '</td>' +
                                '<td colspan="2" class="fa-linea-texto">' + escaparHtmlFa(l.cliente) + '</td>' +
                                '<td colspan="2" class="fa-linea-texto">' + escaparHtmlFa(l.destino) + '</td>' +
                                '<td>' + Number(l.peso).toFixed(1) + '</td>' +
                                '<td>' + Number(l.cajas).toFixed(0) + '</td>' +
                                '</tr>';
                        }).join('') || '<tr class="fa-linea"><td colspan="10">Sin pedidos.</td></tr>';

                        fijar('fa_v_total_peso', totalPeso.toFixed(1));

                        // ---- Detalle producto por producto (hoja "Formato Auditor") ----
                        // Agrupado por CLIENTE (el consecutivo de la ruta) con su fila "Total N",
                        // igual que la hoja. Vienen ya ordenados del servidor.
                        const tbodyProd = document.getElementById('fa_v_productos_tbody');
                        if (tbodyProd) {
                            const productos = Array.isArray(f.productos) ? f.productos : [];

                            function numero(valor, decimales) {
                                const n = Number(valor) || 0;
                                return n.toLocaleString('es-CO', {
                                    minimumFractionDigits: decimales, maximumFractionDigits: decimales,
                                });
                            }

                            let filas = '';
                            let grupo = null, subEstibas = 0, subSaldos = 0, subUnidades = 0;

                            function cerrarGrupo() {
                                if (grupo === null) { return; }
                                filas += '<tr class="fa-total-cliente">' +
                                    '<th class="fa-rotulo fa-izq" colspan="7">Total ' + escaparHtmlFa(grupo) + '</th>' +
                                    '<td>' + numero(subEstibas, 0) + '</td>' +
                                    '<td>' + numero(subSaldos, 0) + '</td>' +
                                    '<td>' + numero(subUnidades, 0) + '</td>' +
                                    '</tr>';
                            }

                            productos.forEach(function (p) {
                                const cliente = p.consecutivo ?? '';
                                if (cliente !== grupo) {
                                    cerrarGrupo();
                                    grupo = cliente;
                                    subEstibas = subSaldos = subUnidades = 0;
                                }
                                subEstibas  += Number(p.cajas_estibas) || 0;
                                subSaldos   += Number(p.cajas_saldos) || 0;
                                subUnidades += Number(p.unidades) || 0;

                                filas += '<tr class="fa-linea">' +
                                    '<td>' + escaparHtmlFa(cliente) + '</td>' +
                                    '<td>' + escaparHtmlFa(p.material) + '</td>' +
                                    '<td>' + escaparHtmlFa(p.ean13 || '') + '</td>' +
                                    '<td class="fa-linea-texto">' + escaparHtmlFa(p.texto_breve || '') + '</td>' +
                                    '<td>' + escaparHtmlFa(p.lote || '') + '</td>' +
                                    '<td>' + (p.fecha_vencimiento
                                        ? new Date(p.fecha_vencimiento + 'T00:00:00').toLocaleDateString('es-CO') : '') + '</td>' +
                                    '<td>' + escaparHtmlFa(p.ubicacion || '') + '</td>' +
                                    '<td>' + numero(p.cajas_estibas, 0) + '</td>' +
                                    '<td>' + numero(p.cajas_saldos, 0) + '</td>' +
                                    '<td>' + numero(p.unidades, 0) + '</td>' +
                                    '</tr>';
                            });
                            cerrarGrupo();

                            tbodyProd.innerHTML = filas ||
                                '<tr class="fa-linea"><td colspan="10">Este control no tiene desglose de productos guardado.</td></tr>';
                        }

                        modalVer.classList.add('active');
                    })
                    .catch(function (e) { console.error('Error al cargar el Formato A:', e); });
            }

            document.querySelectorAll('.btn-ver-formato-a').forEach(function (boton) {
                boton.addEventListener('click', function (e) {
                    e.preventDefault();
                    abrirModalVer(this.dataset.id);
                });
            });

            document.getElementById('cerrar-modal-ver-formato-a')?.addEventListener('click', cerrarVer);
            document.getElementById('cancelar-modal-ver-formato-a')?.addEventListener('click', cerrarVer);
            modalVer.addEventListener('click', function (e) { if (e.target === modalVer) { cerrarVer(); } });

            // Impresión: se MUEVE #fa_hoja a un contenedor hijo directo de <body> porque al
            // imprimir se oculta todo lo demás, y un elemento con un ancestro en display:none no
            // se puede volver a mostrar desde el descendiente (mismo mecanismo que el Rótulo del
            // Conciliador). Al terminar se devuelve a su lugar dentro del modal.
            document.getElementById('btn-imprimir-formato-a')?.addEventListener('click', function () {
                const hoja = document.getElementById('fa_hoja');
                const contenedorOriginal = hoja.parentNode;

                let areaImpresion = document.getElementById('formato-a-print-area');
                if (!areaImpresion) {
                    areaImpresion = document.createElement('div');
                    areaImpresion.id = 'formato-a-print-area';
                    document.body.appendChild(areaImpresion);
                }

                areaImpresion.appendChild(hoja);
                document.body.classList.add('imprimiendo-formato-a');

                function restaurar() {
                    contenedorOriginal.appendChild(hoja);
                    document.body.classList.remove('imprimiendo-formato-a');
                    window.removeEventListener('afterprint', restaurar);
                }
                window.addEventListener('afterprint', restaurar);

                window.print();
                setTimeout(function () {
                    if (document.body.classList.contains('imprimiendo-formato-a')) { restaurar(); }
                }, 1000);
            });
        }

        // ---- Eliminar (confirmación con SweetAlert2, igual que Clientes) ----
        document.querySelectorAll('.btn-eliminar-formato-a').forEach(function (boton) {
            boton.addEventListener('click', function (e) {
                e.preventDefault();
                const id = this.dataset.id;
                const placa = this.dataset.placa || ('#' + id);

                Swal.fire({
                    title: '¿Eliminar este control de despacho?',
                    // El borrado es lógico: hay que decirlo, si no parece que se pierde el registro.
                    html: 'El control de la placa <strong>' + escaparHtmlFa(placa) + '</strong> sale de Formato A.' +
                          '<br><br>Se conserva en el <strong>Historial de Pedidos</strong> con su detalle, ' +
                          'marcado como eliminado.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#6e7881',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar',
                }).then(function (resultado) {
                    if (resultado.isConfirmed) {
                        window.location.href = BASE_URL + '/modules/despacho/controller_despacho.php?accion=eliminar_formato_a&id=' +
                            encodeURIComponent(id) + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN);
                    }
                });
            });
        });
    })();
});
