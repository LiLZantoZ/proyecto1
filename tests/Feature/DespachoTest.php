<?php
// tests/Feature/DespachoTest.php
//
// Despacho es el módulo más grande del proyecto (11.284 líneas, el 43% del código) y no tenía
// ninguna prueba. Estas cubren lo que más caro sale si se rompe en silencio:
//
//   1. La separación entre Nacionales y Locales. Es una regla de negocio explícita del usuario
//      (2026-08-25): los dos tipos usan las mismas pantallas pero no deben verse los datos entre
//      sí. Se aplica con un fragmento SQL que hay que acordarse de poner en CADA consulta, y
//      olvidarlo en una sola no rompe nada visible — simplemente muestra de más. Es justo lo que
//      había pasado en las herramientas del chatbot.
//
//   2. Los permisos por acción del controlador. Un permiso mal escrito en el mapa
//      $permisoPorAccion no da error: deja la acción abierta.
//
//   3. CSRF en las escrituras.
//
//   4. El margen de seguridad por tipo de vehículo, que está escrito DOS veces a propósito
//      (PHP y JavaScript) y por lo tanto se puede desincronizar.
//
//   5. El archivo de datos para los libros de Excel con macros: cada libro es de UN tipo, así que
//      el archivo no puede traer nada del otro (ni siquiera para quien tiene permiso de verlo).

use PHPUnit\Framework\TestCase;

