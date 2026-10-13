<?php
// tests/Feature/DocumentosRutaImpresionTest.php
//
// Lo que sale de la impresora en Documentos de Ruta.
//
// Las cinco pestañas se imprimen y se reparten en papel: el conductor se lleva el rutero, el
// muelle las prioridades, comercial el informe. Dos cosas tienen que ser ciertas en TODAS, y
// hasta el 13 de octubre de 2026 no lo eran:
//
//   1. Que la hoja diga de qué empresa es y qué documento es. El Informe y la Trazabilidad salían
//      como una tabla suelta en una hoja en blanco: sin logo y sin título, una hoja que aparece
//      sobre un escritorio no se puede identificar.
//   2. Que no salga la burbuja del asistente. Es un botón flotante, se imprimía encima de la
//      tabla y tapaba filas.
//
// La prueba mira el MARCADO y las reglas de impresión, que es lo único comprobable sin una
// impresora: que el encabezado esté en el HTML de cada pestaña con su propio título, y que la
// hoja de estilos del chatbot lo esconda dentro de un @media print.

use PHPUnit\Framework\TestCase;

final class DocumentosRutaImpresionTest extends TestCase {
    private PDO $pdo;
    private array $usuariosCreados = [];

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
    }

    protected function tearDown(): void {
        foreach ($this->usuariosCreados as $id) {
            TestDataFactory::borrarUsuario($this->pdo, $id);
        }
    }

    private function sesionDespacho(): HttpClient {
        $usuario = TestDataFactory::crearUsuarioDespacho($this->pdo, 'Locales');
        $this->usuariosCreados[] = $usuario['id_usuario'];

        $cliente = new HttpClient();
        $csrf = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $csrf,
        ]);
        return $cliente;
    }

    // Cada pestaña lleva SU título, no uno genérico: cinco hojas que dijeran todas lo mismo no
    // servirían para distinguirlas, que es justamente para lo que está el encabezado.
    public function test_las_cinco_pestanas_llevan_encabezado_de_marca_con_su_titulo(): void {
        $cliente = $this->sesionDespacho();

        $titulos = [
            'rutero'       => 'RUTERO DE ENTREGA',
            'planilla'     => 'SEGUIMIENTO ENTREGAS',
            'informe'      => 'INFORME DE DESPACHO',
            'prioridades'  => 'PRIORIDADES PARA CARGUE',
            'trazabilidad' => 'TRAZABILIDAD DE DESPACHO',
        ];

        foreach ($titulos as $tab => $titulo) {
            $cuerpo = $cliente->get('/modules/despacho/views/documentos_ruta.php?tab=' . $tab)->body;

            $this->assertStringContainsString('doc-ruta-encabezado', $cuerpo,
                "La pestaña {$tab} se imprime sin encabezado de marca");
            $this->assertStringContainsString('nutrium_wordmark.png', $cuerpo,
                "La pestaña {$tab} se imprime sin el logo");
            $this->assertStringContainsString('<div class="doc-ruta-titulo">' . $titulo . '</div>', $cuerpo,
                "La pestaña {$tab} no dice qué documento es");
        }
    }

    // Prioridades es del día entero, no de un vehículo. Si el encabezado le pusiera "Placa" con
    // la celda vacía, quien recibe la hoja dudaría de si el dato se perdió.
    public function test_prioridades_lleva_la_fecha_en_vez_de_una_placa_vacia(): void {
        $cuerpo = $this->sesionDespacho()
                       ->get('/modules/despacho/views/documentos_ruta.php?tab=prioridades')->body;

        // Se mira SOLO la fila de datos del encabezado. Buscar "Placa" suelto en el cuerpo daría
        // un falso positivo: la tabla de prioridades tiene su propia columna Placa, con las
        // placas de los vehículos del día, que sí corresponde.
        preg_match('/<tr class="doc-ruta-fila-datos">(.*?)<\/tr>/s', $cuerpo, $m);
        $this->assertNotEmpty($m, 'El encabezado de Prioridades no trae fila de datos');

        $this->assertStringContainsString('>Fecha<', $m[1]);
        $this->assertStringNotContainsString('>Placa<', $m[1],
            'Prioridades no es de un vehículo: no debe pedir una placa que no existe');
    }

    // Y el título no puede salir dos veces: la banda verde de pantalla y el encabezado de marca
    // dicen lo mismo, así que en el papel se imprimía uno debajo del otro.
    public function test_prioridades_no_imprime_el_titulo_dos_veces(): void {
        $cuerpo = $this->sesionDespacho()
                       ->get('/modules/despacho/views/documentos_ruta.php?tab=prioridades')->body;

        $this->assertMatchesRegularExpression('/class="prioridades-titulo no-imprimir"/', $cuerpo,
            'La banda de título de pantalla tiene que quedar fuera del papel');
    }

    // La burbuja del asistente vive en el sidebar, o sea en TODAS las pantallas. Esconderla solo
    // en Despacho dejaría el mismo problema esperando en la próxima pantalla que alguien imprima,
    // así que la regla tiene que estar en la hoja del chatbot.
    public function test_la_burbuja_del_asistente_no_se_imprime_en_ninguna_pantalla(): void {
        $css = file_get_contents(dirname(__DIR__, 2) . '/assets/css/partes/15-chatbot.css');

        $this->assertMatchesRegularExpression(
            '/@media\s+print\s*\{[^}]*\.chatbot-burbuja/s',
            $css,
            'La hoja del chatbot tiene que esconder la burbuja al imprimir'
        );
        $this->assertStringContainsString('.chatbot-panel', $css);
    }

    // -----------------------------------------------------------------------------
    // Que la marca salga en TODAS las hojas, no solo en la primera
    // -----------------------------------------------------------------------------
    // Lo único que un navegador repite solo en cada hoja impresa son las filas del <thead>. Si
    // alguien saca el encabezado de ahí y lo vuelve a poner antes de la tabla, la Trazabilidad
    // —veinte hojas— vuelve a salir identificada solo en la primera, y eso no se nota hasta
    // tener el taco de hojas en la mano.
    public function test_la_marca_va_dentro_del_thead_para_repetirse_en_cada_hoja(): void {
        $cliente = $this->sesionDespacho();

        foreach (['rutero', 'planilla', 'informe', 'prioridades', 'trazabilidad'] as $tab) {
            $cuerpo = $cliente->get('/modules/despacho/views/documentos_ruta.php?tab=' . $tab)->body;

            preg_match('/<thead>(.*?)<\/thead>/s', $cuerpo, $m);
            $this->assertNotEmpty($m, "La tabla de {$tab} no tiene thead");
            $this->assertStringContainsString('doc-ruta-fila-marca', $m[1],
                "En {$tab} la marca quedó fuera del thead: saldría solo en la primera hoja");
        }
    }

    // El pie con el número de hoja va en un @page CON NOMBRE. Sin nombre sería global y le
    // cambiaría los márgenes al rótulo del Conciliador y al Formato A, que están calibrados al
    // milímetro; el propio archivo lo advertía antes de que esto existiera.
    public function test_el_numero_de_hoja_usa_una_pagina_con_nombre(): void {
        $css = file_get_contents(dirname(__DIR__, 2) . '/assets/css/partes/14-despacho.css');

        $this->assertStringContainsString('@page hoja-ruta', $css,
            'El número de hoja tiene que vivir en un @page con nombre');
        $this->assertMatchesRegularExpression('/@page hoja-ruta\s*\{[^@]*@bottom-right\s*\{[^}]*counter\(page\)/s', $css);
        $this->assertStringContainsString('.documentos-ruta { page: hoja-ruta; }', $css,
            'Sin la propiedad page, la página con nombre no se aplica a ninguna hoja');
    }

    // El ancho fijo de tabla es incompatible con la banda de marca: con table-layout:fixed el
    // navegador saca los anchos de la PRIMERA fila, que ahora es una celda con colspan, y todas
    // las columnas quedaban de un carácter de ancho con el texto en vertical. Pasó de verdad.
    public function test_las_tablas_no_usan_ancho_fijo_al_imprimir(): void {
        $css = file_get_contents(dirname(__DIR__, 2) . '/assets/css/partes/14-despacho.css');

        $this->assertDoesNotMatchRegularExpression(
            '/\.documentos-ruta \.tabla-productos \{[^}]*table-layout:\s*fixed/s',
            $css,
            'Con table-layout:fixed las columnas colapsan debajo de la banda de marca'
        );
    }}
