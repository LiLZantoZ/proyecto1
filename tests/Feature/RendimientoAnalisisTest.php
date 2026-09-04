<?php
// tests/Feature/RendimientoAnalisisTest.php
//
// Pruebas del panel de análisis detallado de Rendimiento. Las estadísticas son el tipo de
// código que nunca "falla": si una cuenta está mal, no revienta nada — sale un número, alguien
// lo lee y toma una decisión con él. Por eso lo que se fija acá son las decisiones de cálculo
// que se tomaron a propósito y que a simple vista podrían parecer errores:
//
//   - el promedio se divide por los días TRABAJADOS, no por los de la ventana;
//   - la comparación entre meses corta los dos el mismo día del mes;
//   - las horas y los días de la semana sin actividad se devuelven en cero, no se omiten;
//   - las acciones de cuentas borradas suman al total pero no al conteo de personas.

use PHPUnit\Framework\TestCase;

final class RendimientoAnalisisTest extends TestCase {
    private const ROL_ADMINISTRADOR = 1;
    private const MARCA = 'test_auto_analisis_rend';

    private PDO $pdo;
    private array $admin;
    private HttpClient $cliente;

    protected function setUp(): void {
        global $pdo;
        $this->pdo = $pdo;
        require_once dirname(__DIR__, 2) . '/modules/rendimiento/model_rendimiento.php';

        $this->admin = TestDataFactory::crearUsuarioPrueba($this->pdo, self::ROL_ADMINISTRADOR, 'Analisis Rend Test');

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
        TestDataFactory::borrarUsuario($this->pdo, $this->admin['id_usuario']);
    }

    // Siembra $cuantas acciones fechadas $diasAtras días antes de hoy.
    private function sembrar(int $diasAtras, int $cuantas, string $etiqueta, $idUsuario = null): void {
        $fecha = date('Y-m-d', strtotime("-{$diasAtras} days")) . ' 10:00:00';
        $this->sembrarEnFecha($fecha, $cuantas, $etiqueta, $idUsuario);
    }

    private function sembrarEnFecha(string $fecha, int $cuantas, string $etiqueta, $idUsuario = null): void {
        $stmt = $this->pdo->prepare(
            "INSERT INTO historial_actividades (id_usuario, modulo, accion, detalle, fecha_hora)
             VALUES (:id, 'Pruebas', :accion, :detalle, :fecha)"
        );
        for ($i = 1; $i <= $cuantas; $i++) {
            $stmt->execute([
                ':id'      => $idUsuario ?? $this->admin['id_usuario'],
                ':accion'  => 'Acción de prueba ' . $etiqueta,
                ':detalle' => self::MARCA . ' ' . $etiqueta . ' #' . $i,
                ':fecha'   => $fecha,
            ]);
        }
    }

    public function test_la_ventana_solo_acepta_los_valores_de_la_lista(): void {
        foreach ([30, 90, 365] as $valido) {
            $this->assertSame($valido, ventanaRendimientoValida($valido));
            $this->assertSame($valido, ventanaRendimientoValida((string) $valido));
        }

        // Cualquier otra cosa cae al valor por defecto. El número viene de la URL y termina
        // dentro de un INTERVAL de SQL, así que no puede pasar tal cual.
        foreach ([7, 0, -1, 999999, 'abc', '90; DROP TABLE usuarios', '', null] as $invalido) {
            $this->assertSame(RENDIMIENTO_VENTANA_POR_DEFECTO, ventanaRendimientoValida($invalido),
                'Un valor fuera de la lista blanca tiene que caer al periodo por defecto');
        }
    }

