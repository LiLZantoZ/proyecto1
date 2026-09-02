<?php
// modules/chatbot/acciones_chatbot.php
// Las ACCIONES del chatbot: lo que escribe en la base de datos.
//
// A diferencia de las consultas, esto NO pasa por el modelo. El usuario escribe "/" en NutriBot,
// elige una acción de la lista y completa un formulario; PHP valida y ejecuta. La IA no participa.
//
// POR QUÉ SE LE QUITÓ ESTO AL MODELO
// Las cuatro escrituras eran herramientas que Claude decidía cuándo usar y con qué datos. Tres
// problemas, los tres vistos en este proyecto y no teóricos:
//
//   1. El bot llegó a informar "listo, se agregó la estiba" sobre una operación que había
//      fallado. Se mitigó a fuerza de instrucciones en el prompt, pero mitigar no es impedir:
//      mientras quien decide sea el modelo, el riesgo sigue existiendo.
//   2. El modelo tiene que adivinar los datos de una frase. Un formulario no adivina nada.
//   3. Las definiciones de esas cuatro herramientas viajaban en CADA llamada a la API (~700
//      tokens), en un proveedor que cobra por token.
//
// Ahora el modelo solo consulta. Si alguien le pide por texto que cree algo, responde que use
// el menú de acciones.
//
// LO QUE SE CONSERVA
// El cuerpo de cada acción es el mismo código que tenían las herramientas, con sus reglas ganadas
// a golpes: crear productos pasa por crearProducto() para que se llene `origen` (si no, el
// producto no aparece en la bandeja del Notificador); ubicar estibas pasa por PosicionModel para
// que se cree la fila de `productos`, se marque estiba_completa y se sincronice el estado de la
// posición; y se respeta el cupo del Formato Conciliador. Lo único que cambió es que devuelven un
// resultado estructurado con un mensaje para PERSONAS, en vez de un texto dirigido al modelo.

require_once __DIR__ . '/../../config/permisos.php';

// Catálogo de acciones. Cada campo se declara una sola vez: de acá salen el formulario que dibuja
// el widget y la validación del servidor, así que no pueden desincronizarse.
//
// 'tipo' controla qué control muestra el navegador: texto, numero, fecha, lista, textarea.
function chatbotCatalogoAcciones(): array {
    return [
        'crear_producto' => [
            'permiso'     => 'productos_escribir',
            'etiqueta'    => 'Crear producto',
            'descripcion' => 'Da de alta un producto nuevo en el catálogo.',
            'campos' => [
                'sku'               => ['etiqueta' => 'SKU',               'tipo' => 'numero', 'obligatorio' => true],
                'nombre'            => ['etiqueta' => 'Nombre',            'tipo' => 'texto',  'obligatorio' => true],
                'lote'              => ['etiqueta' => 'Lote',              'tipo' => 'texto',  'obligatorio' => true],
                'fecha_vencimiento' => ['etiqueta' => 'Fecha vencimiento', 'tipo' => 'fecha',  'obligatorio' => false],
                'estado'            => ['etiqueta' => 'Estado',            'tipo' => 'lista',  'obligatorio' => true,
                                        'opciones' => ['Disponible', 'Cuarentena', 'Bloqueado', 'Averiado', 'Libre Util']],
                'cont_neto'         => ['etiqueta' => 'Contenido neto',    'tipo' => 'texto',  'obligatorio' => false],
            ],
        ],
        'editar_producto' => [
            'permiso'     => 'productos_escribir',
            'etiqueta'    => 'Editar producto',
            'descripcion' => 'Cambia los datos de un producto existente. Dejá vacío lo que no querés tocar.',
            'campos' => [
                'id_producto'       => ['etiqueta' => 'ID del producto',   'tipo' => 'numero', 'obligatorio' => true],
                'nombre'            => ['etiqueta' => 'Nuevo nombre',      'tipo' => 'texto',  'obligatorio' => false],
                'lote'              => ['etiqueta' => 'Nuevo lote',        'tipo' => 'texto',  'obligatorio' => false],
                'fecha_vencimiento' => ['etiqueta' => 'Nueva fecha venc.', 'tipo' => 'fecha',  'obligatorio' => false],
                'estado'            => ['etiqueta' => 'Nuevo estado',      'tipo' => 'lista',  'obligatorio' => false,
                                        'opciones' => ['', 'Disponible', 'Cuarentena', 'Bloqueado', 'Averiado', 'Libre Util']],
                'cont_neto'         => ['etiqueta' => 'Nuevo cont. neto',  'tipo' => 'texto',  'obligatorio' => false],
            ],
        ],
        'agregar_producto_posicion' => [
            'permiso'     => 'posiciones_crear',
            'etiqueta'    => 'Ubicar estiba en una posición',
            'descripcion' => 'Coloca una estiba en una posición de bodega. Exige que el producto esté registrado en el Formato Conciliador.',
            'campos' => [
                'ubicacion'         => ['etiqueta' => 'Ubicación',         'tipo' => 'texto',  'obligatorio' => true],
                'sku'               => ['etiqueta' => 'SKU',               'tipo' => 'texto',  'obligatorio' => true],
                'lote'              => ['etiqueta' => 'Lote',              'tipo' => 'texto',  'obligatorio' => false],
                'fecha_vencimiento' => ['etiqueta' => 'Fecha vencimiento', 'tipo' => 'fecha',  'obligatorio' => false],
                'cantidad_cajas'    => ['etiqueta' => 'Cantidad de cajas', 'tipo' => 'numero', 'obligatorio' => false],
                // Pasillo y sección solo hacen falta cuando la ubicación está repetida. Se piden
                // siempre pero vacíos: si sobran, no molestan; si faltan, la acción avisa cuáles
                // son las candidatas en vez de elegir una por su cuenta.
                'pasillo'           => ['etiqueta' => 'Pasillo (si la ubicación se repite)', 'tipo' => 'texto', 'obligatorio' => false],
                'seccion'           => ['etiqueta' => 'Sección (si la ubicación se repite)', 'tipo' => 'texto', 'obligatorio' => false],
                'observaciones'     => ['etiqueta' => 'Observaciones',     'tipo' => 'textarea', 'obligatorio' => false],
            ],
        ],
        'retirar_producto_posicion' => [
            'permiso'     => 'posiciones_eliminar',
            'etiqueta'    => 'Retirar una estiba',
            'descripcion' => 'Saca una estiba de su posición. El ID se ve consultándole al asistente por esa posición.',
            'campos' => [
                'id_detalle' => ['etiqueta' => 'ID de la estiba', 'tipo' => 'numero', 'obligatorio' => true],
            ],
        ],
    ];
}

