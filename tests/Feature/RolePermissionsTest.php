<?php
// tests/Feature/RolePermissionsTest.php
// Fija en código las reglas de rol ya confirmadas manualmente esta sesión — en particular,
// que Elevador conserva agregar_detalle/eliminar_detalle (su trabajo real) mientras sigue
// bloqueado de crear/eliminar/actualizar_detalle. Esa distinción casi se rompe sin querer
// al implementar las restricciones de Empleado; es el caso con más valor para blindar.

use PHPUnit\Framework\TestCase;

final class RolePermissionsTest extends TestCase {
    // El rol 1 dejó de ser "el que puede todo": ahora es Administrativo, y el acceso total
    // vive en el 6. Los dos nombres se parecen y se confunden con facilidad, por eso están
    // los dos acá arriba y no escritos como números sueltos dentro de cada prueba.
    private const ROL_ADMINISTRATIVO = 1;
    private const ROL_ADMINISTRADOR = 6;
    private const ROL_EMPLEADO = 2;
    private const ROL_ELEVADOR = 3;
    private const ROL_DESPACHO = 4;
    private const ROL_VISITANTE = 7;

    private PDO $pdo;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
    }

    private function loguearComo(array $usuario): HttpClient {
        $cliente = new HttpClient();
        $csrfToken = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $csrfToken,
        ]);
        return $cliente;
    }

    // Endpoints de los 5 gates de módulo completo (todos exigen un permiso "modulo_*" que
    // solo tiene el Administrador; el Administrativo tiene cuatro de los cinco) — se reutiliza
    // en las pruebas de Empleado/Elevador/Despacho.
    private const ENDPOINTS_MODULO_COMPLETO = [
        'Usuarios'      => '/modules/usuarios/controller_usuarios.php',
        'Tienda'        => '/modules/tienda/controller_tienda.php',
        'Inventario'    => '/modules/inventario/controller_conteo_inventario.php',
        'Trazabilidad'  => '/modules/trazabilidad/controller_trazabilidad.php',
        'Rendimiento'   => '/modules/rendimiento/controller_rendimiento.php',
    ];

    private function assertBloqueadoDeTodosLosModulosCompletos(HttpClient $cliente, string $nombreRol): void {
        foreach (self::ENDPOINTS_MODULO_COMPLETO as $modulo => $endpoint) {
            $respuesta = $cliente->get($endpoint);
            $this->assertStringContainsString(
                'error=acceso_denegado',
                (string) $respuesta->location,
                "{$nombreRol} no debe poder entrar a {$modulo}"
            );
        }
    }

    public function test_empleado_bloqueado_por_completo_de_los_5_modulos(): void {
        $empleado = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_EMPLEADO, 'Empleado Bloqueo Total');
        $cliente = $this->loguearComo($empleado);

        try {
            $this->assertBloqueadoDeTodosLosModulosCompletos($cliente, 'Empleado');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $empleado['id_usuario']);
        }
    }

    public function test_elevador_bloqueado_por_completo_de_los_5_modulos(): void {
        $elevador = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ELEVADOR, 'Elevador Bloqueo Total');
        $cliente = $this->loguearComo($elevador);

        try {
            $this->assertBloqueadoDeTodosLosModulosCompletos($cliente, 'Elevador');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $elevador['id_usuario']);
        }
    }

    public function test_despacho_bloqueado_por_completo_de_los_5_modulos(): void {
        $despacho = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_DESPACHO, 'Despacho Bloqueo Total');
        $cliente = $this->loguearComo($despacho);

        try {
            $this->assertBloqueadoDeTodosLosModulosCompletos($cliente, 'Despacho');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $despacho['id_usuario']);
        }
    }

    // Despacho pasó a ser de PURA CONSULTA en Bodega (decisión del usuario, 2026-08-20): ve
    // Posiciones y Productos para saber dónde está cada SKU al armar el picking, pero no escribe
    // nada. Antes tenía `posiciones_mover_estibas` y esta prueba afirmaba lo contrario; se revocó
    // en scripts/crear_tablas_despacho.php.
    public function test_despacho_es_de_pura_consulta_en_productos_y_posiciones(): void {
        $despacho = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_DESPACHO, 'Despacho Regresion Test');
        $posicion = TestDataFactory::crearPosicionPrueba($this->pdo);
        $sku = TestDataFactory::obtenerSkuRealExistente($this->pdo);
        $this->assertNotNull($sku, 'Se necesita al menos un producto real en la BD para esta prueba');

        $cliente = $this->loguearComo($despacho);

        try {
            $crearProducto = $cliente->post('/modules/productos/controller_productos.php?accion=crear', [
                'sku' => '99999999', 'estado' => 'Disponible',
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $crearProducto->location, 'Despacho no debe poder crear productos');

            $csrfToken = $cliente->get('/modules/productos/views/productos.php')->extraerCampoOculto('csrf_token');

            $crearPosicion = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=crear', [
                'ubicacion' => 'test_auto_despacho_no_deberia', 'csrf_token' => $csrfToken,
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $crearPosicion->location, 'Despacho no debe poder crear posiciones');

            // Ya NO puede mover estibas: se le revocó posiciones_mover_estibas
            $agregar = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=agregar_detalle', [
                'id_posicion' => $posicion['id_posicion'], 'sku_producto' => $sku,
                'cantidad_cajas' => 1, 'csrf_token' => $csrfToken,
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $agregar->location, 'Despacho no debe poder agregar estibas: en Bodega es de pura consulta');

            $sacar = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=eliminar_detalle', [
                'id_posicion' => $posicion['id_posicion'], 'csrf_token' => $csrfToken,
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $sacar->location, 'Despacho no debe poder sacar estibas');

            // Pero SÍ sigue viendo las dos pantallas: es lo que necesita para el picking
            $this->assertSame(200, $cliente->get('/modules/posiciones/views/posiciones.php')->status, 'Despacho sí debe poder VER Posiciones');
            $this->assertSame(200, $cliente->get('/modules/productos/views/productos.php')->status, 'Despacho sí debe poder VER Productos');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $despacho['id_usuario']);
            TestDataFactory::borrarPosicion($this->pdo, $posicion['id_posicion']);
            TestDataFactory::borrarProductoPorSku($this->pdo, $sku);
            $this->pdo->exec("DELETE FROM posiciones WHERE ubicacion = 'test_auto_despacho_no_deberia'");
        }
    }

    public function test_empleado_es_de_solo_lectura_en_productos_y_posiciones(): void {
        $empleado = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_EMPLEADO, 'Empleado Solo Lectura');
        $cliente = $this->loguearComo($empleado);

        try {
            // Lectura: sigue permitida
            $vistaProductos = $cliente->get('/modules/productos/views/productos.php');
            $this->assertSame(200, $vistaProductos->status, 'Empleado sí debe poder VER Productos');

            $vistaPosiciones = $cliente->get('/modules/posiciones/views/posiciones.php');
            $this->assertSame(200, $vistaPosiciones->status, 'Empleado sí debe poder VER Posiciones');

            // Escritura: bloqueada
            $crearProducto = $cliente->post('/modules/productos/controller_productos.php?accion=crear', [
                'sku' => '99999999', 'estado' => 'Disponible',
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $crearProducto->location, 'Empleado no debe poder crear productos');

            $crearPosicion = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=crear', [
                'ubicacion' => 'test_auto_no_deberia_crearse',
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $crearPosicion->location, 'Empleado no debe poder crear posiciones');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $empleado['id_usuario']);
            // Por si el bloqueo llegara a fallar y la posición SÍ se creara, no dejarla suelta
            $this->pdo->exec("DELETE FROM posiciones WHERE ubicacion = 'test_auto_no_deberia_crearse'");
        }
    }

    public function test_elevador_conserva_agregar_y_eliminar_detalle_pero_no_crear_posiciones(): void {
        $elevador = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ELEVADOR, 'Elevador Regresion Test');
        $posicion = TestDataFactory::crearPosicionPrueba($this->pdo);
        $sku = TestDataFactory::obtenerSkuRealExistente($this->pdo);
        $this->assertNotNull($sku, 'Se necesita al menos un producto real en la BD para esta prueba');

        $cliente = $this->loguearComo($elevador);

        try {
            // crear SÍ debe seguir bloqueado para Elevador
            $csrfToken = $cliente->get('/modules/posiciones/views/posiciones.php')->extraerCampoOculto('csrf_token');
            $crear = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=crear', [
                'ubicacion'  => 'test_auto_elevador_no_deberia',
                'csrf_token' => $csrfToken,
            ]);
            $this->assertStringContainsString('error=acceso_denegado', (string) $crear->location, 'Elevador no debe poder crear posiciones');

            // agregar_detalle NO debe estar bloqueado por rol para Elevador (es su trabajo real)
            $agregar = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=agregar_detalle', [
                'id_posicion'    => $posicion['id_posicion'],
                'sku_producto'   => $sku,
                'cantidad_cajas' => 1,
                'csrf_token'     => $csrfToken,
            ]);
            $this->assertStringNotContainsString('error=acceso_denegado', (string) $agregar->location, 'Elevador SÍ debe poder agregar_detalle (no es un bloqueo de rol)');

            // eliminar_detalle tampoco debe estar bloqueado por rol para Elevador
            $eliminar = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=eliminar_detalle', [
                'id_posicion' => $posicion['id_posicion'],
                'csrf_token'  => $csrfToken,
            ]);
            $this->assertStringNotContainsString('error=acceso_denegado', (string) $eliminar->location, 'Elevador SÍ debe poder eliminar_detalle (no es un bloqueo de rol)');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $elevador['id_usuario']);
            TestDataFactory::borrarPosicion($this->pdo, $posicion['id_posicion']);
            TestDataFactory::borrarProductoPorSku($this->pdo, $sku);
            $this->pdo->exec("DELETE FROM posiciones WHERE ubicacion = 'test_auto_elevador_no_deberia'");
        }
    }

    // Dentro del rol Despacho hay dos oficios (usuarios.tipo_despacho): Nacionales trabaja con la
    // programación y el alistamiento; Locales además lleva el maestro de clientes, el histórico y
    // los documentos de ruta. El recorte se hace al cargar los permisos, no en el sidebar, así que
    // esta prueba entra por la URL directa: es la parte que un botón oculto NO protege.
    private const PANTALLAS_SOLO_LOCALES = [
        'Clientes'             => '/modules/despacho/views/clientes.php',
        'Consolidado Comercial'=> '/modules/despacho/views/consolidado_comercial.php',
        'Documentos de Ruta'   => '/modules/despacho/views/documentos_ruta.php',
    ];

    private const PANTALLAS_DE_NACIONALES = [
        'Corte'             => '/modules/despacho/views/corte.php',
        'Pedidos'           => '/modules/despacho/views/pedidos.php',
        'Programación'      => '/modules/despacho/views/programacion.php',
        'Pedidos Pendientes'=> '/modules/despacho/views/pendientes.php',
        'Picking'           => '/modules/despacho/views/picking.php',
        'Formato A'         => '/modules/despacho/views/formato_a.php',
        'Posiciones'        => '/modules/posiciones/views/posiciones.php',
        'Productos'         => '/modules/productos/views/productos.php',
        // Historial es la ÚNICA puerta para rehacer un despacho (despachar borra los pedidos
        // del corte y de la programación), así que Nacionales también lo necesita.
        'Historial'         => '/modules/despacho/views/historial.php',
    ];

    private function crearDespachoConTipo(string $tipo): array {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_DESPACHO, "Despacho {$tipo}");
        $stmt = $this->pdo->prepare("UPDATE usuarios SET tipo_despacho = :tipo WHERE id_usuario = :id");
        $stmt->execute([':tipo' => $tipo, ':id' => $usuario['id_usuario']]);
        return $usuario;
    }

    public function test_despacho_nacionales_solo_ve_sus_pantallas(): void {
        $usuario = $this->crearDespachoConTipo('Nacionales');
        $cliente = $this->loguearComo($usuario);

        try {
            foreach (self::PANTALLAS_DE_NACIONALES as $pantalla => $url) {
                $respuesta = $cliente->get($url);
                $this->assertStringNotContainsString(
                    'error=acceso_denegado',
                    (string) $respuesta->location,
                    "Despacho Nacionales SÍ debe poder entrar a {$pantalla}"
                );
            }

            foreach (self::PANTALLAS_SOLO_LOCALES as $pantalla => $url) {
                $respuesta = $cliente->get($url);
                $this->assertStringContainsString(
                    'error=acceso_denegado',
                    (string) $respuesta->location,
                    "Despacho Nacionales NO debe poder entrar a {$pantalla}, ni escribiendo la URL"
                );
            }
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    public function test_despacho_locales_conserva_todas_las_pantallas(): void {
        $usuario = $this->crearDespachoConTipo('Locales');
        $cliente = $this->loguearComo($usuario);

        try {
            $todas = array_merge(self::PANTALLAS_DE_NACIONALES, self::PANTALLAS_SOLO_LOCALES);
            foreach ($todas as $pantalla => $url) {
                $respuesta = $cliente->get($url);
                $this->assertStringNotContainsString(
                    'error=acceso_denegado',
                    (string) $respuesta->location,
                    "Despacho Locales SÍ debe poder entrar a {$pantalla}"
                );
            }
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    // -----------------------------------------------------------------------------
    // Administrativo y Administrador: la única diferencia
    // -----------------------------------------------------------------------------
    // El rol 1 se partió en dos (2026-09-28). Administrativo conserva todos los módulos salvo
    // uno; Administrador es el que administra cuentas. Estas pruebas fijan esa línea: sin ellas,
    // devolverle `modulo_usuarios` al rol 1 por descuido no rompería nada visible.

    public function test_administrativo_no_entra_a_administrar_usuarios(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRATIVO, 'Administrativo Sin Usuarios');
        $cliente = $this->loguearComo($usuario);

        try {
            foreach ([
                'Administrar Usuarios' => '/modules/usuarios/controller_usuarios.php',
                // El backup completo de la base cuelga del MISMO permiso, y es un endpoint
                // aparte: quien no administra cuentas tampoco se lleva la base entera.
                'Backup de la base'    => '/modules/usuarios/backup_controller.php',
            ] as $que => $url) {
                $this->assertStringContainsString('error=acceso_denegado', (string) $cliente->get($url)->location,
                    "Administrativo no debe poder entrar a {$que}");
            }
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    // ...y conserva TODO lo demás. Es la otra mitad: quitarle el permiso de usuarios no puede
    // haberle quitado de paso ningún módulo más.
    public function test_administrativo_conserva_los_demas_modulos(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRATIVO, 'Administrativo Con Todo');
        $cliente = $this->loguearComo($usuario);

        try {
            foreach (self::ENDPOINTS_MODULO_COMPLETO as $modulo => $url) {
                if ($modulo === 'Usuarios') {
                    continue;
                }
                $this->assertStringNotContainsString('error=acceso_denegado', (string) $cliente->get($url)->location,
                    "Administrativo SÍ debe poder entrar a {$modulo}");
            }
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    public function test_administrador_entra_a_administrar_usuarios(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Administrador Con Usuarios');
        $cliente = $this->loguearComo($usuario);

        try {
            foreach (self::ENDPOINTS_MODULO_COMPLETO as $modulo => $url) {
                $this->assertStringNotContainsString('error=acceso_denegado', (string) $cliente->get($url)->location,
                    "Administrador SÍ debe poder entrar a {$modulo}");
            }
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    // "Acceso a todo" tiene que seguir siendo cierto cuando aparezca el permiso número 34. Se
    // comprueba contra la tabla `permisos` entera y no contra una lista escrita acá, porque una
    // lista envejece en silencio: el módulo nuevo siembra su permiso, nadie se lo da al
    // Administrador, y la prueba sigue en verde.
    public function test_el_administrador_tiene_todos_los_permisos_que_existen(): void {
        $existen = $this->pdo->query("SELECT nombre_permiso FROM permisos ORDER BY 1")
                             ->fetchAll(PDO::FETCH_COLUMN);
        $tiene = $this->pdo->query(
            "SELECT p.nombre_permiso FROM rolespermisos rp
               JOIN permisos p ON p.id_permiso = rp.id_permiso
              WHERE rp.id_rol = " . self::ROL_ADMINISTRADOR . " ORDER BY 1"
        )->fetchAll(PDO::FETCH_COLUMN);

        $this->assertSame([], array_values(array_diff($existen, $tiene)),
            'Al Administrador le faltan permisos: "acceso a todo" dejó de ser cierto');
    }

    // Y el rol nuevo tiene que llegar a algún panel. Un rol sin panel no es un error visible:
    // es un bucle de redirecciones entre el panel y el login, o un "rol no permitido" al entrar.
    public function test_el_administrador_llega_a_un_panel_al_iniciar_sesion(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Administrador Panel');
        $cliente = new HttpClient();
        $token = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');

        try {
            $r = $cliente->post('/modules/login/controller/UsuarioController.php', [
                'cedula_usuario'     => $usuario['cedula'],
                'contrasena_usuario' => $usuario['contrasena'],
                'csrf_token'         => $token,
            ]);

            $this->assertStringContainsString('admin_dashboard.php', (string) $r->location,
                'El Administrador tiene que caer en el panel genérico después de entrar');
            $this->assertStringNotContainsString('rol_no_permitido', (string) $r->location);
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    // -----------------------------------------------------------------------------
    // Visitante: el rol de la gente de afuera
    // -----------------------------------------------------------------------------
    // Entra solo a pedir hora para cargar o descargar y a ver en qué quedó. No tiene NINGÚN
    // permiso, y esa es toda su definición: cada requierePermiso() del sistema lo rebota sin
    // que haya que escribir una excepción en ningún lado.

    public function test_el_visitante_no_tiene_ningun_permiso(): void {
        $tiene = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM rolespermisos WHERE id_rol = " . self::ROL_VISITANTE
        )->fetchColumn();

        $this->assertSame(0, $tiene,
            'Al Visitante le otorgaron permisos: deja de ser "solo citas" y nadie se entera');
    }

    public function test_el_visitante_esta_bloqueado_de_todos_los_modulos(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_VISITANTE, 'Visitante Bloqueo Total');
        $cliente = $this->loguearComo($usuario);

        try {
            $this->assertBloqueadoDeTodosLosModulosCompletos($cliente, 'Visitante');

            // Y tampoco entra a la agenda INTERNA de citas, que es la de la bodega. Es el error
            // fácil de cometer acá: el rol se llama por las citas, pero las suyas son las dos
            // pantallas públicas, no la pantalla donde se confirma y se rechaza.
            $this->assertStringContainsString('error=acceso_denegado',
                (string) $cliente->get('/modules/citas/views/citas.php')->location,
                'El Visitante no debe entrar a la agenda interna de citas');
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    public function test_el_visitante_cae_en_su_propio_panel(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_VISITANTE, 'Visitante Panel');
        $cliente = new HttpClient();
        $token = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');

        try {
            $entrada = $cliente->post('/modules/login/controller/UsuarioController.php', [
                'cedula_usuario'     => $usuario['cedula'],
                'contrasena_usuario' => $usuario['contrasena'],
                'csrf_token'         => $token,
            ]);
            $this->assertStringContainsString('visitante_dashboard.php', (string) $entrada->location,
                'El Visitante tiene que caer en su panel de citas al entrar');

            $panel = $cliente->get('/modules/inicio/visitante/visitante_dashboard.php');
            $this->assertSame(200, $panel->status);
            $this->assertStringContainsString('Citas de cargue y descargue', $panel->body);

            // Las dos cosas que puede hacer, y nada más.
            $this->assertStringContainsString('/public/agendar_cita.php', $panel->body);
            $this->assertStringContainsString('/public/estado_cita.php', $panel->body);
            $this->assertStringContainsString('Primero Bello', $panel->body,
                'Las reglas de operación también van en su panel: puede no pasar nunca por la pantalla pública');

            // El menú lateral no le ofrece nada: no tiene permisos, así que ningún enlace de
            // módulo debería pintarse.
            //
            // Se buscan las RUTAS y no los rótulos: el sidebar trae comentarios de HTML que
            // nombran los módulos ("Opción oculta para los roles...") y salen en el cuerpo aunque
            // el enlace no se haya pintado. Buscando "Administrar Productos" la prueba fallaba
            // señalando un comentario.
            foreach ([
                'Administrar Usuarios'  => '/modules/usuarios/views/usuarios.php',
                'Administrar Productos' => '/modules/productos/views/productos.php',
                'Trazabilidad'          => '/modules/trazabilidad/views/trazabilidad.php',
                'Rendimiento'           => '/modules/rendimiento/views/rendimiento.php',
                'la agenda interna'     => '/modules/citas/views/citas.php',
            ] as $enlace => $ruta) {
                $this->assertStringNotContainsString($ruta, $panel->body,
                    "El menú del Visitante no debería ofrecer {$enlace}");
            }
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    // El panel es suyo y de nadie más: los otros roles tienen el propio.
    public function test_otro_rol_no_entra_al_panel_del_visitante(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_EMPLEADO, 'Empleado En Panel Ajeno');
        $cliente = $this->loguearComo($usuario);

        try {
            $this->assertStringContainsString('error=acceso_denegado',
                (string) $cliente->get('/modules/inicio/visitante/visitante_dashboard.php')->location);
        } finally {
            TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
        }
    }

    // LA PREMISA DEL ROL. Su cuenta es una comodidad, no un candado: las dos pantallas siguen
    // abiertas para cualquiera. Si algún día alguien les pusiera un requierePermiso() "para
    // ordenar", un transportador nuevo no podría agendar y el módulo dejaría de servir para lo
    // que se hizo.
    public function test_las_dos_pantallas_del_visitante_siguen_siendo_publicas(): void {
        $externo = new HttpClient();

        foreach (['/public/agendar_cita.php', '/public/estado_cita.php'] as $pantalla) {
            $r = $externo->get($pantalla);
            $this->assertSame(200, $r->status, "{$pantalla} dejó de abrirse sin iniciar sesión");
            $this->assertStringNotContainsString('error=no_session', (string) $r->location);
        }
    }
}
?>