    public function test_solo_se_cuentan_las_acciones_dentro_de_la_ventana(): void {
        $antes30  = obtenerResumenGeneral($this->pdo, 30)['total_acciones'];
        $antes90  = obtenerResumenGeneral($this->pdo, 90)['total_acciones'];
        $antes365 = obtenerResumenGeneral($this->pdo, 365)['total_acciones'];

        $this->sembrar(200, 5, 'vieja');   // solo entra en 1 año
        $this->sembrar(60, 3, 'media');    // entra en 90 días y en 1 año
        $this->sembrar(2, 7, 'reciente');  // entra en las tres

        $this->assertSame($antes30 + 7, obtenerResumenGeneral($this->pdo, 30)['total_acciones']);
        $this->assertSame($antes90 + 10, obtenerResumenGeneral($this->pdo, 90)['total_acciones']);
        $this->assertSame($antes365 + 15, obtenerResumenGeneral($this->pdo, 365)['total_acciones']);
    }

    // El promedio se divide por los días que TUVIERON actividad. Dividir por los 90 de la
    // ventana daría una cifra que no le pasó a nadie: los fines de semana y los feriados,
    // en los que nadie entra al sistema, arrastrarían el número hacia abajo.
    public function test_el_promedio_se_divide_por_los_dias_trabajados_y_no_por_los_de_la_ventana(): void {
        $r = obtenerResumenGeneral($this->pdo, 90);

        $this->assertGreaterThan(0, $r['dias_con_actividad']);
        $this->assertLessThan(90, $r['dias_con_actividad'],
            'Para que la prueba distinga los dos divisores, tiene que haber días sin actividad');

        $this->assertSame((int) round($r['total_acciones'] / $r['dias_con_actividad']), $r['promedio_por_dia']);
        $this->assertNotSame((int) round($r['total_acciones'] / 90), $r['promedio_por_dia'],
            'El promedio se está dividiendo por los días de la ventana en vez de por los trabajados');
    }

    public function test_las_24_horas_del_dia_vienen_siempre_completas(): void {
        $horas = obtenerActividadPorHora($this->pdo, 30);

        $this->assertCount(24, $horas);
        foreach ($horas as $i => $hora) {
            $this->assertSame($i, $hora['hora'], 'Las horas tienen que venir en orden, de 0 a 23');
            $this->assertSame(sprintf('%02d:00', $i), $hora['etiqueta']);
            $this->assertIsInt($hora['total']);
        }

        // Una hora sin actividad tiene que venir en cero y no faltar: que a las 03:00 no haya
        // nada es justamente lo que muestra dónde empieza y termina el turno.
        $enCero = array_filter($horas, fn($h) => $h['total'] === 0);
        $this->assertNotEmpty($enCero, 'En una bodega tiene que haber horas sin movimiento');
    }

    public function test_los_siete_dias_de_la_semana_vienen_de_lunes_a_domingo(): void {
        $dias = obtenerActividadPorDiaSemana($this->pdo, 90);

        $this->assertCount(7, $dias);
        $this->assertSame(
            ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'],
            array_column($dias, 'etiqueta'),
            'DAYOFWEEK de MySQL empieza el domingo y DAYNAME devuelve inglés: la lista tiene '
            . 'que salir traducida y arrancando el lunes'
        );
    }

    // El promedio por día de la semana divide por las VECES que cayó ese día dentro de la
    // ventana. Si no, una ventana que arranca un miércoles le regala un lunes de más a unos
    // días y no a otros, por puro calendario.
    public function test_el_promedio_por_dia_de_la_semana_divide_por_las_veces_que_cayo_ese_dia(): void {
        // Tres lunes distintos con 10 acciones cada uno
        $lunes = strtotime('last monday');
        for ($semana = 0; $semana < 3; $semana++) {
            $fecha = date('Y-m-d', strtotime("-{$semana} weeks", $lunes)) . ' 09:00:00';
            $this->sembrarEnFecha($fecha, 10, 'lunes');
        }

        $porDia = obtenerActividadPorDiaSemana($this->pdo, 30);
        $filaLunes = $porDia[0];

        $this->assertSame('Lunes', $filaLunes['etiqueta']);
        $this->assertGreaterThanOrEqual(30, $filaLunes['total']);
        $this->assertLessThan($filaLunes['total'], $filaLunes['promedio'],
            'Con tres lunes sembrados, el promedio tiene que ser menor que el total');
    }

