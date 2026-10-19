<?php
// tests/Feature/SeparacionDespachoTest.php
//
// Nacionales y Locales no se ven entre sí (regla del usuario, 2026-08-25). DespachoTest ya cubre
// que cada uno vea SU lista; esto cubre lo otro, que es por donde se escapa de verdad:
//
//   · que no se pueda ESCRIBIR sobre los datos del otro mandando su identificador a mano. Una
//     fuga de lectura muestra de más; una de escritura destruye el trabajo ajeno, y eso no se
//     nota hasta que alguien va a despachar y el pedido no está.
//   · que los CONTADORES de cada pantalla cuenten solo lo propio. Un total es un dato: "1.247
//     clientes" cuando tenés 12 dice cuánto maneja el otro.
//
// La separación se aplica consulta por consulta, así que olvidarla en una sola no rompe nada
// visible. Por eso se prueba, y no se confía en la revisión.

use PHPUnit\Framework\TestCase;

final class SeparacionDespachoTest extends TestCase {
    private PDO $pdo;
    private array $datosLocales;
    private array $datosNacionales;
    private array $usuariosCreados = [];
    private ?string $tipoSesionOriginal = null;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;

        require_once __DIR__ . '/../../modules/despacho/model_despacho.php';

        $this->datosLocales    = TestDataFactory::crearDatosDespacho($this->pdo, 'Locales');
        $this->datosNacionales = TestDataFactory::crearDatosDespacho($this->pdo, 'Nacionales');

