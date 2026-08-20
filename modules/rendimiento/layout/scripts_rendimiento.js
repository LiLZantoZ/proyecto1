// Paleta fija para que el mismo módulo use siempre el mismo color entre gráficos
const PALETA_MODULOS = ['#2e7d32', '#1976d2', '#f9a825', '#8e24aa', '#d32f2f', '#00897b', '#5d4037', '#455a64'];

function coloresPorModulo(filas) {
    return filas.map((_, i) => PALETA_MODULOS[i % PALETA_MODULOS.length]);
}

function formatearDia(fechaIso) {
    const [anio, mes, dia] = fechaIso.split('-');
    return `${dia}/${mes}`;
}

function crearGraficoModulo(canvasId, filas) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    if (canvas._chartInstance) {
        canvas._chartInstance.destroy();
    }

    canvas._chartInstance = new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: filas.map(f => f.modulo),
            datasets: [{
                data: filas.map(f => Number(f.total)),
                backgroundColor: coloresPorModulo(filas),
            }]
        },
        options: {
            responsive: true,
            layout: {
                padding: { bottom: 10 }
            },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { padding: 16, boxWidth: 14 }
                }
            }
        }
    });

    return canvas._chartInstance;
}

function crearGraficoDia(canvasId, filas) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    if (canvas._chartInstance) {
        canvas._chartInstance.destroy();
    }

    canvas._chartInstance = new Chart(canvas, {
        type: 'line',
        data: {
            labels: filas.map(f => formatearDia(f.dia)),
            datasets: [{
                label: 'Acciones',
                data: filas.map(f => Number(f.total)),
                borderColor: '#2e7d32',
                backgroundColor: 'rgba(46, 125, 50, 0.15)',
                fill: true,
                tension: 0.25,
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    return canvas._chartInstance;
}

// Gráfico de barras "Estibas Agregadas / Sacadas por Día" — reporte especializado de
// Control De Almacenamiento. Recibe las filas en el mismo orden que las devuelve el backend
// (día más reciente primero) y las invierte para que el gráfico se lea de izquierda a derecha.
// Barras de actividad por día. `series` dice qué campo del reporte pintar y con qué color, así el
// mismo gráfico sirve para las estibas del Elevador (dos series) y para los registros del
// Notificador (una sola).
function crearGraficoActividadDiaria(canvasId, filas, series) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    if (canvas._chartInstance) {
        canvas._chartInstance.destroy();
    }

    const filasOrdenadas = [...filas].reverse();

    canvas._chartInstance = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: filasOrdenadas.map(f => formatearDia(f.dia)),
            datasets: series.map(serie => ({
                label: serie.etiqueta,
                data: filasOrdenadas.map(f => Number(f[serie.campo]) || 0),
                backgroundColor: serie.color,
            }))
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom', labels: { padding: 16, boxWidth: 14 } } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    return canvas._chartInstance;
}

// Gráfico de línea "Horario de Login por Día" — primera y última hora de inicio de sesión,
// expresadas como número decimal de horas (10.5 = 10:30 a. m.) para poder graficarlas.
function crearGraficoLoginHoras(canvasId, filas) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    if (canvas._chartInstance) {
        canvas._chartInstance.destroy();
    }

    const filasOrdenadas = [...filas].reverse();

    function aHoraDecimal(fechaHora) {
        if (!fechaHora) return null;
        const d = new Date(fechaHora.replace(' ', 'T'));
        return Math.round((d.getHours() + d.getMinutes() / 60) * 100) / 100;
    }

    canvas._chartInstance = new Chart(canvas, {
        type: 'line',
        data: {
            labels: filasOrdenadas.map(f => formatearDia(f.dia)),
            datasets: [
                {
                    label: 'Primera hora login',
                    data: filasOrdenadas.map(f => aHoraDecimal(f.primer_login)),
                    borderColor: '#1976d2',
                    backgroundColor: 'rgba(25, 118, 210, 0.15)',
                    tension: 0.25,
                    spanGaps: true,
                },
                {
                    label: 'Última hora login',
                    data: filasOrdenadas.map(f => aHoraDecimal(f.ultimo_login)),
                    borderColor: '#f9a825',
                    backgroundColor: 'rgba(249, 168, 37, 0.15)',
                    tension: 0.25,
                    spanGaps: true,
                }
            ]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom', labels: { padding: 16, boxWidth: 14 } } },
            scales: {
                y: {
                    min: 0,
                    max: 24,
                    ticks: {
                        stepSize: 4,
                        callback: (valor) => `${valor}:00`
                    }
                }
            }
        }
    });

    return canvas._chartInstance;
}

function mostrarSinDatos(canvasId, mensaje) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const contenedor = canvas.closest('.grafico-container');
    if (contenedor && !contenedor.querySelector('.grafico-sin-datos')) {
        const aviso = document.createElement('p');
        aviso.className = 'grafico-sin-datos';
        aviso.textContent = mensaje;
        contenedor.appendChild(aviso);
    }
}

document.addEventListener('DOMContentLoaded', function () {

    // --- GRÁFICOS GLOBALES (renderizados una sola vez, con los datos ya embebidos en la página) ---
    if (DATOS_GLOBALES.por_modulo.length > 0) {
        crearGraficoModulo('canvas-modulo-global', DATOS_GLOBALES.por_modulo);
    } else {
        mostrarSinDatos('canvas-modulo-global', 'Todavía no hay actividad registrada.');
    }

    if (DATOS_GLOBALES.por_dia.length > 0) {
        crearGraficoDia('canvas-dia-global', DATOS_GLOBALES.por_dia);
    } else {
        mostrarSinDatos('canvas-dia-global', 'Todavía no hay actividad registrada.');
    }

    // --- BUSCADOR CON SUGERENCIAS ---
    const buscador = document.getElementById('buscador-rendimiento');
    const listaSugerencias = document.getElementById('sugerencias-rendimiento');
    const vistaGeneral = document.getElementById('vista-general-rendimiento');
    const vistaUsuario = document.getElementById('vista-usuario-rendimiento');
    const vistaGenerico = document.getElementById('vista-usuario-generico');
    const vistaElevador = document.getElementById('vista-usuario-elevador');
    const btnVolver = document.getElementById('btn-volver-general');
    const botonesRango = document.querySelectorAll('.btn-rango-rendimiento');

    // Usuario actualmente mostrado, para que los botones de rango (Día/Semana/Mes)
    // sepan a quién volver a consultar sin tener que pasar por el buscador de nuevo.
    let usuarioActualId = null;

    function ocultarSugerencias() {
        listaSugerencias.innerHTML = '';
        listaSugerencias.style.display = 'none';
    }

    function actualizarHrefExportar(idUsuario, rango) {
        const btnExportar = document.getElementById('btn-exportar-usuario');
        if (btnExportar) {
            btnExportar.href = `${BASE_URL}/modules/rendimiento/controller_rendimiento.php?accion=exportar_excel&id_usuario=${encodeURIComponent(idUsuario)}&rango=${encodeURIComponent(rango)}`;
        }
    }

    // Todo lo que cambia entre un rol y otro en la vista de jornada. Sumar un rol nuevo con
    // reporte diario es agregar una entrada acá (más su función en el modelo).
    const REPORTES_DIARIOS = {
        elevador: {
            columnas: ['estibas_agregadas', 'estibas_sacadas'],
            encabezados: ['th-estibas-agregadas', 'th-estibas-sacadas'],
            tituloGrafico: 'Estibas por Día (Agregadas / Sacadas)',
            series: [
                { etiqueta: 'Agregadas', campo: 'estibas_agregadas', color: '#2e7d32' },
                { etiqueta: 'Sacadas', campo: 'estibas_sacadas', color: '#d32f2f' },
            ],
        },
        notificador: {
            columnas: ['registros_agregados'],
            encabezados: ['th-registros-agregados'],
            tituloGrafico: 'Registros Agregados por Día',
            series: [
                { etiqueta: 'Registros', campo: 'registros_agregados', color: '#2e7d32' },
            ],
        },
    };

    const ENCABEZADOS_VARIABLES = ['th-estibas-agregadas', 'th-estibas-sacadas', 'th-registros-agregados'];

    function pintarReporteDiario(reporte, tipo) {
        const config = REPORTES_DIARIOS[tipo] || REPORTES_DIARIOS.elevador;

        // Solo quedan visibles los encabezados del rol que se está mirando
        ENCABEZADOS_VARIABLES.forEach(function (id) {
            const th = document.getElementById(id);
            if (th) th.style.display = config.encabezados.includes(id) ? '' : 'none';
        });

        const tituloGrafico = document.getElementById('titulo-grafico-actividad');
        if (tituloGrafico) tituloGrafico.textContent = config.tituloGrafico;

        const tbody = document.getElementById('tbody-reporte-elevador');
        if (!reporte || reporte.length === 0) {
            const columnas = 3 + config.columnas.length;
            tbody.innerHTML = `<tr><td colspan="${columnas}" class="sin-registros">No hay actividad registrada en este periodo.</td></tr>`;
            return;
        }

        tbody.innerHTML = reporte.map(function (fila) {
            const dia = new Date(fila.dia + 'T00:00:00').toLocaleDateString('es-CO');
            const primerLogin = fila.primer_login
                ? new Date(fila.primer_login).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })
                : 'N/A';
            const ultimoLogin = fila.ultimo_login
                ? new Date(fila.ultimo_login).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })
                : 'N/A';
            const celdasMetricas = config.columnas
                .map(campo => `<td class="text-center dato-destacado">${fila[campo] ?? 0}</td>`)
                .join('');

            return `<tr>
                <td>${dia}</td>
                <td>${primerLogin}</td>
                <td>${ultimoLogin}</td>
                ${celdasMetricas}
            </tr>`;
        }).join('');
    }

    function mostrarUsuario(idUsuario, rango) {
        rango = rango || 'dia';
        usuarioActualId = idUsuario;

        fetch(`${BASE_URL}/modules/rendimiento/controller_rendimiento.php?accion=estadisticas_usuario&id_usuario=${encodeURIComponent(idUsuario)}&rango=${encodeURIComponent(rango)}`)
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    console.error('Error al cargar estadísticas del usuario:', data.error);
                    return;
                }

                actualizarHrefExportar(idUsuario, rango);

                if (data.tipo_reporte) {
                    // --- Vista de jornada: Elevador (estibas) o Notificador (registros) ---
                    const config = REPORTES_DIARIOS[data.tipo_reporte] || REPORTES_DIARIOS.elevador;

                    document.getElementById('elevador-nombre').textContent = data.resumen.nombre || 'N/A';
                    document.getElementById('elevador-rol').textContent = data.resumen.nombre_rol || 'Sin rol';
                    pintarReporteDiario(data.reporte_diario, data.tipo_reporte);

                    document.querySelectorAll('#vista-usuario-elevador .grafico-sin-datos').forEach(el => el.remove());

                    if (data.reporte_diario.length > 0) {
                        crearGraficoActividadDiaria('canvas-estibas-elevador', data.reporte_diario, config.series);
                        crearGraficoLoginHoras('canvas-login-elevador', data.reporte_diario);
                    } else {
                        ['canvas-estibas-elevador', 'canvas-login-elevador'].forEach(function (id) {
                            if (document.getElementById(id)._chartInstance) {
                                document.getElementById(id)._chartInstance.destroy();
                            }
                            mostrarSinDatos(id, 'No hay actividad registrada en este periodo.');
                        });
                    }

                    botonesRango.forEach(function (btn) {
                        btn.classList.toggle('activo', btn.dataset.rango === rango);
                    });

                    vistaGenerico.style.display = 'none';
                    vistaElevador.style.display = 'block';
                } else {
                    // --- Vista genérica: el resto de los roles ---
                    document.getElementById('resumen-usuario-nombre').textContent = data.resumen.nombre || 'N/A';
                    document.getElementById('resumen-usuario-rol').textContent = data.resumen.nombre_rol || 'Sin rol';
                    document.getElementById('resumen-usuario-total').textContent = data.resumen.total_acciones ?? 0;
                    document.getElementById('resumen-usuario-modulo').textContent = data.resumen.modulo_mas_usado || 'N/A';
                    document.getElementById('resumen-usuario-primera').textContent = data.resumen.primera_actividad
                        ? new Date(data.resumen.primera_actividad).toLocaleString('es-CO')
                        : 'N/A';
                    document.getElementById('resumen-usuario-ultima').textContent = data.resumen.ultima_actividad
                        ? new Date(data.resumen.ultima_actividad).toLocaleString('es-CO')
                        : 'N/A';

                    document.querySelectorAll('#vista-usuario-generico .grafico-sin-datos').forEach(el => el.remove());

                    if (data.por_modulo.length > 0) {
                        crearGraficoModulo('canvas-modulo-usuario', data.por_modulo);
                    } else {
                        if (document.getElementById('canvas-modulo-usuario')._chartInstance) {
                            document.getElementById('canvas-modulo-usuario')._chartInstance.destroy();
                        }
                        mostrarSinDatos('canvas-modulo-usuario', 'Este usuario todavía no tiene actividad registrada.');
                    }

                    if (data.por_dia.length > 0) {
                        crearGraficoDia('canvas-dia-usuario', data.por_dia);
                    } else {
                        if (document.getElementById('canvas-dia-usuario')._chartInstance) {
                            document.getElementById('canvas-dia-usuario')._chartInstance.destroy();
                        }
                        mostrarSinDatos('canvas-dia-usuario', 'Este usuario todavía no tiene actividad registrada.');
                    }

                    vistaElevador.style.display = 'none';
                    vistaGenerico.style.display = 'block';
                }

                vistaGeneral.style.display = 'none';
                vistaUsuario.style.display = 'block';
            })
            .catch(error => console.error('Error al consultar estadísticas del usuario:', error));
    }

    if (buscador) {
        buscador.addEventListener('input', function () {
            const filtro = this.value.toLowerCase().trim();

            if (!filtro) {
                ocultarSugerencias();
                return;
            }

            const coincidencias = LISTA_USUARIOS.filter(u => (u.nombre || '').toLowerCase().includes(filtro));

            if (coincidencias.length === 0) {
                listaSugerencias.innerHTML = '<div class="sugerencia-usuario sugerencia-vacia">Ningún usuario coincide.</div>';
                listaSugerencias.style.display = 'block';
                return;
            }

            listaSugerencias.innerHTML = coincidencias.map(u =>
                `<div class="sugerencia-usuario" data-id="${u.id_usuario}">${u.nombre}</div>`
            ).join('');
            listaSugerencias.style.display = 'block';
        });

        listaSugerencias.addEventListener('click', function (evento) {
            const item = evento.target.closest('.sugerencia-usuario[data-id]');
            if (!item) return;

            buscador.value = item.textContent;
            ocultarSugerencias();
            mostrarUsuario(item.dataset.id);
        });

        document.addEventListener('click', function (evento) {
            if (!evento.target.closest('#buscador-rendimiento') && !evento.target.closest('#sugerencias-rendimiento')) {
                ocultarSugerencias();
            }
        });
    }

    if (btnVolver) {
        btnVolver.addEventListener('click', function () {
            vistaUsuario.style.display = 'none';
            vistaGeneral.style.display = 'block';
            buscador.value = '';
            usuarioActualId = null;
        });
    }

    // Botones de rango (Día/Semana/Mes) del reporte especializado de Control De Almacenamiento
    botonesRango.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (usuarioActualId) {
                mostrarUsuario(usuarioActualId, btn.dataset.rango);
            }
        });
    });

    // Manejo de alertas GET (por ahora solo la exportación a Excel puede redirigir con error)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('error') === 'usuario_no_encontrado' && typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'error',
            title: 'Atención',
            text: 'No se pudo exportar: selecciona un usuario válido desde el buscador primero.',
            confirmButtonColor: '#d33'
        });
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});
