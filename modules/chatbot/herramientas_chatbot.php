<?php
// Herramientas (function calling) que el chatbot puede invocar.
// Cada herramienta tiene:
//   - definición para la API (formato OpenAI tools)
//   - función ejecutora que recibe $pdo y $params, devuelve string

require_once __DIR__ . '/../../config/permisos.php';
// El chatbot es una puerta más a los mismos datos, así que respeta también la separación entre
// Despacho Nacionales y Locales: sin esto, un Nacionales podía pedirle al bot los pedidos, los
// clientes y la programación de Locales que sus propias pantallas le esconden.
require_once __DIR__ . '/../despacho/helper_tipo_despacho.php';

// Permiso que exige cada herramienta. El chatbot es una puerta más al sistema, así
// que respeta el MISMO control de acceso que las pantallas: un Notificador no puede
// preguntarle por el despacho, ni un Empleado crear productos.
//
// null = sin permiso (datos generales o propios del usuario, como sus notificaciones).
//
// Se usa dos veces, a propósito:
//   1. chatbotObtenerHerramientas() no le ofrece al modelo lo que el usuario no puede usar
//      (además de correcto, recorta tokens: menos herramientas = menos 429).
//   2. herramientaEjecutar() lo vuelve a verificar antes de ejecutar, por si el modelo
//      inventa un nombre de herramienta. Ocultar no es control de acceso.
const CHATBOT_PERMISOS_HERRAMIENTAS = [
    // Lectura
    'buscar_productos'             => 'modulo_productos',
    'detalle_producto'             => 'modulo_productos',
    'productos_por_estado'         => 'modulo_productos',
    'productos_por_vencer'         => 'modulo_productos',
    'buscar_catalogo_sku'          => 'modulo_productos',
    'consultar_posicion'           => 'modulo_posiciones',
    'listar_posiciones'            => 'modulo_posiciones',
    'consultar_movimientos'        => 'productos_ver_kardex',
    'consultar_actividad_reciente' => 'modulo_trazabilidad',
    'consultar_conciliador'        => 'modulo_formato_conciliador',
    'consultar_usuarios'           => 'modulo_usuarios',
    'consultar_pedidos_corte'      => 'modulo_despacho_corte',
    'consultar_vehiculos'          => 'modulo_despacho_programacion',
    'consultar_programacion'       => 'modulo_despacho_programacion',
    'consultar_picking'            => 'modulo_despacho_picking',
    'buscar_clientes_despacho'     => 'modulo_despacho_clientes',
    'resumen_despacho'             => 'modulo_despacho_corte',
    'estadisticas_sistema'         => null,  // recorta por dentro lo que no puede ver
    'consultar_notificaciones'     => null,  // son las notificaciones propias del usuario

    // Escritura
    'crear_producto'               => 'productos_escribir',
    'editar_producto'              => 'productos_escribir',
    'agregar_producto_posicion'    => 'posiciones_crear',
    'retirar_producto_posicion'    => 'posiciones_eliminar',
];

// ─── Definiciones de herramientas para la API ────────────────────────────────

/**
 * Devuelve solo las herramientas que el rol logueado puede usar.
 */
function chatbotObtenerHerramientas(): array {
    return array_values(array_filter(_chatbotTodasLasHerramientas(), function ($h) {
        $nombre  = $h['function']['name'];
        $permiso = CHATBOT_PERMISOS_HERRAMIENTAS[$nombre] ?? null;
        return $permiso === null || tienePermiso($permiso);
    }));
}

