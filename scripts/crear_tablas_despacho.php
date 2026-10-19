<?php
// scripts/crear_tablas_despacho.php
// Crea el esquema del módulo Despacho, que replica el flujo del Excel
// "CONSOLIDADOS PLANILLA LOCALES": CORTE -> Programación.
//
// Idempotente: se puede correr varias veces (CREATE TABLE IF NOT EXISTS / INSERT IGNORE).
//   C:\xampp\php\php.exe scripts\crear_tablas_despacho.php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

$tablas = [];

// --- Maestro de clientes (hoja "BD Clientes") -------------------------------------------------
// La clave es `deudor`, que es con lo que CORTE trae al cliente en su columna SOLICITANTE.
// Los nombres de columna siguen los del Excel para que el importador sea directo de leer.
$tablas['despacho_clientes'] = "
    CREATE TABLE IF NOT EXISTS despacho_clientes (
        deudor              VARCHAR(20)  NOT NULL,
        sociedad            VARCHAR(10)  DEFAULT NULL,
        org_ventas          VARCHAR(10)  DEFAULT NULL,
        cuenta_deudor       VARCHAR(20)  DEFAULT NULL,
        nif                 VARCHAR(30)  DEFAULT NULL,
        nombre1             VARCHAR(255) DEFAULT NULL,
        nombre2             VARCHAR(255) DEFAULT NULL,
        nombre22            VARCHAR(255) DEFAULT NULL,
        nombre3             VARCHAR(255) DEFAULT NULL,
        nombre4             VARCHAR(255) DEFAULT NULL,
        calle               VARCHAR(255) DEFAULT NULL,
        poblacion           VARCHAR(120) DEFAULT NULL COMMENT 'Municipio en Programación',
        distrito            VARCHAR(120) DEFAULT NULL COMMENT 'Barrio en Programación',
        telefono            VARCHAR(60)  DEFAULT NULL,
        teletex             VARCHAR(60)  DEFAULT NULL,
        concepto_busqueda   VARCHAR(60)  DEFAULT NULL,
        oficina_ventas      VARCHAR(20)  DEFAULT NULL,
        zona_transporte     VARCHAR(20)  DEFAULT NULL,
        denominacion        VARCHAR(120) DEFAULT NULL COMMENT 'Zona en Programación',
        fecha_actualizacion TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (deudor),
        KEY idx_denominacion (denominacion),
        KEY idx_nombre2 (nombre2)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

// --- Vehículos disponibles --------------------------------------------------------------------
// El Excel solo trae placas sueltas (ZNP000, WMP883...) sin tipo ni capacidad: la capacidad es
// dato nuevo que carga el usuario y es lo que permite decidir si un pedido hay que partirlo.
$tablas['despacho_vehiculos'] = "
    CREATE TABLE IF NOT EXISTS despacho_vehiculos (
        id_vehiculo   INT(11)       NOT NULL AUTO_INCREMENT,
        placa         VARCHAR(20)   DEFAULT NULL,
        tipo          VARCHAR(60)   NOT NULL,
        capacidad_kg  DECIMAL(10,2) NOT NULL COMMENT 'Capacidad total; el margen se resta al programar',
        activo        TINYINT(1)    NOT NULL DEFAULT 1,
        PRIMARY KEY (id_vehiculo),
        UNIQUE KEY uq_placa (placa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

// --- CORTE: una fila por producto de cada pedido (lo que se pega del archivo de Mike) ----------
// `parte` permite dividir un mismo pedido (Referencia) en varios envíos sin perder el número
// original: el pedido en Programación se agrupa por (referencia, parte).
$tablas['despacho_corte'] = "
    CREATE TABLE IF NOT EXISTS despacho_corte (
        id_corte          INT(11)       NOT NULL AUTO_INCREMENT,
        creado_el         DATE          DEFAULT NULL,
        fecha_documento   DATE          DEFAULT NULL,
        solicitante       VARCHAR(20)   NOT NULL COMMENT 'Cruza con despacho_clientes.deudor',
        razon_social      VARCHAR(255)  DEFAULT NULL,
        valor_neto        DECIMAL(16,2) DEFAULT 0,
        asesor_comercial  VARCHAR(120)  DEFAULT NULL,
        material          VARCHAR(20)   NOT NULL COMMENT 'SKU; cruza con catalogo_sku',
        texto_breve       VARCHAR(255)  DEFAULT NULL,
        cantidad          DECIMAL(14,3) NOT NULL DEFAULT 0 COMMENT 'Ctd.facturada, en UNIDADES',
        referencia        VARCHAR(40)   NOT NULL COMMENT 'Número de pedido',
        medio_pago        VARCHAR(20)   DEFAULT NULL,
        dia_juliano       VARCHAR(20)   DEFAULT NULL,
        fecha_fabricacion DATE          DEFAULT NULL,
        ruta              VARCHAR(60)   DEFAULT NULL,
        parte             VARCHAR(10)   NOT NULL DEFAULT '' COMMENT 'Vacío = pedido sin dividir',
        id_usuario_carga  INT(11)       DEFAULT NULL,
        fecha_carga       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_corte),
        KEY idx_referencia (referencia, parte),
        KEY idx_solicitante (solicitante),
        KEY idx_material (material),
        CONSTRAINT fk_corte_usuario FOREIGN KEY (id_usuario_carga)
            REFERENCES usuarios (id_usuario) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

// --- PEDIDOS: export crudo de SAP tal como lo entrega Mike, sin normalizar --------------------
// A diferencia de despacho_corte (que espera el formato ya normalizado de la pestaña "CORTE" del
// Excel grande, con 14 columnas fijas), esta tabla lee el archivo TAL CUAL llega — una hoja sin
// nombre fijo, 21 columnas estilo export de SAP, con datos que Corte no guarda (precio unitario,
// estado del pedido, condición de pago, si quedó agotado). Es de solo consulta: no alimenta
// Programación ni reemplaza el flujo Corte -> Programación, es un atajo para ver los pedidos
// crudos apenas llegan, sin esperar a que alguien los pegue en la pestaña CORTE.
// `documento_comercial` es el código de pedido (mismo esquema de numeración que
// despacho_corte.referencia, ej. 2599025126) y es la clave por la que se agrupan las tarjetas.
$tablas['despacho_pedidos'] = "
    CREATE TABLE IF NOT EXISTS despacho_pedidos (
        id_detalle           INT(11)       NOT NULL AUTO_INCREMENT,
        numero_pedido         VARCHAR(40)   DEFAULT NULL COMMENT 'Nº de pedido interno de SAP',
        fecha_documento       DATE          DEFAULT NULL,
        clase_documento       VARCHAR(20)   DEFAULT NULL,
        documento_comercial   VARCHAR(40)   NOT NULL COMMENT 'Código del pedido (agrupa las tarjetas)',
        creado_por            VARCHAR(60)   DEFAULT NULL,
        solicitante           VARCHAR(20)   NOT NULL COMMENT 'Cruza con despacho_clientes.deudor',
        nombre_cliente        VARCHAR(255)  DEFAULT NULL,
        moneda                VARCHAR(10)   DEFAULT NULL,
        material              VARCHAR(20)   NOT NULL COMMENT 'SKU; cruza con catalogo_sku',
        denominacion          VARCHAR(255)  DEFAULT NULL,
        cantidad              DECIMAL(14,3) NOT NULL DEFAULT 0,
        precio_neto           DECIMAL(14,2) DEFAULT NULL,
        total                 DECIMAL(16,2) DEFAULT 0,
        motivo_rechazo        VARCHAR(255)  DEFAULT NULL,
        creado_el             DATE          DEFAULT NULL,
        hora_creacion         TIME          DEFAULT NULL,
        estado                VARCHAR(30)   DEFAULT NULL COMMENT 'LIBERADO, etc.',
        canal                 VARCHAR(30)   DEFAULT NULL COMMENT 'Columna LOCAL del export',
        condicion_pago        VARCHAR(20)   DEFAULT NULL,
        agotado               VARCHAR(10)   DEFAULT NULL,
        asesor_comercial      VARCHAR(120)  DEFAULT NULL,
        id_usuario_carga      INT(11)       DEFAULT NULL,
        fecha_carga           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_detalle),
        KEY idx_documento_comercial (documento_comercial),
        KEY idx_solicitante (solicitante),
        KEY idx_material (material),
        CONSTRAINT fk_pedidos_usuario FOREIGN KEY (id_usuario_carga)
            REFERENCES usuarios (id_usuario) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

// --- PROGRAMACIÓN: solo lo que se decide a mano --------------------------------------------
// Peso, cajas, valor, zona, municipio y cliente NO se guardan acá: se calculan en vivo desde
// despacho_corte + las maestras, igual que la hoja Facturacion del Excel. Así corregir una línea
// del corte se refleja sola en la programación, sin recalcular nada a mano.
$tablas['despacho_programacion'] = "
    CREATE TABLE IF NOT EXISTS despacho_programacion (
        id_programacion    INT(11)      NOT NULL AUTO_INCREMENT,
        referencia         VARCHAR(40)  NOT NULL,
        parte              VARCHAR(10)  NOT NULL DEFAULT '',
        placa              VARCHAR(20)  DEFAULT NULL,
        consecutivo        INT(11)      DEFAULT NULL,
        observacion        VARCHAR(255) DEFAULT NULL,
        id_vehiculo        INT(11)      DEFAULT NULL,
        cantidad_vehiculos INT(11)      NOT NULL DEFAULT 1,
        despachado         TINYINT(1)   NOT NULL DEFAULT 0,
        fecha_despacho     DATETIME     DEFAULT NULL,
        id_usuario_registro INT(11)     DEFAULT NULL,
        fecha_actualizacion TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id_programacion),
        UNIQUE KEY uq_pedido (referencia, parte),
        KEY idx_despachado (despachado),
        CONSTRAINT fk_prog_vehiculo FOREIGN KEY (id_vehiculo)
            REFERENCES despacho_vehiculos (id_vehiculo) ON DELETE SET NULL,
        CONSTRAINT fk_prog_usuario FOREIGN KEY (id_usuario_registro)
            REFERENCES usuarios (id_usuario) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

// --- FORMATO A: control de despacho por vehículo (hoja "FORMATO A") ----------------------------
// Réplica del formulario que se llena a mano en el muelle de carga al despachar un vehículo:
// conductor, horas, temperatura, precintos, etc. A diferencia de Programación (que calcula todo
// en vivo), acá SÍ se guarda — es un registro/auditoría de lo que realmente pasó ese despacho,
// pedido explícito del usuario (2026-08-19): "que se guarden, sirve como registro de auditoría".
//
// El detalle de clientes/pedidos (despacho_formato_a_detalle) se CONGELA al crear el registro —
// se copian los valores que Programación tenía en ese momento (cliente, destino, peso, cajas),
// no se recalculan después. Es a propósito: el documento tiene que reflejar lo que se cargó ESE
// día, aunque Programación cambie más tarde (un pedido se reasigne, etc.).
$tablas['despacho_formato_a'] = "
    CREATE TABLE IF NOT EXISTS despacho_formato_a (
        id_formato_a            INT(11)      NOT NULL AUTO_INCREMENT,
        placa                   VARCHAR(20)  NOT NULL,
        tipo_vehiculo           VARCHAR(60)  DEFAULT NULL,
        conductor               VARCHAR(120) DEFAULT NULL,
        empresa_transportadora  VARCHAR(150) DEFAULT NULL,
        proceso                 VARCHAR(120) DEFAULT NULL,
        auditor                 VARCHAR(120) DEFAULT NULL,
        fecha_programacion      DATE         DEFAULT NULL,
        fecha_cargue            DATE         DEFAULT NULL,
        hora_inicio_cargue      TIME         DEFAULT NULL,
        hora_fin_cargue         TIME         DEFAULT NULL,
        hora_despacho           TIME         DEFAULT NULL,
        tipo_carga              VARCHAR(20)  DEFAULT NULL COMMENT 'LOCAL / NACIONAL',
        tipo_carroceria         VARCHAR(20)  DEFAULT NULL COMMENT 'ESTACAS / FURGON',
        precintos_instalados    VARCHAR(5)   DEFAULT NULL COMMENT 'SI / NO',
        temperatura_entrada     VARCHAR(20)  DEFAULT NULL,
        temperatura_salida      VARCHAR(20)  DEFAULT NULL,
        muelle_cargue           VARCHAR(60)  DEFAULT NULL,
        observaciones           VARCHAR(255) DEFAULT NULL,
        id_usuario_registro     INT(11)      DEFAULT NULL,
        fecha_registro          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_formato_a),
        KEY idx_placa (placa),
        CONSTRAINT fk_formato_a_usuario FOREIGN KEY (id_usuario_registro)
            REFERENCES usuarios (id_usuario) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['despacho_formato_a_detalle'] = "
    CREATE TABLE IF NOT EXISTS despacho_formato_a_detalle (
        id_detalle       INT(11)       NOT NULL AUTO_INCREMENT,
        id_formato_a     INT(11)       NOT NULL,
        referencia       VARCHAR(40)   NOT NULL COMMENT 'N° de factura/pedido',
        parte            VARCHAR(10)   NOT NULL DEFAULT '',
        consecutivo      INT(11)       DEFAULT NULL,
        codigo_cliente   VARCHAR(20)   DEFAULT NULL,
        cliente          VARCHAR(255)  DEFAULT NULL,
        destino          VARCHAR(120)  DEFAULT NULL,
        peso             DECIMAL(12,2) DEFAULT 0,
        cajas            DECIMAL(12,2) DEFAULT 0,
        PRIMARY KEY (id_detalle),
        KEY idx_id_formato_a (id_formato_a),
        CONSTRAINT fk_formato_a_detalle FOREIGN KEY (id_formato_a)
            REFERENCES despacho_formato_a (id_formato_a) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

// Detalle PRODUCTO POR PRODUCTO del Formato A: es la hoja "Formato Auditor" del Excel, la lista
// con la que se arma el picking (qué SKU, en qué pasillo, cuántas cajas van en estiba completa y
// cuántas sueltas). Se congela igual que despacho_formato_a_detalle y por el mismo motivo: el
// corte se reemplaza todos los días, así que calcularlo en vivo dejaría los formatos viejos vacíos.
$tablas['despacho_formato_a_productos'] = "
    CREATE TABLE IF NOT EXISTS despacho_formato_a_productos (
        id_producto_detalle INT(11)       NOT NULL AUTO_INCREMENT,
        id_formato_a        INT(11)       NOT NULL,
        referencia          VARCHAR(40)   NOT NULL,
        parte               VARCHAR(10)   NOT NULL DEFAULT '',
        consecutivo         INT(11)       DEFAULT NULL COMMENT 'Columna CLIENTE de la hoja',
        material            VARCHAR(20)   NOT NULL COMMENT 'SKU',
        ean13               VARCHAR(20)   DEFAULT NULL,
        texto_breve         VARCHAR(255)  DEFAULT NULL COMMENT 'Columna TEXTO',
        lote                VARCHAR(100)  DEFAULT NULL,
        fecha_vencimiento   DATE          DEFAULT NULL,
        ubicacion           VARCHAR(60)   DEFAULT NULL COMMENT 'PASILLO N, de la posición donde está',
        unidades            DECIMAL(14,3) NOT NULL DEFAULT 0 COMMENT 'UND X FACTURAR',
        cajas               DECIMAL(14,3) NOT NULL DEFAULT 0,
        cajas_estibas       DECIMAL(14,3) NOT NULL DEFAULT 0 COMMENT 'CAJAS X ESTIBAS (en estibas completas)',
        cajas_saldos        DECIMAL(14,3) NOT NULL DEFAULT 0 COMMENT 'CAJAS SALDOS (sueltas)',
        PRIMARY KEY (id_producto_detalle),
        KEY idx_fa_productos (id_formato_a),
        CONSTRAINT fk_formato_a_productos FOREIGN KEY (id_formato_a)
            REFERENCES despacho_formato_a (id_formato_a) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

foreach ($tablas as $nombre => $sql) {
    $existia = (bool) $pdo->query("SHOW TABLES LIKE " . $pdo->quote($nombre))->fetchColumn();
    $pdo->exec($sql);
    echo ($existia ? "ya existía " : "creada    ") . $nombre . "\n";
}

// --- Columnas que le faltan al catálogo de SKU para cubrir la hoja "BD Productos" -------------
// No se crea una tabla nueva: catalogo_sku (Maestra de Materiales) ya tiene marca, unidades por
// caja, cajas por estiba, pesos y volumen. Solo falta lo que el Excel agrega.
$columnasCatalogo = [
    'ean13'         => "ALTER TABLE catalogo_sku ADD COLUMN ean13 VARCHAR(20) DEFAULT NULL COMMENT 'EAN 13 de BD Productos'",
    'peso_neto_g'   => "ALTER TABLE catalogo_sku ADD COLUMN peso_neto_g DECIMAL(12,3) DEFAULT NULL COMMENT 'Peso neto en gramos por pieza'",
];
foreach ($columnasCatalogo as $columna => $sql) {
    $existe = $pdo->query("SHOW COLUMNS FROM catalogo_sku LIKE " . $pdo->quote($columna))->fetch();
    if ($existe) {
        echo "ya existía columna catalogo_sku.{$columna}\n";
        continue;
    }
    $pdo->exec($sql);
    echo "creada    columna catalogo_sku.{$columna}\n";
}

// --- Borrado LÓGICO del Formato A -------------------------------------------------------------
// Eliminar un control desde Formato A ya no lo borra de la base: lo marca como anulado. Así sale
// de la pantalla de trabajo pero SIGUE en el Historial de Pedidos, que es un registro de lo que
// realmente se despachó y no debería poder vaciarse (pedido del usuario 2026-08-20).
// Con DELETE de verdad el detalle se iba en cascada y el histórico quedaba mintiendo.
$columnasFormatoA = [
    'anulado'         => "ALTER TABLE despacho_formato_a ADD COLUMN anulado TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Eliminado desde Formato A; sigue visible en el Historial'",
    'fecha_anulacion' => "ALTER TABLE despacho_formato_a ADD COLUMN fecha_anulacion DATETIME DEFAULT NULL COMMENT 'Cuándo se eliminó desde Formato A'",
];
foreach ($columnasFormatoA as $columna => $sql) {
    $existe = $pdo->query("SHOW COLUMNS FROM despacho_formato_a LIKE " . $pdo->quote($columna))->fetch();
    if ($existe) {
        echo "ya existía columna despacho_formato_a.{$columna}\n";
        continue;
    }
    $pdo->exec($sql);
    echo "creada    columna despacho_formato_a.{$columna}\n";
}

// --- Lo que necesitan los Documentos de Ruta y el Picking para rehacerse desde el Historial ---
// Los dos se calculan en vivo sobre el corte y la programación, y despachar borra esas filas: una
// vez que el camión salió, ni Picking ni Documentos de Ruta tienen ya de dónde sacarlo. El Formato
// A congela casi todo lo que hace falta (cliente, destino, peso, cajas y el desglose por producto);
// estas columnas completan lo que faltaba para que el Historial pueda volver a entregar los mismos
// papeles: barrio y observación (Rutero), vendedor, fecha y valor (Informe), M. Pago y posición
// (Picking). Los controles registrados antes de esto las tienen en NULL y salen en blanco ahí.
$columnasDocumentosHistorial = [
    'despacho_formato_a_detalle' => [
        'barrio'           => "ALTER TABLE despacho_formato_a_detalle ADD COLUMN barrio VARCHAR(120) DEFAULT NULL COMMENT 'Barrio del cliente (Rutero)'",
        'observacion'      => "ALTER TABLE despacho_formato_a_detalle ADD COLUMN observacion VARCHAR(255) DEFAULT NULL COMMENT 'Observación de Programación (Rutero)'",
        'vendedor'         => "ALTER TABLE despacho_formato_a_detalle ADD COLUMN vendedor VARCHAR(120) DEFAULT NULL COMMENT 'Asesor comercial (Informe)'",
        'fecha_liberacion' => "ALTER TABLE despacho_formato_a_detalle ADD COLUMN fecha_liberacion DATE DEFAULT NULL COMMENT 'Fecha del documento (Informe)'",
        'valor_pedido'     => "ALTER TABLE despacho_formato_a_detalle ADD COLUMN valor_pedido DECIMAL(16,2) DEFAULT NULL COMMENT 'Valor neto del pedido (Informe)'",
        'medio_pago'       => "ALTER TABLE despacho_formato_a_detalle ADD COLUMN medio_pago VARCHAR(20) DEFAULT NULL COMMENT 'Columna M. Pago del Picking'",
    ],
    'despacho_formato_a_productos' => [
        'posicion' => "ALTER TABLE despacho_formato_a_productos ADD COLUMN posicion VARCHAR(50) DEFAULT NULL COMMENT 'Posición exacta (Picking de Nacionales)' AFTER ubicacion",
    ],
];
foreach ($columnasDocumentosHistorial as $tabla => $columnas) {
    foreach ($columnas as $columna => $sql) {
        $existe = $pdo->query("SHOW COLUMNS FROM {$tabla} LIKE " . $pdo->quote($columna))->fetch();
        if ($existe) {
            echo "ya existía columna {$tabla}.{$columna}\n";
            continue;
        }
        $pdo->exec($sql);
        echo "creada    columna {$tabla}.{$columna}\n";
    }
}

// --- Tipo de despacho del usuario -------------------------------------------------------------
// Un usuario con rol Despacho atiende Nacionales o Locales. Se guarda en la propia tabla de
// usuarios porque es un atributo de la persona, no del pedido, y así viaja con la sesión sin
// consultas extra. Queda NULL para todos los demás roles, a los que el dato no les aplica.
$columnasUsuarios = [
    'tipo_despacho' => "ALTER TABLE usuarios ADD COLUMN tipo_despacho VARCHAR(20) DEFAULT NULL COMMENT 'Nacionales o Locales; solo aplica al rol Despacho'",
];
foreach ($columnasUsuarios as $columna => $sql) {
    $existe = $pdo->query("SHOW COLUMNS FROM usuarios LIKE " . $pdo->quote($columna))->fetch();
    if ($existe) {
        echo "ya existía columna usuarios.{$columna}\n";
        continue;
    }
    $pdo->exec($sql);
    echo "creada    columna usuarios.{$columna}\n";
}
// --- Separación de datos entre Nacionales y Locales -------------------------------------------
// Los dos tipos de despacho tienen las mismas pantallas pero manejan información distinta y
// delicada, así que no se ven entre sí (pedido del usuario, 2026-08-25). Cada tabla del módulo
// lleva de qué tipo es su fila; NULL significa "de nadie en particular" y solo lo ven los roles
// sin tipo (el Administrador), que necesitan verlo todo para supervisar.
//
// Se etiqueta la tabla ORIGEN de cada cosa. Las derivadas —despacho_formato_a_detalle,
// _productos— no llevan columna: se llega a ellas por su cabecera, que sí la tiene.
$tablasConTipo = [
    'despacho_pedidos'      => 'Importación cruda de SAP',
    'despacho_corte'        => 'Líneas del corte del día',
    'despacho_programacion' => 'Asignación de vehículo',
    'despacho_formato_a'    => 'Control de despacho (Historial)',
    'despacho_vehiculos'    => 'Flota: Locales lleva placas, Nacionales tipos',
    'despacho_clientes'     => 'Maestra de clientes',
];
foreach ($tablasConTipo as $tabla => $para) {
    $existe = $pdo->query("SHOW COLUMNS FROM {$tabla} LIKE 'tipo_despacho'")->fetch();
    if ($existe) {
        echo "ya existía columna {$tabla}.tipo_despacho\n";
        continue;
    }
    $pdo->exec("ALTER TABLE {$tabla}
                ADD COLUMN tipo_despacho VARCHAR(20) DEFAULT NULL
                COMMENT " . $pdo->quote($para . ' — Nacionales o Locales'));
    $pdo->exec("CREATE INDEX idx_{$tabla}_tipo ON {$tabla} (tipo_despacho)");
    echo "creada    columna {$tabla}.tipo_despacho\n";

    // Lo que ya estaba se marca como LOCALES: todo el histórico lo cargó el usuario de Locales
    // (verificado antes de migrar), y dejarlo en NULL lo habría hecho invisible para los dos.
    $marcadas = $pdo->exec("UPDATE {$tabla} SET tipo_despacho = 'Locales' WHERE tipo_despacho IS NULL");
    echo "          {$marcadas} fila(s) existentes marcadas como Locales\n";
}
// --- Índices únicos que hay que ampliar para que la separación sea real -----------------------
// Sin esto, la placa UBP588 de Locales le impediría a Nacionales registrar la suya, y un pedido
// programado por uno bloquearía al otro. Cada índice pasa a incluir tipo_despacho.
$indicesUnicos = [
    // El índice viejo se llama uq_placa (no "placa"): con el nombre equivocado no se borraba y
    // seguía impidiendo que las dos operaciones tuvieran la misma placa.
    ['despacho_vehiculos', 'uq_placa', 'uq_vehiculo_placa_tipo', '(placa, tipo_despacho)'],
    ['despacho_programacion', 'uq_pedido', 'uq_pedido_tipo', '(referencia, parte, tipo_despacho)'],
];
foreach ($indicesUnicos as [$tabla, $indiceViejo, $indiceNuevo, $columnas]) {
    $yaEsta = $pdo->query("SHOW KEYS FROM {$tabla} WHERE Key_name = " . $pdo->quote($indiceNuevo))->fetch();
    if ($yaEsta) { echo "ya existía índice {$tabla}.{$indiceNuevo}
"; continue; }
    $viejo = $pdo->query("SHOW KEYS FROM {$tabla} WHERE Key_name = " . $pdo->quote($indiceViejo))->fetch();
    if ($viejo) { $pdo->exec("ALTER TABLE {$tabla} DROP INDEX {$indiceViejo}"); }
    $pdo->exec("ALTER TABLE {$tabla} ADD UNIQUE KEY {$indiceNuevo} {$columnas}");
    echo "creado    índice {$tabla}.{$indiceNuevo} {$columnas}
";
}

// --- Permisos del módulo ----------------------------------------------------------------------
// Se otorgan al Administrador (1) y al rol Despacho (4), que es de quien es este trabajo.
$permisos = [
    'modulo_despacho_clientes'     => 'Entrar a Clientes (maestro del módulo Despacho)',
    'modulo_despacho_corte'        => 'Entrar a Corte e importar el archivo del día',
    'modulo_despacho_programacion' => 'Entrar a Programación y asignar vehículos',
    'modulo_despacho_pedidos'      => 'Entrar a Pedidos e importar el export crudo de SAP',
    'modulo_despacho_formato_a'    => 'Entrar a Formato A y registrar controles de despacho',
    // Historial es la MISMA información de Formato A pero de solo lectura: se separa en su propio
    // permiso para poder darle a alguien la consulta del histórico sin dejarlo crear ni borrar.
    'modulo_despacho_historial'    => 'Consultar el Historial de Pedidos (Formato A, solo lectura)',
    'modulo_despacho_picking'      => 'Entrar a Picking y descargar el Formato P de un vehículo',
    'modulo_despacho_facturacion'  => 'Entrar a Facturación (la hoja motor: una fila por línea de pedido)',
    'modulo_despacho_consolidado'  => 'Consultar el Consolidado Comercial (totales por SKU del despacho)',
    'modulo_despacho_documentos'   => 'Entrar a Documentos de Ruta (Rutero, Planilla, Informe, Prioridades y Trazabilidad)',
];
foreach ($permisos as $nombre => $descripcion) {
    $pdo->prepare("INSERT IGNORE INTO permisos (nombre_permiso, descripcion) VALUES (?, ?)")
        ->execute([$nombre, $descripcion]);
    $pdo->prepare(
        "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso)
         SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
         WHERE p.nombre_permiso = ? AND r.id_rol IN (1, 4)"
    )->execute([$nombre]);
    echo "permiso   {$nombre} -> Administrador y Despacho\n";
}

// --- Consulta de Bodega para el rol Despacho -------------------------------------------------
// Despacho necesita saber dónde está guardado cada producto para armar el picking. Se le dan las
// pantallas de Posiciones y Productos en SOLO LECTURA: alcanza con el permiso de módulo, porque
// crear/editar/eliminar cuelgan de permisos aparte (posiciones_crear, productos_escribir,
// productos_eliminar...) que NO se otorgan acá.
//
// productos_ver_posicion es de consulta y es justamente el dato que sirve para el picking.
$permisosBodegaDespacho = ['modulo_posiciones', 'modulo_productos', 'productos_ver_posicion'];
foreach ($permisosBodegaDespacho as $nombre) {
    $pdo->prepare(
        "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso)
         SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
         WHERE p.nombre_permiso = ? AND r.id_rol = 4"
    )->execute([$nombre]);
    echo "permiso   {$nombre} -> Despacho (solo consulta)\n";
}

// Despacho es de PURA CONSULTA en Bodega (decisión del usuario, 2026-08-20). Traía de antes
// `posiciones_mover_estibas`, que habilita "Agregar Estiba" / "Sacar Estiba" en el detalle de una
// posición; era inofensivo mientras no podía entrar a esa pantalla, pero ahora que la ve hay que
// quitarlo. Se revoca acá y no a mano para que reinstalar no lo devuelva.
// Ojo: el revoke es SOLO para el rol 4 — Administrador y Control De Almacenamiento lo conservan.
$permisosEscrituraARevocar = ['posiciones_mover_estibas'];
foreach ($permisosEscrituraARevocar as $nombre) {
    $stmt = $pdo->prepare(
        "DELETE rp FROM rolespermisos rp
         JOIN permisos p ON p.id_permiso = rp.id_permiso
         WHERE p.nombre_permiso = ? AND rp.id_rol = 4"
    );
    $stmt->execute([$nombre]);
    echo ($stmt->rowCount() > 0 ? "revocado  " : "ya no lo tenía ") . "{$nombre} <- Despacho\n";
}

// --- Zona de destino del vehículo (Nacionales) -------------------------------------------------
// Locales deduce la zona del maestro de clientes (despacho_clientes.denominacion). Nacionales no
// puede: sus clientes no están en ese maestro y el destino lo define el despachador al armar el
// viaje, no el cliente. Por eso se escribe a mano y se guarda junto a la programación del pedido.
//
// OJO CON EL ORDEN: este bloque va ANTES del de dia_proyectado/cita, que se agregan
// "AFTER zona_destino". Estaba al final del archivo y nunca se notó, porque en la base de
// desarrollo la columna ya existía de una corrida anterior y el ALTER de dia_proyectado
// encontraba su referencia igual. Contra una base vacía —o sea, en el primer despliegue real—
// el script moría con "Unknown column 'zona_destino'".
$existeZona = $pdo->query("SHOW COLUMNS FROM despacho_programacion LIKE 'zona_destino'")->fetch();
if ($existeZona) {
    echo "ya existía columna despacho_programacion.zona_destino\n";
} else {
    $pdo->exec("ALTER TABLE despacho_programacion
                ADD COLUMN zona_destino VARCHAR(120) DEFAULT NULL
                COMMENT 'Zona hacia donde va el vehículo; la escribe Nacionales a mano'
                AFTER placa");
    echo "creada    columna despacho_programacion.zona_destino\n";
}

// --- Día proyectado de despacho y cita ---------------------------------------------------------
// Son las dos últimas columnas del informe de Pedidos en Excel, que hasta ahora se escribían a
// mano sobre el papel. Van en la programación porque describen el VIAJE, no el pedido.
//
// Las dos son TEXTO LIBRE, tal como se escriben en el Excel:
//   · dia_proyectado: se escribe a mano (pedido del usuario). Empezó siendo DATE, pero el usuario
//     pidió poder rellenarlo manualmente; el modal ofrece los próximos días ya formateados como
//     sugerencia para que no haya que teclearlos, sin impedir escribir otra cosa.
//   · cita: NO es parseable ni aunque se quisiera: hay 15 variantes con cosas como
//     "Miercoles 09:00 am enturnar" y hasta "CONTADO". Un campo de hora perdería justamente lo
//     que hace falta anotar.
//
// Si ya existía dia_proyectado como DATE (de la primera versión), se convierte conservando lo
// cargado: MySQL la pasa a 'AAAA-MM-DD' y el usuario la reescribe cuando la edite.
$columnasProgramacion = [
    'dia_proyectado' => "ALTER TABLE despacho_programacion
                         ADD COLUMN dia_proyectado VARCHAR(60) DEFAULT NULL
                         COMMENT 'Día en que se proyecta despachar el viaje, texto libre (ej. Lunes 24 De Agosto)'
                         AFTER zona_destino",
    'cita'           => "ALTER TABLE despacho_programacion
                         ADD COLUMN cita VARCHAR(60) DEFAULT NULL
                         COMMENT 'Cita con el cliente, texto libre (ej. Miercoles 07:00 am enturnar)'
                         AFTER dia_proyectado",
];
foreach ($columnasProgramacion as $columna => $sqlColumna) {
    $existe = $pdo->query("SHOW COLUMNS FROM despacho_programacion LIKE " . $pdo->quote($columna))->fetch();
    if ($existe) {
        // La primera versión de dia_proyectado era DATE. Si quedó así de una instalación previa se
        // convierte a texto: MySQL pasa las fechas a 'AAAA-MM-DD' sin perder nada.
        if ($columna === 'dia_proyectado' && stripos($existe['Type'], 'date') === 0) {
            $pdo->exec("ALTER TABLE despacho_programacion
                        MODIFY COLUMN dia_proyectado VARCHAR(60) DEFAULT NULL
                        COMMENT 'Día en que se proyecta despachar el viaje, texto libre (ej. Lunes 24 De Agosto)'");
            echo "convertida columna despacho_programacion.dia_proyectado: DATE -> VARCHAR(60)\n";
            continue;
        }
        echo "ya existía columna despacho_programacion.{$columna}\n";
        continue;
    }
    $pdo->exec($sqlColumna);
    echo "creada    columna despacho_programacion.{$columna}\n";
}

// --- Zona de destino congelada en el Formato A -------------------------------------------------
// El Formato A congela lo que había al momento de registrarlo, porque el corte se reemplaza a
// diario y la hoja tiene que seguir describiendo lo que se cargó ese día. La zona de destino vive
// en despacho_programacion, que también se borra al rehacer el flujo: si la hoja la leyera de ahí,
// reimprimir un formato viejo saldría sin zona. Por eso se copia acá al crearlo.
$existeZonaFa = $pdo->query("SHOW COLUMNS FROM despacho_formato_a LIKE 'zona_destino'")->fetch();
if ($existeZonaFa) {
    echo "ya existía columna despacho_formato_a.zona_destino\n";
} else {
    $pdo->exec("ALTER TABLE despacho_formato_a
                ADD COLUMN zona_destino VARCHAR(120) DEFAULT NULL
                COMMENT 'Zona de destino copiada de la programación al registrar el formato'
                AFTER tipo_vehiculo");
    echo "creada    columna despacho_formato_a.zona_destino\n";
}

// --- El maestro de clientes deja de ser uno solo -----------------------------------------------
// La llave primaria era `deudor` a secas, lo que asumía UN maestro para toda la empresa. No lo es:
// Nacionales y Locales manejan cada uno su propio archivo de SAP y 3.081 códigos de cliente están
// en los dos, con datos distintos (otra zona, otro vendedor). Con la llave vieja, importar el
// archivo de Nacionales habría hecho UPDATE sobre las filas de Locales: les habría pisado los
// datos y, como el UPSERT no toca tipo_despacho, las filas seguirían marcadas 'Locales' y
// Nacionales igual no vería nada. La llave pasa a ser (deudor, tipo_despacho).
$pkClientes = $pdo->query("SHOW KEYS FROM despacho_clientes WHERE Key_name = 'PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);
if (count($pkClientes) >= 2) {
    echo "ya existía llave (deudor, tipo_despacho) en despacho_clientes\n";
} else {
    // tipo_despacho entra en la llave primaria, así que no puede admitir NULL. Lo que esté sin
    // marcar es del histórico de Locales, igual que en la migración de más arriba.
    $sinTipo = $pdo->exec("UPDATE despacho_clientes SET tipo_despacho = 'Locales' WHERE tipo_despacho IS NULL OR tipo_despacho = ''");
    $pdo->exec("ALTER TABLE despacho_clientes
                MODIFY COLUMN tipo_despacho VARCHAR(20) NOT NULL DEFAULT 'Locales'");
    $pdo->exec("ALTER TABLE despacho_clientes DROP PRIMARY KEY, ADD PRIMARY KEY (deudor, tipo_despacho)");
    echo "cambiada  llave primaria de despacho_clientes -> (deudor, tipo_despacho)";
    echo $sinTipo > 0 ? " ({$sinTipo} fila(s) sin tipo marcadas como Locales)\n" : "\n";
}

// (La columna despacho_programacion.zona_destino se crea más arriba, junto antes de
// dia_proyectado/cita, que la necesitan para su cláusula AFTER.)

// --- Permiso propio para "Llevar a Picking" ----------------------------------------------------
// El botón vive en el detalle de una posición y hace dos cosas: saca la estiba Y borra el registro
// de Administrar Productos. Antes se apoyaba en `productos_eliminar`, pero ese permiso es el MISMO
// que habilita el botón de borrar del catálogo de productos: dárselo a Control De Almacenamiento
// para que pudiera mandar estibas a picking le habría abierto también el borrado de productos, que
// es mucho más de lo que la tarea necesita. Por eso la acción tiene su propio permiso.
//
// Va acá y no en un script aparte porque este es el único seeder del proyecto y ya se corre en el
// servidor; un segundo script sería una cosa más que olvidar en el despliegue.
$pdo->prepare("INSERT IGNORE INTO permisos (nombre_permiso, descripcion) VALUES (?, ?)")
    ->execute(['posiciones_llevar_a_picking',
               'Usar "Llevar a Picking" en el detalle de una posición (saca la estiba y borra su registro de productos)']);
$pdo->prepare(
    "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso)
     SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
     WHERE p.nombre_permiso = 'posiciones_llevar_a_picking' AND r.id_rol IN (1, 3)"
)->execute();
echo "permiso   posiciones_llevar_a_picking -> Administrador y Control De Almacenamiento\n";

echo "\nListo.\n";
