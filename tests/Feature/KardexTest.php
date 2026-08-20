<?php
// tests/Feature/KardexTest.php

use PHPUnit\Framework\TestCase;

final class KardexTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;

    private PDO $pdo;
    private array $admin;
    private array $posicion;
    private string $sku;
    private HttpClient $cliente;
    private array $idsCupoConciliador = [];

    // Datos de la estiba que se ubica en la prueba. Van en constantes porque el cupo del
    // conciliador se crea con EXACTAMENTE la misma combinación (SKU + lote + vencimiento):
    // si difieren en un carácter, el cruce no encuentra cupo y la estiba se rechaza.
    private const LOTE = 'LOTE-KARDEX-TEST';
    private const VENCIMIENTO = '2030-01-01';

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;

        $this->admin = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Kardex Test Admin');
        $this->posicion = TestDataFactory::crearPosicionPrueba($this->pdo);
        $sku = TestDataFactory::obtenerSkuRealExistente($this->pdo);
        $this->assertNotNull($sku, 'Se necesita al menos un producto real en la BD para esta prueba');
        $this->sku = $sku;

        // Precondición nueva: sin registro en el Formato Conciliador no se puede ubicar la estiba.
        $this->idsCupoConciliador = TestDataFactory::crearCupoConciliador(
            $this->pdo, $this->sku, self::LOTE, self::VENCIMIENTO, 1
        );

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
        TestDataFactory::borrarPosicion($this->pdo, $this->posicion['id_posicion']);
        TestDataFactory::borrarProductoPorSku($this->pdo, $this->sku);
        TestDataFactory::borrarCupoConciliador($this->pdo, $this->idsCupoConciliador);
    }

    private function saldoActual(): int {
        $respuesta = $this->cliente->get('/modules/productos/controller_productos.php?accion=kardex_por_sku&sku=' . urlencode($this->sku));
        $datos = json_decode($respuesta->body, true);
        $this->assertTrue($datos['success'] ?? false, 'El endpoint del kardex debe responder success=true');
        return (int) $datos['saldo_actual'];
    }

    public function test_ingreso_seguido_de_salida_deja_el_saldo_como_estaba(): void {
        $saldoInicial = $this->saldoActual();

        $csrfToken = $this->cliente->get('/modules/posiciones/views/posiciones.php')->extraerCampoOculto('csrf_token');

        $ingreso = $this->cliente->post('/modules/posiciones/controller_posiciones.php?accion=agregar_detalle', [
            'id_posicion'       => $this->posicion['id_posicion'],
            'sku_producto'      => $this->sku,
            'cantidad_cajas'    => 4,
            'lote'              => self::LOTE,
            'fecha_vencimiento' => self::VENCIMIENTO,
            'csrf_token'        => $csrfToken,
        ]);
        $this->assertStringContainsString('exito=detalle_registrado', (string) $ingreso->location);
        $this->assertSame($saldoInicial + 4, $this->saldoActual(), 'El saldo debe subir en 4 tras el Ingreso');

        $salida = $this->cliente->post('/modules/posiciones/controller_posiciones.php?accion=eliminar_detalle', [
            'id_posicion' => $this->posicion['id_posicion'],
            'csrf_token'  => $csrfToken,
        ]);
        $this->assertStringContainsString('exito=detalle_eliminado', (string) $salida->location);
        $this->assertSame($saldoInicial, $this->saldoActual(), 'El saldo debe volver al valor inicial tras la Salida');
    }
}
?>
