<?php
// modules/despacho/controller_despacho.php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../../config/helper_actividades.php';
require_once __DIR__ . '/model_despacho.php';
require_once __DIR__ . '/model_despacho_import.php';
require_once __DIR__ . '/../../config/helper_xlsx.php';

$idActividad = registrarRendimientoAutomatico($conexion);

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';
$rutaProgramacion = BASE_URL . '/modules/despacho/views/programacion.php';
$rutaCorte        = BASE_URL . '/modules/despacho/views/corte.php';
$rutaClientes     = BASE_URL . '/modules/despacho/views/clientes.php';
$rutaPedidos      = BASE_URL . '/modules/despacho/views/pedidos.php';
$rutaFormatoA     = BASE_URL . '/modules/despacho/views/formato_a.php';

// Cada acción exige su permiso. Las de escritura además validan CSRF.
$permisoPorAccion = [
    'guardar_programacion' => 'modulo_despacho_programacion',
    'marcar_despachado'    => 'modulo_despacho_programacion',
    // La flota se administra desde Programación, así que comparte su permiso en vez de inventar uno
    'crear_vehiculo'       => 'modulo_despacho_programacion',
    'editar_vehiculo'      => 'modulo_despacho_programacion',
    'eliminar_vehiculo'    => 'modulo_despacho_programacion',
    'anexar_a_corte'       => 'modulo_despacho_corte',
    'dividir_pedido'       => 'modulo_despacho_corte',
    'crear_cliente'        => 'modulo_despacho_clientes',
    'editar_cliente'       => 'modulo_despacho_clientes',
    'eliminar_cliente'     => 'modulo_despacho_clientes',
    'exportar_clientes'    => 'modulo_despacho_clientes',
    'importar_pedidos'     => 'modulo_despacho_pedidos',
    'crear_formato_a'      => 'modulo_despacho_formato_a',
    'editar_formato_a'     => 'modulo_despacho_formato_a',
    'eliminar_formato_a'   => 'modulo_despacho_formato_a',
    // Restaurar se dispara desde el Historial, pero resucita un registro de Formato A: pide el
    // permiso de ESA pantalla. Historial por sí solo es de consulta y no debe poder revivir nada.
    'restaurar_formato_a'  => 'modulo_despacho_formato_a',
    'descargar_formato_a_pdf' => 'modulo_despacho_formato_a',
    'pedidos_por_placa'    => 'modulo_despacho_formato_a',
    'descargar_formato_p'  => 'modulo_despacho_picking',
    'descargar_formato_p_pdf' => 'modulo_despacho_picking',
    'descargar_programacion_pdf' => 'modulo_despacho_programacion',
    'exportar_facturacion' => 'modulo_despacho_facturacion',
    'obtener_formato_a'    => 'modulo_despacho_formato_a',
];
if (isset($permisoPorAccion[$accion])) {
    requierePermiso($permisoPorAccion[$accion], $rutaProgramacion);
}
// El borrado viaja por GET (enlace con confirmación en JS), como el resto del sistema — por eso
// se valida CSRF también ahí y no solo en POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    || in_array($accion, ['eliminar_cliente', 'eliminar_formato_a', 'eliminar_vehiculo', 'restaurar_formato_a'], true)) {
    validarCSRF();
}

// Volver a Programación reabriendo el panel de flota: guardar un vehículo recarga la página, y sin
// esto el usuario perdería el modal después de cada alta.
$rutaVehiculos = $rutaProgramacion . '?gestion=vehiculos';