// Solo las que el rol del usuario puede ejecutar. Es lo que se le ofrece en el menú — y lo que
// chatbotEjecutarAccion() vuelve a comprobar antes de escribir nada, porque esconder un botón
// nunca fue control de acceso.
function chatbotAccionesDisponibles(): array {
    $disponibles = [];
    foreach (chatbotCatalogoAcciones() as $nombre => $accion) {
        if (tienePermiso($accion['permiso'])) {
            $disponibles[$nombre] = [
                'etiqueta'    => $accion['etiqueta'],
                'descripcion' => $accion['descripcion'],
                'campos'      => $accion['campos'],
            ];
        }
    }
    return $disponibles;
}

function chatbotEjecutarAccion(PDO $pdo, string $nombre, array $datos): array {
    $catalogo = chatbotCatalogoAcciones();
    if (!isset($catalogo[$nombre])) {
        return ['exito' => false, 'mensaje' => 'Esa acción no existe.'];
    }
    $accion = $catalogo[$nombre];

    // Segunda barrera, igual que en las herramientas de consulta: el menú ya viene recortado por
    // permisos, pero lo que llega es una petición HTTP y se puede armar a mano.
    if (!tienePermiso($accion['permiso'])) {
        return ['exito' => false, 'mensaje' => 'Tu rol no tiene permiso para esta acción.'];
    }

    // Validación de obligatorios contra el MISMO catálogo del que salió el formulario
    $faltan = [];
    foreach ($accion['campos'] as $campo => $def) {
        if (!empty($def['obligatorio']) && trim((string) ($datos[$campo] ?? '')) === '') {
            $faltan[] = $def['etiqueta'];
        }
    }
    if ($faltan) {
        return ['exito' => false, 'mensaje' => 'Faltan datos obligatorios: ' . implode(', ', $faltan) . '.'];
    }

    switch ($nombre) {
        case 'crear_producto':            return _accionCrearProducto($pdo, $datos);
        case 'editar_producto':           return _accionEditarProducto($pdo, $datos);
        case 'agregar_producto_posicion': return _accionAgregarEstiba($pdo, $datos);
        case 'retirar_producto_posicion': return _accionRetirarEstiba($pdo, $datos);
    }
    return ['exito' => false, 'mensaje' => 'Esa acción no está implementada.'];
}

