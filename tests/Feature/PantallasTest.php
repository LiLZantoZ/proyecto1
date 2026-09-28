<?php
// tests/Feature/PantallasTest.php
//
// Abre TODAS las pantallas del sistema con un Administrador y comprueba tres cosas que ninguna
// otra prueba miraba:
//
//   1. Que respondan 200 y sin errores ni avisos de PHP en el HTML.
//
//   2. Que no se escape código PHP sin ejecutar. Este caso apareció de verdad al partir el CSS:
//      un archivo incluido traía una etiqueta de CIERRE de PHP dentro de un comentario de una
//      línea. Da igual que esté comentada: cierra el bloque lo mismo, y a partir de ahí el resto
//      del archivo sale impreso como texto en la página. No había error, ni aviso, ni código
//      distinto de 200 — la página simplemente se veía rota, y ninguna prueba lo notaba.
//      (Este comentario tampoco puede escribir esa etiqueta: al redactarlo se rompió este mismo
//      archivo y PHPUnit reportó que la clase no existía.)
//
//   3. Que cada pantalla enlace las hojas de estilo. El proyecto ya tropezó varias veces con
//      estilos que no llegaban al navegador; que la página cargue no significa que se vea.

use PHPUnit\Framework\TestCase;

final class PantallasTest extends TestCase {
    private PDO $pdo;
    private array $usuario;
    private HttpClient $cliente;

    // Todas las pantallas que un Administrador puede abrir.
    private const PANTALLAS = [
        '/modules/inicio/admin/admin_dashboard.php',
        '/modules/usuarios/views/usuarios.php',
        '/modules/posiciones/views/posiciones.php',
        '/modules/productos/views/productos.php',
        '/modules/tienda/views/tienda.php',
        '/modules/inventario/views/conteo_inventario.php',
        '/modules/trazabilidad/views/trazabilidad.php',
        '/modules/rendimiento/views/rendimiento.php',
        '/modules/notificaciones/views/notificaciones.php',
        '/modules/formato_conciliador/views/formato_conciliador.php',
        '/modules/despacho/views/pedidos.php',
        '/modules/despacho/views/corte.php',
        '/modules/despacho/views/facturacion.php',
        '/modules/despacho/views/programacion.php',
        '/modules/despacho/views/pendientes.php',
        '/modules/despacho/views/picking.php',
        '/modules/despacho/views/formato_a.php',
        '/modules/despacho/views/consolidado_comercial.php',
        '/modules/despacho/views/documentos_ruta.php',
        '/modules/despacho/views/historial.php',
        '/modules/despacho/views/clientes.php',
        '/modules/citas/views/citas.php',
        // La pantalla pública de agendamiento no exige sesión, pero es una pantalla más:
        // tiene que cargar y enlazar las mismas hojas de estilo que el resto.
        '/public/agendar_cita.php',
        '/public/estado_cita.php',
    ];

    // Cuántas hojas de estilo emite modules/inicio/layout/estilos.php
    private const HOJAS_DE_ESTILO = 16;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        // Rol 6 (Administrador) y no 1 (Administrativo): esta prueba abre TODAS las pantallas,
        // y Administrar Usuarios es la única que el Administrativo no puede ver. Con el rol 1
        // esa pantalla devolvería un 302 y la prueba diría que está rota cuando funciona bien.
        $this->usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, 6, 'Pantallas Test Admin');

        $this->cliente = new HttpClient();
        $token = $this->cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $this->cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->usuario['cedula'],
            'contrasena_usuario' => $this->usuario['contrasena'],
            'csrf_token'         => $token,
        ]);
    }

    protected function tearDown(): void {
        TestDataFactory::borrarUsuario($this->pdo, $this->usuario['id_usuario']);
    }

    public function test_todas_las_pantallas_responden_sin_errores_de_php(): void {
        foreach (self::PANTALLAS as $ruta) {
            $respuesta = $this->cliente->get($ruta);

            $this->assertSame(200, $respuesta->status, "{$ruta} no respondió 200");

            foreach (['Fatal error', 'Parse error', 'Uncaught', 'Warning:', 'Notice:', 'Deprecated:'] as $senal) {
                $this->assertStringNotContainsString($senal, $respuesta->body,
                    "{$ruta} muestra «{$senal}» en el HTML");
            }
        }
    }

    public function test_ninguna_pantalla_escupe_codigo_php_sin_ejecutar(): void {
        foreach (self::PANTALLAS as $ruta) {
            $cuerpo = $this->cliente->get($ruta)->body;

            // '<?php' en la respuesta significa que el intérprete no lo procesó: casi siempre,
            // una etiqueta de cierre de más en algún archivo incluido.
            $this->assertStringNotContainsString('<' . '?php', $cuerpo,
                "{$ruta} está imprimiendo código PHP en vez de ejecutarlo");

            // Señal del mismo problema, más específica: una concatenación de PHP visible en el
            // HTML. Es lo que apareció cuando estilos.php se rompió.
            $this->assertStringNotContainsString("' . BASE_URL . '", $cuerpo,
                "{$ruta} está imprimiendo código PHP en vez de ejecutarlo");
        }
    }

    // Las imágenes que el CSS pide con url(...) se resuelven contra la carpeta DEL ARCHIVO CSS,
    // no contra la página. Al partir style.css en assets/css/partes/, esos archivos bajaron un
    // directorio y la única url() del proyecto —la foto del almacén que hace de fondo de todo el
    // sistema— pasó a apuntar a una carpeta que no existe. El fondo quedó verde plano.
    //
    // No lo detectó nada: el CSS era idéntico byte a byte (verificado), las páginas respondían
    // 200 y las hojas se enlazaban bien. La ruta rota vivía DENTRO del CSS. Lo vio el usuario.
    public function test_las_imagenes_que_pide_el_css_existen(): void {
        $raiz = dirname(__DIR__, 2);
        $rotas = [];

        foreach (glob($raiz . '/assets/css/**/*.css') + glob($raiz . '/assets/css/*.css') as $css) {
            preg_match_all('#url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)#', file_get_contents($css), $m);
            foreach ($m[1] as $referencia) {
                // Las imágenes incrustadas y las externas no dependen de dónde esté el archivo
                if (str_starts_with($referencia, 'data:') || str_starts_with($referencia, 'http')) {
                    continue;
                }
                $destino = realpath(dirname($css) . '/' . $referencia);
                if ($destino === false || !is_file($destino)) {
                    $rotas[] = basename($css) . '  ->  ' . $referencia;
                }
            }
        }

        $this->assertSame([], $rotas,
            "El CSS pide imágenes que no existen en esa ruta:\n  " . implode("\n  ", $rotas));
    }

    public function test_todas_las_pantallas_enlazan_las_hojas_de_estilo(): void {
        foreach (self::PANTALLAS as $ruta) {
            $cuerpo = $this->cliente->get($ruta)->body;

            $encontradas = preg_match_all('#/assets/css/partes/[0-9]{2}-[a-z-]+\.css#', $cuerpo);
            $this->assertSame(self::HOJAS_DE_ESTILO, $encontradas,
                "{$ruta} enlaza {$encontradas} hojas de estilo en vez de " . self::HOJAS_DE_ESTILO);

            // El ?v= es lo que evita que el navegador siga sirviendo la versión vieja de una hoja
            // después de un despliegue. Sin él, un cambio de estilos "no aparece" aunque esté.
            $this->assertMatchesRegularExpression('#/assets/css/partes/01-base\.css\?v=\d+#', $cuerpo,
                "{$ruta} enlaza las hojas sin el ?v= de cache-busting");
        }
    }
}
