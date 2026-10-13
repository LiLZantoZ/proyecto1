<?php
// tests/Feature/PlanoPosicionesTest.php
// El plano dibuja las posiciones como cuadrícula leyendo las coordenadas que ya trae el código de
// cada ubicación: `HM5N1A2` es la sección H, módulo 5, nivel 1, lado A, puesto 2.
//
// Lo que hay que proteger acá no es el dibujo (eso se ve), sino dos cosas que no se ven:
//   · que NINGUNA posición se pierda por el camino — si una no se puede ubicar en la cuadrícula
//     tiene que salir listada aparte, no desaparecer;
//   · que el plano y la grilla de tarjetas cuenten lo mismo sobre la misma posición.

use PHPUnit\Framework\TestCase;

final class PlanoPosicionesTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;

    // El pasillo de prueba usa el prefijo entero porque `pasillo` es varchar(10) y no entra nada
    // más. Las ubicaciones NO pueden llevarlo: tienen que respetar el formato de coordenadas,
    // que es justamente lo que estas pruebas ejercitan.
    private const PASILLO_PRUEBA = 'test_auto_';
    private const SECCION_PRUEBA = 'ZZ';

    private PDO $pdo;
    private PosicionModel $model;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;

        require_once __DIR__ . '/../../modules/posiciones/model_posiciones.php';
        $this->model = new PosicionModel();

        $this->borrarPasilloDePrueba();
    }

    protected function tearDown(): void {
        $this->borrarPasilloDePrueba();
    }

    private function borrarPasilloDePrueba(): void {
        $this->pdo->prepare("DELETE FROM posiciones WHERE pasillo = ?")->execute([self::PASILLO_PRUEBA]);
    }

    private function crearPosicion(string $ubicacion, ?string $seccion = self::SECCION_PRUEBA): int {
        $this->pdo->prepare(
            "INSERT INTO posiciones (ubicacion, pasillo, seccion_fisica, estado)
             VALUES (?, ?, ?, 'Disponible')"
        )->execute([$ubicacion, self::PASILLO_PRUEBA, $seccion]);
        return (int) $this->pdo->lastInsertId();
    }

    // -----------------------------------------------------------------------------------------
    // Leer las coordenadas del código
    // -----------------------------------------------------------------------------------------

    public function test_las_coordenadas_salen_del_codigo_de_la_ubicacion(): void {
        $this->assertSame(
            ['seccion' => 'H', 'modulo' => 5, 'nivel' => 1, 'lado' => 'A', 'puesto' => 2],
            PosicionModel::coordenadasDeUbicacion('HM5N1A2')
        );

        // Secciones de dos letras (LL, MM, QQ...) existen de verdad en el layout importado.
        $this->assertSame(
            ['seccion' => 'LL', 'modulo' => 4, 'nivel' => 7, 'lado' => 'A', 'puesto' => 1],
            PosicionModel::coordenadasDeUbicacion('LLM4N7A1')
        );
    }

    // Un código que no sigue el patrón no es un error: "Crear Posiciones" e "Importar Excel"
    // aceptan texto libre. Devolver null es lo que permite listarlo aparte en vez de romper.
    public function test_un_codigo_que_no_es_una_coordenada_devuelve_null(): void {
        foreach (['', 'AM1N1', 'test_auto_123456', 'PISO 3', 'M1N1A1', '1M1N1A1'] as $codigo) {
            $this->assertNull(
                PosicionModel::coordenadasDeUbicacion($codigo),
                "«{$codigo}» no es una coordenada y no debería leerse como tal"
            );
        }
    }

    // -----------------------------------------------------------------------------------------
    // Nada se pierde
    // -----------------------------------------------------------------------------------------

    // La prueba que más importa: el plano tiene que devolver EXACTAMENTE tantas posiciones como
    // tiene el pasillo en la base. Si alguna no se puede dibujar va en `sin_coordenadas`, pero
    // ninguna puede evaporarse — una posición que no se ve y tampoco se nombra es una posición
    // perdida, y nadie se entera hasta que falta una estiba.
    public function test_el_plano_no_pierde_ninguna_posicion_de_ningun_pasillo(): void {
        $pasillos = $this->pdo->query(
            "SELECT pasillo, COUNT(*) AS total
               FROM posiciones
              WHERE pasillo IS NOT NULL AND pasillo <> ''
              GROUP BY pasillo"
        )->fetchAll(PDO::FETCH_ASSOC);

        $this->assertNotEmpty($pasillos, 'Se necesitan posiciones reales con pasillo para esta prueba');

        foreach ($pasillos as $fila) {
            $plano = $this->model->obtenerPlano($fila['pasillo']);

            $enCuadricula = 0;
            foreach ($plano['secciones'] as $seccion) {
                $enCuadricula += count($seccion['posiciones']);
            }

            $this->assertSame(
                (int) $fila['total'],
                $enCuadricula + count($plano['sin_coordenadas']),
                "El plano del pasillo {$fila['pasillo']} no devuelve todas sus posiciones"
            );
            $this->assertSame((int) $fila['total'], $plano['total']);
        }
    }

    public function test_una_ubicacion_sin_coordenadas_se_lista_aparte_en_vez_de_desaparecer(): void {
        $this->crearPosicion('ZZM1N1A1');
        $idSuelta = $this->crearPosicion('BODEGA DEL FONDO');

        $plano = $this->model->obtenerPlano(self::PASILLO_PRUEBA);

        $this->assertCount(1, $plano['sin_coordenadas'], 'La ubicación sin coordenadas tiene que salir listada');
        $this->assertSame($idSuelta, (int) $plano['sin_coordenadas'][0]['id_posicion']);
        $this->assertSame(2, $plano['total'], 'El total cuenta las dos: la dibujable y la suelta');
    }

    // Sin pasillo no hay cuadrícula a la que pertenecer. Se cuenta aparte para poder avisarlo en
    // pantalla, que es lo que hace posiciones.php con `sin_pasillo`.
    public function test_una_posicion_sin_pasillo_se_cuenta_pero_no_entra_a_ninguna_cuadricula(): void {
        $antes = $this->model->pasillosDelPlano()['sin_pasillo'];

        $posicion = TestDataFactory::crearPosicionPrueba($this->pdo);   // se crea sin pasillo
        $despues = $this->model->pasillosDelPlano();

        $this->assertSame($antes + 1, $despues['sin_pasillo']);
        foreach ($despues['pasillos'] as $pasillo) {
            $this->assertNotSame('', $pasillo['pasillo']);
        }

        TestDataFactory::borrarPosicion($this->pdo, $posicion['id_posicion']);
    }

    // -----------------------------------------------------------------------------------------
    // La forma del rack
    // -----------------------------------------------------------------------------------------

    public function test_los_niveles_bajan_y_las_columnas_van_por_modulo_y_puesto(): void {
        foreach (['ZZM2N1A1', 'ZZM1N3A2', 'ZZM1N1A1', 'ZZM2N1A2', 'ZZM1N1A2'] as $ubicacion) {
            $this->crearPosicion($ubicacion);
        }

        $seccion = $this->model->obtenerPlano(self::PASILLO_PRUEBA)['secciones'][0];

        // El nivel más alto primero: así se dibuja el rack como se ve estando parado enfrente.
        $this->assertSame([3, 1], $seccion['niveles']);

        $this->assertSame(
            [['modulo' => 1, 'puesto' => 1], ['modulo' => 1, 'puesto' => 2], ['modulo' => 2, 'puesto' => 1], ['modulo' => 2, 'puesto' => 2]],
            $seccion['columnas']
        );
    }

    // El rack real tiene huecos: en la sección H del pasillo 5, el módulo 4 no tiene los niveles 1
    // a 3. Los ejes igual tienen que cubrirlos, para que el dibujo deje el hueco en su lugar en
    // vez de correr las celdas y dejar de coincidir con el rack de verdad.
    public function test_los_ejes_cubren_los_huecos_del_rack(): void {
        $this->crearPosicion('ZZM1N1A1');
        $this->crearPosicion('ZZM1N2A1');
        $this->crearPosicion('ZZM2N2A1');   // el módulo 2 no tiene nivel 1: ese es el hueco

        $seccion = $this->model->obtenerPlano(self::PASILLO_PRUEBA)['secciones'][0];

        $celdasDeLaCuadricula = count($seccion['niveles']) * count($seccion['columnas']) * count($seccion['lados']);
        $this->assertSame(4, $celdasDeLaCuadricula, 'La cuadrícula es 2 niveles × 2 columnas × 1 lado');
        $this->assertCount(3, $seccion['posiciones'], 'Pero solo 3 de esas 4 celdas existen de verdad');
    }

    public function test_cada_lado_del_rack_sale_por_separado(): void {
        $this->crearPosicion('ZZM1N1A1');
        $this->crearPosicion('ZZM1N1B1');

        $seccion = $this->model->obtenerPlano(self::PASILLO_PRUEBA)['secciones'][0];

        $this->assertSame(['A', 'B'], $seccion['lados']);
    }

    public function test_pedir_una_seccion_devuelve_solo_esa(): void {
        $this->crearPosicion('ZZM1N1A1', 'ZZ');
        $this->crearPosicion('YYM1N1A1', 'YY');

        $soloZZ = $this->model->obtenerPlano(self::PASILLO_PRUEBA, 'ZZ');

        $this->assertCount(1, $soloZZ['secciones']);
        $this->assertSame('ZZ', $soloZZ['secciones'][0]['seccion']);
        $this->assertCount(2, $this->model->obtenerPlano(self::PASILLO_PRUEBA)['secciones']);
    }

    // -----------------------------------------------------------------------------------------
    // El plano y las tarjetas cuentan lo mismo
    // -----------------------------------------------------------------------------------------

    // Las dos vistas muestran las MISMAS posiciones. Si el estado que calcula una no fuera el que
    // calcula la otra, el color de una celda contradiría al de su tarjeta y no habría forma de
    // saber cuál creer.
    public function test_el_plano_y_la_grilla_dicen_el_mismo_estado_de_la_misma_posicion(): void {
        $ocupadas = $this->pdo->query(
            "SELECT DISTINCT pos.pasillo, pos.id_posicion
               FROM posiciones pos
               JOIN detalle_posiciones dp ON dp.id_posicion = pos.id_posicion
              WHERE pos.pasillo IS NOT NULL AND pos.pasillo <> ''"
        )->fetchAll(PDO::FETCH_ASSOC);

        if (empty($ocupadas)) {
            $this->markTestSkipped('No hay posiciones ocupadas con pasillo para comparar');
        }

        // El estado que ve la grilla de tarjetas, indexado por posición
        $estadoSegunLaGrilla = [];
        $pagina = 1;
        do {
            $resultado = $this->model->obtenerTodasPaginado('', '', '', 'ocupada', $pagina, 200);
            foreach ($resultado['filas'] as $fila) {
                $estadoSegunLaGrilla[(int) $fila['id_posicion']] = $fila['estado_producto'];
            }
            $pagina++;
        } while ($pagina <= $resultado['total_paginas']);

        $comparadas = 0;
        foreach (array_unique(array_column($ocupadas, 'pasillo')) as $pasillo) {
            foreach ($this->model->obtenerPlano($pasillo)['secciones'] as $seccion) {
                foreach ($seccion['posiciones'] as $celda) {
                    $id = (int) $celda['id_posicion'];
                    if (!isset($estadoSegunLaGrilla[$id])) continue;

                    $this->assertSame(
                        $estadoSegunLaGrilla[$id],
                        $celda['estado_producto'],
                        "La posición {$celda['ubicacion']} tiene un estado en la grilla y otro en el plano"
                    );
                    $comparadas++;
                }
            }
        }

        $this->assertGreaterThan(0, $comparadas, 'No se comparó ninguna posición');
    }

    // -----------------------------------------------------------------------------------------
    // La pantalla
    // -----------------------------------------------------------------------------------------

    public function test_la_pantalla_trae_el_plano_con_sus_pasillos(): void {
        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Plano Pantalla');

        $cliente = new HttpClient();
        $csrf = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $respuesta = $cliente->get('/modules/posiciones/views/posiciones.php');

        $this->assertSame(200, $respuesta->status);
        $this->assertStringContainsString('data-vista="plano"', $respuesta->body, 'Falta el botón para cambiar de vista');
        $this->assertStringContainsString('id="plano-contenido"', $respuesta->body);
        $this->assertStringContainsString('btn-pasillo-plano', $respuesta->body, 'Faltan los botones de pasillo');
        $this->assertStringContainsString('scripts_plano.js', $respuesta->body);

        TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
    }

    public function test_el_endpoint_del_plano_devuelve_la_cuadricula_en_json(): void {
        $this->crearPosicion('ZZM1N1A1');
        $this->crearPosicion('ZZM1N2B2');

        $usuario = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Plano Json');

        $cliente = new HttpClient();
        $csrf = $cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $usuario['cedula'],
            'contrasena_usuario' => $usuario['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $respuesta = $cliente->get(
            '/modules/posiciones/controller_posiciones.php?accion=plano&pasillo=' . urlencode(self::PASILLO_PRUEBA)
        );

        $this->assertSame(200, $respuesta->status);
        $datos = json_decode($respuesta->body, true);

        $this->assertIsArray($datos, 'La respuesta tiene que ser JSON');
        $this->assertSame(2, $datos['total']);
        $this->assertCount(1, $datos['secciones']);
        $this->assertSame(['A', 'B'], $datos['secciones'][0]['lados']);

        TestDataFactory::borrarUsuario($this->pdo, $usuario['id_usuario']);
    }

    // Sin pasillo no hay nada que dibujar, y eso no puede ser una consulta a la base entera.
    public function test_pedir_el_plano_sin_pasillo_no_devuelve_la_bodega_completa(): void {
        $vacio = $this->model->obtenerPlano('');

        $this->assertSame(0, $vacio['total']);
        $this->assertSame([], $vacio['secciones']);
    }
}