switch ($accion) {

    // -------------------------------------------------------------
    // Guardar placa / consecutivo / observación / vehículo de un pedido
    // -------------------------------------------------------------
    case 'guardar_programacion':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $referencia = trim($_POST['referencia'] ?? '');
        $parte      = trim($_POST['parte'] ?? '');

        if ($referencia === '') {
            header("Location: {$rutaProgramacion}?error=vacio");
            exit();
        }

        $exito = guardarProgramacion($pdo, $referencia, $parte, [
            // Se normaliza aunque venga escrita a mano (Nacionales): Picking, Formato A y los
            // documentos de ruta AGRUPAN por placa, así que "wmp 883" y "WMP883" serían dos
            // camiones distintos y el pedido se partiría en dos listas sin que nadie lo note.
            'placa'              => normalizarPlacaVehiculo($_POST['placa'] ?? '') ?: null,
            'consecutivo'        => $_POST['consecutivo'] ?? '',
            'observacion'        => trim($_POST['observacion'] ?? '') ?: null,
            'id_vehiculo'        => $_POST['id_vehiculo'] ?? null,
            'cantidad_vehiculos' => $_POST['cantidad_vehiculos'] ?? 1,
        ], $_SESSION['usuario_id'] ?? null);

        if ($exito) {
            actualizarDetalleActividad($pdo, $idActividad,
                "Programó el pedido {$referencia}" . ($parte !== '' ? " (parte {$parte})" : ''));
            header("Location: {$rutaProgramacion}?exito=actualizado");
        } else {
            header("Location: {$rutaProgramacion}?error=bd");
        }
        exit();

    // -------------------------------------------------------------
    // Dividir un pedido que no entra en el vehículo elegido
    // -------------------------------------------------------------
    case 'dividir_pedido':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $referencia = trim($_POST['referencia'] ?? '');
        $idVehiculo = (int) ($_POST['id_vehiculo'] ?? 0);

        if ($referencia === '' || $idVehiculo <= 0) {
            header("Location: {$rutaProgramacion}?error=vacio");
            exit();
        }

        // Con el filtro de tipo: un despachador no puede dividir un pedido apoyándose en el
        // vehículo del otro tipo de despacho.
        $stmtV = $pdo->prepare(
            "SELECT tipo, capacidad_kg FROM despacho_vehiculos WHERE id_vehiculo = :id" . sqlTipoDespacho('', 'td')
        );
        $stmtV->execute(array_merge([':id' => $idVehiculo], paramsTipoDespacho('td')));
        $vehiculo = $stmtV->fetch(PDO::FETCH_ASSOC);

        if (!$vehiculo) {
            header("Location: {$rutaProgramacion}?error=invalid_id");
            exit();
        }

        $resultado = dividirPedidoPorCapacidad($pdo, $referencia, $vehiculo['capacidad_kg'], $_SESSION['usuario_id'] ?? null);

        if (isset($resultado['error'])) {
            header("Location: {$rutaProgramacion}?error=bd");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Dividió el pedido {$referencia} en {$resultado['partes']} envío(s) según un {$vehiculo['tipo']}");
        header("Location: {$rutaProgramacion}?exito=pedido_dividido&partes={$resultado['partes']}");
        exit();

    // -------------------------------------------------------------
    // Anexar pedidos al CORTE. Es la única entrada del corte desde que se sacó de esa pantalla la
    // importación de Excel: el archivo del día se sube en Pedidos y desde ahí se pasa lo que se
    // va a despachar. (La carga masiva por CLI sigue existiendo en scripts/importar_planilla_locales.php.)
    // -------------------------------------------------------------
    case 'anexar_a_corte':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        // El botón de cada tarjeta manda UN pedido por su propio name; el de arriba manda todos
        // los que estén tildados. Así el botón individual funciona sin depender del JS.
        $documentos = isset($_POST['documento_individual'])
            ? [$_POST['documento_individual']]
            : (array) ($_POST['documentos'] ?? []);

        $resultado = anexarPedidosACorte($pdo, $documentos, $_SESSION['usuario_id'] ?? null);

        if (isset($resultado['error'])) {
            header("Location: {$rutaPedidos}?error={$resultado['codigo']}");
            exit();
        }
        if ($resultado['anexados'] === 0) {
            header("Location: {$rutaPedidos}?error=pedidos_ya_en_corte");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Anexó {$resultado['anexados']} pedido(s) al corte ({$resultado['lineas']} líneas)");
        header("Location: {$rutaCorte}?exito=anexado_a_corte&pedidos={$resultado['anexados']}");
        exit();

    // -------------------------------------------------------------
    // Importar el export crudo de SAP de Pedidos (lo que Mike entrega tal cual, sin normalizar)
    // -------------------------------------------------------------
    case 'importar_pedidos':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        if (empty($_FILES['archivo']['tmp_name']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
            header("Location: {$rutaPedidos}?error=archivo");
            exit();
        }

        $extension = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, ['xlsx', 'xls'], true)) {
            header("Location: {$rutaPedidos}?error=formato");
            exit();
        }

        $reemplazar = !empty($_POST['reemplazar']);
        $resultado = importarPedidosDespacho(
            $pdo, $_FILES['archivo']['tmp_name'], $_SESSION['usuario_id'] ?? null, $reemplazar
        );

        if (isset($resultado['error'])) {
            header("Location: {$rutaPedidos}?error=lectura");
            exit();
        }
        if ($resultado['procesadas'] === 0) {
            header("Location: {$rutaPedidos}?error=sin_datos");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Importó Pedidos: {$resultado['procesadas']} líneas" .
            ($reemplazar ? " (reemplazó {$resultado['reemplazadas']})" : ''));
        header("Location: {$rutaPedidos}?exito=cargado&lineas={$resultado['procesadas']}");
        exit();

    // -------------------------------------------------------------
    // Marcar un pedido como despachado (sale de Pedidos Pendientes)
    // -------------------------------------------------------------
    case 'marcar_despachado':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $referencia = trim($_POST['referencia'] ?? '');
        $parte      = trim($_POST['parte'] ?? '');
        $placaLote  = trim($_POST['placa'] ?? '');
        $despachado = !empty($_POST['despachado']) ? 1 : 0;
        $rutaPendientes = BASE_URL . '/modules/despacho/views/pendientes.php';

        // ---- Despacho por PLACA: un camión sale una vez, con todos sus pedidos adentro ----
        // Se validan TODOS antes de tocar ninguno: media ruta despachada es peor que nada.
        if ($placaLote !== '' && $despachado === 1) {
            $delVehiculo = obtenerPedidosDespacho($pdo, ['placa' => $placaLote, 'pendientes' => true]);

            if (!$delVehiculo) {
                header("Location: {$rutaPendientes}?error=placa_sin_pedidos");
                exit();
            }
            foreach ($delVehiculo as $pedidoLote) {
                if (!pedidoTieneVehiculoAsignado($pedidoLote)) {
                    header("Location: {$rutaPendientes}?error=sin_vehiculo");
                    exit();
                }
                if (!pedidoTieneFormatoA($pdo, $pedidoLote['referencia'], $pedidoLote['parte'])) {
                    header("Location: {$rutaPendientes}?error=sin_formato_a");
                    exit();
                }
            }

            // Despachar SACA el pedido del flujo de trabajo: se borran sus líneas del corte y su
            // programación para que no siga apareciendo en las pantallas del día. Lo despachado
            // queda registrado en el Formato A (Historial), y el origen sigue en Pedidos por si
            // hay que rehacerlo (pedido del usuario, 2026-08-25).
            $borrados = eliminarPedidosDelFlujo($pdo, $delVehiculo);
            if ($borrados === false) {
                header("Location: {$rutaPendientes}?error=bd");
                exit();
            }

            actualizarDetalleActividad($pdo, $idActividad,
                "Despachó el vehículo {$placaLote}: {$borrados} pedido(s) salieron del flujo "
                . "y quedaron solo en el Historial");
            header("Location: {$rutaPendientes}?exito=despachado");
            exit();
        }

        // ---- Despacho de UN pedido (sin placa asignada no se agrupa con nadie) ----
        // Marcar como despachado exige vehículo asignado. La pantalla ya deshabilita el botón,
        // pero eso es comodidad: el control de verdad va acá, contra la base.
        if ($despachado === 1) {
            $programacion = obtenerProgramacionDePedido($pdo, $referencia, $parte);
            if (!$programacion || !pedidoTieneVehiculoAsignado($programacion)) {
                header("Location: {$rutaPendientes}?error=sin_vehiculo");
                exit();
            }
            // El Formato A es obligatorio antes de dar por despachado (pedido del usuario,
            // 2026-08-25): es el acta de que el vehículo se controló al cargar. Sin ella el
            // pedido saldría de la lista sin ningún registro de auditoría detrás.
            if (!pedidoTieneFormatoA($pdo, $referencia, $parte)) {
                header("Location: {$rutaPendientes}?error=sin_formato_a");
                exit();
            }
        }

        // Igual que en el lote: el pedido sale del flujo y queda solo en el Historial.
        $borrados = eliminarPedidosDelFlujo($pdo, [['referencia' => $referencia, 'parte' => $parte]]);
        if ($borrados === false) {
            header("Location: {$rutaPendientes}?error=bd");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Despachó el pedido {$referencia}" . ($parte !== '' ? " (parte {$parte})" : '')
            . "; salió del flujo y quedó solo en el Historial");
        header("Location: {$rutaPendientes}?exito=despachado");
        exit();

    // -------------------------------------------------------------
    // FLOTA: alta / edición / baja de vehículos (modal "Gestionar Vehículos" de Programación)
    // -------------------------------------------------------------
    case 'crear_vehiculo':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $resultado = crearVehiculoDespacho($pdo, $_POST);

        if (isset($resultado['error'])) {
            header("Location: {$rutaVehiculos}&error={$resultado['codigo']}");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad, "Registró el vehículo {$resultado['placa']}");
        header("Location: {$rutaVehiculos}&exito=creado");
        exit();

    case 'editar_vehiculo':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $idVehiculo = (int) ($_POST['id_vehiculo'] ?? 0);
        if ($idVehiculo <= 0) {
            header("Location: {$rutaVehiculos}&error=invalid_id");
            exit();
        }

        $resultado = actualizarVehiculoDespacho($pdo, $idVehiculo, $_POST);

        if (isset($resultado['error'])) {
            header("Location: {$rutaVehiculos}&error={$resultado['codigo']}");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad, "Editó el vehículo {$resultado['placa']}");
        header("Location: {$rutaVehiculos}&exito=actualizado");
        exit();

    case 'eliminar_vehiculo':
        $idVehiculo = (int) ($_GET['id'] ?? 0);
        if ($idVehiculo <= 0) {
            header("Location: {$rutaVehiculos}&error=invalid_id");
            exit();
        }

        $vehiculoAEliminar = obtenerVehiculoDespachoPorId($pdo, $idVehiculo);
        if (!$vehiculoAEliminar) {
            header("Location: {$rutaVehiculos}&error=invalid_id");
            exit();
        }

        if (eliminarVehiculoDespacho($pdo, $idVehiculo)) {
            $etiqueta = $vehiculoAEliminar['placa'] ?: $vehiculoAEliminar['tipo'];
            actualizarDetalleActividad($pdo, $idActividad, "Eliminó el vehículo {$etiqueta}");
            header("Location: {$rutaVehiculos}&exito=eliminado");
        } else {
            header("Location: {$rutaVehiculos}&error=error_eliminar");
        }
        exit();

    // -------------------------------------------------------------
    // AJAX: pedidos (para refrescar la tabla sin recargar)
    // -------------------------------------------------------------
    case 'obtener_pedidos':
        requierePermiso('modulo_despacho_programacion', $rutaProgramacion);
        header('Content-Type: application/json');
        echo json_encode(obtenerPedidosDespacho($pdo, [
            'referencia' => trim($_GET['referencia'] ?? ''),
            'cliente'    => trim($_GET['cliente'] ?? ''),
            'zona'       => trim($_GET['zona'] ?? ''),
            'sin_placa'  => !empty($_GET['sin_placa']),
            'pendientes' => !empty($_GET['pendientes']),
        ]));
        exit();

    // -------------------------------------------------------------
    // Crear / editar / eliminar cliente (maestro de Clientes)
    // -------------------------------------------------------------
    case 'crear_cliente':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $deudor = trim($_POST['deudor'] ?? '');
        $nombre1 = trim($_POST['nombre1'] ?? '');

        if ($deudor === '' || $nombre1 === '') {
            header("Location: {$rutaClientes}?error=vacio");
            exit();
        }
        if (existeClienteDespacho($pdo, $deudor)) {
            header("Location: {$rutaClientes}?error=duplicado");
            exit();
        }

        $exito = crearClienteDespacho($pdo, $_POST);

        if ($exito) {
            actualizarDetalleActividad($pdo, $idActividad, "Creó el cliente {$deudor} ({$nombre1})");
            header("Location: {$rutaClientes}?exito=creado");
        } else {
            header("Location: {$rutaClientes}?error=bd");
        }
        exit();

    case 'editar_cliente':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $deudor = trim($_POST['deudor'] ?? '');
        $nombre1 = trim($_POST['nombre1'] ?? '');

        if ($deudor === '' || $nombre1 === '') {
            header("Location: {$rutaClientes}?error=vacio");
            exit();
        }
        if (!obtenerClienteDespachoPorId($pdo, $deudor)) {
            header("Location: {$rutaClientes}?error=invalid_id");
            exit();
        }

        $exito = actualizarClienteDespacho($pdo, $deudor, $_POST);

        if ($exito) {
            actualizarDetalleActividad($pdo, $idActividad, "Editó el cliente {$deudor} ({$nombre1})");
            header("Location: {$rutaClientes}?exito=actualizado");
        } else {
            header("Location: {$rutaClientes}?error=bd");
        }
        exit();

    case 'eliminar_cliente':
        $deudor = trim($_GET['deudor'] ?? '');

        if ($deudor === '') {
            header("Location: {$rutaClientes}?error=invalid_id");
            exit();
        }

        $clienteAEliminar = obtenerClienteDespachoPorId($pdo, $deudor);
        $exito = eliminarClienteDespacho($pdo, $deudor);

        if ($exito) {
            $detalle = $clienteAEliminar
                ? "Eliminó el cliente {$deudor} ({$clienteAEliminar['nombre1']})"
                : "Eliminó el cliente {$deudor}";
            actualizarDetalleActividad($pdo, $idActividad, $detalle);
            header("Location: {$rutaClientes}?exito=eliminado");
        } else {
            header("Location: {$rutaClientes}?error=bd");
        }
        exit();

    // -------------------------------------------------------------
    // Exportar el maestro de Clientes a Excel (respeta la búsqueda activa)
    // -------------------------------------------------------------
    case 'exportar_clientes':
        $busqueda = trim($_GET['busqueda'] ?? '');
        $clientes = obtenerClientesDespachoParaExportar($pdo, $busqueda);
        $logoPath = __DIR__ . '/../../assets/img/logonutrium.png';

        $filas = [];
        foreach ($clientes as $c) {
            $filas[] = [
                $c['deudor'],
                $c['nif'] ?? '',
                nombreClienteDespacho($c),
                $c['calle'] ?? '',
                $c['poblacion'] ?? '',
                $c['distrito'] ?? '',
                $c['denominacion'] ?? '',
                $c['telefono'] ?? '',
            ];
        }

        actualizarDetalleActividad($pdo, $idActividad, "Exportó el maestro de Clientes a Excel (" . count($filas) . " registros)");
        generarXlsxDescargable(
            'clientes_despacho_' . date('Y-m-d_His') . '.xlsx',
            'Clientes',
            'Clientes (Despacho)',
            ['Código', 'NIT / Cédula', 'Nombre', 'Dirección', 'Municipio', 'Barrio', 'Zona', 'Teléfono'],
            $filas,
            $logoPath,
            [0 => 12, 1 => 16, 2 => 46, 3 => 30, 4 => 16, 5 => 20, 6 => 22, 7 => 16]
        );
        exit();

    // -------------------------------------------------------------
    // Exportar Facturación a Excel — la misma tabla que está en pantalla, con su filtro
    // -------------------------------------------------------------
    case 'exportar_facturacion':
        require_once __DIR__ . '/../../config/helper_xlsx.php';

        $filtrosFact = [
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'placa'    => trim($_GET['placa'] ?? ''),
        ];
        $lineasFact = obtenerFacturacionParaExportar($pdo, $filtrosFact);

        $filasFact = [];
        foreach ($lineasFact as $f) {
            $filasFact[] = [
                !empty($f['fecha_documento'])   ? date('d/m/Y', strtotime($f['fecha_documento']))   : '',
                !empty($f['fecha_liberacion'])  ? date('d/m/Y', strtotime($f['fecha_liberacion']))  : '',
                $f['referencia'] . ($f['parte'] !== '' ? '-' . $f['parte'] : ''),
                $f['solicitante'] ?? '',
                $f['nombre1'] ?? '',
                $f['material'],
                $f['denominacion'] ?? '',
                (float) $f['unidades'],
                (float) $f['venta'],
                $f['vendedor'] ?? '',
                $f['medio_pago'] ?? '',
                $f['peso_producto'] !== null ? (float) $f['peso_producto'] : '',
                $f['embalaje'] !== null ? (float) $f['embalaje'] : '',
                (float) $f['cajas'],
                (float) $f['peso'],
                $f['zona'] ?? '',
                $f['municipio'] ?? '',
                $f['barrio'] ?? '',
                $f['razon_social'] ?? '',
                $f['vencimiento_cliente'] ?? '',
                $f['placa'] ?? '',
                $f['secuencia'] !== null ? (int) $f['secuencia'] : '',
                $f['observaciones'] ?? '',
                $f['cajas_por_estiba'] !== null ? (float) $f['cajas_por_estiba'] : '',
                (float) $f['estibas_completas'],
                (float) $f['saldos'],
                (float) $f['estibas'],
                $f['ubicacion'] ?? '',
            ];
        }

        actualizarDetalleActividad($pdo, $idActividad,
            'Exportó Facturación a Excel (' . count($filasFact) . ' línea(s))'
            . ($filtrosFact['placa'] !== '' ? ", placa {$filtrosFact['placa']}" : '')
            . ($filtrosFact['busqueda'] !== '' ? ", filtro \"{$filtrosFact['busqueda']}\"" : ''));

        generarXlsxDescargable(
            'facturacion_' . date('Y-m-d_His') . '.xlsx',
            'Facturacion',
            'Facturación',
            ['Fecha Documento', 'Fecha Liberación', 'Documento Comercial', 'Solicitante', 'Nombre 1',
             'Material', 'Denominación', 'Cantidad', 'Venta', 'Vendedor', 'M. Pago',
             'Peso Producto', 'Embalaje', 'Cajas', 'Total/Peso',
             'Zona', 'Municipio', 'Barrio', 'Razón Social', 'Vencimiento',
             'Placa', 'Secuencia', 'Observaciones',
             'Cajas x Estiba', 'Estibas Completas', 'Saldos', 'Estibas', 'Ubicación'],
            $filasFact,
            __DIR__ . '/../../assets/img/logonutrium.png',
            [0 => 14, 1 => 14, 2 => 20, 3 => 14, 4 => 30, 5 => 12, 6 => 38, 7 => 12, 8 => 14,
             9 => 22, 10 => 10, 11 => 13, 12 => 11, 13 => 10, 14 => 12, 15 => 22, 16 => 18,
             17 => 22, 18 => 32, 19 => 18, 20 => 12, 21 => 11, 22 => 24, 23 => 13, 24 => 17,
             25 => 10, 26 => 10, 27 => 14]
        );
        exit();

    // -------------------------------------------------------------
    // Descargar la Programación del día en PDF, partida en pendientes de programar y ya
    // programados — los mismos dos grupos que muestra la pantalla.
    // -------------------------------------------------------------
    case 'descargar_programacion_pdf':
        $pedidosProg = obtenerPedidosDespacho($pdo);

        if (!$pedidosProg) {
            header("Location: " . BASE_URL . "/modules/despacho/views/programacion.php?error=sin_pedidos");
            exit();
        }

        require_once __DIR__ . '/helper_programacion_pdf.php';
        $grupos = agruparPedidosPorProgramacion($pedidosProg);
        actualizarDetalleActividad($pdo, $idActividad,
            "Descargó en PDF la programación del día (" . count($grupos['pendientes']['pedidos'])
            . " sin vehículo, " . count($grupos['programados']['pedidos']) . " programados)");

        generarProgramacionPdfDescargable($pedidosProg);
        exit();

    // -------------------------------------------------------------
    // Descargar el FORMATO P de un vehículo: la hoja de alistamiento que se le entrega al picker,
    // con la misma información que muestra la pantalla de Picking.
    // -------------------------------------------------------------
    case 'descargar_formato_p':
    case 'descargar_formato_p_pdf':
        $placaPicking = trim($_GET['placa'] ?? '');
        $rutaPicking  = BASE_URL . '/modules/despacho/views/picking.php';

        if ($placaPicking === '') {
            header("Location: {$rutaPicking}?error=vacio");
            exit();
        }

        $grupos = obtenerPickingPorPlaca($pdo, $placaPicking);
        if (!$grupos) {
            header("Location: {$rutaPicking}?error=placa_sin_pedidos");
            exit();
        }

        // El .xlsx y el PDF son la misma hoja con distintas medidas; solo cambia el helper.
        if ($accion === 'descargar_formato_p_pdf') {
            require_once __DIR__ . '/helper_formato_p_pdf.php';
            actualizarDetalleActividad($pdo, $idActividad,
                "Descargó en PDF el Formato P de la placa {$placaPicking} (" . count($grupos) . " cliente(s))");

            generarFormatoPPdfDescargable($placaPicking, $grupos);
            exit();
        }

        require_once __DIR__ . '/helper_formato_p.php';
        actualizarDetalleActividad($pdo, $idActividad,
            "Descargó el Formato P de la placa {$placaPicking} (" . count($grupos) . " cliente(s))");

        generarFormatoPDescargable($placaPicking, $grupos);
        exit();

    // -------------------------------------------------------------
    // AJAX: pedidos programados de una placa, para previsualizar antes de guardar Formato A
    // -------------------------------------------------------------
    case 'pedidos_por_placa':
        header('Content-Type: application/json');
        $placa = trim($_GET['placa'] ?? '');
        echo json_encode($placa === '' ? [] : obtenerPedidosDespacho($pdo, ['placa' => $placa]));
        exit();

    // -------------------------------------------------------------
    // AJAX: cabecera + detalle de UN Formato A guardado, para el modal Ver/Imprimir
    // -------------------------------------------------------------
    case 'obtener_formato_a':
        header('Content-Type: application/json');
        $id = (int) ($_GET['id'] ?? 0);
        $registro = $id > 0 ? obtenerFormatoAPorId($pdo, $id) : null;
        echo json_encode($registro ?: ['error' => 'No encontrado']);
        exit();

    // -------------------------------------------------------------
    // Crear un Formato A (control de despacho): congela los pedidos que la placa tenga
    // programados EN ESTE MOMENTO, junto con lo que se llenó a mano en el muelle.
    // -------------------------------------------------------------
    case 'crear_formato_a':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $resultado = crearFormatoA($pdo, $_POST, $_SESSION['usuario_id'] ?? null);

        if (isset($resultado['error'])) {
            header("Location: {$rutaFormatoA}?error={$resultado['codigo']}");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Registró el Formato A de la placa {$_POST['placa']} ({$resultado['lineas']} pedido(s))");
        header("Location: {$rutaFormatoA}?exito=creado");
        exit();

    // -------------------------------------------------------------
    // Editar la cabecera de un Formato A: los datos que se llenaron a mano en el muelle sobre la
    // hoja impresa y después se transcriben. No toca la placa ni el detalle congelado.
    // -------------------------------------------------------------
    case 'editar_formato_a':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        $idFormatoA = (int) ($_POST['id_formato_a'] ?? 0);
        $resultado = actualizarFormatoA($pdo, $idFormatoA, $_POST);

        if (isset($resultado['error'])) {
            header("Location: {$rutaFormatoA}?error={$resultado['codigo']}");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad, "Editó el control de despacho #{$idFormatoA}");
        header("Location: {$rutaFormatoA}?exito=actualizado");
        exit();

    // -------------------------------------------------------------
    // Descargar un Formato A en PDF (la misma hoja del modal, renderizada en el servidor)
    // -------------------------------------------------------------
    case 'descargar_formato_a_pdf':
        $idPdf = (int) ($_GET['id'] ?? 0);
        $formatoPdf = $idPdf > 0 ? obtenerFormatoAPorId($pdo, $idPdf) : null;

        if (!$formatoPdf) {
            header("Location: {$rutaFormatoA}?error=invalid_id");
            exit();
        }

        require_once __DIR__ . '/helper_formato_a_pdf.php';
        actualizarDetalleActividad($pdo, $idActividad,
            "Descargó en PDF el Formato A de la placa {$formatoPdf['placa']} (#{$idPdf})");

        generarFormatoAPdfDescargable($formatoPdf);
        exit();

    // -------------------------------------------------------------
    // Restaurar un Formato A eliminado (desde el Historial)
    // -------------------------------------------------------------
    case 'restaurar_formato_a':
        $idRestaurar  = (int) ($_GET['id'] ?? 0);
        $rutaHistorial = BASE_URL . '/modules/despacho/views/historial.php';

        if ($idRestaurar <= 0) {
            header("Location: {$rutaHistorial}?error=invalid_id");
            exit();
        }

        $formatoARestaurar = obtenerFormatoAPorId($pdo, $idRestaurar);
        $resultadoRestaurar = restaurarFormatoA($pdo, $idRestaurar);

        if (isset($resultadoRestaurar['error'])) {
            header("Location: {$rutaHistorial}?error={$resultadoRestaurar['codigo']}");
            exit();
        }

        $placaRestaurada = $formatoARestaurar['placa'] ?? ('#' . $idRestaurar);
        actualizarDetalleActividad($pdo, $idActividad,
            "Restauró el Formato A de la placa {$placaRestaurada} (#{$idRestaurar}); "
            . "{$resultadoRestaurar['pedidos_devueltos']} pedido(s) volvieron a Pedidos Pendientes");

        header("Location: {$rutaHistorial}?exito=formato_a_restaurado");
        exit();

    // -------------------------------------------------------------
    // Eliminar un Formato A ya registrado
    // -------------------------------------------------------------
    case 'eliminar_formato_a':
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            header("Location: {$rutaFormatoA}?error=invalid_id");
            exit();
        }

        $formatoAEliminar = obtenerFormatoAPorId($pdo, $id);
        $exito = eliminarFormatoA($pdo, $id);

        if ($exito) {
            $detalle = $formatoAEliminar
                ? "Eliminó el Formato A de la placa {$formatoAEliminar['placa']} (#{$id}); queda en el Historial"
                : "Eliminó el Formato A #{$id}; queda en el Historial";
            actualizarDetalleActividad($pdo, $idActividad, $detalle);
            header("Location: {$rutaFormatoA}?exito=formato_a_eliminado");
        } else {
            header("Location: {$rutaFormatoA}?error=bd");
        }
        exit();

    default:
        header("Location: {$rutaProgramacion}");
        exit();
}

header("Location: {$rutaProgramacion}");
exit();
