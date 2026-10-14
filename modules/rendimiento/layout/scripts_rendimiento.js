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


// =====================================================================================
// PANEL DE ANÁLISIS DETALLADO (vista general)
// =====================================================================================

function numeroConMiles(n) {
    return Number(n || 0).toLocaleString('es-CO');
}

// Gráfico de barras genérico. Lo comparten los cuatro paneles nuevos porque las cuatro
// preguntas tienen la misma forma (una etiqueta, uno o dos números), y tener un solo lugar
// donde se decide el aspecto evita que se vayan pareciendo cada vez menos entre ellos.
function crearGraficoBarras(canvasId, etiquetas, series, opciones = {}) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    if (canvas._chartInstance) {
        canvas._chartInstance.destroy();
    }

    canvas._chartInstance = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: etiquetas,
            datasets: series.map(s => ({
                label: s.etiqueta,
                data: s.datos,
                backgroundColor: s.color,
            }))
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: opciones.horizontal ? 'y' : 'x',
            plugins: {
                legend: { display: series.length > 1, position: 'bottom', labels: { padding: 16, boxWidth: 14 } },
                tooltip: opciones.tooltip || {},
            },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0 } },
                y: { beginAtZero: true, ticks: { precision: 0 } },
            }
        }
    });

    return canvas._chartInstance;
}

function pintarKpis(datos) {
    const r = datos.resumen;
    const c = datos.comparativa;
    const texto = (id, valor) => { const el = document.getElementById(id); if (el) el.textContent = valor; };

    texto('kpi-total', numeroConMiles(r.total_acciones));
    texto('kpi-total-nota', `en ${datos.dias} días · ${r.dias_con_actividad} con movimiento`);

    texto('kpi-hoy', numeroConMiles(r.acciones_hoy));
    texto('kpi-hoy-nota', r.usuarios_hoy === 1
        ? '1 persona trabajando hoy'
        : `${r.usuarios_hoy} personas trabajando hoy`);

    texto('kpi-usuarios', `${r.usuarios_activos} de ${r.total_usuarios}`);
    texto('kpi-usuarios-nota', 'cuentas que usaron el sistema');

    texto('kpi-promedio', numeroConMiles(r.promedio_por_dia));
    texto('kpi-promedio-nota', 'acciones por día con movimiento');

    // La hora pico sale del propio gráfico de horas en vez de pedirla aparte: es el máximo de
    // una lista de 24 números que ya está en la respuesta.
    const horas = datos.por_hora || [];
    const pico = horas.reduce((mejor, h) => (h.total > (mejor?.total ?? -1) ? h : mejor), null);
    texto('kpi-hora-pico', pico && pico.total > 0 ? pico.etiqueta : '—');
    texto('kpi-hora-pico-nota', pico && pico.total > 0
        ? `${numeroConMiles(pico.total)} acciones a esa hora`
        : 'sin actividad en el periodo');

    const elVariacion = document.getElementById('kpi-variacion');
    if (elVariacion) {
        elVariacion.classList.remove('kpi-sube', 'kpi-baja');
        if (c.variacion_pct === null) {
            elVariacion.textContent = '—';
            texto('kpi-variacion-nota', 'el mes anterior no tuvo actividad');
        } else {
            const signo = c.variacion_pct > 0 ? '+' : '';
            elVariacion.textContent = `${signo}${c.variacion_pct}%`;
            elVariacion.classList.add(c.variacion_pct >= 0 ? 'kpi-sube' : 'kpi-baja');
            // Se aclara que la comparación está cortada en el mismo día del mes: si no, un
            // "-94%" el día 4 parece una caída del sistema y es solo que el mes recién empieza.
            texto('kpi-variacion-nota',
                `${numeroConMiles(c.mes_actual)} vs ${numeroConMiles(c.mes_anterior)}, ambos hasta el día ${c.dia_del_mes}`);
        }
    }
}