final class DespachoTest extends TestCase {
    private PDO $pdo;
    private array $datosLocales;
    private array $datosNacionales;
    private array $usuariosCreados = [];

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        $this->datosLocales    = TestDataFactory::crearDatosDespacho($this->pdo, 'Locales');
        $this->datosNacionales = TestDataFactory::crearDatosDespacho($this->pdo, 'Nacionales');
    }

    protected function tearDown(): void {
        TestDataFactory::borrarDatosDespacho($this->pdo, $this->datosLocales);
        TestDataFactory::borrarDatosDespacho($this->pdo, $this->datosNacionales);
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
    }

    // Devuelve un cliente HTTP con la sesión ya iniciada como el usuario indicado.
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

    // ── 1. Separación Nacionales / Locales ──────────────────────────────────────
    //
    // OJO con cómo se busca. La primera versión de estas pruebas buscaba directamente la
    // referencia del OTRO tipo y comprobaba que no apareciera — y siempre aparecía, porque el
    // buscador devuelve el término escrito dentro del value del <input>. La cadena estaba en la
    // página aunque la fila no estuviera. Peor todavía: la prueba espejo ("sí ve lo suyo")
    // pasaba por el mismo motivo, o sea que habría pasado igual con la separación rota.
    //
    // Por eso se busca por un PREFIJO que comparten los dos juegos de datos ('test_auto_ref').
    // Así la consulta trae las dos filas y es el recorte por tipo el único que puede dejar una
    // afuera; y el término reflejado en el input no contiene ninguna de las dos referencias
    // completas, así que no puede falsear el resultado.
    private const PREFIJO_REFERENCIA = 'test_auto_ref';
    private const PREFIJO_CLIENTE    = 'test_auto_cliente_';

    public function test_corte_separa_nacionales_de_locales(): void {
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Nacionales'));
        $cuerpo = $cliente->get('/modules/despacho/views/corte.php?busqueda='
                                . urlencode(self::PREFIJO_REFERENCIA))->body;

        $this->assertStringContainsString($this->datosNacionales['referencia'], $cuerpo,
            'Un usuario de Despacho Nacionales sí debe ver sus propias referencias');
        $this->assertStringNotContainsString($this->datosLocales['referencia'], $cuerpo,
            'Un usuario de Despacho Nacionales no debe ver una referencia de Locales');
    }

    public function test_clientes_separa_nacionales_de_locales(): void {
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Locales'));
        $cuerpo = $cliente->get('/modules/despacho/views/clientes.php?busqueda='
                                . urlencode(self::PREFIJO_CLIENTE))->body;

        $this->assertStringContainsString($this->datosLocales['deudor'], $cuerpo,
            'Un usuario de Despacho Locales sí debe ver sus propios clientes');
        $this->assertStringNotContainsString($this->datosNacionales['deudor'], $cuerpo,
            'Un usuario de Despacho Locales no debe ver un cliente de Nacionales');
    }

    public function test_el_administrador_ve_los_dos_tipos(): void {
        // El Administrador no tiene tipo_despacho: supervisa las dos operaciones y las ve enteras.
        // Es la prueba que impide "arreglar" la separación filtrando de más.
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioPrueba($this->pdo, 1, 'Admin Despacho Test'));
        $cuerpo = $cliente->get('/modules/despacho/views/corte.php?busqueda='
                                . urlencode(self::PREFIJO_REFERENCIA))->body;

        $this->assertStringContainsString($this->datosLocales['referencia'], $cuerpo);
        $this->assertStringContainsString($this->datosNacionales['referencia'], $cuerpo);
    }

    // ── 2. Permisos del controlador ─────────────────────────────────────────────

    public function test_un_empleado_no_puede_programar_un_pedido(): void {
        // El Empleado (rol 2) no tiene ningún permiso de Despacho. Ni siquiera ve el menú, pero
        // ocultar un botón no es control de acceso: lo que importa es que el controlador corte.
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioPrueba($this->pdo, 2, 'Empleado Despacho Test'));

        $token = $cliente->get('/modules/productos/views/productos.php')->extraerCampoOculto('csrf_token');
        $respuesta = $cliente->post('/modules/despacho/controller_despacho.php?accion=guardar_programacion', [
            'referencia'  => $this->datosLocales['referencia'],
            'parte'       => '',
            'observacion' => 'test_auto_no_deberia_guardarse',
            'csrf_token'  => $token,
        ]);

        $this->assertSame(302, $respuesta->status);
        $this->assertStringContainsString('acceso_denegado', (string) $respuesta->location);

        $stmt = $this->pdo->prepare("SELECT observacion FROM despacho_programacion WHERE id_programacion = ?");
        $stmt->execute([$this->datosLocales['idProgramacion']]);
        $this->assertNotSame('test_auto_no_deberia_guardarse', $stmt->fetchColumn(),
            'Sin permiso de Despacho, la programación no debe haberse modificado');
    }

    public function test_un_usuario_de_despacho_si_puede_programar_un_pedido(): void {
        // Contracara: comprueba que el permiso no esté cortando de más y que la ruta funciona.
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Locales'));

        $token = $cliente->get('/modules/despacho/views/programacion.php')->extraerCampoOculto('csrf_token');
        $this->assertNotNull($token, 'No se pudo leer el token CSRF de Programación');

        $respuesta = $cliente->post('/modules/despacho/controller_despacho.php?accion=guardar_programacion', [
            'referencia'  => $this->datosLocales['referencia'],
            'parte'       => '',
            'observacion' => 'test_auto_si_debe_guardarse',
            'csrf_token'  => $token,
        ]);

        $this->assertSame(302, $respuesta->status);

        $stmt = $this->pdo->prepare("SELECT observacion FROM despacho_programacion WHERE id_programacion = ?");
        $stmt->execute([$this->datosLocales['idProgramacion']]);
        $this->assertSame('test_auto_si_debe_guardarse', $stmt->fetchColumn());
    }

    // ── 3. CSRF ─────────────────────────────────────────────────────────────────

    public function test_programar_sin_csrf_no_guarda_nada(): void {
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Locales'));

        $cliente->post('/modules/despacho/controller_despacho.php?accion=guardar_programacion', [
            'referencia'  => $this->datosLocales['referencia'],
            'parte'       => '',
            'observacion' => 'test_auto_sin_csrf',
            // sin csrf_token
        ]);

        $stmt = $this->pdo->prepare("SELECT observacion FROM despacho_programacion WHERE id_programacion = ?");
        $stmt->execute([$this->datosLocales['idProgramacion']]);
        $this->assertNotSame('test_auto_sin_csrf', $stmt->fetchColumn(),
            'Una petición sin token CSRF no debe modificar la programación');
    }

    // ── 4. Margen de seguridad por tipo de vehículo ─────────────────────────────

    public function test_margen_de_seguridad_por_tipo_de_vehiculo(): void {
        // Turbo y Sencillo descuentan 600 kg; cualquier otro tipo, 3.000. El valor está escrito
        // dos veces a propósito (acá y en layouts/scripts_despacho.js, que decide en el navegador
        // si un pedido entra): si alguien cambia uno solo, los dos lados dejan de coincidir y el
        // aviso del modal contradice a lo que el servidor calcula.
        require_once __DIR__ . '/../../modules/despacho/model_despacho.php';

        $this->assertSame(600, margenSeguridadDespachoKg('Turbo'));
        $this->assertSame(600, margenSeguridadDespachoKg('Sencillo'));
        // Sin distinguir mayúsculas, que es como lo escribe el usuario en el modal
        $this->assertSame(600, margenSeguridadDespachoKg('  turbo '));
        // Un tipo desconocido cae en el margen grande: es el lado seguro para equivocarse
        $this->assertSame(3000, margenSeguridadDespachoKg('Tractomula'));
        $this->assertSame(3000, margenSeguridadDespachoKg(null));

        $this->assertSame(4400.0, capacidadUtilDespacho(5000, 'Turbo'));
        $this->assertSame(2000.0, capacidadUtilDespacho(5000, 'Tractomula'));
        // Un vehículo que no supera el margen no puede cargar nada — nunca un número negativo.
        // Se compara con assertEquals y no con assertSame porque en ese caso max() devuelve el
        // entero 0 y no un float, a diferencia del resto de las respuestas de la función. Es una
        // rareza del tope, no algo de lo que dependa nadie: lo que importa es que no sea negativo.
        $this->assertEquals(0, capacidadUtilDespacho(1000, 'Tractomula'));
        $this->assertGreaterThanOrEqual(0, capacidadUtilDespacho(100, 'Turbo'));
    }

    // ── 5. Datos para los libros de Excel con macros ─────────────────────────────

    // Filas de una hoja del arreglo que arma hojasDespachoParaExcelMacros(), por nombre.
    private function filasDeHoja(array $hojas, string $nombre): array {
        foreach ($hojas as $h) {
            if ($h['nombreHoja'] === $nombre) { return $h['filas']; }
        }
        $this->fail("El archivo para Excel no trae la hoja {$nombre}");
    }

    public function test_datos_para_excel_con_macros_trae_solo_un_tipo(): void {
        require_once __DIR__ . '/../../modules/despacho/helper_exportar_excel_macros.php';
        $hojas = hojasDespachoParaExcelMacros($this->pdo, 'Locales');

        // El libro busca las hojas por nombre: si se renombra una acá, el botón del libro falla
        $this->assertSame(['INFO', 'MAESTRA PRODUCTOS', 'UBICACIONES', 'BD CLIENTES', 'VEHÍCULOS', 'BD PEDIDOS SAP',
                           'BD CORTE', 'BD PROGRAMACIÓN', 'BD FORMATO A', 'BD FA DETALLE', 'BD FA PRODUCTOS'],
                          array_column($hojas, 'nombreHoja'));
        $this->assertContains(['Tipo de despacho', 'Locales'], $this->filasDeHoja($hojas, 'INFO'));

        $referencias = array_column($this->filasDeHoja($hojas, 'BD CORTE'), 0);
        $this->assertContains($this->datosLocales['referencia'], $referencias);
        $this->assertNotContains($this->datosNacionales['referencia'], $referencias,
            'El archivo de Locales no debe traer el corte de Nacionales');

        $deudores = array_column($this->filasDeHoja($hojas, 'BD CLIENTES'), 0);
        $this->assertContains($this->datosLocales['deudor'], $deudores);
        $this->assertNotContains($this->datosNacionales['deudor'], $deudores);

        $placas = array_column($this->filasDeHoja($hojas, 'BD PROGRAMACIÓN'), 3);
        $this->assertContains($this->datosLocales['placa'], $placas);
        $this->assertNotContains($this->datosNacionales['placa'], $placas);
    }

    public function test_datos_para_excel_con_macros_respeta_el_tipo_del_usuario(): void {
        // Un usuario de Nacionales que cambia ?tipo=Locales en la dirección igual baja lo suyo
        $cliente = $this->sesionDe(TestDataFactory::crearUsuarioDespacho($this->pdo, 'Nacionales'));
        $respuesta = $cliente->get('/modules/despacho/controller_despacho.php?accion=exportar_para_excel&tipo=Locales');

        $this->assertStringStartsWith('PK', $respuesta->body, 'La descarga tiene que ser un .xlsx');
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx_test');
        file_put_contents($ruta, $respuesta->body);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($ruta) === true);
        $xml = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (strpos($zip->getNameIndex($i), 'xl/worksheets/sheet') === 0) {
                $xml .= $zip->getFromIndex($i);
            }
        }
        $zip->close();
        unlink($ruta);

        $this->assertStringContainsString($this->datosNacionales['referencia'], $xml);
        $this->assertStringNotContainsString($this->datosLocales['referencia'], $xml);
    }
}