function _chatbotTodasLasHerramientas(): array {
    return [
        // ── LECTURA ──────────────────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'buscar_productos',
                'description' => 'Busca productos por nombre, SKU o lote.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'termino' => ['type' => 'string', 'description' => 'Texto a buscar'],
                    ],
                    'required' => ['termino'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'detalle_producto',
                'description' => 'Datos completos de un producto por ID, incluyendo sus posiciones.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'id_producto' => ['type' => 'integer', 'description' => 'ID del producto'],
                    ],
                    'required' => ['id_producto'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_posicion',
                'description' => 'Muestra qué productos hay en una posición de la bodega.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'ubicacion' => ['type' => 'string', 'description' => 'Código de ubicación (ej: A1, B3-2)'],
                    ],
                    'required' => ['ubicacion'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'listar_posiciones',
                'description' => 'Lista las posiciones de la bodega, libres u ocupadas, con lo que hay en cada una.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'estado'  => ['type' => 'string', 'description' => "'libres' (por defecto) u 'ocupadas'"],
                        'pasillo' => ['type' => 'string', 'description' => 'Filtrar por pasillo (opcional)'],
                    ],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'productos_por_vencer',
                'description' => 'Productos que vencen dentro de los próximos N días.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'dias' => ['type' => 'integer', 'description' => 'Días hacia adelante (ej: 30, 90)'],
                    ],
                    'required' => ['dias'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_vehiculos',
                'description' => 'Lista los vehículos de despacho: placa, tipo, capacidad, estado.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_pedidos_corte',
                'description' => 'Pedidos del corte actual. Úsala cuando pregunten por una referencia de pedido.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'filtro' => ['type' => 'string', 'description' => 'Solicitante, razón social, material o referencia (opcional)'],
                    ],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'estadisticas_sistema',
                'description' => 'Estadísticas generales: productos, posiciones, ocupación, pedidos, usuarios.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_usuarios',
                'description' => 'Lista los usuarios del sistema con su nombre, rol y estado.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                ],
            ],
        ],

        // ── DESPACHO ─────────────────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'buscar_clientes_despacho',
                'description' => 'Busca clientes de despacho por nombre, deudor o dirección.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'termino' => ['type' => 'string', 'description' => 'Texto a buscar'],
                    ],
                    'required' => ['termino'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_programacion',
                'description' => 'Programación de despacho: pedidos asignados a vehículos con consecutivo, zona y placa.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'filtro' => ['type' => 'string', 'description' => 'Placa, referencia o zona (opcional)'],
                        'solo_pendientes' => ['type' => 'boolean', 'description' => 'Solo no despachados (por defecto true)'],
                    ],
                    'required' => [],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_picking',
                'description' => 'Lista de alistamiento de un vehículo: productos, cantidades y clientes.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'id_vehiculo' => ['type' => 'integer', 'description' => 'ID del vehículo'],
                    ],
                    'required' => ['id_vehiculo'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'resumen_despacho',
                'description' => 'Resumen del despacho: corte, programados, despachados, pendientes por tipo.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                ],
            ],
        ],

        // ── CATÁLOGO SKU ─────────────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'buscar_catalogo_sku',
                'description' => 'Catálogo maestro de SKU: dimensiones, peso, unidades por caja y estiba.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'termino' => ['type' => 'string', 'description' => 'SKU, nombre, marca o negocio'],
                    ],
                    'required' => ['termino'],
                ],
            ],
        ],

        // ── TRAZABILIDAD / KARDEX ────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_movimientos',
                'description' => 'Kardex de un SKU: ingresos, salidas, reubicaciones y saldo.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        // Por SKU y no por id de producto: la tabla `movimientos` guarda el SKU
                        // en su columna id_producto (ver model_kardex.php), y el Kardex de la
                        // aplicación se consulta igual.
                        'sku' => ['type' => 'string', 'description' => 'SKU del producto (ej: 18031)'],
                    ],
                    'required' => ['sku'],
                ],
            ],
        ],

        // ── FORMATO CONCILIADOR ──────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_conciliador',
                'description' => 'Registros del Formato Conciliador (producción).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'filtro' => ['type' => 'string', 'description' => 'SKU, descripción, lote o responsable (opcional)'],
                    ],
                    'required' => [],
                ],
            ],
        ],

        // ── NOTIFICACIONES ───────────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_notificaciones',
                'description' => 'Muestra las notificaciones pendientes (no leídas) del usuario actual.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                ],
            ],
        ],

        // ── ACTIVIDAD / RENDIMIENTO ──────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'consultar_actividad_reciente',
                'description' => 'Trazabilidad: acciones que hicieron los usuarios en el sistema '
                               . '(entrar, crear, editar, despachar...). Con «usuario» devuelve además '
                               . 'cuándo fue su primera y su última acción y cuántas lleva en total. '
                               . 'Úsala para cualquier pregunta sobre qué hizo alguien o cuándo.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'usuario' => ['type' => 'string', 'description' => 'Nombre o parte del nombre del usuario (opcional)'],
                        'limite'  => ['type' => 'integer', 'description' => 'Cantidad de registros (por defecto 15)'],
                    ],
                    'required' => [],
                ],
            ],
        ],

        // ── PRODUCTOS POR ESTADO ─────────────────────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'productos_por_estado',
                'description' => 'Productos por estado: Disponible, Cuarentena, Bloqueado, Averiado, En Control De Calidad, Libre Utilización, No Disponible.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'estado' => ['type' => 'string', 'description' => 'Estado a filtrar'],
                    ],
                    'required' => ['estado'],
                ],
            ],
        ],

        // ── ESCRITURA (requieren confirmación) ───────────────────────────
        [
            'type' => 'function',
            'function' => [
                'name' => 'crear_producto',
                'description' => 'Crea un producto. Solo tras confirmación del usuario.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sku'              => ['type' => 'integer', 'description' => 'Código SKU'],
                        'nombre'           => ['type' => 'string',  'description' => 'Nombre del producto'],
                        'lote'             => ['type' => 'string',  'description' => 'Número de lote'],
                        'fecha_vencimiento'=> ['type' => 'string',  'description' => 'YYYY-MM-DD'],
                        'estado'           => ['type' => 'string',  'description' => 'Disponible, Cuarentena, Bloqueado, Averiado, Libre Utilización, No Disponible'],
                        'cont_neto'        => ['type' => 'string',  'description' => 'Contenido neto (opcional)'],
                    ],
                    'required' => ['sku', 'nombre', 'lote', 'fecha_vencimiento', 'estado'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'editar_producto',
                'description' => 'Modifica un producto existente. Solo tras confirmación del usuario.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'id_producto'      => ['type' => 'integer', 'description' => 'ID del producto'],
                        'nombre'           => ['type' => 'string',  'description' => 'Nuevo nombre (opcional)'],
                        'lote'             => ['type' => 'string',  'description' => 'Nuevo lote (opcional)'],
                        'fecha_vencimiento'=> ['type' => 'string',  'description' => 'Nueva fecha YYYY-MM-DD (opcional)'],
                        'estado'           => ['type' => 'string',  'description' => 'Nuevo estado (opcional)'],
                        'cont_neto'        => ['type' => 'string',  'description' => 'Nuevo contenido neto (opcional)'],
                    ],
                    'required' => ['id_producto'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'agregar_producto_posicion',
                'description' => 'Agrega una estiba a una posición. Solo tras confirmación del usuario.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'ubicacion'       => ['type' => 'string',  'description' => 'Posición destino'],
                        'pasillo'         => ['type' => 'string',  'description' => 'Pasillo, solo si la ubicación está repetida'],
                        'seccion'         => ['type' => 'string',  'description' => 'Sección, solo si la ubicación está repetida'],
                        'sku'             => ['type' => 'string',  'description' => 'SKU del producto'],
                        'lote'            => ['type' => 'string',  'description' => 'Lote (opcional)'],
                        'cantidad_cajas'  => ['type' => 'integer', 'description' => 'Cantidad de cajas (opcional)'],
                        'fecha_vencimiento'=> ['type' => 'string', 'description' => 'YYYY-MM-DD (opcional)'],
                        'observaciones'   => ['type' => 'string',  'description' => 'Observaciones (opcional)'],
                    ],
                    'required' => ['ubicacion', 'sku'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'retirar_producto_posicion',
                'description' => 'Retira una estiba de una posición. Solo tras confirmación del usuario.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'id_detalle' => ['type' => 'integer', 'description' => 'ID en detalle_posiciones'],
                    ],
                    'required' => ['id_detalle'],
                ],
            ],
        ],
    ];
}

// ─── Funciones ejecutoras ────────────────────────────────────────────────────

function herramientaEjecutar(PDO $pdo, string $nombre, array $params): string {
    // Segunda barrera: al modelo ya solo se le ofrecieron las herramientas permitidas,
    // pero puede inventarse un nombre. Sin esto, alucinar el nombre sería saltarse el permiso.
    if (!array_key_exists($nombre, CHATBOT_PERMISOS_HERRAMIENTAS)) {
        return "Herramienta '$nombre' no reconocida.";
    }
    $permiso = CHATBOT_PERMISOS_HERRAMIENTAS[$nombre];
    if ($permiso !== null && !tienePermiso($permiso)) {
        return "El usuario no tiene permiso para esta consulta. Explícale que su rol no tiene acceso a esa información y no reintentes con otra herramienta.";
    }

    switch ($nombre) {
        case 'buscar_productos':        return _hBuscarProductos($pdo, $params);
        case 'detalle_producto':        return _hDetalleProducto($pdo, $params);
        case 'consultar_posicion':      return _hConsultarPosicion($pdo, $params);
        case 'listar_posiciones':       return _hListarPosiciones($pdo, $params);
        case 'productos_por_vencer':    return _hProductosPorVencer($pdo, $params);
        case 'consultar_vehiculos':     return _hConsultarVehiculos($pdo);
        case 'consultar_pedidos_corte': return _hConsultarPedidosCorte($pdo, $params);
        case 'estadisticas_sistema':    return _hEstadisticasSistema($pdo);
        case 'consultar_usuarios':      return _hConsultarUsuarios($pdo);
        case 'crear_producto':          return _hCrearProducto($pdo, $params);
        case 'editar_producto':         return _hEditarProducto($pdo, $params);
        case 'agregar_producto_posicion': return _hAgregarProductoPosicion($pdo, $params);
        case 'retirar_producto_posicion': return _hRetirarProductoPosicion($pdo, $params);
        case 'buscar_clientes_despacho':  return _hBuscarClientesDespacho($pdo, $params);
        case 'consultar_programacion':    return _hConsultarProgramacion($pdo, $params);
        case 'consultar_picking':         return _hConsultarPicking($pdo, $params);
        case 'resumen_despacho':          return _hResumenDespacho($pdo);
        case 'buscar_catalogo_sku':       return _hBuscarCatalogoSku($pdo, $params);
        case 'consultar_movimientos':     return _hConsultarMovimientos($pdo, $params);
        case 'consultar_conciliador':     return _hConsultarConciliador($pdo, $params);
        case 'consultar_notificaciones':  return _hConsultarNotificaciones($pdo);
        case 'consultar_actividad_reciente': return _hConsultarActividadReciente($pdo, $params);
        case 'productos_por_estado':      return _hProductosPorEstado($pdo, $params);
        default: return "Herramienta '$nombre' no reconocida.";
    }
}

