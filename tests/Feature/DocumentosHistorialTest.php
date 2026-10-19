<?php
// tests/Feature/DocumentosHistorialTest.php
//
// Los papeles de Picking y Documentos de Ruta de un despacho que ya salió, vueltos a sacar desde
// el Historial de Pedidos.
//
// Picking y Documentos de Ruta se calculan en vivo sobre el corte, y despachar lo borra: después
// de despachar, el único lugar de donde rehacerlos es lo que congeló el Formato A. Estas pruebas
// cuidan las dos cosas que se pueden romper sin que nadie lo note:
//
//   1. Que el papel rehecho diga LO MISMO que el que salió en vivo. Si el Formato A deja de
//      guardar un dato (o se guarda con otro nombre), el Rutero reimpreso sale con la columna en
//      blanco y se ve igual de prolijo que si estuviera bien.
//   2. Que el Historial los ofrezca y que de verdad se descarguen, también DESPUÉS de despachar,
//      que es para lo que existen.

use PHPUnit\Framework\TestCase;

final class DocumentosHistorialTest extends TestCase {
    private PDO $pdo;
    private array $datos;
    private ?int $idFormatoA = null;
    private array $usuariosCreados = [];

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once __DIR__ . '/../../modules/despacho/model_despacho.php';

        $this->datos = TestDataFactory::crearDatosDespacho($this->pdo, 'Locales');

