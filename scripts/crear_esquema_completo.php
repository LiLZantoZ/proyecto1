<?php
// scripts/crear_esquema_completo.php
// ÚNICO punto de entrada para levantar la base de datos desde cero.
//
//   C:\xampp\php\php.exe scripts\crear_esquema_completo.php
//
// Qué hace, en este orden:
//   1. Crea las 23 tablas del núcleo (usuarios, roles, permisos, productos, posiciones,
//      inventario, tienda, notificaciones, trazabilidad, conciliador...).
//   2. Siembra roles y permisos con el reparto por rol que usa el sistema.
//   3. Llama a crear_tablas_despacho.php (8 tablas del módulo Despacho + sus permisos).
//   4. Llama a crear_tabla_chatbot.php (historial del chatbot).
//
// POR QUÉ EXISTE ESTE ARCHIVO
// Hasta ahora el esquema del núcleo no estaba en ninguna parte del repositorio: vivía
// únicamente en el MySQL de la máquina de desarrollo. Como los volcados .sql están en
// .gitignore (y con razón: son datos reales de clientes y pedidos), una copia recién
// clonada no tenía forma de levantar la base. Con este script sí.
//
// Es idempotente: CREATE TABLE IF NOT EXISTS e INSERT IGNORE en todo. Correrlo sobre una
// base que ya existe no toca ni un dato — es la forma de verificar que no falta nada.
//
// Si mañana se agrega una tabla o una columna: agregarla ACÁ también. Este archivo es la
// definición de la base, no una foto de un día.

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../config/config.php';

echo "== Esquema del núcleo ==\n";

// ==============================================================================================
// TABLAS
// El orden importa: una tabla no puede referenciar por clave foránea a otra que todavía no
// existe. Por eso primero van las que otras necesitan (roles, usuarios, productos, posiciones)
// y al final las que solo dependen (detalles, movimientos, historiales).
// ==============================================================================================

