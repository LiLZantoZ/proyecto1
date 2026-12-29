<?php
// modules/despacho/helper_exportar_excel_macros.php
//
// Datos de Despacho para los libros de Excel con macros (excel_despacho/Despacho_Nacionales.xlsm y
// Despacho_Locales.xlsm). El libro trae un botón "Importar datos del software" que lee el archivo
// que arma esto y llena sus hojas de datos.
//
// Cada hoja del archivo se llama IGUAL que la hoja del libro que alimenta y trae sus columnas en el
// MISMO orden, así el importador del libro no tiene que adivinar nada. Si se agrega o mueve una
// columna acá, hay que moverla también en excel_despacho/vba/modImportar.bas.
//
// Todo se recorta por UN tipo de despacho (cada libro es de uno solo), aunque quien exporta vea
// los dos: un Administrador elige cuál bajar.
//
// Los valores salen tal como están en la base: fechas AAAA-MM-DD, horas HH:MM:SS y números con
// punto decimal. El libro los convierte al importar (ver modImportar.bas).

// Versión del formato del archivo. El libro la revisa: si algún día cambian las columnas, sube.
const EXCEL_MACROS_VERSION_FORMATO = '1';

// Quita los ceros sobrantes de un DECIMAL de MySQL ("12.500" -> "12.5", "480.000" -> "480"), para
// que el número se lea igual en cualquier configuración regional de Excel.
function numeroParaExcelMacros($valor) {
    if ($valor === null || $valor === '') { return ''; }
    $texto = (string) $valor;
    if (strpos($texto, '.') !== false) {
        $texto = rtrim(rtrim($texto, '0'), '.');
    }
    return $texto === '-0' ? '0' : $texto;
}

function filasConsultaExcelMacros(PDO $pdo, $sql, array $params, array $columnasNumericas = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $filas = [];
    while ($fila = $stmt->fetch(PDO::FETCH_NUM)) {
        foreach ($fila as $i => $valor) {
            if (in_array($i, $columnasNumericas, true)) {
                $fila[$i] = numeroParaExcelMacros($valor);
            } elseif ($valor === null) {
                $fila[$i] = '';
            }
        }
        $filas[] = $fila;
    }
    return $filas;
}

