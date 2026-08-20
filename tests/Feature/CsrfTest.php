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

    // Un envío de formulario real (Sec-Fetch-Dest: document, que es lo que manda el navegador
    // en una navegación normal — no hay que fijarlo a mano acá porque es el valor por defecto
    // que asume validarCSRF() cuando la cabecera no llega, como con este cliente de pruebas)
    // ya NO cae en una página en blanco con un 403: se redirige de vuelta a la pantalla de
    // origen (o, sin Referer como en este caso, al login) con un aviso flotante. Lo que importa
    // verificar es que la acción NO se ejecutó — el producto no debe quedar creado.
    public function test_post_sin_csrf_token_a_crear_producto_no_crea_el_registro_y_redirige(): void {
        $respuesta = $this->cliente->post('/modules/productos/controller_productos.php?accion=crear', [
            'sku'    => '99999999',
            'estado' => 'Disponible',
            // sin csrf_token
        ]);

        $this->assertSame(302, $respuesta->status);
        $this->assertNotNull($respuesta->location);

        $existe = $this->pdo->query("SELECT COUNT(*) FROM productos WHERE Sku = '99999999'")->fetchColumn();
        $this->assertSame(0, (int) $existe, 'La petición sin CSRF no debe haber creado el producto');
    }

    public function test_post_con_csrf_token_invalido_no_crea_el_registro_y_redirige(): void {
        $respuesta = $this->cliente->post('/modules/productos/controller_productos.php?accion=crear', [
            'sku'        => '99999999',
            'estado'     => 'Disponible',
            'csrf_token' => 'un-token-que-definitivamente-no-es-valido',
        ]);

        $this->assertSame(302, $respuesta->status);

        $existe = $this->pdo->query("SELECT COUNT(*) FROM productos WHERE Sku = '99999999'")->fetchColumn();
        $this->assertSame(0, (int) $existe, 'La petición con CSRF inválido no debe haber creado el producto');
    }

    // Una llamada fetch() real (como las que usan los modales de la app) manda
    // Sec-Fetch-Dest: empty — a esas SÍ les sigue llegando 403 + JSON, nunca una redirección:
    // el JS que las dispara no navega a ningún lado, así que redirigir no tendría destinatario.
    public function test_ajax_sin_csrf_token_devuelve_403_en_json(): void {
        $respuesta = $this->cliente->post(
            '/modules/productos/controller_productos.php?accion=crear',
            ['sku' => '99999999', 'estado' => 'Disponible'],
            ['Sec-Fetch-Dest: empty']
        );

        $this->assertSame(403, $respuesta->status);
        $cuerpo = json_decode($respuesta->body, true);
        $this->assertIsArray($cuerpo);
        $this->assertFalse($cuerpo['exito']);
    }
}
?>