// ── Lectura ──────────────────────────────────────────────────────────────────

function _hBuscarProductos(PDO $pdo, array $p): string {
    $t = '%' . ($p['termino'] ?? '') . '%';
    $stmt = $pdo->prepare("
        SELECT id, Sku, nombre_producto, lote, estado, fecha_vencimiento
        FROM productos
        WHERE nombre_producto LIKE :t OR CAST(Sku AS CHAR) LIKE :t2 OR lote LIKE :t3
        ORDER BY nombre_producto
        LIMIT 20
    ");
    $stmt->execute([':t' => $t, ':t2' => $t, ':t3' => $t]);
    $rows = $stmt->fetchAll();
    if (!$rows) return "No se encontraron productos con el término '{$p['termino']}'.";
    $lineas = ["Encontrados " . count($rows) . " producto(s):"];
    foreach ($rows as $r) {
        $lineas[] = "- ID:{$r['id']} SKU:{$r['Sku']} | {$r['nombre_producto']} | Lote:{$r['lote']} | Estado:{$r['estado']} | Vence:{$r['fecha_vencimiento']}";
    }
    return implode("\n", $lineas);
}

function _hDetalleProducto(PDO $pdo, array $p): string {
    $stmt = $pdo->prepare("SELECT * FROM productos WHERE id = :id");
    $stmt->execute([':id' => (int) ($p['id_producto'] ?? 0)]);
    $prod = $stmt->fetch();
    if (!$prod) return 'No existe un producto con ID ' . (int) ($p['id_producto'] ?? 0) . '.';

    $info = "Producto ID:{$prod['id']}\n"
        . "SKU: {$prod['Sku']}\n"
        . "Nombre: {$prod['nombre_producto']}\n"
        . "Lote: {$prod['lote']}\n"
        . "Estado: {$prod['estado']}\n"
        . "Fecha vencimiento: {$prod['fecha_vencimiento']}\n"
        . "Contenido neto: " . ($prod['cont_neto'] ?: 'N/A') . "\n"
        . "Creado: " . ($prod['fecha_creacion'] ?: 'N/A');

    // Ver dónde está ubicado un producto es justo lo que controla este permiso
    // en la pantalla de Productos; el chatbot no puede ser la puerta de atrás.
    if (!tienePermiso('productos_ver_posicion')) {
        return $info;
    }

    $stmt2 = $pdo->prepare("
        SELECT dp.id, p.ubicacion, dp.cantidad_cajas, dp.observaciones
        FROM detalle_posiciones dp
        INNER JOIN posiciones p ON p.id_posicion = dp.id_posicion
        WHERE dp.id_producto = :id
    ");
    $stmt2->execute([':id' => $prod['id']]);
    $ubics = $stmt2->fetchAll();
    if ($ubics) {
        $info .= "\n\nUbicaciones:";
        foreach ($ubics as $u) {
            $info .= "\n- Posición {$u['ubicacion']} (detalle ID:{$u['id']}, cajas:{$u['cantidad_cajas']})";
        }
    } else {
        $info .= "\n\nNo está ubicado en ninguna posición.";
    }
    return $info;
}

function _hConsultarPosicion(PDO $pdo, array $p): string {
    $stmt = $pdo->prepare("SELECT * FROM posiciones WHERE ubicacion LIKE :u LIMIT 10");
    $stmt->execute([':u' => '%' . ($p['ubicacion'] ?? '') . '%']);
    $posiciones = $stmt->fetchAll();
    if (!$posiciones) return "No se encontró la posición '{$p['ubicacion']}'.";

    $lineas = [];
    foreach ($posiciones as $pos) {
        $lineas[] = "Posición: {$pos['ubicacion']} | Estado: {$pos['estado']} | Pasillo: " . ($pos['pasillo'] ?: 'N/A');
        $stmt2 = $pdo->prepare("
            SELECT dp.id, dp.sku_producto, dp.lote, dp.cantidad_cajas, dp.fecha_vencimiento, dp.observaciones,
                   pr.nombre_producto
            FROM detalle_posiciones dp
            LEFT JOIN productos pr ON pr.id = dp.id_producto
            WHERE dp.id_posicion = :id
        ");
        $stmt2->execute([':id' => $pos['id_posicion']]);
        $detalles = $stmt2->fetchAll();
        if ($detalles) {
            foreach ($detalles as $d) {
                $lineas[] = "  · SKU:{$d['sku_producto']} {$d['nombre_producto']} | Lote:{$d['lote']} | Cajas:{$d['cantidad_cajas']} | Vence:{$d['fecha_vencimiento']} (detalle ID:{$d['id']})";
            }
        } else {
            $lineas[] = "  (vacía)";
        }
    }
    return implode("\n", $lineas);
}

// Antes esta herramienta solo sabía listar las posiciones LIBRES, y no había ninguna para las
// ocupadas — que es la pregunta más natural de todas ("¿qué posiciones están ocupadas?"). Sin una
// herramienta que respondiera eso, el modelo intentaba deducirlo llamando a consultar_posicion
// una y otra vez hasta agotar el límite de iteraciones, y el usuario recibía
// "Se alcanzó el límite de iteraciones. Intenta reformular tu pregunta."
//
// La ocupación se lee de detalle_posiciones (las estibas registradas) y no de posiciones.estado,
// porque ese campo también puede decir 'Bloqueado' o 'Activo' por otros motivos.
function _hListarPosiciones(PDO $pdo, array $p): string {
    $ocupadas = strtolower(trim((string) ($p['estado'] ?? 'libres'))) === 'ocupadas';
    $params = [];

    if ($ocupadas) {
        $sql = "SELECT pos.ubicacion, pos.pasillo,
                       GROUP_CONCAT(DISTINCT dp.sku_producto ORDER BY dp.sku_producto SEPARATOR ', ') AS skus,
                       COUNT(dp.id) AS estibas
                FROM posiciones pos
                INNER JOIN detalle_posiciones dp ON dp.id_posicion = pos.id_posicion";
    } else {
        $sql = "SELECT pos.ubicacion, pos.pasillo, NULL AS skus, 0 AS estibas
                FROM posiciones pos
                LEFT JOIN detalle_posiciones dp ON dp.id_posicion = pos.id_posicion
                WHERE dp.id IS NULL AND pos.estado <> 'Bloqueado'";
    }

    if (!empty($p['pasillo'])) {
        $sql .= ($ocupadas ? " WHERE" : " AND") . " pos.pasillo = :pasillo";
        $params[':pasillo'] = $p['pasillo'];
    }
    $sql .= $ocupadas ? " GROUP BY pos.id_posicion" : "";
    $sql .= " ORDER BY pos.ubicacion LIMIT 50";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $enPasillo = !empty($p['pasillo']) ? " en el pasillo {$p['pasillo']}" : '';
    if (!$rows) {
        return $ocupadas
            ? "No hay posiciones ocupadas{$enPasillo}."
            : "No hay posiciones disponibles{$enPasillo}.";
    }

    $lineas = [count($rows) . ($ocupadas ? " posición(es) ocupada(s):" : " posición(es) disponible(s):")];
    foreach ($rows as $r) {
        $pasillo = $r['pasillo'] !== null && $r['pasillo'] !== '' ? $r['pasillo'] : 'N/A';
        $lineas[] = $ocupadas
            ? "- {$r['ubicacion']} (pasillo: {$pasillo}) | SKU: {$r['skus']} | estibas: {$r['estibas']}"
            : "- {$r['ubicacion']} (pasillo: {$pasillo})";
    }
    return implode("\n", $lineas);
}

function _hProductosPorVencer(PDO $pdo, array $p): string {
    $dias = max(1, (int) ($p['dias'] ?? 30));
    $stmt = $pdo->prepare("
        SELECT id, Sku, nombre_producto, lote, estado, fecha_vencimiento,
               DATEDIFF(fecha_vencimiento, CURDATE()) AS dias_restantes
        FROM productos
        WHERE fecha_vencimiento IS NOT NULL
          AND fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :dias DAY)
        ORDER BY fecha_vencimiento ASC
        LIMIT 30
    ");
    $stmt->execute([':dias' => $dias]);
    $rows = $stmt->fetchAll();
    if (!$rows) return "No hay productos que venzan en los próximos $dias días.";
    $lineas = [count($rows) . " producto(s) por vencer en los próximos $dias días:"];
    foreach ($rows as $r) {
        $lineas[] = "- ID:{$r['id']} SKU:{$r['Sku']} {$r['nombre_producto']} | Lote:{$r['lote']} | Vence:{$r['fecha_vencimiento']} ({$r['dias_restantes']} días)";
    }
    return implode("\n", $lineas);
}

function _hConsultarVehiculos(PDO $pdo): string {
    try {
        $stmt = $pdo->prepare("SELECT id_vehiculo, placa, tipo, capacidad_kg, activo
                               FROM despacho_vehiculos WHERE 1=1" . sqlTipoDespacho('', 'tipo_d') . "
                               ORDER BY activo DESC, tipo");
        $stmt->execute(paramsTipoDespacho('tipo_d'));
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla de vehículos no existe. El módulo de despacho no está configurado.";
    }
    if (!$rows) return "No hay vehículos registrados.";
    $lineas = [count($rows) . " vehículo(s):"];
    foreach ($rows as $r) {
        $estado = $r['activo'] ? 'Activo' : 'Inactivo';
        $placa  = $r['placa'] ?: '(sin placa)';
        $lineas[] = "- ID:{$r['id_vehiculo']} {$r['tipo']} | Placa:{$placa} | Capacidad:{$r['capacidad_kg']} kg | {$estado}";
    }
    return implode("\n", $lineas);
}

function _hConsultarPedidosCorte(PDO $pdo, array $p): string {
    try {
        // El WHERE arranca en 1=1 para poder ir sumando condiciones con AND sin preguntarse si ya
        // hay alguna. Los cuatro LIKE van entre paréntesis: si no, el AND del tipo de despacho
        // se ataría solo al último OR y el recorte no filtraría nada.
        $sql = "SELECT id_corte, solicitante, razon_social, material, texto_breve, cantidad, valor_neto, referencia, tipo_despacho
                FROM despacho_corte WHERE 1=1";
        $params = paramsTipoDespacho('tipo');
        $sql .= sqlTipoDespacho('', 'tipo');
        if (!empty($p['filtro'])) {
            $sql .= " AND (solicitante LIKE :f OR razon_social LIKE :f2 OR material LIKE :f3 OR referencia LIKE :f4)";
            $f = '%' . $p['filtro'] . '%';
            $params += [':f' => $f, ':f2' => $f, ':f3' => $f, ':f4' => $f];
        }
        $sql .= " ORDER BY id_corte DESC LIMIT 25";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla de corte no existe. El módulo de despacho no está configurado.";
    }
    if (!$rows) return "No hay pedidos en el corte" . (!empty($p['filtro']) ? " con el filtro '{$p['filtro']}'" : "") . ".";
    $lineas = [count($rows) . " línea(s) en corte:"];
    foreach ($rows as $r) {
        $lineas[] = "- ID:{$r['id_corte']} | {$r['razon_social']} | Material:{$r['material']} {$r['texto_breve']} | Cant:{$r['cantidad']} | \${$r['valor_neto']} | Ref:{$r['referencia']} | Tipo:{$r['tipo_despacho']}";
    }
    return implode("\n", $lineas);
}

function _hEstadisticasSistema(PDO $pdo): string {
    // Esta herramienta no exige un permiso propio porque resume varios módulos:
    // se arma solo con las cifras de los módulos que el rol sí puede ver.
    $stats = [];

    if (tienePermiso('modulo_productos')) {
        $stats[] = "Productos: " . $pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
        $vencer30 = $pdo->query("SELECT COUNT(*) FROM productos WHERE fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetchColumn();
        $stats[] = "Productos por vencer (30 días): $vencer30";
    }

    if (tienePermiso('modulo_posiciones')) {
        $total = $pdo->query("SELECT COUNT(*) FROM posiciones")->fetchColumn();
        $ocupadas = $pdo->query("SELECT COUNT(DISTINCT dp.id_posicion) FROM detalle_posiciones dp")->fetchColumn();
        $disponibles = $pdo->query("SELECT COUNT(*) FROM posiciones WHERE estado = 'Disponible'")->fetchColumn();
        $stats[] = "Posiciones: $total total | $ocupadas ocupadas | $disponibles disponibles";
    }

    try {
        // Las dos cifras de despacho también se recortan por el tipo del usuario: un total que
        // incluya la otra operación ya es información que esa persona no debería tener.
        if (tienePermiso('modulo_despacho_corte')) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM despacho_corte c WHERE 1=1" . sqlTipoDespacho('c', 'tipo'));
            $stmt->execute(paramsTipoDespacho('tipo'));
            $stats[] = "Líneas en corte: " . $stmt->fetchColumn();
        }
        if (tienePermiso('modulo_despacho_programacion')) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM despacho_vehiculos v WHERE v.activo = 1" . sqlTipoDespacho('v', 'tipo'));
            $stmt->execute(paramsTipoDespacho('tipo'));
            $stats[] = "Vehículos activos: " . $stmt->fetchColumn();
        }
    } catch (PDOException $e) {}

    if (tienePermiso('modulo_usuarios')) {
        $stats[] = "Usuarios: " . $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
    }

    if (!$stats) return "El rol del usuario no tiene acceso a ninguna estadística del sistema.";

    return implode("\n", $stats);
}

function _hConsultarUsuarios(PDO $pdo): string {
    $rows = $pdo->query("
        SELECT u.id_usuario, u.nombre_usuario, u.nombreCompleto, u.estado, r.nombre_rol
        FROM usuarios u
        LEFT JOIN roles r ON r.id_rol = u.id_rol
        ORDER BY u.nombre_usuario
        LIMIT 50
    ")->fetchAll();
    if (!$rows) return "No hay usuarios registrados.";
    $lineas = [count($rows) . " usuario(s):"];
    foreach ($rows as $r) {
        $lineas[] = "- ID:{$r['id_usuario']} {$r['nombreCompleto']} ({$r['nombre_usuario']}) | Rol:{$r['nombre_rol']} | {$r['estado']}";
    }
    return implode("\n", $lineas);
}

// ── Escritura ────────────────────────────────────────────────────────────────

function _hCrearProducto(PDO $pdo, array $p): string {
    $sku   = (int) ($p['sku'] ?? 0);
    $nombre = trim($p['nombre'] ?? '');
    $lote   = trim($p['lote'] ?? '');
    $fecha  = trim($p['fecha_vencimiento'] ?? '');
    $estado = trim($p['estado'] ?? 'Disponible');
    $cont   = trim($p['cont_neto'] ?? '');

    if (!$sku || !$nombre || !$lote) return "Faltan datos obligatorios (sku, nombre, lote).";

    // Se delega en crearProducto() del módulo en vez de armar el INSERT acá.
    //
    // El INSERT propio que había antes omitía la columna `origen`, que es justamente lo que marca
    // que un producto se dio de alta a mano y lo que hace que aparezca en la bandeja "Productos
    // Nuevos" del Notificador (ver model_notificaciones.php: filtra por
    // origen = 'administrar_productos'). O sea que un producto creado por el bot quedaba fuera de
    // esa bandeja, sin que nada avisara. Misma lección que ya había dejado
    // agregar_producto_posicion: las herramientas de escritura pasan por el modelo del módulo.
    require_once __DIR__ . '/../productos/model_productos.php';
    $exito = crearProducto($pdo, $sku, $nombre, $lote, $fecha ?: null, $estado, $cont ?: null);

    if (!$exito) {
        return "ERROR: no se pudo crear el producto. NO le digas al usuario que quedó creado; "
             . "avisale que la operación falló y que revise los datos.";
    }

    $id = $pdo->lastInsertId();
    return "Producto creado exitosamente. ID: $id | SKU: $sku | Nombre: $nombre | Lote: $lote | Estado: $estado";
}

function _hEditarProducto(PDO $pdo, array $p): string {
    $id = (int) ($p['id_producto'] ?? 0);
    if (!$id) return "Se requiere el ID del producto.";

    $actual = $pdo->prepare("SELECT * FROM productos WHERE id = :id");
    $actual->execute([':id' => $id]);
    $prod = $actual->fetch();
    if (!$prod) return "No existe un producto con ID $id.";

    $campos = [];
    $valores = [':id' => $id];
    foreach (['nombre' => 'nombre_producto', 'lote' => 'lote', 'fecha_vencimiento' => 'fecha_vencimiento', 'estado' => 'estado', 'cont_neto' => 'cont_neto'] as $param => $col) {
        if (isset($p[$param]) && trim((string) $p[$param]) !== '') {
            $campos[] = "$col = :$param";
            $valores[":$param"] = trim($p[$param]);
        }
    }
    if (!$campos) return "No se indicaron campos para modificar.";

    $sql = "UPDATE productos SET " . implode(', ', $campos) . " WHERE id = :id";
    $pdo->prepare($sql)->execute($valores);
    return "Producto ID:$id actualizado. Campos modificados: " . implode(', ', array_keys(array_diff_key($valores, [':id' => 1])));
}

/**
 * Resuelve una ubicación a UNA posición. `ubicacion` no es única por sí sola
 * (la misma existe bajo distintos pasillo/sección), así que si hay varias
 * candidatas se devuelve la lista para que el usuario elija en vez de escribir
 * a ciegas en la primera.
 */
function _chatbotResolverPosicion(PDO $pdo, string $ubicacion, ?string $pasillo, ?string $seccion): array {
    $sql = "SELECT id_posicion, ubicacion, pasillo, seccion_fisica FROM posiciones WHERE ubicacion = :u";
    $params = [':u' => $ubicacion];
    if ($pasillo !== null && $pasillo !== '') {
        $sql .= " AND pasillo = :p";
        $params[':p'] = $pasillo;
    }
    if ($seccion !== null && $seccion !== '') {
        $sql .= " AND seccion_fisica = :s";
        $params[':s'] = $seccion;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function _hAgregarProductoPosicion(PDO $pdo, array $p): string {
    $ubicacion = trim($p['ubicacion'] ?? '');
    $sku       = trim((string) ($p['sku'] ?? ''));
    if (!$ubicacion || !$sku) return "Se requiere ubicación y SKU.";

    $candidatas = _chatbotResolverPosicion($pdo, $ubicacion, $p['pasillo'] ?? null, $p['seccion'] ?? null);
    if (!$candidatas) return "No existe la posición '$ubicacion'.";
    if (count($candidatas) > 1) {
        $op = [];
        foreach ($candidatas as $c) {
            $op[] = "pasillo {$c['pasillo']} / sección {$c['seccion_fisica']}";
        }
        return "Hay " . count($candidatas) . " posiciones con la ubicación '$ubicacion': "
            . implode('; ', $op)
            . ". Pregúntale al usuario cuál es y vuelve a llamar indicando pasillo y seccion. NO elijas por tu cuenta.";
    }
    $posicion = $candidatas[0];

    $cat = $pdo->prepare("SELECT sku, nombre_producto, cont_neto FROM catalogo_sku WHERE sku = :s");
    $cat->execute([':s' => $sku]);
    $catalogo = $cat->fetch();
    if (!$catalogo) return "El SKU '$sku' no existe en el catálogo.";

    $lote  = $p['lote'] ?? null;
    $fecha = $p['fecha_vencimiento'] ?? null;

    // Se delega en el modelo de Posiciones en vez de hacer el INSERT a mano: él crea o reutiliza la
    // fila de `productos` (sin ella la estiba no aparece en Administrar Productos ni en la grilla),
    // marca estiba_completa y llama a sincronizarEstado(). Replicarlo acá ya se salió de sincronía una vez.
    require_once __DIR__ . '/../posiciones/model_posiciones.php';
    $modelo = new PosicionModel();

    // Misma regla que la pantalla: una estiba solo se ubica si ese producto exacto
    // está registrado en el conciliador, y tantas veces como registros tenga.
    // Mismos dos motivos que distingue la pantalla: no registrado vs. cupo agotado.
    $cupo = $modelo->cupoConciliador($sku, $lote, $fecha);
    $detalleProducto = "SKU $sku (lote " . ($lote ?: 'sin lote') . ", vence " . ($fecha ?: 'sin fecha') . ")";
    if ($cupo['cupo'] === 0) {
        return "NO SE AGREGÓ. El $detalleProducto no está registrado en el Formato Conciliador, "
            . "y una estiba solo se puede ubicar si está registrada ahí. Dile al usuario que lo registre primero.";
    }
    if ($cupo['disponibles'] <= 0) {
        return "NO SE AGREGÓ. Se agotó el cupo del conciliador para el $detalleProducto: "
            . "{$cupo['cupo']} registro(s) en el conciliador y {$cupo['usadas']} estiba(s) ya colocadas. "
            . "Dile al usuario que registre otra entrada en el conciliador si necesita ubicar otra estiba.";
    }

    $ok = $modelo->agregarProductos(
        $posicion['id_posicion'],
        $sku,
        $catalogo['nombre_producto'],
        $catalogo['cont_neto'],
        $p['cantidad_cajas'] ?? 0,
        1,                      // estiba completa, igual que el alta desde la pantalla
        $fecha,
        $p['observaciones'] ?? '',
        $lote,
        $_SESSION['usuario_id'] ?? null
    );

    if (!$ok) {
        return "ERROR: no se pudo guardar la estiba (la base de datos rechazó la operación). NO le digas al usuario que se agregó; avísale que falló y que lo intente desde Administrar Posiciones.";
    }

    return "Estiba agregada correctamente: SKU $sku ({$catalogo['nombre_producto']}) en la posición {$posicion['ubicacion']}"
        . " (pasillo {$posicion['pasillo']}, sección {$posicion['seccion_fisica']}), lote " . ($lote ?: 'sin lote') . ".";
}

function _hRetirarProductoPosicion(PDO $pdo, array $p): string {
    $id = (int) ($p['id_detalle'] ?? 0);
    if (!$id) return "Se requiere el ID del detalle a retirar.";

    $stmt = $pdo->prepare("
        SELECT dp.id, dp.sku_producto, p.ubicacion, p.id_posicion
        FROM detalle_posiciones dp
        INNER JOIN posiciones p ON p.id_posicion = dp.id_posicion
        WHERE dp.id = :id
    ");
    $stmt->execute([':id' => $id]);
    $det = $stmt->fetch();
    if (!$det) return "No existe el detalle ID:$id.";

    // Se borra a través del modelo para que refresque `posiciones.estado`, que es
    // espejo de la ocupación. Antes se escribía 'Disponible' a mano acá, lo que
    // además pisaba estados como Bloqueado o En Control De Calidad.
    require_once __DIR__ . '/../posiciones/model_posiciones.php';
    $ok = (new PosicionModel())->eliminarDetallePorId($id);

    if (!$ok) {
        return "ERROR: no se pudo retirar la estiba. NO le digas al usuario que se retiró; avísale que falló.";
    }

    return "Estiba retirada correctamente: SKU {$det['sku_producto']} de la posición {$det['ubicacion']}.";
}

// ── Nuevas herramientas de lectura ──────────────────────────────────────────

function _hBuscarClientesDespacho(PDO $pdo, array $p): string {
    try {
        $t = '%' . ($p['termino'] ?? '') . '%';
        // Los cinco LIKE van entre paréntesis para que el AND del tipo de despacho recorte el
        // conjunto entero y no solo la última condición del OR.
        $stmt = $pdo->prepare("
            SELECT deudor, nombre1, nombre2, calle, poblacion, distrito, telefono, denominacion
            FROM despacho_clientes
            WHERE (nombre1 LIKE :t OR nombre2 LIKE :t2 OR deudor LIKE :t3 OR calle LIKE :t4 OR poblacion LIKE :t5)
            " . sqlTipoDespacho('', 'tipo') . "
            ORDER BY nombre1
            LIMIT 20
        ");
        $stmt->execute([':t' => $t, ':t2' => $t, ':t3' => $t, ':t4' => $t, ':t5' => $t]
            + paramsTipoDespacho('tipo'));
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla de clientes de despacho no está disponible.";
    }
    if (!$rows) return "No se encontraron clientes con '{$p['termino']}'.";
    $lineas = [count($rows) . " cliente(s) encontrado(s):"];
    foreach ($rows as $r) {
        $nombre = trim($r['nombre1'] . ' ' . ($r['nombre2'] ?: ''));
        $lineas[] = "- Deudor:{$r['deudor']} | {$nombre} | {$r['calle']}, {$r['poblacion']} | Zona:{$r['denominacion']} | Tel:{$r['telefono']}";
    }
    return implode("\n", $lineas);
}

function _hConsultarProgramacion(PDO $pdo, array $p): string {
    try {
        $sql = "
            SELECT dp.id_programacion, dp.referencia, dp.parte, dp.placa, dp.zona_destino,
                   dp.dia_proyectado, dp.cita, dp.consecutivo, dp.despachado, dp.tipo_despacho,
                   dv.tipo AS tipo_vehiculo
            FROM despacho_programacion dp
            LEFT JOIN despacho_vehiculos dv ON dv.id_vehiculo = dp.id_vehiculo
        ";
        $conds = [];
        $params = paramsTipoDespacho('tipo');
        // Acá las condiciones se unen con implode(' AND '), así que en vez de sqlTipoDespacho()
        // —que ya trae su propio " AND " adelante— se arma la condición suelta.
        if (tipoDespachoActual() !== null) {
            $conds[] = "dp.tipo_despacho = :tipo";
        }

        $soloPendientes = $p['solo_pendientes'] ?? true;
        if ($soloPendientes) {
            $conds[] = "(dp.despachado = 0 OR dp.despachado IS NULL)";
        }
        if (!empty($p['filtro'])) {
            $f = '%' . $p['filtro'] . '%';
            $conds[] = "(dp.placa LIKE :f OR dp.referencia LIKE :f2 OR dp.zona_destino LIKE :f3)";
            $params[':f'] = $f;
            $params[':f2'] = $f;
            $params[':f3'] = $f;
        }
        if ($conds) $sql .= " WHERE " . implode(' AND ', $conds);
        $sql .= " ORDER BY dp.consecutivo ASC, dp.id_programacion DESC LIMIT 30";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla de programación no está disponible.";
    }
    if (!$rows) return "No hay registros de programación" . ($soloPendientes ? " pendientes" : "") . ".";
    $lineas = [count($rows) . " registro(s) de programación:"];
    foreach ($rows as $r) {
        $estado = $r['despachado'] ? 'Despachado' : 'Pendiente';
        $lineas[] = "- #" . ($r['consecutivo'] ?: '—') . " | Ref:{$r['referencia']} | Parte:{$r['parte']} | Placa:{$r['placa']} | Zona:{$r['zona_destino']} | Día:{$r['dia_proyectado']} | Cita:{$r['cita']} | {$r['tipo_vehiculo']} | {$estado} | Tipo:{$r['tipo_despacho']}";
    }
    return implode("\n", $lineas);
}

function _hConsultarPicking(PDO $pdo, array $p): string {
    try {
        $id = (int) ($p['id_vehiculo'] ?? 0);
        if (!$id) return "Se requiere el ID del vehículo.";

        // El vehículo también se recorta por tipo: si no, preguntar por un ID de la otra flota
        // devolvería su placa aunque después la lista de picking saliera vacía.
        $veh = $pdo->prepare("SELECT placa, tipo FROM despacho_vehiculos
                              WHERE id_vehiculo = :id" . sqlTipoDespacho('', 'tipo_veh'));
        $veh->execute([':id' => $id] + paramsTipoDespacho('tipo_veh'));
        $vehiculo = $veh->fetch();
        if (!$vehiculo) return "No existe el vehículo ID:$id.";

        $stmt = $pdo->prepare("
            SELECT dp.referencia, dp.parte, dp.zona_destino, dp.placa,
                   dc.material, dc.texto_breve, dc.cantidad, dc.razon_social
            FROM despacho_programacion dp
            INNER JOIN despacho_corte dc ON dc.referencia = dp.referencia AND dc.parte = dp.parte
            WHERE dp.id_vehiculo = :id AND (dp.despachado = 0 OR dp.despachado IS NULL)
            " . sqlTipoDespacho('dp', 'tipo') . "
            ORDER BY dp.consecutivo
        ");
        $stmt->execute([':id' => $id] + paramsTipoDespacho('tipo'));
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "Error al consultar picking: las tablas de despacho no están disponibles.";
    }
    if (!$rows) return "No hay picking pendiente para el vehículo {$vehiculo['placa']} ({$vehiculo['tipo']}).";
    $lineas = ["Picking para vehículo {$vehiculo['placa']} ({$vehiculo['tipo']}) — " . count($rows) . " línea(s):"];
    foreach ($rows as $r) {
        $lineas[] = "- Ref:{$r['referencia']} Parte:{$r['parte']} | {$r['texto_breve']} | Cant:{$r['cantidad']} | Cliente:{$r['razon_social']} | Zona:{$r['zona_destino']}";
    }
    return implode("\n", $lineas);
}

function _hResumenDespacho(PDO $pdo): string {
    try {
        // Cada conteo se recorta por el tipo de despacho del usuario. Un atajo cómodo para
        // repetir el mismo patrón en las seis consultas de abajo.
        $contar = function ($tabla, $alias, $extra = '') use ($pdo) {
            $sql = "SELECT COUNT(*) FROM {$tabla} {$alias} WHERE 1=1 {$extra}"
                 . sqlTipoDespacho($alias, 'tipo');
            $stmt = $pdo->prepare($sql);
            $stmt->execute(paramsTipoDespacho('tipo'));
            return $stmt->fetchColumn();
        };

        $stats = [];
        $stats[] = "Líneas en corte: " . $contar('despacho_corte', 'c');

        $totalProg   = $contar('despacho_programacion', 'dp');
        $pendientes  = $contar('despacho_programacion', 'dp', 'AND (dp.despachado = 0 OR dp.despachado IS NULL)');
        $despachados = $contar('despacho_programacion', 'dp', 'AND dp.despachado = 1');
        $stats[] = "Programados: $totalProg total | $pendientes pendientes | $despachados despachados";

        $vehActivos = $contar('despacho_vehiculos', 'v', 'AND v.activo = 1');
        $stats[] = "Vehículos activos: $vehActivos";

        // El desglose Locales/Nacionales solo tiene sentido para quien ve las dos operaciones
        // (Administrador). A un usuario de Despacho se le estaría mostrando justo el número
        // del otro tipo, que es lo que la separación viene a esconder.
        if (tipoDespachoActual() === null) {
            try {
                $locales = $pdo->query("SELECT COUNT(*) FROM despacho_programacion WHERE tipo_despacho = 'Locales' AND (despachado = 0 OR despachado IS NULL)")->fetchColumn();
                $nacionales = $pdo->query("SELECT COUNT(*) FROM despacho_programacion WHERE tipo_despacho = 'Nacionales' AND (despachado = 0 OR despachado IS NULL)")->fetchColumn();
                $stats[] = "Pendientes por tipo: Locales=$locales | Nacionales=$nacionales";
            } catch (PDOException $e) {}
        }

        return implode("\n", $stats);
    } catch (PDOException $e) {
        return "Las tablas de despacho no están disponibles.";
    }
}

function _hBuscarCatalogoSku(PDO $pdo, array $p): string {
    $t = '%' . ($p['termino'] ?? '') . '%';
    try {
        $stmt = $pdo->prepare("
            SELECT sku, nombre_producto, cont_neto, negocio, marca,
                   unidades_por_caja, cajas_por_estiba, unidades_por_estiba,
                   largo_cm, ancho_cm, alto_cm, peso_bruto_kg, ean13
            FROM catalogo_sku
            WHERE sku LIKE :t OR nombre_producto LIKE :t2 OR marca LIKE :t3 OR negocio LIKE :t4
            ORDER BY nombre_producto
            LIMIT 20
        ");
        $stmt->execute([':t' => $t, ':t2' => $t, ':t3' => $t, ':t4' => $t]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla de catálogo SKU no está disponible.";
    }
    if (!$rows) return "No se encontró nada en el catálogo con '{$p['termino']}'.";
    $lineas = [count($rows) . " resultado(s) del catálogo:"];
    foreach ($rows as $r) {
        $dims = ($r['largo_cm'] && $r['ancho_cm'] && $r['alto_cm']) ? "{$r['largo_cm']}x{$r['ancho_cm']}x{$r['alto_cm']}cm" : 'N/A';
        $lineas[] = "- SKU:{$r['sku']} | {$r['nombre_producto']} | Marca:{$r['marca']} | Negocio:{$r['negocio']} | Cont:{$r['cont_neto']} | Und/Caja:{$r['unidades_por_caja']} | Cajas/Estiba:{$r['cajas_por_estiba']} | Dims:{$dims} | Peso:{$r['peso_bruto_kg']}kg | EAN13:{$r['ean13']}";
    }
    return implode("\n", $lineas);
}

// Esta herramienta NUNCA devolvió un movimiento, y lo hacía en silencio.
//
// Buscaba el producto con `productos WHERE id = :id` y después los movimientos con
// `movimientos WHERE id_producto = :id`, usando el MISMO número para las dos cosas. Pero
// `movimientos.id_producto` no guarda el id de la fila de productos: guarda el SKU (así lo
// hace todo el módulo — ver model_kardex.php y las notas de model_posiciones.php). O sea que
// las dos consultas se contradecían: con un id encontraba el producto y cero movimientos; con
// un SKU respondía "No existe el producto". Nunca las dos bien.
//
// Ahora se apoya en obtenerKardexPorSku(), que es exactamente lo que consulta la pantalla del
// Kardex. Además de quedar bien, así el bot y la pantalla no se pueden separar: cualquier
// cambio en cómo se lee el Kardex los alcanza a los dos.
function _hConsultarMovimientos(PDO $pdo, array $p): string {
    $sku = trim((string) ($p['sku'] ?? ''));
    if ($sku === '') return "Se requiere el SKU del producto.";

    require_once __DIR__ . '/../productos/model_kardex.php';
    try {
        $kardex = obtenerKardexPorSku($pdo, $sku);
    } catch (PDOException $e) {
        return "La tabla de movimientos no está disponible.";
    }

    $nombre = $kardex['nombre_producto'] ?: 'SKU sin nombre en el catálogo';
    if (!$kardex['movimientos']) {
        return "No hay movimientos registrados para {$nombre} (SKU:{$sku}).";
    }

    $movimientos = array_slice($kardex['movimientos'], 0, 30);
    $lineas = ["Movimientos de {$nombre} (SKU:{$sku}) — " . count($kardex['movimientos'])
             . " registro(s), saldo actual {$kardex['saldo_actual']}:"];
    foreach ($movimientos as $r) {
        $lineas[] = "- {$r['fecha_movimiento']} | {$r['tipo_movimiento']} | Cant:{$r['cantidad']}"
                  . " | Saldo:{$r['saldo_acumulado']} | Pos:{$r['ubicacion']}"
                  . " | Por:{$r['nombreCompleto']} | Obs:{$r['observaciones']}";
    }
    return implode("\n", $lineas);
}

function _hConsultarConciliador(PDO $pdo, array $p): string {
    try {
        $sql = "SELECT id, fecha, sku, descripcion, lote, fecha_vencimiento, cajas, saldos, cantidad, responsable, turno, novedades, estado FROM formato_conciliador";
        $params = [];
        if (!empty($p['filtro'])) {
            $f = '%' . $p['filtro'] . '%';
            $sql .= " WHERE sku LIKE :f OR descripcion LIKE :f2 OR lote LIKE :f3 OR responsable LIKE :f4";
            $params = [':f' => $f, ':f2' => $f, ':f3' => $f, ':f4' => $f];
        }
        $sql .= " ORDER BY id DESC LIMIT 20";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla del formato conciliador no está disponible.";
    }
    if (!$rows) return "No se encontraron registros en el conciliador" . (!empty($p['filtro']) ? " con '{$p['filtro']}'" : "") . ".";
    $lineas = [count($rows) . " registro(s) del conciliador:"];
    foreach ($rows as $r) {
        $lineas[] = "- ID:{$r['id']} | {$r['fecha']} | SKU:{$r['sku']} | {$r['descripcion']} | Lote:{$r['lote']} | Vence:{$r['fecha_vencimiento']} | Cajas:{$r['cajas']} | Saldos:{$r['saldos']} | Cantidad:{$r['cantidad']} | Resp:{$r['responsable']} | Turno:{$r['turno']} | Estado:{$r['estado']}";
    }
    return implode("\n", $lineas);
}

function _hConsultarNotificaciones(PDO $pdo): string {
    $idUsuario = $_SESSION['usuario_id'] ?? 0;
    if (!$idUsuario) return "No se pudo identificar al usuario actual.";

    try {
        $stmt = $pdo->prepare("
            SELECT n.id, n.mensaje, n.fecha, n.tipo_notificacion,
                   ue.nombreCompleto AS emisor,
                   p.nombre_producto
            FROM notificaciones n
            LEFT JOIN usuarios ue ON ue.id_usuario = n.id_usuario_emisor
            LEFT JOIN productos p ON p.id = n.id_producto
            WHERE n.id_usuario_receptor = :id AND n.leido = 0
            ORDER BY n.fecha DESC
            LIMIT 20
        ");
        $stmt->execute([':id' => $idUsuario]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "La tabla de notificaciones no está disponible.";
    }
    if (!$rows) return "No tienes notificaciones pendientes.";
    $lineas = [count($rows) . " notificación(es) sin leer:"];
    foreach ($rows as $r) {
        $lineas[] = "- [{$r['fecha']}] {$r['tipo_notificacion']}: {$r['mensaje']} (de: {$r['emisor']})";
    }
    return implode("\n", $lineas);
}

// Esta herramienta decía consultar "las últimas acciones de los usuarios en el sistema" y su
// permiso es el de Trazabilidad, pero leía la tabla `movimientos` — que son los movimientos de
// ESTIBAS (Ingreso/Salida/Reubicación), 36 filas en total. La actividad de los usuarios vive en
// `historial_actividades` (más de 10.000 filas), que es lo que leen Trazabilidad y Rendimiento.
//
// El resultado fue una respuesta rotundamente falsa: preguntado por las acciones de un usuario
// con 207 registros, el bot recibió los últimos 15 movimientos de estibas —ninguno suyo— y
// contestó que "no registra ninguna acción... 0%". Peor que un error: un dato inventado con
// aplomo. Tampoco tenía forma de filtrar por usuario, que es justo lo que se le suele preguntar.
function _hConsultarActividadReciente(PDO $pdo, array $p): string {
    $limite  = max(1, min(50, (int) ($p['limite'] ?? 15)));
    $usuario = trim((string) ($p['usuario'] ?? ''));

    $where = '';
    $params = [];
    if ($usuario !== '') {
        $where = " WHERE (u.nombreCompleto LIKE :u1 OR u.nombre_usuario LIKE :u2)";
        $params = [':u1' => '%' . $usuario . '%', ':u2' => '%' . $usuario . '%'];
    }

    try {
        // Con un usuario concreto se devuelve además el resumen (total, primera y última), que
        // es lo que se pregunta de verdad: "desde cuándo trabaja", "cuál fue su última acción".
        $resumen = null;
        if ($usuario !== '') {
            $stmtR = $pdo->prepare(
                "SELECT COUNT(*) AS total, MIN(ha.fecha_hora) AS primera, MAX(ha.fecha_hora) AS ultima,
                        COALESCE(u.nombreCompleto, u.nombre_usuario) AS nombre
                 FROM historial_actividades ha
                 JOIN usuarios u ON u.id_usuario = ha.id_usuario" . $where
                 . " GROUP BY u.id_usuario ORDER BY total DESC LIMIT 1"
            );
            $stmtR->execute($params);
            $resumen = $stmtR->fetch();
        }

        $stmt = $pdo->prepare("
            SELECT ha.fecha_hora, ha.modulo, ha.accion, ha.detalle,
                   COALESCE(u.nombreCompleto, u.nombre_usuario, 'Usuario eliminado') AS nombre_usuario
            FROM historial_actividades ha
            LEFT JOIN usuarios u ON u.id_usuario = ha.id_usuario
            {$where}
            ORDER BY ha.fecha_hora DESC
            LIMIT :lim
        ");
        foreach ($params as $clave => $valor) { $stmt->bindValue($clave, $valor); }
        $stmt->bindValue(':lim', $limite, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return "No se pudo consultar la actividad reciente.";
    }

    if (!$rows) {
        return $usuario !== ''
            ? "No hay ninguna acción registrada de un usuario que coincida con '{$usuario}'. "
            . "Comprobá el nombre antes de afirmar que no hizo nada: puede estar mal escrito."
            : "No hay actividad reciente registrada.";
    }

    $lineas = [];
    if ($resumen) {
        $lineas[] = "{$resumen['nombre']}: {$resumen['total']} acción(es) en total, "
                  . "desde {$resumen['primera']} hasta {$resumen['ultima']}.";
    }
    $lineas[] = "Últimas " . count($rows) . " acciones" . ($usuario !== '' ? " de '{$usuario}'" : '') . ":";
    foreach ($rows as $r) {
        $lineas[] = "- {$r['fecha_hora']} | {$r['nombre_usuario']} | {$r['modulo']} | {$r['accion']}"
                  . ($r['detalle'] ? " | {$r['detalle']}" : '');
    }
    return implode("\n", $lineas);
}

function _hProductosPorEstado(PDO $pdo, array $p): string {
    $estado = trim($p['estado'] ?? '');
    if (!$estado) return "Se requiere un estado (Disponible, Cuarentena, Bloqueado, Averiado, etc.).";

    $stmt = $pdo->prepare("
        SELECT id, Sku, nombre_producto, lote, estado, fecha_vencimiento
        FROM productos
        WHERE estado LIKE :e
        ORDER BY nombre_producto
        LIMIT 30
    ");
    $stmt->execute([':e' => '%' . $estado . '%']);
    $rows = $stmt->fetchAll();
    if (!$rows) return "No hay productos con estado '$estado'.";
    $lineas = [count($rows) . " producto(s) con estado '$estado':"];
    foreach ($rows as $r) {
        $lineas[] = "- ID:{$r['id']} SKU:{$r['Sku']} | {$r['nombre_producto']} | Lote:{$r['lote']} | Vence:{$r['fecha_vencimiento']}";
    }
    return implode("\n", $lineas);
}
