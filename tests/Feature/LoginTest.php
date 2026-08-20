<?php
// tests/Feature/LoginTest.php

use PHPUnit\Framework\TestCase;

final class LoginTest extends TestCase {
    private PDO $pdo;
    private array $usuario;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        $this->usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, 1, 'Login Test Admin');
    }

    protected function tearDown(): void {
        TestDataFactory::borrarUsuario($this->pdo, $this->usuario['id_usuario']);
        $this->pdo->prepare("DELETE FROM intentos_login_cuenta WHERE cedula_usuario = ?")->execute([$this->usuario['cedula']]);
        // El límite por IP es compartido por TODA la suite (todas las pruebas corren desde
        // la misma IP local) — si no se limpia acá, la prueba de bloqueo deja la IP bloqueada
        // y rompe el login de las pruebas que corran después (RolePermissionsTest, etc.).
        $this->pdo->exec("DELETE FROM intentos_login");
    }

    public function test_login_correcto_redirige_al_dashboard_de_administrador(): void {
        $cliente = new HttpClient();
        $paginaLogin = $cliente->get('/modules/login/auth.php');
        $csrfToken = $paginaLogin->extraerCampoOculto('csrf_token');
        $this->assertNotNull($csrfToken, 'La página de login debe traer un csrf_token');

        $respuesta = $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => $this->usuario['contrasena'],
            'csrf_token'         => $csrfToken,
        ]);

        $this->assertStringContainsString('admin_dashboard.php', (string) $respuesta->location);
    }

    public function test_login_con_contrasena_incorrecta_es_rechazado(): void {
        $cliente = new HttpClient();
        $csrfToken = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');

        $respuesta = $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => 'ContraseñaIncorrecta999',
            'csrf_token'         => $csrfToken,
        ]);

        $this->assertStringContainsString('error=credenciales_incorrectas', (string) $respuesta->location);
    }

    // El login es un <form method="POST"> normal (navegación, no fetch), así que un token
    // ausente ya no cae en la página en blanco de antes: se redirige de vuelta con un aviso.
    // Lo que hay que comprobar es que la sesión NO quedó autenticada — que es la garantía real
    // que este test protege, no el código HTTP en sí.
    public function test_login_sin_csrf_token_es_rechazado_y_no_autentica(): void {
        $cliente = new HttpClient();
        $cliente->get('/modules/login/auth.php'); // establece la sesión antes del POST

        $respuesta = $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => $this->usuario['contrasena'],
            // sin csrf_token
        ]);

        $this->assertSame(302, $respuesta->status);

        // Si el login se hubiera colado, la sesión ya autenticada permitiría entrar directo al
        // panel; en cambio debe seguir pidiendo login (redirige a auth_guard, no al dashboard).
        $siguienteRespuesta = $cliente->get('/modules/productos/views/productos.php');
        $this->assertSame(302, $siguienteRespuesta->status);
        $this->assertStringContainsString('login.php', (string) $siguienteRespuesta->location);
    }

    // Cubre el otro camino: una llamada fetch() (Sec-Fetch-Dest: empty) sin token sigue
    // recibiendo 403 + JSON en vez de una redirección, que es lo que el JS necesita para
    // poder mostrar el error sin abandonar la pantalla.
    public function test_login_ajax_sin_csrf_token_devuelve_403_en_json(): void {
        $cliente = new HttpClient();
        $cliente->get('/modules/login/auth.php');

        $respuesta = $cliente->post(
            '/modules/login/controller/UsuarioController.php',
            [
                'cedula_usuario'     => $this->usuario['cedula'],
                'contrasena_usuario' => $this->usuario['contrasena'],
            ],
            ['Sec-Fetch-Dest: empty']
        );

        $this->assertSame(403, $respuesta->status);
        $cuerpo = json_decode($respuesta->body, true);
        $this->assertIsArray($cuerpo);
        $this->assertFalse($cuerpo['exito']);
    }

    public function test_bloqueo_por_cuenta_tras_cinco_intentos_fallidos(): void {
        $cliente = new HttpClient();

        for ($i = 1; $i <= 5; $i++) {
            $csrfToken = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
            $cliente->post('/modules/login/controller/UsuarioController.php', [
                'cedula_usuario'     => $this->usuario['cedula'],
                'contrasena_usuario' => 'Incorrecta' . $i,
                'csrf_token'         => $csrfToken,
            ]);
        }

        // 6º intento, aunque la contraseña ahora sea la correcta: la cuenta ya debe estar bloqueada
        $csrfToken = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $respuesta = $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => $this->usuario['contrasena'],
            'csrf_token'         => $csrfToken,
        ]);

        $this->assertStringContainsString('error=demasiados_intentos', (string) $respuesta->location);
    }
}
?>
