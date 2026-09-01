// Colapsar/expandir una tarjeta de pedido en la pantalla de Pedidos. Global (fuera del
// DOMContentLoaded) a propósito: se llama desde el onclick inline del header, igual que
// toggleSeccion() en scripts_tienda.js — de ahí se copió el patrón, esa página no carga este script.
function toggleSeccionPedido(headerEl) {
    const seccion = headerEl.closest('.seccion-tienda');
    if (seccion) { seccion.classList.toggle('colapsada'); }
}

document.addEventListener('DOMContentLoaded', function () {

    // Margen de seguridad: la carga nunca puede usar la capacidad completa del vehículo.
    // Definido por el usuario (2026-08-19): "se requiere que sobren tres toneladas".
    //
    // DEPENDE DEL TIPO desde el 2026-08-28: los chicos bajan a 600 kg, porque con 3.000 parejos
    // un Turbo de 5.500 quedaba en 2.500 útiles (más de la mitad en margen).
    //
    // OJO: esto es una COPIA de margenSeguridadDespachoKg() del modelo PHP, que es quien manda.
    // Está duplicado porque estos avisos se calculan en vivo mientras se llena el formulario,
    // sin ir al servidor. Si cambian los valores, hay que tocar LOS DOS lados.
    const MARGENES_SEGURIDAD_KG   = { turbo: 600, sencillo: 600 };
    const MARGEN_SEGURIDAD_KG     = 3000;   // el que se aplica a todo tipo no listado arriba

    function margenSeguridadDe(tipo) {
        const clave = String(tipo || '').trim().toLowerCase();
        return Object.prototype.hasOwnProperty.call(MARGENES_SEGURIDAD_KG, clave)
            ? MARGENES_SEGURIDAD_KG[clave]
            : MARGEN_SEGURIDAD_KG;
    }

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
            // El tipo viaja en la opción porque el margen de seguridad depende de él
            opcion.dataset.tipo = v.tipo || '';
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

        // El margen sale del TIPO del vehículo elegido, no es uno solo para todos
        const margen = margenSeguridadDe(opcion && opcion.dataset.tipo);
        const utilPorVehiculo = Math.max(0, capacidad - margen);
        const utilTotal = utilPorVehiculo * cantidad;

        if (utilPorVehiculo <= 0) {
            avisoCap.textContent = 'Ese vehículo no supera el margen de seguridad de ' +
                margen.toLocaleString('es-CO') + ' kg.';
            avisoCap.style.color = '#c62828';
            return;
        }

        if (pesoPedidoKg <= utilTotal) {
            avisoCap.textContent = 'Entra: ' + pesoPedidoKg.toLocaleString('es-CO') + ' kg de ' +
                utilTotal.toLocaleString('es-CO') + ' kg utilizables (' +
                capacidad.toLocaleString('es-CO') + ' kg menos ' +
                margen.toLocaleString('es-CO') + ' kg de margen).';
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
        // Los tres son solo de Nacionales (ver modal_transporte.php): se preguntan en vez de
        // asumirlos, porque en Locales estos <input> no existen en el DOM.
        const campoZona = document.getElementById('mt_zona_destino');
        if (campoZona) { campoZona.value = boton.dataset.zonaDestino || ''; }
        const campoDia = document.getElementById('mt_dia_proyectado');
        if (campoDia) { campoDia.value = boton.dataset.diaProyectado || ''; }
        const campoCita = document.getElementById('mt_cita');
        if (campoCita) { campoCita.value = boton.dataset.cita || ''; }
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
            // form.reset() vacía el tipo sin disparar 'input': el aviso vuelve al margen general
            actualizarAvisoMargen();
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
                // Llenar el campo por código no dispara 'input': el aviso se refresca a mano
                actualizarAvisoMargen();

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
            actualizarAvisoMargen();
            if (inpCap.value !== '') { return; }
            const conocido = (Array.isArray(DESPACHO_VEHICULOS) ? DESPACHO_VEHICULOS : [])
                .find(function (v) { return v.tipo.toLowerCase() === inpTipo.value.trim().toLowerCase(); });
            if (conocido) { inpCap.value = Number(conocido.capacidad_kg); }
        });

        // El margen ya no es uno solo para todos, así que el aviso de abajo del campo de
        // capacidad se reescribe con el del tipo que se esté escribiendo. Los valores salen de
        // los data- que pone el PHP, para no tener el número escrito en dos idiomas distintos.
        const avisoMargen = document.getElementById('mv_aviso_margen');

        function actualizarAvisoMargen() {
            if (!avisoMargen) { return; }
            const kg = margenSeguridadDe(inpTipo.value);
            avisoMargen.textContent = 'Se le descuentan ' + kg.toLocaleString('es-CO') +
                ' kg de margen al calcular si un pedido entra.';
        }

        actualizarAvisoMargen();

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
                // Las que coinciden se muestran pero SIEMPRE cerradas (pedido del usuario,
                // 2026-08-28). Antes se abrían solas al coincidir, y con el desplegable
                // abierto cada resultado ocupaba media pantalla: había que ir cerrándolos a
                // mano para poder ver la lista y tildar el que se buscaba. El encabezado ya
                // trae zona, distrito, fecha, productos, valor y peso, así que se puede
                // elegir sin abrir nada.
                tarjeta.style.display = (tarjeta.dataset.busqueda || '').includes(filtro) ? '' : 'none';
                tarjeta.classList.add('colapsada');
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
        // contra la capacidad ÚTIL de cada tipo de vehículo (con el mismo margen por tipo que
        // usa Programación) y sugiere el más chico que alcance, para no mandar de más un
        // Botellero cuando entra en un Turbo.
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
            return { tipo: tipo, capacidad: capacidad, util: Math.max(0, capacidad - margenSeguridadDe(tipo)) };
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
                // "Seleccionar todos" NO refleja lo que se va tildando de a uno (pedido del
                // usuario, 2026-08-28). Antes, al elegir pedidos sueltos, esta casilla se ponía
                // en estado intermedio (el cuadrito con el guion) y daba a entender que iba a
                // mandar al corte TODOS los demás. Al corte solo van los tildados —esta casilla
                // no tiene name, nunca se envía—, pero lo que se ve tiene que decir lo mismo.
                //
                // Además evita un accidente real: estando en intermedio, UN clic en esa fila
                // (que es un <label> ancho) marcaba los 28 de una.
                chkTodos.indeterminate = false;
                // Se destilda si ya no están todos, para que no quede afirmando "todos" cuando
                // no lo están y siga sirviendo para volver a seleccionar todo de un clic.
                if (elegidos < checks.length) { chkTodos.checked = false; }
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

                        // PLACA VEHÍCULO y TIPO DE VEHÍCULO van EN BLANCO a propósito (pedido del
                        // usuario, 2026-08-28): se llenan a mano al cargar, como el resto de las
                        // casillas de esta franja. Los datos siguen guardados en el registro; lo
                        // que cambia es que la hoja no los trae impresos. El recuadro grande de
                        // CLASE DE VEHICULO sí los sigue mostrando.
                        fijar('fa_v_placa', '');
                        fijar('fa_v_tipo_vehiculo', '');
                        // El recuadro grande J14:K17, bajo "CLASE DE VEHICULO". El servidor ya lo
                        // resolvió (TIPO + NÚMERO + ZONA en Nacionales, la placa en Locales); acá
                        // solo se imprime, para que pantalla y PDF no puedan discrepar.
                        fijar('fa_v_placa_grande', f.clase_vehiculo ?? f.placa);
                        fijar('fa_v_proceso', f.proceso);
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
                        let totalCajas = 0;
                        tbody.innerHTML = lineas.map(function (l) {
                            totalPeso  += Number(l.peso) || 0;
                            totalCajas += Number(l.cajas) || 0;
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
                        fijar('fa_v_total_cajas', totalCajas.toFixed(0));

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

    // ---------------------------------------------------------------------------------
    // ARMAR LA RUTA POR ORDEN DE SELECCIÓN (Programación)
    //
    // Se tildan los pedidos en el orden en que se van a entregar y el botón les asigna
    // 1, 2, 3... Reemplaza abrir el modal, guardar y recargar la pantalla (103 KB) una vez
    // por pedido — pedido del usuario, 2026-08-28.
    //
    // Lo que importa acá es el ORDEN de tildado, no el conjunto: por eso se lleva una lista
    // propia y no se usa querySelectorAll(':checked'), que devuelve las filas en el orden en
    // que están en la tabla y perdería justamente el dato que se está capturando.
    //
    // El vehículo se identifica UNA vez en la barra. Los campos cambian según el despacho,
    // porque el vehículo se identifica distinto en cada uno:
    //  · Locales    -> el desplegable ya trae la placa real (UBP588, TEO231...).
    //  · Nacionales -> la flota son TIPOS sin placa, así que además va el número escrito a mano
    //                  y la zona; los tres juntos arman el "TIPO NÚMERO ZONA" del Formato A.
    // ---------------------------------------------------------------------------------
    (function () {
        const barra = document.getElementById('barra-numerar');
        if (!barra) { return; }

        const casillas    = Array.from(document.querySelectorAll('.chk-numerar'));
        const selVehiculo = document.getElementById('numerar-vehiculo');
        const inpNumero   = document.getElementById('numerar-numero');   // solo en Nacionales
        // Los tres opcionales, solo en Nacionales: se ponen una vez para toda la ruta en vez de
        // pedido por pedido en el modal. En blanco no se mandan y el servidor no toca esa columna.
        const inpZona     = document.getElementById('numerar-zona');
        const inpDia      = document.getElementById('numerar-dia');
        const inpCita     = document.getElementById('numerar-cita');
        const detalle     = document.getElementById('numerar-detalle');
        const resumenPeso = document.getElementById('numerar-peso');
        const btnAplicar  = document.getElementById('btn-numerar-aplicar');
        const btnLimpiar  = document.getElementById('btn-numerar-limpiar');

        let orden = [];   // los <input> tildados, en el orden en que se tildaron

        // Los tipos de vehículo con su capacidad ÚTIL (capacidad menos el margen de seguridad,
        // que depende del tipo — ver margenSeguridadDe). Ordenados de menor a mayor para poder
        // recomendar el más chico que alcance y no mandar un Botellero donde entra un Turbo.
        // Un tipo puede repetirse (varias placas del mismo): se queda con la mayor capacidad.
        const porTipo = {};
        (Array.isArray(DESPACHO_VEHICULOS) ? DESPACHO_VEHICULOS : []).forEach(function (v) {
            const cap = Number(v.capacidad_kg) || 0;
            if (!porTipo[v.tipo] || cap > porTipo[v.tipo]) { porTipo[v.tipo] = cap; }
        });
        const tiposOrdenados = Object.keys(porTipo).map(function (tipo) {
            return { tipo: tipo, capacidad: porTipo[tipo], util: Math.max(0, porTipo[tipo] - margenSeguridadDe(tipo)) };
        }).sort(function (a, b) { return a.util - b.util; });

        const kg = function (n) {
            return Number(n || 0).toLocaleString('es-CO', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        };

        // Peso de lo tildado. Devuelve además si alguno tiene SKU sin maestra: en ese caso el
        // peso está por debajo del real y recomendar sobre él puede quedarse corto.
        function pesoElegido() {
            let total = 0, incompleto = false;
            orden.forEach(function (chk) {
                const fila = chk.closest('tr');
                total += parseFloat(fila.dataset.peso) || 0;
                if (fila.dataset.pesoIncompleto === '1') { incompleto = true; }
            });
            return { total: total, incompleto: incompleto };
        }

        function pintar() {
            // El número que le tocaría a cada uno, dibujado al lado de su casilla
            casillas.forEach(function (chk) {
                const puesto = orden.indexOf(chk);
                const etiqueta = chk.parentElement.querySelector('.numerar-orden');
                if (etiqueta) { etiqueta.textContent = puesto >= 0 ? (puesto + 1) : ''; }
                chk.closest('tr').classList.toggle('fila-numerando', puesto >= 0);
            });

            barra.hidden = orden.length === 0;
            if (orden.length === 0) { return; }
            detalle.textContent = orden.length + ' pedido(s) en este orden de entrega';

            // ---- Peso y vehículo recomendado ----
            const peso = pesoElegido();
            const elegido = tiposOrdenados.find(function (v) { return peso.total <= v.util; });
            const masGrande = tiposOrdenados[tiposOrdenados.length - 1];

            let texto = kg(peso.total) + ' kg' + (peso.incompleto ? '+' : '');
            let alerta = false;

            if (!tiposOrdenados.length) {
                texto += ' · sin vehículos cargados';
            } else if (elegido) {
                texto += ' · Recomendado: ' + elegido.tipo +
                    ' (' + kg(elegido.util) + ' kg útiles de ' + kg(elegido.capacidad) + ')';
            } else {
                texto += ' · No entra en un solo vehículo: ni en ' + masGrande.tipo +
                    ' (' + kg(masGrande.util) + ' kg útiles). Va a haber que dividirlo.';
                alerta = true;
            }

            // Si YA eligió un vehículo, lo que importa es si le entra a ESE, no cuál conviene
            if (selVehiculo.value) {
                const opcion = selVehiculo.options[selVehiculo.selectedIndex];
                const suTipo = (opcion.dataset.tipo || '').trim();
                const suUtil = porTipo[suTipo] !== undefined
                    ? Math.max(0, porTipo[suTipo] - margenSeguridadDe(suTipo)) : null;
                if (suUtil !== null && peso.total > suUtil) {
                    texto = kg(peso.total) + ' kg' + (peso.incompleto ? '+' : '') +
                        ' · NO entra en ' + suTipo + ' (' + kg(suUtil) + ' kg útiles)';
                    alerta = true;
                }
            }

            if (peso.incompleto) {
                texto += ' · el "+" es porque hay SKU sin maestra: el peso real es mayor';
            }
            resumenPeso.textContent = texto;
            resumenPeso.classList.toggle('barra-numerar-peso-alerta', alerta);
        }

        casillas.forEach(function (chk) {
            chk.addEventListener('change', function () {
                if (chk.checked) {
                    orden.push(chk);
                } else {
                    // Al destildar uno del medio, los de atrás corren solos: la lista se
                    // reindexa sola porque el número sale de la POSICIÓN, no de un contador.
                    orden = orden.filter(function (c) { return c !== chk; });
                }
                pintar();
            });
        });

        // Al cambiar de vehículo hay que recalcular: el aviso de "no entra" es contra ESE camión
        selVehiculo.addEventListener('change', pintar);

        btnLimpiar.addEventListener('click', function () {
            orden.forEach(function (c) { c.checked = false; });
            orden = [];
            selVehiculo.value = '';
            if (inpNumero) { inpNumero.value = ''; }
            [inpZona, inpDia, inpCita].forEach(function (i) { if (i) { i.value = ''; } });
            pintar();
        });

        btnAplicar.addEventListener('click', function () {
            if (orden.length === 0) { return; }

            if (!selVehiculo.value) {
                Swal.fire({ title: 'Falta el vehículo',
                    text: 'Elegí el vehículo al que va esta ruta.', icon: 'info' });
                return;
            }
            // En Nacionales el número identifica al camión y sin él la ruta no se distingue de
            // otra del mismo tipo; en Locales ese campo no existe porque la placa ya viene.
            if (inpNumero && inpNumero.value.trim() === '') {
                Swal.fire({ title: 'Falta el número del vehículo',
                    text: 'Escribí el número con el que identificás este camión.', icon: 'info' });
                inpNumero.focus();
                return;
            }

            const opcion = selVehiculo.options[selVehiculo.selectedIndex];
            const yaNumerados = parseInt(opcion.dataset.numerados, 10) || 0;

            const datos = new FormData();
            datos.append('accion', 'asignar_ruta');
            datos.append('csrf_token', CSRF_TOKEN);
            datos.append('id_vehiculo', selVehiculo.value);
            if (inpNumero) { datos.append('numero_vehiculo', inpNumero.value.trim()); }
            if (inpZona)   { datos.append('zona_destino',   inpZona.value.trim()); }
            if (inpDia)    { datos.append('dia_proyectado', inpDia.value.trim()); }
            if (inpCita)   { datos.append('cita',           inpCita.value.trim()); }
            orden.forEach(function (c) {
                datos.append('pedidos[]', c.dataset.referencia + '|' + c.dataset.parte);
            });

            // Cómo se va a llamar la ruta, para que el aviso diga lo mismo que va a quedar
            const nombreRuta = inpNumero
                ? [opcion.textContent.trim().replace(/^—\s*/, ''), inpNumero.value.trim(),
                   inpZona ? inpZona.value.trim() : ''].filter(Boolean).join(' ')
                : opcion.textContent.trim();

            // Qué campos opcionales se van a escribir. Se enumeran para que quede claro que solo
            // se tocan los que se llenaron: los vacíos dejan lo que cada pedido ya tuviera.
            const puestos = [
                inpZona && inpZona.value.trim() ? 'zona ' + inpZona.value.trim() : '',
                inpDia  && inpDia.value.trim()  ? 'día ' + inpDia.value.trim()   : '',
                inpCita && inpCita.value.trim() ? 'cita ' + inpCita.value.trim() : ''
            ].filter(Boolean);
            const detalleOpcionales = puestos.length
                ? '<br><br>También se les pone: ' + puestos.join(' · ') + '.'
                : '';

            // La numeración arranca siempre en 1: si ese vehículo ya tenía pedidos numerados,
            // los números se van a repetir. Se avisa en vez de dejar que pase callado.
            let aviso = yaNumerados > 0
                ? '<br><br><strong>Ojo:</strong> ese vehículo ya tiene ' + yaNumerados +
                  ' pedido(s) numerado(s). Esta ruta vuelve a empezar en 1, así que los números ' +
                  'se van a repetir.'
                : '';

            // Y si la carga no le entra al camión elegido, mejor enterarse acá que en el muelle.
            const peso = pesoElegido();
            const suTipo = (opcion.dataset.tipo || '').trim();
            const suUtil = porTipo[suTipo] !== undefined
                ? Math.max(0, porTipo[suTipo] - margenSeguridadDe(suTipo)) : null;
            const noEntra = suUtil !== null && peso.total > suUtil;
            if (noEntra) {
                aviso += '<br><br><strong>Ojo:</strong> son ' + kg(peso.total) + ' kg' +
                    (peso.incompleto ? '+' : '') + ' y en ' + suTipo + ' entran ' + kg(suUtil) +
                    ' kg útiles. La ruta queda pasada de peso.';
            }

            Swal.fire({
                title: '¿Armar la ruta de ' + nombreRuta + '?',
                html: 'Son ' + orden.length + ' pedido(s), ' + kg(peso.total) + ' kg' +
                    (peso.incompleto ? '+' : '') + '. Se les asigna ese vehículo y el orden de ' +
                    'entrega del 1 al ' + orden.length + ', como los tildaste.' +
                    detalleOpcionales + aviso,
                icon: (yaNumerados > 0 || noEntra) ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: '#2e7d32',
                confirmButtonText: 'Armar ruta',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!r.isConfirmed) { return; }

                btnAplicar.disabled = true;
                fetch(BASE_URL + '/modules/despacho/controller_despacho.php', { method: 'POST', body: datos })
                    .then(function (res) { return res.json().then(function (j) { return { ok: res.ok, j: j }; }); })
                    .then(function (r) {
                        if (!r.ok) { throw new Error(r.j.error || 'No se pudo guardar.'); }
                        // Se recarga UNA vez al final, no una por pedido: los pedidos cambian de
                        // banda y la tabla tiene que reflejar placa y consecutivo.
                        window.location.reload();
                    })
                    .catch(function (e) {
                        btnAplicar.disabled = false;
                        Swal.fire({ title: 'No se pudo guardar', text: e.message, icon: 'error' });
                    });
            });
        });

        pintar();
    })();
});
