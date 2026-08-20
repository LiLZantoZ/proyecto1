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
    'pedidos_por_placa'    => 'modulo_despacho_formato_a',
    'obtener_formato_a'    => 'modulo_despacho_formato_a',
];
if (isset($permisoPorAccion[$accion])) {
    requierePermiso($permisoPorAccion[$accion], $rutaProgramacion);
}
// El borrado viaja por GET (enlace con confirmación en JS), como el resto del sistema — por eso
// se valida CSRF también ahí y no solo en POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST' || in_array($accion, ['eliminar_cliente', 'eliminar_formato_a', 'eliminar_vehiculo'], true)) {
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
            'placa'              => trim($_POST['placa'] ?? '') ?: null,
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

        $stmtV = $pdo->prepare("SELECT tipo, capacidad_kg FROM despacho_vehiculos WHERE id_vehiculo = ?");
        $stmtV->execute([$idVehiculo]);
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
        $despachado = !empty($_POST['despachado']) ? 1 : 0;

        try {
            $pdo->prepare(
                "UPDATE despacho_programacion
                 SET despachado = :despachado,
                     fecha_despacho = CASE WHEN :despachado2 = 1 THEN NOW() ELSE NULL END
                 WHERE referencia = :referencia AND parte = :parte"
            )->execute([
                ':despachado'  => $despachado,
                ':despachado2' => $despachado,
                ':referencia'  => $referencia,
                ':parte'       => $parte,
            ]);
            header("Location: {$rutaProgramacion}?exito=actualizado");
        } catch (PDOException $e) {
            error_log('Error al marcar despachado: ' . $e->getMessage());
            header("Location: {$rutaProgramacion}?error=bd");
        }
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
                ? "Eliminó el Formato A de la placa {$formatoAEliminar['placa']} (#{$id})"
                : "Eliminó el Formato A #{$id}";
            actualizarDetalleActividad($pdo, $idActividad, $detalle);
            header("Location: {$rutaFormatoA}?exito=eliminado");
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
