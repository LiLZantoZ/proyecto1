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

echo "\nListo.\n";
