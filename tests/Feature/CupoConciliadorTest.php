<?php
// tests/Feature/CupoConciliadorTest.php
// Regla de negocio (usuario, 2026-08-19): una estiba solo se puede ubicar en una posición si ese
// producto exacto (SKU + lote + vencimiento) fue registrado en el Formato Conciliador, y como
// máximo tantas veces como registros tenga ahí.

use PHPUnit\Framework\TestCase;

final class CupoConciliadorTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;
    private const LOTE = 'LOTE-CUPO-TEST';
    private const VENCIMIENTO = '2030-06-15';

    private PDO $pdo;
    private array $admin;
    private array $posicionA;
    private array $posicionB;
    private string $sku;
    private array $idsCupo = [];
    private HttpClient $cliente;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;

        $this->admin = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Cupo Test Admin');
        $this->posicionA = TestDataFactory::crearPosicionPrueba($this->pdo);
        $this->posicionB = TestDataFactory::crearPosicionPrueba($this->pdo);

        $sku = TestDataFactory::obtenerSkuRealExistente($this->pdo);
        $this->assertNotNull($sku, 'Se necesita un SKU del catálogo sin filas en productos');
        $this->sku = $sku;

        $this->cliente = new HttpClient();
        $csrfToken = $this->cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $this->cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->admin['cedula'],
            'contrasena_usuario' => $this->admin['contrasena'],
            'csrf_token'         => $csrfToken,
        ]);
    }

    protected function tearDown(): void {
        TestDataFactory::borrarUsuario($this->pdo, $this->admin['id_usuario']);
        TestDataFactory::borrarPosicion($this->pdo, $this->posicionA['id_posicion']);
        TestDataFactory::borrarPosicion($this->pdo, $this->posicionB['id_posicion']);
        TestDataFactory::borrarProductoPorSku($this->pdo, $this->sku);
        TestDataFactory::borrarCupoConciliador($this->pdo, $this->idsCupo);
    }

    private function agregarEstiba(int $idPosicion): HttpResponse {
        $csrfToken = $this->cliente->get('/modules/posiciones/views/posiciones.php')->extraerCampoOculto('csrf_token');

        return $this->cliente->post('/modules/posiciones/controller_posiciones.php?accion=agregar_detalle', [
            'id_posicion'       => $idPosicion,
            'sku_producto'      => $this->sku,
            'cantidad_cajas'    => 3,
            'lote'              => self::LOTE,
            'fecha_vencimiento' => self::VENCIMIENTO,
            'csrf_token'        => $csrfToken,
        ]);
    }

    public function test_sin_registro_en_el_conciliador_no_se_puede_ubicar_la_estiba(): void {
        $respuesta = $this->agregarEstiba($this->posicionA['id_posicion']);

        $this->assertStringContainsString('error=sin_registro_conciliador', (string) $respuesta->location);

        $filas = $this->pdo->prepare("SELECT COUNT(*) FROM detalle_posiciones WHERE id_posicion = ?");
        $filas->execute([$this->posicionA['id_posicion']]);
        $this->assertSame(0, (int) $filas->fetchColumn(), 'No debe haberse guardado ninguna estiba');
    }

    public function test_el_cupo_limita_cuantas_posiciones_pueden_guardar_el_producto(): void {
        // Un solo registro en el conciliador = una sola estiba ubicable
        $this->idsCupo = TestDataFactory::crearCupoConciliador(
            $this->pdo, $this->sku, self::LOTE, self::VENCIMIENTO, 1
        );

        $primera = $this->agregarEstiba($this->posicionA['id_posicion']);
        $this->assertStringContainsString('exito=detalle_registrado', (string) $primera->location);

        $segunda = $this->agregarEstiba($this->posicionB['id_posicion']);
        $this->assertStringContainsString('error=cupo_conciliador_agotado', (string) $segunda->location);

        $filas = $this->pdo->prepare("SELECT COUNT(*) FROM detalle_posiciones WHERE id_posicion = ?");
        $filas->execute([$this->posicionB['id_posicion']]);
        $this->assertSame(0, (int) $filas->fetchColumn(), 'La segunda posición debe haber quedado vacía');
    }

    public function test_sacar_la_estiba_libera_el_cupo_para_reubicarla(): void {
        $this->idsCupo = TestDataFactory::crearCupoConciliador(
            $this->pdo, $this->sku, self::LOTE, self::VENCIMIENTO, 1
        );

        $this->agregarEstiba($this->posicionA['id_posicion']);

        $csrfToken = $this->cliente->get('/modules/posiciones/views/posiciones.php')->extraerCampoOculto('csrf_token');
        $this->cliente->post('/modules/posiciones/controller_posiciones.php?accion=eliminar_detalle', [
            'id_posicion' => $this->posicionA['id_posicion'],
            'csrf_token'  => $csrfToken,
        ]);

        // El cupo se cuenta en vivo, así que al liberar la posición A se puede usar la B
        $reubicada = $this->agregarEstiba($this->posicionB['id_posicion']);
        $this->assertStringContainsString('exito=detalle_registrado', (string) $reubicada->location);
    }
}
?>
