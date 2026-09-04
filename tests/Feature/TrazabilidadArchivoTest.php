<?php
// tests/Feature/TrazabilidadArchivoTest.php
//
// El archivo mensual de trazabilidad es, como el respaldo, algo que corre solo de madrugada y
// que nadie mira hasta el día que hace falta. Las pruebas de acá cubren las tres formas en que
// eso puede salir mal sin que nadie se entere:
//
//   1. Que el archivo salga incompleto o con filas de otro mes.
//   2. Que archivar se lleve por delante los datos de la tabla (la decisión fue justo la
//      contraria: se archiva Y se conservan las filas hasta el año).
//   3. Que el proceso se caiga por memoria cuando el mes sea grande de verdad — 10.000
//      acciones hoy con 6 usuarios, unas 175.000 cuando sean 100.
//
// Y una cuarta que no es silenciosa pero sí grave: que el nombre del mes, que viaja en la URL
// y termina siendo un nombre de archivo, deje salir de la carpeta.

use PHPUnit\Framework\TestCase;

final class TrazabilidadArchivoTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;

    // Un mes viejo e inventado, para no depender de lo que haya en la base ni ensuciar los
    // meses reales. Nadie usaba el sistema en 2019.
    private const MES_PRUEBA = '2019-03';
    private const MES_VECINO = '2019-04';
    private const MARCA = 'test_auto_archivo_traza';

    private PDO $pdo;
    private array $admin;
    private HttpClient $cliente;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/config/archivo_trazabilidad.php';

        $this->admin = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Archivo Traza Test');

        $this->cliente = new HttpClient();
        $csrf = $this->cliente->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $this->cliente->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $this->admin['cedula'],
            'contrasena_usuario' => $this->admin['contrasena'],
            'csrf_token'         => $csrf,
        ]);
    }

    protected function tearDown(): void {
        $this->pdo->prepare("DELETE FROM historial_actividades WHERE detalle LIKE :marca")
                  ->execute([':marca' => '%' . self::MARCA . '%']);

        foreach ([self::MES_PRUEBA, self::MES_VECINO] as $mes) {
            $ruta = rutaArchivoMesTrazabilidad($mes);
            if ($ruta && file_exists($ruta)) {
                unlink($ruta);
            }
        }

        TestDataFactory::borrarUsuario($this->pdo, $this->admin['id_usuario']);
    }

    // Mete acciones fechadas dentro de un mes concreto y devuelve cuántas metió.
    private function sembrarAcciones(string $mes, int $cuantas, string $etiqueta): int {
        $stmt = $this->pdo->prepare(
            "INSERT INTO historial_actividades (id_usuario, modulo, accion, detalle, fecha_hora)
             VALUES (:id, 'Pruebas', 'Acción de prueba', :detalle, :fecha)"
        );
        for ($i = 1; $i <= $cuantas; $i++) {
            $stmt->execute([
                ':id'      => $this->admin['id_usuario'],
                ':detalle' => self::MARCA . ' ' . $etiqueta . ' #' . $i,
                ':fecha'   => sprintf('%s-%02d 10:%02d:00', $mes, min(28, $i), $i % 60),
            ]);
        }
        return $cuantas;
    }

    // Duplica lo ya sembrado hasta pasar de $minimo filas. Una a una, 32.000 INSERT tardan
    // demasiado para una prueba; duplicando con INSERT ... SELECT son 12 consultas.
    private function sembrarMuchas(string $mes, int $minimo): int {
        $this->sembrarAcciones($mes, 4, 'volumen');

        $rango = rangoDelMesTrazabilidad($mes);
        $contar = $this->pdo->prepare(
            "SELECT COUNT(*) FROM historial_actividades WHERE fecha_hora >= :desde AND fecha_hora < :hasta"
        );
        $duplicar = $this->pdo->prepare(
            "INSERT INTO historial_actividades (id_usuario, modulo, accion, detalle, fecha_hora)
             SELECT id_usuario, modulo, accion, detalle, fecha_hora
             FROM (SELECT * FROM historial_actividades
                   WHERE fecha_hora >= :desde AND fecha_hora < :hasta) AS copia"
        );

        do {
            $duplicar->execute($rango);
            $contar->execute($rango);
            $total = (int) $contar->fetchColumn();
        } while ($total < $minimo);

        return $total;
    }

    private function textoDeLaHoja(string $rutaXlsx): string {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($rutaXlsx) === true, "El archivo {$rutaXlsx} no es un .xlsx válido");
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertNotFalse($xml, 'El .xlsx no trae la hoja de datos');
        return $xml;
    }

    public function test_el_archivo_trae_las_acciones_del_mes_y_ninguna_de_otro(): void {
        $delMes = $this->sembrarAcciones(self::MES_PRUEBA, 7, 'del mes');
        $this->sembrarAcciones(self::MES_VECINO, 3, 'del mes vecino');

        $resultado = archivarMesTrazabilidad($this->pdo, self::MES_PRUEBA, true);

        $this->assertSame($delMes, $resultado['filas']);
        $this->assertFileExists($resultado['ruta']);

        $hoja = $this->textoDeLaHoja($resultado['ruta']);

        // Título + encabezados + una fila por acción
        $this->assertSame($delMes + 2, substr_count($hoja, '<row '),
            'El archivo del mes no tiene una fila por acción');

        $this->assertStringContainsString('del mes #1', $hoja);
        $this->assertStringNotContainsString('del mes vecino', $hoja,
            'Se coló en el archivo una acción que pertenece a otro mes');
    }

    // La decisión de diseño fue archivar SIN borrar: las acciones se siguen buscando en
    // pantalla y se borran recién al año. Si alguien alguna vez le agrega un DELETE al
    // archivador, esta prueba lo frena.
    public function test_archivar_no_borra_ninguna_fila(): void {
        $this->sembrarAcciones(self::MES_PRUEBA, 5, 'no se borra');

        $antes = (int) $this->pdo->query("SELECT COUNT(*) FROM historial_actividades")->fetchColumn();
        archivarMesTrazabilidad($this->pdo, self::MES_PRUEBA, true);
        $despues = (int) $this->pdo->query("SELECT COUNT(*) FROM historial_actividades")->fetchColumn();

        $this->assertSame($antes, $despues,
            'Archivar tiene que copiar el mes, no vaciarlo: las filas se conservan hasta el año.');
    }

    public function test_el_mes_en_curso_no_se_archiva(): void {
        $this->assertFalse(mesTrazabilidadEstaCerrado(date('Y-m')),
            'El mes en curso sigue recibiendo acciones: archivarlo dejaría un archivo a medias.');
        $this->assertTrue(mesTrazabilidadEstaCerrado(self::MES_PRUEBA));

        $pendientes = array_column(mesesPendientesDeArchivarTrazabilidad($this->pdo), 'mes');
        $this->assertNotContains(date('Y-m'), $pendientes);
    }

    // El mes viaja en la URL (?mes=...) y termina pegado a una ruta de disco. Sin validación,
    // "../../config/chatbot_config" sería un nombre de archivo perfectamente válido.
    public function test_un_mes_con_forma_rara_no_llega_a_ser_una_ruta(): void {
        foreach (['../../config/chatbot_config', '2026-13', '2026-1', '2026/08', '', 'agosto',
                  '2026-08/../../../.env'] as $malo) {
            $this->assertNull(rutaArchivoMesTrazabilidad($malo),
                "«{$malo}» no debería producir ninguna ruta de archivo");
            $this->assertFalse(mesEstaArchivadoTrazabilidad($malo));
        }

        $this->assertNotNull(rutaArchivoMesTrazabilidad('2026-08'));
    }

    // Misma prueba de fondo que la del respaldo: lo que se vigila no es un número exacto sino
    // que el consumo NO crezca con el tamaño del mes. Escribiendo a medida que se lee, queda
    // plano; juntando todo en una variable, un mes real se lleva cientos de megas.
    public function test_archivar_no_carga_el_mes_entero_en_memoria(): void {
        // 32.000 acciones no son las 175.000 de un mes real, pero ya son suficientes para que
        // la diferencia se vea: acumulando en memoria son decenas de MB, escribiendo a medida
        // que se lee la cifra no se mueve. Con 400 filas esta prueba pasaba igual estando mal
        // —un búfer de 100 KB no lo detecta nadie— y no servía para nada.
        $sembradas = $this->sembrarMuchas(self::MES_PRUEBA, 32000);

        // SE MIDE EL PICO, no la diferencia entre antes y después, y esa es toda la gracia:
        // el búfer que se quiere detectar es una variable local del archivador, así que para
        // cuando la función devuelve ya se liberó y un antes/después da cero. Se probó de las
        // dos maneras: midiendo el delta, la prueba pasaba con el archivador roto.
        //
        // Tampoco sirve memory_get_usage(true), que informa los bloques que PHP ya le pidió al
        // sistema: PHPUnit arranca con unos 20 MB reservados y un búfer de 12 MB entra adentro
        // sin mover la cifra.
        $antes = memory_get_usage();
        memory_reset_peak_usage();
        $resultado = archivarMesTrazabilidad($this->pdo, self::MES_PRUEBA, true);
        $usada = memory_get_peak_usage() - $antes;

        $this->assertSame($sembradas, $resultado['filas']);
        // El .xlsx es un zip, y 32.000 filas parecidas comprimen tanto que el archivo queda en
        // unos cientos de KB. Lo que se mide acá es la hoja SIN comprimir, que es lo que habría
        // que sostener en memoria si esto no escribiera a medida que lee.
        $this->assertGreaterThan(10 * 1024 * 1024, strlen($this->textoDeLaHoja($resultado['ruta'])),
            'La hoja salió más chica de lo que dan 32.000 acciones: no se escribió todo');

        $this->assertLessThan(2 * 1024 * 1024, $usada,
            'El archivador está acumulando el mes en memoria en vez de escribirlo a medida que '
            . 'lo lee. Con 175.000 acciones eso lo mata por falta de memoria.');
    }

    public function test_no_quedan_archivos_a_medias_tirados_en_la_carpeta(): void {
        $this->sembrarAcciones(self::MES_PRUEBA, 5, 'sin restos');
        archivarMesTrazabilidad($this->pdo, self::MES_PRUEBA, true);

        $restos = array_merge(
            glob(dirArchivosTrazabilidad() . '*.parcial'),
            glob(dirArchivosTrazabilidad() . '*.sheet*'),
            glob(dirArchivosTrazabilidad() . '*.filas')
        );
        $this->assertSame([], $restos,
            'Quedaron temporales del armado del Excel: ' . implode(', ', array_map('basename', $restos)));
    }

    // La garantía que le da el archivado a la purga: antes de borrar un mes, se archiva.
    public function test_la_purga_archiva_el_mes_antes_de_habilitar_el_borrado(): void {
        $this->sembrarAcciones(self::MES_PRUEBA, 4, 'antes de purgar');
        $this->assertFalse(mesEstaArchivadoTrazabilidad(self::MES_PRUEBA));

        // Con 365 días de retención, 2019-03 está muchísimo más atrás del corte
        ob_start();
        $sePuedeBorrar = aseguraMesesArchivadosTrazabilidad($this->pdo, 365);
        ob_end_clean();

        $this->assertTrue($sePuedeBorrar);
        $this->assertTrue(mesEstaArchivadoTrazabilidad(self::MES_PRUEBA),
            'La purga habilitó el borrado de un mes que no quedó archivado en ningún lado.');
    }

    // ---------------------------------------------------------------------
    // Por HTTP, que es como lo usa la pantalla
    // ---------------------------------------------------------------------

    public function test_se_descarga_el_archivo_de_un_mes_ya_guardado(): void {
        $this->sembrarAcciones(self::MES_PRUEBA, 6, 'descarga');
        archivarMesTrazabilidad($this->pdo, self::MES_PRUEBA, true);

        $r = $this->cliente->get('/modules/trazabilidad/controller_trazabilidad.php'
            . '?accion=descargar_archivo_mes&mes=' . self::MES_PRUEBA);

        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('PK', $r->body, 'Lo que se descargó no es un archivo .xlsx');
    }

    public function test_pedir_el_archivo_de_un_mes_que_no_existe_no_devuelve_nada_descargable(): void {
        foreach ([self::MES_VECINO, '../../config/config', '2026-99'] as $mes) {
            $r = $this->cliente->get('/modules/trazabilidad/controller_trazabilidad.php'
                . '?accion=descargar_archivo_mes&mes=' . urlencode($mes));

            $this->assertStringStartsNotWith('PK', $r->body,
                "Se descargó algo pidiendo el mes «{$mes}», que no tiene archivo");
        }
    }

    // Esta es además la única prueba que ejercita la descarga de un Excel armado al vuelo, que
    // es el camino que comparten Productos, Rendimiento, Inventario y Despacho.
    public function test_exportar_un_mes_desde_la_pantalla_devuelve_un_excel_con_solo_ese_mes(): void {
        $this->sembrarAcciones(self::MES_PRUEBA, 5, 'exportado');
        $this->sembrarAcciones(self::MES_VECINO, 4, 'no exportado');

        $r = $this->cliente->get('/modules/trazabilidad/controller_trazabilidad.php'
            . '?accion=exportar_excel&mes=' . self::MES_PRUEBA);

        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('PK', $r->body);

        $temporal = tempnam(sys_get_temp_dir(), 'expo');
        file_put_contents($temporal, $r->body);
        $hoja = $this->textoDeLaHoja($temporal);
        unlink($temporal);

        $this->assertStringContainsString('exportado #1', $hoja);
        $this->assertStringNotContainsString('no exportado', $hoja);
    }

    public function test_sin_permiso_de_trazabilidad_no_se_baja_ningun_archivo(): void {
        $rolSinPermiso = $this->pdo->query(
            "SELECT r.id_rol FROM roles r
             WHERE r.id_rol NOT IN (
                 SELECT rp.id_rol FROM rolespermisos rp
                 JOIN permisos p ON p.id_permiso = rp.id_permiso
                 WHERE p.nombre_permiso = 'modulo_trazabilidad'
             ) LIMIT 1"
        )->fetchColumn();

        if ($rolSinPermiso === false) {
            $this->markTestSkipped('Todos los roles tienen acceso a Trazabilidad.');
        }

        $this->sembrarAcciones(self::MES_PRUEBA, 3, 'ajeno');
        archivarMesTrazabilidad($this->pdo, self::MES_PRUEBA, true);

        $ajeno = TestDataFactory::crearUsuarioPrueba($this->pdo, (int) $rolSinPermiso, 'Archivo Traza Sin Permiso');
        $otro = new HttpClient();
        $csrf = $otro->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $otro->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $ajeno['cedula'],
            'contrasena_usuario' => $ajeno['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $r = $otro->get('/modules/trazabilidad/controller_trazabilidad.php'
            . '?accion=descargar_archivo_mes&mes=' . self::MES_PRUEBA);

        TestDataFactory::borrarUsuario($this->pdo, $ajeno['id_usuario']);

        $this->assertStringStartsNotWith('PK', $r->body,
            'Un rol sin acceso a Trazabilidad se bajó el archivo del mes');
    }
}
