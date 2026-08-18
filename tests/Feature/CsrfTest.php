<?php
// tests/Feature/CsrfTest.php

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase {
    private PDO $pdo;
    private array $usuario;
    private HttpClient $cliente;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        $this->usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, 1, 'CSRF Test Admin');

        $this->cliente = new HttpClient();
        $csrfToken = $this->cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $this->cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => $this->usuario['contrasena'],
            'csrf_token'         => $csrfToken,
        ]);
    }

    protected function tearDown(): void {
        TestDataFactory::borrarUsuario($this->pdo, $this->usuario['id_usuario']);
    }

    public function test_post_sin_csrf_token_a_crear_producto_devuelve_403(): void {
        $respuesta = $this->cliente->post('/modules/productos/controller_productos.php?accion=crear', [
            'sku'    => '99999999',
            'estado' => 'Disponible',
            // sin csrf_token
        ]);

        $this->assertSame(403, $respuesta->status);
    }

    public function test_post_con_csrf_token_invalido_devuelve_403(): void {
        $respuesta = $this->cliente->post('/modules/productos/controller_productos.php?accion=crear', [
            'sku'        => '99999999',
            'estado'     => 'Disponible',
            'csrf_token' => 'un-token-que-definitivamente-no-es-valido',
        ]);

        $this->assertSame(403, $respuesta->status);
    }
}
?>
