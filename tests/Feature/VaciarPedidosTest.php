<?php
// tests/Feature/VaciarPedidosTest.php
//
// El botón que borra los pedidos cargados. Es una acción que destruye el trabajo del día para
// toda la bodega, así que lo que hay que fijar en código no es que funcione —eso es un DELETE—
// sino las tres cosas que impiden que se dispare sola:
//
//   1. Sin la contraseña correcta no borra NADA (y el intento queda registrado).
//   2. Exige el permiso del módulo, como el resto de Despacho.
//   3. No se lleva lo que ya avanzó en el flujo ni los pedidos del otro tipo de despacho.
//
// El punto 3 es el que más caro saldría equivocado: quien es de Locales no ve los pedidos de
// Nacionales, así que un borrado sin filtrar se llevaría un día entero que la persona ni sabía
// que existía. El peor borrado posible es el que nadie ve.

use PHPUnit\Framework\TestCase;

final class VaciarPedidosTest extends TestCase {
    private const ROL_ADMINISTRADOR = 6;
    private const MARCA = 'test_auto_vaciar';

    private PDO $pdo;
    private array $admin;
    private HttpClient $cliente;
    private array $usuariosCreados = [];

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;

        $this->admin = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Vaciar Pedidos Admin');
        $this->usuariosCreados[] = $this->admin['id_usuario'];
        $this->cliente = $this->loguearComo($this->admin);
    }

    protected function tearDown(): void {
        $this->pdo->exec("DELETE FROM despacho_pedidos WHERE nombre_cliente LIKE '%" . self::MARCA . "%'");
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
    }

    private function loguearComo(array $usuario): HttpClient {
        $cliente = new HttpClient();
        $csrf = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $csrf,
        ]);
        return $cliente;
    }

    // Una línea de pedido de prueba. `tipo_despacho` se deja en NULL, que es lo que guarda un
    // usuario sin tipo (ve todo), igual que hace tipoDespachoParaGuardar().
    private function sembrarPedido(string $documento, ?string $tipoDespacho = null): void {
        $this->pdo->prepare(
            "INSERT INTO despacho_pedidos
                 (numero_pedido, documento_comercial, solicitante, nombre_cliente, material,
                  denominacion, cantidad, total, tipo_despacho)
             VALUES (:num, :doc, '999999', :cliente, '26370', 'PRODUCTO DE PRUEBA', 10, 1000, :tipo)"
        )->execute([
            ':num'     => $documento,
            ':doc'     => $documento,
            ':cliente' => self::MARCA . ' SAS',
            ':tipo'    => $tipoDespacho,
        ]);
    }

    private function cuantasLineasDePrueba(): int {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM despacho_pedidos WHERE nombre_cliente LIKE '%" . self::MARCA . "%'"
        )->fetchColumn();
    }

    private function vaciar(HttpClient $cliente, string $contrasena) {
        $csrf = $cliente->get('/modules/despacho/views/pedidos.php')->extraerCampoOculto('csrf_token');
        return $cliente->post('/modules/despacho/controller_despacho.php', [
            'accion'     => 'vaciar_pedidos',
            'contrasena' => $contrasena,
            'csrf_token' => $csrf,
        ]);
    }

    // -----------------------------------------------------------------------------
    // La contraseña
    // -----------------------------------------------------------------------------

    public function test_con_la_contrasena_correcta_se_vacian_los_pedidos(): void {
        $this->sembrarPedido(self::MARCA . '-1');
        $this->sembrarPedido(self::MARCA . '-2');
        $this->assertSame(2, $this->cuantasLineasDePrueba());

        $this->vaciar($this->cliente, $this->admin['contrasena']);

        $this->assertSame(0, $this->cuantasLineasDePrueba(),
            'Con la contraseña correcta los pedidos tienen que borrarse');
    }

    // LA PRUEBA QUE IMPORTA. Si esto se rompe, el modal pide una contraseña que no sirve de nada
    // y cualquiera que llegue a la pantalla borra el día entero.
    public function test_sin_la_contrasena_correcta_no_se_borra_nada(): void {
        $this->sembrarPedido(self::MARCA . '-1');
        $this->sembrarPedido(self::MARCA . '-2');

        foreach (['equivocada', '', 'TestPass124', $this->admin['cedula']] as $intento) {
            $r = $this->vaciar($this->cliente, $intento);

            $this->assertStringContainsString('error=contrasena_incorrecta', (string) $r->location,
                "La contraseña «{$intento}» no debería haber pasado");
            $this->assertSame(2, $this->cuantasLineasDePrueba(),
                "Se borraron pedidos con la contraseña «{$intento}»");
        }
    }

    // La contraseña de OTRA cuenta tampoco sirve: lo que se confirma es quién está en el teclado,
    // no que la persona sepa alguna contraseña del sistema.
    public function test_la_contrasena_de_otro_usuario_no_sirve(): void {
        $otro = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Vaciar Pedidos Otro');
        $this->usuariosCreados[] = $otro['id_usuario'];
        $this->pdo->prepare("UPDATE usuarios SET contrasena_usuario = ? WHERE id_usuario = ?")
                  ->execute([password_hash('OtraClave456', PASSWORD_DEFAULT), $otro['id_usuario']]);

        $this->sembrarPedido(self::MARCA . '-1');

        $r = $this->vaciar($this->cliente, 'OtraClave456');

        $this->assertStringContainsString('error=contrasena_incorrecta', (string) $r->location);
        $this->assertSame(1, $this->cuantasLineasDePrueba());
    }

    // -----------------------------------------------------------------------------
    // El permiso
    // -----------------------------------------------------------------------------

    public function test_vaciar_exige_el_permiso_del_modulo(): void {
        $rolSinPermiso = $this->pdo->query(
            "SELECT r.id_rol FROM roles r
             WHERE r.id_rol NOT IN (
                 SELECT rp.id_rol FROM rolespermisos rp
                 JOIN permisos p ON p.id_permiso = rp.id_permiso
                 WHERE p.nombre_permiso = 'modulo_despacho_pedidos'
             ) LIMIT 1"
        )->fetchColumn();

        if ($rolSinPermiso === false) {
            $this->markTestSkipped('Todos los roles tienen acceso a Pedidos.');
        }

        $ajeno = TestDataFactory::crearUsuarioPrueba($this->pdo, (int) $rolSinPermiso, 'Vaciar Sin Permiso');
        $this->usuariosCreados[] = $ajeno['id_usuario'];

        $this->sembrarPedido(self::MARCA . '-1');

        $otroCliente = $this->loguearComo($ajeno);
        $this->vaciar($otroCliente, $ajeno['contrasena']);

        $this->assertSame(1, $this->cuantasLineasDePrueba(),
            'Un rol sin el permiso de Pedidos no puede vaciarlos, ni con su contraseña correcta');
    }

    // -----------------------------------------------------------------------------
    // Qué NO se lleva
    // -----------------------------------------------------------------------------

    // Vaciar borra el export crudo de SAP, no lo que ya avanzó. Si se llevara el corte o la
    // programación, un borrado de Pedidos destruiría trabajo que ya estaba hecho y revisado.
    public function test_vaciar_no_toca_el_corte_ni_la_programacion(): void {
        $this->sembrarPedido(self::MARCA . '-1');

        $corteAntes        = (int) $this->pdo->query("SELECT COUNT(*) FROM despacho_corte")->fetchColumn();
        $programacionAntes = (int) $this->pdo->query("SELECT COUNT(*) FROM despacho_programacion")->fetchColumn();

        $this->vaciar($this->cliente, $this->admin['contrasena']);

        $this->assertSame(0, $this->cuantasLineasDePrueba(), 'Los pedidos sí tenían que borrarse');
        $this->assertSame($corteAntes, (int) $this->pdo->query("SELECT COUNT(*) FROM despacho_corte")->fetchColumn(),
            'Vaciar Pedidos se llevó líneas del corte');
        $this->assertSame($programacionAntes, (int) $this->pdo->query("SELECT COUNT(*) FROM despacho_programacion")->fetchColumn(),
            'Vaciar Pedidos se llevó filas de programación');
    }

    // Y no cruza el tipo de despacho. Quien no tiene tipo ve y borra todo; quien es de Locales
    // solo lo suyo. Esto último es lo que protege el día de Nacionales, que ni aparece en su
    // pantalla.
    public function test_vaciar_desde_locales_no_se_lleva_los_pedidos_de_nacionales(): void {
        $locales = TestDataFactory::crearUsuarioDespacho($this->pdo, 'Locales');
        $this->usuariosCreados[] = $locales['id_usuario'];

        $this->sembrarPedido(self::MARCA . '-LOC', 'Locales');
        $this->sembrarPedido(self::MARCA . '-NAC', 'Nacionales');
        $this->assertSame(2, $this->cuantasLineasDePrueba());

        $clienteLocales = $this->loguearComo($locales);
        $this->vaciar($clienteLocales, $locales['contrasena']);

        $quedan = $this->pdo->query(
            "SELECT tipo_despacho FROM despacho_pedidos WHERE nombre_cliente LIKE '%" . self::MARCA . "%'"
        )->fetchAll(PDO::FETCH_COLUMN);

        $this->assertSame(['Nacionales'], $quedan,
            'Vaciar desde Locales tiene que dejar intactos los pedidos de Nacionales');
    }
}
