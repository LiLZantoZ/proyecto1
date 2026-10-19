<?php
// tests/Support/TestDataFactory.php
// Crea y borra datos de prueba desechables directamente contra la BD real
// (proyecto_bodega), siempre marcados con el prefijo "test_auto_" para poder
// identificarlos y barrerlos sin tocar nada real.

final class TestDataFactory {
    // Contraseña conocida en texto plano para todos los usuarios de prueba que crea esta fábrica
    public const CONTRASENA_PRUEBA = 'TestPass123';

    public static function crearUsuarioPrueba(PDO $pdo, int $idRol, string $nombreCompleto = 'Usuario De Prueba'): array {
        $cedula = 'test_auto_' . random_int(10000000, 99999999);
        $hash = password_hash(self::CONTRASENA_PRUEBA, PASSWORD_DEFAULT);
        $nombreUsuario = 'test_auto_' . substr($cedula, -8);

        $stmt = $pdo->prepare(
            "INSERT INTO usuarios (nombre_usuario, cedula_usuario, contrasena_usuario, estado, id_rol, nombreCompleto, telefono_usuario)
             VALUES (:nombre_usuario, :cedula, :hash, 'Activo', :id_rol, :nombre_completo, '0000000000')"
        );
        $stmt->execute([
            ':nombre_usuario'  => $nombreUsuario,
            ':cedula'          => $cedula,
            ':hash'            => $hash,
            ':id_rol'          => $idRol,
            ':nombre_completo' => $nombreCompleto,
        ]);

        return [
            'id_usuario' => (int) $pdo->lastInsertId(),
            'cedula'     => $cedula,
            'contrasena' => self::CONTRASENA_PRUEBA,
        ];
    }

    // Usuario del rol Despacho (4) con su tipo: 'Nacionales' o 'Locales'. El tipo es lo que
    // decide qué datos ve, así que las pruebas de separación necesitan poder fijarlo.
    public static function crearUsuarioDespacho(PDO $pdo, string $tipoDespacho): array {
        $usuario = self::crearUsuarioPrueba($pdo, 4, "Despacho {$tipoDespacho} De Prueba");
        $pdo->prepare("UPDATE usuarios SET tipo_despacho = ? WHERE id_usuario = ?")
            ->execute([$tipoDespacho, $usuario['id_usuario']]);
        $usuario['tipo_despacho'] = $tipoDespacho;
        return $usuario;
    }

    // Un juego completo de datos de despacho de UN tipo: cliente, línea de corte, programación
    // y vehículo. Todo con marcas 'test_auto_' y valores únicos por corrida, para que dos juegos
    // (uno de Nacionales y otro de Locales) no se pisen y se pueda afirmar sin ambigüedad
    // "esta referencia es de Locales y NO debe aparecerle a Nacionales".
    public static function crearDatosDespacho(PDO $pdo, string $tipoDespacho): array {
        $sufijo     = random_int(10000000, 99999999);
        $deudor     = 'ta' . $sufijo;                          // deudor es VARCHAR(20): no entra el prefijo largo
        $referencia = 'test_auto_ref' . $sufijo;               // VARCHAR(40)
        $placa      = 'test_auto_' . substr((string) $sufijo, 0, 6); // VARCHAR(20)
        $material   = 'ta' . $sufijo;                          // VARCHAR(20)

        $pdo->prepare(
            "INSERT INTO despacho_clientes (deudor, tipo_despacho, nombre1, nombre2, poblacion, denominacion)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$deudor, $tipoDespacho, 'test_auto_cliente_' . $sufijo,
                    'test_auto_cliente_' . $sufijo, 'test_auto_pueblo', 'test_auto_zona']);