    // Las dos mitades de la comparación se cortan el mismo día del mes. Comparar los días que
    // van del mes actual contra el mes anterior COMPLETO diría siempre que la actividad se
    // desplomó, y el día 1 de cada mes la pantalla anunciaría un -99%.
    public function test_la_comparativa_corta_los_dos_meses_el_mismo_dia(): void {
        $diaDeHoy = (int) date('j');
        if ($diaDeHoy > 25) {
            $this->markTestSkipped('Cerca de fin de mes no queda margen para sembrar después del corte.');
        }

        $inicioAnterior = strtotime('first day of last month');

        // Una acción el día 1 del mes pasado: DENTRO del corte
        $this->sembrarEnFecha(date('Y-m-01', $inicioAnterior) . ' 09:00:00', 1, 'antes del corte');
        // Y otra el último día del mes pasado: FUERA, porque hoy todavía no llegamos a esa altura
        $this->sembrarEnFecha(date('Y-m-t', $inicioAnterior) . ' 21:00:00', 1, 'después del corte');

        $c = obtenerComparativaMensual($this->pdo);

        $this->assertSame($diaDeHoy, $c['dia_del_mes']);

        $conCorte = $c['mes_anterior'];
        $mesAnteriorCompleto = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM historial_actividades
             WHERE fecha_hora >= '" . date('Y-m-01 00:00:00', $inicioAnterior) . "'
               AND fecha_hora <  '" . date('Y-m-01 00:00:00') . "'"
        )->fetchColumn();

