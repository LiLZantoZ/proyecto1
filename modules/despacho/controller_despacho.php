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
    'asignar_ruta'         => 'modulo_despacho_programacion',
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
    'totales_facturacion'  => 'modulo_despacho_facturacion',
    'exportar_pedidos'     => 'modulo_despacho_pedidos',
    'exportar_para_excel'  => 'modulo_despacho_pedidos',
    'vaciar_pedidos'       => 'modulo_despacho_pedidos',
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
            // La zona de destino NO se normaliza: es texto libre para leer ("Costa Atlántica"),
            // no una llave por la que se agrupe nada. Solo se recortan los espacios de sobra.
            'zona_destino'       => trim($_POST['zona_destino'] ?? '') ?: null,
            // Día proyectado y cita son texto libre: se guardan tal como se escriben (pedido del
            // usuario). Solo se recortan los espacios de sobra, igual que la zona de destino.
            'dia_proyectado'     => trim($_POST['dia_proyectado'] ?? '') ?: null,
            'cita'               => trim($_POST['cita'] ?? '') ?: null,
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
    // Armar una ruta: mismo vehículo + consecutivo 1..N en el orden en que se tildaron
    // -------------------------------------------------------------
    case 'asignar_ruta':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        // Responde JSON y no redirige: recargar la pantalla entera por cada ruta era justamente
        // el costo que este flujo viene a sacar del medio.
        header('Content-Type: application/json');

        // Llegan como "referencia|parte", en el orden en que se tildaron
        $pedidos = [];
        foreach ((array) ($_POST['pedidos'] ?? []) as $item) {
            // Solo texto: si llega un arreglo anidado (formulario mal armado), se descarta en vez
            // de convertirlo a "Array" y salir a buscar un pedido que no existe.
            if (!is_string($item)) { continue; }
            $partes = explode('|', $item, 2);
            $pedidos[] = ['referencia' => trim($partes[0]), 'parte' => trim($partes[1] ?? '')];
        }

        // numero_vehiculo y los tres opcionales solo los manda Nacionales: su flota son tipos sin
        // placa (el camión lo pone el transportador), así que el número se escribe, y la zona, el
        // día y la cita se ponen una vez para toda la ruta en vez de pedido por pedido.
        $resultado = asignarRutaEnLote(
            $pdo,
            $_POST['id_vehiculo'] ?? 0,
            $pedidos,
            $_POST['numero_vehiculo'] ?? null,
            [
                'zona_destino'   => $_POST['zona_destino'] ?? null,
                'dia_proyectado' => $_POST['dia_proyectado'] ?? null,
                'cita'           => $_POST['cita'] ?? null,
            ]
        );

        if (isset($resultado['error'])) {
            http_response_code(422);
            echo json_encode($resultado);
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Armó la ruta del vehículo {$resultado['placa']} ({$resultado['ok']} pedido(s))");
        echo json_encode($resultado);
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

        // El tipo va junto con la capacidad: el margen de seguridad depende de él (Turbo y
        // Sencillo descuentan 600 kg; el resto, 3.000). Ver margenSeguridadDespachoKg().
        $resultado = dividirPedidoPorCapacidad(
            $pdo, $referencia, $vehiculo['capacidad_kg'], $_SESSION['usuario_id'] ?? null, $vehiculo['tipo']
        );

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
    // -------------------------------------------------------------
    // Borrar los pedidos cargados
    // -------------------------------------------------------------
    // Pide la contraseña de quien está adentro. No es por desconfianza: borra el trabajo del día
    // para toda la bodega, y una sesión abierta no prueba quién está en el teclado.
    //
    // Es recuperable —el Excel del día es la foto completa y se puede volver a importar—, pero
    // mientras no se reimporte, Pedidos queda en blanco para todos.
    case 'vaciar_pedidos':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { break; }

        if (!contrasenaDelUsuarioActualEsValida($pdo, $_POST['contrasena'] ?? '')) {
            // Un intento fallido queda registrado. Si alguien está probando contraseñas delante
            // de un borrado, eso tiene que verse en Trazabilidad y no perderse.
            actualizarDetalleActividad($pdo, $idActividad,
                'Intentó borrar los pedidos cargados con una contraseña incorrecta');
            header("Location: {$rutaPedidos}?error=contrasena_incorrecta");
            exit();
        }

        $borradas = vaciarPedidosDespacho($pdo);

        if ($borradas === 0) {
            header("Location: {$rutaPedidos}?error=pedidos_sin_datos");
            exit();
        }

        actualizarDetalleActividad($pdo, $idActividad,
            "Borró los pedidos cargados: {$borradas} líneas");
        header("Location: {$rutaPedidos}?exito=pedidos_vaciados&lineas={$borradas}");
        exit();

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
    // Exportar Pedidos a Excel — el informe de dos secciones (despachados / pendientes por
    // consecución de vehículos), con las MISMAS dos bandas que muestra la pantalla.
    // -------------------------------------------------------------
    case 'exportar_pedidos':
        require_once __DIR__ . '/helper_pedidos_xlsx.php';

        $pedidosExport = obtenerPedidosAgrupados($pdo);
        $bandas = clasificarPedidosPorProgramacion($pdo, $pedidosExport);

        // Día proyectado y cita viven en la programación del viaje, no en el pedido: se pegan acá
        // para que las dos últimas columnas del informe salgan llenas (ver helper_pedidos_xlsx).
        foreach (['programados', 'pendientes'] as $banda) {
            foreach ($bandas[$banda] as $i => $ped) {
                $prog = $bandas['programacion'][$ped['documento_comercial']] ?? [];
                $bandas[$banda][$i]['dia_proyectado'] = $prog['dia_proyectado'] ?? null;
                $bandas[$banda][$i]['cita']           = $prog['cita'] ?? null;
            }
        }

        actualizarDetalleActividad($pdo, $idActividad,
            'Exportó Pedidos a Excel (' . count($bandas['programados']) . ' despachado(s), '
            . count($bandas['pendientes']) . ' pendiente(s))');

        generarPedidosXlsxDescargable($bandas['programados'], $bandas['pendientes']);
        exit();

    // -------------------------------------------------------------
    // Datos para los libros de Excel con macros (excel_despacho/*.xlsm): un .xlsx con una hoja por
    // tabla del módulo, que el libro carga con su botón "Importar datos del software".
    // Cada libro es de UN tipo: quien tiene tipo baja el suyo; quien ve todo (Administrador) elige.
    // -------------------------------------------------------------
    case 'exportar_para_excel':
        require_once __DIR__ . '/helper_exportar_excel_macros.php';

        $tipoExportar = tipoDespachoActual() ?? ($_GET['tipo'] ?? '');
        if (!in_array($tipoExportar, ['Nacionales', 'Locales'], true)) {
            header("Location: {$rutaPedidos}?error=tipo_exportar_excel");
            exit();
        }

        try {
            $hojasExcel = hojasDespachoParaExcelMacros($pdo, $tipoExportar);
        } catch (Exception $e) {
            error_log('Error al exportar datos para Excel con macros: ' . $e->getMessage());
            header("Location: {$rutaPedidos}?error=bd");
            exit();
        }

        $resumenExcel = [];
        foreach (array_slice($hojasExcel, 1) as $h) {
            $resumenExcel[] = $h['nombreHoja'] . ' ' . count($h['filas']);
        }
        actualizarDetalleActividad($pdo, $idActividad,
            "Exportó los datos de Despacho {$tipoExportar} para el Excel con macros (" . implode(', ', $resumenExcel) . ')');

        generarXlsxMultiHojaDescargable(
            'datos_despacho_' . strtolower($tipoExportar) . '_' . date('Y-m-d_His') . '.xlsx',
            $hojasExcel
        );
        exit();

    // -------------------------------------------------------------
    // Exportar Facturación a Excel — la misma tabla que está en pantalla, con su filtro
    // -------------------------------------------------------------
    // -------------------------------------------------------------
    // Totales de Facturación al día, para que la pantalla no se quede vieja
    // -------------------------------------------------------------
    // La pantalla los consulta cada pocos segundos con los MISMOS filtros que tiene puestos, así
    // lo que se ve arriba coincide siempre con lo que saldría al exportar. Es una sola consulta
    // agregada (~5 ms), por eso se puede preguntar seguido sin que moleste.
    case 'totales_facturacion':
        header('Content-Type: application/json');
        echo json_encode(totalesFacturacion($pdo, [
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'placa'    => trim($_GET['placa'] ?? ''),
        ]));
        exit();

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
                $f['lote'] ?? '',
                $f['peso_producto'] !== null ? (float) $f['peso_producto'] : '',
                (float) $f['cu_p'],
                (float) $f['total_caja'],
                (float) $f['peso'],
                $f['zona'] ?? '',
                $f['municipio'] ?? '',
                $f['barrio'] ?? '',
                $f['razon_social'] ?? '',
                $f['placa'] ?? '',
                $f['secuencia'] !== null ? (int) $f['secuencia'] : '',
                $f['observaciones'] ?? '',
                $f['pasillo'] ?? '',
                !empty($f['fecha_vencimiento']) ? date('d/m/Y', strtotime($f['fecha_vencimiento'])) : '',
                $f['vencimiento_cliente'] ?? '',
                $f['embalaje'] !== null ? (float) $f['embalaje'] : '',
                (float) $f['cajas'],
                $f['cajas_por_estiba'] !== null ? (float) $f['cajas_por_estiba'] : '',
                (float) $f['estibas_x_caja'],
                (float) $f['estibas_completas'],
                (float) $f['saldos'],
                (float) $f['estibas'],
                $f['ubicacion'] ?? '',
                $f['posicion'] ?? '',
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
            // Mismas 34 columnas y mismo orden que la tabla en pantalla (ver facturacion.php).
            ['Fecha Documento', 'Fecha Liberación', 'Documento Comercial', 'Solicitante', 'Nombre 1',
             'Material', 'Denominación', 'Cantidad', 'Venta', 'Vendedor', 'Lote',
             'Peso Producto', 'C/U P', 'Total/Caja', 'Total/Peso',
             'Zona', 'Municipio', 'Barrio', 'Razón Social',
             'Placa', 'Secuencia', 'Observaciones',
             'Pasillo', 'Fecha de Vencimiento', 'Vencimiento', 'Unidades por Caja', 'Cantidad Cajas',
             'Cajas x Estiba', 'Estibas x Caja', 'Estibas Completas', 'Saldos', 'Estibas',
             'Ubicación', 'Posición'],
            $filasFact,
            __DIR__ . '/../../assets/img/logonutrium.png',
            [0 => 14, 1 => 14, 2 => 20, 3 => 14, 4 => 30, 5 => 12, 6 => 38, 7 => 12, 8 => 14,
             9 => 22, 10 => 10, 11 => 13, 12 => 10, 13 => 11, 14 => 12, 15 => 22, 16 => 18,
             17 => 22, 18 => 32, 19 => 12, 20 => 11, 21 => 24, 22 => 10, 23 => 19, 24 => 18,
             25 => 17, 26 => 15, 27 => 13, 28 => 13, 29 => 17, 30 => 10, 31 => 10,
             32 => 14, 33 => 14]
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
        if ($registro) {
            // Se resuelve acá y no en el JS para que la hoja de pantalla y la del PDF salgan
            // siempre iguales (ver claseVehiculoFormatoA en el modelo).
            $registro['clase_vehiculo'] = claseVehiculoFormatoA($registro);
        }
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