// ─── Las acciones ────────────────────────────────────────────────────────────

function _accionCrearProducto(PDO $pdo, array $p): array {
    // Se delega en crearProducto() del módulo y no se arma el INSERT acá: ese INSERT propio
    // omitía la columna `origen`, que es lo que hace que un producto nuevo aparezca en la bandeja
    // "Productos Nuevos" del Notificador. Sin ella el producto quedaba fuera y nada avisaba.
    require_once __DIR__ . '/../productos/model_productos.php';

    $sku    = (int) $p['sku'];
    $nombre = trim($p['nombre']);
    $lote   = trim($p['lote']);
    $fecha  = trim((string) ($p['fecha_vencimiento'] ?? ''));
    $estado = trim((string) ($p['estado'] ?? 'Disponible'));
    $cont   = trim((string) ($p['cont_neto'] ?? ''));

    if (!crearProducto($pdo, $sku, $nombre, $lote, $fecha ?: null, $estado, $cont ?: null)) {
        return ['exito' => false, 'mensaje' => 'No se pudo crear el producto. Revisá los datos e intentá de nuevo.'];
    }

    return ['exito' => true, 'mensaje' => "Producto creado. ID {$pdo->lastInsertId()} · SKU {$sku} · {$nombre} · lote {$lote} · {$estado}"];
}

function _accionEditarProducto(PDO $pdo, array $p): array {
    $id = (int) $p['id_producto'];

    $existe = $pdo->prepare("SELECT id FROM productos WHERE id = :id");
    $existe->execute([':id' => $id]);
    if (!$existe->fetch()) {
        return ['exito' => false, 'mensaje' => "No existe un producto con ID {$id}."];
    }

    $columnas = ['nombre' => 'nombre_producto', 'lote' => 'lote',
                 'fecha_vencimiento' => 'fecha_vencimiento', 'estado' => 'estado', 'cont_neto' => 'cont_neto'];
    $campos = [];
    $valores = [':id' => $id];
    $cambiados = [];
    foreach ($columnas as $param => $col) {
        if (isset($p[$param]) && trim((string) $p[$param]) !== '') {
            $campos[] = "{$col} = :{$param}";
            $valores[":{$param}"] = trim($p[$param]);
            $cambiados[] = $param;
        }
    }
    if (!$campos) {
        return ['exito' => false, 'mensaje' => 'No completaste ningún campo para cambiar.'];
    }

    $pdo->prepare("UPDATE productos SET " . implode(', ', $campos) . " WHERE id = :id")->execute($valores);
    return ['exito' => true, 'mensaje' => "Producto ID {$id} actualizado. Cambiaste: " . implode(', ', $cambiados) . '.'];
}

