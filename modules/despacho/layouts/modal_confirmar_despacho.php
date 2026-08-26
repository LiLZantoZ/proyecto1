<?php
// modules/despacho/layouts/modal_confirmar_despacho.php
// Confirmación de "Despachar" en Pedidos Pendientes.
//
// Marcar un pedido como despachado lo SACA de la lista de pendientes y no hay un botón para
// devolverlo desde esta pantalla, así que no puede quedar a un clic al descuido. Además el despacho
// real no termina acá: hay trabajo que hacer en las otras pantallas del módulo, y el recordatorio
// va donde se toma la decisión y no en un instructivo que nadie abre.
//
// De los cuatro puntos, el FORMATO A es un REQUISITO y no una sugerencia (pedido del usuario,
// 2026-08-25): es el acta de que el vehículo se controló al cargar, así que sin ella el pedido no
// se puede dar por despachado. Se pinta en rojo mientras falte y en verde cuando esté, y el botón
// de confirmar queda bloqueado hasta entonces. Los otros tres siguen siendo recordatorios: no hay
// forma de saber desde el software si se imprimió un papel o si alguien revisó unos totales, y
// bloquear por algo que no se puede comprobar solo enseñaría a ignorar el aviso.
//
// El listado se arma con tienePermiso(): a Despacho Nacionales no se le nombran Consolidado
// Comercial ni Documentos de Ruta, que no puede abrir (ver [[project-bogeda-tipo-despacho-usuario]]).
// Mandar a alguien a una pantalla que le va a decir "acceso denegado" es peor que no mencionarla.
//
// Sin style="display:none": .modal-overlay ya arranca oculto por CSS y se abre agregando .active
// (regla del proyecto — abrirlo con style.display lo deja invisible por la opacidad).