function pintarTopAcciones(filas, totalPeriodo) {
    const tbody = document.getElementById('tbody-top-acciones');
    if (!tbody) return;

    if (!filas.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="sin-registros">No hay actividad en el periodo.</td></tr>';
        return;
    }

    const mayor = Number(filas[0].total) || 1;

    tbody.innerHTML = filas.map((f, i) => {
        const porcentaje = totalPeriodo > 0 ? (f.total / totalPeriodo) * 100 : 0;
        // La barra se dibuja proporcional a la acción MÁS repetida, no al total: si la primera
        // se lleva el 30% del total, todas las barras quedarían pegadas al margen izquierdo y
        // no se distinguiría la segunda de la décima.
        const anchoBarra = (f.total / mayor) * 100;
        return `
            <tr>
                <td class="text-center">${i + 1}</td>
                <td>${escaparHtmlRendimiento(f.accion)}</td>
                <td><span class="pastilla-modulo">${escaparHtmlRendimiento(f.modulo)}</span></td>
                <td class="text-center dato-destacado">${numeroConMiles(f.total)}</td>
                <td class="text-center">${f.usuarios}</td>
                <td>
                    <div class="barra-proporcion" title="${porcentaje.toFixed(1)}% de las acciones del periodo">
                        <span style="width: ${anchoBarra.toFixed(1)}%"></span>
                    </div>
                    <small>${porcentaje.toFixed(1)}%</small>
                </td>
            </tr>`;
    }).join('');
}

function escaparHtmlRendimiento(texto) {
    const div = document.createElement('div');
    div.textContent = texto ?? '';
    return div.innerHTML;
}

