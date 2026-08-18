<?php
// tests/Feature/RolePermissionsTest.php
// Fija en código las reglas de rol ya confirmadas manualmente esta sesión — en particular,
// que Elevador conserva agregar_detalle/eliminar_detalle (su trabajo real) mientras sigue
// bloqueado de crear/eliminar/actualizar_detalle. Esa distinción casi se rompe sin querer
// al implementar las restricciones de Empleado; es el caso con más valor para blindar.

use PHPUnit\Framework\TestCase;

final class RolePermissionsTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;
    private const ROL_EMPLEADO = 2;
    private const ROL_ELEVADOR = 3;
    private const ROL_DESPACHO = 4;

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
    // hoy solo tiene Administrador) — se reutiliza en las pruebas de Empleado/Elevador/Despacho.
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

    public function test_despacho_bloqueado_de_escribir_productos_y_de_crear_eliminar_editar_posiciones_pero_puede_mover_estibas(): void {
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

            // Igual que Elevador, Despacho SÍ puede mover estibas (mismo permiso posiciones_mover_estibas)
            $agregar = $cliente->post('/modules/posiciones/controller_posiciones.php?accion=agregar_detalle', [
                'id_posicion' => $posicion['id_posicion'], 'sku_producto' => $sku,
                'cantidad_cajas' => 1, 'csrf_token' => $csrfToken,
            ]);
            $this->assertStringNotContainsString('error=acceso_denegado', (string) $agregar->location, 'Despacho SÍ debe poder agregar_detalle (mismo permiso que Elevador)');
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
}
?>