function _accionAgregarEstiba(PDO $pdo, array $p): array {
    require_once __DIR__ . '/../posiciones/model_posiciones.php';

    $ubicacion = trim($p['ubicacion']);
    $sku       = trim((string) $p['sku']);
    $lote      = trim((string) ($p['lote'] ?? '')) ?: null;
    $fecha     = trim((string) ($p['fecha_vencimiento'] ?? '')) ?: null;

    // La ubicación NO es única por sí sola: la misma etiqueta existe en más de un pasillo. Si hay
    // varias candidatas se devuelven para que la persona elija, nunca se toma una por defecto.
    $sql = "SELECT id_posicion, ubicacion, pasillo, seccion_fisica FROM posiciones WHERE ubicacion = :u";
    $params = [':u' => $ubicacion];
    foreach (['pasillo' => 'p', 'seccion' => 's'] as $campo => $marca) {
        $valor = trim((string) ($p[$campo] ?? ''));
        if ($valor !== '') {
            $sql .= $campo === 'pasillo' ? " AND pasillo = :{$marca}" : " AND seccion_fisica = :{$marca}";
            $params[":{$marca}"] = $valor;
        }
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $candidatas = $stmt->fetchAll();

    if (!$candidatas) {
        return ['exito' => false, 'mensaje' => "No existe la posición «{$ubicacion}»" .
            (count($params) > 1 ? ' con ese pasillo y sección.' : '.')];
    }
    if (count($candidatas) > 1) {
        $opciones = [];
        foreach ($candidatas as $c) { $opciones[] = "pasillo {$c['pasillo']} / sección {$c['seccion_fisica']}"; }
        return ['exito' => false, 'mensaje' => 'Hay ' . count($candidatas) . " posiciones con la ubicación «{$ubicacion}»: "
            . implode('; ', $opciones) . '. Volvé a intentarlo indicando pasillo y sección.'];
    }
    $posicion = $candidatas[0];

    $cat = $pdo->prepare("SELECT sku, nombre_producto, cont_neto FROM catalogo_sku WHERE sku = :s");
    $cat->execute([':s' => $sku]);
    $catalogo = $cat->fetch();
    if (!$catalogo) {
        return ['exito' => false, 'mensaje' => "El SKU «{$sku}» no existe en el catálogo."];
    }

    $modelo = new PosicionModel();

    // Misma regla que la pantalla: una estiba solo se ubica si ese producto exacto está registrado
    // en el conciliador, y tantas veces como registros tenga. Se distinguen los dos motivos.
    $cupo = $modelo->cupoConciliador($sku, $lote, $fecha);
    $detalle = "SKU {$sku} (lote " . ($lote ?: 'sin lote') . ', vence ' . ($fecha ?: 'sin fecha') . ')';
    if ($cupo['cupo'] === 0) {
        return ['exito' => false, 'mensaje' => "No se agregó: el {$detalle} no está registrado en el Formato Conciliador. "
            . 'Registralo ahí primero.'];
    }
    if ($cupo['disponibles'] <= 0) {
        return ['exito' => false, 'mensaje' => "No se agregó: se agotó el cupo del conciliador para el {$detalle} "
            . "({$cupo['cupo']} registro(s), {$cupo['usadas']} estiba(s) ya colocadas). "
            . 'Registrá otra entrada en el conciliador si necesitás ubicar otra.'];
    }

    // Pasa por el modelo y no por un INSERT propio: él crea o reutiliza la fila de `productos`
    // (sin ella la estiba no aparece en Administrar Productos ni en la grilla), marca
    // estiba_completa y llama a sincronizarEstado(). Replicarlo acá ya se salió de sincronía.
    $ok = $modelo->agregarProductos(
        $posicion['id_posicion'], $sku, $catalogo['nombre_producto'], $catalogo['cont_neto'],
        $p['cantidad_cajas'] ?? 0,
        1,                                   // estiba completa, igual que el alta desde la pantalla
        $fecha, $p['observaciones'] ?? '', $lote, $_SESSION['usuario_id'] ?? null
    );

    if (!$ok) {
        return ['exito' => false, 'mensaje' => 'No se pudo guardar la estiba: la base de datos rechazó la operación. '
            . 'Probá desde Administrar Posiciones.'];
    }

    return ['exito' => true, 'mensaje' => "Estiba ubicada: SKU {$sku} ({$catalogo['nombre_producto']}) en {$posicion['ubicacion']} "
        . "— pasillo {$posicion['pasillo']}, sección {$posicion['seccion_fisica']}, lote " . ($lote ?: 'sin lote') . '.'];
}

function _accionRetirarEstiba(PDO $pdo, array $p): array {
    require_once __DIR__ . '/../posiciones/model_posiciones.php';

    $id = (int) $p['id_detalle'];
    $stmt = $pdo->prepare("
        SELECT dp.id, dp.sku_producto, pos.ubicacion
        FROM detalle_posiciones dp
        INNER JOIN posiciones pos ON pos.id_posicion = dp.id_posicion
        WHERE dp.id = :id");
    $stmt->execute([':id' => $id]);
    $det = $stmt->fetch();
    if (!$det) {
        return ['exito' => false, 'mensaje' => "No existe una estiba con ID {$id}."];
    }

    // Por el modelo, para que refresque `posiciones.estado`, que es espejo de la ocupación.
    // Escribir 'Disponible' a mano acá pisaba estados como Bloqueado o En Control De Calidad.
    if (!(new PosicionModel())->eliminarDetallePorId($id)) {
        return ['exito' => false, 'mensaje' => 'No se pudo retirar la estiba.'];
    }

    return ['exito' => true, 'mensaje' => "Estiba retirada: SKU {$det['sku_producto']} de la posición {$det['ubicacion']}."];
}