        $this->tipoSesionOriginal = $_SESSION['tipo_despacho'] ?? null;
    }

    protected function tearDown(): void {
        // Por referencia y no por id: si la separación estuviera rota, el pedido atacado se habría
        // borrado y reinsertado con ids nuevos, y una limpieza por id dejaría la basura adentro.
        foreach ([$this->datosLocales, $this->datosNacionales] as $datos) {
            $this->pdo->prepare("DELETE FROM despacho_programacion WHERE referencia = ?")->execute([$datos['referencia']]);
            $this->pdo->prepare("DELETE FROM despacho_corte WHERE referencia = ?")->execute([$datos['referencia']]);
            TestDataFactory::borrarDatosDespacho($this->pdo, $datos);
        }
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
        $_SESSION['tipo_despacho'] = $this->tipoSesionOriginal;
    }

    private function sesionDe(array $usuario): HttpClient {
        $this->usuariosCreados[] = $usuario['id_usuario'];
        $cliente = new HttpClient();
        $token = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $token,
        ]);
        return $cliente;
    }

    private function comoTipo(?string $tipo): void {
        $_SESSION['tipo_despacho'] = $tipo;
    }

    private function lineasDelCorte(string $referencia): array {
        $stmt = $this->pdo->prepare(
            "SELECT id_corte, tipo_despacho, cantidad, parte FROM despacho_corte WHERE referencia = ? ORDER BY id_corte"
        );
        $stmt->execute([$referencia]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =============================================================================================
    // Escribir sobre los datos del otro
    // =============================================================================================

    // Dividir un pedido lo BORRA del corte y lo reinserta partido en varios envíos. Si la consulta
    // no se recorta por tipo, un despachador de Nacionales que mande la referencia de un pedido de
    // Locales se lo lleva puesto: las filas de Locales desaparecen y vuelven marcadas como
    // Nacionales. No es que vea de más — es que le destruye el pedido al otro.
    public function test_nacionales_no_puede_dividir_un_pedido_de_locales(): void {
        // La línea de Locales arranca con parte 'A'. Hace falta que NO esté vacía: cuando el
        // pedido entra entero en un vehículo, dividir hace `SET parte = ''`, y contra una fila que
        // ya tenía '' ese UPDATE escribe lo mismo que había. O sea que el ataque llegaría igual y
        // la prueba no vería nada. Con 'A' el destrozo queda a la vista.
        $this->pdo->prepare("UPDATE despacho_corte SET parte = 'A' WHERE referencia = ?")
            ->execute([$this->datosLocales['referencia']]);

        $antes = $this->lineasDelCorte($this->datosLocales['referencia']);
        $this->assertNotEmpty($antes, 'El pedido de Locales tiene que existir antes de atacarlo');
        $this->assertSame('A', $antes[0]['parte'], 'La línea tiene que arrancar con parte A');

        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Nacionales'));
        $token = $cliente->get('/modules/despacho/views/programacion.php')->extraerCampoOculto('csrf_token');

        $cliente->post('/modules/despacho/controller_despacho.php?accion=dividir_pedido', [
            'referencia'  => $this->datosLocales['referencia'],   // ← pedido del OTRO tipo
            'id_vehiculo' => $this->datosNacionales['idVehiculo'],
            'csrf_token'  => $token,
        ]);

        $despues = $this->lineasDelCorte($this->datosLocales['referencia']);

        $this->assertSame($antes, $despues,
            'El pedido de Locales quedó modificado por un usuario de Nacionales');
        foreach ($despues as $linea) {
            $this->assertSame('Locales', $linea['tipo_despacho'],
                'Una línea de Locales cambió de tipo: Nacionales se apropió del pedido');
        }
    }

    // La de arriba comprueba el RESULTADO (que el pedido ajeno no se tocó). Esta comprueba el
    // MOTIVO: que la función se niegue de entrada porque no encuentra el pedido entre los suyos.
    //
    // Hacen falta las dos. Dividir tiene cuatro consultas recortadas —una que lee y tres que
    // escriben— y cada una alcanza por sí sola para que el ataque no haga daño: si solo se mirara
    // el resultado, quitar cualquiera de las cuatro seguiría dando "no pasó nada" y el día que
    // alguien quite la segunda ya no habría red. Esta prueba fija la primera.
    public function test_dividir_se_niega_si_el_pedido_es_del_otro_tipo(): void {
        $_SESSION['tipo_despacho'] = 'Nacionales';

        $resultado = dividirPedidoPorCapacidad($this->pdo, $this->datosLocales['referencia'], 5000);

        $this->assertArrayHasKey('error', $resultado,
            'Pedir dividir un pedido de Locales desde Nacionales tiene que fallar, no pasar de largo');
        $this->assertArrayNotHasKey('partes', $resultado,
            'No puede informar que dividió nada: ese pedido no es suyo');
    }

    // El espejo, para que "arreglar" esto filtrando de más también se note: sobre lo propio sí
    // puede trabajar.
    public function test_nacionales_si_puede_dividir_un_pedido_propio(): void {
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Nacionales'));
        $token = $cliente->get('/modules/despacho/views/programacion.php')->extraerCampoOculto('csrf_token');

        $respuesta = $cliente->post('/modules/despacho/controller_despacho.php?accion=dividir_pedido', [
            'referencia'  => $this->datosNacionales['referencia'],
            'id_vehiculo' => $this->datosNacionales['idVehiculo'],
            'csrf_token'  => $token,
        ]);

        $this->assertStringNotContainsString('error=invalid_id', $respuesta->headers['location'] ?? '',
            'Un pedido propio no puede ser rechazado por el filtro de tipo');
        $this->assertNotEmpty($this->lineasDelCorte($this->datosNacionales['referencia']),
            'Su propio pedido tiene que seguir en el corte');
    }

    // =============================================================================================
    // Los contadores de cada pantalla
    // =============================================================================================
    // Van contra las funciones del modelo y no contra el HTML: lo que hay que comprobar es el
    // recorte, y leer un número de una página lo ata al diseño de esa página.

    // Se compara contra un conteo directo a la base por tipo, y NO contra "lo de uno más lo del
    // otro da el total".
    //
    // Esa suma no cierra, y no es un defecto: hay filas con `tipo_despacho` en NULL —las cargó
    // alguien sin tipo, o sea un Administrador— que no son de ninguna de las dos operaciones. Solo
    // las ve quien ve todo, que es justamente lo que el diseño dice. Una prueba escrita sobre esa
    // suma fallaría por datos, no por código, y empujaría a "arreglar" algo que está bien.
    private function assertCuentaSoloLoSuyo(callable $contar, string $sqlPorTipo, string $queCuenta): void {
        foreach (['Nacionales', 'Locales'] as $tipo) {
            $stmt = $this->pdo->prepare($sqlPorTipo);
            $stmt->execute([':tipo' => $tipo]);
            $enLaBase = (int) $stmt->fetchColumn();

            $this->comoTipo($tipo);
            $this->assertSame($enLaBase, $contar(),
                "El total de {$queCuenta} que ve {$tipo} no coincide con los que son suyos en la base");
        }

        // Y quien no tiene tipo ve más que cualquiera de los dos: es el que supervisa.
        $this->comoTipo(null);
        $deTodos = $contar();
        $this->comoTipo('Nacionales');
        $this->assertGreaterThanOrEqual($contar(), $deTodos,
            "Sin tipo hay que ver al menos tantos {$queCuenta} como ve Nacionales");
    }

    public function test_el_total_de_clientes_cuenta_solo_los_propios(): void {
        $this->assertCuentaSoloLoSuyo(
            fn() => (int) contarClientesDespacho($this->pdo)['clientes'],
            "SELECT COUNT(*) FROM despacho_clientes WHERE tipo_despacho = :tipo",
            'clientes'
        );
    }

    public function test_los_totales_del_corte_cuentan_solo_lo_propio(): void {
        $this->assertCuentaSoloLoSuyo(
            fn() => (int) totalesCorteDespacho($this->pdo)['lineas'],
            "SELECT COUNT(*) FROM despacho_corte WHERE tipo_despacho = :tipo",
            'líneas del corte'
        );
    }

    public function test_el_total_de_formato_a_cuenta_solo_los_propios(): void {
        $this->assertCuentaSoloLoSuyo(
            fn() => contarFormatoAVigentes($this->pdo),
            "SELECT COUNT(*) FROM despacho_formato_a WHERE anulado = 0 AND tipo_despacho = :tipo",
            'registros de Formato A'
        );
    }

    public function test_el_resumen_del_historial_cuenta_solo_lo_propio(): void {
        $this->assertCuentaSoloLoSuyo(
            fn() => (int) resumenHistorialDespacho($this->pdo)['registros'],
            "SELECT COUNT(*) FROM despacho_formato_a WHERE tipo_despacho = :tipo",
            'registros del Historial'
        );
    }
}