        $this->assertLessThan($mesAnteriorCompleto, $conCorte,
            'La comparación está tomando el mes anterior entero en vez de cortarlo el mismo día');
    }

    public function test_sin_mes_anterior_con_que_comparar_la_variacion_es_nula_y_no_cero(): void {
        $c = obtenerComparativaMensual($this->pdo);

        if ($c['mes_anterior'] > 0) {
            // Con datos reales de por medio no se puede forzar el caso sin vaciar la tabla;
            // lo que sí se comprueba es que la fórmula no divida por cero.
            $this->assertIsInt($c['variacion_pct']);
            return;
        }

        $this->assertNull($c['variacion_pct'],
            'Sin base con la que comparar no hay variación que informar: null, no 0 ni 100');
    }

    // Caso real de esta base: hay 13 acciones de un id_usuario que ya no existe. La FK está
    // declarada, pero los volcados se restauran con FOREIGN_KEY_CHECKS=0 y por ahí se cuelan
    // filas de cuentas borradas después del respaldo. Contándolas como personas, la tarjeta
    // llegaba a decir "6 usuarios activos de 5", que parece un error del sistema.
    public function test_las_acciones_de_una_cuenta_borrada_suman_al_total_pero_no_a_las_personas(): void {
        $antes = obtenerResumenGeneral($this->pdo, 30);

        $idInexistente = 999999;
        $this->assertSame('0', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM usuarios WHERE id_usuario = {$idInexistente}")->fetchColumn());

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $this->sembrar(1, 4, 'huerfana', $idInexistente);
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $despues = obtenerResumenGeneral($this->pdo, 30);

        $this->assertSame($antes['total_acciones'] + 4, $despues['total_acciones'],
            'Las acciones de una cuenta borrada siguen siendo actividad y cuentan en el total');
        $this->assertSame($antes['usuarios_activos'], $despues['usuarios_activos'],
            'Una cuenta que ya no existe no puede sumar como persona activa');
        $this->assertLessThanOrEqual($despues['total_usuarios'], $despues['usuarios_activos'],
            'No puede haber más usuarios activos que usuarios en el sistema');
    }

    public function test_el_top_de_acciones_viene_ordenado_y_acotado(): void {
        $this->sembrar(1, 40, 'la mas repetida');

        $top = obtenerTopAcciones($this->pdo, 30, 5);

        $this->assertLessThanOrEqual(5, count($top));
        $totales = array_column($top, 'total');
        $ordenados = $totales;
        rsort($ordenados);
        $this->assertSame($ordenados, $totales, 'El top tiene que venir de mayor a menor');

        foreach ($top as $fila) {
            $this->assertArrayHasKey('modulo', $fila);
            $this->assertGreaterThan(0, $fila['usuarios']);
        }
    }

    // ---------------------------------------------------------------------
    // Por HTTP, que es como lo pide la pantalla
    // ---------------------------------------------------------------------

    public function test_el_panel_responde_con_todas_sus_secciones(): void {
        $r = $this->cliente->get('/modules/rendimiento/controller_rendimiento.php?accion=analisis_detallado&dias=90');

        $this->assertSame(200, $r->status);
        $datos = json_decode($r->body, true);
        $this->assertIsArray($datos, 'La respuesta no es JSON válido: ' . substr($r->body, 0, 200));

        foreach (['dias', 'resumen', 'comparativa', 'por_hora', 'por_dia_semana',
                  'por_rol', 'usuarios_por_dia', 'top_acciones'] as $seccion) {
            $this->assertArrayHasKey($seccion, $datos, "Falta la sección «{$seccion}» en la respuesta");
        }

        $this->assertSame(90, $datos['dias']);
        $this->assertCount(24, $datos['por_hora']);
        $this->assertCount(7, $datos['por_dia_semana']);
    }

    public function test_una_ventana_inventada_no_rompe_el_panel(): void {
        foreach (['7', 'abc', '-1', '99999999'] as $basura) {
            $r = $this->cliente->get(
                '/modules/rendimiento/controller_rendimiento.php?accion=analisis_detallado&dias=' . urlencode($basura));
            $datos = json_decode($r->body, true);

            $this->assertSame(200, $r->status);
            $this->assertSame(RENDIMIENTO_VENTANA_POR_DEFECTO, $datos['dias'] ?? null,
                "«{$basura}» tendría que caer al periodo por defecto");
        }
    }

    public function test_sin_permiso_de_rendimiento_no_se_ven_las_estadisticas(): void {
        $rolSinPermiso = $this->pdo->query(
            "SELECT r.id_rol FROM roles r
             WHERE r.id_rol NOT IN (
                 SELECT rp.id_rol FROM rolespermisos rp
                 JOIN permisos p ON p.id_permiso = rp.id_permiso
                 WHERE p.nombre_permiso = 'modulo_rendimiento'
             ) LIMIT 1"
        )->fetchColumn();

        if ($rolSinPermiso === false) {
            $this->markTestSkipped('Todos los roles tienen acceso a Rendimiento.');
        }

        $ajeno = TestDataFactory::crearUsuarioPrueba($this->pdo, (int) $rolSinPermiso, 'Analisis Sin Permiso');
        $otro = new HttpClient();
        $csrf = $otro->get('/modules/login/auth.php')->extraerCampoOculto('csrf_token');
        $otro->post('/modules/login/controller/UsuarioController.php', [
            'cedula_usuario'     => $ajeno['cedula'],
            'contrasena_usuario' => $ajeno['contrasena'],
            'csrf_token'         => $csrf,
        ]);

        $r = $otro->get('/modules/rendimiento/controller_rendimiento.php?accion=analisis_detallado&dias=90');

        TestDataFactory::borrarUsuario($this->pdo, $ajeno['id_usuario']);

        $datos = json_decode($r->body, true);
        $this->assertArrayNotHasKey('resumen', is_array($datos) ? $datos : [],
            'Un rol sin acceso a Rendimiento se llevó las estadísticas del sistema');
    }
}