function pintarAnalisisDetallado(datos) {
    pintarKpis(datos);

    crearGraficoBarras('canvas-por-hora',
        datos.por_hora.map(h => h.etiqueta),
        [{ etiqueta: 'Acciones', datos: datos.por_hora.map(h => h.total), color: '#2e7d32' }]);

    crearGraficoBarras('canvas-dia-semana',
        datos.por_dia_semana.map(d => d.etiqueta),
        [
            { etiqueta: 'Total', datos: datos.por_dia_semana.map(d => d.total), color: '#1976d2' },
            { etiqueta: 'Promedio por vez que cayó ese día', datos: datos.por_dia_semana.map(d => d.promedio), color: '#f9a825' },
        ]);

    crearGraficoBarras('canvas-por-rol',
        datos.por_rol.map(r => r.rol),
        [
            { etiqueta: 'Acciones', datos: datos.por_rol.map(r => r.total), color: '#8e24aa' },
            { etiqueta: 'Promedio por persona', datos: datos.por_rol.map(r => r.promedio_por_usuario), color: '#00897b' },
        ],
        { horizontal: true });

    // Los días van sin rellenar los huecos: un día sin ninguna acción es un día que nadie
    // trabajó, y verlo como un salto en la línea dice más que un cero dibujado.
    const canvasUsuarios = document.getElementById('canvas-usuarios-dia');
    if (canvasUsuarios) {
        if (canvasUsuarios._chartInstance) canvasUsuarios._chartInstance.destroy();
        canvasUsuarios._chartInstance = new Chart(canvasUsuarios, {
            type: 'line',
            data: {
                labels: datos.usuarios_por_dia.map(d => formatearDia(d.dia)),
                datasets: [{
                    label: 'Personas distintas',
                    data: datos.usuarios_por_dia.map(d => d.usuarios),
                    borderColor: '#1976d2',
                    backgroundColor: 'rgba(25, 118, 210, 0.15)',
                    fill: true,
                    tension: 0.25,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            // El dato interesante es el cruce: cuánta gente y cuántas acciones.
                            // Un pico de acciones con una sola persona es una importación, no
                            // un día movido.
                            afterLabel: (ctx) => `${numeroConMiles(datos.usuarios_por_dia[ctx.dataIndex].acciones)} acciones`,
                        }
                    }
                },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }

    pintarTopAcciones(datos.top_acciones, datos.resumen.total_acciones);
}

function cargarAnalisisDetallado(dias) {
    const panel = document.getElementById('analisis-detallado');
    if (!panel) return;

    panel.classList.add('cargando');

    fetch(`${BASE_URL}/modules/rendimiento/controller_rendimiento.php?accion=analisis_detallado&dias=${encodeURIComponent(dias)}`)
        .then(leerJson)
        .then(datos => {
            panel.classList.remove('cargando');
            pintarAnalisisDetallado(datos);
        })
        .catch(error => {
            panel.classList.remove('cargando');
            avisarFalloDeOperacion('Error al cargar el análisis detallado:', error);
            const tbody = document.getElementById('tbody-top-acciones');
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="6" class="sin-registros">No se pudo cargar el análisis.</td></tr>';
            }
        });
}


// =====================================================================================
// PANEL "CÓMO TRABAJA" (detalle de un usuario)
// =====================================================================================

// Minutos a "3h 26m". Debajo de una hora se dice solo en minutos, y cero se escribe como
// tal en vez de "0h 00m", que se lee como un dato faltante y no como lo que es: entró,
// hizo una cosa y se fue.
function duracionLegible(minutos) {
    const m = Number(minutos) || 0;
    if (m <= 0) return 'menos de 1 min';
    if (m < 60) return `${m} min`;
    return `${Math.floor(m / 60)}h ${String(m % 60).padStart(2, '0')}m`;
}

// "2026-08-26 07:36:11" -> "07:36". Se corta la cadena en vez de construir un Date porque el
// valor viene de MySQL sin zona horaria: pasarlo por Date lo interpreta como hora local y en
// algunos navegadores lo corre una hora.
function horaCorta(fechaHora) {
    return fechaHora ? String(fechaHora).substring(11, 16) : '—';
}

// "2026-08-26" o "2026-08-26 07:36:11" -> "26/8/2026".
//
// El 'T00:00:00' NO es decorativo. new Date('2026-08-26') interpreta la cadena como medianoche
// UTC, y al mostrarla en la hora local de Colombia (UTC-5) retrocede al día 25. Pasó de verdad
// acá: la tarjeta "su día más movido" mostraba el 25/8 con las acciones del 26/8. Con la hora
// escrita, la cadena se lee como hora local y la fecha no se mueve.
// "1 día" / "9 días", sin el "(s)" que queda de relleno cuando el número es 1.
function plural(cantidad, singular, pluralForma) {
    return `${cantidad} ${Number(cantidad) === 1 ? singular : pluralForma}`;
}

function fechaLegible(fechaIso) {
    if (!fechaIso) return '—';
    return new Date(String(fechaIso).substring(0, 10) + 'T00:00:00').toLocaleDateString('es-CO');
}

function pintarKpisUsuario(datos) {
    const j = datos.jornada;
    const c = datos.comparativa_rol;
    const texto = (id, valor) => { const el = document.getElementById(id); if (el) el.textContent = valor; };

    texto('kpiu-dias', j.dias_activos);
    texto('kpiu-dias-nota', `de los últimos ${datos.dias} días`);

    texto('kpiu-jornada', j.dias_con_jornada > 0 ? duracionLegible(j.jornada_promedio_min) : '—');
    // Se aclara sobre cuántos días se promedió: los días de un solo clic quedan fuera del
    // promedio a propósito (ver obtenerResumenJornadaUsuario), y sin esta nota la cifra
    // parecería calculada sobre todos los días activos.
    texto('kpiu-jornada-nota', j.dias_con_jornada > 0
        ? `promedio de ${plural(j.dias_con_jornada, 'día', 'días')} de trabajo`
        : 'no hubo días con jornada medible');

    texto('kpiu-ritmo', numeroConMiles(j.promedio_por_dia));
    texto('kpiu-ritmo-nota', `${numeroConMiles(j.total_acciones)} acciones en total`);

    const pico = (datos.por_hora || []).reduce((mejor, h) => (h.total > (mejor?.total ?? -1) ? h : mejor), null);
    texto('kpiu-hora', pico && pico.total > 0 ? pico.etiqueta : '—');
    texto('kpiu-hora-nota', pico && pico.total > 0
        ? `${numeroConMiles(pico.total)} acciones a esa hora`
        : 'sin actividad en el periodo');

    texto('kpiu-dia-pico', j.dia_mas_movido ? fechaLegible(j.dia_mas_movido.dia) : '—');
    texto('kpiu-dia-pico-nota', j.dia_mas_movido
        ? `${numeroConMiles(j.dia_mas_movido.acciones)} acciones ese día`
        : 'sin actividad en el periodo');

    const elVs = document.getElementById('kpiu-vs-rol');
    if (elVs) {
        elVs.classList.remove('kpi-sube', 'kpi-baja');
        if (c.diferencia_pct === null) {
            // Con una sola persona activa en el rol no hay con quién comparar. Poner "0%" o
            // "igual al promedio" sería inventar una referencia que no existe.
            elVs.textContent = 'Único';
            texto('kpiu-vs-rol-nota', 'no hay nadie más activo en su rol');
        } else {
            const signo = c.diferencia_pct > 0 ? '+' : '';
            elVs.textContent = `${signo}${c.diferencia_pct}%`;
            elVs.classList.add(c.diferencia_pct >= 0 ? 'kpi-sube' : 'kpi-baja');
            texto('kpiu-vs-rol-nota',
                `${c.ritmo_propio} vs ${c.ritmo_companeros} acciones/día de ${c.companeros_activos === 1 ? 'su compañero' : `sus ${c.companeros_activos} compañeros`}`);
        }
    }
}

function pintarAccionesUsuario(filas, totalUsuario) {
    const tbody = document.getElementById('tbody-acciones-usuario');
    if (!tbody) return;

    if (!filas.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="sin-registros">Esta persona no registró actividad en el periodo.</td></tr>';
        return;
    }

    const mayor = Number(filas[0].total) || 1;

    tbody.innerHTML = filas.map((f, i) => {
        const porcentaje = totalUsuario > 0 ? (f.total / totalUsuario) * 100 : 0;
        return `
            <tr>
                <td class="text-center">${i + 1}</td>
                <td>${escaparHtmlRendimiento(f.accion)}</td>
                <td><span class="pastilla-modulo">${escaparHtmlRendimiento(f.modulo)}</span></td>
                <td class="text-center dato-destacado">${numeroConMiles(f.total)}</td>
                <td>
                    <div class="barra-proporcion" title="${porcentaje.toFixed(1)}% de lo que hizo en el periodo">
                        <span style="width: ${((f.total / mayor) * 100).toFixed(1)}%"></span>
                    </div>
                    <small>${porcentaje.toFixed(1)}%</small>
                </td>
                <td>${fechaLegible(f.ultima_vez)}</td>
            </tr>`;
    }).join('');
}

function pintarAnalisisUsuario(datos) {
    pintarKpisUsuario(datos);

    crearGraficoBarras('canvas-hora-usuario',
        datos.por_hora.map(h => h.etiqueta),
        [{ etiqueta: 'Acciones', datos: datos.por_hora.map(h => h.total), color: '#2e7d32' }]);

    crearGraficoBarras('canvas-semana-usuario',
        datos.por_dia_semana.map(d => d.etiqueta),
        [{ etiqueta: 'Acciones', datos: datos.por_dia_semana.map(d => d.total), color: '#1976d2' }]);

    pintarAccionesUsuario(datos.top_acciones, datos.jornada.total_acciones);
}

function cargarAnalisisUsuario(idUsuario, dias) {
    const panel = document.getElementById('analisis-usuario');
    if (!panel || !idUsuario) return;

    panel.classList.add('cargando');

    const params = new URLSearchParams({ accion: 'analisis_usuario', id_usuario: idUsuario, dias: dias });

    fetch(`${BASE_URL}/modules/rendimiento/controller_rendimiento.php?${params.toString()}`)
        .then(leerJson)
        .then(datos => {
            panel.classList.remove('cargando');
            // El servidor contesta 200 con un `error` adentro cuando el pedido llegó bien pero no
            // se pudo resolver. Antes solo quedaba en la consola y el panel se vaciaba sin decir
            // por qué; ahora se avisa, que es la diferencia entre "no hay datos" y "falló".
            if (datos.error) {
                avisarFallo({
                    mensaje: 'No se pudo cargar el análisis de ese usuario.',
                    recomendacion: 'Probá con otro rango de fechas. Si tampoco carga, puede que ese '
                                 + 'usuario todavía no tenga actividad registrada en el período.'
                });
                return;
            }
            pintarAnalisisUsuario(datos);
        })
        .catch(error => {
            panel.classList.remove('cargando');
            avisarFalloDeOperacion('Error al cargar el análisis del usuario:', error);
            const tbody = document.getElementById('tbody-acciones-usuario');
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="6" class="sin-registros">No se pudo cargar el detalle.</td></tr>';
            }
        });
}