$recordatoriosDespacho = [];
if (tienePermiso('modulo_despacho_picking')) {
    $recordatoriosDespacho[] = [
        'clave'  => 'picking',
        'icono'  => 'fa-boxes-packing',
        'titulo' => 'Picking',
        'texto'  => 'Que el alistamiento de este vehículo esté cerrado y el Formato P impreso y firmado.',
    ];
}
if (tienePermiso('modulo_despacho_formato_a')) {
    $recordatoriosDespacho[] = [
        'clave'  => 'formato_a',   // el único que bloquea
        'icono'  => 'fa-clipboard-check',
        'titulo' => 'Formato A',
        'texto'  => 'Registrar el control de despacho del vehículo: horas de cargue, conductor, precintos y temperaturas.',
    ];
}
if (tienePermiso('modulo_despacho_consolidado')) {
    $recordatoriosDespacho[] = [
        'clave'  => 'consolidado',
        'icono'  => 'fa-chart-simple',
        'titulo' => 'Consolidado Comercial',
        'texto'  => 'Revisar que los totales por SKU del día cuadren con lo que realmente salió.',
    ];
}
if (tienePermiso('modulo_despacho_documentos')) {
    $recordatoriosDespacho[] = [
        'clave'  => 'documentos',
        'icono'  => 'fa-route',
        'titulo' => 'Documentos de Ruta',
        'texto'  => 'Entregarle al conductor el rutero y la planilla firmados antes de que salga.',
    ];
}
?>
<div id="modal-confirmar-despacho" class="modal-overlay">
    <!-- modal-container-confirmar: el contenido (resumen + cuatro recordatorios + aviso de
         bloqueo) pasa de alto en pantallas bajas y dejaba el pie fuera de la vista. Esa clase
         hace scrollear el cuerpo dejando cabecera y botones fijos. -->
    <div class="modal-container modal-container-confirmar">

        <div class="modal-header">
            <h2>Confirmar Despacho</h2>
            <button type="button" class="modal-close-btn" id="cerrar-modal-despacho">&times;</button>
        </div>

        <div class="modal-body">

            <!-- El texto cambia según sea un pedido suelto o la ruta entera de un vehículo -->
            <p class="confirmar-despacho-intro" id="cd_intro"></p>

            <div class="confirmar-despacho-resumen">
                <div>
                    <span class="confirmar-despacho-rotulo" id="cd_rotulo_pedido">Pedido</span>
                    <strong id="cd_pedido"></strong>
                </div>
                <div>
                    <span class="confirmar-despacho-rotulo" id="cd_rotulo_cliente">Cliente</span>
                    <strong id="cd_cliente"></strong>
                </div>
                <div>
                    <span class="confirmar-despacho-rotulo">Vehículo</span>
                    <strong id="cd_vehiculo"></strong>
                </div>
                <div>
                    <span class="confirmar-despacho-rotulo">Peso / Cajas</span>
                    <strong><span id="cd_peso"></span> kg · <span id="cd_cajas"></span></strong>
                </div>
            </div>

            <?php if (!empty($recordatoriosDespacho)): ?>
                <p class="confirmar-despacho-titulo">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    Antes de confirmar, revisá que quede hecho:
                </p>
                <ul class="confirmar-despacho-lista">
                    <?php foreach ($recordatoriosDespacho as $r): ?>
                        <li data-requisito="<?php echo $r['clave']; ?>">
                            <i class="fa-solid <?php echo $r['icono']; ?>"></i>
                            <span>
                                <strong><?php echo htmlspecialchars($r['titulo']); ?>:</strong>
                                <?php echo htmlspecialchars($r['texto']); ?>
                                <?php if ($r['clave'] === 'formato_a'): ?>
                                    <span class="requisito-estado" data-estado-formato-a></span>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <!-- Solo se ve cuando falta el Formato A: explica por qué el botón está apagado. Un
                 botón bloqueado sin motivo se lee como que la pantalla está rota. -->
            <p class="confirmar-despacho-bloqueo" id="cd_bloqueo" hidden>
                <i class="fa-solid fa-lock"></i>
                <span id="cd_bloqueo_texto"></span>
            </p>

        </div>

        <div class="modal-footer">
            <button type="button" class="btn-cerrar" id="cancelar-modal-despacho">Cancelar</button>
            <button type="button" class="btn-despachar btn-despachar-confirmar" id="cd_confirmar">
                <i class="fa-solid fa-truck-ramp-box"></i> <span>Sí, marcar como despachado</span>
            </button>
        </div>

    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('modal-confirmar-despacho');
        if (!modal) { return; }

        const btnConfirmar = document.getElementById('cd_confirmar');
        const avisoBloqueo = document.getElementById('cd_bloqueo');
        const itemFormatoA = modal.querySelector('[data-requisito="formato_a"]');
        const textoBloqueo = document.getElementById('cd_bloqueo_texto');
        const intro        = document.getElementById('cd_intro');
        const rotuloPedido = document.getElementById('cd_rotulo_pedido');
        const rotuloCliente = document.getElementById('cd_rotulo_cliente');
        const estadoFormatoA = modal.querySelector('[data-estado-formato-a]');

        // El form que se va a enviar al confirmar. Cada fila tiene el suyo (con su propio token
        // CSRF y su referencia), así que se guarda cuál se abrió en vez de copiar los datos.
        let formPendiente = null;

        // Pinta el requisito del Formato A y habilita o bloquea el botón según esté o falte.
        // `faltan` es cuántos pedidos del vehículo no lo tienen: con uno solo alcanza para
        // bloquear, pero decir cuántos son ahorra ir a buscarlos de a uno.
        function aplicarRequisitoFormatoA(cumplido, cantidad, faltan) {
            if (itemFormatoA) {
                itemFormatoA.classList.toggle('requisito-cumplido', cumplido);
                itemFormatoA.classList.toggle('requisito-pendiente', !cumplido);
            }
            if (estadoFormatoA) {
                estadoFormatoA.textContent = cumplido
                    ? 'Registrado'
                    : (cantidad > 1 && faltan < cantidad
                        ? 'Falta en ' + faltan + ' de ' + cantidad
                        : 'Falta registrarlo');
                estadoFormatoA.className = 'requisito-estado '
                    + (cumplido ? 'requisito-estado-ok' : 'requisito-estado-falta');
            }

            avisoBloqueo.hidden = cumplido;
            if (!cumplido) {
                textoBloqueo.innerHTML = cantidad > 1
                    ? (faltan === cantidad
                        ? 'Ninguno de estos pedidos tiene su <strong>Formato A</strong> registrado, así que el vehículo todavía no se puede despachar. Registrá el control en la pantalla <strong>Formato A</strong> y volvé acá.'
                        : 'Hay <strong>' + faltan + '</strong> pedido(s) de este vehículo sin su <strong>Formato A</strong> registrado, así que todavía no se puede despachar. Registrá el control en la pantalla <strong>Formato A</strong> y volvé acá.')
                    : 'Este pedido no tiene su <strong>Formato A</strong> registrado, así que todavía no se puede despachar. Registrá el control de despacho del vehículo en la pantalla <strong>Formato A</strong> y volvé acá.';
            }
            btnConfirmar.disabled = !cumplido;
            btnConfirmar.title = cumplido ? '' : 'Falta registrar el Formato A de este vehículo';
            btnConfirmar.querySelector('span').textContent = cantidad > 1
                ? 'Sí, despachar los ' + cantidad + ' pedidos'
                : 'Sí, marcar como despachado';
        }

        function abrir(boton) {
            formPendiente = document.getElementById(boton.dataset.form);
            if (!formPendiente) { return; }

            const cantidad = parseInt(boton.dataset.cantidad, 10) || 1;
            const faltan   = parseInt(boton.dataset.sinFormatoA, 10) || 0;
            const enPlural = cantidad > 1;

            // Un camión sale una vez: si lleva varios pedidos, se despachan todos juntos y el
            // texto tiene que decirlo, no dar a entender que se cierra uno solo.
            intro.innerHTML = enPlural
                ? 'Vas a despachar los <strong>' + cantidad + ' pedidos</strong> de este vehículo. '
                  + 'Salen del flujo de trabajo —Programación, Pendientes, Picking, Consolidado y '
                  + 'Documentos de Ruta— y quedan registrados en el <strong>Historial de Pedidos</strong>.'
                : 'Vas a despachar este pedido. Sale del flujo de trabajo —Programación, Pendientes, '
                  + 'Picking, Consolidado y Documentos de Ruta— y queda registrado en el '
                  + '<strong>Historial de Pedidos</strong>.';
            rotuloPedido.textContent  = enPlural ? 'Pedidos (' + cantidad + ')' : 'Pedido';
            rotuloCliente.textContent = enPlural ? 'Clientes' : 'Cliente';

            document.getElementById('cd_pedido').textContent   = boton.dataset.pedido || '';
            document.getElementById('cd_cliente').textContent  = boton.dataset.cliente || '—';
            document.getElementById('cd_vehiculo').textContent = boton.dataset.vehiculo || '—';
            document.getElementById('cd_peso').textContent     = boton.dataset.peso || '0';
            document.getElementById('cd_cajas').textContent    = boton.dataset.cajas || '0';

            aplicarRequisitoFormatoA(boton.dataset.formatoA === '1', cantidad, faltan);

            modal.classList.add('active');   // NUNCA con style.display: quedaría invisible por la opacidad
        }

        function cerrar() {
            modal.classList.remove('active');
            formPendiente = null;
        }

        document.querySelectorAll('.btn-abrir-despachar').forEach(function (boton) {
            boton.addEventListener('click', function () { abrir(this); });
        });

        document.getElementById('cerrar-modal-despacho').addEventListener('click', cerrar);
        document.getElementById('cancelar-modal-despacho').addEventListener('click', cerrar);
        modal.addEventListener('click', function (e) { if (e.target === modal) { cerrar(); } });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('active')) { cerrar(); }
        });

        btnConfirmar.addEventListener('click', function () {
            if (!formPendiente || this.disabled) { return; }
            // Doble clic en el botón mandaría el form dos veces: se apaga antes de enviar.
            this.disabled = true;
            formPendiente.submit();
        });
    })();
</script>