// Devuelve las hojas listas para escribirXlsxEnArchivo() (config/helper_xlsx.php).
function hojasDespachoParaExcelMacros(PDO $pdo, $tipo) {
    if (!in_array($tipo, ['Nacionales', 'Locales'], true)) {
        throw new InvalidArgumentException('El tipo de despacho tiene que ser Nacionales o Locales.');
    }
    $t = [':tipo' => $tipo];
    $titulo = function ($que) use ($tipo) { return "Despacho {$tipo} · {$que}"; };
    $hojas = [];

    // ---- MAESTRA PRODUCTOS (catalogo_sku: es la misma para los dos tipos) ----
    $maestra = filasConsultaExcelMacros($pdo,
        "SELECT sku, nombre_producto, ean13, unidades_por_caja, cajas_por_estiba, peso_bruto_kg, peso_neto_g
         FROM catalogo_sku ORDER BY sku", [], [3, 4, 5, 6]);
    $hojas[] = ['nombreHoja' => 'MAESTRA PRODUCTOS', 'titulo' => $titulo('Maestra de productos'),
        'encabezados' => ['Material (SKU)', 'Texto breve', 'EAN13', 'Unidades por caja', 'Cajas por estiba',
                          'Peso bruto caja (kg)', 'Peso neto unidad (g)'],
        'filas' => $maestra];

    // ---- UBICACIONES (estibas en bodega). Mismo orden que ubicacionesPorSku(): el libro toma la
    // primera estiba "Disponible" de cada SKU, igual que la aplicación. ----
    $ubicaciones = filasConsultaExcelMacros($pdo,
        "SELECT po.ubicacion, po.pasillo, d.sku_producto, d.lote, d.fecha_vencimiento,
                CASE WHEN d.estiba_completa = 1 THEN 'SI' ELSE 'NO' END,
                d.cantidad_cajas, pr.estado
         FROM detalle_posiciones d
         JOIN posiciones po     ON po.id_posicion = d.id_posicion
         LEFT JOIN productos pr ON pr.id = d.id_producto
         ORDER BY d.sku_producto, po.pasillo, po.ubicacion", [], [6]);
    $hojas[] = ['nombreHoja' => 'UBICACIONES', 'titulo' => $titulo('Ubicaciones (estibas)'),
        'encabezados' => ['Posición', 'Pasillo', 'SKU', 'Lote', 'Fecha vencimiento', 'Estiba completa (SI/NO)',
                          'Cantidad cajas', 'Estado'],
        'filas' => $ubicaciones];

    // ---- BD CLIENTES ----
    $clientes = filasConsultaExcelMacros($pdo,
        "SELECT deudor, sociedad, org_ventas, cuenta_deudor, nif, nombre1, nombre2, nombre22, nombre3, nombre4,
                calle, poblacion, distrito, telefono, teletex, concepto_busqueda, oficina_ventas,
                zona_transporte, denominacion
         FROM despacho_clientes WHERE tipo_despacho = :tipo ORDER BY deudor", $t);
    $hojas[] = ['nombreHoja' => 'BD CLIENTES', 'titulo' => $titulo('Clientes'),
        'encabezados' => ['Deudor', 'Sociedad', 'Org. ventas', 'Cuenta deudor', 'NIF', 'Nombre 1', 'Nombre 2',
                          'Nombre 2.2', 'Nombre 3', 'Nombre 4', 'Calle', 'Población', 'Distrito', 'Teléfono',
                          'Teletex', 'Concepto búsqueda', 'Oficina ventas', 'Zona transporte', 'Denominación'],
        'filas' => $clientes];

    // ---- VEHÍCULOS (Locales: placas; Nacionales: tipos sin placa) ----
    $vehiculos = filasConsultaExcelMacros($pdo,
        "SELECT placa, tipo, capacidad_kg, CASE WHEN activo = 1 THEN 'Disponible' ELSE 'Inactivo' END
         FROM despacho_vehiculos WHERE tipo_despacho = :tipo ORDER BY tipo, placa", $t, [2]);
    $hojas[] = ['nombreHoja' => 'VEHÍCULOS', 'titulo' => $titulo('Vehículos'),
        'encabezados' => ['Placa', 'Tipo', 'Capacidad (kg)', 'Estado'],
        'filas' => $vehiculos];

    // ---- BD PEDIDOS SAP (las 21 columnas del export de SAP, en su orden) ----
    $pedidos = filasConsultaExcelMacros($pdo,
        "SELECT numero_pedido, fecha_documento, clase_documento, documento_comercial, creado_por, solicitante,
                nombre_cliente, moneda, material, denominacion, cantidad, precio_neto, total, motivo_rechazo,
                creado_el, hora_creacion, estado, canal, condicion_pago, agotado, asesor_comercial
         FROM despacho_pedidos WHERE tipo_despacho = :tipo ORDER BY documento_comercial, id_detalle", $t, [10, 11, 12]);
    $hojas[] = ['nombreHoja' => 'BD PEDIDOS SAP', 'titulo' => $titulo('Pedidos SAP'),
        'encabezados' => ['Número de pedido', 'Fecha documento', 'Clase de documento', 'Documento comercial',
                          'Creado por', 'Solicitante', 'Nombre del cliente', 'Moneda', 'Material', 'Denominación',
                          'Cantidad', 'Precio neto', 'Total', 'Motivo de rechazo', 'Creado el', 'Hora', 'Estado',
                          'Canal', 'Condición de pago', 'Agotado', 'Asesor comercial'],
        'filas' => $pedidos];

    // ---- BD CORTE ----
    $corte = filasConsultaExcelMacros($pdo,
        "SELECT referencia, parte, creado_el, fecha_documento, solicitante, razon_social, valor_neto,
                asesor_comercial, material, texto_breve, cantidad, medio_pago, fecha_carga
         FROM despacho_corte WHERE tipo_despacho = :tipo ORDER BY referencia, parte, id_corte", $t, [6, 10]);
    $hojas[] = ['nombreHoja' => 'BD CORTE', 'titulo' => $titulo('Corte'),
        'encabezados' => ['Referencia', 'Parte', 'Creado el', 'Fecha documento', 'Solicitante', 'Razón social',
                          'Valor neto', 'Asesor', 'Material', 'Texto breve', 'Cantidad', 'Medio de pago',
                          'Fecha de carga'],
        'filas' => $corte];

    // ---- BD PROGRAMACIÓN (lo despachado ya salió del flujo; se filtra por si quedó marcado) ----
    $programacion = filasConsultaExcelMacros($pdo,
        "SELECT p.referencia, p.parte, v.tipo, p.placa, p.cantidad_vehiculos, p.consecutivo, p.zona_destino,
                p.dia_proyectado, p.cita, p.observacion, p.fecha_actualizacion
         FROM despacho_programacion p
         LEFT JOIN despacho_vehiculos v ON v.id_vehiculo = p.id_vehiculo
         WHERE p.tipo_despacho = :tipo AND p.despachado = 0
         ORDER BY p.referencia, p.parte", $t, [4, 5]);
    $hojas[] = ['nombreHoja' => 'BD PROGRAMACIÓN', 'titulo' => $titulo('Programación'),
        'encabezados' => ['Referencia', 'Parte', 'Tipo vehículo', 'Placa / N.º', 'Cantidad vehículos', 'Consecutivo',
                          'Zona destino', 'Día proyectado', 'Cita', 'Observación', 'Fecha registro'],
        'filas' => $programacion];

    // ---- BD FORMATO A (también los eliminados: el Historial los muestra) ----
    $formatos = filasConsultaExcelMacros($pdo,
        "SELECT id_formato_a, placa, tipo_vehiculo, zona_destino, conductor, empresa_transportadora, proceso,
                auditor, fecha_programacion, fecha_cargue, hora_inicio_cargue, hora_fin_cargue, hora_despacho,
                tipo_carga, tipo_carroceria, precintos_instalados, temperatura_entrada, temperatura_salida,
                muelle_cargue, observaciones, fecha_registro,
                CASE WHEN anulado = 1 THEN 'SI' ELSE '' END, fecha_anulacion
         FROM despacho_formato_a WHERE tipo_despacho = :tipo ORDER BY id_formato_a", $t, [0]);
    $hojas[] = ['nombreHoja' => 'BD FORMATO A', 'titulo' => $titulo('Formato A'),
        'encabezados' => ['ID', 'Placa', 'Tipo vehículo', 'Zona destino', 'Conductor', 'Empresa transportadora',
                          'Proceso', 'Auditor', 'Fecha programación', 'Fecha cargue', 'Hora inicio cargue',
                          'Hora fin cargue', 'Hora despacho', 'Tipo carga', 'Tipo carrocería', 'Precintos',
                          'Temperatura entrada', 'Temperatura salida', 'Muelle cargue', 'Observaciones',
                          'Fecha registro', 'Anulado', 'Fecha anulación'],
        'filas' => $formatos];

    $detalle = filasConsultaExcelMacros($pdo,
        "SELECT d.id_formato_a, d.referencia, d.parte, d.consecutivo, d.codigo_cliente, d.cliente, d.destino,
                d.peso, d.cajas
         FROM despacho_formato_a_detalle d
         JOIN despacho_formato_a f ON f.id_formato_a = d.id_formato_a
         WHERE f.tipo_despacho = :tipo ORDER BY d.id_formato_a, d.id_detalle", $t, [0, 3, 7, 8]);
    $hojas[] = ['nombreHoja' => 'BD FA DETALLE', 'titulo' => $titulo('Formato A: pedidos'),
        'encabezados' => ['ID Formato A', 'Referencia', 'Parte', 'Consecutivo', 'Código cliente', 'Cliente',
                          'Destino', 'Peso', 'Cajas'],
        'filas' => $detalle];

    $productos = filasConsultaExcelMacros($pdo,
        "SELECT pr.id_formato_a, pr.referencia, pr.parte, pr.consecutivo, pr.material, pr.ean13, pr.texto_breve,
                pr.lote, pr.fecha_vencimiento, pr.ubicacion, pr.unidades, pr.cajas, pr.cajas_estibas, pr.cajas_saldos
         FROM despacho_formato_a_productos pr
         JOIN despacho_formato_a f ON f.id_formato_a = pr.id_formato_a
         WHERE f.tipo_despacho = :tipo ORDER BY pr.id_formato_a, pr.id_producto_detalle", $t, [0, 3, 10, 11, 12, 13]);
    $hojas[] = ['nombreHoja' => 'BD FA PRODUCTOS', 'titulo' => $titulo('Formato A: productos'),
        'encabezados' => ['ID Formato A', 'Referencia', 'Parte', 'Consecutivo', 'Material', 'EAN13', 'Texto breve',
                          'Lote', 'Fecha vencimiento', 'Ubicación', 'Unidades', 'Cajas', 'Cajas estibas',
                          'Cajas saldos'],
        'filas' => $productos];

    // ---- INFO va primero: el libro la lee para comprobar tipo y versión antes de tocar nada ----
    $info = [
        ['Tipo de despacho', $tipo],
        ['Versión del formato', EXCEL_MACROS_VERSION_FORMATO],
        ['Generado el', date('Y-m-d H:i:s')],
    ];
    foreach ($hojas as $h) {
        $info[] = ['Filas en ' . $h['nombreHoja'], (string) count($h['filas'])];
    }
    array_unshift($hojas, ['nombreHoja' => 'INFO', 'titulo' => $titulo('Datos para el libro de Excel con macros'),
        'encabezados' => ['Dato', 'Valor'], 'filas' => $info, 'anchosColumnas' => [0 => 34, 1 => 24]]);

    return $hojas;
}