        // Los datos que el Formato A no imprime pero que el Rutero y el Informe sí necesitan.
        // La fábrica no los llena: sin ellos la prueba no distinguiría "se guardó" de "vino vacío".
        $this->pdo->prepare("UPDATE despacho_clientes SET distrito = 'test_auto_barrio' WHERE deudor = ? AND tipo_despacho = 'Locales'")
            ->execute([$this->datos['deudor']]);
        $this->pdo->prepare("UPDATE despacho_programacion SET consecutivo = 3, observacion = 'test_auto_obs' WHERE id_programacion = ?")
            ->execute([$this->datos['idProgramacion']]);
        $this->pdo->prepare("UPDATE despacho_corte SET asesor_comercial = 'test_auto_vendedor', valor_neto = 123456.78, medio_pago = 'L69' WHERE id_corte = ?")
            ->execute([$this->datos['idCorte']]);
    }

    protected function tearDown(): void {
        if ($this->idFormatoA !== null) {
            // El detalle y los productos se van en cascada
            $this->pdo->prepare("DELETE FROM despacho_formato_a WHERE id_formato_a = ?")->execute([$this->idFormatoA]);
        }
        TestDataFactory::borrarDatosDespacho($this->pdo, $this->datos);
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
    }

    private function registrarFormatoA(): array {
        $resultado = crearFormatoA($this->pdo, ['placa' => $this->datos['placa']]);
        $this->assertArrayNotHasKey('error', $resultado, 'No se pudo crear el Formato A de prueba');
        $this->idFormatoA = $resultado['id_formato_a'];

        // Desde la línea de comandos no hay sesión, así que el control queda sin tipo. Se le pone
        // el de los datos para que un usuario de Locales lo vea en el Historial.
        $this->pdo->prepare("UPDATE despacho_formato_a SET tipo_despacho = 'Locales' WHERE id_formato_a = ?")
            ->execute([$this->idFormatoA]);

        return obtenerFormatoAPorId($this->pdo, $this->idFormatoA);
    }

    private function sesionDespacho(): HttpClient {
        $usuario = TestDataFactory::crearUsuarioDespacho($this->pdo, 'Locales');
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

    // ── 1. El papel rehecho dice lo mismo que el de ese día ────────────────────

    public function test_la_ruta_del_historial_es_la_misma_que_la_ruta_en_vivo(): void {
        $enVivo   = obtenerRutaDeVehiculo($this->pdo, $this->datos['placa']);
        $formato  = $this->registrarFormatoA();
        $rehecha  = rutaDeFormatoA($formato);

        $this->assertCount(count($enVivo), $rehecha);
        foreach (['consecutivo', 'referencia', 'parte', 'cliente', 'municipio', 'barrio',
                  'observacion', 'vendedor', 'fecha_liberacion'] as $campo) {
            $this->assertEquals($enVivo[0][$campo], $rehecha[0][$campo], "La columna {$campo} del Rutero/Informe cambió al rehacerse");
        }
        foreach (['peso', 'cajas', 'valor_pedido'] as $campo) {
            $this->assertEqualsWithDelta((float) $enVivo[0][$campo], $rehecha[0][$campo], 0.01, "El {$campo} cambió al rehacerse");
        }
        // Que no se compare vacío con vacío: estos datos se cargaron a propósito en el setUp
        $this->assertSame('test_auto_barrio', $rehecha[0]['barrio']);
        $this->assertSame('test_auto_obs', $rehecha[0]['observacion']);
        $this->assertSame('test_auto_vendedor', $rehecha[0]['vendedor']);
    }

    public function test_el_picking_del_historial_es_el_mismo_que_el_picking_en_vivo(): void {
        $enVivo  = obtenerPickingPorPlaca($this->pdo, $this->datos['placa']);
        $formato = $this->registrarFormatoA();
        $rehecho = pickingDeFormatoA($formato);

        $this->assertNotEmpty($enVivo, 'Los datos de prueba deberían tener una línea de picking');
        $this->assertCount(count($enVivo), $rehecho);
        foreach (['consecutivo', 'referencia', 'parte', 'placa', 'cliente', 'medio_pago'] as $campo) {
            $this->assertEquals($enVivo[0][$campo], $rehecho[0][$campo], "El campo {$campo} del grupo cambió al rehacerse");
        }
        $this->assertSame(array_column($enVivo[0]['lineas'], 'material'), array_column($rehecho[0]['lineas'], 'material'));
        $this->assertEqualsWithDelta(totalesPicking($enVivo)['unidades'], totalesPicking($rehecho)['unidades'], 0.001);
    }

    // ── 2. El Historial los ofrece y se bajan después de despachar ─────────────

    public function test_despues_de_despachar_el_historial_sigue_entregando_los_documentos(): void {
        $this->registrarFormatoA();
        // Despachar: el pedido sale del corte y de la programación, como en la pantalla real.
        // Desde acá Picking y Documentos de Ruta ya no tienen nada de este vehículo.
        eliminarPedidosDelFlujo($this->pdo, [['referencia' => $this->datos['referencia'], 'parte' => '']]);
        $this->assertSame([], obtenerPickingPorPlaca($this->pdo, $this->datos['placa']),
            'Después de despachar, el picking en vivo ya no debería tener este vehículo');

        $cliente = $this->sesionDespacho();

        $historial = $cliente->get('/modules/despacho/views/historial.php?busqueda=' . urlencode($this->datos['referencia']))->body;
        $this->assertStringContainsString('documentos_ruta_historial.php?id=' . $this->idFormatoA, $historial,
            'El Historial debe ofrecer los Documentos de Ruta del despacho');
        $this->assertStringContainsString('accion=descargar_formato_p_historial&id=' . $this->idFormatoA, $historial,
            'El Historial debe ofrecer el Formato P del despacho');

        $rutero = $cliente->get('/modules/despacho/views/documentos_ruta_historial.php?id=' . $this->idFormatoA . '&tab=rutero');
        $this->assertSame(200, $rutero->status);
        $this->assertStringContainsString($this->datos['referencia'], $rutero->body);
        $this->assertStringContainsString('test_auto_barrio', $rutero->body);

        $informe = $cliente->get('/modules/despacho/views/documentos_ruta_historial.php?id=' . $this->idFormatoA . '&tab=informe')->body;
        $this->assertStringContainsString('test_auto_vendedor', $informe);

        $traza = $cliente->get('/modules/despacho/views/documentos_ruta_historial.php?id=' . $this->idFormatoA . '&tab=trazabilidad')->body;
        $this->assertStringContainsString($this->datos['material'], $traza);

        $pdf = $cliente->get('/modules/despacho/controller_despacho.php?accion=descargar_formato_p_historial&id=' . $this->idFormatoA);
        $this->assertSame(200, $pdf->status);
        $this->assertStringStartsWith('%PDF', $pdf->body, 'El Formato P debe bajarse como PDF');
    }

    public function test_un_empleado_no_puede_bajar_documentos_del_historial(): void {
        $this->registrarFormatoA();
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, 2, 'Empleado Historial Test');
        $this->usuariosCreados[] = $usuario['id_usuario'];
        $cliente = new HttpClient();
        $token = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $token,
        ]);

        $pdf = $cliente->get('/modules/despacho/controller_despacho.php?accion=descargar_formato_p_historial&id=' . $this->idFormatoA);
        $this->assertSame(302, $pdf->status);
        $this->assertStringNotContainsString('%PDF', $pdf->body);

        $pagina = $cliente->get('/modules/despacho/views/documentos_ruta_historial.php?id=' . $this->idFormatoA);
        $this->assertSame(302, $pagina->status);
    }
}