$tablas['roles'] = "
    CREATE TABLE IF NOT EXISTS roles (
        `id_rol` int(11) NOT NULL AUTO_INCREMENT,
        `nombre_rol` varchar(100) NOT NULL,
        `descripcion` text DEFAULT NULL,
        PRIMARY KEY (`id_rol`),
        UNIQUE KEY `nombre_rol` (`nombre_rol`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['permisos'] = "
    CREATE TABLE IF NOT EXISTS permisos (
        `id_permiso` int(11) NOT NULL AUTO_INCREMENT,
        `nombre_permiso` varchar(100) NOT NULL,
        `descripcion` text DEFAULT NULL,
        PRIMARY KEY (`id_permiso`),
        UNIQUE KEY `nombre_permiso` (`nombre_permiso`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['rolespermisos'] = "
    CREATE TABLE IF NOT EXISTS rolespermisos (
        `id_rol` int(11) NOT NULL,
        `id_permiso` int(11) NOT NULL,
        PRIMARY KEY (`id_rol`,`id_permiso`),
        KEY `id_permiso` (`id_permiso`),
        CONSTRAINT `rolespermisos_ibfk_1` FOREIGN KEY (`id_rol`) REFERENCES `roles` (`id_rol`) ON DELETE CASCADE,
        CONSTRAINT `rolespermisos_ibfk_2` FOREIGN KEY (`id_permiso`) REFERENCES `permisos` (`id_permiso`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['usuarios'] = "
    CREATE TABLE IF NOT EXISTS usuarios (
        `id_usuario` int(11) NOT NULL AUTO_INCREMENT,
        `nombre_usuario` varchar(255) NOT NULL,
        `cedula_usuario` varchar(20) NOT NULL,
        `contrasena_usuario` varchar(255) NOT NULL,
        `estado` enum('Activo','Inactivo','Otro') DEFAULT 'Activo',
        `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
        `fecha_ultimo_acceso` timestamp NULL DEFAULT NULL,
        `id_rol` int(11) DEFAULT NULL,
        `imagen_url_Usuario` varchar(255) DEFAULT NULL,
        `nombreCompleto` varchar(255) DEFAULT NULL,
        `telefono_usuario` varchar(15) DEFAULT NULL,
        `token_expiracion` datetime DEFAULT NULL,
        `token_recuperacion` varchar(255) DEFAULT NULL,
        `tipo_despacho` varchar(20) DEFAULT NULL COMMENT 'Nacionales o Locales; solo aplica al rol Despacho',
        PRIMARY KEY (`id_usuario`),
        UNIQUE KEY `cedula_usuario` (`cedula_usuario`),
        KEY `id_rol` (`id_rol`),
        CONSTRAINT `usuarios_ibfk_1` FOREIGN KEY (`id_rol`) REFERENCES `roles` (`id_rol`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['colaboradores'] = "
    CREATE TABLE IF NOT EXISTS colaboradores (
        `id_colaborador` int(11) NOT NULL AUTO_INCREMENT,
        `nombre` varchar(150) NOT NULL,
        `cargo` varchar(100) DEFAULT NULL,
        `activo` tinyint(1) NOT NULL DEFAULT 1,
        `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id_colaborador`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['catalogo_sku'] = "
    CREATE TABLE IF NOT EXISTS catalogo_sku (
        `sku` varchar(20) NOT NULL,
        `nombre_producto` varchar(255) NOT NULL,
        `cont_neto` varchar(255) DEFAULT NULL,
        `negocio` varchar(100) DEFAULT NULL,
        `marca` varchar(100) DEFAULT NULL,
        `unidades_por_caja` int(11) DEFAULT NULL,
        `cajas_por_estiba` int(11) DEFAULT NULL,
        `unidades_por_estiba` int(11) DEFAULT NULL,
        `fecha_actualizacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        `largo_cm` decimal(10,2) DEFAULT NULL,
        `ancho_cm` decimal(10,2) DEFAULT NULL,
        `alto_cm` decimal(10,2) DEFAULT NULL,
        `peso_bruto_kg` decimal(10,3) DEFAULT NULL,
        `volumen_cm3` decimal(16,5) DEFAULT NULL,
        `volumen_m3` decimal(16,10) DEFAULT NULL,
        `ean13` varchar(20) DEFAULT NULL COMMENT 'EAN 13 de BD Productos',
        `peso_neto_g` decimal(12,3) DEFAULT NULL COMMENT 'Peso neto en gramos por pieza',
        PRIMARY KEY (`sku`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['productos'] = "
    CREATE TABLE IF NOT EXISTS productos (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `Sku` int(11) NOT NULL,
        `nombre_producto` varchar(255) NOT NULL,
        -- El lote puede faltar: un producto entra al catálogo antes de tenerlo (en control
        -- de calidad, bloqueado). Todo el módulo de Productos lo trata como opcional.
        `lote` varchar(255) DEFAULT NULL,
        `fecha_vencimiento` date DEFAULT NULL,
        `estado` varchar(50) NOT NULL DEFAULT 'Disponible',
        `cont_neto` varchar(255) DEFAULT NULL,
        `fecha_creacion` datetime DEFAULT current_timestamp(),
        `origen` varchar(30) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_sku` (`Sku`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['posiciones'] = "
    CREATE TABLE IF NOT EXISTS posiciones (
        `id_posicion` int(11) NOT NULL AUTO_INCREMENT,
        `ubicacion` varchar(50) NOT NULL,
        `pasillo` varchar(10) DEFAULT NULL,
        `seccion_fisica` varchar(10) DEFAULT NULL,
        `id_producto` int(11) DEFAULT NULL,
        `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
        `fecha_ultimo_acceso` timestamp NULL DEFAULT NULL,
        `estado` enum('Bloqueado','Activo','Disponible','Ocupado') DEFAULT 'Disponible',
        PRIMARY KEY (`id_posicion`),
        UNIQUE KEY `uq_ubicacion_pasillo_seccion` (`ubicacion`,`pasillo`,`seccion_fisica`),
        KEY `id_producto` (`id_producto`),
        CONSTRAINT `posiciones_ibfk_1` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`Sku`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['detalle_posiciones'] = "
    CREATE TABLE IF NOT EXISTS detalle_posiciones (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_posicion` int(11) NOT NULL,
        `id_producto` int(11) DEFAULT NULL,
        `sku_producto` varchar(11) NOT NULL,
        `lote` varchar(100) DEFAULT NULL,
        `cantidad_cajas` int(11) DEFAULT NULL,
        `estiba_completa` tinyint(1) NOT NULL DEFAULT 0,
        `fecha_vencimiento` date DEFAULT NULL,
        `observaciones` text DEFAULT NULL,
        `id_usuario_registro` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `fk_detalle_posicion` (`id_posicion`),
        KEY `fk_detalle_producto` (`id_producto`),
        KEY `fk_detalle_usuario_registro` (`id_usuario_registro`),
        CONSTRAINT `fk_detalle_posicion` FOREIGN KEY (`id_posicion`) REFERENCES `posiciones` (`id_posicion`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_detalle_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT `fk_detalle_usuario_registro` FOREIGN KEY (`id_usuario_registro`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['secciones_tienda'] = "
    CREATE TABLE IF NOT EXISTS secciones_tienda (
        `id_seccion` int(11) NOT NULL AUTO_INCREMENT,
        `nombre_seccion` varchar(100) NOT NULL,
        `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id_seccion`),
        UNIQUE KEY `nombre_seccion` (`nombre_seccion`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['posiciones_tienda'] = "
    CREATE TABLE IF NOT EXISTS posiciones_tienda (
        `id_posicion` int(11) NOT NULL AUTO_INCREMENT,
        `id_seccion` int(11) NOT NULL,
        `ubicacion` varchar(50) NOT NULL,
        `estado` enum('Bloqueado','Activo','Disponible','Ocupado') DEFAULT 'Disponible',
        `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
        `fecha_ultimo_acceso` timestamp NULL DEFAULT NULL,
        PRIMARY KEY (`id_posicion`),
        UNIQUE KEY `ubicacion` (`ubicacion`),
        KEY `id_seccion` (`id_seccion`),
        CONSTRAINT `fk_posicion_tienda_seccion` FOREIGN KEY (`id_seccion`) REFERENCES `secciones_tienda` (`id_seccion`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['detalle_posiciones_tienda'] = "
    CREATE TABLE IF NOT EXISTS detalle_posiciones_tienda (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_posicion` int(11) NOT NULL,
        `sku_producto` varchar(11) NOT NULL,
        `id_producto` int(11) DEFAULT NULL,
        `lote` varchar(100) DEFAULT NULL,
        `cantidad_cajas` int(11) DEFAULT NULL,
        `estiba_completa` tinyint(1) NOT NULL DEFAULT 0,
        `fecha_vencimiento` date DEFAULT NULL,
        `observaciones` text DEFAULT NULL,
        `id_usuario_registro` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `id_posicion` (`id_posicion`),
        KEY `id_usuario_registro` (`id_usuario_registro`),
        KEY `fk_detalle_tienda_producto` (`id_producto`),
        CONSTRAINT `fk_detalle_tienda_posicion` FOREIGN KEY (`id_posicion`) REFERENCES `posiciones_tienda` (`id_posicion`) ON DELETE CASCADE,
        CONSTRAINT `fk_detalle_tienda_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT `fk_detalle_tienda_usuario` FOREIGN KEY (`id_usuario_registro`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['conteos_inventario'] = "
    CREATE TABLE IF NOT EXISTS conteos_inventario (
        `id_conteo` int(11) NOT NULL AUTO_INCREMENT,
        `fecha_inicio` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id_conteo`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['asignaciones_conteo'] = "
    CREATE TABLE IF NOT EXISTS asignaciones_conteo (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_conteo` int(11) NOT NULL,
        `pasillo` varchar(10) NOT NULL,
        `seccion_fisica` varchar(10) NOT NULL,
        `numero_conteo` tinyint(1) NOT NULL,
        `id_colaborador` int(11) DEFAULT NULL,
        `id_usuario` int(11) DEFAULT NULL,
        `id_usuario_2` int(11) DEFAULT NULL,
        `completado` tinyint(1) NOT NULL DEFAULT 0,
        `fecha_completado` timestamp NULL DEFAULT NULL,
        `fecha_asignacion` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_asignacion` (`id_conteo`,`pasillo`,`seccion_fisica`,`numero_conteo`),
        KEY `id_colaborador` (`id_colaborador`),
        KEY `fk_asig_usuario` (`id_usuario`),
        KEY `fk_asig_usuario_2` (`id_usuario_2`),
        CONSTRAINT `fk_asig_colaborador` FOREIGN KEY (`id_colaborador`) REFERENCES `colaboradores` (`id_colaborador`) ON DELETE SET NULL,
        CONSTRAINT `fk_asig_conteo` FOREIGN KEY (`id_conteo`) REFERENCES `conteos_inventario` (`id_conteo`) ON DELETE CASCADE,
        CONSTRAINT `fk_asig_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL,
        CONSTRAINT `fk_asig_usuario_2` FOREIGN KEY (`id_usuario_2`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['registros_conteo'] = "
    CREATE TABLE IF NOT EXISTS registros_conteo (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_conteo` int(11) NOT NULL,
        `id_posicion` int(11) NOT NULL,
        `numero_conteo` tinyint(1) NOT NULL,
        `sku_contado` varchar(20) DEFAULT NULL,
        `estibas_contadas` int(11) NOT NULL DEFAULT 0,
        `cajas_contadas` int(11) NOT NULL DEFAULT 0,
        `pzas_calculadas` int(11) NOT NULL DEFAULT 0,
        `id_colaborador` int(11) DEFAULT NULL,
        `pasillo_contado` varchar(20) DEFAULT NULL,
        `id_usuario_registro` int(11) DEFAULT NULL,
        `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_registro` (`id_conteo`,`id_posicion`,`numero_conteo`),
        KEY `id_posicion` (`id_posicion`),
        KEY `id_colaborador` (`id_colaborador`),
        KEY `id_usuario_registro` (`id_usuario_registro`),
        CONSTRAINT `fk_reg_colaborador` FOREIGN KEY (`id_colaborador`) REFERENCES `colaboradores` (`id_colaborador`) ON DELETE SET NULL,
        CONSTRAINT `fk_reg_conteo` FOREIGN KEY (`id_conteo`) REFERENCES `conteos_inventario` (`id_conteo`) ON DELETE CASCADE,
        CONSTRAINT `fk_reg_posicion` FOREIGN KEY (`id_posicion`) REFERENCES `posiciones` (`id_posicion`) ON DELETE CASCADE,
        CONSTRAINT `fk_reg_usuario` FOREIGN KEY (`id_usuario_registro`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['stock_sap'] = "
    CREATE TABLE IF NOT EXISTS stock_sap (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_conteo` int(11) NOT NULL,
        `sku` varchar(20) NOT NULL,
        `descripcion` varchar(255) DEFAULT NULL,
        `stock_total` decimal(14,2) NOT NULL DEFAULT 0.00,
        `valor_unitario` decimal(14,2) DEFAULT NULL,
        `fecha_carga` timestamp NOT NULL DEFAULT current_timestamp(),
        `id_usuario_carga` int(11) DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_stock_conteo_sku` (`id_conteo`,`sku`),
        KEY `id_usuario_carga` (`id_usuario_carga`),
        CONSTRAINT `fk_stock_conteo` FOREIGN KEY (`id_conteo`) REFERENCES `conteos_inventario` (`id_conteo`) ON DELETE CASCADE,
        CONSTRAINT `fk_stock_usuario` FOREIGN KEY (`id_usuario_carga`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['movimientos'] = "
    CREATE TABLE IF NOT EXISTS movimientos (
        `id_movimiento` int(11) NOT NULL AUTO_INCREMENT,
        `id_usuario` int(11) NOT NULL,
        `id_posicion` int(11) NOT NULL,
        `id_producto` int(11) NOT NULL,
        `tipo_movimiento` enum('Ingreso','Salida','Reubicacion') NOT NULL,
        `cantidad` int(11) NOT NULL DEFAULT 1,
        `fecha_movimiento` timestamp NOT NULL DEFAULT current_timestamp(),
        `observaciones` text DEFAULT NULL,
        PRIMARY KEY (`id_movimiento`),
        KEY `id_usuario` (`id_usuario`),
        KEY `id_posicion` (`id_posicion`),
        KEY `id_producto` (`id_producto`),
        CONSTRAINT `movimientos_ibfk_1` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`),
        CONSTRAINT `movimientos_ibfk_2` FOREIGN KEY (`id_posicion`) REFERENCES `posiciones` (`id_posicion`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['notificaciones'] = "
    CREATE TABLE IF NOT EXISTS notificaciones (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_usuario_emisor` int(11) DEFAULT NULL,
        `id_producto` int(11) DEFAULT NULL,
        `id_posicion` int(11) DEFAULT NULL,
        `id_usuario_receptor` int(11) DEFAULT NULL,
        `mensaje` text NOT NULL,
        `leido` tinyint(1) DEFAULT 0,
        `fecha` datetime DEFAULT current_timestamp(),
        `tipo_notificacion` varchar(50) DEFAULT 'interes',
        PRIMARY KEY (`id`),
        KEY `id_usuario_emisor` (`id_usuario_emisor`),
        KEY `id_usuario_receptor` (`id_usuario_receptor`),
        KEY `id_producto` (`id_producto`),
        KEY `id_posicion` (`id_posicion`),
        CONSTRAINT `notificaciones_ibfk_1` FOREIGN KEY (`id_usuario_emisor`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL,
        CONSTRAINT `notificaciones_ibfk_2` FOREIGN KEY (`id_usuario_receptor`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL,
        CONSTRAINT `notificaciones_ibfk_3` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`Sku`) ON DELETE SET NULL,
        CONSTRAINT `notificaciones_ibfk_4` FOREIGN KEY (`id_posicion`) REFERENCES `posiciones` (`id_posicion`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['notificaciones_vencimiento_descartadas'] = "
    CREATE TABLE IF NOT EXISTS notificaciones_vencimiento_descartadas (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_usuario` int(11) NOT NULL,
        `id_producto` int(11) NOT NULL,
        `fecha_descarte` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_usuario_producto` (`id_usuario`,`id_producto`),
        KEY `id_producto` (`id_producto`),
        CONSTRAINT `notificaciones_vencimiento_descartadas_ibfk_1` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE,
        CONSTRAINT `notificaciones_vencimiento_descartadas_ibfk_2` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['historial_actividades'] = "
    CREATE TABLE IF NOT EXISTS historial_actividades (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_usuario` int(11) NOT NULL,
        `modulo` varchar(50) NOT NULL,
        `accion` varchar(255) NOT NULL,
        `detalle` text DEFAULT NULL,
        `fecha_hora` datetime DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `id_usuario` (`id_usuario`),
        -- Es la tabla que más crece del sistema: una fila por acción de cada usuario (10.000 en
        -- el primer mes). Rendimiento y Trazabilidad la consultan SIEMPRE con un rango de fechas,
        -- y con solo el índice de id_usuario eso obligaba a leer todas las filas del usuario y
        -- descartar por fecha en memoria.
        KEY `idx_usuario_fecha` (`id_usuario`, `fecha_hora`),
        -- Para los reportes que NO filtran por usuario (actividad por día de todo el sistema):
        -- así el rango de fechas se resuelve leyendo solo el índice.
        KEY `idx_fecha_hora` (`fecha_hora`),
        CONSTRAINT `historial_actividades_ibfk_1` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['formato_conciliador'] = "
    CREATE TABLE IF NOT EXISTS formato_conciliador (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `fecha` date NOT NULL,
        `sku` int(11) NOT NULL,
        `descripcion` varchar(255) NOT NULL,
        `lote` varchar(50) NOT NULL,
        `fecha_vencimiento` date DEFAULT NULL,
        `cajas` int(11) NOT NULL DEFAULT 0,
        `saldos` int(11) NOT NULL DEFAULT 0,
        `cantidad` int(11) NOT NULL,
        `responsable` varchar(100) NOT NULL,
        `codigo_responsable` int(11) NOT NULL,
        `turno` tinyint(4) NOT NULL,
        `novedades` varchar(255) DEFAULT NULL,
        `estado` varchar(50) NOT NULL DEFAULT 'Disponible',
        `id_usuario_registro` int(11) DEFAULT NULL,
        `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `fk_formato_conciliador_usuario` (`id_usuario_registro`),
        CONSTRAINT `fk_formato_conciliador_usuario` FOREIGN KEY (`id_usuario_registro`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['intentos_login'] = "
    CREATE TABLE IF NOT EXISTS intentos_login (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `ip_address` varchar(45) NOT NULL,
        `intentos` int(11) NOT NULL DEFAULT 1,
        `primer_intento` timestamp NOT NULL DEFAULT current_timestamp(),
        `ultimo_intento` timestamp NOT NULL DEFAULT current_timestamp(),
        `bloqueado_hasta` timestamp NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_ip` (`ip_address`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$tablas['intentos_login_cuenta'] = "
    CREATE TABLE IF NOT EXISTS intentos_login_cuenta (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `cedula_usuario` varchar(45) NOT NULL,
        `intentos` int(11) NOT NULL DEFAULT 1,
        `primer_intento` timestamp NOT NULL DEFAULT current_timestamp(),
        `ultimo_intento` timestamp NOT NULL DEFAULT current_timestamp(),
        `bloqueado_hasta` timestamp NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_cedula` (`cedula_usuario`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";


foreach ($tablas as $nombre => $sql) {
    $pdo->exec($sql);
    echo "tabla     {$nombre}\n";
}

// ==============================================================================================
// ÍNDICES AGREGADOS DESPUÉS
// CREATE TABLE IF NOT EXISTS no toca una tabla que ya existe, así que un índice nuevo no llega
// nunca a las instalaciones viejas por esa vía. Para esas va este bloque, con el mismo patrón
// idempotente que usa crear_tablas_despacho.php: mirar SHOW KEYS antes de crear.
// ==============================================================================================
$indices = [
    // Ver la explicación en el CREATE TABLE de historial_actividades, más arriba.
    ['historial_actividades', 'idx_usuario_fecha', '(id_usuario, fecha_hora)'],
    ['historial_actividades', 'idx_fecha_hora',    '(fecha_hora)'],
];
foreach ($indices as [$tabla, $indice, $columnas]) {
    $existe = $pdo->query("SHOW KEYS FROM {$tabla} WHERE Key_name = " . $pdo->quote($indice))->fetch();
    if ($existe) {
        echo "ya existía índice {$tabla}.{$indice}\n";
        continue;
    }
    $pdo->exec("CREATE INDEX {$indice} ON {$tabla} {$columnas}");
    echo "índice    {$tabla}.{$indice}\n";
}

// ==============================================================================================
// NORMALIZACIÓN: RUTAS DE FOTO DE PERFIL
// Hasta ahora, "Editar Perfil" guardaba la foto con la ruta de instalación adelante
// ('/proyecto_bogeda/public/assets/images/perfil/x.jpg'). Eso mete la ubicación del sitio dentro
// de un DATO: servido desde otra ruta —el servidor de producción, sin ir más lejos— todas esas
// fotos apuntan a una carpeta que no existe. Una de las filas quedó incluso en MAYÚSCULAS, que
// en Windows resuelve igual pero en Linux no.
//
// Se recorta el prefijo para dejar la ruta relativa a la raíz del proyecto, que es lo que
// rutaImagenPerfil() espera y lo que Administrar Usuarios ya guardaba bien. Es idempotente: una
// ruta ya relativa no coincide con el patrón y se queda como está.
// ==============================================================================================
$carpetasDeFotos = ['public/assets/images/perfil/', 'assets/img/uploads/'];
$normalizadas = 0;
foreach ($carpetasDeFotos as $carpeta) {
    $stmt = $pdo->prepare(
        "UPDATE usuarios
            SET imagen_url_Usuario = SUBSTRING(imagen_url_Usuario, LOCATE(:carpeta, imagen_url_Usuario))
          WHERE imagen_url_Usuario LIKE '/%'
            AND LOCATE(:carpeta2, imagen_url_Usuario) > 1"
    );
    $stmt->execute([':carpeta' => $carpeta, ':carpeta2' => $carpeta]);
    $normalizadas += $stmt->rowCount();
}
echo $normalizadas > 0
    ? "normalizadas {$normalizadas} ruta(s) de foto de perfil\n"
    : "rutas de foto de perfil: nada que normalizar\n";

// ==============================================================================================
// SEMILLA: ROLES
// Los id son fijos a propósito. El enrutamiento después del login los compara como enteros
// (public/login.php, modules/login/auth.php, UsuarioController.php y los tres dashboards), así
// que si en una instalación nueva el Administrador quedara con otro id, nadie entraría a su panel.
// ==============================================================================================
$roles = [
    1 => ['Administrativo',            'Acceso a todos los módulos salvo Administrar Usuarios'],
    2 => ['Empleado',                  'Acceso limitado para gestionar creacion de elevadores y acceso a sus funciones'],
    3 => ['Control De Almacenamiento', 'Acceso a la gestión general de ingresar y sacar productos a las posiciones'],
    4 => ['Despacho',                  'Programación y alistamiento de pedidos; en Bodega es de pura consulta'],
    5 => ['Notificador',               'Registra la producción: productos nuevos y Formato Conciliador'],
    6 => ['Administrador',             'Acceso total al sistema, incluida la administración de usuarios'],
    7 => ['Visitante',                 'Proveedores y transportadores: solo agendan y consultan citas de cargue y descargue'],
];
foreach ($roles as $id => $datos) {
    $pdo->prepare("INSERT IGNORE INTO roles (id_rol, nombre_rol, descripcion) VALUES (?, ?, ?)")
        ->execute([$id, $datos[0], $datos[1]]);
    echo "rol       {$id} {$datos[0]}\n";
}

// ==============================================================================================
// SEMILLA: PERMISOS DEL NÚCLEO
// Los del módulo Despacho NO están acá: los siembra crear_tablas_despacho.php, junto a las
// tablas que hacen falta para que esos permisos signifiquen algo.
//
// Los id de `permisos` son AUTO_INCREMENT y no se fijan: todo el sistema los busca por
// nombre_permiso (que es UNIQUE), nunca por número. Ver config/permisos.php.
// ==============================================================================================
$permisos = [
    'modulo_usuarios'                 => 'Entrar a Administrar Usuarios y descargar backups de la base de datos',
    'modulo_posiciones'               => 'Entrar a Administrar Posiciones',
    'modulo_productos'                => 'Entrar a Administrar Productos',
    'modulo_tienda'                   => 'Entrar a Administrar Tienda',
    'modulo_inventario'               => 'Entrar a Confirmación de Inventario',
    'modulo_trazabilidad'             => 'Entrar a Trazabilidad',
    'modulo_rendimiento'              => 'Entrar a Rendimiento',
    'modulo_notificaciones'           => 'Entrar a la pantalla de Notificaciones',
    'modulo_formato_conciliador'      => 'Entrar a Formato Conciliador',
    'posiciones_crear'                => 'Crear posiciones nuevas en Bodega',
    'posiciones_eliminar'             => 'Eliminar posiciones de Bodega',
    'posiciones_editar_detalle'       => 'Editar una estiba ya registrada en una posición',
    'posiciones_mover_estibas'        => 'Ingresar o sacar estibas de una posición',
    'posiciones_llevar_a_picking'     => 'Usar "Llevar a Picking" en el detalle de una posición (saca la estiba y borra su registro de productos)',
    'productos_escribir'              => 'Crear y editar productos y el catálogo de SKU',
    'productos_eliminar'              => 'Eliminar productos del catálogo',
    'productos_exportar'              => 'Descargar el Excel de Administrar Productos',
    'productos_ver_kardex'            => 'Ver el Kardex (historial de movimientos) de un producto',
    'productos_ver_posicion'          => 'Ver la columna Posición Asignada en Administrar Productos',
    'inventario_editar_conteo'        => 'Editar o eliminar un conteo de inventario ya guardado',
    'notificaciones_vencimiento'      => 'Ver las alertas de productos vencidos o próximos a vencer',
    'notificaciones_productos_nuevos' => 'Ver en Notificaciones los productos nuevos pendientes de registrar en el Formato Conciliador',
];
foreach ($permisos as $nombre => $descripcion) {
    $pdo->prepare("INSERT IGNORE INTO permisos (nombre_permiso, descripcion) VALUES (?, ?)")
        ->execute([$nombre, $descripcion]);
}
echo "permisos  " . count($permisos) . " del núcleo\n";

// ==============================================================================================
// SEMILLA: QUÉ PUEDE CADA ROL
// Esta lista es la respuesta a "¿qué ve este rol?" — antes solo se podía averiguar consultando
// la base de datos de la máquina de desarrollo.
//
// El rol 4 (Despacho) no figura acá: sus permisos son todos del módulo Despacho y los otorga
// crear_tablas_despacho.php, incluida la consulta de Bodega en solo lectura.
// ==============================================================================================
$permisosPorRol = [
    // Administrativo: todo el núcleo MENOS administrar usuarios. Ese permiso abre la pantalla
    // de cuentas y además deja descargar el backup completo de la base, así que es justo la
    // línea que lo separa del Administrador de verdad (el rol 6, que recibe todo más abajo).
    1 => array_values(array_diff(array_keys($permisos), ['modulo_usuarios'])),

    // Empleado: consulta de Bodega, sin crear ni borrar nada.
    2 => [
        'modulo_posiciones', 'modulo_productos', 'modulo_notificaciones',
        'productos_exportar', 'productos_ver_posicion', 'notificaciones_vencimiento',
    ],

    // Control De Almacenamiento (el "elevador"): mueve estibas de verdad, pero no administra
    // el catálogo ni crea posiciones.
    3 => [
        'modulo_posiciones', 'modulo_productos', 'modulo_notificaciones',
        'posiciones_mover_estibas', 'posiciones_llevar_a_picking',
        'productos_exportar', 'productos_ver_posicion', 'notificaciones_vencimiento',
    ],

    // El rol 7 (Visitante) NO figura acá y no es un olvido: no recibe ningún permiso. Las dos
    // pantallas a las que entra son públicas, así que su cuenta no abre nada cerrado — le da
    // un panel con las dos juntas. Sin permisos, cada requierePermiso() lo rebota solo.

    // Notificador: registra la producción del día. Crea y EDITA productos, pero no los elimina,
    // no ve el Kardex y no entra a Posiciones (ver modules/productos/views/productos.php, que
    // dibuja los botones Agregar/Editar contra productos_escribir).
    5 => [
        'modulo_productos', 'modulo_notificaciones', 'modulo_formato_conciliador',
        'productos_escribir', 'notificaciones_productos_nuevos',
    ],
];
foreach ($permisosPorRol as $idRol => $lista) {
    foreach ($lista as $nombre) {
        $pdo->prepare(
            "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso)
             SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
             WHERE p.nombre_permiso = ? AND r.id_rol = ?"
        )->execute([$nombre, $idRol]);
    }
    echo "permisos  rol {$idRol} -> " . count($lista) . "\n";
}

// ==============================================================================================
// MÓDULOS QUE TRAEN SU PROPIO ESQUEMA
// Se llaman desde acá para que levantar la base sea UN comando y no tres que se puedan olvidar.
// Los dos ya traen su propia guarda de CLI y su propio require_once de config.php, que no
// vuelve a conectar.
// ==============================================================================================
echo "\n== Módulo Despacho ==\n";
require __DIR__ . '/crear_tablas_despacho.php';

echo "\n== Chatbot ==\n";
require __DIR__ . '/crear_tabla_chatbot.php';

// Tabla del módulo de Citas (agendamiento de cargue y descargue) y su permiso
define('EJECUTADO_DESDE_INSTALADOR', true);
require __DIR__ . '/crear_tabla_citas.php';

// La campana y la pantalla de Notificaciones son de todos los roles internos; lo que cada quien
// ve adentro lo deciden los otros permisos. Va acá abajo porque necesita que los roles y el
// permiso ya estén sembrados.
require __DIR__ . '/notificaciones_para_todos_los_roles.php';

// ==============================================================================================
// EL ADMINISTRADOR RECIBE TODO
// Va acá abajo, después de que cada módulo sembró los suyos, y por barrido de la tabla entera en
// vez de con una lista escrita a mano: "acceso a todo" es literalmente eso, y una lista habría
// que acordarse de ampliarla cada vez que un módulo nuevo agregue un permiso.
//
// Si algún día se siembra un permiso DESPUÉS de esta línea, hay que repetir este INSERT o el
// Administrador se quedaría sin él.
// ==============================================================================================
$pdo->exec("INSERT IGNORE INTO rolespermisos (id_rol, id_permiso) SELECT 6, id_permiso FROM permisos");
echo "\npermisos  rol 6 (Administrador) -> los " . $pdo->query('SELECT COUNT(*) FROM permisos')->fetchColumn() . " que existen\n";
echo "\n== Base de datos lista ==\n";

// La base queda completa pero SIN usuarios, y no hay pantalla de registro: los usuarios los
// da de alta un Administrador, así que en una instalación nueva nadie podría entrar.
$hayAdmin = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE id_rol = 6 AND estado = 'Activo'")->fetchColumn();
if ($hayAdmin === 0) {
    echo "\nFalta el primer usuario. Creá el Administrador con:\n";
    echo "  php scripts/crear_usuario_admin.php\n";
}