// Al elegir otra persona, la ventana vuelve a 90 días: si quedara en la que se dejó puesta
// para el usuario anterior, dos personas se estarían comparando sin querer contra periodos
// distintos.
function reiniciarVentanaUsuario() {
    const botones = document.querySelectorAll('#selector-ventana-usuario .btn-rango-rendimiento');
    botones.forEach(b => b.classList.toggle('activo', b.dataset.dias === '90'));
    return 90;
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

    // --- PANEL DE ANÁLISIS DETALLADO ---
    // Arranca en 90 días, que es el botón que viene marcado en el HTML.
    cargarAnalisisDetallado(90);

    document.querySelectorAll('#analisis-detallado .selector-ventana-analisis .btn-rango-rendimiento').forEach(function (boton) {
        boton.addEventListener('click', function () {
            document.querySelectorAll('#analisis-detallado .selector-ventana-analisis .btn-rango-rendimiento')
                .forEach(b => b.classList.remove('activo'));
            boton.classList.add('activo');
            cargarAnalisisDetallado(boton.dataset.dias);
        });
    });

    // --- BUSCADOR CON SUGERENCIAS ---
    const buscador = document.getElementById('buscador-rendimiento');
    const listaSugerencias = document.getElementById('sugerencias-rendimiento');
    const vistaGeneral = document.getElementById('vista-general-rendimiento');
    const vistaUsuario = document.getElementById('vista-usuario-rendimiento');
    const vistaGenerico = document.getElementById('vista-usuario-generico');
    const vistaElevador = document.getElementById('vista-usuario-elevador');
    const btnVolver = document.getElementById('btn-volver-general');
    // Acotado al selector de la jornada: los paneles de análisis usan la misma clase de
    // botón (para verse igual) pero tienen su propio manejador y su propio parámetro.
    const botonesRango = document.querySelectorAll('.selector-rango-rendimiento .btn-rango-rendimiento');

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
            const columnas = 5 + config.columnas.length; // día, 2 de login, jornada, acciones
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

            // La jornada real: de la primera a la última acción del día, sea del tipo que sea.
            // Es distinta del tramo entre logins y a veces mucho más larga — quien no se
            // desconecta no vuelve a loguearse, y su último login queda a primera hora.
            const jornada = fila.inicio_jornada
                ? `${duracionLegible(fila.minutos_jornada)}<br><small>${horaCorta(fila.inicio_jornada)} a ${horaCorta(fila.fin_jornada)}</small>`
                : '—';

            return `<tr>
                <td>${dia}</td>
                <td>${primerLogin}</td>
                <td>${ultimoLogin}</td>
                <td class="text-center">${jornada}</td>
                <td class="text-center dato-destacado">${numeroConMiles(fila.acciones_dia ?? 0)}</td>
                ${celdasMetricas}
            </tr>`;
        }).join('');
    }

    function mostrarUsuario(idUsuario, rango) {
        rango = rango || 'dia';
        usuarioActualId = idUsuario;

        fetch(`${BASE_URL}/modules/rendimiento/controller_rendimiento.php?accion=estadisticas_usuario&id_usuario=${encodeURIComponent(idUsuario)}&rango=${encodeURIComponent(rango)}`)
            .then(leerJson)
            .then(data => {
                if (data.error) {
                    avisarFallo({
                        mensaje: 'No se pudieron cargar las estadísticas de ese usuario.',
                        recomendacion: 'Volvé a elegirlo en la lista. Si sigue sin cargar, probá con '
                                     + 'otro rango (día, semana, mes) para ver si el problema es del período.'
                    });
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
            .catch(error => avisarFalloDeOperacion('Error al consultar estadísticas del usuario:', error));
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

            const nombrePanel = document.getElementById('analisis-usuario-nombre');
            if (nombrePanel) nombrePanel.textContent = item.textContent.trim();
            cargarAnalisisUsuario(item.dataset.id, reiniciarVentanaUsuario());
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

    // Ventana del panel "Cómo trabaja". No pasa por mostrarUsuario() a propósito: el rango
    // Día/Semana/Mes de la jornada y esta ventana son dos preguntas distintas, y recargar todo
    // haría que tocar una le cambiara la respuesta a la otra.
    document.querySelectorAll('#selector-ventana-usuario .btn-rango-rendimiento').forEach(function (boton) {
        boton.addEventListener('click', function () {
            document.querySelectorAll('#selector-ventana-usuario .btn-rango-rendimiento')
                .forEach(b => b.classList.remove('activo'));
            boton.classList.add('activo');
            if (usuarioActualId) {
                cargarAnalisisUsuario(usuarioActualId, boton.dataset.dias);
            }
        });
    });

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