        $pdo->prepare(
            "INSERT INTO despacho_corte (solicitante, razon_social, material, texto_breve, cantidad,
                                         referencia, parte, tipo_despacho, creado_el)
             VALUES (?, ?, ?, ?, 100, ?, '', ?, CURDATE())"
        )->execute([$deudor, 'test_auto_cliente_' . $sufijo, $material,
                    'test_auto_producto', $referencia, $tipoDespacho]);
        $idCorte = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO despacho_vehiculos (placa, tipo, capacidad_kg, activo, tipo_despacho)
             VALUES (?, 'Turbo', 5000, 1, ?)"
        )->execute([$placa, $tipoDespacho]);
        $idVehiculo = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO despacho_programacion (referencia, parte, placa, zona_destino,
                                                cantidad_vehiculos, despachado, tipo_despacho)
             VALUES (?, '', ?, 'test_auto_zona', 1, 0, ?)"
        )->execute([$referencia, $placa, $tipoDespacho]);
        $idProgramacion = (int) $pdo->lastInsertId();

        return compact('deudor', 'referencia', 'placa', 'material',
                       'idCorte', 'idVehiculo', 'idProgramacion') + ['tipo_despacho' => $tipoDespacho];
    }

    public static function borrarDatosDespacho(PDO $pdo, array $datos): void {
        $pdo->prepare("DELETE FROM despacho_programacion WHERE id_programacion = ?")->execute([$datos['idProgramacion']]);
        $pdo->prepare("DELETE FROM despacho_corte WHERE id_corte = ?")->execute([$datos['idCorte']]);
        $pdo->prepare("DELETE FROM despacho_vehiculos WHERE id_vehiculo = ?")->execute([$datos['idVehiculo']]);
        $pdo->prepare("DELETE FROM despacho_clientes WHERE deudor = ? AND tipo_despacho = ?")
            ->execute([$datos['deudor'], $datos['tipo_despacho']]);
    }

    public static function crearPosicionPrueba(PDO $pdo): array {
        $ubicacion = 'test_auto_' . random_int(100000, 999999);
        $stmt = $pdo->prepare("INSERT INTO posiciones (ubicacion, estado) VALUES (:ubicacion, 'Disponible')");
        $stmt->execute([':ubicacion' => $ubicacion]);

        return [
            'id_posicion' => (int) $pdo->lastInsertId(),
            'ubicacion'   => $ubicacion,
        ];
    }

    // Un SKU real del catálogo (agregar_detalle en Posiciones exige que el SKU exista ahí, ver
    // model_posiciones.php) que hoy NO tiene ninguna fila en `productos` — así, cuando la prueba
    // llama a "Agregar Estiba", el producto enlazado que se crea automáticamente (y su eventual
    // movimiento de Kardex) son 100% de esta corrida, sin cruzarse con historial real de otro SKU
    // que ya existiera. Si se pidiera un SKU que YA tiene movimientos reales, la fila de producto
    // que crea la prueba quedaría atrapada para siempre por el mismo bloqueo de integridad que
    // 'tiene_kardex' en eliminarProducto() (movimientos.id_producto -> productos.Sku, por VALOR,
    // no por fila puntual — bloquea aunque haya otras filas con ese mismo Sku).
    // Se excluyen los SKU que no son un código de producto real ('0' y el vacío). El catálogo
    // tiene una fila con sku='0' y nombre='0' —basura de alguna importación vieja, sin ninguna
    // referencia en el resto de las tablas— y devolverla rompía cuatro pruebas de una forma que no
    // se entiende mirando el error: `agregar_detalle` contesta `error=vacio` y no
    // `sku_no_catalogado`, porque en PHP `empty('0')` es true y el chequeo de campos obligatorios
    // da el SKU por no enviado.
    //
    // Estuvo tapado mientras el SKU '0' tenía filas en `productos` (el NOT IN lo descartaba). Al
    // quedar sin ellas pasó a ser el primer "libre" de la lista y empezó a salir elegido.
    public static function obtenerSkuRealExistente(PDO $pdo): ?string {
        $sku = $pdo->query(
            "SELECT sku FROM catalogo_sku
             WHERE sku IS NOT NULL AND TRIM(sku) <> '' AND TRIM(sku) <> '0'
               AND sku NOT IN (SELECT DISTINCT Sku FROM productos)
             ORDER BY sku
             LIMIT 1"
        )->fetchColumn();
        return $sku !== false ? (string) $sku : null;
    }

    // Desde 2026-08-19 una estiba solo se puede ubicar en una posición si ese producto exacto
    // (SKU + lote + vencimiento) está registrado en el Formato Conciliador, y como máximo tantas
    // veces como registros tenga ahí (ver cupoConciliador() en model_posiciones.php). Cualquier
    // prueba que llame a 'agregar_detalle' necesita crear antes ese cupo.
    // Devuelve los ids creados para poder borrarlos en el tearDown.
    public static function crearCupoConciliador(PDO $pdo, $sku, string $lote, ?string $fechaVencimiento, int $cantidadEstibas = 1): array {
        $ids = [];
        $stmt = $pdo->prepare(
            "INSERT INTO formato_conciliador
                (fecha, sku, descripcion, lote, fecha_vencimiento, cajas, saldos, cantidad,
                 responsable, codigo_responsable, turno, novedades, estado)
             VALUES (CURDATE(), :sku, 'Cupo de prueba', :lote, :fecha, 1, 0, 1,
                     'Prueba', 99, 1, '', 'Disponible')"
        );

        for ($i = 0; $i < $cantidadEstibas; $i++) {
            $stmt->execute([':sku' => $sku, ':lote' => $lote, ':fecha' => $fechaVencimiento]);
            $ids[] = (int) $pdo->lastInsertId();
        }
        return $ids;
    }

    public static function borrarCupoConciliador(PDO $pdo, array $ids): void {
        if (!$ids) {
            return;
        }
        $marcadores = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM formato_conciliador WHERE id IN ({$marcadores})")->execute($ids);
    }

    // Borra cualquier fila de `productos` con este Sku exacto. Se usa junto con
    // obtenerSkuRealExistente() (que garantiza el Sku NO tenía ninguna fila en productos antes de
    // la prueba), como respaldo de borrarPosicion(): si la prueba llama a "Sacar Estiba"
    // (eliminar_detalle) antes de su propio tearDown, el enlace detalle_posiciones.id_producto que
    // borrarPosicion() necesita para encontrar la fila ya no existe en ese momento — pero como el
    // Sku es exclusivo de esta corrida, borrar por Sku sigue siendo seguro.
    public static function borrarProductoPorSku(PDO $pdo, $sku): void {
        try {
            $pdo->prepare("DELETE FROM productos WHERE Sku = ?")->execute([$sku]);
        } catch (PDOException $e) {
            // bloqueado por Kardex (ver 'tiene_kardex' en eliminarProducto()); se deja huérfano
        }
    }

    public static function borrarUsuario(PDO $pdo, int $idUsuario): void {
        $pdo->prepare("DELETE FROM movimientos WHERE id_usuario = ?")->execute([$idUsuario]);
        $pdo->prepare("DELETE FROM notificaciones WHERE id_usuario_receptor = ? OR id_usuario_emisor = ?")->execute([$idUsuario, $idUsuario]);
        $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = ?")->execute([$idUsuario]);
    }

    public static function borrarPosicion(PDO $pdo, int $idPosicion): void {
        // agregar_detalle (Posiciones) ahora crea su propia fila en `productos` enlazada por
        // id_producto (ver model_posiciones.php) — hay que borrarla también, si existe.
        $stmt = $pdo->prepare("SELECT id_producto FROM detalle_posiciones WHERE id_posicion = ? AND id_producto IS NOT NULL");
        $stmt->execute([$idPosicion]);
        $idsProducto = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // detalle_posiciones y movimientos tienen FK a posiciones sin ON DELETE CASCADE en
        // movimientos, así que hay que borrar en orden para no chocar con la FK. Los movimientos
        // de ESTA posición se borran primero: si no, todavía referencian el Sku del producto que
        // se va a borrar más abajo y esa fila queda atrapada por el mismo motivo que
        // 'tiene_kardex' en eliminarProducto() (movimientos.id_producto -> productos.Sku).
        $pdo->prepare("DELETE FROM movimientos WHERE id_posicion = ?")->execute([$idPosicion]);
        $pdo->prepare("DELETE FROM detalle_posiciones WHERE id_posicion = ?")->execute([$idPosicion]);
        $pdo->prepare("DELETE FROM posiciones WHERE id_posicion = ?")->execute([$idPosicion]);

        // Si igual queda bloqueada (ej. otra prueba insertó un movimiento para el mismo Sku desde
        // otra posición), no tumbar la limpieza por eso — es exactamente el comportamiento real
        // que ya documentamos (eliminarProducto() devuelve 'tiene_kardex' en ese caso).
        foreach ($idsProducto as $idProducto) {
            try {
                $pdo->prepare("DELETE FROM productos WHERE id = ?")->execute([$idProducto]);
            } catch (PDOException $e) {
                // se deja la fila huérfana; no es un fallo de la prueba en sí
            }
        }
    }

    // Barrido de seguridad: borra CUALQUIER dato con el prefijo "test_auto_" que haya
    // quedado suelto (ej. una corrida anterior que se cortó antes de su tearDown()).
    public static function limpiarTodo(PDO $pdo): void {
        $pdo->exec("DELETE FROM movimientos WHERE id_posicion IN (SELECT id_posicion FROM posiciones WHERE ubicacion LIKE 'test_auto_%')");
        // movimientos.id_usuario también tiene FK a usuarios (sin ON DELETE) — hay que
        // limpiar por ahí también, no solo por posición, antes de poder borrar el usuario.
        $pdo->exec("DELETE FROM movimientos WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE cedula_usuario LIKE 'test_auto_%')");
        // Productos creados automáticamente por agregar_detalle para posiciones de prueba
        // (enlazados por id_producto) — se borran antes que el detalle que los enlazaba. Uno por
        // uno y con try/catch: si alguno quedó con Kardex de OTRA prueba/posición, no debe tumbar
        // el resto del barrido (mismo caso que 'tiene_kardex' en eliminarProducto()).
        $idsProductoSueltos = $pdo->query(
            "SELECT id_producto FROM detalle_posiciones
             WHERE id_posicion IN (SELECT id_posicion FROM posiciones WHERE ubicacion LIKE 'test_auto_%')
               AND id_producto IS NOT NULL"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($idsProductoSueltos as $idProducto) {
            try {
                $pdo->prepare("DELETE FROM productos WHERE id = ?")->execute([$idProducto]);
            } catch (PDOException $e) {
                // se deja la fila huérfana
            }
        }
        $pdo->exec("DELETE FROM detalle_posiciones WHERE id_posicion IN (SELECT id_posicion FROM posiciones WHERE ubicacion LIKE 'test_auto_%')");
        $pdo->exec("DELETE FROM posiciones WHERE ubicacion LIKE 'test_auto_%'");
        // Las posiciones del plano (PlanoPosicionesTest) no pueden llevar el prefijo en la
        // ubicación: tienen que respetar el formato de coordenadas que la prueba ejercita
        // (`ZZM1N1A1`). Lo llevan en el pasillo, que es varchar(10) y entra justo.
        $pdo->exec("DELETE FROM posiciones WHERE pasillo = 'test_auto_'");
        $pdo->exec("DELETE FROM intentos_login_cuenta WHERE cedula_usuario LIKE 'test_auto_%'");

        // Datos del módulo Despacho (ver crearDatosDespacho). Se barre siempre por una columna
        // que lleve el prefijo completo 'test_auto_' — nunca por algo que pueda coincidir con un
        // dato real. La placa, por ejemplo, se genera como 'test_auto_NNNNNN' justamente para
        // esto: barrer por un patrón de placa creíble ('TA%') podría borrar un camión de verdad.
        // El deudor no puede llevar el prefijo (la columna es VARCHAR(20)), así que los clientes
        // se barren por nombre1, que sí lo lleva.
        // Controles de despacho de prueba (DocumentosHistorialTest). El detalle y los productos
        // se van en cascada.
        $pdo->exec("DELETE FROM despacho_formato_a WHERE placa LIKE 'test_auto_%'");
        $pdo->exec("DELETE FROM despacho_programacion WHERE referencia LIKE 'test_auto_%'");
        $pdo->exec("DELETE FROM despacho_corte WHERE referencia LIKE 'test_auto_%'");
        $pdo->exec("DELETE FROM despacho_vehiculos WHERE placa LIKE 'test_auto_%'");
        $pdo->exec("DELETE FROM despacho_clientes WHERE nombre1 LIKE 'test_auto_%'");
        $pdo->exec("DELETE FROM notificaciones WHERE id_usuario_receptor IN (SELECT id_usuario FROM usuarios WHERE cedula_usuario LIKE 'test_auto_%') OR id_usuario_emisor IN (SELECT id_usuario FROM usuarios WHERE cedula_usuario LIKE 'test_auto_%')");
        $pdo->exec("DELETE FROM usuarios WHERE cedula_usuario LIKE 'test_auto_%'");
    }
}
?>
